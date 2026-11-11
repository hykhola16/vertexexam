(()=>{'use strict';
const $=id=>document.getElementById(id);
const S={api:'',token:'',exams:[],exam:null,mocks:[],mock:null,subjects:[],concepts:[],pattern:null,tab:'blueprint',versions:[]};
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const isoField=(value)=>{if(!value)return '';const d=new Date(value);return Number.isNaN(d.valueOf())?'':d.toISOString().replace('.000Z','Z');};
const note=(s,bad=false)=>{$('notice').textContent=s;$('notice').className='alert '+(bad?'error':'success');};
const fail=e=>note(e.message||'An error occurred',true);
const base=()=>`admin/exams/${encodeURIComponent(S.exam.slug)}`;
const mockUrl=()=>base()+`/mocks/${S.mock.id}`;
async function api(path,method='GET',body){const headers={'Accept':'application/json'};if(S.token)headers.Authorization='Bearer '+S.token;
if(body!==undefined)headers['Content-Type']='application/json';
const response=await fetch(S.api+'/api/v1/'+path,{method,headers,body:body===undefined?undefined:JSON.stringify(body),credentials:'omit'});
let r={};try{r=await response.json();}catch{}if(!response.ok){const err=Error((r.error||r.message||Object.values(r.errors||{}).flat().join('; ')||`HTTP ${response.status}`));err.shortages=r.shortages||[];throw err;}return r.data??r;}
async function exams(){const r=await api('admin/exams?per_page=100');S.exams=(r.data||[]).filter(x=>x.status==='published');$('exam-select').innerHTML='<option value="">Select published exam</option>'+S.exams.map(x=>`<option value="${esc(x.slug)}">${esc(x.name_en)}</option>`).join('');}
async function chooseExam(slug){S.exam=S.exams.find(x=>x.slug===slug)||null;S.mock=null;S.mocks=[];S.pattern=null;
$('empty').hidden=false;$('work').hidden=true;$('new-mock').disabled=!S.exam;
$('mock-select').innerHTML='<option value="">Select mock</option>';
if(!S.exam){$('policy').textContent='Select a published exam.';return;}
const [subjects,concepts,patterns,mocks]=await Promise.all([api(base()+'/taxonomy/subjects'),api(base()+'/taxonomy/concepts'),api(base()+'/question-patterns'),api(base()+'/mocks?per_page=100')]);
S.subjects=subjects;S.concepts=concepts;S.pattern=(patterns||[]).find(x=>x.state==='published')||null;
S.mocks=mocks.data||[];$('mock-select').innerHTML='<option value="">Choose a mock</option>'+S.mocks.map(x=>`<option value="${x.id}">${esc(x.name_en)} [${esc(x.test_type)}]</option>`).join('');
$('policy').innerHTML=S.pattern?`<strong>${esc(S.exam.name_en)}</strong><br>Pattern v${S.pattern.version}: ${esc(S.pattern.fifth_option_mode)}<br>Correct: ${esc(S.pattern.correct_marks)} · Wrong: ${esc(S.pattern.wrong_marks)} · E Skip: ${esc(S.pattern.explicit_skip_marks)} · Blank: ${esc(S.pattern.blank_marks)}`:'<strong>No published response policy.</strong><br>Publish a question pattern first.';
}
async function chooseMock(id){if(!S.exam||!id)return;S.mock=await api(base()+`/mocks/${Number(id)}`);
$('mock-title').textContent=S.mock.name_en;
$('mock-meta').textContent=`${S.exam.name_en} · ${S.mock.test_type.toUpperCase()} · Revision ${S.mock.revision}`;
$('mock-status').textContent=S.mock.status.toUpperCase();$('mock-status').className='status '+S.mock.status;
$('empty').hidden=true;$('work').hidden=false;
$('mock-select').value=String(S.mock.id);render();}
async function refresh(){if(!S.exam)return;const id=S.mock?.id;await chooseExam(S.exam.slug);$('exam-select').value=S.exam.slug;if(id)await chooseMock(id);}
function setTab(tab){S.tab=tab;render();}
function render(){document.querySelectorAll('[data-tab]').forEach(x=>x.classList.toggle('active',x.dataset.tab===S.tab));
if(S.tab==='blueprint')renderBlueprint();else if(S.tab==='validate')renderValidate();else if(S.tab==='live')renderLive();else renderVersions().catch(fail);}
const subjectOptions=selected=>S.subjects.map(s=>`<option value="${s.id}" ${Number(selected)===s.id?'selected':''}>${esc(s.name_en)} (${esc(s.code)})</option>`).join('');
const conceptOptions=(sub,selected)=>'<option value="">All subject concepts</option>'+S.concepts.filter(c=>Number(c.exam_subject_id)===Number(sub)).map(c=>`<option value="${c.id}" ${Number(selected)===c.id?'selected':''}>${esc(c.name_en)}</option>`).join('');
// Exact largest-remainder allocation, identical to PHP ExamBlueprintCoverage.
function apportion(total,entries){const sum=entries.reduce((a,x)=>a+x.weight,0);
if(!Number.isInteger(total)||total<1||sum<=0)throw Error('Invalid question count or published weightage');
const parts=entries.map((x,index)=>({...x,index,count:Math.floor(total*x.weight/sum),remainder:(total*x.weight)%sum}));
let left=total-parts.reduce((a,x)=>a+x.count,0);
for(const x of [...parts].sort((a,b)=>b.remainder-a.remainder||((Number.isInteger(Number(a.id))&&Number.isInteger(Number(b.id)))?Number(a.id)-Number(b.id):a.index-b.index)).slice(0,left))x.count++;
return parts;
}

function allocationRow(a={}){const subject=a.exam_subject_id??S.subjects[0]?.id??'';
return `<div class="allocation"><div class="mock-headrow"><h4>Exact Allocation</h4><button type="button" class="btn ghost small remove-alloc">Remove</button></div><div class="mock-form"><label>Exam-specific Subject<select class="a-subject" required>${subjectOptions(subject)}</select></label><label>Micro Concept (optional)<select class="a-concept">${conceptOptions(subject,a.exam_micro_concept_id)}</select></label><label>Effective Difficulty<select class="a-level"><option value="easy" ${a.difficulty==='easy'?'selected':''}>Easy</option><option value="medium" ${a.difficulty==='medium'||!a.difficulty?'selected':''}>Medium</option><option value="hard" ${a.difficulty==='hard'?'selected':''}>Hard</option></select></label><label>Questions<input class="a-count" type="number" min="1" max="500" required value="${Number(a.question_count??10)}"></label></div></div>`;}
function renderBlueprint(){const bp=S.mock.blueprint||{};const alloc=S.mock.allocations||[];
$('view').innerHTML=`<section class="mock-panel soft"><h3>Configure Exam Mock</h3><p class="fine">All allocations must total the question count. Full Mock allocations must exactly match published per-exam subject weightage and per-subject difficulty quotas. Only approved questions from this exam and its published syllabus/policy can be assembled. Changing published settings creates a new paper version upon republish.</p></section>
<form id="blueprint-form" class="mock-panel"><div class="mock-form">
<label>Question Count<input name="question_count" type="number" min="1" max="500" required value="${bp.question_count??100}"></label>
<label>Duration (seconds)<input name="duration_seconds" type="number" min="60" max="86400" required value="${bp.duration_seconds??5400}"></label>
<label>Question Selection<select name="selection_mode"><option value="auto">Automatic</option><option value="manual">Manual Only</option><option value="hybrid">Hybrid (locked + auto)</option></select></label>
<label>Question Order<select name="question_order_mode"><option value="fixed">Fixed</option><option value="shuffle">Shuffle</option></select></label>
<label>Max Attempts<input type="number" name="max_attempts" min="1" max="100" value="${bp.max_attempts??1}" required></label>
<label class="check"> <input name="is_free" type="checkbox" ${bp.is_free?'checked':''}> Free Access Metadata</label>
<label class="check"><input name="option_shuffle" type="checkbox" ${bp.option_shuffle?'checked':''}> Shuffle Options (Player Contract)</label>
<label class="check"><input name="show_result_immediately" type="checkbox" ${bp.show_result_immediately??true?'checked':''}> Immediate Result Metadata</label>
<label class="full">Instructions (English)<textarea name="instructions_en">${esc(bp.instructions_en||'')}</textarea></label>
<label class="full">निर्देश (Hindi)<textarea name="instructions_hi">${esc(bp.instructions_hi||'')}</textarea></label>
<label class="full">Manual Assignment IDs — comma-separated, only approved questions from selected exam<input name="manual_ids" placeholder="e.g. 101, 102" value="${(S.mock.manual_questions||[]).map(x=>x.assignment_id).join(', ')}"><small>Automatic mode requires empty list; Manual mode requires exactly all questions.</small></label>
<label class="check"><input name="pyq_only" type="checkbox" ${bp.access_rules?.pyq_only?'checked':''}> Verified PYQ Only (required for PYQ Tests)</label>
</div><h3>Question Allocation</h3><p class="fine">One allocation per subject/concept/difficulty. Quotas must total the selected question count.</p><button id="generate-exam-allocations" type="button" class="btn ghost small" ${S.mock.test_type==='full'?'':'disabled'}>Generate from Published Syllabus (Full Mock)</button><div id="allocation-rows">${(alloc.length?alloc:[{exam_subject_id:S.subjects[0]?.id,difficulty:'medium',question_count:100}]).map(allocationRow).join('')}</div>
<div class="mock-panel soft"><div class="mock-headrow"><h3>Approved Question Picker</h3><button id="load-pool" type="button" class="btn ghost small">Load Questions</button></div><p class="fine">Available only after publishing the exam syllabus and marking pattern. Choose questions here instead of entering IDs manually.</p><div id="pool-list"></div></div><div class="mock-buttons"><button id="add-alloc" class="btn ghost" type="button">+ Add Allocation</button><button class="btn primary" type="submit">Save Blueprint (Revision Check)</button></div></form>`;
const form=$('blueprint-form');form.selection_mode.value=bp.selection_mode||'auto';form.question_order_mode.value=bp.question_order_mode||'fixed';
const rows=$('allocation-rows');
function bindRows(){rows.querySelectorAll('.allocation').forEach(el=>{
const sub=el.querySelector('.a-subject'),con=el.querySelector('.a-concept');
sub.onchange=()=>{con.innerHTML=conceptOptions(sub.value,null);};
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
 const r=await api(base()+'/approved-question-pool?'+qs);
 poolPage=page;
 const items=r.data||[];const holder=$('pool-list');
 holder.innerHTML=`<div class="result-list">${items.map(x=>`<label class="mock-result"><span><input type="checkbox" class="pool-pick" value="${x.id}"> Question #${x.id}</span><small>Subject #${x.exam_subject_id} · ${esc(x.effective_difficulty)} · Concept #${x.exam_micro_concept_id||'–'}</small></label>`).join('')||'<p class="mock-warning">No approved questions for this published pattern/syllabus.</p>'}</div><div class="mock-buttons"><button type="button" id="pool-prev" class="btn ghost small" ${page<=1?'disabled':''}>Previous</button><button type="button" id="pool-next" class="btn ghost small" ${page>=r.last_page?'disabled':''}>Next</button><span class="mock-detail">Page ${page} / ${r.last_page||1}</span></div>`;
 const input=form.elements.manual_ids;const chosen=new Set(String(input.value).split(',').map(x=>x.trim()).filter(Boolean));
 holder.querySelectorAll('.pool-pick').forEach(c=>{c.checked=chosen.has(c.value);c.onchange=()=>{
  const current=new Set(String(input.value).split(',').map(x=>x.trim()).filter(Boolean));
  if(c.checked)current.add(c.value);else current.delete(c.value);input.value=[...current].join(', ');
 };});
 const prev=$('pool-prev'),next=$('pool-next');if(prev)prev.onclick=()=>showPool(poolPage-1).catch(fail);if(next)next.onclick=()=>showPool(poolPage+1).catch(fail);
}
$('load-pool').onclick=()=>showPool().catch(fail);
form.onsubmit=async e=>{e.preventDefault();try{
const f=new FormData(form);const manual=f.get('manual_ids')?String(f.get('manual_ids')).split(',').map(x=>Number(x.trim())):[];
if(manual.some(x=>!Number.isInteger(x)||x<1))throw Error('Manual assignment IDs must be positive integers');
const allocations=[...rows.querySelectorAll('.allocation')].map(el=>({exam_subject_id:Number(el.querySelector('.a-subject').value),
exam_micro_concept_id:el.querySelector('.a-concept').value?Number(el.querySelector('.a-concept').value):null,
difficulty:el.querySelector('.a-level').value,question_count:Number(el.querySelector('.a-count').value)}));
const body={expected_revision:S.mock.revision,blueprint:{question_count:Number(f.get('question_count')),duration_seconds:Number(f.get('duration_seconds')),
selection_mode:f.get('selection_mode'),question_order_mode:f.get('question_order_mode'),max_attempts:Number(f.get('max_attempts')),
is_free:form.elements.is_free.checked,option_shuffle:form.elements.option_shuffle.checked,
show_result_immediately:form.elements.show_result_immediately.checked,
instructions_en:f.get('instructions_en'),instructions_hi:f.get('instructions_hi'),access_rules:{pyq_only:form.elements.pyq_only.checked}},
allocations,manual_assignment_ids:manual};
await api(mockUrl()+'/blueprint','PUT',body);note('Blueprint saved. Validate approved pool before publishing.');await chooseMock(S.mock.id);
}catch(err){fail(err);}};
}
function renderValidate(){const b=S.mock.blueprint;
$('view').innerHTML=`<section class="mock-panel"><h3>Validate & Freeze the Paper</h3>${b?`<p>${b.question_count} questions · ${b.duration_seconds} seconds · ${esc(b.selection_mode)} selection</p>`:'<p class="mock-warning">Configure a blueprint first.</p>'}<p class="fine">Validation reports shortages without showing answers. Publishing creates an immutable paper version with an independent SHA-256.</p><div class="mock-buttons"><button id="validate-mock" class="btn ghost" ${!b?'disabled':''}>Validate Question Pool</button><button id="publish-mock" class="btn primary" ${!b?'disabled':''}>Publish / Freeze New Version</button></div><div id="validation-result" role="status" aria-live="polite"></div></section>`;
$('validate-mock').onclick=async()=>{try{const r=await api(mockUrl()+'/validate','POST',{});$('validation-result').innerHTML=`<div class="mock-success">Validated ${r.count} questions. Syllabus #${r.syllabus_version_id}, pattern #${r.pattern_version_id}. No answer keys exposed.</div>`;note('Approved pool validation succeeded.');}catch(e){const shortages=e.shortages||[];$('validation-result').innerHTML=`<div class="mock-warning"><strong>${esc(e.message)}</strong></div>${shortages.length?`<div class="table-scroll"><table class="shortage-table"><thead><tr><th>Subject ID</th><th>Concept ID</th><th>Difficulty</th><th>Required</th><th>Available</th><th>Short</th></tr></thead><tbody>${shortages.map(row=>`<tr><td>${esc(row.subject_id||row.exam_subject_id||'—')}</td><td>${esc(row.concept_id||row.exam_micro_concept_id||'Any')}</td><td>${esc(row.difficulty||'Any')}</td><td>${Number(row.required||row.requested||0)}</td><td>${Number(row.available||0)}</td><td><strong>${Number(row.shortage||Math.max(0,Number(row.required||row.requested||0)-Number(row.available||0)))}</strong></td></tr>`).join('')}</tbody></table></div>`:'<p class="fine">No structured shortage rows were returned.</p>'}`;fail(e);}};
$('publish-mock').onclick=async()=>{if(!confirm('Publish immutable test paper using approved questions? This creates a new version.'))return;
try{const r=await api(mockUrl()+'/publish','POST',{expected_revision:S.mock.revision});note(`Published immutable mock version ${r.version}. Integrity hashes are available under Versions → Technical details.`);await chooseMock(S.mock.id);}catch(e){fail(e);}};
}
function renderLive(){const live=S.mock.test_type==='live';const sch=S.mock.schedule;
$('view').innerHTML=`<section class="mock-panel"><h3>Live Test Schedule</h3>${live?'<p class="fine">Schedule starts, join closes and ends are server-enforced. Provide full ISO8601 timestamps with timezone (+05:30 or Z).</p>':'<p class="mock-warning">This is not a Live Mock. Create a Live Test to schedule.</p>'}
${sch?`<div class="mock-panel soft">Current Schedule: <strong>${esc(sch.status)}</strong><br>Starts: ${esc(sch.starts_at)}<br>Join closes: ${esc(sch.join_closes_at)}<br>Ends: ${esc(sch.ends_at)}<br>Revision: ${sch.revision}</div>`:''}
<form id="schedule-form" class="mock-form"><label>Start (ISO8601, timezone)<input name="starts_at" required placeholder="2027-01-15T10:00:00+05:30" value="${esc(isoField(sch?.starts_at))}"></label><label>Join Closes<input name="join_closes_at" required placeholder="2027-01-15T10:15:00+05:30" value="${esc(isoField(sch?.join_closes_at))}"></label><label>End<input name="ends_at" required placeholder="2027-01-15T12:00:00+05:30" value="${esc(isoField(sch?.ends_at))}"></label><label>Result Release (optional)<input name="result_releases_at" placeholder="2027-01-15T12:15:00+05:30" value="${esc(isoField(sch?.result_releases_at))}"></label><label class="check"><input type="checkbox" name="allow_late_join" ${sch?.allow_late_join??true?'checked':''}> Allow Late Join</label><button class="btn primary" type="submit" ${!live||!S.mock.active_version_id?'disabled':''}>${sch?.status==='scheduled'?'Reschedule':'Schedule'} Live Test</button></form>
${sch?.status==='scheduled'?'<button id="cancel-live" class="btn ghost mock-delete">Cancel Upcoming Live Test</button>':''}</section>`;
$('schedule-form').onsubmit=async e=>{e.preventDefault();try{const f=new FormData(e.target);const body={expected_revision:S.mock.revision,starts_at:f.get('starts_at'),join_closes_at:f.get('join_closes_at'),ends_at:f.get('ends_at'),result_releases_at:f.get('result_releases_at')||null,allow_late_join:e.target.elements.allow_late_join.checked};
const res=sch?.status==='scheduled';await api(mockUrl()+(res?'/reschedule':'/schedule'),res?'PUT':'POST',body);note('Live schedule saved in UTC and audited.');await chooseMock(S.mock.id);}catch(err){fail(err);}};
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
$('archive-mock').onclick=async()=>{if(!S.mock||!confirm('Archive this Mock? Existing frozen versions remain in history. Cancel live schedule first.'))return;
try{await api(mockUrl()+'/archive','POST',{expected_revision:S.mock.revision});note('Mock archived.');await chooseExam(S.exam.slug);}catch(e){fail(e);}};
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
