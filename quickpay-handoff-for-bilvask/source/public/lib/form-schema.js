const core = (key,label,type,group,required=false,extra={}) => ({key,label,type,group,required,visible:true,...extra});
export const baseFields = [
  core('title','Starvsheiti','text','Um starvið',true,{protected:true,placeholder:'T.d. KT-mennari til eitt skapandi toymi'}),
  core('description','Starvslýsing','richtext','Um starvið',true,{protected:true}),
  core('areas','Øki','taxonomy','Um starvið',true,{protected:true}),
  core('types','Starvsslag','taxonomy','Um starvið',true,{protected:true}),
  core('categories','Starvsbólkur','taxonomy','Um starvið',true,{protected:true}),
  core('city','Arbeiðsstaður / Bústaður','text','Um starvið'),
  core('workplace','Arbeiðsháttur','select','Um starvið',false,{options:['Ikki upplýst','Á arbeiðsplássinum','Hybrid','Remote']}),
  core('salary','Løn','text','Um starvið',false,{placeholder:'T.d. sambært sáttmála'}),
  core('company','Navn á fyritøkuni','text','Fyritøka & umsókn',true,{protected:true}),
  core('companyWebsite','Heimasíða hjá fyritøkuni','url','Fyritøka & umsókn',false,{help:'Valfrítt. T.d. fyritoka.fo.'}),
  core('companyAddress','Bústaður hjá fyritøkuni','text','Fyritøka & umsókn',false,{help:'Valfrítt. Verður víst á lýsingini. Hetta er ikki rokningarbústaður.'}),
  core('applicationEmail','Umsóknar teldupostur','email','Fyritøka & umsókn'),
  core('applicationUrl','Umsóknarleinkja','url','Fyritøka & umsókn'),
  core('primary','Fremsta umsóknarleið','select','Fyritøka & umsókn',true,{protected:true,options:['email','url','other'],optionLabels:['Teldupostur','Umsóknarleinkja','Annað'],help:'Vel teldupost ella umsóknarleinkju og fyll samsvarandi felt út. Um hvørki er viðkomandi, vel Annað og greið frá umsóknarleiðini í starvslýsingini.'}),
  core('start','Sjónlig frá','date','Tíðarskeið',true,{protected:true}),
  core('end','Sjónlig til','date','Tíðarskeið',true,{protected:true}),
  core('deadline','Umsóknarfreist','date','Tíðarskeið'),
  core('contactName','Navn','text','Bíleggjari',true,{protected:true,private:true}),
  core('contactPhone','Telefon','tel','Bíleggjari',true,{protected:true,private:true}),
  core('contactEmail','Teldupostur til umsiting','email','Bíleggjari',true,{protected:true,private:true}),
  core('language','Mál','select','Bíleggjari',false,{options:['fo','en'],optionLabels:['Føroyskt','English'],private:true})
];
export const customTypes = ['text','textarea','number','select','checkbox'];
export function normalizeFields(input=[]) {
  if(!Array.isArray(input)||input.length>80)throw new Error('Frymilin kann í mesta lagi hava 80 felt.');
  const keys=new Set();
  const out=input.map(f=>{
    if(!f||typeof f.key!=='string'||keys.has(f.key))throw new Error('Felt skulu hava hvør sín fasta lykil.');
    keys.add(f.key);
    const base=baseFields.find(b=>b.key===f.key);
    if(!base&&!/^custom_[a-z0-9_]{1,45}$/.test(f.key))throw new Error('Ógildur feltlykill.');
    const type=base?.type||f.type;
    if(!base&&!customTypes.includes(type))throw new Error('Vel eitt kent feltslag.');
    const field={...base,key:f.key,type,label:String(f.label||base?.label||'').trim().slice(0,120),group:String(f.group||base?.group||'Eyka upplýsingar').trim().slice(0,80),help:String(f.help||'').slice(0,500),required:Boolean(f.required),visible:f.visible!==false,public:!base&&Boolean(f.public)};
    if(!field.label||!field.group)throw new Error('Heiti og bólkur skulu útfyllast.');
    if(base?.protected){field.required=true;field.visible=true;field.protected=true;}
    if(f.key==='primary')field.help=base.help;
    if(field.required&&!field.visible)throw new Error(`${field.label}: eitt kravt felt kann ikki vera fjalt.`);
    if(type==='select'){
      field.options=base?.options||[...new Set((Array.isArray(f.options)?f.options:[]).map(s=>String(s).trim().slice(0,120)).filter(Boolean))].slice(0,50);
      if(!field.options.length)throw new Error(`${field.label}: legg valmøguleikar afturat.`);
    }
    return field;
  });
  for(const base of baseFields)if(!keys.has(base.key))out.push({...base,public:false});
  if(!out.some(f=>['applicationEmail','applicationUrl'].includes(f.key)&&f.visible))throw new Error('Minst ein umsóknarleið skal vera sjónlig.');
  return out;
}
export function validateFormAnswers(data,fields,{complete=true}={}){
  const answers={};
  for(const f of fields){
    const custom=f.key.startsWith('custom_');
    const value=custom?data.customFields?.[f.key]:data[f.key];
    if(!f.visible){continue;}
    const empty=value===undefined||value===null||value===''||value===false||Array.isArray(value)&&!value.length;
    if(complete&&f.required&&empty)throw new Error(`Útfyll: ${f.label}.`);
    if(empty){if(custom)answers[f.key]=f.type==='checkbox'?false:'';continue;}
    if(custom){
      if(f.type==='checkbox') {if(typeof value!=='boolean')throw new Error(`Ógilt svar: ${f.label}.`);answers[f.key]=value;}
      else if(f.type==='number'){const n=Number(value);if(!Number.isFinite(n)||Math.abs(n)>1e12)throw new Error(`Skriva eitt gilt tal: ${f.label}.`);answers[f.key]=n;}
      else {const v=String(value).trim();if(v.length>(f.type==='textarea'?5000:500))throw new Error(`Svarið er ov langt: ${f.label}.`);if(f.type==='select'&&!f.options.includes(v))throw new Error(`Vel ein gildan møguleika: ${f.label}.`);answers[f.key]=v;}
    }
  }
  return answers;
}

export function validateApplicationRoute(job){
  if(!['email','url','other'].includes(job.primary))throw new Error('Vel fremstu umsóknarleið.');
  if(job.primary==='email'&&!job.applicationEmail)throw new Error('Legg inn umsóknarteldupost, ella vel aðra umsóknarleið.');
  if(job.primary==='url'&&!job.applicationUrl)throw new Error('Legg inn umsóknarleinkju, ella vel aðra umsóknarleið.');
}
