export const notificationDefaults = [

 ['listing-verification','Bíleggjari','Váttað tína starvslýsing',true],

 ['management','Bíleggjari','Halt fram við tínari starvslýsing',true],

 ['alert-verification','Starvsvakt','Váttað tína starvsvakt',true],

 ['alert-management','Starvsvakt','Starvsvaktin er klár',true],
 ['alert-digest','Starvsvakt','Nýggj størv til tína starvsvakt',true],

 ['admin-new-job','Admin','Nýggj starvslýsing: {{title}}',false],

 ['listing-approved','Bíleggjari','Lýsingin er góðkend: {{title}}',false],

 ['invoice-arranged','Bíleggjari','Rokning avtalað: {{title}}',false],
 ['payment-received','Bíleggjari','Gjald er skrásett: {{title}}',false],

 ['listing-rejected','Bíleggjari','Lýsing skal rættast: {{title}}',false],

 ['expiry-reminder','Bíleggjari','Lýsingin gongur út um tríggjar dagar: {{title}}',false],

 ['admin-payment','Admin','Inngjald móttikið: {{title}}',false]

].map(([id,group,subject,required])=>({id,group,subject,required,active:true,body:'{{subject}}\n\n{{title}}\n{{link}}',recipient:group==='Admin'?'support@example.invalid':''}));

const journeyCopy={
 'alert-verification':['Vátta tína starvsvakt','Vátta teldupostadressuna fyri at virkja starvsvaktina:\n{{link}}\n\n{{details}}','Verify your job alert','Confirm your email address to activate your job alert:\n{{link}}\n\n{{details}}'],
 'alert-management':['Starvsvaktin er klár','Tín starvsvakt er virkin.\n\n{{details}}\n\nUmsit ella steðga starvsvaktunum:\n{{link}}','Your job alert is ready','Your job alert is active.\n\n{{details}}\n\nManage or unsubscribe from job alerts:\n{{link}}'],
 'alert-digest':['Nýggj størv til tína starvsvakt','{{details}}\n\nUmsit ella steðga starvsvaktunum:\n{{link}}','New jobs matching your alert','{{details}}\n\nManage or unsubscribe from job alerts:\n{{link}}'],

 'admin-new-job':['Nýggj starvslýsing: {{title}}','{{subject}}\n\n{{title}}\n{{details}}\n\nOpna umsitingina:\n{{link}}','New job advert: {{title}}','{{subject}}\n\n{{title}}\n{{details}}\n\nOpen Admin:\n{{link}}'],

 'admin-payment':['Gjald váttað: {{title}}','{{title}}\n\n{{details}}\n\nSí gjald og lýsing í umsitingini:\n{{link}}','Payment confirmed: {{title}}','{{title}}\n\n{{details}}\n\nView the payment and advert in Admin:\n{{link}}'],

 'listing-verification':[

  'Vátta teldupostin til tína starvslýsing',

  'Takk fyri starvslýsingina: {{title}}.\n\nVátta teldupostadressuna við hesi leinkju (galdandi í 24 tímar):\n{{link}}\n\nÓkeypis lýsingar fara síðani til góðkenningar. Kortgjald verður váttað fyri seg og er ikki teldupostváttan. Eingin brúkarastovna er neyðug.\n\nUm tú ikki hevur stovnað lýsingina, kanst tú síggja burtur frá hesum telduposti.',

  'Verify the email for your job advert',

  'Thank you for your job advert: {{title}}.\n\nConfirm your email address using this link (valid for 24 hours):\n{{link}}\n\nFree adverts then await approval. Card payment is verified separately and does not verify your email address. No account is needed.\n\nIf you did not create this advert, you can ignore this email.'

 ],

 'management':['Umsit tína starvslýsing: {{title}}','{{details}}\n\nOpna og umsita tína starvslýsing við hesi privatu leinkju:\n{{link}}\n\nTú kanst síggja uppskot, rætta lýsingina og biðja um steinging, alt eftir støðuni. Leinkjan er galdandi í 24 tímar. Eingin brúkarastovna ella loyniorð er neyðugt. Deil ikki leinkjuna. Bið um nýggja leinkju á umsitingarsíðuni, um hon er útgingin.','Manage your job advert: {{title}}','{{details}}\n\nOpen and manage your job advert using this private link:\n{{link}}\n\nYou can preview, edit and request closure, depending on its status. The link is valid for 24 hours. No account or password is needed. Do not share the link. Request a fresh link on the management page if it expires.'],

 'listing-approved':['Lýsingin er góðkend: {{title}}','Tín starvslýsing er góðkend. Hon verður víst sambært valda tíðarskeiðinum.\n\nUmsit lýsingina (privat leinkja, galdandi í 24 tímar):\n{{link}}','Your advert is approved: {{title}}','Your job advert is approved. It will be visible according to its selected dates.\n\nManage the advert (private link, valid for 24 hours):\n{{link}}'],

 'invoice-arranged':['Rokning avtalað: {{title}}','Vit hava avtalað, at tú rindar fyri starvslýsingina við rokning.\n{{details}}\n\nRokningin verður send fyri seg. Tú skalt ikki rinda við korti.','Invoice arranged: {{title}}','We’ve agreed to bill you by invoice for your job advert.\n{{details}}\n\nWe’ll send the invoice separately. You do not need to pay by card.'],
 'payment-received':['Gjald váttað: {{title}}','Gjald fyri tína starvslýsing er váttað.\n{{details}}\n\nUmsit lýsingina og vátta teldupostadressuna við hesi privatu leinkju (galdandi í 24 tímar):\n{{link}}\n\nEingin brúkarastovna ella loyniorð er neyðugt. Deil ikki leinkjuna.','Payment confirmed: {{title}}','Payment for your job advert is confirmed.\n{{details}}\n\nManage the advert and confirm your email address using this private link (valid for 24 hours):\n{{link}}\n\nNo account or password is needed. Do not share the link.'],

 'listing-rejected':['Lýsing skal rættast: {{title}}','Lýsingin krevur rætting.\n{{subject}}\n\nOpna tína privatu umsitingarleinkju (galdandi í 24 tímar):\n{{link}}','Your advert needs attention: {{title}}','Your advert needs attention.\n{{subject}}\n\nOpen your private management link (valid for 24 hours):\n{{link}}'],

 'expiry-reminder':['Lýsingin gongur út um tríggjar dagar: {{title}}','Tín starvslýsing nærkast endadegnum.\n\nSí tíðarskeið og umsitingarmøguleikar her (privat leinkja, galdandi í 24 tímar):\n{{link}}','Your advert expires in three days: {{title}}','Your job advert is approaching its end date.\n\nView the dates and available management options here (private link, valid for 24 hours):\n{{link}}']

};

