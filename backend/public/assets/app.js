"use strict";
const icons = {
  sun:'<circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.9 4.9l1.5 1.5m11.2 11.2 1.5 1.5M2 12h2m16 0h2M4.9 19.1l1.5-1.5M17.6 6.4l1.5-1.5"/>',
  target:'<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/><path d="M15 9l6-6"/>',
  chevron:'<path d="m9 18 6-6-6-6"/>',
  calendar:'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 2v6m10-6v6M3 10h18"/>',
  list:'<rect x="4" y="3" width="16" height="18" rx="2"/><path d="m7 8 1 1 2-2m2 1h5M7 14h10m-10 4h8"/>',
  chart:'<path d="M3 21V3m0 18h18M7 17v-6h3v6zm5 0V8h3v9zm5 0V4h3v13z"/>',
  book:'<path d="M12 6c-3-2-6-2-9-1v14c4-1 7-1 9 1 2-2 5-2 9-1V5c-3-1-6-1-9 1Zm0 0v14"/>',
  layers:'<path d="m12 2 9 6-9 6-9-6 9-6Zm-9 11 9 6 9-6m-18 5 9 5 9-5"/>',
  award:'<circle cx="12" cy="8" r="5"/><path d="m8 12-2 10 6-3 6 3-2-10"/>',
  users:'<circle cx="9" cy="8" r="4"/><path d="M2 21v-2a6 6 0 0 1 12 0v2m3-13a4 4 0 1 1 0 8m1 5v-2c0-2-1-3-3-4"/>',
  sparkle:'<path d="m12 2 2.4 7.6L22 12l-7.6 2.4L12 22l-2.4-7.6L2 12l7.6-2.4L12 2Z"/>',
  check:'<path d="m4 12 5 5L20 6"/>',
  wallet:'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M4 9h16m-5 6h4"/>',
  home:'<path d="m3 10 9-7 9 7v11H3V10Zm6 11v-7h6v7"/>',
  bell:'<path d="M5 17h14c-2-2-2-4-2-7a5 5 0 0 0-10 0c0 3 0 5-2 7zm5 3h4"/>',
  shield:'<path d="m12 2 9 4v6c0 6-4 9-9 10-5-1-9-4-9-10V6l9-4Zm-4 10 3 3 5-6"/>',
  settings:'<circle cx="12" cy="12" r="3"/><path d="M12 2v3m0 14v3M2 12h3m14 0h3M5 5l2 2m10 10 2 2M5 19l2-2M17 7l2-2"/>',
  menu:'<path d="M3 5h18M3 12h18M3 19h18"/>'
};
function renderIcons(){document.querySelectorAll('[data-icon]').forEach(node=>{const key=node.dataset.icon;if(icons[key])node.innerHTML=`<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">${icons[key]}</svg>`})}
renderIcons();
const viewButtons=[...document.querySelectorAll('.switch')];
function showView(key){if(!['student','admin','auth'].includes(key))key='student';for(const button of viewButtons){const selected=button.dataset.view===key;button.classList.toggle('active',selected);button.setAttribute('aria-pressed',String(selected))}document.querySelectorAll('.view').forEach(view=>view.hidden=view.id!==key);closeSidebar();history.replaceState(null,'',`#${key}`)}
viewButtons.forEach(button=>button.addEventListener('click',()=>showView(button.dataset.view)));
const sidebar=document.getElementById('sidebar');const menu=document.querySelector('.menu-toggle');const backdrop=document.querySelector('.side-backdrop');
function closeSidebar(){if(sidebar)sidebar.classList.remove('open');if(menu)menu.setAttribute('aria-expanded','false');if(backdrop)backdrop.hidden=true}
menu?.addEventListener('click',()=>{const open=!sidebar.classList.contains('open');sidebar.classList.toggle('open',open);menu.setAttribute('aria-expanded',String(open));backdrop.hidden=!open});
backdrop?.addEventListener('click',closeSidebar);document.querySelector('.side-close')?.addEventListener('click',closeSidebar);
document.addEventListener('keydown',event=>{if(event.key==='Escape')closeSidebar()});
document.querySelector('.theme-toggle')?.addEventListener('click',()=>{const dark=document.body.classList.toggle('theme-dark');document.querySelector('.theme-toggle').setAttribute('aria-label',dark?'Switch to light theme':'Switch to dark theme')});
document.getElementById('view-density')?.addEventListener('change',event=>document.body.classList.toggle('dense',event.target.value==='compact'));
document.querySelectorAll('.sidebar-link').forEach(button=>button.addEventListener('click',()=>{document.querySelectorAll('.sidebar-link').forEach(el=>el.classList.remove('current'));button.classList.add('current');document.getElementById('admin-title').textContent=button.dataset.admin;document.querySelector('.admin-only-message').textContent=`${button.dataset.admin}: open Advanced Admin to manage this section.`;closeSidebar()}));
showView(location.hash.slice(1)||'student');
