import {randomUUID} from 'node:crypto';

import {orderFingerprint} from './stripe.mjs';

import {todayFaroe,validDate} from './domain.mjs';

import {createProviders} from './payment-providers.mjs';



const fail=(message,status=409)=>Object.assign(Error(message),{status});

const terminal=new Set(['cancelled','refunded']);

export function createPayments(store,options={}){

  const providers=options.providers||createProviders(options),now=options.now||Date.now;

  const liveApproved=options.liveApproved===true;

  async function settings(){return {activeProvider:'quickpay',customerEnabled:false,mode:'test',...await store.get('settings','paymentProviders')};}

  async function locked(id,fn){

    const token=randomUUID(),lease={token,expires:now()+180000};const old=await store.get('paymentLocks',id);

    const ok=old?old.expires<now()&&await store.compareAndSwap('paymentLocks',id,old,lease):await store.insertIfMissing('paymentLocks',id,lease);

    if(!ok)throw fail('Payment is being processed. Please retry shortly.');

    try{return await fn();}finally{await store.compareAndSwap('paymentLocks',id,lease,{token:'',expires:0});}

  }

  const collection=a=>a.jobCollection||(a.test?'paymentTestJobs':'jobs');

  async function audit(action,id,detail){await store.put('audit',randomUUID(),{action,id,detail,time:new Date(now()).toISOString()});}

  function eligible(j,a){return Boolean(j&&(j.verified||j.checkoutReady===true)&&!j.adminBlocked&&!j.closeRequested&&j.status==='awaiting_payment'&&j.order?.payment==='unpaid'&&j.order?.method!=='invoice'&&orderFingerprint(j)===a.fingerprint&&j.end>=todayFaroe()&&(!j.deadline||j.deadline>=todayFaroe()));}

  async function update(a,patch){const next={...a,...patch,updated:new Date(now()).toISOString()};await store.put('paymentAttempts',a.id,next);return next;}

  function verify(a,p){const monetary=['authorized','captured','refunded'].includes(p.status);if(p.id!==a.reference||p.orderId!==a.orderId||p.currency!=='DKK'||(p.amount!=null||monetary)&&p.amount!==a.total||a.merchant&&p.merchant!==a.merchant||(p.test!=null||monetary)&&p.test!==a.test)throw fail('Payment identity, amount or mode does not match the order');if(p.captured&&p.captured!==a.total)throw fail('Unexpected captured amount');}

  async function settle(a,p,base){

    verify(a,p);let j=await store.get(collection(a),a.jobId);

    if(a.disabled&&!p.captured)return update(a,{operations:p.operations||[],status:a.cancelledAt?'cancelled':'cancellation_pending'});

    if(p.status==='captured'&&p.captured===a.total){

      const same=j?.order?.attemptId===a.id&&j.order.payment===a.provider+'_paid';

      const canPublish=!a.disabled&&eligible(j,a);

      if(!same&&canPublish){const next={...j,status:'published',verified:true,verificationSource:j.checkoutReady?'payment':j.verificationSource,promoted:true,order:{...j.order,method:'card',provider:a.provider,payment:a.provider+'_paid',reference:a.reference,attemptId:a.id,paidAt:new Date(now()).toISOString(),test:a.test,demo:false}};

        if(j.requestedPromotion){next.promotionStart=j.requestedPromotion.start;next.promotionEnd=j.requestedPromotion.end;delete next.requestedPromotion;}

        if(!await store.compareAndSwap(collection(a),j.id,j,next))throw fail('Listing changed during payment verification; retry');

        await audit('payment-published',j.id,a.provider+' '+a.reference+(a.test?' TEST':''));

      }

      let emailPending=false;

      if((same||canPublish)&&options.onCaptured){try{await options.onCaptured(await store.get(collection(a),a.jobId),a,base);}catch{emailPending=true;}}

      a=await update(a,{status:'captured',emailPending,captured:p.captured,operations:p.operations||[],review:!same&&!canPublish,published:same||canPublish});

    }else a=await update(a,{status:p.status,captured:p.captured,refunded:p.refunded||0,operations:p.operations||[],...(p.status==='capture_failed'?{review:true}:{})});

    return a;

  }

  async function synchronize(a,base){

    const provider=providers[a.provider];let p=await provider.inspect(a);

    // Quickpay identifies official test cards even on a live merchant checkout.

    // Validate the provider's transaction first, then isolate that order as a test.

    if(liveApproved&&a.provider==='quickpay'&&!a.test&&p.test===true&&['authorized','captured'].includes(p.status)){

      verify(a,{...p,test:false});

      const order=await store.get('paymentOrders',a.jobId),job=await store.get(collection(a),a.jobId);

      if(order?.attemptId!==a.id||!job||orderFingerprint(job)!==a.fingerprint)throw fail('Test payment does not match the current order');

      if(!await store.compareAndSwap(collection(a),job.id,job,{...job,order:{...job.order,test:true}}))throw fail('Listing changed during test-card verification');

      await store.put('paymentOrders',a.jobId,{...order,test:true});

      a=await update(a,{test:true});

      await audit('quickpay-test-card',a.jobId,a.reference);

    }

    if(a.test&&p.test===false){verify(a,{...p,test:true});await update(a,{disabled:true,status:'mode_mismatch',review:true});await provider.cancel(a,base);throw fail('Only official test cards are allowed. Real-card authorization was cancelled.');}

    verify(a,p);

    let j=await store.get(collection(a),a.jobId);

    if(p.status==='authorized'&&!a.disabled&&eligible(j,a)&&(a.test||j.start<=todayFaroe())){

      if(!a.test&&!liveApproved)throw fail('Real customer payments are not activated');

      // Persist intent before the remote operation. After an ambiguous response, inspect; never issue capture twice.

      if(a.captureRequested){a=await settle(a,p,base);return update(a,{status:'capture_uncertain',review:true});}

      a=await update(a,{captureRequested:true,status:'capturing'});

      p=await provider.capture(a,base);verify(a,p);

    }

    return settle(a,p,base);

  }

  async function cancelAttempt(a,base){

    a=await update(a,{disabled:true,status:'cancelling'});

    if(!a.reference){a=await update(a,await providers[a.provider].create(a,base));}

    const p=await providers[a.provider].cancel(a,base);verify(a,p);

    if(p.captured||p.pending||p.status==='authorized')throw fail('Card cancellation is not confirmed. Invoice approval is blocked.');

    return update(a,{status:'cancelled',disabled:true,cancelledAt:new Date(now()).toISOString()});

  }

  async function checkout(job,base,{test=false,language='fo',jobCollection='jobs',returnPath=''}={}){

    return locked(job.id,async()=>{

      const s=await settings();if(!test&&(!liveApproved||!s.customerEnabled||s.mode!=='live'))throw fail('Customer card payments are not activated',403);

      job=await store.get(jobCollection,job.id);if(!job||!validDate(job.start)||!validDate(job.end)||!Number.isSafeInteger(job.order?.total)||job.order.total<=0)throw fail('Invalid order');

      const fingerprint=orderFingerprint(job),old=await store.get('paymentOrders',job.id);

      if(!eligible(job,{fingerprint}))throw fail('Listing is not eligible for payment');

      let a=old?.attemptId?await store.get('paymentAttempts',old.attemptId):null;

      if(a?.disabled&&!a.cancelledAt&&!terminal.has(a.status))throw fail('Previous card cancellation is not confirmed. Retry is blocked.');

      if(a&&!terminal.has(a.status)&&!a.disabled){

        if(a.fingerprint!==fingerprint)await cancelAttempt(a,base);

        else{

          if(a.reference){a=await synchronize(a,base);if(a.status==='captured'||a.status==='authorized'||a.status==='capture_uncertain'||a.status==='pending')return {attemptId:a.id,status:a.status};}

          if(['failed','capture_failed'].includes(a.status))await cancelAttempt(a,base);

          else return resume(a,base);

        }

      }

      if(!eligible(job,{fingerprint}))throw fail('Listing is not eligible for payment');

      const provider=test?'quickpay':s.activeProvider;if(!providers[provider]?.configured())throw fail('Payment provider is not configured',503);

      const id=randomUUID(),orderId='SP'+id.replaceAll('-','').slice(0,18);

      a={id,orderId,jobId:job.id,provider,total:job.order.total,currency:'DKK',fingerprint,test,language,jobCollection,returnPath,status:'creating',created:new Date(now()).toISOString()};

      await store.batch([['paymentOrders',job.id,{id:job.id,attemptId:id,method:'card',provider,fingerprint,total:a.total,test}],['paymentAttempts',id,a]]);

      return resume(a,base);

    });

  }

  async function resume(a,base){

    if(!a.reference){a=await update(a,await providers[a.provider].create(a,base));await store.put('paymentRefs',a.provider+':'+a.reference,{attemptId:a.id});}

    if(!a.url)a=await update(a,{url:await providers[a.provider].link(a,base),status:'created'});

    return {url:a.url,attemptId:a.id,status:a.status};

  }

  async function callback(provider,raw,headers,base){

    const event=providers[provider].verify(raw,headers);let reference;

    if(provider==='stripe'){

      if(!['checkout.session.completed','checkout.session.async_payment_succeeded','checkout.session.expired'].includes(event.type))return {received:true};

      reference=event.data?.object?.id;

    }else{reference=String(event.id);if(headers.get('QuickPay-Account-ID')!==String(event.merchant_id))throw fail('Quickpay account header mismatch',400);}

    const ref=await store.get('paymentRefs',provider+':'+reference);if(!ref)return {legacy:provider==='stripe',received:true,unknown:true};

    const a=await store.get('paymentAttempts',ref.attemptId);

    if(provider==='quickpay'&&(String(event.merchant_id)!==a.merchant||String(event.id)!==a.reference))throw fail('Callback identity mismatch',400);

    await store.put('paymentCallbacks',a.id,{verifiedAt:new Date(now()).toISOString(),provider,reference});

    try{return await locked(a.jobId,async()=>{const result=await synchronize(await store.get('paymentAttempts',a.id),base);return {received:true,status:result.status,published:result.published===true};});}

    catch(error){if(error.status===409&&error.message.startsWith('Payment is being processed'))return {received:true,queued:true};throw error;}

  }

  async function invoice(jobId,base,{reference='',customerNote=''}={}){

    return locked(jobId,async()=>{

      const order=await store.get('paymentOrders',jobId),attempt=order?.attemptId?await store.get('paymentAttempts',order.attemptId):null;const col=attempt?collection(attempt):'jobs';let j=await store.get(col,jobId);if(!j)throw fail('Listing not found',404);const test=attempt?.test===true||j.order?.test===true;

      if(j.adminBlocked||['rejected','closed'].includes(j.status))throw fail('Unblock the listing explicitly before invoice approval');

      if(!reference.trim())throw fail('Enter an invoice arrangement reference');

      if(j.order?.payment?.endsWith('_paid'))throw fail('A recorded payment already exists; review before converting');

      // Stop all future fulfilment immediately, then invalidate every outstanding provider attempt.

      const paused={...j,order:{...j.order,method:'invoice',payment:'invoice_pending'},paymentNeedsReview:true};

      if(!await store.compareAndSwap(col,jobId,j,paused))throw fail('Listing changed; retry');

      for(const a of (await store.list('paymentAttempts')).filter(a=>a.jobId===jobId&&!terminal.has(a.status)))await cancelAttempt(a,base);

      for(const [id,legacy]of await store.entries('stripeSessions'))if(legacy.jobId===jobId&&!await store.get('stripeFulfilled',id)){

        await providers.stripe.cancel({id,reference:id,legacy:true});await store.put('stripeFulfilled',id,{invoice:true,jobId});

      }

      j=await store.get(col,jobId);

      const next={...j,paymentNeedsReview:false,order:{...j.order,method:'invoice',payment:'invoice_due',invoiceReference:reference.trim().slice(0,100),invoiceArrangedAt:new Date(now()).toISOString()}};

      if(!await store.compareAndSwap(col,jobId,j,next))throw fail('Listing changed; retry');

      await store.put('paymentOrders',jobId,{...await store.get('paymentOrders',jobId),id:jobId,method:'invoice',status:'invoice_due',test});await audit('invoice-arrangement',jobId,reference);await options.onInvoiceArranged?.(next,base,test,customerNote);return {ok:true};

    });

  }

  return {

    locked,checkout,callback,invoice,

    async cancel(jobId,base){return locked(jobId,async()=>{const o=await store.get('paymentOrders',jobId);if(!o?.attemptId)return {ok:true};const a=await store.get('paymentAttempts',o.attemptId);if(!terminal.has(a.status))await cancelAttempt(a,base);return {ok:true,status:'cancelled'};});},

    async invalidate(jobId,base){for(const a of (await store.list('paymentAttempts')).filter(a=>a.jobId===jobId&&!a.disabled&&!terminal.has(a.status)&&a.status!=='captured'))await cancelAttempt(a,base);},

    async publicStatus(){const s=await settings();return {activeProvider:s.activeProvider,customerAvailable:liveApproved&&s.customerEnabled&&s.mode==='live',mode:liveApproved&&s.mode==='live'?'live':'test',checkoutAvailable:providers[s.activeProvider]?.configured()===true&&(s.activeProvider==='quickpay'&&!liveApproved||liveApproved&&s.customerEnabled&&s.mode==='live')};},

    async overview(){const s=await settings(),callbacks=new Map(await store.entries('paymentCallbacks')),legacy=(await store.entries('stripePayments')).map(([id,a])=>({...a,id:'stripe:'+id,provider:'stripe',test:true,status:a.refundStatus||'captured',reference:id,created:''}));return {...s,liveApproved,customerAvailable:liveApproved&&s.customerEnabled&&s.mode==='live',providers:Object.fromEntries(Object.entries(providers).map(([k,p])=>[k,{configured:p.configured(),...(k==='quickpay'?{apiKeyConfigured:Boolean(options.quickpayKey),privateKeyConfigured:Boolean(options.quickpayPrivateKey)}:{})}])),attempts:[...(await store.list('paymentAttempts')).map(({token,url,...a})=>({...a,callbackVerifiedAt:callbacks.get(a.id)?.verifiedAt})),...legacy].sort((a,b)=>b.created.localeCompare(a.created))};},

    async configure(b){if(!['none','quickpay','stripe'].includes(b.activeProvider))throw fail('Invalid provider');if(b.activeProvider!=='none'&&!providers[b.activeProvider].configured())throw fail('Payment provider is not configured',409);if(b.customerEnabled===true&&!liveApproved)throw fail('Real customer payments require explicit activation',403);const s={activeProvider:b.activeProvider,customerEnabled:b.customerEnabled===true,mode:'live'};await store.put('settings','paymentProviders',s);await audit('payment-provider','settings',s.activeProvider);return {ok:true};},

    async connection(provider){if(!providers[provider])throw fail('Invalid provider');return providers[provider].connection();},

    async refresh(jobId,base){return locked(jobId,async()=>{const o=await store.get('paymentOrders',jobId);if(!o?.attemptId)return {status:'unpaid'};const a=await synchronize(await store.get('paymentAttempts',o.attemptId),base);return {status:a.status};});},

    async refund(attemptId,base){if(attemptId?.startsWith('stripe:')){const id=attemptId.slice(7),legacy=await store.get('stripePayments',id);if(!legacy)throw fail('Legacy transaction missing',404);return locked(legacy.jobId,async()=>{const result=await providers.stripe.legacyRefund(id,legacy.total);await store.put('stripePayments',id,{...legacy,refundStatus:result.status});await audit('payment-refund',legacy.jobId,'stripe '+id);return {ok:true,...result};});}const a=await store.get('paymentAttempts',attemptId);if(!a)throw fail('Transaction missing',404);if(!a.test&&!liveApproved)throw fail('Real refunds are not activated',403);return locked(a.jobId,async()=>{const current=await store.get('paymentAttempts',a.id);if(current.status==='refunded')return {ok:true};if(current.status!=='captured')throw fail('No captured payment');const p=await providers[a.provider].inspect(current);verify(a,p);const r=await providers[a.provider].refund(a,base);await update(current,{status:r.status,refunded:r.refunded});await audit('payment-refund',a.jobId,a.provider+' '+a.reference);return {ok:true,status:r.status};});},

    async tick(base){const attempts=(await store.list('paymentAttempts')).filter(a=>!terminal.has(a.status)&&!a.disabled&&(['created','authorized','capturing','pending','capture_uncertain'].includes(a.status)||a.status==='captured'&&a.emailPending));const results=[];for(const a of attempts.slice(0,20)){try{results.push(await locked(a.jobId,()=>synchronize(a,base)));}catch{results.push({id:a.id,error:true});}}return {checked:results.length,errors:results.filter(r=>r.error).length};}

  };

}

