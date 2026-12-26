import {get,put,segment,unwrapPage} from './student-api.js';
import {esc,label} from './student-player.js?v=20261124-1';

const kinds=['full','subject','topic','pyq','expert'];
const icons=['tests','target','layers','clock','trophy'];

export function mountCenter({ctx,frame,H,icon,notify,navigate,live,initialType,initialPage}){
 const C=(key,values)=>H('center_'+key,values);
 const t=(key,values)=>esc(C(key,values));
 const examName=exam=>label(exam,ctx.lang);
 let slug=ctx.exam?.slug||'',kind=live?'live':kinds.includes(initialType)?initialType:'',page=initialPage||1,epoch=0,timer,access='all',sort='newest';
 let subject='',topic='',tree=null,treeSlug='',treeRequest=0,treeError=false;
 const action=(name,text,value='',cls='')=>
  `<button type="button" class="btn ${cls}" data-center="${name}" data-id="${esc(value)}">${esc(text)}</button>`;
 frame(`<section id="tc">
   <div class="tc-target row between"></div>
   <label class="tc-search">${icon('search')}<input type="search" maxlength="90" placeholder="${t('search')}" aria-label="${t('search')}" aria-describedby="tc-help"></label>
   <small class="muted" id="tc-help">${t('search_note')}</small>
   <div class="tc-modes"></div><div class="tc-types" role="group" aria-label="${t('categories')}"></div>
   <div class="tc-scope" hidden></div>
   <div class="row between"><h2>${esc(H('choose'))}</h2>${action('refresh',C('refresh'))}</div>
   <div class="tc-exams"></div>
   <section class="tc-results" aria-live="polite" tabindex="-1"></section>
 </section>`,H('center'));
 const root=document.getElementById('tc'),find=sel=>root.querySelector(sel);
 const input=find('input'),results=find('.tc-results'),cards=find('.tc-exams');
 const selected=()=>ctx.exams.find(e=>e.slug===slug);
 const scope=find('.tc-scope');
 function options(rows,prompt,current){
   return `<option value="">${t(prompt)}</option>`+rows.map(row=>
     `<option value="${Number(row.id)}" ${String(row.id)===current?'selected':''}>${esc(label(row,ctx.lang))}</option>`).join('');
 }
 function resetScope(){subject='';topic='';tree=null;treeRequest++;treeError=false;}
 function filters(){
   const scoped=['subject','topic'].includes(kind)&&selected();
   scope.hidden=!scoped;
   if(!scoped){scope.replaceChildren();return true;}
   if(treeSlug!==slug){resetScope();treeSlug=slug;}
   if(treeError){scope.innerHTML=t('failed')+action('retry',H('retry'));return false;}
   if(!tree){
     scope.textContent=H('loading');
     const ticket=++treeRequest;
     get('/exams/'+segment(slug)+'/syllabus').then(data=>{
       if(!root.isConnected||ticket!==treeRequest)return;
       tree=data.syllabus?.subjects||[];update();
     }).catch(()=>{if(ticket===treeRequest){treeError=true;update();}});
     return false;
   }
   const active=tree.find(row=>String(row.id)===subject);
   const topics=(active?.masters||[]).flatMap(row=>row.categories||[]);
   scope.innerHTML=`<label>${t('subject_name')}<select id="tc-subject">${options(tree,'pick_subject',subject)}</select></label>`;
   if(kind==='topic'&&active){
     scope.innerHTML+=`<label>${t('topic_name')}<select id="tc-topic">${options(topics,'pick_topic',topic)}</select></label>`;
     if(!topics.length)scope.innerHTML+='<small>'+t('no_topics')+'</small>';
   }
   return !!active&&(kind==='subject'||topics.some(row=>String(row.id)===topic));
 }
 scope.addEventListener('change',e=>{
   if(e.target.id==='tc-subject'){subject=e.target.value;topic='';}
   else if(e.target.id==='tc-topic')topic=e.target.value;
   page=1;update();
 });
 function render(){
   const query=input.value.trim().toLowerCase();
   find('.tc-target').innerHTML=`<div><small>${t('selected')}</small><strong>${esc(ctx.exam?examName(ctx.exam):H('choose'))}</strong></div><div class="row">${action('change',C('change'))}<a href="#/notifications" aria-label="${esc(H('notifications'))}">${icon('alert')}</a></div>`;
   find('.tc-modes').innerHTML=['mock','live'].map(m=>`<button type="button" data-center="${m}" aria-pressed="${(m==='live')===(kind==='live')}">${t(m+'_tab')}</button>`).join('');
   find('.tc-types').innerHTML=kinds.map((key,i)=>`<button type="button" data-center="type" data-id="${key}" aria-pressed="${key===kind}">${icon(icons[i])}<span>${t(key)}</span>${key==='expert'?`<small>${t('premium')}</small>`:''}</button>`).join('');
   cards.innerHTML=ctx.exams.filter(e=>[e.name_hi,e.name_en,e.slug].some(v=>String(v||'').toLowerCase().includes(query))).map(e=>{
     const target=e.slug===ctx.exam?.slug;
     const logo=[1,2,3,4,5].includes(Number(e.logo_id))?`<img src="./assets/exam-logos/${Number(e.logo_id)}.png" width="44" height="44" alt="">`:icon('exams');
     return `<article class="panel" data-viewing="${e.slug===slug}"><div class="row">${logo}<div><strong>${esc(examName(e))}</strong>
      <small>${t('version',{version:e.version??'—'})}</small></div></div>
      <div class="row">${target?`<span class="tag green">${t('selected')} ✓</span>`:action('target',C('set'),e.slug)}
      <a class="btn" href="#/syllabus/${segment(e.slug)}">${t('syllabus')}</a>${action('browse',C('browse'),e.slug,'primary')}</div></article>`;
   }).join('')||`<p>${ctx.exams.length?t('none'):esc(H('no_exams'))}</p>`;
 }
 function update(delay=0,focus=false){
   render();
   clearTimeout(timer);
   const id=++epoch,exam=selected(),query=input.value.trim();
   const ready=filters();
   if(!exam){results.textContent=C('choose_first');if(focus)input.focus();return;}
   if(!ready){
     results.textContent=C(subject?'topic_hint':'subject_hint');
     if(focus)scope.scrollIntoView({block:'center'});
     return;
   }
   results.innerHTML=`<div class="tc-list-head"><h2>${t('showing',{exam:examName(exam)})}</h2><label>${t('filter')}<select data-center-select="access"><option value="all" ${access==='all'?'selected':''}>${t('filter_all')}</option><option value="free" ${access==='free'?'selected':''}>${t('filter_free')}</option><option value="premium" ${access==='premium'?'selected':''}>${t('filter_premium')}</option></select></label><label>${t('sort')}<select data-center-select="sort"><option value="newest" ${sort==='newest'?'selected':''}>${t('sort_newest')}</option><option value="oldest" ${sort==='oldest'?'selected':''}>${t('sort_oldest')}</option></select></label></div><div>${esc(H('loading'))}</div>`;
   if(focus){results.focus({preventScroll:true});results.scrollIntoView({block:'start'});}
   timer=setTimeout(async()=>{
     if(!root.isConnected||id!==epoch)return;
     const params=new URLSearchParams({page:String(page),per_page:'12',mode:kind==='live'?'live':'mock',access,sort});
     if(kind && kind!=='live')params.set('type',kind);
     if(kind==='subject'||kind==='topic')params.set('subject_id',subject);
     if(kind==='topic')params.set('topic_id',topic);
     if(query)params.set('q',query);
     const path='/student/exams/'+segment(exam.slug)+'/mocks?'+params.toString().replaceAll('+','%20').replaceAll('*','%2A');
     const box=results.querySelector(':scope > div:last-child');
     try{
       const [list,access]=await Promise.all([get(path),get('/billing/entitlement')]);
       if(id!==epoch||!root.isConnected)return;
       const data=unwrapPage(list);
       if(typeof access?.premium!=='boolean')throw Error();
       box.innerHTML=data.items.map(item=>{
         const paid=item.type==='expert'||item.premium_only||!item.is_free;
         const locked=paid&&!access.premium;
         const resume=item.attempt_state==='resume'&&item.attempt_id;
         const done=item.attempt_state==='completed'&&item.attempt_id;
         const controls=resume?action('resume',C('resume'),item.attempt_id,'primary'):
           done?`<div><small>✓ ${t('completed')}</small>${action('result',C('result'),item.attempt_id,'primary')}${item.can_retry&&!locked?action('instructions',C('retry_test'),item.id):''}</div>`:
           locked?action('unlock',C('unlock')):action('instructions',C('instructions'),item.id,'primary');
         const logo=[1,2,3,4,5].includes(Number(exam.logo_id))?`<img src="./assets/exam-logos/${Number(exam.logo_id)}.png" width="48" height="48" alt="">`:icon('exams');
         return `<article class="panel tc-test-card"><div class="tc-test-logo">${logo}</div><div class="tc-test-title"><strong>${esc(label(item,ctx.lang))}</strong><small>${t(paid?'premium':'free')}</small></div><div class="tc-test-meta"><span>${icon('tests')} ${t('info',{count:item.question_count,minutes:Math.round(item.duration_seconds/60)})}${item.total_marks!=null?' · '+t('marks',{marks:item.total_marks}):''}</span></div><div class="tc-test-action">${controls}</div></article>`;
       }).join('')||`<p>${t('no_tests')}</p>`;
       if(data.last_page>1)box.innerHTML+=`<div class="row">${page>1?action('previous',C('previous')):''}${t('page',{current:page,total:data.last_page})}${page<data.last_page?action('next',C('next')):''}</div>`;
     }catch{if(id===epoch)box.innerHTML=t('failed')+' '+action('retry',H('retry'));}
   },delay);
 }
 input.addEventListener('input',()=>{page=1;update(320);});
 root.addEventListener('change',event=>{const select=event.target.closest('[data-center-select]');if(!select)return;if(select.dataset.centerSelect==='access')access=select.value;else sort=select.value;page=1;update();});
 let saving=false;
 root.addEventListener('click',async event=>{
   const button=event.target.closest('[data-center]');
   if(!button||saving)return;
   const {center,id}=button.dataset;
   if(center==='resume')return navigate('play/mock/'+segment(id));
   if(center==='result')return navigate('result/mock/'+segment(id));
   if(center==='retry'&&treeError)resetScope();
   if(center==='instructions')return navigate('instructions/'+segment(id)+'/'+segment(slug));
   if(center==='unlock')return navigate('plans');
   if(center==='change'){input.value='';page=1;update();return input.focus();}
   if(center==='refresh'||center==='target'){
     saving=true;button.disabled=true;
     try{
       if(center==='target'){
         const user=await put('/auth/exam-preferences',{exam_slug:id});
         if(!root.isConnected){
           if(ctx.user?.id && ctx.user.id===user?.id){ctx.user=user;ctx.exam=ctx.exams.find(e=>e.slug===id);}
           return;
         }
         ctx.user=user;ctx.exam=ctx.exams.find(e=>e.slug===id);slug=id;notify(C('updated'));
       }else{
         const exams=await get('/exams');
         if(!root.isConnected)return;
         ctx.exams=exams;ctx.exam=exams.find(e=>e.slug===ctx.exam?.slug)||null;
         if(!selected())slug=ctx.exam?.slug||'';
       }
     }catch{notify(C('failed'),true);return;}
     finally{saving=false;button.disabled=false;}
   }
   if(['browse','target','refresh','type','mock','live'].includes(center))resetScope();
   if(center==='browse'||center==='target'){slug=id;input.value='';}
   if(center==='type')kind=id;
   if(center==='mock'||center==='live')kind=center==='live'?'live':'';
   if(center==='next')page++;else if(center==='previous')page--;else if(center!=='retry')page=1;
   update(0,['browse','next','previous','type','live','mock'].includes(center));
 });
 update();
}
