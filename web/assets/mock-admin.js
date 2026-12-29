(()=>{'use strict';
const $=id=>document.getElementById(id);
const S={api:'',token:'',exams:[],exam:null,mocks:[],mock:null,subjects:[],concepts:[],categories:[],pattern:null,tab:'blueprint',versions:[]};
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
// Date picker always displays India Standard Time, regardless of Admin computer timezone.
const istField=value=>{if(!value)return '';const d=new Date(value);if(Number.isNaN(d.valueOf()))return '';const x=new Date(d.getTime()+330*60000);return x.toISOString().slice(0,16);};
const istISO=value=>value?String(value)+':00+05:30':null;

const note=(s,bad=false)=>{$('notice').textContent=s;$('notice').className='alert '+(bad?'error':'success');};
const fail=e=>note(e.message||'An error occurred',true);
const base=()=>`admin/exams/${encodeURIComponent(S.exam.slug)}`;
const mockUrl=()=>base()+`/mocks/${S.mock.id}`;
async function apiFile(path,file){const form=new FormData();form.append('file',file);const response=await fetch(S.api+'/api/v1/'+path,{method:'POST',headers:{Accept:'application/json',Authorization:'Bearer '+S.token},body:form,credentials:'omit'});const data=await response.json();if(!response.ok)throw Error(data.error||data.message||'Upload failed');return data.data??data;}
async function downloadQuestionTemplate(type){const path=base()+`/central-question-imports/template?question_type=${encodeURIComponent(type)}`;
 const response=await fetch(S.api+'/api/v1/'+path,{headers:{Accept:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',Authorization:'Bearer '+S.token},credentials:'omit'});
 if(!response.ok){let data={};try{data=await response.json()}catch{}throw Error(data.error||data.message||'Template download failed')}
 const blob=await response.blob(),url=URL.createObjectURL(blob),link=document.createElement('a');link.href=url;
 link.download=`vertexexam-${S.exam.slug}-${type}-questions.xlsx`;link.click();setTimeout(()=>URL.revokeObjectURL(url),30000);
}
async function api(path,method='GET',body){const headers={'Accept':'application/json'};if(S.token)headers.Authorization='Bearer '+S.token;
if(body!==undefined)headers['Content-Type']='application/json';
const response=await fetch(S.api+'/api/v1/'+path,{method,headers,body:body===undefined?undefined:JSON.stringify(body),credentials:'omit'});
let r={};try{r=await response.json();}catch{}if(!response.ok){const err=Error((r.error||r.message||Object.values(r.errors||{}).flat().join('; ')||`HTTP ${response.status}`));err.shortages=r.shortages||[];throw err;}return r.data??r;}
async function allPages(path){
 const data=[];
 for(let page=1;;page++){
   const r=await api(path+'?per_page=100&page='+page);
   data.push(...r.data);
   if(page>=Number(r.last_page||1))return {data};
 }
}
function options(){
 const trash=$('mock-folder').value==='trash';
 $('mock-select').innerHTML='<option value="">Choose a mock</option>'+S.mocks.filter(x=>(x.status==='archived')===trash).map(x=>`<option value="${x.id}">#${x.id} ${esc(x.name_en)} [${esc(x.test_type)}]</option>`).join('');
}
let loadExam=0,loadMock=0;
async function exams(){const r=await allPages('admin/exams');S.exams=(r.data||[]).filter(x=>x.status==='published');$('exam-select').innerHTML='<option value="">Select published exam</option>'+S.exams.map(x=>`<option value="${esc(x.slug)}">${esc(x.name_en)}</option>`).join('');}
async function chooseExam(slug){const seq=++loadExam;loadMock++;S.exam=S.exams.find(x=>x.slug===slug)||null;S.mock=null;S.mocks=[];S.pattern=null;
$('empty').hidden=false;$('work').hidden=true;$('new-mock').disabled=!S.exam;
$('mock-select').innerHTML='<option value="">Select mock</option>';
if(!S.exam){$('policy').textContent='Select a published exam.';return;}
const [subjects,concepts,categories,patterns,mocks]=await Promise.all([api(base()+'/taxonomy/subjects'),api(base()+'/taxonomy/concepts'),api(base()+'/taxonomy/categories'),api(base()+'/question-patterns'),allPages(base()+'/mocks')]);if(seq!==loadExam)return;
S.subjects=subjects;S.concepts=concepts;S.categories=Array.isArray(categories)?categories:[];S.pattern=(patterns||[]).find(x=>x.state==='published')||null;
S.mocks=[...new Map(mocks.data.map(x=>[x.id,x])).values()].sort((a,b)=>a.id-b.id);options();
$('policy').innerHTML=S.pattern?`<strong>${esc(S.exam.name_en)}</strong><br>Pattern v${S.pattern.version}: ${esc(S.pattern.fifth_option_mode)}<br>Correct: ${esc(S.pattern.correct_marks)} · Wrong: ${esc(S.pattern.wrong_marks)} · E Skip: ${esc(S.pattern.explicit_skip_marks)} · Blank: ${esc(S.pattern.blank_marks)}`:'<strong>No published response policy.</strong><br>Publish a question pattern first.';
}
async function chooseMock(id){const seq=++loadMock;
if(!S.exam||!id){S.mock=null;$('work').hidden=true;$('empty').hidden=false;return;}
const data=await api(base()+`/mocks/${Number(id)}`);if(seq!==loadMock)return;
if(S.mock?.id!==data.id){S.tab='blueprint';fixedSessionId=null;fixedData=null;}
S.mock=data;
const trash=data.status==='archived';
$('mock-folder').value=trash?'trash':'active';
Object.assign(S.mocks.find(x=>x.id===data.id)||{},data);options();
for(const key of ['clone-mock','delete-mock','tabs','view'])$(key).hidden=trash;
for(const key of ['restore-mock','purge-mock'])$(key).hidden=!trash;

$('mock-title').textContent=S.mock.name_en;
$('mock-meta').textContent=`${S.exam.name_en} · ${S.mock.test_type.toUpperCase()} · Revision ${S.mock.revision}`;
$('mock-status').textContent=S.mock.status.toUpperCase();$('mock-status').className='status '+S.mock.status;
$('empty').hidden=true;$('work').hidden=false;
$('mock-select').value=String(S.mock.id);if(!trash)render();}
async function refresh(){if(!S.exam)return;const id=S.mock?.id;await chooseExam(S.exam.slug);$('exam-select').value=S.exam.slug;if(id)await chooseMock(id);}
function setTab(tab){S.tab=tab;render();}
function render(){document.querySelectorAll('[data-tab]').forEach(x=>x.classList.toggle('active',x.dataset.tab===S.tab));
if(S.tab==='blueprint')renderBlueprint();else if(S.tab==='fixed')renderFixed().catch(fail);else if(S.tab==='validate')renderValidate();else if(S.tab==='live')renderLive();else renderVersions().catch(fail);}
const subjectOptions=selected=>S.subjects.map(s=>`<option value="${s.id}" ${Number(selected)===s.id?'selected':''}>${esc(s.name_en)} (${esc(s.code)})</option>`).join('');
const conceptOptions=(sub,selected,category=null)=>'<option value="">All subject concepts</option>'+S.concepts.filter(c=>Number(c.exam_subject_id)===Number(sub)&&(!category||Number(c.category_topic_id)===Number(category))).map(c=>`<option value="${c.id}" ${Number(selected)===c.id?'selected':''}>${esc(c.name_hi||c.name_en)}</option>`).join('');
const categoryOptions=(subject,selected)=>'<option value="">All Categories</option>'+S.categories.filter(c=>Number(c.exam_subject_id)===Number(subject)).map(c=>`<option value="${c.id}" ${Number(c.id)===Number(selected)?'selected':''}>${esc(c.name_hi||c.name_en)}</option>`).join('');
// Exact largest-remainder allocation, identical to PHP ExamBlueprintCoverage.
function apportion(total,entries){const sum=entries.reduce((a,x)=>a+x.weight,0);
if(!Number.isInteger(total)||total<1||sum<=0)throw Error('Invalid question count or published weightage');
const parts=entries.map((x,index)=>({...x,index,count:Math.floor(total*x.weight/sum),remainder:(total*x.weight)%sum}));
let left=total-parts.reduce((a,x)=>a+x.count,0);
for(const x of [...parts].sort((a,b)=>b.remainder-a.remainder||((Number.isInteger(Number(a.id))&&Number.isInteger(Number(b.id)))?Number(a.id)-Number(b.id):a.index-b.index)).slice(0,left))x.count++;
return parts;
}

function allocationRow(a={}){const subject=a.exam_subject_id??S.subjects[0]?.id??'';
const selectedCategory=S.concepts.find(c=>Number(c.id)===Number(a.exam_micro_concept_id))?.category_topic_id??'';
return `<div class="allocation"><div class="mock-headrow"><h4>Exact Allocation</h4><button type="button" class="btn ghost small remove-alloc">Remove</button></div><div class="mock-form"><label>Exam-specific Subject<select class="a-subject" required>${subjectOptions(subject)}</select></label>${S.mock.test_type==='subject'?'':`<label>Category / Topic filter (choose Micro Concept below)<select class="a-category" ${S.mock.test_type==="topic"?"required":""}>${categoryOptions(subject,selectedCategory)}</select></label><label>Micro Concept<select class="a-concept" ${S.mock.test_type==="topic"?"required":""}>${conceptOptions(subject,a.exam_micro_concept_id,selectedCategory)}</select></label>`}<label>Effective Difficulty<select class="a-level"><option value="easy" ${a.difficulty==='easy'?'selected':''}>Easy</option><option value="medium" ${a.difficulty==='medium'||!a.difficulty?'selected':''}>Medium</option><option value="hard" ${a.difficulty==='hard'?'selected':''}>Hard</option></select></label><label>Questions<input class="a-count" type="number" min="1" max="500" required value="${Number(a.question_count??10)}"></label></div></div>`;}
function renderBlueprint(){const bp=S.mock.blueprint||{};const alloc=S.mock.allocations||[];const liveUpload=S.mock.test_type==='live'&&bp.access_rules?.paper_source==='upload';const fixedPaper=['pyq','expert'].includes(S.mock.test_type)||liveUpload;
$('view').innerHTML=`<section class="mock-panel soft"><h3>Configure Exam Mock</h3><p class="fine">All allocations must total the question count. Full Mock allocations must exactly match published per-exam subject weightage and per-subject difficulty quotas. Only approved questions from this exam and its published syllabus/policy can be assembled. Changing published settings creates a new paper version upon republish.</p></section>
<form id="blueprint-form" class="mock-panel"><div class="mock-form">
<label>Title (English)<input name="name_en" required maxlength="200" value="${esc(S.mock.name_en)}"></label>
<label>Title (Hindi)<input name="name_hi" maxlength="200" value="${esc(S.mock.name_hi)}"></label>
<label>Question Count<input name="question_count" type="number" min="1" max="500" required value="${fixedPaper?100:(bp.question_count??100)}" ${fixedPaper?'readonly':''}></label>
<label>Duration (minutes)<input name="duration_minutes" type="number" min="1" max="1440" required value="${Math.round((bp.duration_seconds??5400)/60)}"></label>
<label>Question Selection<select name="selection_mode"><option value="auto">Automatic</option><option value="manual">Manual Only</option><option value="hybrid">Hybrid (locked + auto)</option></select></label>
${S.mock.test_type==='live'?`<label>Live Paper Source<select name="paper_source"><option value="auto" ${!liveUpload?'selected':''}>Auto Generate from Blueprint</option><option value="upload" ${liveUpload?'selected':''}>Upload Fixed Paper (reviewed)</option></select><small>Auto Generate creates a fresh paper from approved subject/difficulty quotas. Upload requires exactly 100 questions and reviewer sign-off.</small></label>`:''}
<label>Question Order<select name="question_order_mode"><option value="fixed">Fixed</option><option value="shuffle">Shuffle</option></select></label>
<label>Max Attempts<input type="number" name="max_attempts" min="1" max="100" value="${bp.max_attempts??1}" required></label>
<label>Question Cooling — Previous Published Mocks<input type="number" name="cooldown_mocks" min="0" max="100" value="${bp.access_rules?.cooldown_mocks??100}" required><small>Default 100: exclude canonical Questions from last 100 automatically generated papers. 0 disables this limit.</small></label>
<label>Question Cooling — Days<input type="number" name="cooldown_days" min="0" max="365" value="${bp.access_rules?.cooldown_days??30}" required><small>Default 30: exclude recently published Questions. Both cooling rules apply; no silent fallback.</small></label>
<label class="check"> <input name="is_free" type="checkbox" ${bp.is_free?'checked':''}> Free Access Metadata</label>
<label class="check"><input name="option_shuffle" type="checkbox" ${bp.option_shuffle?'checked':''}> Shuffle Options (Player Contract)</label>
<label class="check"><input name="show_result_immediately" type="checkbox" ${bp.show_result_immediately??true?'checked':''}> Immediate Result Metadata</label>
<label class="full">Instructions (English)<textarea name="instructions_en">${esc(bp.instructions_en||'')}</textarea></label>
<label class="full">निर्देश (Hindi)<textarea name="instructions_hi">${esc(bp.instructions_hi||'')}</textarea></label>
<label class="full">Selected Questions (use the picker below)<input name="manual_ids" readonly placeholder="Use the Question Picker below" value="${(S.mock.manual_questions||[]).map(x=>x.assignment_id).join(', ')}"><small>Automatic mode requires empty list; Manual mode requires exactly all questions.</small></label>
<label class="check"><input name="pyq_only" type="checkbox" ${bp.access_rules?.pyq_only?'checked':''}> Verified PYQ Only (required for PYQ Tests)</label>
 </div><div id="allocation-editor" ${fixedPaper?'hidden':''}><h3>Question Allocation</h3><p class="fine">Set the exact number of Easy, Medium and Hard Questions for each subject. For Full Mocks, official syllabus weightage is validated before publication.</p>
${['full','subject','live'].includes(S.mock.test_type)?`<div class="mock-panel soft"><h4>Per-Subject Difficulty Grid</h4><p class="fine">Enter 0 for unused Subjects. Click Apply to replace the detailed allocation rows below.</p><div class="mock-table"><table><thead><tr><th>Subject</th><th>Easy</th><th>Medium</th><th>Hard</th></tr></thead><tbody id="difficulty-grid">${S.subjects.map(sub=>{const related=alloc.filter(a=>Number(a.exam_subject_id)===Number(sub.id));const n=lev=>related.filter(a=>a.difficulty===lev).reduce((sum,a)=>sum+Number(a.question_count),0);return `<tr data-subject="${sub.id}"><td>${esc(sub.name_hi||sub.name_en)}</td>${['easy','medium','hard'].map(level=>`<td><input class="grid-quota" data-level="${level}" type="number" min="0" max="500" value="${n(level)}" aria-label="${esc(sub.name_en)} ${level}"></td>`).join('')}</tr>`}).join('')}</tbody></table></div><button type="button" class="btn ghost small" id="apply-grid">Apply Subject Counts</button><p class="fine" id="grid-total" role="status"></p></div>`:''}
<button id="generate-exam-allocations" type="button" class="btn ghost small" ${S.mock.test_type==='full'?'':'disabled'}>Generate from Published Syllabus (Full Mock)</button><div id="allocation-rows">${(alloc.length?alloc:[{exam_subject_id:S.subjects[0]?.id,difficulty:'medium',question_count:100}]).map(allocationRow).join('')}</div>
 </div>${fixedPaper?'<div class="mock-panel soft"><strong>Fixed paper mode:</strong> subject and difficulty allocation will be generated automatically from the uploaded questions.</div>':''}<div class="mock-panel soft"><div class="mock-headrow"><h3>Approved Question Picker</h3><button id="load-pool" type="button" class="btn ghost small">Load Questions</button></div><p class="fine">Available only after publishing the exam syllabus and marking pattern. Choose questions here instead of entering IDs manually.</p><div class="mock-form"><label>Find Question<input type="search" id="pool-search" placeholder="Question text" maxlength="100"></label><label>Subject<select id="pool-subject-filter"><option value="">All</option>${subjectOptions(null)}</select></label><label>Difficulty<select id="pool-level-filter"><option value="">All</option><option value="easy">Easy</option><option value="medium">Medium</option><option value="hard">Hard</option></select></label><button type="button" class="btn ghost small" id="pool-filter-apply">Search</button></div><div id="pool-list"></div></div><div class="mock-buttons"><button id="add-alloc" class="btn ghost" type="button">+ Add Allocation</button><button class="btn primary" type="submit">Save Blueprint (Revision Check)</button></div></form>`;
const form=$('blueprint-form');form.selection_mode.value=bp.selection_mode||'auto';form.question_order_mode.value=bp.question_order_mode||'fixed';
if(fixedPaper){$('add-alloc').hidden=true;$('load-pool')?.closest('.mock-panel')?.setAttribute('hidden','');}
const rows=$('allocation-rows');
if($('apply-grid')){
 const updateTotal=()=>{let total=0;document.querySelectorAll('#difficulty-grid .grid-quota').forEach(x=>total+=Number(x.value)||0);
 $('grid-total').textContent='Grid Total: '+total+' / Required '+Number(form.elements.question_count.value)+(total===Number(form.elements.question_count.value)?' ✓':' — adjust counts');};
 document.querySelectorAll('#difficulty-grid .grid-quota').forEach(x=>x.addEventListener('input',updateTotal));updateTotal();
 $('apply-grid').onclick=()=>{
  const out=[];document.querySelectorAll('#difficulty-grid tr').forEach(row=>{
   for(const input of row.querySelectorAll('[data-level]')){const count=Number(input.value);
    if(!Number.isInteger(count)||count<0||count>500)return note('Counts must be nonnegative integers.',true);
    if(count)out.push({exam_subject_id:Number(row.dataset.subject),exam_micro_concept_id:null,
       difficulty:input.dataset.level,question_count:count});
   }
  });
  const sum=out.reduce((a,x)=>a+x.question_count,0);
  if(sum!==Number(form.elements.question_count.value))return note('Subject difficulty count '+sum+' does not match Total Questions.',true);
  if(S.mock.test_type==='subject'&&new Set(out.map(x=>x.exam_subject_id)).size!==1)
    return note('Subject Mock requires exactly one Subject.',true);
  rows.innerHTML=out.map(allocationRow).join('');bindRows();note('Per-subject difficulty quotas applied. Save Blueprint to store them.');
 };
}

function bindRows(){rows.querySelectorAll('.allocation').forEach(el=>{
const sub=el.querySelector('.a-subject'),cat=el.querySelector('.a-category'),con=el.querySelector('.a-concept');
if(cat&&con){sub.onchange=()=>{cat.innerHTML=categoryOptions(sub.value,null);con.innerHTML=conceptOptions(sub.value,null);};
cat.onchange=()=>{con.innerHTML=conceptOptions(sub.value,null,cat.value);};}
el.querySelector('.remove-alloc').onclick=()=>{if(rows.children.length===1)return note('At least one allocation is required.',true);el.remove();};
});}
bindRows();$('add-alloc').onclick=()=>{rows.insertAdjacentHTML('beforeend',allocationRow());bindRows();};
$('generate-exam-allocations').onclick=async()=>{try{
 const n=Number(form.elements.question_count.value);
 const published=await api('exams/'+encodeURIComponent(S.exam.slug)+'/syllabus');
 const subjects=published.syllabus?.subjects||[];
 const shares=apportion(n,subjects.map(x=>({id:x.id,weight:Number(x.weight_bps)})));
 const draft=[];
 for(const subject of shares){
  if(subject.count===0)continue;
  const record=subjects.find(x=>x.id===subject.id);
  const diff=apportion(subject.count,[{id:'easy',weight:Number(record.easy_pct)},
   {id:'medium',weight:Number(record.medium_pct)},{id:'hard',weight:Number(record.hard_pct)}]);
  for(const d of diff)if(d.count>0)draft.push({exam_subject_id:subject.id,
   exam_micro_concept_id:null,difficulty:d.id,question_count:d.count});
 }
 rows.innerHTML=draft.map(allocationRow).join('');bindRows();
 note(`Generated ${draft.length} allocation rows from published syllabus v${published.version}. Review question availability before publishing.`);
}catch(error){fail(error);}};

let poolPage=1;
async function showPool(page=1){
 if(!S.pattern||!S.exam.published_syllabus_version_id)return note('Published syllabus and pattern are required.',true);
 const qs=new URLSearchParams({syllabus_version_id:String(S.exam.published_syllabus_version_id),pattern_version_id:String(S.pattern.id),per_page:'30',page:String(page)});
 if($('pool-search')?.value.trim())qs.set('search',$('pool-search').value.trim());
 if(Number($('pool-subject-filter')?.value))qs.set('exam_subject_id',$('pool-subject-filter').value);
 if($('pool-level-filter')?.value)qs.set('difficulty',$('pool-level-filter').value);
 const r=await api(base()+'/approved-question-pool?'+qs);
 poolPage=page;
 const items=r.data||[];const holder=$('pool-list');
 holder.innerHTML=`<div class="result-list">${items.map(x=>`<label class="mock-result"><span><input type="checkbox" class="pool-pick" value="${x.id}"> ${esc(x.revision?.stem_hi||x.revision?.stem_en||'Question')}</span><small>${esc(S.subjects.find(s=>s.id===x.exam_subject_id)?.name_hi||S.subjects.find(s=>s.id===x.exam_subject_id)?.name_en||'Subject')} · ${esc(x.effective_difficulty)}</small></label>`).join('')||'<p class="mock-warning">No approved questions for this published pattern/syllabus.</p>'}</div><div class="mock-buttons"><button type="button" id="pool-prev" class="btn ghost small" ${page<=1?'disabled':''}>Previous</button><button type="button" id="pool-next" class="btn ghost small" ${page>=r.last_page?'disabled':''}>Next</button><span class="mock-detail">Page ${page} / ${r.last_page||1}</span></div>`;
 const input=form.elements.manual_ids;const chosen=new Set(String(input.value).split(',').map(x=>x.trim()).filter(Boolean));
 holder.querySelectorAll('.pool-pick').forEach(c=>{c.checked=chosen.has(c.value);c.onchange=()=>{
  const current=new Set(String(input.value).split(',').map(x=>x.trim()).filter(Boolean));
  if(c.checked)current.add(c.value);else current.delete(c.value);input.value=[...current].join(', ');
 };});
 const prev=$('pool-prev'),next=$('pool-next');if(prev)prev.onclick=()=>showPool(poolPage-1).catch(fail);if(next)next.onclick=()=>showPool(poolPage+1).catch(fail);
}
$('load-pool').onclick=()=>showPool().catch(fail);
$('pool-filter-apply').onclick=()=>showPool(1).catch(fail);
$('pool-search').onkeydown=e=>{if(e.key==='Enter'){e.preventDefault();showPool(1).catch(fail)}};
form.onsubmit=async e=>{e.preventDefault();try{
const f=new FormData(form);const manual=f.get('manual_ids')?String(f.get('manual_ids')).split(',').map(x=>Number(x.trim())):[];
if(manual.some(x=>!Number.isInteger(x)||x<1))throw Error('Manual assignment IDs must be positive integers');
// A Category dropdown narrows available Micro Concepts; never silently treat a
// selected Category as the entire Subject if no Concept was chosen.
for(const row of rows.querySelectorAll('.allocation')){
 if(row.querySelector('.a-category')?.value&&!row.querySelector('.a-concept')?.value)
  throw Error('Select a Micro Concept for each chosen Category (add more allocation rows for multiple concepts).');
}
const allocations=[...rows.querySelectorAll('.allocation')].map(el=>({exam_subject_id:Number(el.querySelector('.a-subject').value),
exam_micro_concept_id:el.querySelector('.a-concept')?.value?Number(el.querySelector('.a-concept')?.value):null,
difficulty:el.querySelector('.a-level').value,question_count:Number(el.querySelector('.a-count').value)}));
if(S.mock.test_type==='subject' && new Set(allocations.map(a=>a.exam_subject_id)).size!==1)throw Error('Choose one subject across all rows.');
const paperSource=f.get('paper_source');const body={name_en:f.get('name_en'),name_hi:f.get('name_hi'),expected_revision:S.mock.revision,blueprint:{question_count:Number(f.get('question_count')),duration_seconds:Number(f.get('duration_minutes'))*60,
selection_mode:f.get('selection_mode'),question_order_mode:f.get('question_order_mode'),max_attempts:Number(f.get('max_attempts')),
is_free:form.elements.is_free.checked,option_shuffle:form.elements.option_shuffle.checked,
show_result_immediately:form.elements.show_result_immediately.checked,
instructions_en:f.get('instructions_en'),instructions_hi:f.get('instructions_hi'),access_rules:{...(bp.access_rules?.allowed_plan_codes?{allowed_plan_codes:bp.access_rules.allowed_plan_codes}:{}),...(S.mock.test_type==='live'?{paper_source:paperSource||'auto'}:{}),pyq_only:form.elements.pyq_only.checked,cooldown_mocks:Number(f.get('cooldown_mocks')),cooldown_days:Number(f.get('cooldown_days'))}},
allocations,manual_assignment_ids:manual};
await api(mockUrl()+'/blueprint','PUT',body);note('Blueprint saved. Validate approved pool before publishing.');await chooseMock(S.mock.id);
}catch(err){fail(err);}};
}
function renderValidate(){const b=S.mock.blueprint;
$('view').innerHTML=`<section class="mock-panel"><h3>Validate & Freeze the Paper</h3>${b?`<p>${b.question_count} questions · ${b.duration_seconds} seconds · ${esc(b.selection_mode)} selection</p>`:'<p class="mock-warning">Configure a blueprint first.</p>'}<p class="fine">Validation reports shortages without showing answers. Publishing creates an immutable paper version with an independent SHA-256.</p><div class="mock-buttons"><button id="validate-mock" class="btn ghost" ${!b?'disabled':''}>Validate Question Pool</button><button id="publish-mock" class="btn primary" ${!b?'disabled':''}>Publish Changes</button></div><div id="validation-result" role="status" aria-live="polite"></div></section>`;
$('validate-mock').onclick=async()=>{try{const r=await api(mockUrl()+'/validate','POST',{});$('validation-result').innerHTML=`<div class="mock-success">Validated ${r.count} questions. Syllabus #${r.syllabus_version_id}, pattern #${r.pattern_version_id}. No answer keys exposed.</div>`;note('Approved pool validation succeeded.');}catch(e){const shortages=e.shortages||[];$('validation-result').innerHTML=`<div class="mock-warning"><strong>${esc(e.message)}</strong></div>${shortages.length?`<div class="table-scroll"><table class="shortage-table"><thead><tr><th>Subject</th><th>Micro Concept</th><th>Difficulty</th><th>Required</th><th>Available</th><th>Short</th></tr></thead><tbody>${shortages.map(row=>`<tr><td>${esc(S.subjects.find(s=>Number(s.id)===Number(row.subject_id||row.exam_subject_id))?.name_hi||S.subjects.find(s=>Number(s.id)===Number(row.subject_id||row.exam_subject_id))?.name_en||'Unknown subject')}</td><td>${esc(S.concepts.find(c=>Number(c.id)===Number(row.concept_id||row.exam_micro_concept_id))?.name_hi||S.concepts.find(c=>Number(c.id)===Number(row.concept_id||row.exam_micro_concept_id))?.name_en||'Any')}</td><td>${esc(row.difficulty||'Any')}</td><td>${Number(row.required||row.requested||0)}</td><td>${Number(row.available||0)}</td><td><strong>${Number(row.shortage||Math.max(0,Number(row.required||row.requested||0)-Number(row.available||0)))}</strong></td></tr>`).join('')}</tbody></table></div>`:'<p class="fine">No structured shortage rows were returned.</p>'}`;fail(e);}};
$('publish-mock').onclick=async()=>{if(!confirm('Publish immutable test paper using approved questions? Unchanged papers keep the current version.'))return;
try{const r=await api(mockUrl()+'/publish','POST',{expected_revision:S.mock.revision});note(r.unchanged?"Already published. No changes.":`Published immutable mock version ${r.version}. Integrity hashes are available under Versions → Technical details.`);await chooseMock(S.mock.id);}catch(e){fail(e);}};
}
/* Phase 6: PYQ and Expert papers are editorial fixed sets: upload/edit/add/reorder first,
   central canonical import next, independent reviewer sign-off, then publish frozen version. */
let fixedSessionId=null, fixedData=null;
const fixedApi=id=>mockUrl()+'/fixed-sessions'+(id?'/'+id:'');
const labelSubject=id=>S.subjects.find(x=>Number(x.id)===Number(id))?.name_hi||S.subjects.find(x=>Number(x.id)===Number(id))?.name_en||'Subject';
function fixedQuestionMeta(item){
 const source=item?.upload_row?.source||{},assignment=item?.assignment||{};
 const subject=S.subjects.find(x=>Number(x.id)===Number(assignment.exam_subject_id))||S.subjects.find(x=>String(x.code||'').toLowerCase()===String(source.subject_code||'').toLowerCase());
 const subjectKey=String(assignment.exam_subject_id||source.subject_code||source.subject_name_en||source.subject_name_hi||'unknown');
 const subjectName=source.subject_name_hi||source.subject_name_en||subject?.name_hi||subject?.name_en||'Unmapped subject';
 return {subjectKey,subjectName,difficulty:String(source.effective_difficulty||assignment.effective_difficulty||'unassigned').toLowerCase()};
}
function fixedPaperSummary(items){
 const groups=new Map();
 items.forEach(item=>{const m=fixedQuestionMeta(item);if(!groups.has(m.subjectKey))groups.set(m.subjectKey,{name:m.subjectName,total:0,easy:0,medium:0,hard:0,unassigned:0});const g=groups.get(m.subjectKey);g.total++;g[m.difficulty]=(g[m.difficulty]||0)+1;});
 const rows=[...groups.entries()].map(([key,g])=>({key,...g}));
 return `<section class="mock-panel fixed-summary"><div class="mock-headrow"><h3>Subject-wise Question Summary</h3><strong>${rows.length} Subject${rows.length===1?'':'s'} · ${items.length} Questions</strong></div><div class="fixed-summary-grid">${rows.map(g=>`<article class="fixed-summary-card"><strong>${esc(g.name)}</strong><span>${g.total} Questions</span><small>Easy: ${g.easy||0} · Medium: ${g.medium||0} · Hard: ${g.hard||0}${g.unassigned?` · Unassigned: ${g.unassigned}`:''}</small></article>`).join('')}</div><label class="fixed-subject-filter">View Questions by Subject<select id="fixed-subject-filter"><option value="">All Subjects (${items.length})</option>${rows.map(g=>`<option value="${esc(g.key)}">${esc(g.name)} (${g.total})</option>`).join('')}</select></label></section>`;
}
function fixedStem(item){return item.upload_row?.source?.stem_hi||item.upload_row?.source?.stem_en||item.assignment?.revision?.stem_hi||item.assignment?.revision?.stem_en||'Question';}
async function renderFixed(){
 const liveUpload=S.mock.test_type==='live'&&S.mock.blueprint?.access_rules?.paper_source==='upload';
 if(!['pyq','expert'].includes(S.mock.test_type)&&!liveUpload){
  $('view').innerHTML='<section class="mock-panel"><h3>Paper Upload / Review</h3><p>Live Mock में पहले Blueprint tab से <strong>Upload Fixed Paper (reviewed)</strong> चुनकर Save करें। Auto Generate Live Mock के लिए यह tab आवश्यक नहीं है।</p></section>';return;
 }
 const history=await api(fixedApi());
 if(!history.length)fixedSessionId=null;
 else if(!history.some(x=>x.id===Number(fixedSessionId)))fixedSessionId=history[0].id;
 $('view').innerHTML=`<section class="mock-panel"><h3>${S.mock.test_type==='pyq'?'Verified Previous Year Paper (PYQ)':S.mock.test_type==='expert'?'Expert Verified Fixed Paper':'Live Mock — Upload Fixed Paper'}</h3>
 <p class="fine">Upload XLSX, CSV or JSON (up to 100 rows), preview every Question, edit/add/remove/reorder. Already available approved Questions are linked rather than overwritten. Exactly 100 distinct Questions and an independent reviewer are required before publishing.</p>
 <form id="fixed-upload" class="mock-form"><label>Question File (.xlsx / .csv / .json)<input name="file" type="file" accept=".xlsx,.csv,.json" required></label><button class="btn ghost" id="fixed-template" type="button">Download XLSX Template</button><button class="btn primary" type="submit">Upload & Preview New Paper</button></form>
 <div class="mock-buttons"><label>Saved Paper Drafts <select id="fixed-history"><option value="">Select session</option>${history.map(x=>`<option value="${x.id}" ${x.id===Number(fixedSessionId)?'selected':''}>Draft #${x.id} · ${esc(x.status)}</option>`).join('')}</select></label></div></section><div id="fixed-detail"></div>`;
 $('fixed-upload').onsubmit=async e=>{e.preventDefault();const btn=e.target.querySelector('[type="submit"]');btn.disabled=true;try{
  const file=e.target.elements.file.files[0];if(!file)throw Error('Select a file');
  const result=await apiFile(fixedApi(),file);fixedSessionId=result.id;
  note('Upload staged. Resolve warnings, add missing Questions and review all 100 before import.');await renderFixed();
 }catch(err){fail(err)}finally{btn.disabled=false}};
 $('fixed-template').onclick=()=>downloadQuestionTemplate(S.mock.test_type==='pyq'?'pyq':'normal').catch(fail);
 $('fixed-history').onchange=e=>{fixedSessionId=Number(e.target.value)||null;loadFixedDetail().catch(fail)};
 await loadFixedDetail();
}
async function loadFixedDetail(){
 if(!fixedSessionId){$('fixed-detail').innerHTML='<div class="mock-panel">Upload a paper or select a saved session.</div>';return}
 fixedData=await api(fixedApi(fixedSessionId));
 const {session,items,count,target}=fixedData,editable=session.status==='editing';
 const issueCount=items.filter(i=>i.upload_row && ['invalid','pending'].includes(i.upload_row.status)).length;
 $('fixed-detail').innerHTML=`<section class="mock-panel"><div class="mock-headrow"><h3>Paper #${session.id} — ${esc(session.status)}</h3><strong class="mock-count">${count} / ${target}</strong></div>
 <progress value="${count}" max="100" style="width:100%;height:12px"></progress>
 <p class="fine">Missing ${Math.max(0,100-count)} Questions · ${issueCount} rows need correction · Keep unique canonical Questions. Removing an item here never deletes it from Central Question Bank.</p>
 ${fixedPaperSummary(items)}
 ${issueCount?`<div class="mock-warning">${issueCount} upload rows contain validation errors. Open Edit & Recheck to correct them. Publish remains blocked.</div>`:''}
 <div class="mock-buttons">${editable?'<button type="button" class="btn ghost" id="fixed-add-new">+ Write / Add Question</button><button type="button" class="btn ghost" id="fixed-pick">+ Pick from Central Bank</button>':''}
 ${editable?`<button type="button" class="btn primary" id="fixed-import" ${count!==100||issueCount?'disabled':''}>Import/Link 100 into Central Bank</button>`:''}</div>
 <div id="fixed-add-zone"></div><div id="fixed-bank-zone"></div></section>
 <section class="mock-panel"><h3>Question Preview — ${count} Items</h3><div id="fixed-list" class="fixed-list">
 ${items.map((item,index)=>{const row=item.upload_row,approved=item.assignment,meta=fixedQuestionMeta(item);
 const source=row?.source||{},re=approved?.revision||{};const opts=Array.isArray(source.options)?source.options:[];
 return `<article class="fixed-item" data-fixed-subject="${esc(meta.subjectKey)}"><div class="mock-headrow"><strong>${index+1}. ${esc(fixedStem(item))}</strong><span class="mock-pill">${esc(meta.subjectName)} · ${esc(meta.difficulty)} · ${esc(row?.status||approved?.status||'linked')}</span></div>
 <p class="fine">${esc((row?.errors||[]).join(', '))}</p>
 <details><summary>Options, Answer and Explanation</summary><div class="fixed-answers">${['A','B','C','D','E'].slice(0,S.pattern?.answer_choice_count||4).map(k=>{
 const o=opts.find(x=>x.label===k)||re.options?.find(x=>x.label===k)||{};
 return `<p><b>${k}</b> ${esc(o.text_hi||optionValue(source,k,'hi')||o.text_en||optionValue(source,k,'en')||'')}</p>`;
 }).join('')}<p><b>Correct:</b> ${esc(source.correct_label||re.correct_label||'—')}</p>
 <p>${esc(source.explanation_hi||re.explanation_hi||source.explanation_en||re.explanation_en||'')}</p></div></details>
 ${editable?`<div class="mock-buttons">${row&&row.status!=='processed'?`<button class="btn ghost small" data-edit="${item.id}">Edit & Recheck</button>`:''}<button class="btn ghost small" data-up="${item.id}" ${index===0?'disabled':''}>Move Up</button><button class="btn ghost small" data-down="${item.id}" ${index===items.length-1?'disabled':''}>Move Down</button><button class="btn ghost small mock-delete" data-remove="${item.id}">Remove</button></div>`:''}
 </article>`}).join('')}</div></section>
 ${session.status==='imported'?`<section class="mock-panel"><h3>Reviewer Sign-off</h3><p class="fine">100 Questions imported or linked. A Question Reviewer must check the answer key, source and explanations. Super Admin may complete this audited sign-off directly; other reviewers must be different from the uploader.</p><form id="fixed-review" class="mock-form"><label>Official source / paper citation<input name="source_reference" required minlength="8" maxlength="255" placeholder="Official paper, year, shift, URL"></label><label class="full">Verification notes — checked answer keys and sources<textarea name="verification_notes" required minlength="25" maxlength="4000" placeholder="How were all 100 answers and explanations checked?"></textarea></label><button class="btn primary" type="submit">Sign off all 100 Questions as Reviewer</button></form></section>`:''}
 ${session.status==='reviewed'?`<section class="mock-panel"><h3>Apply Verified Paper to Mock</h3><form id="fixed-apply" class="mock-form"><label>Duration in Minutes<input name="duration" type="number" min="1" max="1440" value="90" required></label><label>Question Order <select name="order"><option value="fixed">Fixed — same order for every student</option><option value="shuffle">Shuffle — different order per attempt</option></select></label><label class="check"><input type="checkbox" name="option_shuffle"> Shuffle A-D/E answer choices independently</label><button type="submit" class="btn primary">Apply Verified 100-Question Blueprint</button></form></section>`:''}
 ${session.status==='attached'?'<div class="mock-success">Verified fixed paper is configured. Open Validate & Publish to freeze a version.</div>':''}`;
 const itemById=id=>items.find(i=>i.id===Number(id));
 if($('fixed-add-new'))$('fixed-add-new').onclick=()=>fixedEditor(null);
 if($('fixed-pick'))$('fixed-pick').onclick=()=>showFixedBank(1).catch(fail);
 if($('fixed-subject-filter'))$('fixed-subject-filter').onchange=e=>document.querySelectorAll('#fixed-list .fixed-item').forEach(item=>{item.hidden=Boolean(e.target.value&&item.dataset.fixedSubject!==e.target.value);});
 document.querySelectorAll('#fixed-detail [data-edit]').forEach(b=>b.onclick=()=>fixedEditor(itemById(b.dataset.edit)));
 document.querySelectorAll('#fixed-detail [data-remove]').forEach(b=>b.onclick=async()=>{
  if(!confirm('Remove this Question from this Mock draft? Central Bank is not deleted.'))return;
  try{await api(fixedApi(fixedSessionId)+'/items/'+b.dataset.remove,'DELETE',{});await loadFixedDetail()}catch(e){fail(e)}
 });
 document.querySelectorAll('#fixed-detail [data-up],#fixed-detail [data-down]').forEach(b=>b.onclick=async()=>{
  const id=Number(b.dataset.up||b.dataset.down),at=items.findIndex(i=>i.id===id);
  const swap=at+(b.hasAttribute('data-up')?-1:1);
  if(swap<0||swap>=items.length)return;
  const newOrder=items.map(x=>x.id);[newOrder[at],newOrder[swap]]=[newOrder[swap],newOrder[at]];
  try{await api(fixedApi(fixedSessionId)+'/reorder','PUT',{item_ids:newOrder});await loadFixedDetail()}catch(e){fail(e)}
 });
 if($('fixed-import'))$('fixed-import').onclick=async()=>{
  if(!confirm('Import and link 100 Questions to the Central Question Bank? Existing Questions will not be overwritten.'))return;
  try{await api(fixedApi(fixedSessionId)+'/import','POST',{});note('Central Bank imported and linked. Independent reviewer sign-off is now required.');await loadFixedDetail()}catch(e){fail(e)}
 };
 if($('fixed-review'))$('fixed-review').onsubmit=async e=>{
  e.preventDefault();const f=new FormData(e.target);
  if(!confirm('Have you independently checked all 100 Questions, source evidence and answer keys? This action is audited.'))return;
  try{await api(fixedApi(fixedSessionId)+'/verify','POST',{source_reference:f.get('source_reference'),verification_notes:f.get('verification_notes')});note('Independent reviewer sign-off saved.');await loadFixedDetail()}catch(err){fail(err)}
 };
 if($('fixed-apply'))$('fixed-apply').onsubmit=async e=>{
  e.preventDefault();const f=new FormData(e.target);
  try{await api(fixedApi(fixedSessionId)+'/apply','POST',{expected_revision:S.mock.revision,
   duration_seconds:Number(f.get('duration'))*60,question_order_mode:f.get('order'),option_shuffle:e.target.elements.option_shuffle.checked});
   note('100 Questions configured. Validate and publish the frozen paper.');await chooseMock(S.mock.id);setTab('validate');
  }catch(err){fail(err)}
 };
}
function optionValue(source,k,lang){
 let opts=source.options||[];if(typeof opts==='string'){try{opts=JSON.parse(opts)}catch{opts=[]}}
 return opts.find?.(x=>x.label===k)?.['text_'+lang]||source['option_'+k.toLowerCase()+'_'+lang]||'';
}
function fixedEditor(item){
 const source=item?.upload_row?.source||{},newRow=!item;
 const choices='ABCDE'.slice(0,S.pattern?.answer_choice_count||4).split('');
 const zone=$('fixed-add-zone');if(!zone)return;
 zone.innerHTML=`<div class="mock-panel soft"><h3>${newRow?'Add New Question':'Edit Uploaded Question'}</h3><form id="fixed-editor" class="mock-form">
 <label class="full">Question (Hindi)<textarea name="stem_hi" required>${esc(source.stem_hi||'')}</textarea></label>
 <label class="full">Question (English)<textarea name="stem_en" required>${esc(source.stem_en||'')}</textarea></label>
 ${newRow?`<label>Subject<select name="exam_subject_id" required>${subjectOptions(S.subjects[0]?.id)}</select></label><label>Micro Concept<select name="exam_micro_concept_id" required>${conceptOptions(S.subjects[0]?.id,null)}</select></label>`:''}
 <label>Difficulty<select name="effective_difficulty"><option value="easy">Easy</option><option value="medium">Medium</option><option value="hard">Hard</option></select></label>
 <label>Correct Option<select name="correct_label">${choices.map(k=>`<option value="${k}">${k}</option>`).join('')}</select></label>
 ${choices.map(k=>`<label>Option ${k} (Hindi)<textarea name="opt_${k}_hi" required>${esc(optionValue(source,k,'hi'))}</textarea></label><label>Option ${k} (English)<textarea name="opt_${k}_en" required>${esc(optionValue(source,k,'en'))}</textarea></label>`).join('')}
 <label class="full">Explanation (Hindi)<textarea name="explanation_hi" required>${esc(source.explanation_hi||'')}</textarea></label>
 <label class="full">Explanation (English)<textarea name="explanation_en" required>${esc(source.explanation_en||'')}</textarea></label>
 <div class="mock-buttons full"><button type="button" id="fixed-cancel" class="btn ghost">Cancel</button><button type="submit" class="btn primary">Save & Recheck</button></div></form></div>`;
 const f=$('fixed-editor');f.elements.effective_difficulty.value=source.effective_difficulty||'medium';f.elements.correct_label.value=source.correct_label||'A';
 if(newRow){f.elements.exam_subject_id.onchange=()=>{f.elements.exam_micro_concept_id.innerHTML=conceptOptions(f.elements.exam_subject_id.value,null)};}
 $('fixed-cancel').onclick=()=>{zone.innerHTML=''};
 f.onsubmit=async e=>{e.preventDefault();const data=new FormData(f);
  const next={...source,stem_hi:String(data.get('stem_hi')),stem_en:String(data.get('stem_en')),
   explanation_hi:String(data.get('explanation_hi')),explanation_en:String(data.get('explanation_en')),
   effective_difficulty:String(data.get('effective_difficulty')),correct_label:String(data.get('correct_label')),
   source_type:S.mock.test_type};
  next.options=choices.map(k=>({label:k,text_hi:String(data.get('opt_'+k+'_hi')),text_en:String(data.get('opt_'+k+'_en'))}));
  if(newRow){next.exam_micro_concept_id=Number(data.get('exam_micro_concept_id'));next.exam_subject_id=Number(data.get('exam_subject_id'));}
  try{if(newRow)await api(fixedApi(fixedSessionId)+'/items','POST',{source:next});
   else await api(fixedApi(fixedSessionId)+'/items/'+item.id,'PUT',{source:next});
   note('Question saved and revalidated.');await loadFixedDetail();
  }catch(error){fail(error)}
 };
 zone.scrollIntoView({behavior:'smooth',block:'start'});
}
async function showFixedBank(page=1){
 const zone=$('fixed-bank-zone');zone.innerHTML='<p>Loading approved central questions…</p>';
 const filter=document.createElement('div');
 const term=document.createElement('input');term.placeholder='Search question text';term.setAttribute('aria-label','Search central questions');
 const button=document.createElement('button');button.className='btn ghost small';button.textContent='Search';
 filter.append(term,button);zone.replaceChildren(filter);
 async function listing(p){
  try{const qs=new URLSearchParams({page:String(p),search:term.value.trim()});
   const data=await api(fixedApi(fixedSessionId)+'/picker?'+qs.toString());
   zone.querySelector('.fixed-bank-results')?.remove();
   const holder=document.createElement('div');holder.className='fixed-bank-results';
   holder.innerHTML=(data.data||[]).map(x=>`<div class="mock-result"><div><strong>${esc(x.revision?.stem_hi||x.revision?.stem_en||'Question')}</strong><small>${esc(labelSubject(x.exam_subject_id))} · ${esc(x.effective_difficulty)}</small></div><button class="btn ghost small" data-link="${x.id}">Add to Paper</button></div>`).join('')||'<p>No matching Questions.</p>';
   holder.insertAdjacentHTML('beforeend',`<div class="mock-buttons"><button class="btn ghost small" data-page="${p-1}" ${p<=1?'disabled':''}>Previous</button><button class="btn ghost small" data-page="${p+1}" ${p>=data.last_page?'disabled':''}>Next</button></div>`);
   zone.append(holder);
   holder.querySelectorAll('[data-link]').forEach(x=>x.onclick=async()=>{
    try{await api(fixedApi(fixedSessionId)+'/link','POST',{assignment_id:Number(x.dataset.link)});note('Existing Question linked without duplicate or overwrite.');await loadFixedDetail()}catch(err){fail(err)}
   });
   holder.querySelectorAll('[data-page]').forEach(x=>x.onclick=()=>listing(Number(x.dataset.page)));
  }catch(e){fail(e)}
 }
 button.onclick=()=>listing(1);await listing(page);
}

function renderLive(){const live=S.mock.test_type==='live';const sch=S.mock.schedule;
$('view').innerHTML=`<section class="mock-panel"><h3>Live Test Schedule</h3>${live?'<p class="fine">Schedule starts, join closes and ends are server-enforced. Select IST date and time below; timezone is automatically converted.</p>':'<p class="mock-warning">This is not a Live Mock. Create a Live Test to schedule.</p>'}
${sch?`<div class="mock-panel soft">Current Schedule: <strong>${esc(sch.status)}</strong><br>Starts: ${esc(sch.starts_at)}<br>Join closes: ${esc(sch.join_closes_at)}<br>Ends: ${esc(sch.ends_at)}<br>Revision: ${sch.revision}</div>`:''}
<form id="schedule-form" class="mock-form"><label>Start (IST)<input type="datetime-local" name="starts_at" required value="${esc(istField(sch?.starts_at))}"></label><label>Join Closes (IST)<input type="datetime-local" name="join_closes_at" required value="${esc(istField(sch?.join_closes_at))}"></label><label>End (IST)<input type="datetime-local" name="ends_at" required value="${esc(istField(sch?.ends_at))}"></label><label>Result Release (IST, optional)<input type="datetime-local" name="result_releases_at" value="${esc(istField(sch?.result_releases_at))}"></label><label class="check"><input type="checkbox" name="allow_late_join" ${sch?.allow_late_join??true?'checked':''}> Allow Late Join</label><button class="btn primary" type="submit" ${!live||!S.mock.active_version_id?'disabled':''}>${sch?.status==='scheduled'?'Reschedule':'Schedule'} Live Test</button></form>
${sch?.status==='scheduled'?'<button id="cancel-live" class="btn ghost mock-delete">Cancel Upcoming Live Test</button>':''}</section>`;
$('schedule-form').onsubmit=async e=>{e.preventDefault();try{const f=new FormData(e.target);const body={expected_revision:S.mock.revision,starts_at:istISO(f.get('starts_at')),join_closes_at:istISO(f.get('join_closes_at')),ends_at:istISO(f.get('ends_at')),result_releases_at:istISO(f.get('result_releases_at')),allow_late_join:e.target.elements.allow_late_join.checked};
const res=sch?.status==='scheduled';await api(mockUrl()+(res?'/reschedule':'/schedule'),res?'PUT':'POST',body);note('Live schedule saved in IST and audited.');await chooseMock(S.mock.id);}catch(err){fail(err);}};
if($('cancel-live'))$('cancel-live').onclick=async()=>{const reason=prompt('Reason for cancellation (required):');if(!reason?.trim())return;try{await api(mockUrl()+'/cancel','POST',{expected_revision:S.mock.revision,reason});note('Upcoming live schedule cancelled.');await chooseMock(S.mock.id);}catch(e){fail(e);}};
}
async function renderVersions(){const view=$('view');view.innerHTML='<div class="mock-panel">Loading version history…</div>';
const [versions,events]=await Promise.all([api(mockUrl()+'/versions'),api(mockUrl()+'/events')]);
view.innerHTML=`<div class="mock-panel"><h3>Frozen Paper Versions</h3><div class="result-list">${versions.map(v=>`<div class="mock-result"><div><strong>Version ${v.version} · ${esc(v.state)}</strong><small>${v.question_count} Questions · ${v.duration_seconds} sec · Syllabus #${v.syllabus_version_id} · Pattern #${v.pattern_version_id}</small><details class="technical-details"><summary>Technical integrity details</summary><code>Paper SHA-256: ${esc(v.paper_sha256)}</code><code>Publication SHA-256: ${esc(v.publication_sha256||'Legacy version: no combined hash')}</code></details></div><button type="button" class="btn ghost small integrity-check" data-version="${Number(v.id)}">Verify Integrity</button></div>`).join('')||'<div class="empty">Not published yet.</div>'}</div></div><div class="mock-panel"><h3>Audit Trail</h3><div class="result-list">${(events.data||[]).map(x=>`<div class="mock-result"><strong>${esc(x.event)}</strong><small>${esc(x.created_at)}</small></div>`).join('')||'No events yet.'}</div></div>`;
view.querySelectorAll('.integrity-check').forEach(button=>button.onclick=async()=>{
  try{const version=Number(button.dataset.version);const result=await api(mockUrl()+`/versions/${version}/integrity`);
    button.textContent=`Verified (${result.questions})`;button.disabled=true;
    note(`Published paper v${version} integrity verified against frozen questions and marking rules.`);
  }catch(error){button.textContent='Integrity FAILED';fail(error);}
});
}
$('login-form').addEventListener('submit',async e=>{e.preventDefault();try{const f=new FormData(e.target);S.api=String(f.get('api')).replace(/\/$/,'');const u=new URL(S.api);if(!['http:','https:'].includes(u.protocol)||(u.protocol==='http:'&&!['localhost','127.0.0.1',window.location.hostname].includes(u.hostname)))throw Error('HTTPS required outside local development');
const r=await api('auth/login/password','POST',{identifier:f.get('identifier'),password:f.get('password'),device_name:'vertexexam-mock-admin'});
S.token=r.access_token;e.target.querySelector('[name=password]').value='';await exams();$('login-panel').hidden=true;$('admin').hidden=false;$('logout').hidden=false;note('Authenticated. Laravel checks Admin permissions.');
}catch(err){S.token='';fail(err);}});
$('exam-select').onchange=e=>chooseExam(e.target.value).catch(fail);
$('mock-select').onchange=e=>chooseMock(e.target.value).catch(fail);
$('new-mock').onclick=()=>$('create-dialog').showModal();$('close-create').onclick=()=>$('create-dialog').close();
$('create-form').onsubmit=async e=>{e.preventDefault();try{const f=new FormData(e.target);const body=Object.fromEntries(f.entries());const r=await api(base()+'/mocks','POST',body);$('create-dialog').close();await chooseExam(S.exam.slug);await chooseMock(r.id);note('Draft Mock created. Configure blueprint before publishing.');}catch(err){fail(err);}};
$('refresh').onclick=()=>refresh().catch(fail);
$('clone-mock').onclick=async()=>{if(!S.mock)return;const slug=prompt('New unique mock slug:',S.mock.test_type+'-copy-'+S.mock.id);if(!slug?.trim())return;
const name=prompt('Title of cloned mock:',S.mock.name_en+' (Copy)');if(!name?.trim())return;
try{const r=await api(mockUrl()+'/clone','POST',{slug:slug.trim(),name_en:name.trim()});await chooseExam(S.exam.slug);await chooseMock(r.id);note('Authoring blueprint cloned as a new Draft; frozen versions and schedule were not copied.');}catch(e){fail(e);}};
$('mock-folder').onchange=()=>{chooseMock('');options();};
async function changeStatus(action){
 const m=S.mock;if(!m)return;
 const permanent=action==='purge',restore=action==='restore';
 if(permanent){
  if(prompt(`Permanently delete unused mock "${m.name_en}"? Type DELETE to confirm.`)!=='DELETE')return;
 }else if(!confirm((restore?'Restore ':'Move to trash — ')+m.name_en+'?'))return;
 const button=$(action+'-mock');button.disabled=true;
 try{
   await api(mockUrl()+(restore?'/restore':''),restore?'POST':'DELETE',{expected_revision:m.revision,...(restore?{}:{permanent})});
   if(S.mock!==m)return;
   if(restore)$('mock-folder').value='active';
   await chooseExam(S.exam.slug);
   if(restore)await chooseMock(m.id);
   note(restore?'Mock restored.':permanent?'Mock permanently deleted.':'Mock moved to Trash.');
 }catch(e){fail(e);}finally{button.disabled=false;}
}
for(const action of ['delete','purge','restore'])$(action+'-mock').onclick=()=>changeStatus(action);

$('tabs').querySelectorAll('button').forEach(b=>b.onclick=()=>setTab(b.dataset.tab));
$('logout').onclick=async()=>{try{await api('auth/logout','POST',{});}catch{}S.token='';S.mock=null;S.exam=null;$('admin').hidden=true;$('login-panel').hidden=false;$('logout').hidden=true;note('Signed out.');};

// Part 12: same-origin, in-memory bearer handoff from the trusted unified console.
// The standalone sign-in form still works when opened outside the console.
window.addEventListener('message',async event=>{
 if(window.parent===window||event.source!==window.parent||event.origin!==window.location.origin)return;
 const d=event.data;
 if(!d||d.type!=='vertex-admin-session-v1'||typeof d.base!=='string'||typeof d.token!=='string'||d.token.length<10)return;
 try{
  const url=new URL(d.base);
  if(!(url.protocol==='https:'||(url.protocol==='http:'&&['localhost','127.0.0.1',window.location.hostname].includes(url.hostname))))throw Error('HTTPS required for module session.');
  S.api=d.base;S.token=d.token;await exams();
  $('login-panel').hidden=true;$('admin').hidden=false;$('logout').hidden=true;note('Connected through the central Admin Console.');
 }catch(e){fail(e);}
});
})();
