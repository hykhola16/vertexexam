(()=>{'use strict';const $=s=>document.querySelector(s),S={base:'',token:'',page:1,last:1,selected:null,rev:0,version:null};
const show=(s)=>{const x=$('#notice');x.textContent=s;x.classList.remove('error');};const err=e=>{const x=$('#notice');x.textContent=String(e.message||e);x.classList.add('error');};
const val=(form,key)=>new FormData(form).get(key);const clean=v=>String(v??'');
const safe=document.createElement('div');function text(el,s){el.textContent=clean(s);return el;}function div(cls){let d=document.createElement('div');d.className=cls;return d;}
async function api(path,method='GET',payload){const headers={Accept:'application/json'};if(S.token)headers.Authorization='Bearer '+S.token;if(payload!==undefined)headers['Content-Type']='application/json';
const response=await fetch(S.base+'/api/v1/'+path,{method,headers,body:payload===undefined?undefined:JSON.stringify(payload),credentials:'omit'});
let out;try{out=await response.json();}catch{throw Error('Invalid response from API ('+response.status+')');}
if(!response.ok||out.ok===false){const errors=out.errors?Object.values(out.errors).flat().join(', '):'';throw Error(out.error||errors||'Request failed: '+response.status);}return out.data;}
const IST_OFFSET='+05:30';
function dateUtc(local){return local?new Date(local+':00'+IST_OFFSET).toISOString():null;}
function localIst(iso){
 if(!iso)return '';
 const d=new Date(iso);if(!Number.isFinite(d.getTime()))return '';
 const parts=Object.fromEntries(new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Kolkata',year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',hour12:false}).formatToParts(d).filter(x=>x.type!=='literal').map(x=>[x.type,x.value]));
 return `${parts.year}-${parts.month}-${parts.day}T${parts.hour==='24'?'00':parts.hour}:${parts.minute}`;
}
function label(key){return String(key).replace(/_/g,' ').replace(/\b\w/g,x=>x.toUpperCase());}
function displayValue(value){if(value===null||value===undefined)return '—';if(typeof value==='boolean')return value?'Yes':'No';if(Array.isArray(value))return value.length+' item'+(value.length===1?'':'s');if(typeof value==='object')return Object.keys(value).length+' detail'+(Object.keys(value).length===1?'':'s');return String(value);}
function renderState(selector,data,title){const target=$(selector);target.classList.remove('json');target.classList.add('operation-state');target.replaceChildren();if(title)target.append(text(document.createElement('h3'),title));
 const grid=div('operation-grid'),technical={};const source=data&&typeof data==='object'?data:{value:data};
 function add(prefix,obj){for(const [key,value]of Object.entries(obj||{})){const name=prefix?prefix+' · '+label(key):label(key);if(/sha|hash|fingerprint/i.test(key)){technical[name]=value;continue;}if(value&&typeof value==='object'&&!Array.isArray(value)&&prefix===''){add(label(key),value);continue;}const card=div('operation-field');card.append(text(document.createElement('span'),name),text(document.createElement('strong'),displayValue(value)));grid.append(card);}}
 add('',source);if(grid.childElementCount)target.append(grid);else target.append(text(div('hint'),'No details returned.'));
 if(Object.keys(technical).length){const details=document.createElement('details');details.className='technical-details';details.append(text(document.createElement('summary'),'Technical integrity details'));for(const [key,value]of Object.entries(technical))details.append(text(document.createElement('code'),key+': '+displayValue(value)));target.append(details);}}
