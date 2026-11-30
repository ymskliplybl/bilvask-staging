// Browser-only demonstration. No requests, booking endpoint, payment, or account handling.
const presentation=window.bilvaskPresentation;
const isFleet=!!presentation.fleet;
const sectionHref=hash => presentation.front || isFleet ? hash : presentation.home+hash;
const form=document.querySelector('#booking-form');
if(form){
  const result=document.querySelector('#draft-result'),service=form.elements.service;
  const key=isFleet?'bilvask-wp-fleet-demo-v1':'bilvask-wp-private-demo-v1';
  const plan=form.elements.plan;
  const products=[...document.querySelectorAll('.wash-product')].map(card=>{
    const name=card.querySelector('h3')?.textContent.trim();
    const priceNodes=card.querySelectorAll('.product-prices strong');
    return {name,single:priceNodes[0]?.textContent.trim(),monthly:priceNodes[1]?.textContent.trim()};
  });
  if(plan)products.forEach((p,i)=>['single','monthly'].forEach(kind=>{const o=document.createElement('option');o.value=i+'-'+kind;o.textContent=p.name+' — '+(kind==='single'?'einstakt vask':'mánaðarligt hald')+' — '+p[kind];plan.append(o);}));
  const localDate=new Intl.DateTimeFormat('sv-SE',{timeZone:'Atlantic/Faroe',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());
  if(form.elements.date)form.elements.date.min=localDate;
  function values(){return Object.fromEntries([...new FormData(form)].map(([k,v])=>[k,String(v)]));}
  function save(){try{localStorage.setItem(key,JSON.stringify(values()));}catch{}result.hidden=true;}
  function update(){
    document.querySelector('#fleet-fields').hidden=!isFleet;
    document.querySelector('#private-fields').hidden=isFleet;
    ['fleetSize','term'].forEach(k=>form.elements[k].disabled=!isFleet);
    ['vehicle','date'].forEach(k=>form.elements[k].disabled=isFleet);
    if(plan){document.querySelector('#plan-field').hidden=service.value!=='exterior';plan.disabled=service.value!=='exterior';}
    const selected=plan?.selectedOptions[0];
    document.querySelector('#estimate').textContent=isFleet?
      form.elements.fleetSize.value+' bilar · '+form.elements.term.value+' ára sáttmáli. Prísur og treytir verða váttað í tilboðnum.':
      plan&&!plan.disabled&&plan.value?selected.textContent+'. Mvg. og endaligar treytir verða staðfestar áðrenn keyp. Eingin bílegging ella keyp verður gjørt her.':
      'Prísur og tíð verða avtalað eftir bilslagi og tørvi. Hetta er bert eitt uppkast.';
  }
  if(isFleet)service.value='fleet';
  try{const data=JSON.parse(localStorage.getItem(key));if(data&&typeof data==='object')Object.entries(data).forEach(([k,v])=>{const f=form.elements.namedItem(k);if(f&&typeof v==='string'&&(f.tagName!=='SELECT'||[...f.options].some(o=>o.value===v)))f.value=v;});}catch{}
  form.addEventListener('input',()=>{update();save();});form.addEventListener('change',()=>{update();save();});
  form.addEventListener('submit',event=>{
    event.preventDefault();if(!form.reportValidity())return;save();result.replaceChildren();
    const strong=document.createElement('strong');strong.textContent='Títt uppkast er klárt';result.append(strong);
    const add=text=>{const p=document.createElement('p');p.textContent=text;result.append(p);};
    add(service.selectedOptions[0].textContent);add(document.querySelector('#estimate').textContent);
    if(form.elements.date?.value&&!isFleet)add('Ynsktur dagur: '+form.elements.date.value);
    for(const field of ['company','contactName','notes'])if(form.elements[field]?.value)add(form.elements[field].value);
    add('Goymt í hesum kaganum. Einki er sent, og eingin tíð, keyp ella sáttmáli er staðfestur.');result.hidden=false;
  });
  document.querySelector('#clear-draft').addEventListener('click',()=>{try{localStorage.removeItem(key);}catch{}form.reset();if(isFleet)service.value='fleet';update();result.textContent='Títt goymda uppkast er strikað.';result.hidden=false;});
  // Presentation transfers selections; fleet calculation itself remains in its dedicated plugin.
  document.querySelectorAll('[data-bilvask-fleet] a[href="#fyrispurningur"]').forEach(a=>a.addEventListener('click',event=>{
    const root=a.closest('[data-bilvask-fleet]'),size=root.querySelector('[data-fleet-size]');if(!size.reportValidity()){event.preventDefault();return;}
    form.elements.fleetSize.value=size.value;form.elements.term.value=root.querySelector('input[type=radio]:checked').value;update();save();
  }));
  update();
}

const mobileIcons = {
  wash: '<path d="M4 14 7 7h10l3 7M3 14h18v6H3zM6 20v2m12-2v2M6 17h3m6 0h3M12 2v2m-6-1 1 2m11-2-1 2"/>',
  price: '<rect x="5" y="3" width="14" height="19" rx="2"/><path d="M8 7h8M8 11h1m3 0h1m3 0h.1M8 15h1m3 0h1m3 0h.1M8 19h1m3 0h1m3 0h.1"/>',
  phone: '<path d="M7 3 3 6c0 7 8 15 15 15l3-4-5-3-2 2c-3-1-5-3-6-6l2-2z"/>',
  menu: '<path d="M3 5h18M3 12h18M3 19h18"/>'
};
const mobileSvg = name => `<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">${mobileIcons[name]}</svg>`;
const mobileNav = document.createElement('nav');
mobileNav.className = 'mobile-bottom-nav';
mobileNav.setAttribute('aria-label', 'Mobilvalmynd');
mobileNav.innerHTML = `<a href="#taenastur" data-mobile-section="taenastur">${mobileSvg('wash')}<span>Vask</span></a><a href="#prisir" data-mobile-section="prisir">${mobileSvg('price')}<span>Prísur</span></a><a href="tel:00298716060">${mobileSvg('phone')}<span>Ring</span></a><button type="button" id="mobile-menu-toggle" aria-controls="mobile-menu-panel" aria-expanded="false" aria-haspopup="dialog">${mobileSvg('menu')}<span>MENU</span></button>`;
document.body.append(mobileNav);
const mobilePanel = document.createElement('dialog');
mobilePanel.id = 'mobile-menu-panel';
mobilePanel.className = 'mobile-menu-panel';
mobilePanel.setAttribute('aria-label', 'Síðuvalmynd');
mobilePanel.innerHTML = `<div class="mobile-menu-top"><button type="button" class="mobile-menu-close" aria-label="Lat valmynd aftur">×</button></div><a class="mobile-menu-brand" href="/"><img src="${window.bilvaskPresentation.logo}" alt="BilVask.fo" width="2172" height="724"></a><nav aria-label="Síðuvalmynd"><a href="/#heim">Heim</a><a href="#taenastur">Vask</a><a href="#prisir">Prísur</a><a href="${isFleet ? '#fyrimunir' : '#um-okkum'}">Um okkum</a><a href="#fyrispurningur">Fyrispurningur</a><a class="mobile-business-link" href="/floti/" ${isFleet ? 'aria-current="page"' : ''}>Fyritøkur <span aria-hidden="true">→</span></a><a href="#samband">Samband</a><a class="menu-location-link" href="https://maps.app.goo.gl/BgThdDGbpUjYGqWq8" target="_blank" rel="noopener"><svg class="menu-location-icon" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/></svg><span>Finn okkum</span></a></nav><div class="mobile-menu-contact"><a href="tel:00298716060">Ring: +298 716060</a><p>Reinir bilar — glaðir kundar.</p></div>`;
document.body.append(mobilePanel);
// Shared menu: the editable desktop navigation is authoritative.
const primary = document.querySelector('.bv-primary-nav');
const panelNav = mobilePanel.querySelector('nav');
if (primary) {
  const homeLink = panelNav.querySelector('a');
  const locationLink = panelNav.querySelector('.menu-location-link');
  panelNav.replaceChildren();
  if(homeLink) panelNav.append(homeLink);
  primary.querySelectorAll('a').forEach(link => panelNav.append(link.cloneNode(true)));
  if(locationLink) panelNav.append(locationLink);
}
document.querySelectorAll('.bv-primary-nav a, .bv-link a, .mobile-bottom-nav a, #mobile-menu-panel a').forEach(link => {
  const href = link.getAttribute('href');
  if (href?.startsWith('#')) link.setAttribute('href', sectionHref(href));
});

const menuToggle = document.querySelector('#mobile-menu-toggle');
const menuClose = mobilePanel.querySelector('.mobile-menu-close');
const mobileMedia = matchMedia('(max-width: 767px)');
let closeTimer;
function closeMobileMenu(afterClose, returnFocus = true) {
  if (!mobilePanel.open) return;
  clearTimeout(closeTimer);
  mobilePanel.classList.remove('is-open');
  const finish = () => {
    mobilePanel.close(); document.documentElement.classList.remove('mobile-menu-open');
    menuToggle.setAttribute('aria-expanded', 'false');
    if (returnFocus && mobileMedia.matches) menuToggle.focus({ preventScroll: true });
    if (afterClose) afterClose();
  };
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) finish();
  else closeTimer = setTimeout(finish, 220);
}
menuToggle.addEventListener('click', () => {
  clearTimeout(closeTimer); mobilePanel.showModal();
  document.documentElement.classList.add('mobile-menu-open');
  menuToggle.setAttribute('aria-expanded', 'true');
  requestAnimationFrame(() => { mobilePanel.classList.add('is-open'); menuClose.focus({ preventScroll: true }); });
});
menuClose.addEventListener('click', () => closeMobileMenu());
mobilePanel.addEventListener('cancel', e => { e.preventDefault(); closeMobileMenu(); });
mobilePanel.addEventListener('click', e => {
  if (e.target !== mobilePanel) return;
  const box = mobilePanel.getBoundingClientRect();
  if (e.clientX < box.left || e.clientX > box.right || e.clientY < box.top || e.clientY > box.bottom) closeMobileMenu();
});
mobilePanel.querySelectorAll('a').forEach(link => link.addEventListener('click', e => {
  const href = link.getAttribute('href');
  if (href.startsWith('#')) {
    e.preventDefault(); const target = document.getElementById(href.slice(1));
    closeMobileMenu(() => {
      if (!target) return;
      location.hash = href;
      const focusTarget = target.querySelector('h2') || target;
      focusTarget.setAttribute('tabindex', '-1'); focusTarget.focus({ preventScroll: true });
    }, false);
  } else closeMobileMenu(null, false);
}));
mobileMedia.addEventListener('change', e => { if (!e.matches) closeMobileMenu(null, false); });
if ('IntersectionObserver' in window) {
  const observer = new IntersectionObserver(entries => {
    entries.forEach(entry => {
      if (!entry.isIntersecting) return;
      mobileNav.querySelectorAll('[data-mobile-section]').forEach(link => {
        if (link.dataset.mobileSection === entry.target.id) link.setAttribute('aria-current', 'location');
        else link.removeAttribute('aria-current');
      });
    });
  }, { rootMargin: '-10% 0px -65% 0px' });
  ['taenastur','prisir'].forEach(id => { const section = document.getElementById(id); if (section) observer.observe(section); });
}


