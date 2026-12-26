(()=>{'use strict';
const $=id=>document.getElementById(id);
const state={api:'',token:'',exams:[],selected:null,tab:'subjects',tax:{subjects:[],masters:[],categories:[],concepts:[]},prerequisites:[],versions:[],editing:null,stagedImport:null};
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const setNotice=(msg,error=false)=>{const e=$('notice');e.textContent=msg;e.className='alert '+(error?'error':'success');};
async function api(path,method='GET',body){
 const headers={'Accept':'application/json','Content-Type':'application/json'};
 if(state.token)headers.Authorization='Bearer '+state.token;
 const r=await fetch(state.api+'/api/v1/'+path,{method,headers,body:body===undefined?undefined:JSON.stringify(body),credentials:'omit'});
 let json={};try{json=await r.json();}catch{}
 if(!r.ok){const details=json.errors?Object.entries(json.errors).map(([key,v])=>key+': '+v.join(', ')).join(' | '):'';
  throw Error((json.error||json.message||('HTTP '+r.status))+(details?' — '+details:''));}
 return json.data??json;
}
async function refresh(){
 const res=await api('admin/exams?per_page=100');state.exams=res.data??res;
 if(!state.exams.some(e=>e.id===state.selected?.id))state.selected=null;
 else state.selected=state.exams.find(e=>e.id===state.selected.id);
 $('exam-count').textContent=state.exams.length;renderExamList();
 if(state.selected)await selectExam(state.selected.slug);else{$('exam-content').hidden=true;$('placeholder').hidden=false;}
}
function renderExamList(){const q=$('exam-search').value.toLowerCase();
 $('exam-items').innerHTML=state.exams.filter(e=>[e.slug,e.name_en,e.name_hi].some(x=>String(x||'').toLowerCase().includes(q)))
 .map(e=>`<button type="button" class="exam-choice ${e.id===state.selected?.id?'selected':''}" data-exam="${esc(e.slug)}"><span><strong>${esc(e.name_en)}</strong><small>${esc(e.slug)} · ${esc(e.status)}</small></span></button>`).join('')||'<p class="fine">No matching exams.</p>';
 $('exam-items').querySelectorAll('[data-exam]').forEach(b=>b.addEventListener('click',()=>selectExam(b.dataset.exam).catch(showError)));
}
async function selectExam(slug){
 const exam=state.exams.find(e=>e.slug===slug);if(!exam)return;
 state.selected=exam;renderExamList();
 $('placeholder').hidden=true;$('exam-content').hidden=false;
 $('selected-name').textContent=exam.name_en;
 $('exam-title').textContent=exam.name_en;
 $('exam-meta').textContent=exam.slug+' · '+exam.status+' · revision '+exam.revision;
 $('publish').disabled=exam.status==='archived';$('archive-exam').disabled=exam.status==='archived';
 $('edit-exam').disabled=exam.status==='archived';
 await Promise.all(['subjects','masters','categories','concepts'].map(async l=>{state.tax[l]=await api('admin/exams/'+slug+'/taxonomy/'+l);}));
 [state.prerequisites,state.versions]=await Promise.all([api('admin/exams/'+slug+'/prerequisites'),api('admin/exams/'+slug+'/versions')]);
 const version=state.versions.find(v=>v.state==='published');$('live-version').textContent=version?'V'+version.version:'Unpublished';renderTab();
}
const levels=['subjects','masters','categories','concepts'];
const labels={subjects:'Subjects',masters:'Master Topics',categories:'Category Topics',concepts:'Micro Concepts',prerequisites:'Prerequisites',tree:'Visual Syllabus Tree',readiness:'Coverage & Readiness',imports:'Bulk XLSX Import',impact:'Dependency Impact',versions:'Published Versions',compare:'Compare Exams'};
const parents={masters:'subjects',categories:'masters',concepts:'categories'};
function parentName(level,row){const key={masters:'exam_subject_id',categories:'master_topic_id',concepts:'category_topic_id'}[level];
 if(!key)return '';return taxonomyName(state.tax[parents[level]].find(p=>p.id===row[key]))||'Unknown parent';}
function renderTab(){const level=state.tab;$('tab-title').textContent=labels[level];
 document.querySelectorAll('[data-tab]').forEach(b=>b.classList.toggle('active',b.dataset.tab===level));
 $('add-node').hidden=!levels.includes(level);$('add-node').disabled=state.selected?.status==='archived';
 const h={subjects:'Each exam owns an independent subject, weightage and difficulty profile.',masters:'Master topics are scoped to a selected exam subject.',categories:'Category topics are scoped to one exam and subject.',concepts:'Micro concepts stay exam-scoped. Shared concept names never imply shared question pools.',prerequisites:'Only active concepts within this same exam may be linked. Cycles are rejected.',versions:'Public APIs read immutable published snapshots; edits remain in the working draft.',compare:'Compare working taxonomy and difficulty mixes without mixing data.',tree:'Browse the complete Subject → Master → Category → Concept tree. English and Hindi labels remain separate.',readiness:'Validate taxonomy and identify gaps in approved question availability. This is not a score-based student weakness report.',imports:'Upload the Gold Standard 445 Categories XLSX; review bilingual source labels before draft commit.',impact:'Review linked questions, mocks and historical results before archiving or significant changes.'};
 $('tab-help').textContent=h[level];
 if(levels.includes(level))renderRows(level);else if(level==='prerequisites')renderPrereq();else if(level==='tree')renderWorkingTree();else if(level==='readiness')renderReadiness();else if(level==='imports')renderImports();else if(level==='impact')renderImpact();else if(level==='versions')renderVersions();else renderCompare();
}
// Taxonomy has one original-language label. Legacy bilingual columns stay behind the API.
function taxonomyName(row){
 if(!row)return '';
 if(row.name!==undefined && row.name!==null)return String(row.name);
 const hi=String(row.name_hi??'').trim(),en=String(row.name_en??'').trim();
 // Existing historical two-language records are not modified by viewing.
 // Prefer the Hindi original where a distinct Hindi label exists.
 return hi && /[\u0900-\u097F]/u.test(hi) ? hi : en || hi;
}
function renderRows(level){const list=state.tax[level];
 $('tab-content').innerHTML='<div class="panel-note">Working draft · changes stay private until Publish Version. Unpublishing a node in the working draft does not erase historical published snapshots.</div><div class="row-list" style="margin-top:12px">'+
 (list.map(x=>`<div class="data-row"><div><strong>${esc(taxonomyName(x))}</strong><small>${esc(x.code)} · ${level==='subjects'?'Weight '+(x.weight_bps/100).toFixed(2)+'% · Questions '+Number(x.question_count||0):'Auto Managed'} · ${esc(parentName(level,x))}${level==='subjects'?' · Difficulty E:'+x.easy_pct+'% M:'+x.medium_pct+'% H:'+x.hard_pct+'%':''}</small></div><div class="row-actions"><span class="status ${x.is_active?'':'archived'}">${x.is_active?'Active':'Inactive'}</span><button class="btn ghost small" data-edit="${x.id}">Edit</button>${level==='subjects'?`<button class="btn ghost small" data-view-subject="${x.id}">View Questions</button><button class="btn ghost danger small" data-delete-subject="${x.id}" ${Number(x.question_count||0)>0?'disabled title="Remove all assigned questions before deleting this subject."':''}>Delete</button>`:''}</div></div>`).join('')||'<p class="empty">No entries yet. Add your first '+esc(labels[level])+'.</p>')+'</div>';
 $('tab-content').querySelectorAll('[data-edit]').forEach(b=>b.addEventListener('click',()=>openNodeEditor(level,Number(b.dataset.edit))));
 $('tab-content').querySelectorAll('[data-delete-subject]').forEach(b=>b.addEventListener('click',async()=>{const id=Number(b.dataset.deleteSubject);if(!confirm('Delete this subject and its empty syllabus branches?'))return;try{await api('admin/exams/'+state.selected.slug+'/taxonomy/subjects/'+id,'DELETE');setNotice('Subject deleted.');await refresh();}catch(err){showError(err);}}));
 $('tab-content').querySelectorAll('[data-view-subject]').forEach(b=>b.addEventListener('click',()=>openSubjectQuestions(Number(b.dataset.viewSubject))));
}
async function openSubjectQuestions(subjectId){
 const subject=state.tax.subjects.find(x=>Number(x.id)===subjectId),dialog=$('subject-questions'),body=$('subject-questions-body');
 $('subject-questions-title').textContent=(subject?taxonomyName(subject):'Subject')+' · Questions';
 dialog.showModal();body.innerHTML='<p class="fine">Loading questions…</p>';
 try{
  const result=await api('admin/exams/'+encodeURIComponent(state.selected.slug)+'/questions?exam_subject_id='+subjectId+'&per_page=100');
  const rows=result.data||[];
  body.innerHTML=rows.map(x=>{const r=x.revision||{};return `<div class="data-row"><div><strong>#${x.id} · ${esc(r.stem_hi||r.stem_en||'Question')}</strong><small>${esc(x.status||'')} · ${esc(x.effective_difficulty||'')} · Revision ${r.revision_no||'—'}</small></div><button class="btn ghost small" data-open-question="${x.id}">Open question</button></div>`;}).join('')||'<p class="empty">No questions are assigned to this subject.</p>';
  body.querySelectorAll('[data-open-question]').forEach(b=>b.addEventListener('click',()=>openSubjectQuestion(Number(b.dataset.openQuestion),subjectId)));
 }catch(err){body.innerHTML='<p class="alert error">'+esc(err.message)+'</p>';showError(err);}
}
async function openSubjectQuestion(assignmentId,subjectId){
 const body=$('subject-questions-body');body.innerHTML='<p class="fine">Loading question…</p>';
 try{
  const x=await api('admin/exams/'+encodeURIComponent(state.selected.slug)+'/questions/'+assignmentId),r=x.revision||{};
  body.innerHTML='<button class="btn ghost small" data-back-subject>← Back to subject questions</button>'+
   `<article class="card"><h3>#${x.id} · ${esc(r.stem_hi||r.stem_en||'Question')}</h3><p class="fine">${esc(x.status||'')} · ${esc(x.effective_difficulty||'')} · Revision ${r.revision_no||'—'}</p>${(r.options||[]).map(o=>`<div class="data-row"><strong>${esc(o.label)}</strong><span>${esc(o.text_hi||o.text_en||'')}</span></div>`).join('')}${r.correct_label?`<p class="fine"><strong>Correct answer:</strong> ${esc(r.correct_label)}</p>`:''}${r.explanation_hi||r.explanation_en?`<p><strong>Explanation:</strong> ${esc(r.explanation_hi||r.explanation_en)}</p>`:''}</article>`;
  body.querySelector('[data-back-subject]').addEventListener('click',()=>openSubjectQuestions(subjectId));
 }catch(err){body.innerHTML='<p class="alert error">'+esc(err.message)+'</p>';showError(err);}
}
function field(name,label,value='',type='text',extras=''){return `<label>${esc(label)}<input name="${esc(name)}" type="${type}" value="${esc(value)}" ${extras}/></label>`;}
function openEditor(title,markup,ctx){state.editing=ctx;$('editor-title').textContent=title;$('form-fields').innerHTML=markup;$('editor').showModal();}
function openExamEditor(edit=false){const e=state.selected;
 const html=(edit?'':'<p class="fine full">Exam code will be generated automatically from the English name. Existing codes remain immutable.</p>')+
 field('name_en','Exam Name (English only)',edit?e.name_en:'','text','required maxlength="160" pattern="[A-Za-z0-9][A-Za-z0-9 .()&/+,\x27:-]*"')+
 field('name_hi','Exam name (Hindi, optional)',edit?e.name_hi:'','text','maxlength="160"')+
 `<fieldset class="full"><legend>Test Center logo</legend><label><input type="radio" name="logo_id" value="" ${!edit||!Number(e.logo_id)?'checked':''}>Default</label>
 ${[1,2,3,4,5].map(id=>`<label style="display:inline-flex;align-items:center"><input type="radio" name="logo_id" value="${id}" ${edit&&Number(e.logo_id)===id?'checked':''}><img width="46" height="46" alt="Logo ${id}" src="./assets/exam-logos/${id}.png"></label>`).join('')}</fieldset>`+
 '<label class="full">Exam Description (English only)<textarea name="description_en" rows="3" maxlength="8000">'+esc(edit?e.description_en||'':'')+'</textarea></label>'+
 '<label>Exam Scope<select name="scope"><option value="state" '+((!edit || e.scope==='state')?'selected':'')+'>State</option><option value="national" '+(edit&&e.scope==='national'?'selected':'')+'>National</option><option value="other" '+(edit&&e.scope==='other'?'selected':'')+'>Other</option></select></label>'+
 field('state_code','State Code (optional)',edit?e.state_code:'')+
 field('syllabus_source_url','Official Syllabus Source URL (https)',edit?e.syllabus_source_url:'','url','maxlength="1000"')+
 field('syllabus_source_reference','Syllabus Notification Reference (optional)',edit?e.syllabus_source_reference:'','text','maxlength="255"')+
 field('syllabus_effective_date','Syllabus Effective Date (optional)',edit?e.syllabus_effective_date?.slice(0,10)||'':'','date')+
 field('sort_order','Display Order',edit?e.sort_order:0,'number','min="0"')+
 (edit?'':`<div class="full"><h3>Exam response &amp; marking rules (draft)</h3><p class="fine">Publish this draft after verifying the official notice. Three decimal places maximum; no default blank penalty.</p></div>
 <label>Option E<select name="policy_fifth_option_mode" required><option value="none">No E — A to D</option><option value="decline">E = Not Attempted</option><option value="answer">Real answer E</option></select></label>
 ${field('policy_correct_marks','Correct marks','1','number','required step="0.001" min="0.001"')}
 ${field('policy_wrong_marks','Wrong marks','0','number','required step="0.001" max="0"')}
 ${field('policy_blank_marks','Blank / no selection marks','0','number','required step="0.001" max="0"')}
 ${field('policy_explicit_skip_marks','E Not Attempted marks','0','number','required step="0.001" max="0"')}
 ${field('policy_source_reference','Official marking source','', 'text','maxlength="255"')}`);
 openEditor(edit?'Edit '+e.name_en:'Create New Exam',html,{kind:'exam',edit});
}
function openNodeEditor(level,id=0){const e=state.selected;const row=state.tax[level].find(x=>x.id===id),creating=!row;
 let html=creating?field('code','Unique code', '', 'text','required pattern="[a-z][a-z0-9_-]{1,79}"'):'';
 html+=field('name','Name (Hindi OR English, as entered)',row?taxonomyName(row):'','text','required maxlength="160"')+
 '<p class="fine full">एक ही Name भरें। Hindi या English—जो लिखेंगे वही सुरक्षित होगा; translation नहीं होगी।</p>'+ 
 (level==='subjects'?field('weight_pct','Official Subject Weight (%) · total 100%',((row?.weight_bps??0)/100).toFixed(2),'number','required min="0" max="100" step="0.01"'):'<div class="full panel-note">Auto Managed: Master/Category/Concept weights are computed on publication. No manual percentage needed.</div>')+
 field('sort_order','Display order',row?.sort_order??0,'number','min="0"');
 if(creating&&level!=='subjects'){
  const options=state.tax[parents[level]].filter(x=>x.is_active).map(x=>`<option value="${x.id}">${esc(taxonomyName(x))}</option>`).join('');
  if(!options){setNotice('First create an active parent '+labels[parents[level]]+'.',true);return;}
  html+=`<label class="full">Parent (${labels[parents[level]]})<select name="parent_id" required>${options}</select></label>`;
 }
 if(level==='subjects'){
  html+='<div class="full panel-note">Difficulty Mix (fixed for every subject): <strong>Easy 20% · Medium 50% · Hard 30% = 100%</strong>. This is applied automatically by the server. Existing subjects with a different mix must be normalized before publishing.</div>'+
    field('expected_time_seconds','Target time / question (seconds)',row?.expected_time_seconds??'','number','min="10" max="7200"');
 }
 if(!creating)html+=`<label class="full"><input type="checkbox" name="is_active" ${row.is_active?'checked':''}/> Active in working draft</label>`;
 openEditor((creating?'Create ':'Edit ')+labels[level],html,{kind:'node',level,id,row});
}
async function saveEditor(evt){evt.preventDefault();
 const ctx=state.editing;const f=new FormData($('editor-form'));const obj={};for(const [key,v] of f)obj[key]=v;
 for(const key of ['sort_order','expected_time_seconds','parent_id'])if(obj[key]!==undefined){if(obj[key]==='')delete obj[key];else obj[key]=Number(obj[key]);}
 if(ctx.kind==='exam'){
   if(!ctx.edit){
     obj.slug=String(obj.name_en||'').trim().toLowerCase().replace(/[^a-z0-9]+/g,'-').replace(/^-+|-+$/g,'').slice(0,80);
     if(obj.slug.length<3)throw Error('Enter a longer English Exam Name to generate the code.');
     const policy={fifth_option_mode:obj.policy_fifth_option_mode,correct_marks:obj.policy_correct_marks,
       wrong_marks:obj.policy_wrong_marks,blank_marks:obj.policy_blank_marks,
       explicit_skip_marks:obj.policy_explicit_skip_marks,source_reference:obj.policy_source_reference};
     for(const key of Object.keys(obj))if(key.startsWith('policy_'))delete obj[key];
     obj.marking_policy=policy;
   }
   if(ctx.edit){obj.revision=state.selected.revision;await api('admin/exams/'+state.selected.slug,'PATCH',obj);}else await api('admin/exams','POST',obj);
 }else {
  if(ctx.level==='subjects'){
   const pct=Number(obj.weight_pct);
   if(!Number.isFinite(pct)||pct<0||pct>100)throw Error('Subject weight must be between 0% and 100%.');
   obj.weight_bps=Math.round(pct*100);
  }
  delete obj.weight_pct;
  const path='admin/exams/'+state.selected.slug+'/taxonomy/'+ctx.level;
  if(ctx.id){obj.revision=ctx.row.revision;obj.is_active=f.has('is_active');await api(path+'/'+ctx.id,'PATCH',obj);}
  else await api(path,'POST',obj);
 }
 $('editor').close();setNotice('Saved. The public syllabus remains unchanged until you publish.');await refresh();
}
function renderPrereq(){const cs=state.tax.concepts.filter(x=>x.is_active),options=cs.map(x=>`<option value="${x.id}">${esc(taxonomyName(x))}</option>`).join('');
 $('tab-content').innerHTML='<div class="panel-note">A prerequisite can only connect active micro concepts within '+esc(state.selected.name_en)+'. Cycles and cross-exam links are prohibited.</div>'+
 `<form id="prereq-form" class="prereq-grid"><label>Concept<select name="concept_id" required>${options}</select></label><label>Requires first<select name="prerequisite_concept_id" required>${options}</select></label><button class="btn primary" type="submit">Add prerequisite</button></form>`+
 '<div class="row-list">'+(state.prerequisites.map(e=>{const a=taxonomyName(cs.find(x=>x.id===e.concept_id))||e.concept_id;
 const b=taxonomyName(cs.find(x=>x.id===e.prerequisite_concept_id))||e.prerequisite_concept_id;
 return `<div class="data-row"><span><b>${esc(a)}</b> requires <b>${esc(b)}</b></span><button class="btn ghost small" data-remove="${e.id}">Remove</button></div>`;}).join('')||'<p class="fine">No prerequisite edges yet.</p>')+'</div>';
 $('prereq-form')?.addEventListener('submit',async e=>{e.preventDefault();try{const form=new FormData(e.target);await api('admin/exams/'+state.selected.slug+'/prerequisites','POST',{concept_id:Number(form.get('concept_id')),prerequisite_concept_id:Number(form.get('prerequisite_concept_id'))});await selectExam(state.selected.slug);setNotice('Prerequisite added.');}catch(err){showError(err);}});
 $('tab-content').querySelectorAll('[data-remove]').forEach(b=>b.addEventListener('click',async()=>{if(!confirm('Remove this prerequisite from the working draft?'))return;try{await api('admin/exams/'+state.selected.slug+'/prerequisites/'+b.dataset.remove,'DELETE');await selectExam(state.selected.slug);}catch(err){showError(err);}}));
}
function snapshotCounts(value,counts={objects:0,subjects:0,masters:0,categories:0,concepts:0}){if(Array.isArray(value)){for(const item of value)snapshotCounts(item,counts);return counts;}if(!value||typeof value!=='object')return counts;counts.objects++;for(const key of ['subjects','masters','categories','concepts'])if(Array.isArray(value[key]))counts[key]+=value[key].length;for(const child of Object.values(value))snapshotCounts(child,counts);return counts;}
function snapshotTree(value,label='Syllabus'){const details=document.createElement('details');details.className='snapshot-node';details.open=label==='Syllabus';const summary=document.createElement('summary');summary.textContent=label;details.append(summary);const entries=Array.isArray(value)?value.map((v,i)=>[String(i+1),v]):Object.entries(value||{}).filter(([key])=>!/(sha|hash)/i.test(key));for(const [key,item]of entries){if(item&&typeof item==='object'){const title=Array.isArray(item)?`${key.replaceAll('_',' ')} (${item.length})`:(taxonomyName(item)||item.code||key);details.append(snapshotTree(item,title));}else{const row=document.createElement('div');row.className='snapshot-field';row.textContent=key.replaceAll('_',' ')+': '+String(item??'—');details.append(row);}}return details;}
function renderSnapshot(target,payload){target.replaceChildren();const counts=snapshotCounts(payload.syllabus),metrics=document.createElement('div');metrics.className='snapshot-metrics';for(const [label,value]of [['Subjects',counts.subjects],['Master topics',counts.masters],['Categories',counts.categories],['Micro concepts',counts.concepts]]){const card=document.createElement('div');card.innerHTML=`<span>${label}</span><strong>${value}</strong>`;metrics.append(card);}target.append(metrics,snapshotTree(payload.syllabus));const technical=document.createElement('details');technical.className='technical-details';technical.innerHTML='<summary>Technical integrity details</summary>';const code=document.createElement('code');code.textContent='SHA-256: '+payload.sha256;technical.append(code);target.append(technical);}
function renderVersions(){ $('tab-content').innerHTML='<div class="panel-note">Published versions are immutable. A new publish creates a new version if the working tree changed.</div><div class="row-list" style="margin-top:12px">'+
 (state.versions.map(v=>`<details class="data-row"><summary><b>Version ${v.version}</b> · ${esc(v.state)} · ${esc(v.published_at)}</summary><button class="btn ghost small" data-version="${v.version}">View visual snapshot</button><div data-display="${v.version}" class="snapshot-view"></div><details class="technical-details"><summary>Technical details</summary><code>SHA-256: ${esc(v.snapshot_sha256)}</code></details></details>`).join('')||'<p class="fine">No published versions.</p>')+'</div>';
 $('tab-content').querySelectorAll('[data-version]').forEach(b=>b.addEventListener('click',async()=>{try{const v=await api('admin/exams/'+state.selected.slug+'/versions/'+b.dataset.version);renderSnapshot($('tab-content').querySelector('[data-display="'+b.dataset.version+'"]'),v);b.disabled=true;b.textContent='Snapshot loaded';}catch(err){showError(err);}}));
}
function renderCompare(){const options=state.exams.filter(e=>e.slug!==state.selected.slug).map(e=>`<option value="${esc(e.slug)}">${esc(e.name_en)} (${esc(e.status)})</option>`).join('');
 $('tab-content').innerHTML=`<div class="panel-note">Compare only — no cross-exam question reuse or learning score transfer is performed.</div><label style="max-width:400px;margin:14px 0">Compare with<select id="compare-select">${options}</select></label><button class="btn ghost" id="compare-now" ${options?'':'disabled'}>Compare working subjects</button><div id="compare-result"></div>`;
 $('compare-now').addEventListener('click',async()=>{try{
 const slug=$('compare-select').value;
 const x=await api('admin/exams/'+slug+'/working');const list=x.working_tree.subjects;
 const a=state.tax.subjects.filter(s=>s.is_active),right=new Map(list.map(s=>[s.code,s]));
 $('compare-result').innerHTML=`<div class="compare-grid" style="margin-top:14px"><div class="card"><h3>${esc(state.selected.name_en)}</h3><ul>${a.map(s=>`<li>${esc(taxonomyName(s))} (E${s.easy_pct}/M${s.medium_pct}/H${s.hard_pct})</li>`).join('')}</ul></div><div class="card"><h3>${esc(x.exam.name_en)}</h3><ul>${list.map(s=>`<li>${esc(s.name_en)} (E${s.easy_pct}/M${s.medium_pct}/H${s.hard_pct})</li>`).join('')}</ul></div></div><p class="panel-note" style="margin-top:12px">Same subject codes: ${[...right.keys()].filter(c=>a.some(s=>s.code===c)).map(esc).join(', ')||'None'}. Matching codes do NOT share questions automatically.</p>`;
 }catch(err){showError(err);}});
}

async function uploadXlsx(path,file){
 const form=new FormData();form.append('file',file);
 const headers={Accept:'application/json',Authorization:'Bearer '+state.token};
 const response=await fetch(state.api+'/api/v1/'+path,{method:'POST',headers,
    credentials:'omit',body:form});
 const data=await response.json().catch(()=>({}));
 if(!response.ok||data.ok===false){
    const errors=data.errors?Object.values(data.errors).flat().join(' · '):null;
    throw Error(errors||data.error||data.message||'Upload failed');
 }
 return data.data??data;
}
function statusCard(title,value,note=''){
 return '<article class="card"><small>'+esc(title)+'</small><strong style="display:block;font-size:24px;margin:5px 0">'+esc(value)+'</strong><p class="fine">'+esc(note)+'</p></article>';
}
async function renderWorkingTree(){
 const target=$('tab-content');target.innerHTML='<p class="fine">Loading complete syllabus tree…</p>';
 try {
  const source=await api('admin/exams/'+state.selected.slug+'/working');
  const tree=source.working_tree;
  target.innerHTML='<div class="panel-note">Each node has one original Name—Hindi or English as typed. No translation; existing published snapshots stay immutable.</div><div class="snapshot-view" id="working-tree"></div>';
  const container=$('working-tree');
  const title=document.createElement('h3');title.textContent=source.exam.name_en+' · Working draft';container.append(title);
  const levels=tree.subjects.map(s=>({name:taxonomyName(s),code:s.code,
    weight_pct:(s.weight_bps/100).toFixed(2),difficulty:'Easy '+s.easy_pct+'% / Medium '+s.medium_pct+'% / Hard '+s.hard_pct+'%',
    masters:s.masters.map(m=>({name:taxonomyName(m),code:m.code,weight_pct:(m.weight_bps/100).toFixed(2),
      categories:m.categories.map(c=>({name:taxonomyName(c),code:c.code,weight_pct:(c.weight_bps/100).toFixed(2),
      concepts:c.concepts.map(k=>({name:taxonomyName(k),code:k.code,weight_pct:(k.weight_bps/100).toFixed(2)}))}))}))
  }));
  container.append(snapshotTree({subjects:levels}));
 }catch(e){showError(e);target.innerHTML='<p class="fine">Could not load tree. Check backend connection and permissions.</p>';}
}
async function renderReadiness(){
 const target=$('tab-content');target.innerHTML='<p class="fine">Checking syllabus and approved question coverage…</p>';
 try{
  const d=await api('admin/exams/'+state.selected.slug+'/readiness');
  const c=d.question_coverage,t=d.taxonomy,v=d.publish_checks;
  const diff=c.approved_by_difficulty;
  target.innerHTML='<div class="panel-note"><b>Publish checks: '+(v.valid?'PASSED':'REVIEW REQUIRED')+'</b><p class="fine">'+
    (v.issues.length?v.issues.map(esc).join(' · '):'All structural checks passed. Question bank supply and Mock Builder validation remain separate.')+
    '</p></div><div class="compare-grid">'+
    statusCard('Subjects',t.subjects)+statusCard('Master Topics',t.masters)+statusCard('Categories',t.categories)+
    statusCard('Micro Concepts',t.concepts)+statusCard('Concepts without approved questions',c.with_zero_approved_questions)+
    statusCard('Concepts with 1–9 questions',c.with_1_to_9_questions)+
    statusCard('Concepts with 10+ questions',c.with_10_plus_questions)+
    statusCard('Approved difficulty E/M/H',diff.easy+' / '+diff.medium+' / '+diff.hard,'Target allocation is always 20/50/30; actual supply may differ')+'</div>'+
    '<h3 style="margin-top:20px">First 100 Concepts with Question Shortages</h3>'+
    (c.shortages_first_100.length?'<div class="row-list">'+c.shortages_first_100.map(x=>
      '<div class="data-row"><div><strong>'+esc(taxonomyName(x))+'</strong><small>'+
      esc(x.subject)+' → '+esc(x.master)+' → '+esc(x.category)+'</small></div>'+
      '<strong>'+x.approved+' approved</strong></div>').join('')+'</div>':'<p class="fine">No concepts below 10 approved questions.</p>');
 }catch(e){showError(e);target.innerHTML='<p class="fine">Unable to calculate readiness.</p>';}
}
function renderImports(){
 const t=$('tab-content');const b=state.stagedImport;
 t.innerHTML='<div class="panel-note"><strong>Safe Gold Standard XLSX Import</strong><p>'+
    'Required source columns include Subject, Master Code, Master Topic, Category Code and Diagnostic Category. Names stay exactly in their source language. Hindi or English, no translation. New nodes have 0% weight until reviewed.</p></div>'+
    '<form id="bulk-stage-form" class="form-grid" style="margin:14px 0">'+
    '<label class="full">XLSX file (10 MB maximum)<input type="file" id="bulk-xlsx" required accept=".xlsx"></label>'+
    '<button class="btn primary" type="submit" '+(state.selected.status==='archived'?'disabled':'')+'>Upload & Validate Draft Preview</button></form>'+
    '<div id="bulk-preview"></div>';
 $('bulk-stage-form').addEventListener('submit',async ev=>{
   ev.preventDefault();const f=$('bulk-xlsx').files?.[0];
   if(!f||f.size>10*1024*1024){setNotice('Select an XLSX file under 10 MB.',true);return}
   try{
    const result=await uploadXlsx('admin/exams/'+state.selected.slug+'/taxonomy-imports',f);
    state.stagedImport=result;
    showImportPreview(result);
   }catch(e){showError(e);}
 });
 if(b)showImportPreview(b);
}
function showImportPreview(result){
 const el=$('bulk-preview');if(!el)return;
 const p=result.preview,invalid=p.errors?.length??0;
 el.innerHTML='<div class="panel-note"><b>Staged Batch '+esc(result.batch_id)+'</b> · '+p.source_rows+' rows · '+
   (invalid?'NEEDS CORRECTIONS':'READY FOR DRAFT COMMIT')+'</div><div class="compare-grid">'+
   Object.entries(p.counts||{}).map(([key,v])=>statusCard(key,v.new+' new / '+v.existing+' existing')).join('')+
   statusCard('Names preserved in source language',p.source_rows,'No translation or second name required')+
   statusCard('Blocked conflict rows',invalid)+'</div>'+
   '<h3 style="margin-top:16px">Original-language Names (sample)</h3>'+ 
   '<div class="row-list">'+(p.sample_nodes||[]).map(x=>
     '<div class="data-row"><div><strong>'+esc(x.level)+' · '+esc(x.source_code)+' → '+esc(x.code)+'</strong>'+
     '<small>Original Name: '+esc(x.name)+'</small></div></div>').join('')+'</div>'+
   '<div class="panel-note"><b>Original-language import notes</b><ul>'+p.notes.map(x=>'<li>'+esc(x)+'</li>').join('')+'</ul></div>'+
   (invalid?'<div class="row-list">'+p.errors.slice(0,30).map(x=>'<div class="data-row">Row '+x.row+': '+esc(x.errors.join('; '))+'</div>').join('')+'</div>':'')+
   (p.warnings?.length?'<details><summary>Source completeness warnings ('+p.warnings.length+')</summary><div class="row-list">'+
     p.warnings.slice(0,30).map(x=>'<div class="data-row">Row '+x.row+': '+esc(x.message)+'</div>').join('')+'</div></details>':'')+
   '<label>Reason for draft import<input id="import-reason" maxlength="250" placeholder="Reviewed taxonomy workbook for selected exam"></label>'+
   '<button id="bulk-commit" class="btn primary" '+(invalid||state.selected.status==='archived'?'disabled':'')+
   '>Commit Reviewed Nodes to Working Draft</button>';
 $('bulk-commit').addEventListener('click',async()=>{
   const reason=$('import-reason').value.trim();
   if(reason.length<8){setNotice('Enter a reason with at least 8 characters.',true);return}
   if(!confirm('Import vetted taxonomy nodes into working DRAFT only? It will not publish a syllabus or modify questions.'))return;
   try{
     const data=await api('admin/exams/'+state.selected.slug+'/taxonomy-imports/'+result.batch_id+'/commit','POST',{
       expected_revision:state.selected.revision,reason});
     state.stagedImport=null;await refresh();
     setNotice('Draft import committed: '+data.created_nodes+' new nodes. Review weightage and readiness before Publish.');
   }catch(e){showError(e)}
 });
}
async function renderImpact(){
 const target=$('tab-content');target.innerHTML='<p class="fine">Loading references to this Exam…</p>';
 try{
  const data=await api('admin/exams/'+state.selected.slug+'/dependencies');
  const counts=data.counts;
  const mismatched=state.tax.subjects.filter(s=>s.is_active&&(s.easy_pct!==20||s.medium_pct!==50||s.hard_pct!==30));
  target.innerHTML='<div class="panel-note">'+esc(data.action_guidance)+'</div><div class="compare-grid">'+
    Object.entries(counts).map(([name,amount])=>statusCard(name.replaceAll('_',' '),amount)).join('')+'</div>'+
    '<div class="panel-note"><h3>Fixed Difficulty 20% Easy / 50% Medium / 30% Hard</h3>'+
    '<p>'+mismatched.length+' legacy Subject(s) need the standardized preset. Applying it creates audited revisions; the published syllabus remains unchanged until Publish Version.</p></div>'+
    '<label>Mandatory correction reason<input id="difficulty-reason" maxlength="250" placeholder="Align exam subjects to fixed 20/50/30 policy"></label>'+
    '<button class="btn ghost" id="apply-difficulty" '+(mismatched.length===0||state.selected.status==='archived'?'disabled':'')+'>Apply 20 / 50 / 30 to Legacy Draft Subjects</button>';
  $('apply-difficulty').addEventListener('click',async()=>{
    const reason=$('difficulty-reason').value.trim();
    if(reason.length<8){setNotice('Provide a reason (minimum 8 characters).',true);return}
    if(!confirm('Apply fixed 20/50/30 to '+mismatched.length+' draft Subject(s)?'))return;
    try{const d=await api('admin/exams/'+state.selected.slug+'/apply-fixed-difficulty','POST',{
        expected_revision:state.selected.revision,reason});
      await refresh();setNotice('Fixed difficulty policy applied to '+d.updated_subjects+' Subject(s).');
    }catch(e){showError(e)}
  });
 }catch(e){showError(e);target.innerHTML='<p class="fine">Impact report unavailable.</p>';}
}

function showError(e){setNotice(e?.message||'Unexpected error',true);}
$('login-form').addEventListener('submit',async e=>{e.preventDefault();try{const form=e.currentTarget;const d=new FormData(form);state.api=String(d.get('api')).replace(/\/$/,'');
 const host=new URL(state.api);if(!['https:','http:'].includes(host.protocol))throw Error('Invalid backend URL');
 if(host.protocol==='http:'&&!['localhost','127.0.0.1',window.location.hostname].includes(host.hostname))throw Error('Use HTTPS except on local development');
 const login=await api('auth/login/password','POST',{identifier:d.get('identifier'),password:d.get('password'),device_name:'web-admin-part04'});
 state.token=login.access_token;form.querySelector('[name="password"]').value='';
 await refresh();$('login-panel').hidden=true;$('admin').hidden=false;$('logout').hidden=false;setNotice('Authenticated. All changes are recorded by the Laravel API.');
 }catch(err){state.token='';showError(err);}});
$('logout').addEventListener('click',async()=>{try{await api('auth/logout','POST');}catch{} state.token='';$('login-panel').hidden=false;$('admin').hidden=true;$('logout').hidden=true;setNotice('Signed out.');});
$('exam-search').addEventListener('input',renderExamList);$('reload').addEventListener('click',()=>refresh().catch(showError));
$('new-exam').addEventListener('click',()=>openExamEditor(false));$('edit-exam').addEventListener('click',()=>openExamEditor(true));
$('archive-exam').addEventListener('click',async()=>{
 try{
  const impact=await api('admin/exams/'+state.selected.slug+'/dependencies');
  const x=impact.counts;
  const message='Archive this Exam? Existing published versions and student results remain historical.\n\n'+
    'Approved questions: '+x.approved_questions+'\nMock versions: '+x.published_mocks+
    '\nStudent attempts: '+x.attempts+'\n\nReview the Dependencies tab before proceeding.';
  if(!confirm(message))return;
  await api('admin/exams/'+state.selected.slug+'/archive','POST',{revision:state.selected.revision});
  await refresh();setNotice('Exam archived. Existing published results and history are retained.');
 }catch(err){showError(err)}
});
$('publish').addEventListener('click',async()=>{if(!confirm('Publish the current working syllabus as a new immutable version?'))return;
 try{const r=await api('admin/exams/'+state.selected.slug+'/publish','POST',{expected_revision:state.selected.revision});await refresh();setNotice('Published syllabus version '+r.version+'. Integrity hash is available in Technical details.');}catch(err){showError(err);}});
$('tabs').querySelectorAll('[data-tab]').forEach(b=>b.addEventListener('click',()=>{state.tab=b.dataset.tab;renderTab();}));
$('add-node').addEventListener('click',()=>openNodeEditor(state.tab));
$('close-dialog').addEventListener('click',()=>$('editor').close());$('cancel-editor').addEventListener('click',()=>$('editor').close());
$('close-subject-questions').addEventListener('click',()=>$('subject-questions').close());
$('editor-form').addEventListener('submit',e=>saveEditor(e).catch(showError));

// Part 12: same-origin, in-memory bearer handoff from the trusted unified console.
// The standalone sign-in form still works when opened outside the console.
window.addEventListener('message',async event=>{
 if(window.parent===window||event.source!==window.parent||event.origin!==window.location.origin)return;
 const d=event.data;
 if(!d||d.type!=='vertex-admin-session-v1'||typeof d.base!=='string'||typeof d.token!=='string'||d.token.length<10)return;
 try{
  const url=new URL(d.base);
  if(!(url.protocol==='https:'||(url.protocol==='http:'&&['localhost','127.0.0.1',window.location.hostname].includes(url.hostname))))throw Error('HTTPS required for module session.');
  state.api=d.base;state.token=d.token; await refresh();
  $('login-panel').hidden=true;$('admin').hidden=false;$('logout').hidden=true;setNotice('Connected through the central Admin Console.');
 }catch(e){showError(e);}
});
})();
