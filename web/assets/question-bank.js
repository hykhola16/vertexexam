(()=>{'use strict';
const $=id=>document.getElementById(id);
const S={api:'',token:'',exams:[],exam:null,pattern:null,patterns:[],subjects:[],concepts:[],questions:[],paging:{current_page:1,last_page:1},tab:'questions',editing:null,batch:null,perms:new Set(),poll:null,batchFilter:'',batchSearch:''};
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const msg=(t,bad=false)=>{$('notice').textContent=t;$('notice').className='alert '+(bad?'error':'success');};
const fail=e=>msg(e.message||'Action failed',true);
async function api(path,method='GET',body,upload=false,full=false){let headers={'Accept':'application/json'};if(S.token)headers.Authorization='Bearer '+S.token;if(!upload)headers['Content-Type']='application/json';const response=await fetch(S.api+'/api/v1/'+path,{method,headers,body:body===undefined?undefined:(upload?body:JSON.stringify(body)),credentials:'omit'});let result={};try{result=await response.json();}catch{}if(!response.ok)throw Error(result.error||result.message||JSON.stringify(result.errors)||'HTTP '+response.status);return full?result:(result.data??result);}
const base=()=>`admin/exams/${encodeURIComponent(S.exam.slug)}`;
async function loadExams(){const r=await api('admin/exams?status=published&per_page=100');S.exams=r.data??[];$('exam-select').innerHTML='<option value="">Select published exam</option>'+S.exams.map(e=>`<option value="${esc(e.slug)}">${esc(e.name_en)} · ${esc(e.slug)}</option>`).join('');}
async function selectExam(slug){S.exam=S.exams.find(e=>e.slug===slug)||null;S.pattern=null;S.subjects=[];S.questions=[];
$('empty').hidden=!!S.exam;$('content').hidden=!S.exam;if(!S.exam)return;
const [patterns,subjects,concepts,questions]=await Promise.all([api(base()+'/question-patterns'),api(base()+'/taxonomy/subjects'),api(base()+'/taxonomy/concepts'),api(base()+'/questions?per_page=100')]);
S.patterns=patterns;S.pattern=patterns.find(p=>p.state==='published')||null;S.subjects=subjects;S.concepts=concepts;S.questions=questions.data??[];S.paging={current_page:questions.current_page||1,last_page:questions.last_page||1};
$('exam-card').textContent=`${S.exam.name_en} — ${S.pattern?'Pattern v'+S.pattern.version+' · '+S.pattern.fifth_option_mode:'No published pattern'}`;
render();}
async function refresh(){if(S.exam)await selectExam(S.exam.slug);}
function render(){document.querySelectorAll('[data-tab]').forEach(b=>b.classList.toggle('active',b.dataset.tab===S.tab));
const help={questions:'Exam-specific questions. No cross-exam auto-sharing.',pattern:'5th option E can be decline or an actual answer; patterns are versioned.',import:'Upload up to 5,000 questions, preview validation results and submit eligible questions in one action.',review:'Only a different authorized reviewer may approve content.',reports:'Review student reports and record resolution.'};
$('tab-title').textContent={questions:'Question Bank',pattern:'Response & Marking Policy',import:'Bulk Import',review:'Review Queue',reports:'Question Reports'}[S.tab];$('tab-help').textContent=help[S.tab];$('new-question').hidden=S.tab!=='questions';
if(S.tab==='pattern')renderPattern();else if(S.tab==='import')renderImport();else if(S.tab==='reports')renderReports();else if(S.tab==='review')loadQuestionPage(1,true).catch(fail);else renderQuestions(false);}
function renderPattern(){const p=S.pattern;const versions=S.patterns;
$('view').innerHTML=`<div class="qb-grid"><div class="qb-panel"><h3>Active Published Pattern</h3>${p?`<p><span class="qb-tag approved">Version ${p.version}</span> ${esc(p.fifth_option_mode)}</p><p>Answer choices: <b>${p.answer_choice_count}</b></p><p>Correct ${p.correct_marks}, Wrong ${p.wrong_marks}, E/Explicit Skip ${p.explicit_skip_marks}, Blank ${p.blank_marks}</p><p class="qb-mini">Source: ${esc(p.source_reference||'not supplied')}</p>`:'<p class="qb-warning">Publish a verified exam-specific policy before adding questions.</p>'}</div><div class="qb-panel"><h3>Create New Pattern Version</h3><form id="pattern-form" class="form-grid"><label>Fifth option behaviour<select name="fifth_option_mode"><option value="none">4 answers (no E)</option><option value="decline">A–D answers + E = Not Attempted</option><option value="answer">A–E are real answer choices</option></select></label><label>Correct marks<input name="correct_marks" type="number" step="0.001" value="1" required></label><label>Wrong marks<input name="wrong_marks" type="number" step="0.001" value="0" required></label><label>Explicit skip marks<input name="explicit_skip_marks" type="number" step="0.001" value="0" required></label><label>Blank marks<input name="blank_marks" type="number" step="0.001" value="0" required></label><label>Official source / advertisement<input name="source_reference" maxlength="255" placeholder="Official notice / year"></label><label class="qb-full">Source note<textarea name="source_note" placeholder="Record official marking policy"></textarea></label><button class="btn primary qb-full" type="submit">Create Draft Policy</button></form></div></div><div class="qb-panel"><h3>Policy Version History</h3><div class="qb-list">${versions.map(v=>`<div class="qb-line"><span>Version ${v.version} · <span class="qb-tag">${esc(v.state)}</span> · ${esc(v.fifth_option_mode)}</span>${v.state==='draft'?`<div class="qb-controls"><button class="btn primary small" data-publish="${v.version}">Publish</button><button class="btn ghost small" data-discard="${v.version}">Discard draft</button></div>`:''}</div>`).join('')||'No patterns yet'}</div></div>`;
$('pattern-form').addEventListener('submit',async e=>{e.preventDefault();try{const f=new FormData(e.target);const body=Object.fromEntries(f);body.answer_choice_count=body.fifth_option_mode==='answer'?5:4;await api(base()+'/question-patterns','POST',body);msg('Policy draft created. Publish after verifying official rules.');await refresh();}catch(e){fail(e);}});
$('view').querySelectorAll('[data-publish]').forEach(b=>b.addEventListener('click',async()=>{if(!confirm('Publish this exam-specific marking policy? Existing published patterns remain historic.'))return;try{await api(base()+`/question-patterns/${b.dataset.publish}/publish`,'POST',{});await refresh();msg('Policy published.');}catch(e){fail(e);}}));
$('view').querySelectorAll('[data-discard]').forEach(b=>b.addEventListener('click',async()=>{if(!confirm('Discard this unpublished policy draft?'))return;try{await api(base()+`/question-patterns/${b.dataset.discard}`,'DELETE');await refresh();msg('Draft discarded.');}catch(e){fail(e);}}));}
async function loadQuestionPage(page=1,review=false){
 const path=base()+`/questions?per_page=100&page=${page}`+(review?'&status=in_review':'');
 const result=await api(path);S.questions=result.data||[];
 S.paging={current_page:result.current_page||page,last_page:result.last_page||1};
 renderQuestions(review);
}
function renderQuestions(review=false){let list=review?S.questions.filter(x=>x.status==='in_review'):S.questions;
$('view').innerHTML=`<div class="qb-panel qb-line"><p class="qb-mini">${list.length} entries loaded (page ${S.paging.current_page} of ${S.paging.last_page}). ${review?'Reviewer must differ from author.':'Create, submit, then approve by a second authorized reviewer.'}</p><button class="btn ghost small" id="qrefresh">Refresh</button></div><div class="qb-list">${list.map(x=>{const r=x.revision||{};return `<article class="qb-panel"><div class="qb-line"><strong>#${x.id} · ${esc(r.stem_hi||r.stem_en||'Question')}</strong><span class="qb-tag ${esc(x.status)}">${esc(x.status)}</span>${x.source_metadata?.approval_mode==='batch_automatic_checks'?'<span class="qb-tag">Batch Approved · Not Independently Verified</span>':''}</div><p class="qb-mini">Exam ${x.exam_id} · Subject ${x.exam_subject_id} · ${esc(x.effective_difficulty)} · ${r.choice_count||'?'} answers · Revision ${r.revision_no||'?'}</p><div class="qb-controls"><button class="btn ghost small" data-show="${x.id}">Preview</button>${x.status==='draft'||x.status==='rejected'?`<button class="btn ghost small" data-edit="${x.id}">Edit</button><button class="btn ghost small" data-remap="${x.id}">Revalidate Policy</button><button class="btn primary small" data-submit="${x.id}">Submit for Review</button>`:''}${x.status==='in_review'?`<button class="btn primary small" data-review="${x.id}" data-action="approve">Approve</button><button class="btn ghost small" data-review="${x.id}" data-action="reject">Reject</button>`:''}${x.status==='approved'?`<button class="btn ghost small" data-share="${x.id}">Share to Another Exam</button>`:''}</div><div class="qb-preview" id="preview-${x.id}" hidden></div></article>`;}).join('')||'<div class="empty">No questions in this view.</div>'}</div><div class="qb-controls"><button id="prev-page" class="btn ghost small" ${S.paging.current_page<=1?'disabled':''}>Previous Page</button><span class="qb-mini">${S.paging.current_page} / ${S.paging.last_page}</span><button id="next-page" class="btn ghost small" ${S.paging.current_page>=S.paging.last_page?'disabled':''}>Next Page</button></div>`;
$('qrefresh').addEventListener('click',()=>loadQuestionPage(S.paging.current_page,review).catch(fail));
$('prev-page').addEventListener('click',()=>loadQuestionPage(S.paging.current_page-1,review).catch(fail));
$('next-page').addEventListener('click',()=>loadQuestionPage(S.paging.current_page+1,review).catch(fail));
$('view').querySelectorAll('[data-show]').forEach(b=>b.addEventListener('click',()=>{let x=list.find(x=>x.id===Number(b.dataset.show));let r=x.revision,p=$(`preview-${x.id}`);p.hidden=!p.hidden;if(!p.hidden)p.innerHTML=`<h3>${esc(r.stem_hi||r.stem_en)}</h3>`+(r.options||[]).map(o=>`<div class="qb-option"><strong>${esc(o.label)}</strong><span>${esc(o.text_hi||o.text_en)}</span></div>`).join('')+(S.pattern?.fifth_option_mode==='decline'&&r.choice_count===4?'<div class="qb-option decline"><strong>E</strong><span>प्रश्न नहीं करना चाहता / Not Attempted</span></div>':'')+`<p class="qb-mini">Correct answer (ADMIN only): ${esc(r.correct_label)} · ${esc(r.explanation_hi||r.explanation_en||'No explanation')}</p>`;}));
$('view').querySelectorAll('[data-edit]').forEach(b=>b.addEventListener('click',()=>openEditor(list.find(x=>x.id===Number(b.dataset.edit)))));
$('view').querySelectorAll('[data-remap]').forEach(b=>b.addEventListener('click',async()=>{
 const x=list.find(q=>q.id===Number(b.dataset.remap));
 if(!S.pattern || Number(x.revision?.choice_count)!==Number(S.pattern.answer_choice_count)){
   msg('Question has different option count. Revise the content first.',true);return;
 }
 if(!x.exam_micro_concept_id){msg('Micro Concept mapping required before approval.',true);return;}
 if(!confirm('Revalidate this question mapping against the current exam syllabus and marking pattern?'))return;
 try{await api(base()+`/questions/${x.id}/mapping`,'PATCH',{});await refresh();msg('Draft pinned to current exam syllabus/policy. Submit for review.');}catch(e){fail(e);}
}));
$('view').querySelectorAll('[data-submit]').forEach(b=>b.addEventListener('click',async()=>{try{await api(base()+`/questions/${b.dataset.submit}/submit`,'POST',{});await refresh();msg('Submitted for independent review.');}catch(e){fail(e);}}));
 $('view').querySelectorAll('[data-review]').forEach(b=>b.addEventListener('click',async()=>{const action=b.dataset.action,reason=action==='reject'?await reasonDialog('Reject Question'):null;if(action==='reject'&&!reason)return;try{await api(base()+'/questions/'+b.dataset.review+'/review','POST',{action,reason});await refresh();msg('Review saved.')}catch(err){fail(err)}}));
 $('view').querySelectorAll('[data-share]').forEach(b=>b.addEventListener('click',async()=>{const selected=list.find(x=>x.id===Number(b.dataset.share));if(selected)await shareWizard(selected);}));}
function reasonDialog(title){
 return new Promise(resolve=>{
  const dlg=document.createElement('dialog');dlg.className='qb-dialog';
  const f=document.createElement('form');f.className='form-grid';
  const h=document.createElement('h2');h.textContent=title;
  const label=document.createElement('label');label.textContent='Reason / Resolution';
  const t=document.createElement('textarea');t.required=true;t.minLength=10;t.maxLength=4000;t.rows=4;
  label.append(t);
  const actions=document.createElement('div');actions.className='dialog-actions';
  const cancel=document.createElement('button');cancel.type='button';cancel.className='btn ghost';cancel.textContent='Cancel';
  const save=document.createElement('button');save.type='submit';save.className='btn primary';save.textContent='Confirm';
  actions.append(cancel,save);f.append(h,label,actions);dlg.append(f);document.body.append(dlg);
  let done=false;cancel.onclick=()=>dlg.close();
  f.onsubmit=e=>{e.preventDefault();const value=t.value.trim();if(value.length<10)return;done=true;resolve(value);dlg.close()};
  dlg.addEventListener('close',()=>{if(!done)resolve(null);dlg.remove()},{once:true});dlg.showModal();
 });
}
async function shareWizard(assignment){
 const targets=S.exams.filter(e=>e.id!==S.exam.id);
 if(!targets.length){msg('No other published Exam available.',true);return}
 const dlg=document.createElement('dialog');dlg.className='qb-dialog';
 const f=document.createElement('form');f.className='form-grid';
 const h=document.createElement('h2');h.textContent='Share Question — choose names, not numeric IDs';f.append(h);
 function select(label,items){const wrapper=document.createElement('label');wrapper.textContent=label;
  const sel=document.createElement('select');for(const item of items)sel.append(new Option(item[1],item[0]));
  wrapper.append(sel);f.append(wrapper);return sel;}
 const target=select('Target Exam',targets.map(e=>[e.slug,e.name_en]));
 const subject=select('Subject',[]),concept=select('Micro Concept',[]);
 const difficulty=select('Difficulty',[['easy','Easy'],['medium','Medium'],['hard','Hard']]);difficulty.value='medium';
 const actions=document.createElement('div');actions.className='dialog-actions';
 const cancel=document.createElement('button');cancel.type='button';cancel.textContent='Cancel';cancel.className='btn ghost';
 const submit=document.createElement('button');submit.type='submit';submit.textContent='Create Draft Share';submit.className='btn primary';
 actions.append(cancel,submit);f.append(actions);dlg.append(f);document.body.append(dlg);
 cancel.onclick=()=>dlg.close();dlg.addEventListener('close',()=>dlg.remove(),{once:true});
 let concepts=[];
 async function load(){subject.replaceChildren(new Option('Loading…',''));concept.replaceChildren();
  try{const [subs,cons]=await Promise.all([
   api('admin/exams/'+encodeURIComponent(target.value)+'/taxonomy/subjects'),
   api('admin/exams/'+encodeURIComponent(target.value)+'/taxonomy/concepts')]);
   concepts=cons;subject.replaceChildren();
   for(const x of subs)subject.append(new Option(x.name_hi||x.name_en,String(x.id)));filterConcepts();
  }catch(e){subject.replaceChildren();fail(e)}}
 function filterConcepts(){concept.replaceChildren();
  for(const x of concepts.filter(c=>c.exam_subject_id===Number(subject.value)))
   concept.append(new Option(x.name_hi||x.name_en,String(x.id)));}
 target.onchange=load;subject.onchange=filterConcepts;
 f.onsubmit=async e=>{e.preventDefault();
  const chosen=targets.find(x=>x.slug===target.value);
  if(!chosen||!Number(subject.value)||!Number(concept.value)){msg('Select Exam, Subject, Micro Concept.',true);return}
  submit.disabled=true;
  try{await api(base()+'/questions/'+assignment.id+'/share','POST',{
    target_exam_id:chosen.id,exam_subject_id:Number(subject.value),
    exam_micro_concept_id:Number(concept.value),effective_difficulty:difficulty.value
  });dlg.close();msg('Draft share request created; no automatic cross-exam publication.')}
  catch(err){fail(err)}finally{submit.disabled=false}
 };
 dlg.showModal();await load();
}
function optionRows(count,previous=[]){return Array.from({length:count},(_,i)=>{const label='ABCDE'[i],o=previous[i]||{};return `<div class="qb-card qb-grid"><strong>${label}</strong><span class="qb-mini">Answer choice (not E skip unless 5 actual answers)</span><label>Hindi<textarea data-opt="${label}" data-lang="hi">${esc(o.text_hi||'')}</textarea></label><label>English (optional)<textarea data-opt="${label}" data-lang="en">${esc(o.text_en||'')}</textarea></label><label class="qb-full">Option image (optional)<input type="file" accept="image/png,image/jpeg,image/webp" data-option-file="${label}"><input type="hidden" data-option-media="${label}" value="${esc(o.media_asset_id||'')}"></label></div>`;}).join('');}
function openEditor(x=null){if(!S.pattern){msg('First publish this exam\'s response policy.',true);S.tab='pattern';render();return;}if(!S.subjects.length){msg('Create exam subjects first.',true);return;}
S.editing=x;$('editor-title').textContent=x?'Revise Question #'+x.id:'New Exam-scoped Question';const rev=x?.revision;
$('editor-fields').innerHTML=`<p class="qb-info">Exam: <b>${esc(S.exam.name_en)}</b> · Pattern v${S.pattern.version} · ${esc(S.pattern.fifth_option_mode)} · ${S.pattern.answer_choice_count} real answers ${S.pattern.fifth_option_mode==='decline'?' + E = Not Attempted':''}</p><div class="form-grid"><label>Subject<select name="exam_subject_id" ${x?'disabled':''} required>${S.subjects.map(s=>`<option value="${s.id}" ${s.id===x?.exam_subject_id?'selected':''}>${esc(s.name_en)}</option>`).join('')}</select></label><label>Difficulty<select name="effective_difficulty" ${x?'disabled':''}><option>easy</option><option selected>medium</option><option>hard</option></select></label><label class="qb-full">Micro Concept<select name="exam_micro_concept_id" ${x?'disabled':''} required>${S.concepts.filter(c=>c.exam_subject_id===(x?.exam_subject_id??S.subjects[0]?.id)).map(c=>`<option value="${c.id}" ${c.id===x?.exam_micro_concept_id?'selected':''}>${esc(c.name_en)} / ${esc(c.name_hi)}</option>`).join('')}</select></label><label class="qb-full">Question (Hindi)<textarea name="stem_hi">${esc(rev?.stem_hi||'')}</textarea></label><label class="qb-full">Question (English)<textarea name="stem_en">${esc(rev?.stem_en||'')}</textarea></label></div><div class="form-grid"><label>Question image (optional)<input type="file" name="stem_image_file" accept="image/png,image/jpeg,image/webp"><input name="stem_media_asset_id" type="hidden" value="${esc(rev?.metadata?.stem_media_asset_id||'')}"></label><label>Explanation image (optional)<input type="file" name="explanation_image_file" accept="image/png,image/jpeg,image/webp"><input name="explanation_media_asset_id" type="hidden" value="${esc(rev?.metadata?.explanation_media_asset_id||'')}"></label><label>PYQ source / year (optional)<input name="source_type" value="${esc(x?.source_metadata?.source_type||'')}" placeholder="original or PYQ"></label><label>PYQ year<input name="year" value="${esc(x?.source_metadata?.year||'')}" placeholder="2025" maxlength="4"></label><label>Shift<input name="shift" maxlength="80" value="${esc(x?.source_metadata?.shift||'')}"></label><label class="qb-full"><input type="checkbox" name="verified_pyq" style="width:auto" ${x?.source_metadata?.verified_pyq?'checked':''}> Verified PYQ source (only after checking official paper)</label></div><h3>Answer Options</h3><div class="qb-list" id="editor-options">${optionRows(Number(S.pattern.answer_choice_count),rev?.options)}</div><div class="form-grid"><label>Correct Answer<select name="correct_label">${'ABCDE'.slice(0,Number(S.pattern.answer_choice_count)).split('').map(l=>`<option ${rev?.correct_label===l?'selected':''}>${l}</option>`).join('')}</select></label><label class="qb-full">Explanation (Hindi)<textarea name="explanation_hi">${esc(rev?.explanation_hi||'')}</textarea></label><label class="qb-full">Explanation (English)<textarea name="explanation_en">${esc(rev?.explanation_en||'')}</textarea></label></div>`;
const editor=$('editor');editor.scrollTop=0;editor.showModal();requestAnimationFrame(()=>{editor.scrollTop=0;});
 const subjectSelect=$('editor-fields').querySelector('[name="exam_subject_id"]');const conceptSelect=$('editor-fields').querySelector('[name="exam_micro_concept_id"]');
 if(subjectSelect&&conceptSelect&&!x)subjectSelect.addEventListener('change',()=>{const id=Number(subjectSelect.value);conceptSelect.innerHTML=S.concepts.filter(c=>c.exam_subject_id===id).map(c=>`<option value="${c.id}">${esc(c.name_en)} / ${esc(c.name_hi)}</option>`).join('');});
}
async function saveQuestion(e){e.preventDefault();if(!S.pattern)return;const f=new FormData(e.target),body={...Object.fromEntries(f),options:[]};for(const label of 'ABCDE'.slice(0,Number(S.pattern.answer_choice_count))){body.options.push({label,text_hi:e.target.querySelector(`[data-opt="${label}"][data-lang="hi"]`).value,text_en:e.target.querySelector(`[data-opt="${label}"][data-lang="en"]`).value});}
try{
   const upload=async file=>{if(!file||!file.size)return null;const data=new FormData();data.append('file',file);const media=await api('admin/media','POST',data,true);return Number(media.id);};
   const stemFile=f.get('stem_image_file'),expFile=f.get('explanation_image_file');
   let stemId=await upload(stemFile)||Number(body.stem_media_asset_id||0);
   let explanationId=await upload(expFile)||Number(body.explanation_media_asset_id||0);
   body.metadata={...(S.editing?.revision?.metadata||{})};
   if(stemId)body.metadata.stem_media_asset_id=stemId;
   if(explanationId)body.metadata.explanation_media_asset_id=explanationId;
   delete body.stem_image_file;delete body.explanation_image_file;
   delete body.stem_media_asset_id;delete body.explanation_media_asset_id;
   for(const option of body.options){
     const file=e.target.querySelector(`[data-option-file="${option.label}"]`)?.files?.[0];
     const current=e.target.querySelector(`[data-option-media="${option.label}"]`)?.value;
     const id=await upload(file)||Number(current||0);
     if(id)option.media_asset_id=id;
   }
 }catch(ex){fail(ex);return;}
 const isVerifiedPyq=e.target.elements.verified_pyq.checked;const updateSource=!!(body.source_type||body.year||body.shift||isVerifiedPyq);body.source_metadata={source_type:body.source_type||'original',year:body.year||null,shift:body.shift||null,verified_pyq:isVerifiedPyq};
 delete body.source_type;delete body.year;delete body.shift;delete body.verified_pyq;
 try{const x=S.editing;if(!x){body.exam_subject_id=Number(body.exam_subject_id);body.exam_micro_concept_id=Number(body.exam_micro_concept_id);await api(base()+'/questions','POST',body);}else{delete body.exam_subject_id;delete body.exam_micro_concept_id;delete body.effective_difficulty;const newSource=body.source_metadata;delete body.source_metadata;await api(base()+`/questions/${x.id}/revision`,'PUT',body);if(updateSource)await api(base()+`/questions/${x.id}/mapping`,'PATCH',{source_metadata:newSource});} $('editor').close();await refresh();msg('Question saved as draft. Submit for independent review.');}catch(ex){fail(ex);}}
function mayBatchPublish(){return S.perms.has('questions.batch_publish')}
async function loadImportHistory(){
 const list=$('recent-imports');if(!list)return;
 try{
  const batches=await api(base()+'/central-question-imports');
  list.innerHTML=(batches.data||[]).map(x=>`<button type="button" class="btn ghost small" data-batch="${x.id}">#${x.id} · ${esc(x.filename)} · ${esc(x.status)} · ${x.total_rows} rows</button>`).join('')||'<p class="qb-mini">No previous uploads.</p>';
  list.querySelectorAll('[data-batch]').forEach(b=>b.addEventListener('click',async()=>{
    try{const id=Number(b.dataset.batch);const detail=await api(base()+`/central-question-imports/${id}`,'GET',undefined,false,true);
      S.batch=detail.data;await renderBatch(1);
    }catch(err){fail(err)}
  }));
 }catch(e){list.textContent='Import history unavailable for this account.'}
}
function renderImport(){
 const targets=S.exams.map(e=>`<label class="qb-target"><input type="checkbox" name="target_exam_ids[]" value="${e.id}" ${e.id===S.exam.id?'checked disabled':''}> ${esc(e.name_en)} · ${esc(e.slug)}</label>`).join('');
 $('view').innerHTML=`<div class="qb-panel"><h3>Central Question Bank — Smart Bulk Import</h3>
 <p class="qb-info">Choose Normal or PYQ, download the matching 26-column template, then upload it for row-by-row validation. Taxonomy names stay Hindi + English. English-subject content is stored only in English, Hindi-subject content only in Hindi, and every other subject remains bilingual. One canonical question can be reused across selected exams.</p>
 <form id="central-import-form" class="form-grid">
 <label>Question Type<select name="question_type" id="import-question-type"><option value="normal">Normal</option><option value="pyq">PYQ</option></select></label>
 <label>Template<button class="btn ghost" type="button" id="download-import-template">Download XLSX Template</button></label>
 <label class="qb-full">Share with Exams (source exam always included)<div class="qb-targets" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:8px;margin:8px 0">${targets}</div></label>
 <label>Source Exam Subject (for legacy 23-column files)<select name="default_subject_id"><option value="">Use XLSX taxonomy codes</option>${S.subjects.map(s=>`<option value="${s.id}">${esc(s.name_hi||s.name_en)}</option>`).join('')}</select></label>
 <label>File (up to 10 MB, 5,000 rows; over 500 needs an asynchronous Queue Worker)<input name="file" type="file" accept=".xlsx,.csv,.json" required></label>
 <label class="qb-full"><input type="checkbox" name="partial_import" value="1" checked style="width:auto"> Import only clean rows; invalid and conflict rows stay blocked (required for >500 rows)</label>
 <label class="qb-full"><input type="checkbox" name="production_submit" value="1" ${mayBatchPublish()?'checked':'disabled'} style="width:auto"> <strong>One-Click Production Batch</strong> — approved automatically after strict structural checks; NOT independently fact-verified. ${mayBatchPublish()?'':'Only privileged Super Admin can enable this.'}</label>
 <label class="qb-full">Production Approval Reason (only for batch mode)<textarea name="production_reason" minlength="10" maxlength="250" placeholder="I reviewed the source file and accept batch publication under automatic checks only."></textarea></label>
 <p class="qb-info qb-full">Question Reports remain enabled. Wrong answers or explanations can be reported by students; Admin will correct them through the audited revision process.</p>
 <button class="btn primary qb-full" type="submit">Upload → Automatic Checks → Preview</button></form><div class="qb-panel"><h3>Recent Import Batches</h3><div id="recent-imports" class="qb-controls">Loading previous uploads…</div></div><div id="batch-result"></div></div>`;
 loadImportHistory().catch(fail);
 if(S.batch)renderBatch().catch(fail);
 $('download-import-template').addEventListener('click',async()=>{
   const type=$('import-question-type').value;
   try{const response=await fetch(S.api+'/api/v1/'+base()+`/central-question-imports/template?question_type=${encodeURIComponent(type)}`,{headers:{Authorization:'Bearer '+S.token,Accept:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'},credentials:'omit'});
    if(!response.ok){let problem={};try{problem=await response.json()}catch{}throw Error(problem.error||problem.message||'Template download failed')}
    const blob=await response.blob(),url=URL.createObjectURL(blob),link=document.createElement('a');
    link.href=url;link.download=`vertexexam-${S.exam.slug}-${type}-questions.xlsx`;link.click();setTimeout(()=>URL.revokeObjectURL(url),30000);
   }catch(error){fail(error)}
 });
 $('central-import-form').addEventListener('submit',async e=>{e.preventDefault();try{
    const form=new FormData(e.target);form.append('target_exam_ids[]',String(S.exam.id));
    const selected=[...new Set(form.getAll('target_exam_ids[]').map(Number))];
    form.delete('target_exam_ids[]');selected.forEach(id=>form.append('target_exam_ids[]',String(id)));
    if(!form.get('default_subject_id'))form.delete('default_subject_id');
    if(!form.get('partial_import'))form.append('partial_import','0');
    if(!form.get('production_submit')){form.append('production_submit','0');form.delete('production_reason');}
    else if(String(form.get('production_reason')||'').trim().length<10)throw Error('Production batch requires a reason (minimum 10 characters).');
    const batch=await api(base()+'/central-question-imports','POST',form,true);
    S.batch=batch;await renderBatch();msg('Preview staged. Review errors/conflicts, then submit eligible rows.');
 }catch(err){fail(err);}});
}
function importRowEditor(){
 let dialog=$('import-row-editor');if(dialog)return dialog;
 dialog=document.createElement('dialog');dialog.id='import-row-editor';dialog.className='qb-dialog qb-import-dialog';
 dialog.innerHTML=`<form id="import-row-form"><div class="line"><div><h2>Edit Import Row</h2><p class="qb-mini" id="import-row-meta"></p></div><button class="btn ghost" type="button" id="close-import-row">Close</button></div>
 <div class="qb-editor-section"><h3>Taxonomy mapping</h3><div class="form-grid" id="import-taxonomy-fields"></div></div>
 <div class="qb-editor-section"><h3>Question</h3><div class="form-grid" id="import-question-fields"></div></div>
 <div class="qb-editor-section"><h3>Answer options</h3><div class="qb-option-editor" id="import-option-fields"></div></div>
 <div class="qb-editor-section"><h3>Explanation & source</h3><div class="form-grid" id="import-source-fields"></div></div>
 <details class="qb-technical"><summary>Technical details: extra source columns</summary><pre id="import-extra-fields"></pre></details>
 <div class="dialog-actions"><button class="btn ghost" type="button" id="cancel-import-row">Cancel</button><button class="btn primary" type="submit">Save & Revalidate Row</button></div></form>`;
 document.body.append(dialog);$('close-import-row').onclick=$('cancel-import-row').onclick=()=>dialog.close();return dialog;
}
function editorField(container,key,label,value,type='text',options=[]){
 const wrapper=document.createElement('label');wrapper.textContent=label;let control;
 if(type==='textarea'){control=document.createElement('textarea');}
 else if(type==='select'){control=document.createElement('select');for(const [v,t] of options){const o=document.createElement('option');o.value=v;o.textContent=t;control.append(o);}}
 else{control=document.createElement('input');control.type=type;}
 control.name=key;control.value=value??'';wrapper.append(control);container.append(wrapper);return control;
}
function optionMap(source){
 const out={};if(Array.isArray(source.options))for(const option of source.options)out[String(option.label||'').toUpperCase()]={...option};
 for(const label of ['A','B','C','D','E'])if(!out[label])out[label]={label,text_en:source['option_'+label.toLowerCase()+'_en']||'',text_hi:source['option_'+label.toLowerCase()+'_hi']||''};
 return out;
}
async function editImportRow(row,save){
 const dialog=importRowEditor(),source=JSON.parse(JSON.stringify(row.source||{}));$('import-row-meta').textContent=`Row ${row.row_no} · Current status: ${row.status}`;
 const taxonomy=$('import-taxonomy-fields'),question=$('import-question-fields'),options=$('import-option-fields'),sourceBox=$('import-source-fields');taxonomy.replaceChildren();question.replaceChildren();options.replaceChildren();sourceBox.replaceChildren();
 const taxonomyFields=[['exam_code','Source exam code (auto)'],['exam_subject_id','Existing subject ID'],['subject_code','Subject code'],['subject_name_en','Subject (English)'],['subject_name_hi','Subject (Hindi)'],['master_topic_code','Master topic code'],['master_topic_name_en','Master topic (English)'],['master_topic_name_hi','Master topic (Hindi)'],['category_code','Category code'],['category_name_en','Category topic (English)'],['category_name_hi','Category topic (Hindi)'],['micro_concept_code','Micro concept code'],['micro_concept_name_en','Micro concept (English)'],['micro_concept_name_hi','Micro concept (Hindi)'],['exam_micro_concept_id','Existing concept ID']];
 for(const [key,label] of taxonomyFields){const control=editorField(taxonomy,key,label,key==='exam_code'?(source[key]||S.exam.slug):source[key],key.endsWith('_id')?'number':'text');if(key==='exam_code'){control.readOnly=true;control.title='Automatically filled from the selected source exam';}}
 editorField(question,'stem_en','Question (English)',source.stem_en,'textarea');editorField(question,'stem_hi','Question (Hindi)',source.stem_hi,'textarea');
 const fifthMode=String(S.pattern?.fifth_option_mode||'none'),answerLabels=fifthMode==='answer'?['A','B','C','D','E']:['A','B','C','D'],displayLabels=fifthMode==='decline'?[...answerLabels,'E']:answerLabels;
 editorField(question,'correct_label','Correct answer',source.correct_label||'A','select',answerLabels.map(label=>[label,label]));
 editorField(question,'effective_difficulty','Difficulty',source.effective_difficulty||'medium','select',[['easy','Easy'],['medium','Medium'],['hard','Hard']]);editorField(question,'expected_seconds','Expected time (seconds)',source.expected_seconds,'number');
 const mapped=optionMap(source);for(const label of displayLabels){const systemDecline=label==='E'&&fifthMode==='decline',group=document.createElement('fieldset');group.className='qb-option-group';const legend=document.createElement('legend');legend.textContent=systemDecline?'Option E · System action':'Option '+label;group.append(legend);const en=editorField(group,'option_'+label.toLowerCase()+'_en','English',systemDecline?'Not Attempted':mapped[label].text_en,'text'),hi=editorField(group,'option_'+label.toLowerCase()+'_hi','Hindi',systemDecline?'प्रयास नहीं किया':mapped[label].text_hi,'text');if(systemDecline){en.readOnly=true;hi.readOnly=true;}options.append(group);}
 const importType=String(S.batch?.settings?.question_type||source.source_type||'legacy').toLowerCase();
 editorField(sourceBox,'explanation_en','Explanation (English)',source.explanation_en,'textarea');editorField(sourceBox,'explanation_hi','Explanation (Hindi)',source.explanation_hi,'textarea');
 if(importType==='pyq'){editorField(sourceBox,'year','Year',source.year,'number');editorField(sourceBox,'shift','Shift',source.shift);}
 else if(importType==='legacy'){editorField(sourceBox,'source_type','Source type',source.source_type||'original','select',[['original','Original'],['pyq','Previous year question'],['official','Official source'],['licensed','Licensed']]);editorField(sourceBox,'year','Year',source.year,'number');editorField(sourceBox,'shift','Shift',source.shift);editorField(sourceBox,'target_exam_codes','Only these exam codes',source.target_exam_codes);editorField(sourceBox,'exclude_exam_codes','Exclude exam codes',source.exclude_exam_codes);}
 const managed=new Set(['options','stem_en','stem_hi','correct_label','effective_difficulty','expected_seconds','explanation_en','explanation_hi','source_type','year','shift','target_exam_codes','exclude_exam_codes',...taxonomyFields.map(x=>x[0])]);for(const label of ['a','b','c','d','e']){managed.add('option_'+label+'_en');managed.add('option_'+label+'_hi');managed.add('option_'+label+'_media_asset_id');}
 const extras=Object.fromEntries(Object.entries(source).filter(([key])=>!managed.has(key)));$('import-extra-fields').textContent=JSON.stringify(extras,null,2);
 const form=$('import-row-form');form.onsubmit=async event=>{event.preventDefault();const data=new FormData(form),next={...source};for(const [key] of taxonomyFields){const value=String(data.get(key)||'').trim();if(value==='')delete next[key];else next[key]=key.endsWith('_id')?Number(value):value;}
 for(const key of ['stem_en','stem_hi','explanation_en','explanation_hi','shift','target_exam_codes','exclude_exam_codes']){const value=String(data.get(key)||'').trim();if(value==='')delete next[key];else next[key]=value;}
 next.correct_label=String(data.get('correct_label'));next.effective_difficulty=String(data.get('effective_difficulty'));if(importType==='legacy')next.source_type=String(data.get('source_type'));else next.source_type=importType==='pyq'?'pyq':'original';
 for(const key of ['expected_seconds','year']){const value=String(data.get(key)||'').trim();if(value==='')delete next[key];else next[key]=Number(value);}
 const fullContract=Object.prototype.hasOwnProperty.call(source,'subject_name_en')||Object.prototype.hasOwnProperty.call(source,'micro_concept_code');delete next.options;for(const label of ['A','B','C','D','E']){const lower=label.toLowerCase();delete next['option_'+lower+'_en'];delete next['option_'+lower+'_hi'];delete next['option_'+lower+'_media_asset_id'];}if(!fullContract)next.options=[];for(const label of answerLabels){const lower=label.toLowerCase(),en=String(data.get('option_'+lower+'_en')||'').trim(),hi=String(data.get('option_'+lower+'_hi')||'').trim();if(fullContract){next['option_'+lower+'_en']=en;next['option_'+lower+'_hi']=hi;if(mapped[label].media_asset_id)next['option_'+lower+'_media_asset_id']=mapped[label].media_asset_id;}else if(en||hi){const option={label,text_en:en,text_hi:hi};if(mapped[label].media_asset_id)option.media_asset_id=mapped[label].media_asset_id;next.options.push(option);}}
 try{await save(next);dialog.close();}catch(error){fail(error);}};dialog.showModal();
}
async function renderBatch(page=1){
 if(S.poll){clearTimeout(S.poll);S.poll=null;}
 if(!S.batch)return;
 const qp=new URLSearchParams({page:String(page)});
 if(S.batchFilter)qp.set('status',S.batchFilter);
 if(S.batchSearch)qp.set('search',S.batchSearch);
 const raw=await api(base()+`/central-question-imports/${S.batch.id}?${qp}`,'GET',undefined,false,true);
 const b=raw.data,r=raw.rows?.data||[],last=raw.rows?.last_page||1;
 S.batch=b;
 const summary=await api(base()+`/central-question-imports/${b.id}/summary`);
 const prod=summary.production_submit;
 $('batch-result').innerHTML=`<div class="qb-panel"><h3>Central Import Batch #${b.id} — ${esc(b.status)}</h3>
 <p>${b.total_rows} rows · ${summary.counts.pending||0} Waiting Preview · Ready ${summary.counts.ready} · Errors ${summary.counts.invalid} · Processed ${summary.counts.processed} · Skipped ${summary.counts.skipped}</p>
 ${b.status==='preparing'?'<p class="qb-info">Background preview is preparing. This screen refreshes automatically; Submit will enable only after every row has been checked.</p>':''}
 ${['queued','processing'].includes(b.status)?'<p class="qb-info">Questions are being processed. Progress refreshes automatically every 3 seconds; keep this page open or return later.</p>':''}
 ${b.status==='completed'?`<p class="qb-info"><strong>Import complete.</strong> ${summary.counts.processed} question row(s) processed successfully${prod?' and moved to Production Active':''}.</p>`:''}
 ${b.status==='failed'?`<p class="qb-warning">Background job failed: ${esc(summary.last_error||'Queue job unavailable')}. Check the queue worker, then resume remaining rows.</p><button id="resume-stage" class="btn ghost small">Retry Pending Preview Rows</button>`:''}
 <div class="qb-grid"><div class="qb-panel"><small>${b.status==='preparing'?'Preview Validation':'Import Completion'}</small><strong>${summary.processing_percent}%</strong><progress value="${summary.processing_percent}" max="100" style="width:100%"></progress></div><div class="qb-panel"><small>Uploaded Question Difficulty</small><strong>Easy ${summary.uploaded_difficulty?.easy||0} · Medium ${summary.uploaded_difficulty?.medium||0} · Hard ${summary.uploaded_difficulty?.hard||0}</strong><p class="qb-mini">Ready / Processed: Easy ${summary.ready_difficulty.easy} · Medium ${summary.ready_difficulty.medium} · Hard ${summary.ready_difficulty.hard}. This is the uploaded file's actual breakdown; no fixed ratio is required.</p></div></div>
 ${summary.counts.invalid>0?`<p class="qb-warning">${summary.counts.invalid} row(s) need correction. Difficulty production checks apply only after rows pass structural and taxonomy validation.</p>`:''}
 <p class="qb-info">${prod?'Production Mode: Batch Approved — Automatic Checks Only. Independent factual verification is NOT claimed.':'Standard Mode: Draft Assignments, independent review required.'} ${esc(summary.guidance)}</p>
 ${b.status==='completed_with_errors'?'<p class="qb-warning">Batch completed with errors. Filter Needs Correction, edit/revalidate only failed rows, and submit again. Successfully processed questions will not be replayed.</p>':''}
 ${prod?'<p class="qb-info">Production Submit will auto-create new taxonomy, validate weights and auto-publish an additive syllabus version before batch approval. The uploaded file and immutable batch hash provide audit provenance; existing published nodes remain protected.</p>':'<p class="qb-warning">Standard Draft imports still require a published syllabus before final commit. Production Submit enables authorized automatic additive syllabus publishing.</p>'}
 <div class="qb-controls" style="margin:12px 0"><label>Filter Rows<select id="batch-status-filter"><option value="">All</option><option value="pending">Waiting Preview</option><option value="ready">Ready</option><option value="invalid">Needs Correction</option><option value="skipped">Skipped</option><option value="processed">Processed</option></select></label><label>Search Uploaded Text<input id="batch-search" type="search" maxlength="80" placeholder="Question text or row code" value="${esc(S.batchSearch)}"></label><button class="btn ghost small" id="batch-search-apply">Apply Filter</button></div>
 <div class="qb-import-rows" style="overflow:auto"><table><thead><tr><th>Row</th><th>Status</th><th>Per-exam Preview</th><th>Errors</th><th>Action</th></tr></thead>
 <tbody>${r.map(x=>`<tr><td>${x.row_no}</td><td>${esc(x.status)}</td><td>${esc(Object.entries(x.resolved||{}).map(([id,d])=>id+': '+d.preview).join(' | '))}</td><td>${esc((x.errors||[]).join(', '))}</td><td>${(b.status==='staged'||(b.status==='completed_with_errors'&&x.status==='invalid'))?`<button class="btn ghost small" data-edit-row="${x.id}">Edit & Recheck</button> <button class="btn ghost small" data-skip-row="${x.id}">Skip</button>`:'—'}</td></tr>`).join('')}</tbody></table></div>
 <div class="qb-controls"><button class="btn ghost small" id="batch-prev" ${page<=1?'disabled':''}>Previous</button><span>Page ${page} / ${last}</span><button class="btn ghost small" id="batch-next" ${page>=last?'disabled':''}>Next</button><button class="btn ghost small" id="batch-reload">Refresh</button>
 <button class="btn ghost small" id="download-errors" ${summary.counts.invalid===0?'disabled':''}>Download Error CSV</button><button class="btn ghost small" id="recheck-invalid" ${summary.counts.invalid===0||!['staged','completed_with_errors'].includes(b.status)?'disabled':''}>Recheck Invalid Rows</button>
 <button class="btn primary" id="commit-batch" ${b.status!=='staged'||summary.counts.ready===0?'disabled':''}>${prod?'Submit Eligible Questions → Production Active':'Submit Valid Questions → Draft'}</button></div></div>`;
 $('batch-status-filter').value=S.batchFilter;
 $('batch-search-apply').addEventListener('click',()=>{
   S.batchFilter=$('batch-status-filter').value;S.batchSearch=$('batch-search').value.trim();renderBatch(1).catch(fail);
 });
 $('download-errors').addEventListener('click',async()=>{
   try{const response=await fetch(S.api+'/api/v1/'+base()+`/central-question-imports/${b.id}/errors.csv`,{headers:{Authorization:'Bearer '+S.token},credentials:'omit'});
    if(!response.ok)throw Error('Error download failed');const blob=await response.blob(),url=URL.createObjectURL(blob);
    const link=document.createElement('a');link.href=url;link.download='question-import-errors-'+b.id+'.csv';link.click();setTimeout(()=>URL.revokeObjectURL(url),30000);
   }catch(e){fail(e)}
 });
 if($('resume-stage'))$('resume-stage').addEventListener('click',async()=>{
  try{const latest=await api(base()+`/central-question-imports/${b.id}/resume-stage`,'POST',{});
   S.batch=latest;msg('Remaining preview rows queued for retry.');await renderBatch(page);
  }catch(e){fail(e)}
 });
 $('recheck-invalid').addEventListener('click',async()=>{
  if(!confirm(`Recheck ${summary.counts.invalid} invalid row(s) with the current taxonomy and import rules?`))return;
  try{const latest=await api(base()+`/central-question-imports/${b.id}/recheck-invalid`,'POST',{});
   S.batch=latest;msg('Invalid rows rechecked. Review the updated Ready and Error counts.');await renderBatch(page);
  }catch(e){fail(e)}
 });
 $('batch-prev').addEventListener('click',()=>renderBatch(page-1).catch(fail));
 $('batch-next').addEventListener('click',()=>renderBatch(page+1).catch(fail));
 $('batch-reload').addEventListener('click',()=>renderBatch(page).catch(fail));
 $('batch-result').querySelectorAll('[data-edit-row]').forEach(button=>button.addEventListener('click',async()=>{
   const old=r.find(v=>v.id===Number(button.dataset.editRow));
   await editImportRow(old,async source=>{await api(base()+`/central-question-imports/${b.id}/rows/${old.id}`,'PUT',{source});await renderBatch(page);msg('Row saved and revalidated.');});
 }));
 if(['preparing','queued','processing'].includes(b.status))S.poll=setTimeout(()=>{
   if(S.tab==='import'&&S.batch?.id===b.id)renderBatch(page).catch(fail);
 },3000);
 $('batch-result').querySelectorAll('[data-skip-row]').forEach(button=>button.addEventListener('click',async()=>{
   if(!confirm('Skip this row? It will not create or link a question.'))return;
   try{await api(base()+`/central-question-imports/${b.id}/rows/${button.dataset.skipRow}/skip`,'POST',{});
     await renderBatch(page);msg('Row skipped.');}catch(e){fail(e);}
 }));
 $('commit-batch').addEventListener('click',async()=>{
   if(!confirm(prod?'One-click publish all CLEAN rows as Batch Approved — Automatic Checks Only? These questions become available to students and are NOT independently fact-verified.':'Import eligible rows as DRAFT for independent review?'))return;
   const button=$('commit-batch');button.disabled=true;button.textContent='Processing…';
   msg('Processing started. This batch panel will update automatically.');
   try{const result=await api(base()+`/central-question-imports/${b.id}/commit`,'POST',{confirm_production:prod});
     S.batch=result;
     await renderBatch(page);
     if(result.status==='completed')msg(prod?'Batch completed. Eligible questions are now Production Active.':'Batch completed. Eligible questions were imported as Draft.');
     else if(result.status==='completed_with_errors')msg('Batch completed with errors. Review the failed rows shown below.');
     else msg('Batch processing continues. Progress refreshes automatically every 3 seconds.');
   }catch(e){button.disabled=false;button.textContent=prod?'Submit Eligible Questions → Production Active':'Submit Valid Questions → Draft';fail(e);}
 });
}
async function renderReports(){
 $('view').innerHTML='<div class="qb-panel"><h3>Student Question Reports</h3><p class="qb-mini">Only authorized reviewers can see and resolve reports.</p><div id="reports-results">Loading…</div></div>';
 try{
   const raw=await api(base()+'/question-reports?per_page=100');
   const reports=raw.data||[];
   $('reports-results').innerHTML=reports.map(x=>`<div class="qb-panel"><div class="qb-line"><strong>Report #${x.id} · Assignment ${x.assignment_id}</strong><span class="qb-tag">${esc(x.status)}</span></div><p>${esc(x.reason)}: ${esc(x.description||'No details')}</p><p class="qb-mini">Reported by ${esc(x.reported_by||'unknown')}</p><div class="qb-controls"><button class="btn ghost small" data-open-assignment="${x.assignment_id}">Open & Correct Question</button><button class="btn ghost small" data-report="${x.id}" data-status="in_review">In Review</button><button class="btn primary small" data-report="${x.id}" data-status="resolved">Resolve</button><button class="btn ghost small" data-report="${x.id}" data-status="dismissed">Dismiss</button></div></div>`).join('')||'<div class="empty">No reports.</div>';
   $('reports-results').querySelectorAll('[data-open-assignment]').forEach(b=>b.addEventListener('click',async()=>{
     try{
       const assignment=await api(base()+'/questions/'+Number(b.dataset.openAssignment));
       openEditor(assignment);
       msg('Question opened. Any revision must be reviewed or batch-published separately; existing results stay versioned.');
     }catch(err){fail(err)}
   }));
   $('reports-results').querySelectorAll('[data-report]').forEach(b=>b.addEventListener('click',async()=>{
     const resolution=await reasonDialog('Resolve Student Question Report');if(!resolution)return;
     try{await api(base()+`/question-reports/${b.dataset.report}`,'PATCH',{status:b.dataset.status,resolution});msg('Report updated.');await renderReports();}catch(e){fail(e);}
   }));
 }catch(e){fail(e);$('reports-results').textContent='Reports unavailable for this role.';}
}
$('login-form').addEventListener('submit',async e=>{e.preventDefault();try{const f=new FormData(e.target);S.api=String(f.get('api')).replace(/\/$/,'');const host=new URL(S.api);if(!['http:','https:'].includes(host.protocol)||(host.protocol==='http:'&&!['127.0.0.1','localhost',window.location.hostname].includes(host.hostname)))throw Error('HTTPS required outside local development');const login=await api('auth/login/password','POST',{identifier:f.get('identifier'),password:f.get('password'),device_name:'web-admin-part05'});S.token=login.access_token;e.target.querySelector('[name=password]').value='';
 S.perms=new Set((await api('admin/me')).permissions||[]);await loadExams();$('login-panel').hidden=true;$('admin').hidden=false;$('logout').hidden=false;msg('Authenticated. Laravel roles and permissions enforced.');}catch(ex){S.token='';fail(ex);}});
$('exam-select').addEventListener('change',e=>selectExam(e.target.value).catch(fail));$('tabs').querySelectorAll('[data-tab]').forEach(b=>b.addEventListener('click',()=>{S.tab=b.dataset.tab;render();}));
$('reload').addEventListener('click',()=>refresh().catch(fail));$('new-question').addEventListener('click',()=>openEditor());
$('editor-form').addEventListener('submit',saveQuestion);$('cancel-editor').addEventListener('click',()=>$('editor').close());$('close-editor').addEventListener('click',()=>$('editor').close());
$('logout').addEventListener('click',async()=>{try{await api('auth/logout','POST',{});}catch{}S.token='';S.exam=null;$('login-panel').hidden=false;$('admin').hidden=true;$('logout').hidden=true;msg('Signed out.');});

// Part 12: same-origin, in-memory bearer handoff from the trusted unified console.
// The standalone sign-in form still works when opened outside the console.
window.addEventListener('message',async event=>{
 if(window.parent===window||event.source!==window.parent||event.origin!==window.location.origin)return;
 const d=event.data;
 if(!d||d.type!=='vertex-admin-session-v1'||typeof d.base!=='string'||typeof d.token!=='string'||d.token.length<10)return;
 try{
  const url=new URL(d.base);
  if(!(url.protocol==='https:'||(url.protocol==='http:'&&['localhost','127.0.0.1',window.location.hostname].includes(url.hostname))))throw Error('HTTPS required for module session.');
  S.api=d.base;S.token=d.token;S.perms=new Set((await api('admin/me')).permissions||[]);await loadExams();
  $('login-panel').hidden=true;$('admin').hidden=false;$('logout').hidden=true;msg('Connected through the central Admin Console.');
 }catch(e){fail(e);}
});
})();
