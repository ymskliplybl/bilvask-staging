import test from 'node:test';import assert from 'node:assert/strict';import {createHmac} from 'node:crypto';
import {LocalStore} from '../src/store.mjs';import {createPayments} from '../src/payment-engine.mjs';import {verifyQuickpay,quickpayState,createProviders} from '../src/payment-providers.mjs';import {todayFaroe} from '../src/domain.mjs';
const base='https://app.example.invalid';
test('official Quickpay test cards on live checkout stay isolated and mismatched transactions cannot reclassify an order',async()=>{
 for(const mismatch of [false,true]){
  const f=fixture({liveApproved:true});try{
   await f.service.configure({activeProvider:'quickpay',customerEnabled:true});
   const job={id:crypto.randomUUID(),title:'Official test card',verified:true,status:'awaiting_payment',start:todayFaroe(),end:todayFaroe(),order:{kind:'paid',payment:'unpaid',test:false,total:25000,net:20000,vat:5000}};
   await f.store.put('jobs',job.id,job);const checkout=await f.service.checkout(job,base,{jobCollection:'jobs',returnPath:'/post'}),remote=f.remote.get(checkout.attemptId);remote.test=true;remote.status='authorized';if(mismatch)remote.amount++;
   if(mismatch){await assert.rejects(f.service.refresh(job.id,base),/does not match/);assert.equal((await f.store.get('jobs',job.id)).order.test,false);assert.equal(f.calls.capture,0);}
   else{await f.service.refresh(job.id,base);await f.service.refresh(job.id,base);assert.equal(f.calls.capture,1);assert.equal((await f.store.get('jobs',job.id)).order.test,true);assert.equal((await f.store.get('paymentAttempts',checkout.attemptId)).test,true);assert.equal((await f.store.get('paymentAttempts',checkout.attemptId)).status,'captured');}
  }finally{f.store.close();}
 }
});
function fixture({liveApproved=false,onCaptured}={}){
 const store=new LocalStore(':memory:'),remote=new Map(),calls={create:0,capture:0,cancel:0};
 const adapter={configured:()=>true,verify:raw=>JSON.parse(raw),async connection(){return {merchant:'5'};},async create(a){calls.create++;remote.set(a.id,{id:'qp-'+a.id,orderId:a.orderId,merchant:'5',currency:'DKK',amount:a.total,test:a.test,status:'created',captured:0});return {reference:'qp-'+a.id,merchant:'5'};},async link(a){return 'https://payment.quickpay.net/payments/'+a.id;},async inspect(a){return {...remote.get(a.id)};},async capture(a){calls.capture++;const p=remote.get(a.id);p.status='captured';p.captured=a.total;return {...p};},async cancel(a){calls.cancel++;const p=remote.get(a.id);if(p.captured)throw Error('Already captured');p.status='cancelled';return {...p};},async refund(a){const p=remote.get(a.id);p.status='refunded';p.refunded=a.total;return {...p};}};
 const service=createPayments(store,{providers:{quickpay:adapter,stripe:adapter},liveApproved,onCaptured});
 async function start(){const job={id:crypto.randomUUID(),title:'Payment check',company:'Test',verified:true,status:'awaiting_payment',start:todayFaroe(),end:todayFaroe(),order:{kind:'paid',payment:'unpaid',test:true,total:100,net:80,vat:20}};await store.put('jobs',job.id,job);const r={...await service.checkout(job,base,{test:true,returnPath:'/post'}),jobId:job.id};const a=await store.get('paymentAttempts',r.attemptId);return {r,a,p:remote.get(a.id)};}
 async function status(jobId,action='status'){if(action==='retry')return service.checkout(await store.get('jobs',jobId),base,{test:true,returnPath:'/post'});if(action==='cancel')await service.cancel(jobId,base);else await service.refresh(jobId,base);const order=await store.get('paymentOrders',jobId),a=await store.get('paymentAttempts',order.attemptId),job=await store.get('jobs',jobId);return {status:a.status,published:job.status==='published'};}
 return {store,remote,calls,service,start,status,adapter};
}
test('existing legacy transactions still support callbacks and invoice arrangements',async()=>{for(const action of ['callback','invoice']){const f=fixture();try{const {a,p}=await f.start();const job=await f.store.get('jobs',a.jobId);await f.store.put('paymentTestJobs',job.id,job);await f.store.remove('jobs',job.id);const legacy={...a};delete legacy.jobCollection;await f.store.put('paymentAttempts',a.id,legacy);p.status='authorized';if(action==='callback'){await f.service.callback('quickpay',JSON.stringify({id:a.reference,merchant_id:5}),new Headers({'QuickPay-Account-ID':'5'}),base);assert.equal((await f.store.get('paymentTestJobs',job.id)).order.payment,'quickpay_paid');}else{await f.service.invoice(job.id,base,{reference:'existing-invoice',approve:true});assert.equal((await f.store.get('paymentTestJobs',job.id)).order.payment,'invoice_due');}assert.equal((await f.store.list('jobs')).length,0);}finally{f.store.close();}}});

