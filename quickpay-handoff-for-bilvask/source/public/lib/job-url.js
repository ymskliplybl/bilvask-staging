export function jobSlug(job){
  const words=value=>String(value||'').toLowerCase().replaceAll('ð','d').replaceAll('þ','th').replaceAll('æ','ae').replaceAll('ø','o').normalize('NFKD').replace(/[\u0300-\u036f]/g,'').replace(/[^a-z0-9]+/g,'-').replace(/^-|-$/g,'');
  const base=[words(job.title).slice(0,90).replace(/-$/,''),words(job.company).slice(0,45).replace(/-$/,'')].filter(Boolean).join('-')||'starv';
  const suffix=words(job.id).replaceAll('-','');
  return base+'-'+suffix.slice(0,12);
}
export function jobPath(job){return job.canonicalPath||'/jobs/'+(job.slug||encodeURIComponent(job.id));}
