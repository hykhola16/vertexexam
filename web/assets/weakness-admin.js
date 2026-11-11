(()=>{'use strict';const $=s=>document.querySelector(s),state={base:'',token:'',draft:null};
const note=(msg,bad=false)=>{$('#notice').textContent=String(msg);$('#notice').classList.toggle('error',bad);};
const elt=(tag,text,cls)=>{const e=document.createElement(tag);e.textContent=String(text??'');if(cls)e.className=cls;return e;};
const field=(form,key)=>String(new FormData(form).get(key)||'').trim();
async function api(path,method='GET',body){const headers={Accept:'application/json'};if(state.token)headers.Authorization='Bearer '+state.token;
if(body!==undefined)headers['Content-Type']='application/json';const r=await fetch(state.base+'/api/v1/'+path,{method,headers,credentials:'omit',body:body===undefined?undefined:JSON.stringify(body)});
let x;try{x=await r.json();}catch{throw Error('Backend returned non-JSON HTTP '+r.status);}if(!r.ok||x.ok===false){const detail=x.errors?Object.values(x.errors).flat().join('; '):'';throw Error(x.error||detail||'HTTP '+r.status);}return x.data;}
function displayTab(name){document.querySelectorAll('[data-tab]').forEach(el=>el.classList.toggle('active',el.dataset.tab===name));document.querySelectorAll('.tab').forEach(el=>el.hidden=el.id!=='tab-'+name);}
function card(title,description,meta=[]){const d=elt('article','','concept-card');d.append(elt('h3',title));if(description)d.append(elt('p',description));const tags=elt('div','','concept-meta');meta.forEach(v=>tags.append(elt('span',v)));d.append(tags);return d;}
function displayReport(r){const sum=$('#report-summary'),list=$('#concept-list');sum.replaceChildren();list.replaceChildren();$('#stat-report').textContent=r.status;
if(r.status!=='ready'){sum.append(elt('p','No current analysis: '+r.status+'. An authorized recompute may be required.'));return;}
const d=r.data;const heading=elt('div','','report-metrics');
for(const [label,v] of [['Concepts',d.concept_count],['Coverage',(d.coverage_bps/100).toFixed(1)+'%'],['Assessed',(d.assessed_coverage_bps/100).toFixed(1)+'%'],['Source',r.sample_truncated?'Recent sample':'Current results']]){
const m=elt('div','');m.append(elt('small',label),elt('strong',v));heading.append(m);}sum.append(heading,elt('p','Analysis version '+r.engine_version+' · Syllabus #'+r.syllabus_version_id+' · '+d.method,'frozen-note'));
for(const p of d.profiles){const c=card(p.name_hi||p.name_en,p.name_en,[p.severity+' · '+p.evidence_status,'Evidence strength (heuristic): '+(p.confidence_bps/100).toFixed(1)+'%',
'Independent: '+p.independent_questions,'Practice: '+p.recommendation]);const st=c.querySelector('h3');st.append(' ');st.append(elt('small',p.severity,'concept-status '+p.severity));
if(p.potential_prerequisites?.length)c.append(elt('p','Prerequisite candidates: '+p.potential_prerequisites.map(z=>'#'+z.concept_id+' ('+z.severity+')').join(', ')+' — NOT proven causes.','frozen-note'));
list.append(c);}}
async function loadOverview(){const o=await api('admin/weakness/overview');$('#stat-total').textContent=o.completed_runs;}
async function loadRules(){const [schema,rules]=await Promise.all([api('admin/weakness/rules/schema'),api('admin/weakness/rules')]),box=$('#rules-list');box.replaceChildren();const active=rules.find(r=>r.status==='published'),draft=rules.find(r=>r.status==='draft');state.draft=draft||null;$('#stat-engine').textContent=active?'v'+active.version:'not seeded';
window.VertexRuleGuide?.configure('weakness',schema);const editable=draft||active;if(!editable)throw Error('Weakness rules are not seeded');window.VertexRuleGuide?.load('weakness',editable.rules_json,{message:draft?'Editing draft v'+draft.version+', revision '+draft.revision+'.':'Published v'+active.version+' loaded. Change fields to create a draft.'});for(const r of rules){box.append(card('Rules v'+r.version+' — '+r.status,'Revision '+(r.revision||1)+' · Published at: '+(r.published_at||'not yet'),['Technical checksum '+r.rules_sha256.slice(0,18)+'…']));}
const save=$('#rules-form button[type=submit]');save.textContent=draft?'Save Draft Changes':'Create Audited Draft';let discard=$('#discard-rule-draft');if(!discard){discard=elt('button','Discard Draft','btn subtle');discard.type='button';discard.id='discard-rule-draft';save.after(discard);discard.onclick=discardDraft;}discard.hidden=!draft;const publish=$('#publish-form');publish.elements.version.value=draft?.version||'';publish.querySelector('button[type=submit]').disabled=!draft;}
async function loadJobs(){const o=await api('admin/weakness/jobs?per_page=40'),box=$('#jobs-list');box.replaceChildren();for(const r of o.data??[])box.append(card('Run #'+r.id+' — '+r.status,'Student #'+r.user_id+' · Exam #'+r.exam_id,
['Results '+r.result_count,'Evidence '+r.evidence_count,'Coverage '+(r.coverage_bps/100).toFixed(1)+'%']));}
$('#login-form').addEventListener('submit',async e=>{e.preventDefault();try{const f=e.target,base=field(f,'api').replace(/\/$/,'');const url=new URL(base);if(url.protocol!=='https:'&&!(url.protocol==='http:'&&['localhost','127.0.0.1',window.location.hostname].includes(url.hostname)))throw Error('HTTPS required outside local development');
state.base=base;const a=await api('auth/login/password','POST',{identifier:field(f,'identifier'),password:field(f,'password'),device_name:'vertex-weakness-admin'});state.token=a.access_token;f.querySelector('[name=password]').value='';await Promise.all([loadOverview(),loadRules(),loadJobs()]);$('#login-panel').hidden=true;$('#dashboard').hidden=false;$('#logout').hidden=false;note('Connected to the authenticated Backend; no demonstration data used.');}catch(e){state.token='';note(e.message,true);}});
$('#logout').addEventListener('click',async()=>{try{await api('auth/logout','POST',{});}catch{}state.token='';$('#dashboard').hidden=true;$('#login-panel').hidden=false;$('#logout').hidden=true;$('#report-summary').replaceChildren();$('#concept-list').replaceChildren();note('Signed out.');});
document.querySelectorAll('[data-tab]').forEach(b=>b.onclick=()=>displayTab(b.dataset.tab));
$('#report-form').onsubmit=async e=>{e.preventDefault();try{const form=e.target;const r=await api('admin/weakness/users/'+encodeURIComponent(field(form,'user'))+'/exams/'+encodeURIComponent(field(form,'exam')));displayReport(r);note('Report checked against its current source fingerprint.');}catch(x){note(x.message,true);}};
$('#recompute-form').onsubmit=async e=>{e.preventDefault();try{const form=e.target;const v=await api('admin/weakness/recompute','POST',{user_id:Number(field(form,'user_id')),exam_id:Number(field(form,'exam_id'))});note('Recomputed immutable run #'+v.run_id+' ('+v.status+').');await Promise.all([loadOverview(),loadJobs()]);}catch(x){note(x.message,true);}};
$('#refresh-rules').onclick=()=>loadRules().catch(e=>note(e.message,true));$('#refresh-jobs').onclick=()=>loadJobs().catch(e=>note(e.message,true));
$('#rules-form').onsubmit=async e=>{e.preventDefault();try{const rules=window.VertexRuleGuide.values('weakness');const out=state.draft?await api('admin/weakness/rules/'+state.draft.version+'/draft','PATCH',{rules,expected_revision:state.draft.revision}):await api('admin/weakness/rules/draft','POST',{rules});note('Saved draft rules v'+out.version+', revision '+out.revision);await loadRules();}catch(x){note(x.message,true);}};
async function discardDraft(){if(!state.draft||!confirm('Discard unpublished weakness draft v'+state.draft.version+'?'))return;try{await api('admin/weakness/rules/'+state.draft.version+'/draft','DELETE',{expected_revision:state.draft.revision});note('Draft discarded. Published rules unchanged.');await loadRules();}catch(x){note(x.message,true);}}
$('#publish-form').onsubmit=async e=>{e.preventDefault();if(!confirm('Publish a NEW version of weakness rules? Student profiles will need recomputation.'))return;
try{if(!state.draft)throw Error('No draft to publish');const version=state.draft.version;await api('admin/weakness/rules/'+encodeURIComponent(version)+'/publish','POST',{expected_revision:state.draft.revision});note('Published rules v'+version+'. Historical runs remain immutable.');await loadRules();}catch(x){note(x.message,true);}};

// Part 12: same-origin, in-memory bearer handoff from the trusted unified console.
// The standalone sign-in form still works when opened outside the console.
window.addEventListener('message',async event=>{
 if(window.parent===window||event.source!==window.parent||event.origin!==window.location.origin)return;
 const d=event.data;
 if(!d||d.type!=='vertex-admin-session-v1'||typeof d.base!=='string'||typeof d.token!=='string'||d.token.length<10)return;
 try{
  const url=new URL(d.base);
  if(!(url.protocol==='https:'||(url.protocol==='http:'&&['localhost','127.0.0.1',window.location.hostname].includes(url.hostname))))throw Error('HTTPS required for module session.');
  state.base=d.base;state.token=d.token;await Promise.all([loadOverview(),loadRules(),loadJobs()]);
  $('#login-panel').hidden=true;$('#dashboard').hidden=false;$('#logout').hidden=true;note('Connected through the central Admin Console.');
 }catch(e){note(e.message,true);}
});
})();
