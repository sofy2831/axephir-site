/* AXEPHIR — mesure d'audience agrégée et facultative. Pas d'identifiant individuel. */
(() => {
  'use strict';
  if (location.origin !== 'https://axephir.axe-dossier.fr') return;
  const endpoint = '/stats-axephir.php?track=1';
  const consentKey = 'axephir_stats_consent';
  const allowed = new Set(['direct','google','chatgpt','instagram','linkedin','facebook','bing','email','autre','interne']);
  const page = location.pathname === '/' ? 'index.html' : location.pathname.split('/').pop();
  let active = false;
  function storageGet(key) { try { return localStorage.getItem(key); } catch { return null; } }
  function storageSet(key, value) { try { localStorage.setItem(key, value); } catch {} }
  function source() {
    const params = new URLSearchParams(location.search);
    const raw = (params.get('utm_source') || params.get('src') || '').toLowerCase();
    const tag = ({openai:'chatgpt',ig:'instagram',mail:'email',newsletter:'email',fb:'facebook'})[raw] || raw;
    let s = allowed.has(tag) && tag !== 'direct' && tag !== 'interne' ? tag : '';
    if (!s && document.referrer) {
      try {
        const u = new URL(document.referrer), h = u.hostname.toLowerCase();
        if (u.origin === location.origin) {
          try { s = sessionStorage.getItem('axephir_stats_source') || 'interne'; } catch { s = 'interne'; }
        } else if (/(^|\.)google\.[a-z.]+$/.test(h)) s='google';
        else if (/(^|\.)(chatgpt\.com|openai\.com)$/.test(h)) s='chatgpt';
        else if (/(^|\.)instagram\.com$/.test(h)) s='instagram';
        else if (/(^|\.)linkedin\.com$/.test(h)) s='linkedin';
        else if (/(^|\.)(facebook\.com|fb\.com)$/.test(h)) s='facebook';
        else if (/(^|\.)bing\.com$/.test(h)) s='bing';
        else s='autre';
      } catch { s='autre'; }
    }
    if (!allowed.has(s)) s='direct';
    try { sessionStorage.setItem('axephir_stats_source',s); } catch {}
    return s;
  }
  let acquisition;
  function send(event) {
    if (!active || storageGet(consentKey)==='no') return;
    if (!acquisition) acquisition=source();
    const payload=JSON.stringify({page,source:acquisition,event,test:storageGet('axephir_stats_test')==='1'});
    try {
      if (navigator.sendBeacon && navigator.sendBeacon(endpoint,new Blob([payload],{type:'text/plain;charset=UTF-8'}))) return;
      fetch(endpoint,{method:'POST',body:payload,headers:{'Content-Type':'text/plain;charset=UTF-8'},credentials:'omit',keepalive:true}).catch(()=>{});
    } catch {}
  }
  let counted=false;
  function enable(){active=true;if(!counted){counted=true;send('page');}}
  const settings=document.createElement('button');
  settings.type='button';settings.textContent='Mesure d’audience';
  settings.style.cssText='font:inherit;font-size:12px;background:transparent;color:inherit;text-decoration:underline;border:0;padding:4px;cursor:pointer';
  (document.querySelector('footer')||document.body).append(settings);
  function prompt(){
    if(document.getElementById('axephir-stats-consent'))return;
    const box=document.createElement('section');box.id='axephir-stats-consent';box.setAttribute('aria-label','Choix de mesure d’audience');
    box.style.cssText='position:fixed;z-index:10000;bottom:16px;left:16px;right:16px;max-width:550px;background:white;color:#102b50;border:1px solid #cddbe7;box-shadow:0 5px 25px #082b5733;border-radius:12px;padding:16px;font:14px/1.5 system-ui';
    const p=document.createElement('p');p.textContent='Autorises-tu la mesure d’audience facultative ? Elle compte les pages vues et les actions, sans identifiant individuel. Tu peux modifier ton choix à tout moment.';box.append(p);
    for(const [label,value] of [['Accepter','yes'],['Refuser','no']]){
      const b=document.createElement('button');b.type='button';b.textContent=label;b.style.cssText='margin:5px 6px 5px 0;padding:9px 16px;font:inherit;border:1px solid #082b57;border-radius:7px;background:'+(value==='yes'?'#082b57;color:white':'white;color:#082b57');
      b.onclick=()=>{storageSet(consentKey,value);if(value==='yes')enable();else{active=false;try{sessionStorage.removeItem('axephir_stats_source')}catch{}} box.remove();};box.append(b);
    }
    const a=document.createElement('a');a.href='/confidentialite.html';a.textContent='Confidentialité';a.style.cssText='display:inline-block;margin:5px;color:#0a4478';box.append(a);document.body.append(box);
  }
  settings.onclick=prompt;
  const pref=storageGet(consentKey);if(pref==='yes')enable();else if(pref!=='no')prompt();
  document.addEventListener('click',e=>{
    const a=e.target.closest?.('a[href]');if(!a)return;
    const href=a.getAttribute('href')||'';
    if(href.startsWith('mailto:'))send('email');
    else if(href.startsWith('tel:'))send('telephone');
    else {try {const h=new URL(a.href,location.href).hostname.toLowerCase();
      if(['wa.me','api.whatsapp.com','web.whatsapp.com'].includes(h))send('whatsapp');
      else if(['flow.axe-dossier.fr','compta.axe-dossier.fr','cleanup-manager.fr','logiciel-conciergerie.cleanup-manager.fr','conciergerie45.cleanup-manager.fr','www.cleanup-manager.fr'].includes(h))send('saas');
    }catch{}}
  },true);
  document.addEventListener('axephir:demande-envoyee',()=>send('demande'));
})();