function tab(which){document.querySelectorAll('[data-tab]').forEach(b=>b.classList.toggle('active',b.dataset.tab===which));document.querySelectorAll('.tab').forEach(n=>n.hidden=n.id!=='tab-'+which);}
function stat(results){$('#stat-total').textContent=results.length;const nums=results.map(x=>parseFloat(x.score)).filter(Number.isFinite);$('#stat-avg').textContent=nums.length?(nums.reduce((a,b)=>a+b,0)/nums.length).toFixed(3):'—';}
function card(r){const el=div('record');const line=div('topline');const b=document.createElement('b');text(b,'Result #'+r.result_id);line.append(b);const score=document.createElement('strong');text(score,r.score+'/'+r.maximum_score);line.append(score);el.append(line);const info=div('meta');text(info,'Attempt #'+r.attempt_id+' • Exam #'+r.exam_id+' • '+r.correct+' correct, '+r.wrong+' wrong');el.append(info);const btn=document.createElement('button');btn.type='button';btn.className='btn subtle';btn.textContent='Inspect result';btn.addEventListener('click',()=>loadResult(r.result_id));el.append(btn);return el;}
async function loadResults(){const f=$('#result-filter');let path='admin/results?per_page=20&page='+S.page;for(const k of ['exam_id','user_id']){const v=val(f,k);if(v)path+='&'+k+'='+encodeURIComponent(v);}
const p=await api(path);const box=$('#results-list');box.replaceChildren();const entries=p.data??[];for(const r of entries)box.append(card(r));if(!entries.length)box.append(text(div('hint'),'No completed result records found.'));stat(entries);S.last=p.last_page||1;$('#page-results').textContent='Page '+S.page+' / '+S.last;$('#prev-results').disabled=S.page<=1;$('#next-results').disabled=S.page>=S.last;}
async function loadResult(id){const x=await api('admin/results/'+id);S.selected=id;S.rev=x.summary.revision;S.version=x.summary.mock_test_version_id||null;$('#result-detail').hidden=false;const area=$('#result-summary');area.replaceChildren();const dl=document.createElement('dl');
for(const [k,v] of Object.entries({Score:x.summary.score+' / '+x.summary.maximum_score,Correct:x.summary.correct,Wrong:x.summary.wrong,'Skipped E':x.summary.explicit_skip,'Visited Blank':x.summary.visited_blank,'Not Visited':x.summary.not_visited,'Accuracy':x.summary.accuracy_pct+'%','Revision':x.summary.revision})){const item=div('');const dt=document.createElement('dt');text(dt,k);const dd=document.createElement('dd');text(dd,v);item.append(dt,dd);dl.append(item);}area.append(dl);
const target=$('#result-breakdown');target.replaceChildren();for(const [group,items]of Object.entries(x.breakdown||{})){const d=div('');const h=document.createElement('h3');text(h,group.charAt(0).toUpperCase()+group.slice(1));d.append(h);const ul=document.createElement('ul');for(const item of items){const li=document.createElement('li');text(li,(item.name_hi||item.name_en||item.id)+': '+item.correct+'/'+item.questions+' correct');ul.append(li);}d.append(ul);target.append(d);}show('Loaded result #'+id+' with immutable revision '+S.rev);}
async function loadDisputes(){const p=await api('admin/result-disputes?status=open&per_page=40');const box=$('#disputes-list');box.replaceChildren();const rows=p.data??[];$('#stat-disputes').textContent=p.total??rows.length;for(const r of rows){const el=div('record');const h=document.createElement('b');text(h,'Dispute #'+r.id+' · '+r.status);const info=div('meta');text(info,'Attempt #'+r.attempt_id+' Q'+r.position+' · '+r.reason);const btn=document.createElement('button');btn.className='btn subtle';btn.type='button';text(btn,'Resolve');btn.onclick=()=>{$('#dispute-form [name=id]').value=r.id;tab('disputes');};el.append(h,info,btn);box.append(el);}if(!rows.length)box.append(text(div('hint'),'No open disputes.'));}
$('#login-form').addEventListener('submit',async e=>{e.preventDefault();try{const f=e.target;const base=clean(val(f,'api')).replace(/\/$/,'');const u=new URL(base);
if(!['http:','https:'].includes(u.protocol)||u.protocol==='http:'&&!['localhost','127.0.0.1',window.location.hostname].includes(u.hostname))throw Error('HTTPS required outside local development');
S.base=base;const r=await api('auth/login/password','POST',{identifier:val(f,'identifier'),password:val(f,'password'),device_name:'vertex-results-admin'});S.token=r.access_token;f.querySelector('[name=password]').value='';await loadResults();$('#login-panel').hidden=true;$('#dashboard').hidden=false;$('#logout').hidden=false;show('Authenticated. All actions require server-side permissions.');}
catch(e){S.token='';err(e);}});
$('#logout').addEventListener('click',async()=>{try{await api('auth/logout','POST',{});}catch{}S.token='';S.selected=null;$('#login-panel').hidden=false;$('#dashboard').hidden=true;$('#logout').hidden=true;show('Signed out.');});
for(const b of document.querySelectorAll('[data-tab]'))b.addEventListener('click',async()=>{tab(b.dataset.tab);if(b.dataset.tab==='disputes')try{await loadDisputes();}catch(e){err(e);}});
$('#refresh-results').onclick=()=>loadResults().catch(err);$('#result-filter').onsubmit=e=>{e.preventDefault();S.page=1;loadResults().catch(err);};
$('#prev-results').onclick=()=>{S.page=Math.max(1,S.page-1);loadResults().catch(err);};$('#next-results').onclick=()=>{S.page=Math.min(S.last,S.page+1);loadResults().catch(err);};
$('#correction-form').onsubmit=async e=>{e.preventDefault();if(!S.selected){err('Choose a result first');return;}if(!confirm('IMPORTANT: This changes the answer key for the WHOLE published paper and recalculates ALL students. Results are held until reconciliation finishes. Continue?'))return;
try{const f=e.target;const pos=Number(val(f,'position'));const answer=clean(val(f,'answer'));const d=await api('admin/results/'+S.selected+'/recalculate','POST',{expected_revision:S.rev,reason:val(f,'reason'),corrections:{[String(pos)]:answer}});show('Paper-wide correction accepted. This result revision: '+d.revision+'. Reconciliation: '+(d.paper_correction?.status||'unknown')); await loadResult(S.selected);}
catch(x){err(x);}};
async function correctionStatus(){if(!S.version)throw Error('Select a result with a published paper version first');
const state=await api('admin/result-papers/'+S.version+'/correction-status');
renderState('#correction-state',state,'Paper correction status');return state;}
$('#verify-result').onclick=async()=>{try{if(!S.selected)throw Error('Select a result first');
const result=await api('admin/results/'+S.selected+'/integrity');
renderState('#correction-state',result,'Integrity verification');show('Frozen scoring and stored evidence verified');}catch(e){err(e);}};
$('#check-paper-correction').onclick=()=>correctionStatus().then(()=>show('Paper correction state refreshed')).catch(err);
$('#reconcile-paper').onclick=async()=>{try{if(!S.version)throw Error('Select a result first');
const status=await correctionStatus();if(status.status!=='processing')throw Error('No pending paper correction');
const next=await api('admin/result-papers/'+S.version+'/process-correction','POST',{});
renderState('#correction-state',next,'Reconciliation progress');show('Reconciliation processed. Remaining: '+next.remaining);
await loadResult(S.selected);}catch(e){err(e);}};
$('#load-release').onclick=async()=>{try{const f=$('#release-form'),id=val(f,'version');const d=await api('admin/result-releases/'+id);f.dataset.revision=d.policy?.revision||'';
for(const k of ['result_releases_at','review_releases_at','leaderboard_releases_at'])f.elements[k].value=localIst(d.policy?.[k]);f.elements.leaderboard_enabled.checked=!!d.policy?.leaderboard_enabled;
renderState('#release-state',d,'Current release policy');show('Release policy loaded');}catch(e){err(e);}};
$('#release-form').onsubmit=async e=>{e.preventDefault();try{const f=e.target,id=val(f,'version');const data={leaderboard_enabled:f.elements.leaderboard_enabled.checked};
if(f.dataset.revision)data.expected_revision=Number(f.dataset.revision);
for(const k of ['result_releases_at','review_releases_at','leaderboard_releases_at'])data[k]=dateUtc(f.elements[k].value);
const d=await api('admin/result-releases/'+id,'PUT',data);f.dataset.revision=d.revision;renderState('#release-state',d,'Saved release policy');show('Release policy saved');}catch(e){err(e);}};
$('#refresh-disputes').onclick=()=>loadDisputes().catch(err);
$('#dispute-form').onsubmit=async e=>{e.preventDefault();try{const f=e.target,id=val(f,'id');await api('admin/result-disputes/'+id,'PATCH',{status:val(f,'status'),resolution:val(f,'resolution')});await loadDisputes();show('Dispute resolved with audit trail');}catch(e){err(e);}};
$('#leaderboard-form').onsubmit=async e=>{e.preventDefault();if(!confirm('Publish a new immutable leaderboard snapshot?'))return;
try{const id=val(e.target,'version');const d=await api('admin/leaderboards/'+id+'/publish','POST',{});renderState('#leaderboard-state',d,'Leaderboard publish receipt');show('Leaderboard published');}catch(x){err(x);}};

// Part 12: same-origin, in-memory bearer handoff from the trusted unified console.
// The standalone sign-in form still works when opened outside the console.
window.addEventListener('message',async event=>{
 if(window.parent===window||event.source!==window.parent||event.origin!==window.location.origin)return;
 const d=event.data;
 if(!d||d.type!=='vertex-admin-session-v1'||typeof d.base!=='string'||typeof d.token!=='string'||d.token.length<10)return;
 try{
  const url=new URL(d.base);
  if(!(url.protocol==='https:'||(url.protocol==='http:'&&['localhost','127.0.0.1',window.location.hostname].includes(url.hostname))))throw Error('HTTPS required for module session.');
  S.base=d.base;S.token=d.token;await loadResults();
  $('#login-panel').hidden=true;$('#dashboard').hidden=false;$('#logout').hidden=true;show('Connected through the central Admin Console.');
 }catch(e){err(e);}
});
})();
