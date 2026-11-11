/* Part 10: real API-connected dev player. Native Compose screens are in Part 14. */
(()=>{'use strict';
const $=s=>document.querySelector(s),$$=s=>[...document.querySelectorAll(s)];
const s={base:'',token:'',mode:'topic',exam:'',sessionId:null,pos:1,questions:0,
  question:null,palette:[],busy:false,done:false,anchor:0,remaining:0,localExpired:false,
  generation:0,blobUrls:[]};
function note(msg,bad=false){const el=$('#notice');el.textContent=String(msg);el.classList.toggle('error',bad);el.classList.toggle('success',!bad&&s.token!=='');}
function uuid(){if(globalThis.crypto?.randomUUID)return globalThis.crypto.randomUUID();
  const n=new Uint8Array(16);if(!globalThis.crypto?.getRandomValues)throw Error('Secure randomness required');
  crypto.getRandomValues(n);n[6]=(n[6]&15)|64;n[8]=(n[8]&63)|128;
  const h=[...n].map(v=>v.toString(16).padStart(2,'0')).join('');
  return h.slice(0,8)+'-'+h.slice(8,12)+'-'+h.slice(12,16)+'-'+h.slice(16,20)+'-'+h.slice(20);}
function errText(x){return x.errors?Object.values(x.errors).flat().join('; '):(x.error||x.message||'Unknown error');}
async function api(path,method='GET',body){const h={Accept:'application/json'};
  if(s.token)h.Authorization='Bearer '+s.token;
  if(body!==undefined)h['Content-Type']='application/json';
  const res=await fetch(s.base+'/api/v1/'+path,{method,headers:h,credentials:'omit',
    body:body===undefined?undefined:JSON.stringify(body)});
  let x;try{x=await res.json();}catch{throw Error('HTTP '+res.status+': Non-JSON backend response');}
  if(!res.ok||x.ok===false){const e=new Error(errText(x));e.http=res.status;e.payload=x;throw e;}
  return x.data;
}
function setBusy(v){s.busy=v;for(const b of ['#save','#clear','#prev','#submit'])$(b).disabled=v||s.done||s.localExpired;
  $$('#palette button').forEach(b=>b.disabled=v||s.done||s.localExpired);
}
function syncClock(server,deadline){const r=Date.parse(deadline)-Date.parse(server);if(!Number.isFinite(r))throw Error('Invalid server clock');
  s.remaining=Math.max(0,r);s.anchor=performance.now();s.localExpired=s.remaining<=0;tick();}
function tick(){if(!s.sessionId||s.done)return;const ms=Math.max(0,s.remaining-(performance.now()-s.anchor));
  const t=Math.ceil(ms/1000),m=Math.floor(t/60),sec=t%60;
  $('#deadline').textContent='Remaining '+String(m).padStart(2,'0')+':'+String(sec).padStart(2,'0');
  if(ms===0&&!s.localExpired){s.localExpired=true;setBusy(s.busy);$('#save-state').textContent='Deadline reached — check server submission status';}}
setInterval(tick,1000);
function configMode(mode){s.mode=mode;$$('.mode-card').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.mode===mode)));
  $('#subject-wrap').hidden=!['subject','topic'].includes(mode);
  $('#topic-wrap').hidden=mode!=='topic';
  $('#mode-label').textContent=({weakness:'Weakness Practice',coverage_gap:'Coverage Gap Practice',subject:'Subject-wise Practice',topic:'Topic-wise Practice',smart_mixed:'Smart Mixed Practice'})[mode];}
$$('.mode-card').forEach(b=>b.addEventListener('click',()=>configMode(b.dataset.mode)));
function opts(select,rows,placeholder){select.replaceChildren();const first=document.createElement('option');
  first.value='';first.textContent=placeholder;select.append(first);
  for(const row of rows){const o=document.createElement('option');o.value=String(row.id);o.textContent=row.name_hi||row.name_en||String(row.id);select.append(o);}}
let syllabus={subjects:[],topics:[]};
function refreshTopics(){const sub=Number($('#subject').value);opts($('#topic'),(syllabus.topics||[]).filter(x=>x.subject_id===sub),'Select topic');}
$('#subject').addEventListener('change',refreshTopics);
async function loadModes(){s.exam=$('#exam').value.trim();if(!/^[a-z0-9-]+$/.test(s.exam))throw Error('Exam slug invalid');
  const m=await api('exams/'+encodeURIComponent(s.exam)+'/practice/modes');
  syllabus=m;opts($('#subject'),m.subjects,'Select subject');refreshTopics();
  $('#weakness-status').textContent='Weakness evidence: '+m.weakness_status+
    '. Weakness, Coverage and Mixed modes require a current published analysis.';
  $('#rule-label').textContent='Max '+m.max_questions+' questions';
  note('Published exam syllabus and five practice modes loaded.');}