test('Quickpay signature validates raw bytes and state only trusts completed approved operations',()=>{
 const raw='{"id":1}',key='private',signature=createHmac('sha256',key).update(raw).digest('hex');assert.equal(verifyQuickpay(raw,signature,key).id,1);assert.throws(()=>verifyQuickpay(raw+' ',signature,key));assert.throws(()=>verifyQuickpay(raw,signature,'wrong'));
 const p={id:1,merchant_id:5,currency:'DKK',order_id:'SP1',test_mode:true,operations:[{type:'authorize',amount:100,qp_status_code:'20000',pending:false},{type:'capture',amount:100,qp_status_code:'20000',pending:true}]};assert.equal(quickpayState(p).captured,0);assert.equal(quickpayState(p).status,'pending');p.operations[1].pending=false;assert.equal(quickpayState(p).status,'captured');
});
test('normal checkout capture in test mode publishes exactly once; replay is harmless',async()=>{
 const f=fixture();try{const {a,p,r}=await f.start();assert.equal((await f.store.list('jobs')).length,1);assert.equal((await f.store.get('jobs',a.jobId)).status,'awaiting_payment');p.status='authorized';const result=await f.status(r.jobId);assert.equal(result.status,'captured');assert.equal(result.published,true);await f.status(r.jobId);assert.equal(f.calls.capture,1);assert.equal((await f.store.list('audit')).filter(a=>a.action==='payment-published').length,1);assert.equal((await f.store.list('jobs')).length,1);}finally{f.store.close();}
});
test('failed, cancelled, pending and mismatched payments never publish',async()=>{
 for(const state of ['failed','pending','cancelled','mismatch']){const f=fixture();try{const {a,p,r}=await f.start();p.status=state==='mismatch'?'authorized':state;if(state==='mismatch')p.amount++;if(state==='mismatch')await assert.rejects(f.status(r.jobId),/does not match/);else await f.status(r.jobId);assert.equal((await f.store.get('jobs',a.jobId)).status,'awaiting_payment');assert.equal(f.calls.capture,0);}finally{f.store.close();}}
});
test('invoice override cancels card authorization and late callbacks cannot publish',async()=>{
 const f=fixture();try{const {a,p,r}=await f.start();p.status='authorized';await f.service.invoice(a.jobId,base,{reference:'Invoice 42',approve:true});assert.equal(f.calls.cancel,1);let j=await f.store.get('jobs',a.jobId);assert.equal(j.order.payment,'invoice_due');assert.equal(j.status,'awaiting_payment');assert.equal(j.order.reference,undefined);p.status='captured';p.captured=a.total;await f.status(r.jobId);j=await f.store.get('jobs',a.jobId);assert.equal(j.order.payment,'invoice_due');assert.equal(f.calls.capture,0);}finally{f.store.close();}
});
test('uncertain cancellation blocks invoice publication and leaves card fulfilment disabled',async()=>{
 let emails=0;const f=fixture({onInvoiceArranged:async()=>{emails++;}});try{const {a,p}=await f.start();p.status='authorized';f.adapter.cancel=async()=>{throw Error('Pending cancellation');};await assert.rejects(f.service.invoice(a.jobId,base,{reference:'invoice',approve:true}),/Pending/);assert.equal(emails,0);const j=await f.store.get('jobs',a.jobId);assert.equal(j.status,'awaiting_payment');assert.equal(j.order.payment,'invoice_pending');assert.equal((await f.store.get('paymentAttempts',a.id)).disabled,true);assert.equal(f.calls.capture,0);}finally{f.store.close();}
});
test('retry remains blocked while cancellation is unconfirmed, including after a status refresh',async()=>{
 const f=fixture();try{const {a,r}=await f.start();f.adapter.cancel=async()=>{throw Error('Cancellation denied');};await assert.rejects(f.status(r.jobId,'cancel'),/denied/);await f.status(r.jobId);await assert.rejects(f.status(r.jobId,'retry'),/cancellation is not confirmed/);assert.equal(f.calls.create,1);assert.equal((await f.store.get('jobs',a.jobId)).status,'awaiting_payment');}finally{f.store.close();}
});
test('verified callbacks tolerate replay without a second capture and persist their verified receipt',async()=>{
 const f=fixture();try{const {a,p}=await f.start();p.status='authorized';const raw=JSON.stringify({id:a.reference,merchant_id:5}),headers=new Headers({'QuickPay-Account-ID':'5'});await f.service.callback('quickpay',raw,headers,base);await f.service.callback('quickpay',raw,headers,base);assert.equal(f.calls.capture,1);assert.ok((await f.service.overview()).attempts[0].callbackVerifiedAt);}finally{f.store.close();}
});
test('admin-blocked, expired, unverified and changed listings never capture or publish',async()=>{
 for(const edit of [{adminBlocked:true},{status:'rejected'},{verified:false},{end:'2000-01-01'},{order:{kind:'paid',payment:'unpaid',total:200}}]){const f=fixture();try{const {a,p,r}=await f.start();const j=await f.store.get('jobs',a.jobId);await f.store.put('jobs',a.jobId,{...j,...edit});p.status='authorized';await f.status(r.jobId);assert.equal(f.calls.capture,0);assert.notEqual((await f.store.get('jobs',a.jobId)).status,'published');}finally{f.store.close();}}
});
test('customer activation is server locked, provider selection does not change existing attempts',async()=>{
 const f=fixture();try{const {a,p,r}=await f.start();await f.service.configure({activeProvider:'none',customerEnabled:false});assert.equal((await f.service.publicStatus()).checkoutAvailable,false);await f.service.configure({activeProvider:'stripe',customerEnabled:false});await assert.rejects(f.service.configure({activeProvider:'quickpay',customerEnabled:true}),/explicit activation/);assert.equal((await f.store.get('paymentAttempts',a.id)).provider,'quickpay');p.status='authorized';await f.status(r.jobId);assert.equal((await f.store.get('paymentAttempts',a.id)).provider,'quickpay');await assert.rejects(f.service.checkout({id:'real'},base),/not activated/);}finally{f.store.close();}
});
test('future start waits for capture; expired and unverified jobs stay unpublished',async()=>{
 const f=fixture({liveApproved:true});try{await f.service.configure({activeProvider:'stripe',customerEnabled:true});const j={id:'future',title:'Future job',company:'Test',status:'awaiting_payment',verified:true,start:'2099-01-01',end:'2099-01-02',order:{kind:'paid',payment:'unpaid',total:100}};await f.store.put('jobs',j.id,j);const r=await f.service.checkout(j,base),a=await f.store.get('paymentAttempts',r.attemptId);f.remote.get(a.id).status='authorized';await f.service.refresh(j.id,base);assert.equal(f.calls.capture,0);assert.equal((await f.store.get('jobs',j.id)).status,'awaiting_payment');}finally{f.store.close();}
});
test('durable lease prevents parallel checkouts from creating duplicate transactions',async()=>{
 const f=fixture();try{const {a,r}=await f.start();const job=await f.store.get('jobs',a.jobId);const results=await Promise.allSettled([f.service.checkout(job,base,{test:true}),f.service.checkout(job,base,{test:true})]);assert.equal(results.filter(r=>r.status==='fulfilled').length,1);assert.equal(f.calls.create,1);}finally{f.store.close();}
});
test('decline can retry only after old link is cancelled; cancellation can retry safely',async()=>{
 const f=fixture();try{const {a,p,r}=await f.start();p.status='failed';const next=await f.status(r.jobId,'retry');assert.notEqual(next.attemptId,a.id);assert.equal(f.calls.cancel,1);assert.equal(f.calls.create,2);}finally{f.store.close();}
});
test('a real card during test-mode checkout is cancelled and never captured',async()=>{
 const f=fixture();try{const {a,p,r}=await f.start();p.test=false;p.status='authorized';await assert.rejects(f.status(r.jobId),/Real-card authorization was cancelled/);assert.equal(f.calls.cancel,1);assert.equal(f.calls.capture,0);assert.equal((await f.store.get('jobs',a.jobId)).status,'awaiting_payment');}finally{f.store.close();}
});
test('Quickpay adapter sends exact capture amount, callback URL, and disables automatic capture',async()=>{
 const calls=[];const a={id:'a',orderId:'SP1234',total:100,reference:'123',test:true,token:'token',language:'en'};
 const providers=createProviders({quickpayKey:'key',quickpayPrivateKey:'private',fetcher:async(url,init)=>{calls.push({url,...init});if(url.endsWith('/link'))return Response.json({url:'https://payment.quickpay.net/payments/token'});if(url.endsWith('/capture'))return Response.json({});return Response.json({id:123,merchant_id:5,order_id:a.orderId,currency:'DKK',test_mode:true,operations:[{type:'authorize',amount:100,pending:false,qp_status_code:'20000'},{type:'capture',amount:100,pending:false,qp_status_code:'20000'}]});}});
 a.returnPath='/post';await providers.quickpay.link(a,base);const body=JSON.parse(calls[0].body);assert.equal(body.auto_capture,false);assert.equal(body.continue_url,base+'/post?lang=en&payment=return');assert.equal(body.cancel_url,base+'/post?lang=en&payment=cancelled');assert.equal(body.auto_fee,false);assert.equal(body.callback_url,base+'/api/payments/quickpay/callback');await providers.quickpay.capture(a,base);assert.equal(JSON.parse(calls[1].body).amount,100);assert.equal(calls[1].headers['QuickPay-Callback-Url'],body.callback_url);
});
test('Stripe adapter preserves manual capture and detects refund on subsequent verification',async()=>{
 const calls=[],a={id:'attempt',orderId:'SP1234',test:true,total:100,token:'token',reference:'cs_test'};let refunded=0;
 const providers=createProviders({stripeVault:{read:()=>({secretKey:'sk_test_mock',webhookSecret:'whsec_mock'})},fetcher:async(url,init)=>{calls.push({url,...init});if(url.endsWith('/checkout/sessions')&&init.method==='POST')return Response.json({id:'cs_test',url:'https://checkout.stripe.com/test',livemode:false});if(url.endsWith('/refunds')){refunded=100;return Response.json({status:'succeeded'});}return Response.json({id:'cs_test',metadata:{attemptId:'attempt'},livemode:false,currency:'dkk',amount_total:100,payment_intent:{id:'pi_test',status:'succeeded',amount_received:100,latest_charge:{amount_refunded:refunded}}});}});
 await providers.stripe.create(a,base);assert.equal(new URLSearchParams(calls[0].body).get('payment_intent_data[capture_method]'),'manual');assert.equal(calls[0].headers['Idempotency-Key'],'attempt');await providers.stripe.refund(a);assert.equal((await providers.stripe.inspect(a)).status,'refunded');assert.equal(calls.filter(c=>c.url.endsWith('/refunds')).length,1);
});


test('email queue failure cannot fail successful payment or repeat capture; pending notification retries',async()=>{
 let calls=0;const f=fixture({onCaptured:async()=>{if(++calls===1)throw Error('Temporary outbox failure');}});try{const {a,p,r}=await f.start();p.status='authorized';assert.equal((await f.status(r.jobId)).status,'captured');assert.equal((await f.store.get('paymentAttempts',a.id)).emailPending,true);assert.equal(f.calls.capture,1);await f.service.tick(base);assert.equal((await f.store.get('paymentAttempts',a.id)).emailPending,false);assert.equal(f.calls.capture,1);assert.equal(calls,2);}finally{f.store.close();}
});