export function effectiveNotifications(saved=[]){return notificationDefaults.map(base=>{

 const old=saved.find(t=>t.id===base.id)||{},copy=journeyCopy[base.id];

 const generic=!old.body||old.body==='{{subject}}\n\n{{title}}\n{{link}}';

 return {...base,...old,...(copy?{subject:generic?copy[0]:old.subject||copy[0],body:generic?copy[1]:old.body,subjectEn:old.subjectEn||copy[2],bodyEn:old.bodyEn||copy[3]}:{subjectEn:old.subjectEn||base.subject,bodyEn:old.bodyEn||base.body})};

});}

export function renderNotification(template,values){return String(template).replace(/\{\{(\w+)\}\}/g,(_,key)=>String(values[key]??''));}

export function validateNotifications(input){if(!Array.isArray(input)||input.length!==notificationDefaults.length)throw new Error('Ógild teldupostuppseting.');return notificationDefaults.map(base=>{const row=input.find(t=>t.id===base.id);if(!row||!String(row.subject||'').trim()||!String(row.body||'').trim())throw new Error('Heiti og innihald skulu útfyllast.');for(const text of [row.subject,row.body,row.subjectEn||'',row.bodyEn||''])if(String(text).length>10000||[...String(text).matchAll(/\{\{(\w+)\}\}/g)].some(m=>!['subject','title','link','details'].includes(m[1])))throw new Error('Nýt bert {{subject}}, {{title}}, {{link}} og {{details}}.');if(base.group==='Admin'&&!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(row.recipient||''))throw new Error('Ógild móttakaraadressa.');return {...base,subject:String(row.subject),body:String(row.body),subjectEn:String(row.subjectEn||''),bodyEn:String(row.bodyEn||''),recipient:base.group==='Admin'?row.recipient:'',active:base.required?true:Boolean(row.active)};});}