$('#auth').addEventListener('submit',async e=>{e.preventDefault();try{
  const f=e.target,base=f.backend.value.replace(/\/+$/,'');const u=new URL(base);
  if(u.protocol!=='https:'&&!(u.protocol==='http:'&&['localhost','127.0.0.1'].includes(u.hostname)))throw Error('HTTPS required');
  s.base=base;const login=await api('auth/login/password','POST',{
    identifier:f.identifier.value.trim(),password:f.password.value,device_name:'vertex-practice-dev'});
  if(!login.access_token)throw Error('Access token missing');s.token=login.access_token;f.password.value='';
  $('#auth-panel').hidden=true;$('#workspace').hidden=false;
  note('Student authenticated. Load the published exam syllabus.');
}catch(x){s.token='';note(x.message,true);}});
$('#signout').addEventListener('click',async()=>{try{await api('auth/logout','POST',{});}catch{}
  s.token='';s.sessionId=null;s.done=false;$('#auth-panel').hidden=false;$('#workspace').hidden=true;
  $('#player').hidden=true;$('#result-panel').hidden=true;note('Signed out.');});
$('#load-modes').addEventListener('click',()=>loadModes().catch(e=>note(e.message,true)));
function palette(){const area=$('#palette');area.replaceChildren();for(const p of s.palette){
  const b=document.createElement('button');b.type='button';b.dataset.state=p.state;
  b.textContent=p.position;b.title=p.state+(p.marked_for_review?' · review':'');
  if(p.position===s.pos)b.classList.add('active');b.disabled=s.busy||s.done||s.localExpired;
  b.addEventListener('click',()=>show(p.position));area.append(b);}}
function updateCounts(d){s.palette=d.palette||[];palette();$('#counter').replaceChildren();
  for(const [label,val] of Object.entries(d.counts||{})){const x=document.createElement('div');x.textContent=label+': '+val;$('#counter').append(x);}
  syncClock(d.server_now,d.deadline_at);s.done=d.status!=='active';setBusy(false);}
async function state(){const data=await api('student/practice/sessions/'+s.sessionId);updateCounts(data);return data;}
function clearBlobs(){s.generation++;for(const url of s.blobUrls)URL.revokeObjectURL(url);s.blobUrls=[];}
async function loadMedia(img,id,position,generation){try{const response=await fetch(
  s.base+'/api/v1/student/practice/sessions/'+s.sessionId+'/questions/'+position+'/media/'+id,
  {headers:{Authorization:'Bearer '+s.token},credentials:'omit'});if(!response.ok)throw Error('Media HTTP '+response.status);
  const blob=await response.blob();if(generation!==s.generation)return;
  const url=URL.createObjectURL(blob);s.blobUrls.push(url);img.src=url;}
  catch(e){if(generation===s.generation){const span=document.createElement('span');span.textContent='Image unavailable';img.replaceWith(span);}}}
function mediaNode(id,position,generation){const img=document.createElement('img');img.alt='Question illustration';
  img.style.cssText='max-width:100%;height:auto;border-radius:10px;display:block;margin:8px 0';
  loadMedia(img,id,position,generation);return img;}
async function show(position){if(s.busy||s.done||s.localExpired)return;
  setBusy(true);clearBlobs();const generation=s.generation;
  try{const q=await api('student/practice/sessions/'+s.sessionId+'/questions/'+position);
    if(generation!==s.generation)return;
    s.pos=position;s.question=q;$('#player-title').textContent='Question '+position+' / '+s.questions;
    $('#question-num').textContent='Subject #'+q.subject_id+' · Concept #'+q.concept_id+' · '+q.difficulty;
    $('#progress').style.width=(position/s.questions*100)+'%';
    $('#stem').textContent=q.stem_hi||q.stem_en||'[No question text]';
    for(const m of q.media||[])if(m.media_asset_id)$('#stem').append(mediaNode(m.media_asset_id,position,generation));
    const options=$('#options');options.replaceChildren();
    const item=s.palette.find(x=>x.position===position);
    for(const option of q.options){const label=document.createElement('label');label.className='option';
      const input=document.createElement('input');input.type='radio';input.name='answer';input.value=option.label;
      input.checked=item?.selected_label===option.label;const letter=document.createElement('span');
      letter.className='letter';letter.textContent=option.label+'.';const text=document.createElement('span');
      text.textContent=option.text_hi||option.text_en||'';
      label.append(input,letter,text);if(option.media_asset_id)label.append(mediaNode(option.media_asset_id,position,generation));
      options.append(label);}
    $('#marked').checked=Boolean(item?.marked_for_review);
    $('#save-state').textContent='Select an answer; Save & Next confirms it on server.';
    await state();
  }catch(e){note(e.message,true);}finally{setBusy(false);}}
