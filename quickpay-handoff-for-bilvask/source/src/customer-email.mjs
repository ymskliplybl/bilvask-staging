import {alertFilterDetails} from './job-alerts.mjs';
import {effectiveNotifications,renderNotification} from './notifications.mjs';

import {todayFaroe} from './domain.mjs';

const hash=async text=>Buffer.from(await crypto.subtle.digest('SHA-256',new TextEncoder().encode(text))).toString('hex');

const token=()=>crypto.randomUUID()+crypto.randomUUID().replaceAll('-','');

const escape=s=>String(s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

export function createCustomerEmail(store,{binding,from='',enabled=false,sendAfter=''}={}){

 const available=()=>Boolean(enabled&&binding&&from);

 async function mail(to,subject,link,kind,title='',options={}){

  const config=await store.get('settings','main')||{},template=effectiveNotifications(config.notifications).find(t=>t.id===kind);

  if(template?.active===false)return null;

  const language=options.language==='en'?'en':'fo',values={subject,title,link,details:options.details||(options.alert?alertFilterDetails(options.alert):'')},id=options.eventId||crypto.randomUUID();

  const existing=await store.get('outbox',id);if(existing)return existing;

  const renderedSubject=template?renderNotification(language==='en'?template.subjectEn:template.subject,values):subject;

  let body=template?renderNotification(language==='en'?template.bodyEn:template.body,values):subject+'\n'+link;

  if(kind.startsWith('alert-')&&values.details&&!body.includes(values.details))body+='\n\n'+values.details;

  const row={id,to:template?.group==='Admin'?template.recipient:to,subject:(options.test?'[TEST] ':'')+renderedSubject,body:(options.test?(language==='en'?'TEST MODE — no real money transferred.\n\n':'ROYNDARSTØÐA — eingin veruligur peningur fluttur.\n\n'):'')+body,link,kind,jobId:options.jobId,alertId:options.alert?.id,alertCursor:options.alertCursor,language,created:new Date().toISOString(),mode:'transactional',delivery:'queued',expires:options.expires||Date.now()+86400000};

  if(!row.to)return null;

  await store.insertIfMissing('outbox',id,row);return store.get('outbox',id);

 }

 async function management(job,base,kind='management',subject='Halt fram við tínari starvslýsing',options={}){

  if(options.eventId&&await store.get('outbox',options.eventId))return;

  const value=token(),expires=Date.now()+86400000;

  await store.put('tokens',await hash(value),{jobId:job.id,email:job.contactEmail,expires});

  const en=job.language==='en',details=job.status==='screening'?(en?'Your email is confirmed. Your free advert awaits Admin approval.':'Telduposturin er váttaður. Ókeypis lýsingin bíðar eftir góðkenning.'):job.status==='draft'?(en?'Your draft is saved and is not published.':'Uppskotið er goymt og er ikki útgivið.'):job.status==='awaiting_payment'?(en?'Your advert awaits verified payment and is not published.':'Lýsingin bíðar eftir váttaðum gjaldi og er ikki útgivin.'):(en?'View your advert and its current status below.':'Sí lýsingina og verandi støðu niðanfyri.');

  return mail(job.contactEmail,subject,`${base}/manage?token=${value}&lang=${job.language==='en'?'en':'fo'}`,kind,job.title,{language:job.language,jobId:job.id,expires,details,...options});

 }

 async function verification(job,base,options={}){

  if(options.eventId&&await store.get('outbox',options.eventId))return;

  const value=token(),expires=Date.now()+86400000;

  await store.put('verify',await hash(value),{jobId:job.id,email:job.contactEmail,expires});

  return mail(job.contactEmail,'Vátta tín teldupost',`${base}/verify?token=${value}&lang=${job.language==='en'?'en':'fo'}`,'listing-verification',job.title,{language:job.language,jobId:job.id,expires,...options});

 }

 async function captured(job,attempt,base){

  // Do not retroactively email historical test/customer records.

  if(!job.customerEmailJourney)return;

  const en=job.language==='en',amount=new Intl.NumberFormat(en?'en-GB':'fo-FO',{style:'currency',currency:'DKK'}).format(attempt.total/100);

  const publication=attempt.test?(en?'This is a test advert and is not publicly listed.':'Hetta er ein royndarlýsing og verður ikki víst alment.'):job.status!=='published'?(en?'The advert is not published. Contact support for assistance.':'Lýsingin er ikki útgivin. Set teg í samband við okkum.'):job.start>todayFaroe()?(en?'Approved; publication starts on '+job.start+'.':'Góðkend; lýsingin verður víst frá '+job.start+'.'):(en?'Your advert is approved and published.':'Lýsingin er góðkend og útgivin.');

  await management(job,base,'payment-received','Gjald váttað',{eventId:'payment-email:'+attempt.id,test:attempt.test,details:`${en?'Amount':'Upphædd'}: ${amount}\n${en?'Payment reference':'Gjaldstilvísing'}: ${attempt.reference}\n${publication}`});

  await mail('','Gjald váttað',base+'/admin?section=payments','admin-payment',job.title,{eventId:'admin-payment-email:'+attempt.id,jobId:job.id,test:attempt.test,details:`${amount}\n${attempt.provider||'Quickpay'}: ${attempt.reference}\n${publication}`});

 }

 async function deliver(){

  if(!available())return {configured:false,sent:0};

  let sent=0;

  for(const row of (await store.list('outbox')).filter(r=>r.mode==='transactional'&&r.delivery==='queued'&&(!sendAfter||r.created>=sendAfter)).slice(0,20)){

   if(row.kind==='alert-digest'){const alert=await store.get('alerts',row.alertId);if(!alert?.verified||alert.suppressed){await store.compareAndSwap('outbox',row.id,row,{...row,delivery:'suppressed'});continue;}}

   const claimed={...row,delivery:row.expires<Date.now()?'expired':'sending',attemptedAt:new Date().toISOString()};

   if(!await store.compareAndSwap('outbox',row.id,row,claimed)||claimed.delivery==='expired')continue;

   try{

    const bodyHtml=row.body.split('\n\n').map(p=>{
     let content=escape(p).replaceAll('\n','<br>');
     if(row.kind==='alert-digest')content=content.replace(/https?:\/\/[^\s<]+/g,url=>{try{return new URL(url.replaceAll('&amp;','&')).origin===new URL(row.link).origin?'<a href="'+url+'">'+url+'</a>':url;}catch{return url;}});
     return '<p>'+content+'</p>';
    }).join('');
    const result=await binding.send({from:{email:from,name:'Starvsportal'},to:row.to,replyTo:'support@example.invalid',subject:row.subject,text:row.body,html:`<div lang="${row.language}" style="font-family:Arial,sans-serif;max-width:600px;margin:auto;line-height:1.6"><h2>Starvsportal</h2><h3>${escape(row.subject)}</h3>${bodyHtml}${row.link?`<p><a href="${escape(row.link)}">${row.kind==='listing-verification'?(row.language==='en'?'Verify email address':'Vátta teldupostadressuna'):row.jobId?(row.language==='en'?'Manage your advert':'Umsit lýsingina'):(row.language==='en'?'Open secure link':'Opna trygga leinkju')}</a></p>`:''}<hr><p>support@example.invalid</p></div>`});

    await store.put('outbox',row.id,{...claimed,delivery:'accepted',messageId:result.messageId,acceptedAt:new Date().toISOString()});sent++;

   }catch(error){await store.put('outbox',row.id,{...claimed,delivery:'failed',errorCode:String(error.code||'SEND_UNCONFIRMED').slice(0,80)});}

  }

  return {configured:true,sent};

 }

 async function invoiceArranged(job,base,test,customerNote){
  const en=job.language==='en',order=job.order;
  const amount=new Intl.NumberFormat(en?'en-GB':'fo-FO',{style:'currency',currency:'DKK'}).format(order.total/100);
  await mail(job.billingEmail||job.contactEmail,'Rokning avtalað','','invoice-arranged',job.title,{
   language:job.language,jobId:job.id,
   eventId:'invoice-arranged:'+job.id,test,
   details:(en?'Amount: ':'Upphædd: ')+amount+'\n'+(en?'Billing reference: ':'Rokningartilvísing: ')+order.invoiceReference
    +(typeof customerNote==='string'&&customerNote.trim()?'\n\n'+(en?'Note: ':'Viðmerking: ')+customerNote.trim().slice(0,1000):'')
  });
 }
 return {mail,management,verification,captured,invoiceArranged,deliver,available};

}

