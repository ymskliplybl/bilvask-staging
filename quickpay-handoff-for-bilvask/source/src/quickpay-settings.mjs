// Admin overrides are encrypted at rest; Worker Secrets remain the defaults.
export async function quickpaySettings(store,env){
 const encoder=new TextEncoder(),record=()=>store.get('paymentSecrets','quickpay');
 async function key(){
  if(!env.PAYMENT_SETTINGS_KEY)throw new Error('Secure payment settings storage is not configured');
  return crypto.subtle.importKey('raw',await crypto.subtle.digest('SHA-256',encoder.encode(env.PAYMENT_SETTINGS_KEY)),{name:'AES-GCM'},false,['encrypt','decrypt']);
 }
 async function read(){
  const saved=await record();if(!saved)return {};
  try{return JSON.parse(new TextDecoder().decode(await crypto.subtle.decrypt({name:'AES-GCM',iv:Uint8Array.from(saved.iv),additionalData:encoder.encode('quickpay-settings-v1')},await key(),Uint8Array.from(saved.data))));}
  catch{throw new Error('Unable to read secure Quickpay settings');}
 }
 const defaults={apiKey:env.QUICKPAY_API_KEY||'',privateKey:env.QUICKPAY_PRIVATE_KEY||''},overrides=await read();
 return {
  read:()=>({...defaults,...overrides}),
  async save(values){
   const next={...await read()};let changed=false;
   for(const field of ['apiKey','privateKey']){
    const value=values[field];if(value===undefined||value==='')continue;
    if(typeof value!=='string'||value.trim().length<16||value.length>1024||/\s/.test(value.trim()))throw new Error('Invalid Quickpay key');
    next[field]=value.trim();changed=true;
   }
   if(!changed)return;
   const iv=crypto.getRandomValues(new Uint8Array(12)),data=await crypto.subtle.encrypt({name:'AES-GCM',iv,additionalData:encoder.encode('quickpay-settings-v1')},await key(),encoder.encode(JSON.stringify(next)));
   await store.put('paymentSecrets','quickpay',{iv:[...iv],data:[...new Uint8Array(data)]});
  }
 };
}
