import {searchJobs,publicState} from './domain.mjs';
import {jobPath} from '../public/lib/job-url.js';
const tidy=value=>String(value||'').replace(/[\r\n\t]+/g,' ').trim().slice(0,200);
export function normalizeAlertFilters(input={},taxonomy={}){
 if(!input||typeof input!=='object'||Array.isArray(input)||Object.keys(input).some(key=>!['q','areas','types','categories'].includes(key)))throw Error('Invalid job-alert filters.');
 const filters={q:input.q??''};if(typeof filters.q!=='string'||filters.q.length>200)throw Error('Invalid search keywords.');
 filters.q=tidy(filters.q);
 for(const key of ['areas','types','categories']){const values=input[key]??[];if(!Array.isArray(values)||values.length>30||values.some(value=>typeof value!=='string'||!taxonomy[key]?.includes(value)))throw Error('Invalid job-alert '+key+'.');filters[key]=[...new Set(values)];}
 return filters;
}
export function alertFilterDetails(alert){
 const en=alert.language==='en',f=alert.filters||{},rows=[en?'Your saved job alert':'Tín starvsvakt'];
 if(tidy(f.q))rows.push((en?'Keywords: ':'Leitiorð: ')+tidy(f.q));
 for(const [key,fo,label,all]of [['areas','Øki','Area',en?'All Faroe Islands':'Allar Føroyar'],['types','Starvsslag','Employment type',en?'All employment types':'Øll starvssløg'],['categories','Starvsbólkar','Job categories',en?'All categories':'Allir starvsbólkar']]){
  const chosen=Array.isArray(f[key])?f[key].map(tidy).filter(Boolean).slice(0,30).join(', '):'';
  rows.push((en?label:fo)+': '+(chosen||all));
 }
 rows.push((en?'Frequency: ':'Títtleiki: ')+(alert.frequency==='weekly'?(en?'Weekly':'Hvørja viku'):(en?'Daily':'Hvønn dag')));
 return rows.join('\n');
}
const hash=async value=>Buffer.from(await crypto.subtle.digest('SHA-256',new TextEncoder().encode(value))).toString('hex');
function calendar(now){const parts=Object.fromEntries(new Intl.DateTimeFormat('en-GB',{timeZone:'Atlantic/Faroe',year:'numeric',month:'2-digit',day:'2-digit',weekday:'long',hour:'2-digit',minute:'2-digit',hourCycle:'h23'}).formatToParts(new Date(now)).map(p=>[p.type,p.value]));return {day:`${parts.year}-${parts.month}-${parts.day}`,weekday:parts.weekday,time:`${parts.hour}:${parts.minute}`};}
export function createJobAlerts(store,{mail,now=Date.now}={}){
 return {async tick(origin){
  const time=now(),stamp=new Date(time).toISOString(),local=calendar(time),settings=await store.get('settings','main')||{};
  const active=(await store.list('jobs')).filter(j=>!j.hidden&&publicState(j,local.day)==='active');
  let activation=await store.get('meta','alertDigestActivation');
  if(!activation?.ready){
   const claim={ready:false,leaseUntil:time+300000,owner:crypto.randomUUID()};
   const owned=activation?activation.leaseUntil<time&&await store.compareAndSwap('meta','alertDigestActivation',activation,claim):await store.insertIfMissing('meta','alertDigestActivation',claim);
   if(!owned)return {queued:0};
   for(const job of active)await store.insertIfMissing('alertPublications',job.id,{id:job.id,observedAt:stamp,excluded:true});
   await store.compareAndSwap('meta','alertDigestActivation',claim,{ready:true,created:stamp});
   return {queued:0,initialized:true};
  }
  for(const job of active)await store.insertIfMissing('alertPublications',job.id,{id:job.id,observedAt:stamp,excluded:false});
  const publications=new Map((await store.list('alertPublications')).map(row=>[row.id,row]));let queued=0;
  const due=/^\d{2}:\d{2}$/.test(settings.alertTime||'')?settings.alertTime:'08:00';
  if(local.time<due)return {queued};
  for(const alert of await store.list('alerts')){
   if(!alert.verified||alert.suppressed||alert.lastDigestDay===local.day||alert.frequency==='weekly'&&local.weekday!==(settings.weeklyDay||'Monday'))continue;
   const cutoff=alert.lastDigestAt||alert.baseline||new Date(alert.created).toISOString(),params=new URLSearchParams({sort:'newest'}),f=alert.filters||{};
   if(!Number.isFinite(Date.parse(cutoff)))continue;
   if(f.q)params.set('q',tidy(f.q));for(const key of ['areas','types','categories'])for(const value of Array.isArray(f[key])?f[key]:[])params.append(key,tidy(value));
   let cursor=stamp;
   const jobs=searchJobs(active,params,local.day).filter(job=>{const row=publications.get(job.id);return row&&!row.excluded&&row.observedAt>cutoff&&row.observedAt<=stamp;});
   if(jobs.length){
    const token=crypto.randomUUID()+crypto.randomUUID().replaceAll('-','');await store.put('alertTokens',await hash(token),{alertId:alert.id,expires:time+30*86400000});
    const en=alert.language==='en',search=new URL('/',origin);search.searchParams.set('lang',en?'en':'fo');for(const [key,value]of params)if(key!=='sort')search.searchParams.append(key,value);
    const details=alertFilterDetails(alert)+'\n\n'+(en?`${jobs.length} new matching jobs:`:`${jobs.length} nýggj størv samsvara við leitingina:`)+'\n\n'+jobs.slice(0,50).map(j=>`- ${tidy(j.title)} — ${tidy(j.company)}\n  ${(j.areas||[]).map(tidy).join(', ')}${j.deadline?' · '+(en?'Deadline: ':'Freist: ')+tidy(j.deadline):''}\n  ${origin+jobPath(j)}?lang=${en?'en':'fo'}`).join('\n\n')+'\n\n'+(en?'View matching jobs: ':'Sí samsvarandi størv: ')+search.href;
    const queuedMail=await mail(alert.email,en?'New jobs matching your alert':'Nýggj størv til tína starvsvakt',`${origin}/alerts/manage?token=${token}&lang=${en?'en':'fo'}`,'alert-digest','',{language:alert.language,alert,details,alertCursor:stamp,eventId:`alert-digest:${alert.id}:${local.day}`});cursor=queuedMail.alertCursor||stamp;queued++;
   }
   await store.compareAndSwap('alerts',alert.id,alert,{...alert,lastDigestDay:local.day,lastDigestAt:cursor});
  }
  return {queued};
 }};
}
