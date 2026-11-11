'use strict';
const menu=document.querySelector('#menuToggle');const nav=document.querySelector('#gsmNav');
function resolveApiOrigin(){const configured=String(globalThis.VERTEX_API_ORIGIN||'').replace(/\/+$/,'');if(configured&&!/^https:\/\//i.test(configured)&&!/^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?$/i.test(configured))throw Error('Only HTTPS or local development API origins are allowed.');if(configured)return configured;if(location.protocol==='http:'&&location.port==='8080')return `http://${location.hostname}:8000`;return '';}
menu?.addEventListener('click',()=>{const open=!nav.classList.contains('open');nav.classList.toggle('open',open);menu.setAttribute('aria-expanded',String(open));});
nav?.addEventListener('click',e=>{if(e.target.closest('a')){nav.classList.remove('open');menu?.setAttribute('aria-expanded','false');}});
(async()=>{try{const r=await fetch(resolveApiOrigin()+'/api/v1/gsm/config',{headers:{Accept:'application/json'},cache:'no-store'});if(!r.ok)return;const x=(await r.json()).data;if(!x)return;const node=document.getElementById('serviceStart');if(!node)return;
 if(x.activation_mode==='immediate')node.textContent='भुगतान सत्यापन के बाद';
 else if(x.activation_mode==='campaign')node.textContent='Admin द्वारा निर्धारित अभियान तिथि से';
 else if(x.scheduled_start_at){const d=new Date(x.scheduled_start_at.includes('T')?x.scheduled_start_at:x.scheduled_start_at.replace(' ','T')+'+05:30');node.textContent=Number.isNaN(d.getTime())?'Admin निर्धारित तिथि से':new Intl.DateTimeFormat('hi-IN',{day:'numeric',month:'long',year:'numeric',timeZone:'Asia/Kolkata'}).format(d)+' से';}
}catch{}})();
