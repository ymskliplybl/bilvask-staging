import {jobPath} from '../public/lib/job-url.js';
import {validateApplicationRoute} from '../public/lib/form-schema.js';
import {canonicalCategory} from './category-catalogue.mjs';
import { websiteAddress, emailAddress } from '../public/lib/inputs.js';
export const todayFaroe = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Atlantic/Faroe', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
export const dayCount = (start, end) => Math.round((Date.parse(`${end}T12:00:00Z`) - Date.parse(`${start}T12:00:00Z`)) / 86400000) + 1;
export function validDate(s) { return typeof s === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(s) && !Number.isNaN(Date.parse(`${s}T12:00Z`)) && new Date(`${s}T12:00Z`).toISOString().slice(0, 10) === s; }
export const isEmail = s => typeof s === 'string' && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(s) && s.length < 255;
export function publicState(job, today = todayFaroe()) {
  if(job.order?.test===true)return 'test';
  if (!['published', 'closed'].includes(job.status)) return job.status;
  if (job.status === 'closed') return 'closed';
  if (job.start > today) return 'scheduled';
  if (job.end < today || job.deadline && job.deadline < today) return 'expired';
  return 'active';
}
export const isPromoted = (j, today = todayFaroe()) => publicState(j, today) === 'active' && j.promoted && (!j.promotionStart || j.promotionStart <= today) && (!j.promotionEnd || j.promotionEnd >= today);
const normalize = s => String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/ð/g, 'd');
const bilingual = { developer: 'mennari', nurse: 'sjukrarokt', teacher: 'lærari', engineer: 'verk', marketing: 'marknadar', finance: 'roknskap', parttime: 'partidar', fulltime: 'fulltidar' };
export function searchJobs(jobs, params, today = todayFaroe()) {
  let q = normalize(params.get('q')).trim(); q = bilingual[q] || q;
  // OR within each multi-select; AND between separate groups.
  const selected = key => params.getAll(key).flatMap(value=>value.split('|')).filter(Boolean);
  let out = jobs.filter(j => publicState(j, today) === 'active').filter(j => ['areas', 'types', 'categories'].every(k => !selected(k).length || selected(k).some(v => j[k]?.some(value=>normalize(k==='categories'?canonicalCategory(value):value)===normalize(k==='categories'?canonicalCategory(v):v))))).filter(j => !params.get('company') || j.company === params.get('company')).filter(j => !params.get('remote') || j.workplace === 'Remote').filter(j => !q || normalize([j.title, j.englishTitle, j.company, j.description, ...j.categories].join(' ')).includes(q));
  const sort = params.get('sort') || (q ? 'relevance' : 'newest');
  out.sort((a, b) => sort === 'deadline' ? (a.deadline || '9999').localeCompare(b.deadline || '9999') : sort === 'relevance' && q ? Number(normalize(b.title).includes(q)) - Number(normalize(a.title).includes(q)) || b.created.localeCompare(a.created) : b.created.localeCompare(a.created));
  return out;
}
export function quote(job, settings, kind, code = '', productId = 'promotion', extras = []) {
  const days = dayCount(job.start, job.end);
  if (!validDate(job.start) || !validDate(job.end) || days < 1) throw new Error('Vel eitt gildugt tíðarskeið.');
  if (kind === 'free') {
    if (days > settings.freeMaxDays) throw new Error(`Ókeypis lýsing kann vera sjónlig í mesta lagi ${settings.freeMaxDays} dagar. Set teg í samband við okkum fyri longri tíð.`);
    return { days, net: 0, discount: 0, vat: 0, total: 0, percent: 0, product: 'Ókeypis lýsing', productId: 'free' };
  }
  const product = settings.products.find(p => p.id === productId && p.active);
  if (!product) throw new Error('Henda vøran er ikki tøk.');
  if (product.mode === 'addon') throw new Error('Vel eina høvuðsvøru fyrst.');
  const additional = [...new Set(Array.isArray(extras) ? extras : [])].map(id => settings.products.find(p => p.id === id && p.active && p.mode === 'addon'));
  if (additional.some(p => !p)) throw new Error('Eyka vøran er ikki tøk.');
  for(const selected of [product,...additional])if(Number(selected.maxDays)>0&&days>Number(selected.maxDays))throw new Error(selected.name+' kann vara í mesta lagi '+selected.maxDays+' dagar.');
  const date = todayFaroe();
  let percent = settings.globalDiscount && (!settings.discountStart || settings.discountStart <= date) && (!settings.discountEnd || settings.discountEnd >= date) ? Number(settings.globalDiscount) : 0;
  if (code) {
    if (!settings.codeEntry) throw new Error('Avsláttarkotur eru ikki virknar.');
    const c = settings.codes.find(c => c.code.toUpperCase() === code.trim().toUpperCase() && c.active && (!c.start || c.start <= date) && (!c.end || c.end >= date));
    if (!c) throw new Error('Avsláttarkotan er ikki gild.');
    percent = c.percent;
  }
  const amounts = [product,...additional].map(p => ({ ...p, amount: Math.round((p.id === 'promotion' ? settings.pricePerDay : p.price) * 100 * (p.basis === 'day' ? days : 1)) }));
  const net = amounts.reduce((sum,p) => sum+p.amount,0);
  const eligible = amounts.filter(p=>p.eligible).reduce((sum,p)=>sum+p.amount,0);
  const discount = Math.round(eligible * percent / 100);
  const vat = Math.round((net - discount) * settings.vat / 100);
  return { days, net, discount, vat, total: net - discount + vat, percent: eligible ? percent : 0, product: [product,...additional].map(p=>p.name).join(' + '), productId, extras: additional.map(p=>p.id) };
}
export function validateJob(data, { complete = true, taxonomies, allowPastStart = false } = {}) {
  const keys = ['title','company','companyWebsite','companyAddress','description','city','start','end','deadline','salary','workplace','applicationUrl','applicationEmail','primary','contactName','contactPhone','contactEmail','billingName','billingEmail','language'];
  const job = Object.fromEntries(keys.map(k => [k, String(data[k] || '').trim().slice(0, k === 'description' ? 40000 : 500)]));
  if(data.logoData){const logo=String(data.logoData);if(logo.length>180000||!/^data:image\/(png|jpeg|webp);base64,[A-Za-z0-9+/=]+$/.test(logo))throw new Error('Logo skal vera PNG, JPG ella WebP og minni enn 125 KB.');const bytes=Buffer.from(logo.split(',')[1],'base64');const valid=logo.startsWith('data:image/png;')&&bytes.subarray(0,8).equals(Buffer.from([137,80,78,71,13,10,26,10]))||logo.startsWith('data:image/jpeg;')&&bytes[0]===255&&bytes[1]===216||logo.startsWith('data:image/webp;')&&bytes.toString('ascii',0,4)==='RIFF'&&bytes.toString('ascii',8,12)==='WEBP';if(!valid)throw new Error('Ógild logomynd.');job.logoData=logo;}else job.logoData='';
  job.applicationUrl=websiteAddress(job.applicationUrl);
  job.companyWebsite=websiteAddress(job.companyWebsite);
  for(const key of ['applicationEmail','contactEmail','billingEmail'])job[key]=emailAddress(job[key]);
  for (const k of ['areas', 'types', 'categories']) job[k] = [...new Set(Array.isArray(data[k]) ? data[k].map(v=>k==='categories'?canonicalCategory(v):v).filter(v => taxonomies?.[k]?.includes(v)) : [])];
  if (!isEmail(job.contactEmail)) throw new Error('Skriva eina gilda teldupostadressu.');
  if (!complete) return job;
  if (!job.title || !job.company || !job.description || !job.contactName || !job.contactPhone) throw new Error('Útfyll starvsheiti, fyritøku, lýsing og samskiftisupplýsingar.');
  if (!job.areas.length || !job.types.length || !job.categories.length) throw new Error('Vel øki, slag og bólk.');
  if (!validDate(job.start) || !validDate(job.end) || dayCount(job.start, job.end) < 1) throw new Error('Vel gildar byrjunar- og endadagar.');
  if (!allowPastStart && job.start < todayFaroe()) throw new Error('Byrjan kann ikki vera farin.');
  if (job.deadline && (!validDate(job.deadline) || job.end > job.deadline)) throw new Error('Lýsingin kann ikki enda eftir umsóknarfreistina.');
  if (job.applicationEmail && !isEmail(job.applicationEmail)) throw new Error('Umsóknar telduposturin er ikki gildur.');
  validateApplicationRoute(job);
  return job;
}
export function publicJob(j, fields = []) {
  const { contactName, contactPhone, contactEmail, billingName, billingEmail, order, pending, customFields, trusted, closeRequested, publicationHistory, promotionPurchases, requestedPromotion, expiryReminderPeriod, reviewReason, privacyAcknowledgement, termsAcknowledgement, ...out } = j;
  const publicFields=fields.filter(f=>f.key.startsWith('custom_')&&f.visible&&f.public&&customFields?.[f.key]!==undefined&&customFields[f.key]!=='').map(f=>({label:f.label,value:customFields[f.key]}));
  return { ...out, canonicalPath:jobPath(j), publicFields, state: publicState(j), promoted: isPromoted(j) };
}
