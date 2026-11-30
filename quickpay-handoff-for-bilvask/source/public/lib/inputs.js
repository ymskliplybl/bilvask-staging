// Shared by the browser and API so forgiving input never bypasses validation.
export function websiteAddress(value) {
  let input=String(value||'').trim();
  if(!input)return '';
  if(input.startsWith('//'))input='https:'+input;
  else if(!/^[a-z][a-z\d+.-]*:/i.test(input))input='https://'+input;
  let url;
  try { url=new URL(input); } catch { throw Object.assign(new Error('Kanna leinkjuna. Skriva t.d. fyritoka.fo/starv.'),{field:'applicationUrl'}); }
  if(!['http:','https:'].includes(url.protocol)||!url.hostname.includes('.')||url.username||url.password){
    throw Object.assign(new Error('Skriva eina heimasíðu, t.d. fyritoka.fo/starv. Vit leggja https:// afturat.'),{field:'applicationUrl'});
  }
  return url.href;
}
export function emailAddress(value) {
  let input=String(value||'').trim().replace(/^mailto:/i,'');
  const wrapped=/^[^<>]*<([^<>]+)>$/.exec(input);
  return (wrapped?wrapped[1]:input).trim();
}
