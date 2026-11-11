'use strict';
const nav=document.getElementById('top-nav');
const button=document.getElementById('homeMenu');
button?.addEventListener('click',()=>{
 const expanded=button.getAttribute('aria-expanded')==='true';
 button.setAttribute('aria-expanded',String(!expanded));
 nav?.classList.toggle('open',!expanded);
});
nav?.addEventListener('click',e=>{
 if(e.target.closest('a')) {nav.classList.remove('open');button?.setAttribute('aria-expanded','false');}
});
window.addEventListener('keydown',e=>{
 if(e.key==='Escape') {nav?.classList.remove('open');button?.setAttribute('aria-expanded','false');}
});
