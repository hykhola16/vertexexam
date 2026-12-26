(()=>{
'use strict';
const $=id=>document.getElementById(id);
const fmtDateTime=value=>window.VertexDateTime.format(value);
const state={token:'',base:'',perms:new Set(),student:null,profile:null,tab:'overview',
  page:1,lastPage:1,loading:false,action:null,selected:null,sections:new Map(),overview:null,examByTab:{},savedViews:[]};
const tabs=[
 ['overview','Overview','users.read'],['exams','Exams','users.read'],
 ['mocks','Mock Tests','results.read'],['weakness','Weakness','learning.read'],
 ['coverage','Coverage Gap','learning.read'],['practice','Practice','learning.read'],
 ['recovery','Recovery','learning.read'],['billing','Subscription & Billing','billing.read'],
 ['gsm','GSM Eligibility','gsm.manage'],['security','Devices & Security','users.manage'],
 ['support','Support & Notes','support.read'],['privacy','Deletion & Privacy','users.privacy.review'],
 ['audit','Audit History','audit.read']
];
const labels={
 id:'ID',user_id:'Student ID',name:'Name',registered_at:'Registration Date',status:'Status',
 phone:'Mobile',email:'Email',contact_visibility:'Contact Access',locale:'Language',phone_verified:'Phone Verified',created_at:'Created At',
 exam_slug:'Exam',exam_name:'Exam Name',name_en:'Name (English)',name_hi:'Name (Hindi)',
 attempts:'Attempts',last_device_seen:'Last Activity',mock_attempts:'Mock Attempts',
 practice_sessions:'Practice Sessions',recovery_sessions:'Recovery Sessions',open_tickets:'Open Support Tickets',
 active_sessions:'Active Sessions',provider:'Access Provider',tier:'Access Tier',plan_name:'Plan',
 expires_at:'Expiry',starts_at:'Started',result_released:'Result Released',score_milli:'Score',
 total_score_milli:'Score (milli)',maximum_score_milli:'Maximum (milli)',
 accuracy_bps:'Accuracy (basis points)',correct_count:'Correct',wrong_count:'Wrong',submitted_at:'Submitted',
 date:'Date',mode:'Mode',phase:'Phase',question_count:'Questions',exam_id:'Exam ID',
 completed_at:'Completed',created_at:'Created',severity:'Severity',evidence_status:'Evidence Status',
 independent_questions:'Independent Questions',coverage_bps:'Coverage (basis points)',
 assessed_coverage_bps:'Assessed Coverage (basis points)',mastery_bps:'Mastery (basis points)',
 confidence_bps:'Confidence (basis points)',priority_bps:'Priority (basis points)',
 due_count:'Due Revisions',revision_no:'Revision',cycle:'Recovery Cycle',verified_at:'Verified At',
 address:'Address',address_completed:'Address Completed',address_verified:'Address Verified',
 eligible:'GSM Eligible',district:'District',block:'Block',village_group:'Village Group',
 review_status:'Review Status',requested_at:'Requested At',processed_at:'Processed At',
 read_at:'Read At',reason:'Reason',reviewed_at:'Reviewed At',event_type:'Security Event',
 events:'Events',author:'Added By',category:'Category',body:'Private Note',action:'Action',
 subject:'Subject',priority:'Priority',priority_bps:'Priority (basis points)',
 access:'Verified Access',login:'Login',trend:'Trend',admin_grant_active:'Admin Premium Grant',
 admin_grant_expires_at:'Admin Grant Expiry',granted_by:'Granted By',revoked_at:'Revoked At',
 revocation_reason:'Revocation Reason'
};
const mk=(tag,cls='',content='')=>{const el=document.createElement(tag);if(cls)el.className=cls;if(content!==undefined&&content!==null)el.textContent=String(content);return el};
function notify(message,type='info'){$('notice').className='notice'+(type==='error'?' error':type==='success'?' success':'');$('notice').textContent=String(message)}
function can(permission){return state.perms.has(permission)}
function masked(v){return v===true?'Yes':v===false?'No':v===null||v===undefined||v===''?'—':String(v)}
function fmt(key,value){
  if(value===null||value===undefined||value==='')return '—';
  if(typeof value==='boolean')return value?'Yes':'No';
  if(key.endsWith('_bps')&&typeof value==='number')return (value/100).toFixed(2)+'%';
  if(key.endsWith('_milli')&&typeof value==='number')return (value/1000).toFixed(3);
  if(key.endsWith('_paise')&&typeof value==='number')return '₹'+(value/100).toLocaleString('en-IN',{minimumFractionDigits:2});
  if((key.endsWith('_at')||key==='registered_at')&&/^\d{4}-\d\d-\d\d/.test(String(value))){
    return fmtDateTime(value);
  }
  return masked(value);
}
async function api(path,method='GET',payload){
  if(!state.token)throw Error('Admin session required.');
  const headers={Accept:'application/json',Authorization:'Bearer '+state.token};
  if(payload!==undefined)headers['Content-Type']='application/json';
  const response=await fetch(state.base+'/api/v1/'+path,{method,headers,credentials:'omit',
    body:payload===undefined?undefined:JSON.stringify(payload)});
  let obj;try{obj=await response.json()}catch{throw Error('Unexpected response (HTTP '+response.status+').')}
  if(!response.ok||obj.ok===false){
    const detail=obj.errors?Object.values(obj.errors).flat().join(' · '):obj.message||obj.error;
    throw Error(detail||'Request failed (HTTP '+response.status+').');
  }
  return obj.data??obj;
}
function renderInfo(target,obj,title){
  const heading=mk('h3','subheading',title);target.append(heading);
  if(!obj||typeof obj!=='object'){target.append(mk('p','muted','No data available.'));return}
  const grid=mk('div','cards');
  for(const [k,v] of Object.entries(obj)){
    if(v!==null&&typeof v==='object')continue;
    const cell=mk('div','info-card');cell.append(mk('small','',labels[k]||k.replaceAll('_',' ')),mk('strong','',fmt(k,v)));grid.append(cell);
  }
  if(grid.children.length)target.append(grid);
}
function records(target,data,title,limit=40){
  target.append(mk('h3','subheading',title));
  if(!Array.isArray(data)||!data.length){target.append(mk('p','muted','No matching records.'));return}
  const shown=data.slice(0,limit);
  for(const [index,item] of shown.entries()){
    if(typeof item!=='object'||item===null)continue;
    const card=mk('article','record'),header=mk('div','record-header',title+' · '+(index+1)),grid=mk('div','record-grid');
    card.append(header);
    for(const [k,v] of Object.entries(item)){
      if(v!==null&&typeof v==='object')continue;
      const cell=mk('div');cell.append(mk('small','',labels[k]||k.replaceAll('_',' ')),mk('span','',fmt(k,v)));grid.append(cell);
    }card.append(grid);target.append(card);
  }
}
function help(target,message){target.append(mk('p','notice-inline',message))}
function addButton(target,label,callback,variant='ghost'){
  const b=mk('button',variant,label);b.type='button';b.addEventListener('click',callback);target.append(b);return b;
}
function formInput(form,label,name,options={}){
  const field=mk('label','field',label),input=document.createElement(options.select?'select':options.area?'textarea':'input');
  input.name=name;
  if(options.select)for(const [v,text] of options.select){const option=new Option(text,v);input.append(option)}
  if(!options.area&&!options.select)input.type=options.type||'text';
  if(options.required)input.required=true;
  if(options.minlength)input.minLength=options.minlength;
  if(options.maxlength)input.maxLength=options.maxlength;
  if(options.placeholder)input.placeholder=options.placeholder;
  field.append(input);
  if(options.hint)field.append(mk('small','',options.hint));
  form.append(field);return input;
}
function actionDialog({title,description,confirmLabel='Confirm',extra=null,onConfirm}){
  const dlg=$('action-dialog'),f=$('action-form');
  $('action-heading').textContent=title;$('action-description').textContent=description;
  $('action-reason').value='';$('action-extra').replaceChildren();$('confirm-action').textContent=confirmLabel;
  if(extra)extra($('action-extra'));
  state.action=onConfirm;
  if(typeof dlg.showModal==='function')dlg.showModal();else notify('Browser does not support secure confirmation dialog.','error');
}
$('cancel-action').addEventListener('click',()=>{$('action-dialog').close();state.action=null});
$('action-form').addEventListener('submit',async e=>{
  e.preventDefault();const reason=$('action-reason').value.trim();
  if(reason.length<8){notify('Action reason कम से कम 8 characters लिखें।','error');return}
  const fn=state.action;if(!fn)return;
  $('confirm-action').disabled=true;
  try{await fn(reason);$('action-dialog').close();state.action=null;notify('Action recorded successfully.','success')}
  catch(err){notify(err.message,'error')}finally{$('confirm-action').disabled=false}
});
function filters(){const obj=Object.fromEntries(new FormData($('filter-form')));Object.keys(obj).forEach(k=>{if(!obj[k])delete obj[k]});return obj}
async function metrics(){
  const m=await api('admin/student-management/dashboard');state.overview=m;
  const spec=[['total','Total Students'],['active','Active'],['verified_paid_premium','Verified Paid Premium'],
    ['expiring_paid_7d','Paid Expiring 7 Days'],['gsm_address_pending','GSM Pending'],
    ['suspended','Suspended'],['deletion_pending','Deletion Requests'],['new_7d','New in 7 Days']];
  const root=$('metrics');root.replaceChildren();
  for(const [key,title] of spec){
    const c=mk('button','metric');c.type='button';
    c.append(mk('small','',title),mk('strong','',Number(m[key]??0).toLocaleString('en-IN')),mk('span','','Verified database aggregate'));
    c.addEventListener('click',()=>{
      const f=$('filter-form');
      if(key==='suspended')f.elements.namedItem('status').value='suspended';
      else if(key==='verified_paid_premium')f.elements.namedItem('plan').value='paid_premium';
      else if(key==='gsm_address_pending')f.elements.namedItem('gsm').value='pending';
      else if(key==='deletion_pending'&&can('users.privacy.review')){openDeletionQueue();return}
      else if(key==='new_7d'){const d=new Date(Date.now()-7*86400000+330*60000);f.elements.namedItem('from').value=d.toISOString().slice(0,10)}
      else {f.reset()}
      state.page=1;directory().catch(err=>notify(err.message,'error'));
    });root.append(c);
  }
}
async function loadExamChoices(){
  try{const out=await api('admin/student-management/exams');
    const list=$('exam-filter');list.replaceChildren(new Option('All Exams',''));
    for(const exam of out)list.append(new Option(exam.name_hi||exam.name_en,exam.slug));
  }catch{/* Exams dropdown remains optional if catalog unavailable. */}
}

async function loadDistrictChoices(){
  const districts=await api('admin/student-management/districts');
  const list=$('district-filter');list.replaceChildren(new Option('All Haryana Districts',''));
  for(const item of districts)list.append(new Option(item.name,String(item.id)));
}
async function loadSavedViews(){
  state.savedViews=await api('admin/student-management/saved-views');
  const pick=$('saved-view');const selected=pick.value;
  pick.replaceChildren(new Option('Select Saved View',''));
  for(const row of state.savedViews)pick.append(new Option(row.name,String(row.id)));
  if(selected&&state.savedViews.some(v=>String(v.id)===selected))pick.value=selected;
}
function selectedSavedView(){
  return state.savedViews.find(x=>String(x.id)===$('saved-view').value);
}
$('load-view').onclick=()=>{
  const view=selectedSavedView();
  if(!view){notify('पहले Saved View चुनें।','error');return}
  let params;try{params=typeof view.filters_json==='string'?JSON.parse(view.filters_json):view.filters_json}
  catch{notify('Saved View data invalid है; इसे delete करके दोबारा save करें।','error');return}
  const f=$('filter-form');f.reset();
  for(const [key,value] of Object.entries(params||{})){
    const control=f.elements.namedItem(key);
    if(control&&value!==null&&value!==undefined)control.value=String(value);
  }
  $('view-name').value=view.name;
  state.page=1;directory().catch(e=>notify(e.message,'error'));
  notify('Saved View applied: '+view.name,'success');
};
$('save-view').onclick=async()=>{
  const name=$('view-name').value.trim();
  if(name.length<2){notify('Saved View का नाम कम से कम 2 characters लिखें।','error');return}
  const existing=state.savedViews.find(v=>v.name===name);
  if(existing&&!confirm('यह View पहले से मौजूद है। Filters बदलकर overwrite करें?'))return;
  const btn=$('save-view');btn.disabled=true;
  try{
    await api('admin/student-management/saved-views','POST',{name,filters:filters()});
    await loadSavedViews();
    const row=state.savedViews.find(v=>v.name===name);if(row)$('saved-view').value=String(row.id);
    notify('Saved Filters केवल इस Admin account के लिए save हुए।','success');
  }catch(e){notify(e.message,'error')}finally{btn.disabled=false}
};
$('delete-view').onclick=async()=>{
  const row=selectedSavedView();
  if(!row){notify('किस Saved View को हटाना है, चुनें।','error');return}
  if(!confirm('Delete saved filter view "'+row.name+'"? Student records नहीं बदलेंगे।'))return;
  const btn=$('delete-view');btn.disabled=true;
  try{
    await api('admin/student-management/saved-views/'+row.id,'DELETE',{});
    await loadSavedViews();$('view-name').value='';
    notify('Saved View deleted. Student data unchanged.','success');
  }catch(e){notify(e.message,'error')}finally{btn.disabled=false}
};
async function directory(){
  if(state.loading)return;state.loading=true;
  $('directory-loading').textContent='Loading students…';
  try{
    const params=new URLSearchParams({...filters(),page:String(state.page),per_page:'25'});
    const page=await api('admin/student-management/directory?'+params.toString());
    const root=$('students');root.replaceChildren();state.lastPage=Number(page.last_page||1);
    $('total').textContent=Number(page.total||0).toLocaleString('en-IN')+' students';
    $('page-number').textContent='Page '+(page.current_page||state.page)+' / '+state.lastPage;
    $('prev').disabled=state.page<=1;$('next').disabled=state.page>=state.lastPage;
    const rows=page.data||[];
    if(!rows.length)root.append(mk('p','muted','No students found. Try another filter.'));
    for(const st of rows){
      const b=mk('button','student-row');b.type='button';b.setAttribute('aria-current',String(state.student===st.id));
      const text=mk('span');text.append(
        mk('strong','',st.name+' · #'+st.id),
        mk('small','', 'Mobile: '+masked(st.phone)+' · Email: '+masked(st.email)),
        mk('small','',fmt('registered_at',st.registered_at))
      );
      b.append(text,mk('em','',st.status));b.onclick=()=>openStudent(st.id);
      root.append(b);
    }
  }finally{$('directory-loading').textContent='';state.loading=false}
}
async function openStudent(id){
  try{
    state.student=Number(id);state.tab='overview';state.sections.clear();state.examByTab={};
    state.profile=await api('admin/students/'+id+'/360');
    $('empty-student').hidden=true;$('student-profile').hidden=false;
    $('student-name').textContent=state.profile.student.name;
    $('student-subtitle').textContent='#'+id+' · Mobile: '+masked(state.profile.student.phone)+
      ' · Email: '+masked(state.profile.student.email);
    const badges=$('profile-badges');badges.replaceChildren();
    for(const [text,warning] of [[state.profile.student.status,state.profile.student.status!=='active'],
       [state.profile.access.tier+' · '+(state.profile.access.provider||'no provider'),false],
       [state.profile.primary_exam?.name_hi||state.profile.primary_exam?.name_en||'No exam',false]]){
      badges.append(mk('span','badge'+(warning?' warn':''),text));
    }
    const nav=$('profile-tabs');nav.replaceChildren();
    for(const [key,name,perm] of tabs){
      if(!can(perm))continue;
      const b=mk('button','',name);b.type='button';b.dataset.section=key;
      b.addEventListener('click',()=>selectSection(key));
      nav.append(b);
    }
    await selectSection('overview');
    document.querySelectorAll('.student-row').forEach(el=>el.setAttribute('aria-current',
      String(el.textContent.includes('#'+id+' '))));
    if(innerWidth<860)$('details').scrollIntoView({block:'start',behavior:'smooth'});
  }catch(err){notify(err.message,'error')}
}
async function selectSection(key){
  if(!state.profile)return;
  state.tab=key;
  $('profile-tabs').querySelectorAll('button').forEach(x=>x.setAttribute('aria-selected',String(x.dataset.section===key)));
  const box=$('profile-content');box.replaceChildren();
  box.append(mk('h2','pane-title',(tabs.find(t=>t[0]===key)||[])[1]||key));
  if(key==='overview'){renderOverview(box);return}
  const needed=tabs.find(t=>t[0]===key)?.[2];
  if(needed&&!can(needed)){box.append(mk('p','locked','Your role cannot view this sensitive section.'));return}
  box.append(mk('p','muted','Loading '+key+'…'));
  try{
    const exam=['weakness','coverage'].includes(key)?(state.examByTab[key]||''):'';
    const cacheKey=key+'::'+exam;
    if(!state.sections.has(cacheKey))state.sections.set(cacheKey,await api('admin/students/'+state.student+'/360/'+key+(exam?'?exam='+encodeURIComponent(exam):'')));
    if(state.tab!==key)return;
    box.replaceChildren();box.append(mk('h2','pane-title',(tabs.find(t=>t[0]===key)||[])[1]||key));
    renderSection(box,key,state.sections.get(cacheKey));
  }catch(e){box.replaceChildren();box.append(mk('p','locked',e.message))}
}
function renderOverview(root){
  const p=state.profile;
  renderInfo(root,p.student,p.student.contact_visibility==='full'?
    'Basic Account — Full Mobile & Email (authorized Admin)' : 'Basic Account — Masked Contact Details');
  renderInfo(root,p.access,'Verified Entitlement');
  if(p.primary_exam)renderInfo(root,p.primary_exam,'Primary Exam');
  renderInfo(root,p.gsm,'GSM Address & Eligibility');
  renderInfo(root,p.activity,'Learning & Support Summary');
  help(root,'Paid and GSM access remain provider-controlled. A separate, time-bound Admin Premium Grant can be issued or revoked here without changing payment records.');
  if(can('users.manage')) {
    const actions=mk('div','actions');root.append(mk('h3','subheading','Protected Account Actions'),actions);
    if(['active','suspended'].includes(p.student.status)){
      const next=p.student.status==='active'?'suspended':'active';
      addButton(actions,next==='suspended'?'Suspend Student':'Reactivate Student',()=>{
        actionDialog({title:next==='suspended'?'Suspend Student':'Reactivate Student',
          description:'Account #'+state.student+' · '+(next==='suspended'?'Existing sessions and tokens will be revoked.':'Account access will be restored.'),
          confirmLabel:next==='suspended'?'Suspend Account':'Reactivate',
          onConfirm:async reason=>{
            await api('admin/students/'+state.student+'/status','PATCH',{status:next,reason});
            state.profile=await api('admin/students/'+state.student+'/360');renderOverviewFresh();await directory();
          }});
      },'danger');
    }
    addButton(actions,'Revoke All Sessions',()=>{
      actionDialog({title:'Revoke All Sessions',
        description:'All device sessions and login tokens for Student #'+state.student+' will be invalidated.',
        confirmLabel:'Revoke Sessions',
        onConfirm:async reason=>{
          await api('admin/students/'+state.student+'/revoke-sessions','POST',{reason});
          state.profile=await api('admin/students/'+state.student+'/360');
          state.sections.delete('security');renderOverviewFresh();
        }});
    },'ghost');
  }
  if(can('users.premium.manage')){
    const actions=root.querySelector('.actions')||mk('div','actions');
    if(!actions.parentNode)root.append(mk('h3','subheading','Premium Access Actions'),actions);
    if(p.student.status==='active'&&p.access.tier==='free'){
      addButton(actions,'Make Premium',()=>{
        actionDialog({title:'Grant Premium Access',
          description:'Student #'+state.student+' will receive complimentary Premium access. No payment record will be created.',
          confirmLabel:'Make Premium',
          extra:extra=>{
            const label=mk('label','field','Premium Duration');
            const select=document.createElement('select');select.id='premium-duration';
            for(const [days,name] of [[30,'30 Days'],[90,'90 Days'],[180,'180 Days'],[365,'1 Year']])select.append(new Option(name,String(days)));
            label.append(select,mk('small','','Expiry is automatic. A mandatory audit reason is required below.'));extra.append(label);
          },
          onConfirm:async reason=>{
            await api('admin/students/'+state.student+'/premium-grant','POST',{
              duration_days:Number($('premium-duration').value),reason
            });
            await refreshStudentAfterPremiumChange();
          }});
      },'primary');
    }
    if(p.access.admin_grant_active){
      addButton(actions,'Revoke Admin Premium',()=>{
        actionDialog({title:'Revoke Admin Premium Grant',
          description:'Only the manual Admin grant will be revoked. Paid or GSM Premium access, if present, remains active.',
          confirmLabel:'Revoke Admin Grant',
          onConfirm:async reason=>{
            await api('admin/students/'+state.student+'/premium-revoke','POST',{reason});
            await refreshStudentAfterPremiumChange();
          }});
      },'danger');
    }
  }
}
async function refreshStudentAfterPremiumChange(){
  state.profile=await api('admin/students/'+state.student+'/360');
  state.sections.delete('billing');renderOverviewFresh();await metrics();await directory();
}
function renderOverviewFresh(){const id=state.student;if(!id)return;const s=state.profile.student;
  $('profile-badges').replaceChildren(mk('span','badge',s.status),mk('span','badge',state.profile.access.tier));
  selectSection('overview');
}
function renderSection(root,key,data){
  if(['weakness','coverage'].includes(key)){
    const runs=key==='weakness'?data.latest_exam_runs:data.exam_coverage;
    if(Array.isArray(runs)&&runs.length){
      const f=mk('label','field','Exam-wise Report');const select=document.createElement('select');
      for(const run of runs)select.append(new Option((run.name_en||run.exam_slug)+' · '+run.exam_slug,run.exam_slug));
      if(data.selected_exam)select.value=data.selected_exam;
      select.addEventListener('change',()=>{state.examByTab[key]=select.value;selectSection(key)});
      f.append(select,mk('small','','Weakness और Coverage Gap अलग evidence-based reports हैं।'));
      root.append(f);
    }
  }
  if(data.note)help(root,data.note);
  if(key==='exams'){
    records(root,data.preferences,'Selected Exams');
    records(root,data.recent_attempts,'Exam-wise Attempt Totals');
  }else if(key==='mocks'){
    records(root,data.attempts,'Mock & Live Test Attempts');
  }else if(key==='weakness'){
    records(root,data.latest_exam_runs,'Latest Evidence Runs by Exam');
    records(root,data.priority_concepts,'Priority Weak Concepts (most recent run)');
  }else if(key==='coverage'){
    records(root,data.exam_coverage,'Syllabus Evidence Coverage by Exam');
    records(root,data.concept_gaps_first_100,'Unassessed / Insufficient Evidence Concepts (first 100)');
    help(root,'Coverage gap is not a low-accuracy or weak-performance label. It means insufficient independent evidence or no assessment.');
  }else if(key==='practice'){
    records(root,data.sessions,'Practice Sessions');
  }else if(key==='recovery'){
    renderInfo(root,{due_count:data.due_count},'Revision Due');
    records(root,data.concept_states,'Concept Recovery States');
    records(root,data.sessions,'Recovery Sessions');
  }else if(key==='billing'){
    records(root,data.purchases,'Verified Provider Purchase Records');
    records(root,data.orders,'Website Orders (masked)');
  }else if(key==='gsm'){
    renderInfo(root,{eligible:data.eligible},'Current GSM Eligibility');
    if(data.address)renderInfo(root,data.address,'Registered Address');
    if(data.coverage)renderInfo(root,data.coverage,'Funded Village Coverage');
    records(root,data.pending_changes,'Address Change Requests');
  }else if(key==='security'){
    records(root,data.sessions,'Recorded Device Sessions');
    records(root,data.security_event_counts,'Security Event Summary');
    help(root,'Passwords, tokens, OTPs and IP details are not exposed.');
  }else if(key==='support'){
    records(root,data.tickets,'Support Tickets');
    records(root,data.notifications,'Student Inbox Notices');
    if(data.private_notes)records(root,data.private_notes,'Private Admin Notes');
    renderSupportActions(root);
  }else if(key==='privacy'){
    records(root,data.consents,'Consent Evidence');
    records(root,data.deletion_requests,'Deletion Requests and Non-destructive Reviews');
    renderPrivacyActions(root,data.deletion_requests);
  }else if(key==='audit'){
    records(root,data.events,'Student-related Admin Audit Events');
  }
}
function renderSupportActions(root){
  if(can('users.notes.manage')){
    const f=mk('form','inline-form');f.append(mk('h3','','Add Private Note'));
    formInput(f,'Note Category','category',{select:[
      ['support','Support'],['billing','Billing'],['security','Security'],['gsm','GSM'],
      ['technical','Technical Issue'],['privacy','Privacy']
    ],required:true});
    formInput(f,'Internal Staff Note','body',{area:true,minlength:8,maxlength:2000,required:true,
      hint:'Only authorized support staff can view this note. It does not send a student notification.'});
    const save=mk('button','primary','Save Private Note');save.type='submit';f.append(save);
    f.addEventListener('submit',async e=>{
      e.preventDefault();const data=Object.fromEntries(new FormData(f));
      if(data.body.trim().length<8){notify('Minimum 8 characters required.','error');return}
      save.disabled=true;
      try{
        await api('admin/students/'+state.student+'/private-notes','POST',data);
        state.sections.delete('support');await selectSection('support');notify('Private note saved with audit trail.','success');
      }catch(err){notify(err.message,'error')}finally{save.disabled=false}
    });root.append(f);
  }
  if(can('support.manage')){
    const f=mk('form','inline-form');f.append(mk('h3','','Create Linked Support Ticket'));
    formInput(f,'Subject','subject',{required:true,minlength:4,maxlength:200});
    formInput(f,'Priority','priority',{select:[['normal','Normal'],['low','Low'],['high','High']]});
    formInput(f,'Description','description',{area:true,required:true,minlength:10,maxlength:10000});
    const save=mk('button','primary','Create Support Ticket');save.type='submit';f.append(save);
    f.addEventListener('submit',async e=>{
      e.preventDefault();const data=Object.fromEntries(new FormData(f));data.user_id=state.student;
      save.disabled=true;
      try{await api('admin/support/tickets','POST',data);state.sections.delete('support');
        await selectSection('support');notify('Support ticket created for selected student.','success')}
      catch(err){notify(err.message,'error')}finally{save.disabled=false}
    });root.append(f);
  }
}
function renderPrivacyActions(root,deletions){
  if(!can('users.privacy.review'))return;
  root.append(mk('h3','subheading','Review Pending Deletion Request'));
  for(const record of deletions||[]){
    if(record.status!=='pending')continue;
    addButton(root,'Review Request #'+record.id,()=>{
      actionDialog({title:'Deletion Review — Request #'+record.id,
        description:'This records a non-destructive review only. No user data is deleted or status changed.',
        confirmLabel:'Save Review',
        extra:extra=>{
          const label=mk('label','field','Review Status');
          const sel=document.createElement('select');sel.id='review-result';
          for(const [v,n] of [['needs_attention','Needs Attention'],['verified_for_processing','Verified for Separate Processing']])sel.append(new Option(n,v));
          label.append(sel);extra.append(label);
        },
        onConfirm:async reason=>{
          await api('admin/student-management/deletions/'+record.id+'/review','POST',{
            reason,review_status:$('review-result').value
          });
          state.sections.delete('privacy');await selectSection('privacy');
        }
      });
    },'ghost');
  }
}
async function openDeletionQueue(){
  if(!can('users.privacy.review'))return;
  $('empty-student').hidden=true;$('student-profile').hidden=true;
  const container=$('empty-student');container.hidden=false;container.replaceChildren();
  container.append(mk('h2','pane-title','Account Deletion Review Desk'));
  help(container,'Pending requests can be reviewed; actual deletion requires a separate retention and financial-compliance process.');
  try{
    const data=await api('admin/student-management/deletions?status=pending');
    for(const r of data.data||[]){
      const card=mk('div','record');card.append(mk('strong','',r.name+' · Request #'+r.id),
        mk('p','muted','Requested: '+fmt('requested_at',r.requested_at)+' · Review: '+(r.review_status||'Pending')));
      addButton(card,'Open Student Profile',()=>openStudent(r.user_id));container.append(card);
    }
  }catch(err){notify(err.message,'error')}
}
$('filter-form').addEventListener('submit',e=>{e.preventDefault();state.page=1;directory().catch(x=>notify(x.message,'error'))});
$('clear-filter').onclick=()=>{$('filter-form').reset();state.page=1;directory().catch(x=>notify(x.message,'error'))};
$('prev').onclick=()=>{if(state.page>1){state.page--;directory().catch(x=>notify(x.message,'error'))}};
$('next').onclick=()=>{if(state.page<state.lastPage){state.page++;directory().catch(x=>notify(x.message,'error'))}};
$('reload').onclick=async()=>{try{await metrics();await directory();if(state.student)await openStudent(state.student);
  notify('Student management refreshed.','success')}catch(e){notify(e.message,'error')}};
$('export').onclick=()=>{
  if(!can('users.export')){notify('Masked export requires users.export permission.','error');return}
  actionDialog({title:'Export Masked Student Directory',description:'Up to 1,000 matching students. Phone numbers remain masked. Export is audited.',
    confirmLabel:'Export Masked CSV',
    onConfirm:async reason=>{
      const r=await fetch(state.base+'/api/v1/admin/student-management/export',{
        method:'POST',headers:{Authorization:'Bearer '+state.token,'Content-Type':'application/json',Accept:'text/csv'},
        credentials:'omit',body:JSON.stringify({...filters(),reason})});
      if(!r.ok)throw Error('Export failed (HTTP '+r.status+').');
      const blob=await r.blob();const url=URL.createObjectURL(blob);
      const a=document.createElement('a');a.href=url;a.download='vertexexam-students-masked.csv';a.click();
      setTimeout(()=>URL.revokeObjectURL(url),30000);
    }});
};
window.addEventListener('message',async event=>{
  if(event.source!==window.parent||event.origin!==location.origin)return;
  const data=event.data;
  if(!data||data.type!=='vertex-admin-session-v1'||typeof data.token!=='string'||data.token.length<10)return;
  try{
    const url=new URL(String(data.base));
    const local=url.protocol==='http:'&&['localhost','127.0.0.1',location.hostname].includes(url.hostname);
    if(url.protocol!=='https:'&&!local)throw Error('HTTPS or trusted localhost required.');
    state.token=data.token;state.base=url.href.replace(/\/+$/,'');
    const me=await api('admin/me');state.perms=new Set(me.permissions||[]);
    if(!can('users.read'))throw Error('Student Management requires users.read permission.');
    $('app').hidden=false;await Promise.all([metrics(),loadExamChoices(),loadDistrictChoices(),loadSavedViews()]);await directory();
    $('export').hidden=!can('users.export');notify('Student Directory ready. Permissions enforced per section.');
  }catch(err){notify(err.message,'error')}
});
})();
