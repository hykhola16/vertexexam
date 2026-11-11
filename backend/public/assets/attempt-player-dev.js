'use strict';
/** Part 07 standalone development harness, NOT the eventual native Screen 10. */
(() => {
  const el = name => document.getElementById(name);
  const state = {
    attemptId:null, position:1, palette:[], question:null, endpoint:'', token:'',
    remainingAtAnchor:0, clockAnchor:0, haveClock:false, busy:false, finished:false,
    expiredLocally:false, objectUrls:[], viewGeneration:0
  };
  // RFC 4122 UUIDv4 from cryptographic bytes also works in embedded test contexts
  // where crypto.randomUUID (secure-origin only) is unavailable.
  function newIdempotencyKey() {
    const bytes=new Uint8Array(16);
    if(!globalThis.crypto?.getRandomValues)throw new Error('Secure randomness is required for saving responses');
    globalThis.crypto.getRandomValues(bytes);
    bytes[6]=(bytes[6]&0x0f)|0x40; bytes[8]=(bytes[8]&0x3f)|0x80;
    const hex=Array.from(bytes,n=>n.toString(16).padStart(2,'0')).join('');
    return hex.slice(0,8)+'-'+hex.slice(8,12)+'-'+hex.slice(12,16)+'-'+hex.slice(16,20)+'-'+hex.slice(20);
  }
  const message = text => { el('saveState').textContent=text; };
  const showError = reason => {
    const code=reason?.message||String(reason);
    el('error').textContent=code;
    message('Save unconfirmed on server — '+code);
  };
  async function api(path, method='GET', body) {
    const response=await fetch(state.endpoint+path, {
      method, headers:{Authorization:'Bearer '+state.token, Accept:'application/json',
        ...(body===undefined?{}:{'Content-Type':'application/json'})},
      ...(body===undefined?{}:{body:JSON.stringify(body)})
    });
    let payload;
    try { payload=await response.json(); }
    catch { throw new Error('Server returned a non-JSON response (HTTP '+response.status+')'); }
    if(!response.ok || payload.ok===false) {
      const failure=new Error((payload.error||payload.message||'Request failed')+' (HTTP '+response.status+')');
      failure.status=response.status; failure.payload=payload;
      throw failure;
    }
    return payload.data;
  }
  function setBusy(busy) {
    state.busy=busy;
    for(const name of ['prev','next','review','clear','submit'])
      el(name).disabled=busy||state.finished||state.expiredLocally;
    for(const button of el('palette').querySelectorAll('button'))
      button.disabled=busy||state.finished||state.expiredLocally;
  }
  // Use a monotonic clock after each server response: changing the device wall-clock
  // cannot make the displayed timer run backwards or grant additional server time.
  function syncClock(serverNow, deadlineAt) {
    const remaining=Date.parse(deadlineAt)-Date.parse(serverNow);
    if(!Number.isFinite(remaining))throw new Error('Invalid server deadline');
    state.remainingAtAnchor=Math.max(0,remaining);
    state.clockAnchor=performance.now();
    state.haveClock=true;
    state.expiredLocally=state.remainingAtAnchor<=0;
    setBusy(state.busy);
    showTimer();
  }
  function remainingMs() {
    return state.haveClock?Math.max(0,state.remainingAtAnchor-(performance.now()-state.clockAnchor)):0;
  }
  function showTimer() {
    if(!state.haveClock)return;
    const seconds=Math.max(0,Math.ceil(remainingMs()/1000));
    el('time').textContent=String(Math.floor(seconds/3600)).padStart(2,'0')+':'+
      String(Math.floor((seconds%3600)/60)).padStart(2,'0')+':'+
      String(seconds%60).padStart(2,'0');
    if(seconds===0 && !state.finished && !state.expiredLocally) {
      state.expiredLocally=true;
      setBusy(state.busy);
      message('Deadline reached — reconnect to server for final submission status');
    }
  }
  function drawPalette() {
    el('palette').replaceChildren();
    for(const item of state.palette) {
      const button=document.createElement('button');
      button.className='pnum '+item.status+
        (item.marked_for_review?' marked':'')+
        (item.position===state.position?' current':'');
      button.textContent=item.position;
      button.title=item.status+(item.marked_for_review?' · review':'');
      button.disabled=state.busy||state.finished||state.expiredLocally;
      button.onclick=()=>show(item.position);
      el('palette').append(button);
    }
  }
  async function refresh() {
    const attempt=await api('/attempts/'+state.attemptId);
    state.palette=attempt.palette;
    syncClock(attempt.server_now,attempt.deadline_at);
    for(const [key,elementId] of [['answered','answered'],['explicit_skip','skipped'],
      ['blank','blank'],['marked','marked']])
      el(elementId).textContent=attempt.counts?.[key]??0;
    if(attempt.status!=='active') {
      state.finished=true;
      message('Test finalized — '+attempt.status);
    }
    drawPalette(); setBusy(state.busy);
    return attempt;
  }
  function clearBlobUrls() {
    state.viewGeneration++;
    for(const url of state.objectUrls)URL.revokeObjectURL(url);
    state.objectUrls=[];
  }
  async function fetchMedia(mediaId,position,img,generation) {
    try {
      const path='/attempts/'+state.attemptId+'/questions/'+position+'/media/'+mediaId;
      const response=await fetch(state.endpoint+path,{headers:{Authorization:'Bearer '+state.token,Accept:'image/*'}});
      if(!response.ok)throw new Error('Media HTTP '+response.status);
      const link=URL.createObjectURL(await response.blob());
      if(state.viewGeneration!==generation) { URL.revokeObjectURL(link); return; }
      state.objectUrls.push(link); img.src=link;
    } catch { if(state.viewGeneration===generation)img.alt='Question media unavailable'; }
  }
  function renderSaved() {
    if(!state.question)return;
    const saved=state.question.saved;
    for(const button of el('options').children)
      button.classList.toggle('active',button.querySelector('strong')?.textContent===saved.selected_label);
    el('review').textContent=saved.marked_for_review?'★ Unmark Review':'☆ Mark for Review';
  }
  async function show(position) {
    if(state.busy||state.finished||state.expiredLocally)return;
    setBusy(true);el('error').textContent='';
    try {
      const question=await api('/attempts/'+state.attemptId+'/questions/'+position);
      clearBlobUrls();
      state.position=position; state.question=question;
      const generation=state.viewGeneration;
      el('qindex').textContent='Question '+position+' / '+question.total_questions;
      el('meta').textContent='Difficulty: '+question.effective_difficulty;
      el('stem').textContent=question.stem_hi||question.stem_en||'(No question)';
      el('options').replaceChildren();el('media').replaceChildren();
      for(const media of (question.media||[])) {
        if(!media.media_asset_id)continue;
        const img=document.createElement('img');
        img.alt=media.alt_hi||media.alt_en||'Question image';img.loading='lazy';
        el('media').append(img);fetchMedia(media.media_asset_id,position,img,generation);
      }
      for(const option of question.options) {
        const button=document.createElement('button');
        button.className='option'+(option.role==='decline_to_attempt'?' skip':'');
        const badge=document.createElement('strong');badge.textContent=option.label;
        const description=document.createElement('div');description.textContent=option.text_hi||option.text_en||'';
        button.append(badge,description);
        if(option.media_asset_id) {
          const img=document.createElement('img');img.alt='Option image';
          img.style.maxWidth='110px';img.style.maxHeight='95px';img.loading='lazy';
          description.append(img);fetchMedia(option.media_asset_id,position,img,generation);
        }
        button.onclick=()=>save({selected_label:option.label});
        el('options').append(button);
      }
      renderSaved(); message('Server question loaded');await refresh();
    } catch(error) { showError(error); }
    finally { setBusy(false); }
  }
  async function save(patch) {
    if(state.busy||state.finished||state.expiredLocally||!state.question)return;
    setBusy(true);message('Saving on server…');el('error').textContent='';
    try {
      const saved=state.question.saved;
      const receipt=await api('/attempts/'+state.attemptId+'/responses/'+state.position,'PUT',{
        idempotency_key:newIdempotencyKey(),client_sequence:saved.client_sequence+1,
        expected_revision:saved.revision,...patch
      });
      saved.revision=receipt.revision;
      saved.client_sequence=receipt.client_sequence;
      saved.selected_label=receipt.selected_label;
      saved.marked_for_review=receipt.marked_for_review;
      renderSaved();message('Saved on server · '+receipt.server_saved_at);
      await refresh();
    } catch(error) {
      if(error.status===409 && error.payload?.recoverable && error.payload.current) {
        const current=error.payload.current;
        if(state.question) {
          Object.assign(state.question.saved,{
            revision:current.revision,client_sequence:current.client_sequence,
            selected_label:current.selected_label,
            marked_for_review:current.marked_for_review
          });
          renderSaved();
        }
        await refresh().catch(()=>{});
        el('error').textContent='Newer server answer was found; review it before trying again.';
        message('Conflict resolved by loading server state — your change was NOT applied');
      } else showError(error);
    } finally { setBusy(false); }
  }
  async function startOrResume(resume) {
    el('error').textContent='';state.endpoint=el('base').value.trim().replace(/\/$/,'');
    state.token=el('token').value.trim();
    if(!state.token)throw new Error('Enter a student token');
    el('start').disabled=true;el('resume').disabled=true;
    try {
      let result;
      if(resume) {
        const raw=el('attempt').value.trim();
        if(!/^\d+$/.test(raw))throw new Error('Enter a numeric Attempt ID');
        state.attemptId=Number(raw);result=await api('/attempts/'+state.attemptId);
      } else {
        const exam=encodeURIComponent(el('exam').value.trim());const mock=Number(el('mock').value);
        if(!exam||!Number.isSafeInteger(mock)||mock<1)throw new Error('Enter Exam Slug and Mock ID');
        result=await api('/exams/'+exam+'/mocks/'+mock+'/attempts','POST',{});
        state.attemptId=result.attempt_id;
      }
      state.finished=result.status!=='active';state.expiredLocally=false;
      state.position=result.last_position||1;
      el('setupCard').classList.add('hide');el('play').classList.remove('hide');
      if(state.finished){await refresh();return;}
      await show(state.position);
    } finally { el('start').disabled=false;el('resume').disabled=false; }
  }
  el('start').onclick=()=>startOrResume(false).catch(showError);
  el('resume').onclick=()=>startOrResume(true).catch(showError);
  el('prev').onclick=()=>show(Math.max(1,state.position-1));
  el('next').onclick=()=>show(Math.min(state.palette.length,state.position+1));
  el('review').onclick=()=>save({marked_for_review:!state.question.saved.marked_for_review});
  el('clear').onclick=()=>save({selected_label:null});
  el('submit').onclick=async()=>{
    if(!confirm('Submit test? Only saved server responses will be submitted.'))return;
    setBusy(true);
    try {
      await api('/attempts/'+state.attemptId+'/submit','POST',{});
      await refresh();message('Submitted. Detailed result and review are implemented in Part 08.');
    }catch(error){showError(error);}finally{setBusy(false);}
  };
  setInterval(showTimer,1000);
  setInterval(async()=>{
    if(!state.attemptId||state.finished)return;
    try {
      const reply=await api('/attempts/'+state.attemptId+'/heartbeat','POST',{});
      syncClock(reply.server_now,reply.deadline_at);
      if(reply.status!=='active'){await refresh();return;}
    } catch {
      if(state.haveClock)message('Offline — last server deadline still applies; reconnect to synchronize');
    }
  },15000);
})();
