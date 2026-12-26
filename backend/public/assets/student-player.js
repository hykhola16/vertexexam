/** Vertex Exam upgraded player: native-old-style controls, server-owned rules.
 * Mock/Live answer keys never cross the active-player boundary. Practice obtains feedback
 * only from the authenticated per-question endpoint AFTER successful answer commitment.
 */
import {get,post,put,segment,newIdempotencyKey} from './student-api.js';
export const esc=s=>String(s??'').replace(/[&<>"']/g,ch=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
export const label=(r,lang='hi')=>{
 const preferred=lang==='en'?'en':'hi',fallback=preferred==='hi'?'en':'hi';
 return r?.[`name_${preferred}`]||r?.[`name_${fallback}`]||r?.title||r?.name||'—';
};
export const printable=v=>v===undefined||v===null||v===''?'—':String(v);
export const numberText=printable;

/** Never infer a language from subject, account locale or exam name. */
export function bilingual(record,prefix){
  const en=String(record?.[`${prefix}_en`]??'').trim(),hi=String(record?.[`${prefix}_hi`]??'').trim();
  const plain=String(record?.[prefix]??'').trim();
  const lines=[];
  if(en)lines.push(`<span lang="en" class="vx-lang-en">${esc(en)}</span>`);
  if(hi && hi!==en)lines.push(`<span lang="hi" class="vx-lang-hi">${esc(hi)}</span>`);
  if(!lines.length && plain)lines.push(`<span>${esc(plain)}</span>`);
  return lines.join('')||'<span class="muted">Question text unavailable</span>';
}
const urls={
 mock:{state:id=>`/attempts/${id}`,question:(id,p)=>`/attempts/${id}/questions/${p}`,save:(id,p)=>`/attempts/${id}/responses/${p}`,submit:id=>`/attempts/${id}/submit`,pause:id=>`/attempts/${id}/pause`,resume:id=>`/attempts/${id}/resume`},
 practice:{state:id=>`/student/practice/sessions/${id}`,question:(id,p)=>`/student/practice/sessions/${id}/questions/${p}`,save:(id,p)=>`/student/practice/sessions/${id}/responses/${p}`,submit:id=>`/student/practice/sessions/${id}/submit`,pause:id=>`/student/practice/sessions/${id}/pause`,resume:id=>`/student/practice/sessions/${id}/resume`,feedback:(id,p)=>`/student/practice/sessions/${id}/feedback/${p}`},
 recovery:{state:id=>`/student/recovery/sessions/${id}`,question:(id,p)=>`/student/recovery/sessions/${id}/questions/${p}`,save:(id,p)=>`/student/recovery/sessions/${id}/responses/${p}`,submit:id=>`/student/recovery/sessions/${id}/submit`}
};
const isAnswered=s=>['answered','explicit_skip'].includes(String(s||''));
const mockStatus=x=>x.status||x.state||'unanswered';
const source=(type,id,position)=>({source_kind:type,session_id:id,position});
export class StudentPlayer {
 constructor(type,id,{onView,onToast,onDone,getUser=()=>''}){
  if(!urls[type]||!/^[1-9]\d*$/.test(String(id)))throw new Error('Invalid player');
  Object.assign(this,{type,id:Number(id),io:urls[type],onView,onToast,onDone,getUser,position:1,state:null,question:null,
   stopped:false,busy:false,dirty:false,selectedLabel:null,marked:false,feedback:null,bookmarked:false,
   paletteOpen:false,reportOpen:false,tick:null,heartbeat:null,offset:0,media:[],generation:0,animation:null,
   explicitSubmission:false,timingStartedAt:0,timingFlushBusy:false,pendingTiming:[],timingTick:null,visibilityHandler:null});
 }
 stop(){void this.flushQuestionTiming();this.stopped=true;this.generation++;clearInterval(this.tick);clearInterval(this.heartbeat);clearInterval(this.timingTick);
   if(this.visibilityHandler)document.removeEventListener('visibilitychange',this.visibilityHandler);
   if(this.animation){clearInterval(this.animation.step);clearTimeout(this.animation.delay);this.animation=null;}
   this.revokeMedia();}
 revokeMedia(){for(const u of this.media)URL.revokeObjectURL(u);this.media=[];}
 text(en,hi){return this.getLanguage?.()==='hi'?hi:en;}
 palette(){return this.state?.palette||[];}
 count(){return this.palette().length||Number(this.state?.question_count||0);}
 active(){return this.state?.status==='active';}
 paused(){return this.state?.status==='paused';}
 current(){return this.palette().find(x=>Number(x.position)===this.position)||{};}
 draftKey(pos=this.position){return `vx-player-draft:${this.getUser()||'guest'}:${this.type}:${this.id}:${pos}`;}
 saveDraft(){try{sessionStorage.setItem(this.draftKey(),JSON.stringify({selected_label:this.selectedLabel,marked_for_review:this.marked,revision:Number(this.current().revision??this.current().response_revision??this.question?.saved?.revision??0),saved_at:Date.now()}));}catch{this.notify('Could not keep this answer draft in this browser.',true);}}
 clearDraft(pos=this.position){try{sessionStorage.removeItem(this.draftKey(pos));}catch{}}
 clearAllDrafts(){for(let pos=1;pos<=this.count();pos++)this.clearDraft(pos);}
 locked(){return this.type==='practice'&&isAnswered(mockStatus(this.current()));}
 notify(msg,error=false){this.onToast?.(msg,error);}
 async init(pos){this.state=await get(this.io.state(this.id));if(this.stopped)return;
  if(this.paused() && this.io.resume)this.state=await post(this.io.resume(this.id),{});
  this.offset=Date.parse(this.state.server_now||new Date().toISOString())-Date.now();
  if(!this.active()){this.onDone(this.type,this.id);return;}
  this.position=Math.max(1,Math.min(this.count(),Number(pos)||Number(this.state.last_position)||1));
  await this.go(this.position);if(this.stopped)return;
  this.tick=setInterval(()=>this.renderClock(),1000);
  if(this.type==='mock')this.heartbeat=setInterval(()=>this.ping(),20000);
  if(this.type==='mock'){
   this.timingTick=setInterval(()=>this.flushQuestionTiming(),15000);
   this.visibilityHandler=()=>{if(document.visibilityState==='hidden'){void this.flushQuestionTiming();this.timingStartedAt=0;}
    else if(this.active())this.timingStartedAt=performance.now();};
   document.addEventListener('visibilitychange',this.visibilityHandler);
  }
 }
 async ping(){if(this.stopped||!this.active()||this.busy)return;
  try{const d=await post(`/attempts/${this.id}/heartbeat`,{});if(d.server_now)this.offset=Date.parse(d.server_now)-Date.now();
   if(d.status!=='active'){this.state.status=d.status;this.onDone(this.type,this.id);}}
  catch(e){this.notify(e.message,true);}}
 async go(n){if(this.stopped)return;if(this.type==='mock'&&this.timingStartedAt&&n!==this.position)await this.flushQuestionTiming();const generation=++this.generation;
  this.cancelExplanation();this.revokeMedia();this.position=n;this.feedback=null;this.bookmarked=false;this.dirty=false;
  const q=await get(this.io.question(this.id,n));if(this.stopped||generation!==this.generation)return;
  this.question=q;const row=this.current();this.selectedLabel=row.selected_label??q.saved?.selected_label??null;
  this.marked=Boolean(row.marked_for_review??q.saved?.marked_for_review);
  try{
   const draft=JSON.parse(sessionStorage.getItem(this.draftKey(n))||'null');
   const revision=Number(row.revision??row.response_revision??q.saved?.revision??0);
   if(draft&&Date.now()-Number(draft.saved_at)<86400000&&Number(draft.revision)===revision&&this.state.status==='active'){
    this.selectedLabel=draft.selected_label??this.selectedLabel;this.marked=Boolean(draft.marked_for_review);this.dirty=true;
   }else if(draft)this.clearDraft(n);
  }catch{this.clearDraft(n);}
  if(this.type==='practice' && this.locked()){
   try{this.feedback=await get(this.io.feedback(this.id,n));}
   catch(e){this.notify(`Feedback unavailable: ${e.message}`,true);}
  }
  if(this.stopped||generation!==this.generation)return;
  try{const d=await get('/student/bookmarks/status?'+new URLSearchParams(source(this.type,this.id,n)).toString());
   if(this.stopped||generation!==this.generation)return;this.bookmarked=Boolean(d.bookmarked);
  }catch(e){this.notify(`Bookmark status unavailable: ${e.message}`,true);}
  this.render();if(this.type==='mock'&&this.active()&&document.visibilityState!=='hidden')this.timingStartedAt=performance.now();
 }
 async flushQuestionTiming(){
  if(this.type!=='mock'||this.timingFlushBusy)return;
  const now=performance.now();
  if(this.timingStartedAt){
   const elapsed=Math.max(0,now-this.timingStartedAt),whole=Math.floor(elapsed/1000);
   if(whole>0){let remaining=whole;while(remaining>0){const duration=Math.min(60,remaining);this.pendingTiming.push({position:this.position,duration_seconds:duration,segment_id:newIdempotencyKey()});remaining-=duration;}
    this.timingStartedAt+=whole*1000;}
  }
  if(!this.pendingTiming.length)return;
  this.timingFlushBusy=true;
  try{while(this.pendingTiming.length){const item=this.pendingTiming[0];
    await post(`/attempts/${this.id}/timing`,item);this.pendingTiming.shift();}}
  catch(error){this.notify(this.text('Question timing will sync when connection returns.','प्रश्न समय का डेटा कनेक्शन लौटने पर sync होगा।'),true);}
  finally{this.timingFlushBusy=false;}
 }
 async commit(){if(this.stopped||this.busy)return false;if(!this.dirty)return true;
  this.busy=true;this.disableButtons(true);const row=this.current();const pos=this.position;
  const body={idempotency_key:newIdempotencyKey(),expected_revision:Number(row.revision??row.response_revision??this.question?.saved?.revision??0),
   client_sequence:Number(row.client_sequence??this.question?.saved?.client_sequence??0)+1,
   selected_label:this.selectedLabel,marked_for_review:this.marked};
  try{const receipt=await put(this.io.save(this.id,pos),body);if(this.stopped)return false;
   row.revision=Number(receipt.revision??body.expected_revision+1);row.client_sequence=Number(receipt.client_sequence??body.client_sequence);
   row.selected_label=receipt.selected_label??body.selected_label;row.marked_for_review=Boolean(receipt.marked_for_review??body.marked_for_review);
   row.status=receipt.response_state|| (this.selectedLabel?this.question.options?.find(o=>o.label===this.selectedLabel)?.role==='decline_to_attempt'?'explicit_skip':'answered':'blank');
   row.state=row.status;this.dirty=false;this.state.last_position=pos;this.clearDraft(pos);
   if(this.type==='practice' && row.status==='answered'){
    try{this.feedback=await get(this.io.feedback(this.id,pos));}
    catch(e){this.notify(`Answer saved; feedback pending: ${e.message}`,true);}
   }
   this.notify('Answer saved');return true;
  }catch(e){this.notify(e.message,true);
   if(e.status===409){this.notify('Server answer revision changed. Refreshing; review carefully.',true);
    try{this.state=await get(this.io.state(this.id));await this.go(this.position);}catch{}}
   return false;
  }finally{this.busy=false;this.disableButtons(false);}
 }
 disableButtons(disabled){document.querySelectorAll('[data-player]').forEach(b=>b.disabled=disabled);}
 async navigation(pos){if(!Number.isInteger(pos)||pos<1||pos>this.count())return;
  if(this.dirty && !await this.commit())return;await this.go(pos);}
 async select(label){if(this.stopped||this.busy||this.locked()||this.paused())return;
  this.selectedLabel=label;this.dirty=true;this.saveDraft();
  if(this.type==='practice') {if(await this.commit())this.render();else this.render();return;}
  this.updateSelection();}
 updateSelection(){document.querySelectorAll('.vx-p-option').forEach(el=>{
  const yes=el.dataset.choice===this.selectedLabel;el.classList.toggle('vx-p-selected',yes);
  const radio=el.querySelector('input');if(radio)radio.checked=yes;
 });const sync=document.querySelector('#vx-p-sync');if(sync)sync.textContent='Unsaved • Save before leaving';}
 async bookmark(){this.busy=true;try{const d=await post('/student/bookmarks/toggle',source(this.type,this.id,this.position));
  this.bookmarked=Boolean(d.bookmarked);this.notify(this.bookmarked?'Bookmark saved':'Bookmark removed');this.render();}
  catch(e){this.notify(e.message,true);}finally{this.busy=false;}}
 async report(){const reason=document.querySelector('#vx-report-reason')?.value;
  const description=document.querySelector('#vx-report-description')?.value||'';
  if(!reason)return;this.busy=true;
  try{await post('/student/question-reports',{...source(this.type,this.id,this.position),reason,description});
   this.reportOpen=false;this.notify('Question report submitted');this.render();}
  catch(e){this.notify(e.message,true);}finally{this.busy=false;}}
 cancelExplanation(){if(this.animation){clearTimeout(this.animation.delay);clearInterval(this.animation.step);this.animation=null;}}
 explain(lang){const text=String(this.feedback?.[`explanation_${lang}`]||'');if(!text)return;
  this.cancelExplanation();const container=document.querySelector('#vx-p-explanation'),content=document.querySelector('#vx-p-explanation-text');
  if(!container||!content)return;container.hidden=false;content.textContent='';
  const ring=container.querySelector('.vx-p-ring');ring.hidden=false;
  const words=text.split(/(\s+)/).filter(Boolean);let index=0;
  const generation=this.generation;
  const delay=setTimeout(()=>{if(this.stopped||generation!==this.generation)return;
   ring.hidden=true;
   const step=setInterval(()=>{if(this.stopped||generation!==this.generation){clearInterval(step);return;}
    const scroller=document.querySelector('#vx-p-scroll');
    const shouldFollow=scroller && (scroller.scrollHeight-scroller.scrollTop-scroller.clientHeight<120);
    content.textContent+=words.slice(index,index+2).join('');index+=2;
    if(shouldFollow)scroller.scrollTop=scroller.scrollHeight;
    if(index>=words.length){clearInterval(step);this.animation=null;}
   },this.type==='practice'?32:55);
   this.animation={delay,step};
  },this.type==='practice'?700:1500);
  this.animation={delay,step:null};container.scrollIntoView({block:'nearest'});
 }
 async perform(action,value){if(this.stopped||this.busy)return;
  if(action==='pause' && this.io.pause){await this.flushQuestionTiming();this.timingStartedAt=0;this.busy=true;this.disableButtons(true);try{this.state=await post(this.paused()?this.io.resume(this.id):this.io.pause(this.id),{});this.offset=Date.parse(this.state.server_now||new Date().toISOString())-Date.now();this.render();if(this.active()&&document.visibilityState!=='hidden')this.timingStartedAt=performance.now();}catch(e){this.notify(e.message,true);}finally{this.busy=false;this.disableButtons(false);}return;}
  if(this.paused() && !['pause','palette'].includes(action))return;
  if(action==='answer')return this.select(String(value));
  if(action==='bookmark')return this.bookmark();
  if(action==='report-open'){this.reportOpen=!this.reportOpen;return this.render();}
  if(action==='report-send')return this.report();
  if(action==='palette'){this.paletteOpen=!this.paletteOpen;return this.render();}
  if(action==='explain-hi'||action==='explain-en')return this.explain(action.endsWith('hi')?'hi':'en');
  if(action==='previous'||action==='next'||action==='jump')return this.navigation(action==='jump'?Number(value):this.position+(action==='next'?1:-1));
  if(action==='clear'){if(this.locked())return;this.selectedLabel=null;this.dirty=true;this.saveDraft();if(await this.commit())this.render();return;}
  if(action==='mark-next'){this.marked=true;this.dirty=true;this.saveDraft();if(await this.commit())await this.navigation(Math.min(this.count(),this.position+1));return;}
  if(action==='save-next'){if(await this.commit())await this.navigation(Math.min(this.count(),this.position+1));return;}
  if(action==='save'){if(await this.commit())this.render();return;}
  if(action==='submit'){
   if(!await this.commit())return;
   try{this.state=await get(this.io.state(this.id));}catch(e){this.notify(`Could not refresh answer counts: ${e.message}`,true);return;}
  const counts=this.state.counts||{};
   const summary=this.text(`Answered: ${Number(counts.answered||0)} · Skipped: ${Number(counts.explicit_skip||0)} · Marked: ${Number(counts.marked||0)}. Final submit?`,
    `उत्तर दिए: ${Number(counts.answered||0)} · छोड़े: ${Number(counts.explicit_skip||0)} · चिह्नित: ${Number(counts.marked||0)}। अंतिम बार जमा करें?`);
   if(!confirm(summary))return;
   await this.flushQuestionTiming();this.timingStartedAt=0;
   this.busy=true;try{await post(this.io.submit(this.id),{});this.clearAllDrafts();this.onDone(this.type,this.id);}
   catch(e){this.notify(e.message,true);}finally{this.busy=false;}
  }
 }
 remaining(){if(!this.state?.deadline_at)return null;return Math.max(0,Math.floor((Date.parse(this.state.deadline_at)-Date.now()-this.offset)/1000));}
 renderClock(){const node=document.querySelector('#player-clock');if(!node||this.stopped)return;
  const s=this.paused()?Number(this.state?.paused_remaining_seconds||0):this.remaining();if(s===null){node.textContent='—';return;}
  node.textContent=`${String(Math.floor(s/3600)).padStart(2,'0')}:${String(Math.floor(s%3600/60)).padStart(2,'0')}:${String(s%60).padStart(2,'0')}`;
  node.classList.toggle('urgent',s<120);
  if(s===0){clearInterval(this.tick);this.notify('Time over. Checking server state…');
   get(this.io.state(this.id)).then(state=>{this.state=state;if(!this.active())this.onDone(this.type,this.id);}).catch(e=>this.notify(e.message,true));}
 }
 render(){if(this.stopped||!this.question)return;
  const q=this.question,row=this.current(),total=this.count(),review=this.feedback,paused=this.paused();
  const options=(q.options||[]).map(o=>{
   const selected=this.selectedLabel===o.label,correct=review?.correct_label===o.label,
   wrong=selected&&review&&review.correct_label!==o.label;
   const css=review?(correct?'vx-p-correct':wrong?'vx-p-wrong':''):(selected?'vx-p-selected':'');
   return `<label class="vx-p-option ${css}" data-choice="${esc(o.label)}"><input type="radio" name="choice" value="${esc(o.label)}" ${selected?'checked':''} ${this.locked()?'disabled':''}>
    <b class="vx-p-letter">${esc(o.label)}</b><span class="vx-p-opt-text">${bilingual(o,'text')}</span>
    ${correct?'<span aria-label="Correct answer">✓</span>':wrong?'<span aria-label="Wrong answer">✕</span>':''}
    <span class="vx-p-media-option" data-option-media="${Number(o.media_asset_id)||0}"></span></label>`;
  }).join('');
  const numbers=this.palette().map(item=>{const state=mockStatus(item),now=Number(item.position)===this.position;
   return `<button type="button" class="vx-p-number state-${esc(state)} ${item.marked_for_review?'has-mark':''} ${now?'is-current':''}"
    data-player="jump" data-position="${Number(item.position)}" aria-current="${now?'step':'false'}" title="Question ${Number(item.position)} · ${esc(state)}">${Number(item.position)}</button>`;
  }).join('');
  const reportForm=this.reportOpen?`<div class="vx-p-report" role="group" aria-label="${this.text('Report question','प्रश्न की रिपोर्ट')}" ><label>${this.text('Issue type','समस्या')}<select id="vx-report-reason"><option value="wrong_answer">${this.text('Wrong answer','गलत उत्तर')}</option><option value="explanation">${this.text('Explanation','व्याख्या')}</option><option value="translation">${this.text('Translation','अनुवाद')}</option><option value="typo">${this.text('Typo','टाइपो')}</option><option value="image">${this.text('Image/diagram','चित्र')}</option><option value="other">${this.text('Other','अन्य')}</option></select></label><label>${this.text('Additional details','अतिरिक्त जानकारी')}<textarea id="vx-report-description" maxlength="2000" rows="2"></textarea></label><button type="button" class="btn primary" data-player="report-send">${this.text('Submit report','रिपोर्ट भेजें')}</button></div>`:'';
  const feedbackButtons=this.type==='practice'&&review?
   `<div class="vx-p-explain-actions">${review.explanation_hi?`<button type="button" class="btn soft" data-player="explain-hi">✦ ${this.text('View Hindi Explanation','हिंदी में समाधान देखें')}</button>`:''}${review.explanation_en?`<button type="button" class="btn soft" data-player="explain-en">✦ ${this.text('View English Explanation','अंग्रेज़ी में समाधान देखें')}</button>`:''}</div><div id="vx-p-explanation" hidden><div class="vx-p-ring" role="status" aria-label="Loading explanation"></div><p id="vx-p-explanation-text" lang="auto"></p></div>`:'';
  const canReport=this.type==='practice';
  this.onView(`<div class="vx-player vx-player-${esc(this.type)}" role="main" aria-label="${esc(this.type)} question player">
   <header class="vx-p-header"><div><strong>${this.type==='mock'?this.text('Mock / Live Test','मॉक / लाइव टेस्ट'):this.type==='practice'?this.text('Practice Session','अभ्यास सत्र'):this.text('Recovery Verification','रिकवरी जाँच')}</strong><small>${this.text('Question','प्रश्न')} ${this.position} / ${total} <span id="vx-p-sync">${this.dirty?this.text('Unsaved','सहेजा नहीं'):this.text('Server saved','सर्वर पर सहेजा गया')}</span></small></div>
     <div class="vx-p-tools">${this.state.deadline_at?'<span class="vx-p-clock" id="player-clock" role="timer">--:--:--</span>':''}
     <button type="button" class="vx-p-icon" data-player="bookmark" aria-label="${this.bookmarked?this.text('Remove bookmark','बुकमार्क हटाएँ'):this.text('Bookmark question','प्रश्न बुकमार्क करें')}" aria-pressed="${this.bookmarked}">${this.bookmarked?'▣':'♧'} <span>${this.text('Bookmark','बुकमार्क')}</span></button></div>
   </header><div class="vx-p-scroll" id="vx-p-scroll"><div class="vx-p-content"><div class="vx-p-question-label">${this.text('Question','प्रश्न')} ${this.position} <span>${esc(q.difficulty||q.effective_difficulty||'')}</span></div>
    <div class="vx-p-stem">${bilingual(q,'stem')}</div><div id="vx-p-media"></div>
    <fieldset class="vx-p-options"><legend class="sr-only">${this.text('Choose answer','उत्तर चुनें')}</legend>${options||`<p>${this.text('No options available.','कोई विकल्प उपलब्ध नहीं है।')}</p>`}</fieldset>
    ${review?`<div class="vx-p-feedback" role="status">${review.classification==='correct'?'✓ Correct':review.classification==='wrong'?'✕ Incorrect':esc(review.classification||'Saved')}</div>`:''}
    ${feedbackButtons}${canReport?`<button type="button" class="btn soft" data-player="report-open">⚑ Report Question</button>${reportForm}`:''}
   </div></div>
   <footer class="vx-p-footer"><div class="vx-p-strip" aria-label="${this.text('Question number strip','प्रश्न संख्या सूची')}">${numbers}</div>
    <div class="vx-p-nav"><button type="button" class="btn" data-player="previous" ${this.position===1?'disabled':''}>← ${this.text('Previous','पिछला')}</button>
    <button type="button" class="btn soft" data-player="palette" aria-expanded="${this.paletteOpen}">▦ ${this.text('Question Palette','प्रश्न सूची')}</button>
    <button type="button" class="btn" data-player="next" ${this.position===total?'disabled':''}>${this.text('Next','अगला')} →</button></div>
    ${this.type==='mock'?`<div class="vx-p-actions"><button type="button" class="btn soft" data-player="mark-next">${this.text('Mark & Next','चिह्नित करें और आगे')}</button><button type="button" class="btn" data-player="clear">${this.text('Clear','हटाएँ')}</button><button type="button" class="btn primary" data-player="save-next">${this.text('Save & Next','सहेजें और आगे')}</button></div>`:''}
    <div class="vx-p-submit"><button type="button" class="btn small" data-player="submit">${this.type==='practice'?this.text('Finish Practice','अभ्यास समाप्त करें'):this.text('Submit Test','टेस्ट जमा करें')}</button></div>
   </footer>${this.paletteOpen?`<div class="vx-p-palette-backdrop"><aside class="vx-p-palette-panel"><div class="vx-p-palette-top"><h2>${this.text('Question Palette','प्रश्न सूची')}</h2><button type="button" class="btn small" data-player="palette">${this.text('Close','बंद करें')} ✕</button></div><p class="vx-p-legend">🟢 ${this.text('Answered','उत्तर दिया')} · ⚪ ${this.text('Unanswered','बाकी')} · 🟣 ${this.text('Marked','चिह्नित')} · 🟠 ${this.text('Not Attempted','प्रयास नहीं किया')} · 🔵 ${this.text('Current','वर्तमान')}</p><div class="vx-p-palette-grid">${numbers}</div></aside></div>`:''}</div>`);
  this.renderClock();
  const tools=document.querySelector('.vx-p-tools');
  if(tools && (this.type==='mock'||this.type==='practice')){
   const pause=document.createElement('button');pause.type='button';pause.className='vx-p-icon';pause.dataset.player='pause';
   pause.setAttribute('aria-label',paused?'Resume':'Pause');pause.title=paused?'Resume':'Pause';pause.textContent=paused?'▶':'⏸';tools.prepend(pause);
   document.querySelectorAll('.vx-p-option input').forEach(input=>{input.disabled=paused||this.locked();});
   document.querySelectorAll('.vx-p-nav [data-player],.vx-p-actions [data-player],.vx-p-submit [data-player],.vx-p-tools [data-player="bookmark"]').forEach(button=>{button.disabled=paused;});
  }
  document.querySelector(`.vx-p-number[data-position="${this.position}"]`)?.scrollIntoView({behavior:'smooth',block:'nearest',inline:'center'});
  this.loadMedia(q).catch(e=>this.notify(e.message,true));
 }
 async loadMedia(q){this.revokeMedia();const generation=this.generation;
  const media=(q.media||[]).filter(m=>Number(m.media_asset_id)>0).map(m=>({asset:m.media_asset_id,target:'#vx-p-media',alt:m.alt_en||m.alt_hi||'Question diagram'}));
  for(const opt of q.options||[])if(Number(opt.media_asset_id)>0)media.push({asset:opt.media_asset_id,target:`[data-option-media="${Number(opt.media_asset_id)}"]`,alt:`Option ${opt.label} diagram`});
  for(const m of media){if(this.stopped||generation!==this.generation)return;
   const node=document.querySelector(m.target);if(!node)return;
   try{const {requestBinary}=await import('./student-private-media.js');
    const url=await requestBinary(`${this.io.question(this.id,this.position)}/media/${segment(m.asset)}`);
    if(this.stopped||generation!==this.generation||!node.isConnected){URL.revokeObjectURL(url);return;}
    this.media.push(url);const img=document.createElement('img');img.src=url;img.alt=m.alt;img.className='vx-p-question-media';img.loading='lazy';img.addEventListener('click',()=>window.open(url,'_blank','noopener'));
    node.append(img);
   }catch(e){node.append(Object.assign(document.createElement('span'),{textContent:'Diagram unavailable',className:'muted'}));}
  }
 }
}
