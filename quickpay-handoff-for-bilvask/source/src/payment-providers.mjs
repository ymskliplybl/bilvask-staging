import {createHmac,timingSafeEqual} from 'node:crypto';
import {verifyStripeEvent} from './stripe.mjs';

export function verifyQuickpay(raw,signature,key){
  if(!key||!/^[a-f0-9]{64}$/i.test(signature||''))throw Error('Invalid Quickpay signature');
  const expected=createHmac('sha256',key).update(raw).digest();
  if(!timingSafeEqual(expected,Buffer.from(signature,'hex')))throw Error('Invalid Quickpay signature');
  return JSON.parse(raw);
}
export function quickpayState(p){
  const ops=p.operations||[],approved=type=>ops.filter(o=>o.type===type&&!o.pending&&o.qp_status_code==='20000');
  const captured=approved('capture').reduce((n,o)=>n+o.amount,0),refunded=approved('refund').reduce((n,o)=>n+o.amount,0);
  const pending=ops.some(o=>o.pending),authorized=approved('authorize').at(-1);
  return {id:String(p.id),orderId:p.order_id,merchant:String(p.merchant_id),currency:p.currency?.toUpperCase(),test:p.test_mode===true?true:ops.some(o=>o.type==='authorize'&&!o.pending)?false:null,
    amount:authorized?.amount??p.link?.amount,captured,refunded,pending,
    operations:ops.map(o=>({type:o.type,pending:o.pending,code:o.qp_status_code,callbackStatus:o.callback_response_code,callbackSuccess:o.callback_success})),
    status:pending?'pending':refunded>0?'refunded':captured>0?'captured':approved('cancel').length?'cancelled':ops.some(o=>o.type==='capture'&&!o.pending&&o.qp_status_code!=='20000')?'capture_failed':authorized?'authorized':p.state==='rejected'||ops.some(o=>o.type==='authorize'&&o.qp_status_code!=='20000')?'failed':'created'};
}
export function createProviders({quickpayKey='',quickpayPrivateKey='',stripeVault,fetcher=fetch}={}){
  async function quick(path,method='GET',body,callback){
    if(!quickpayKey)throw Error('Quickpay API key is not configured');
    const r=await fetcher('https://api.quickpay.net'+path,{method,headers:{Authorization:'Basic '+Buffer.from(':'+quickpayKey).toString('base64'),'Accept-Version':'v10',Accept:'application/json',...(body?{'Content-Type':'application/json'}:{}),...(callback?{'QuickPay-Callback-Url':callback}:{})},...(body?{body:JSON.stringify(body)}:{}),signal:AbortSignal.timeout(20000)});
    if(!r.ok)throw Error('Quickpay request failed ('+r.status+')');
    const text=await r.text();return text?JSON.parse(text):null;
  }
  async function stripe(path,method='GET',body,key){
    const secret=stripeVault?.read().secretKey;if(!secret)throw Error('Stripe secret key is not configured');
    const r=await fetcher('https://api.stripe.com/v1/'+path,{method,headers:{Authorization:'Bearer '+secret,'Stripe-Version':'2026-10-28.endive',...(body?{'Content-Type':'application/x-www-form-urlencoded'}:{}),...(key?{'Idempotency-Key':key}:{})},...(body?{body:new URLSearchParams(body).toString()}:{}),signal:AbortSignal.timeout(20000)});
    if(!r.ok)throw Error('Stripe request failed ('+r.status+')');return r.json();
  }
  const qp={
    configured:()=>Boolean(quickpayKey&&quickpayPrivateKey),
    verify:(raw,headers)=>{if(headers.get('QuickPay-Resource-Type')?.toLowerCase()!=='payment')throw Error('Unexpected Quickpay resource');return verifyQuickpay(raw,headers.get('QuickPay-Checksum-Sha256'),quickpayPrivateKey);},
    async connection(){await quick('/payments?page_size=1');return {provider:'quickpay',ok:true};},
    async create(a){
      // Recover an ambiguous create by its durable order_id; never create another payment blindly.
      const matches=await quick('/payments?order_id='+encodeURIComponent(a.orderId));
      if(matches.length>1)throw Error('Multiple Quickpay payments require review');
      const p=matches[0]||await quick('/payments','POST',{order_id:a.orderId,currency:'DKK',shopsystem:{name:'Starvsportal2',version:'1'}});
      return {reference:String(p.id),merchant:String(p.merchant_id)};
    },
    async link(a,base){const returnTo=a.returnPath==='/post'?base+'/post?lang='+(a.language==='en'?'en':'fo'):base+'/manage';const r=await quick('/payments/'+a.reference+'/link','PUT',{amount:a.total,auto_capture:false,auto_fee:false,language:a.language==='en'?'en':'da',payment_methods:'visa,mastercard',continue_url:returnTo+(returnTo.includes('?')?'&':'?')+'payment=return',cancel_url:returnTo+(returnTo.includes('?')?'&':'?')+'payment=cancelled',callback_url:base+'/api/payments/quickpay/callback'});if(!r.url?.startsWith('https://payment.quickpay.net/payments/'))throw Error('Invalid Quickpay checkout URL');return r.url;},
    async inspect(a){return quickpayState(await quick('/payments/'+a.reference));},
    async capture(a,base){await quick('/payments/'+a.reference+'/capture','POST',{amount:a.total,synchronized:true},base+'/api/payments/quickpay/callback');return this.inspect(a);},
    async cancel(a,base){await quick('/payments/'+a.reference+'/link','DELETE');let p=await this.inspect(a);if(p.pending)throw Error('Quickpay operation is pending; retry after confirmation');if(p.status==='authorized'){await quick('/payments/'+a.reference+'/cancel','POST',{synchronized:true},base+'/api/payments/quickpay/callback');p=await this.inspect(a);}if(p.captured||p.pending||p.status==='authorized')throw Error('Quickpay cancellation requires review');return p;},
    async refund(a,base){await quick('/payments/'+a.reference+'/refund','POST',{amount:a.total,synchronized:true},base+'/api/payments/quickpay/callback');return this.inspect(a);}
  };
  const sp={
    configured:()=>Boolean(stripeVault?.read().secretKey&&stripeVault?.read().webhookSecret),
    verify:(raw,headers)=>verifyStripeEvent(raw,headers.get('stripe-signature'),stripeVault?.read().webhookSecret),
    async connection(){const a=await stripe('account');return {provider:'stripe',merchant:a.id};},
    async create(a,base){if(a.test&&!/^sk_test_/.test(stripeVault?.read().secretKey||''))throw Error('Stripe test key required');const returnTo=a.test?base+'/payment-test?token='+a.token:base+'/manage';const s=await stripe('checkout/sessions','POST',{mode:'payment',success_url:returnTo+(returnTo.includes('?')?'&':'?')+'payment=return',cancel_url:returnTo+(returnTo.includes('?')?'&':'?')+'payment=cancelled','payment_method_types[0]':'card','payment_intent_data[capture_method]':'manual','metadata[attemptId]':a.id,'line_items[0][price_data][currency]':'dkk','line_items[0][price_data][unit_amount]':String(a.total),'line_items[0][price_data][product_data][name]':a.test?'Starvsportal test — no listing':'Starvsportal job advert','line_items[0][quantity]':'1'},a.id);if(Boolean(s.livemode)===a.test||!s.url?.startsWith('https://checkout.stripe.com/'))throw Error('Invalid Stripe mode or URL');return {reference:s.id,url:s.url};},
    async link(a){return a.url;},
    async inspect(a){const s=await stripe('checkout/sessions/'+a.reference+'?expand[]=payment_intent.latest_charge');if(s.metadata?.attemptId!==a.id)throw Error('Stripe transaction identity mismatch');const p=s.payment_intent,refunded=p?.latest_charge?.amount_refunded||0;return {id:s.id,orderId:a.orderId,currency:s.currency?.toUpperCase(),test:!s.livemode,amount:s.amount_total,captured:p?.status==='succeeded'?p.amount_received:0,refunded,paymentIntent:p?.id,status:refunded>0?'refunded':s.status==='expired'||p?.status==='canceled'?'cancelled':p?.status==='succeeded'?'captured':p?.status==='requires_capture'?'authorized':p?.status==='processing'?'pending':'created'};},
    async capture(a){const p=await this.inspect(a);if(!p.paymentIntent)throw Error('Missing Stripe PaymentIntent');await stripe('payment_intents/'+p.paymentIntent+'/capture','POST',{amount_to_capture:String(a.total)},a.id+'-capture');return this.inspect(a);},
    async cancel(a){const s=await stripe('checkout/sessions/'+a.reference);if(s.status==='open')await stripe('checkout/sessions/'+a.reference+'/expire','POST',{},a.id+'-expire');if(s.payment_intent){const p=await stripe('payment_intents/'+s.payment_intent);if(p.status==='succeeded')throw Error('Captured Stripe payment needs refund/review');if(p.status!=='canceled')await stripe('payment_intents/'+p.id+'/cancel','POST',{},a.id+'-cancel');}return a.legacy?{status:'cancelled'}:this.inspect(a);},
    async refund(a){const p=await this.inspect(a);if(!p.paymentIntent)throw Error('Missing Stripe PaymentIntent');const r=await stripe('refunds','POST',{payment_intent:p.paymentIntent,amount:String(a.total)},a.id+'-refund');return {...p,status:r.status==='succeeded'?'refunded':'refund_pending',refunded:r.status==='succeeded'?a.total:0};},
    async legacyRefund(reference,total){const s=await stripe('checkout/sessions/'+reference);if(s.currency!=='dkk'||s.amount_total!==total||s.payment_status!=='paid'||!s.payment_intent)throw Error('Legacy Stripe payment mismatch');if(s.livemode)throw Error('Legacy live Stripe refunds require separate review');const r=await stripe('refunds','POST',{payment_intent:s.payment_intent,amount:String(total)},'legacy-'+reference+'-refund');return {status:r.status==='succeeded'?'refunded':'refund_pending'};}
  };
  return {quickpay:qp,stripe:sp};
}
