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

const languageButton=document.querySelector('#homeLanguage');
const {source,en,hi}=window.VXLanding;
const keys=new Map(Object.entries(source).map(([key,text])=>[text,key]));
const bindings=[];
function bind(value,write){
 const key=keys.get(value.trim());
 if(key)bindings.push(dict=>write(value.replace(value.trim(),()=>dict[key])));
}
// Only bind packaged copy. Preserve admin-defined branding, links and icons.
const walker=document.createTreeWalker(document.body,NodeFilter.SHOW_TEXT);
while(walker.nextNode()){
 const node=walker.currentNode;
 if(!node.parentElement.closest('script,style,.brand-name,.ve-footer-brand strong'))bind(node.data,v=>node.data=v);
}
for(const el of document.querySelectorAll('[aria-label],[alt]')){
 for(const attr of ['aria-label','alt'])if(el.hasAttribute(attr))bind(el.getAttribute(attr),v=>el.setAttribute(attr,v));
}
function showLanguage(language){
 const hindi=language!=='en';
 document.documentElement.lang=hindi?'hi':'en';
 for(const render of bindings)render(hindi?hi:en);
 languageButton.textContent=hindi?'English':'हिन्दी';
 languageButton.lang=hindi?'en':'hi';
 languageButton.hidden=false;
}
let preferred='en';
try{preferred=localStorage.getItem('vx_lang')||preferred;}catch{}
showLanguage(preferred);
languageButton.addEventListener('click',()=>{
 const language=document.documentElement.lang==='hi'?'en':'hi';
 showLanguage(language);
 try{localStorage.setItem('vx_lang',language);}catch{}
});