$('#start').addEventListener('submit',async e=>{e.preventDefault();try{
  const body={mode:s.mode,question_count:Number($('#quantity').value),difficulty:$('#difficulty').value};
  if(['topic','subject'].includes(s.mode))body.subject_id=Number($('#subject').value)||null;
  if(s.mode==='topic')body.topic_id=Number($('#topic').value)||null;
  const res=await api('exams/'+encodeURIComponent(s.exam)+'/practice/sessions','POST',body);
  s.sessionId=res.session.id;s.questions=res.session.question_count;s.done=false;s.localExpired=false;
  $('#player').hidden=false;$('#result-panel').hidden=true;updateCounts(res.session);
  if(!s.done)await show(res.session.last_position||1);
  note(res.resumed?'Your existing frozen session resumed.':'New frozen practice session started.');
}catch(x){note(x.payload?.shortage?JSON.stringify(x.payload.shortage):x.message,true);}});
async function save(next=true){if(!s.sessionId||s.done||s.localExpired)return;
  const item=s.palette.find(x=>x.position===s.pos)||{};
  const selected=$('input[name=answer]:checked')?.value??null;
  const data={idempotency_key:uuid(),client_sequence:Number(item.client_sequence||0)+1,
    expected_revision:Number(item.revision||0),selected_label:selected,
    marked_for_review:$('#marked').checked};
  setBusy(true);$('#save-state').textContent='Saving…';
  try{await api('student/practice/sessions/'+s.sessionId+'/responses/'+s.pos,'PUT',data);
    $('#save-state').textContent='Saved on server';await state();
    if(next&&s.pos<s.questions)await show(s.pos+1);
  }catch(e){if(e.http===409&&e.payload?.current){
      $('#save-state').textContent='Conflict: current server response restored. Please select again.';
      await state();await show(s.pos);
    }else{$('#save-state').textContent='Save failed — '+e.message;note(e.message,true);}
  }finally{setBusy(false);}}
$('#save').addEventListener('click',()=>save(true));
$('#prev').addEventListener('click',()=>show(Math.max(1,s.pos-1)));
$('#clear').addEventListener('click',()=>{for(const i of $$('input[name=answer]'))i.checked=false;
  $('#save-state').textContent='Clear selected locally — Save to persist blank state.';});
$('#submit').addEventListener('click',async()=>{if(s.busy||!s.sessionId)return;
  if(!confirm('Finish practice and reveal review answers? Unsaved changes may be lost.'))return;
  setBusy(true);try{await api('student/practice/sessions/'+s.sessionId+'/submit','POST',{});
    s.done=true;$('#player').hidden=true;$('#result-panel').hidden=false;
    const r=await api('student/practice/sessions/'+s.sessionId+'/result');
    const container=$('#result');container.replaceChildren();
    for(const [k,v] of Object.entries({mode:r.mode,questions:r.question_count,
      accuracy_percent:r.accuracy_bps===null?'Insufficient answered questions':(r.accuracy_bps/100).toFixed(1)+'%',
      ...r.counts})){const d=document.createElement('div');d.textContent=k+': '+v;container.append(d);}
    note('Practice submitted. Answer review is now available.');
  }catch(e){note(e.message,true);}finally{setBusy(false);}});
$('#review-btn').addEventListener('click',async()=>{try{const pos=Number($('#review-pos').value);
  const q=await api('student/practice/sessions/'+s.sessionId+'/review/'+pos);
  $('#review').textContent=JSON.stringify(q,null,2);$('#review').hidden=false;
}catch(e){note(e.message,true);}});
configMode('topic');
})();
