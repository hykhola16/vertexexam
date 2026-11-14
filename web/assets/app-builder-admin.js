(()=>{'use strict';
const $=id=>document.getElementById(id);
const fmtDateTime=value=>window.VertexDateTime.format(value);
const state={base:'',token:'',me:null,catalog:[],spec:null,screen:'HOME',doc:null,saved:null,revision:0,liveVersion:0,
  history:[],selected:'welcome',view:'screens',device:'phone',lang:'hi',audience:'all',inspector:'properties',dirty:false,
  undo:[],redo:[],loading:false,shellVersion:0,shellPublishedRevision:null,shellApiAvailable:false,theme:{accent:'#2858d7',radius:12},globals:{},releaseList:[],media:[],mediaBlobs:new Map()};
const ROUTES=['HOME','CENTER','MOCKS','WEAKNESS','PRACTICE','RECOVERY','REVISION','ANALYTICS','HISTORY','BOOKMARKS','PROFILE','NOTIFICATIONS','SETTINGS','PLANS'];
const COLOR_MAP={primary:'#2858d7',secondary:'#64748b',teal:'#0d9488',indigo:'#4338ca',neutral:'#374151'};
const PRESENTATION_STYLES={
  default:{variant:'card',accent:'primary',density:'balanced',align:'start',paddingDp:12,radiusDp:12},
  compact:{variant:'outlined',accent:'neutral',density:'compact',align:'start',paddingDp:8,radiusDp:8},
  premium:{variant:'filled',accent:'indigo',density:'spacious',align:'center',paddingDp:16,radiusDp:20},
  minimal:{variant:'flat',accent:'teal',density:'balanced',align:'start',paddingDp:12,radiusDp:4},
};
const RULE_DEFAULT={audience:'all',device:'all',language:'all'};
const CONTENT_DEFAULT={titleHi:'',titleEn:'',subtitleHi:'',subtitleEn:''};
function upgradeDraft(doc,spec){
  if(!doc||doc.schemaVersion!==1||doc.screenId==='HOME')return doc;
  const wmap=new Map((spec?.widgets||[]).map(w=>[w.id,w]));
  return {schemaVersion:2,screenId:doc.screenId,settings:doc.settings,
    widgets:doc.widgets.map(w=>({id:w.id,visible:w.visible,content:{...CONTENT_DEFAULT,titleHi:wmap.get(w.id)?.label||w.id,titleEn:wmap.get(w.id)?.label||w.id},
      style:{...PRESENTATION_STYLES.default},visibilityRule:{...RULE_DEFAULT},dataSource:'sample',mediaId:null}))};
}
const selectOptions=(items,current)=>items.map(v=>'<option value="'+html(v)+'"'+(v===current?' selected':'')+'>'+html(title(v))+'</option>').join('');
function widgetStyle(w){
  const st=w.style||PRESENTATION_STYLES.default;
  const padding=Number.isInteger(st.paddingDp)?Math.max(0,Math.min(st.paddingDp,32)):12;
  const radius=Number.isInteger(st.radiusDp)?Math.max(0,Math.min(st.radiusDp,32)):12;
  const color=COLOR_MAP[st.accent]||COLOR_MAP.primary;
  const variant=['card','flat','outlined','filled'].includes(st.variant)?st.variant:'card';
  const spacing=st.density==='compact'?3:st.density==='spacious'?14:8;
  const alignment=['start','center','end'].includes(st.align)?st.align:'start';
  return 'padding:'+padding+'px;border-radius:'+radius+'px;border:'+(variant==='flat'?'0':variant==='outlined'?'2px solid '+color:'1px solid #dce5f3')+';'+
    'background:'+(variant==='filled'?color+'1a':'#fff')+';border-left:'+(variant==='card'?'4px solid '+color:'')+';'+
    'text-align:'+({'start':'left','center':'center','end':'right'}[alignment])+';margin-bottom:'+spacing+'px';
}
function widgetShown(w){
  const v=w.visibilityRule||RULE_DEFAULT;
  return Boolean(w.visible)&& (v.language==='all'||v.language===state.lang) &&
    (v.audience==='all'||v.audience===state.audience) &&
    (v.device==='all'||(v.device==='compact'&&state.device!=='tablet')||(v.device==='expanded'&&state.device==='tablet'));
}
function currentWidget(){return state.doc?.widgets?.find(w=>w.id===state.selected)||null;}
const NATIVE_SLOTS=['home_exam_picker','home_active_mocks','home_continue_learning','home_learning_tools'];
const PROTECTED=['home_exam_picker','home_active_mocks'];
const NODE_TYPES=['hero','section','text','exam_card','divider','spacer','native_slot'];
const deepcopy=x=>JSON.parse(JSON.stringify(x));
const html=x=>String(x??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const cap=s=>s.slice(0,1).toUpperCase()+s.slice(1);
const can=p=>Boolean(state.me?.permissions?.includes(p));
const title=x=>String(x??'').replace(/_/g,' ').replace(/\b\w/g,c=>c.toUpperCase());
const findSpec=id=>state.catalog.find(s=>s.screenId===id);
const nativemode=()=>state.screen==='HOME';
const protectedMode=()=>!nativemode() && (state.spec?.mode==='native'||state.screen==='INSTRUCTIONS');
const asMessage=e=>String(e?.message||e||'Unexpected error');
function notice(text,err=false){const el=$('connection');el.textContent=text;el.classList.toggle('error',err);el.hidden=false;clearTimeout(notice.timer);notice.timer=setTimeout(()=>{if(state.token)el.hidden=true;},6500);}
async function api(path,method='GET',payload){
  if(!state.base||!state.token)throw Error('Sign in through the secure admin console.');
  const headers={Accept:'application/json',Authorization:'Bearer '+state.token};
  if(payload!==undefined)headers['Content-Type']='application/json';
  const res=await fetch(state.base+'/api/v1/admin/dynamic-app/'+path,{method,headers,credentials:'omit',
    body:payload===undefined?undefined:JSON.stringify(payload)});
  let json;try{json=await res.json();}catch{throw Error('Backend sent invalid JSON ('+res.status+').');}
  if(!res.ok||json.ok===false){const details=json.errors?Object.values(json.errors).flat().join(' · '):'';throw Error(details||json.message||json.error||('HTTP '+res.status));}
  return json.data??json;
}
async function adminMe(){const res=await fetch(state.base+'/api/v1/admin/me',{headers:{Accept:'application/json',Authorization:'Bearer '+state.token},credentials:'omit'});if(!res.ok)throw Error('Admin session unauthorized.');const obj=await res.json();return obj.data??obj;}
function changeView(view){state.view=view;document.querySelectorAll('[data-view]').forEach(b=>b.classList.toggle('selected',b.dataset.view===view));
  $('workspace').hidden=view!=='screens';$('misc-workspace').hidden=view==='screens';updateHead();
  if(view==='screens'){renderScreens();renderPreview();renderInspector();renderPalette();}
  else if(view==='media')renderMediaStudio().catch(e=>notice(asMessage(e),true));
  else if(view==='theme')renderTheme().catch(e=>notice(asMessage(e),true));else if(view==='navigation')renderNavigation().catch(e=>notice(asMessage(e),true));else if(view==='components')renderComponentLibrary();else if(view==='templates')renderTemplates().catch(e=>notice(asMessage(e),true));else if(view==='releases')renderReleaseCenter().catch(e=>notice(asMessage(e),true));else renderGuide();}
function updateHead(){
  $('screen-crumb').textContent=state.view==='screens'?(state.spec?.title||'All App Screens'):title(state.view);
  const status=nativemode()?'HOME · Native pilot':(!state.spec?.shellCapability?'Protected Native · Theme only':(state.shellPublishedRevision===null?'Native widgets · Not published':'Native presentation · Published*'));
  $('status-chip').textContent=(state.dirty?'● Unsaved · ':'')+status;
  $('status-chip').className='status-chip'+(state.dirty?' dirty':nativemode()?'':' staged');
  $('draft-info').textContent='Draft rev '+state.revision+' · '+(nativemode()?'Published HOME v'+state.liveVersion:'Screen bundle v'+state.shellVersion)+(state.dirty?' · Unsaved changes':'');
  $('compat-info').textContent=nativemode()?'HOME V1 · min Android versionCode 36':(state.spec?.shellCapability?'V4 Native Presentation · Android versionCode 38+ · protected actions preserved':'Protected Native Core · theme only');
  const edit=can('dynamic_app.manage')&&state.view==='screens'&&Boolean(state.doc)&&!state.loading;
  $('save').disabled=!edit||!state.dirty;
  $('validate').disabled=!edit||(!nativemode()&&!state.shellApiAvailable);
  $('publish').disabled=!can('dynamic_app.publish')||state.view!=='screens'||(!nativemode()&&!state.shellApiAvailable)||state.dirty||state.revision<1||state.loading;
  $('publish').textContent=nativemode()?'Publish HOME':'Publish Native Design';
  $('preview-ticket').disabled=!can('dynamic_app.manage')||state.view!=='screens'||state.dirty||state.revision<1||state.loading;
  $('undo').disabled=!edit||!state.undo.length;$('redo').disabled=!edit||!state.redo.length;
}
function makeNode(type){const id='node_'+Math.random().toString(36).slice(2,10);const base={type,id};
  if(type==='section')return {...base,titleHi:'नया सेक्शन',titleEn:'New section',children:[]};
  if(type==='hero')return {...base,titleHi:'नई तैयारी',titleEn:'New heading',subtitleHi:'यह विवरण बदलें',subtitleEn:'Edit this description'};
  if(type==='text')return {...base,titleHi:'नया टेक्स्ट',titleEn:'New text'};
  if(type==='exam_card')return {...base,titleHi:'नया कार्ड',titleEn:'New card',subtitleHi:'अपना विवरण',subtitleEn:'Card description',action:{type:'navigate',route:'CENTER'}};
  if(type==='spacer')return {...base,heightDp:12};
  if(type==='native_slot'){const existing=new Set();traverse(state.doc.layout,x=>{if(x.type==='native_slot')existing.add(x.slot)});
    const next=NATIVE_SLOTS.find(s=>!existing.has(s));if(!next)throw Error('All 4 native slots are already present.');return {...base,slot:next};}
  return base;
}
function traverse(node,fn,parent=null){fn(node,parent);for(const child of node.children||[])traverse(child,fn,node);}
function lookup(id){if(!nativemode()||!state.doc)return null;let found=null;
  traverse(state.doc.layout,(node,parent)=>{if(node.id===id){const idx=parent?.children?.findIndex(n=>n===node)??-1;found={node,parent,index:idx};}});return found;}
function updateCaps(){if(!nativemode())return;const names=new Set();traverse(state.doc.layout,n=>{names.add(n.type+'.v1');if(n.type==='exam_card')names.add('navigate.v1');});
  // Keep the declared native capabilities aligned with the actual component tree.
  state.doc.requiredCapabilities=['vertical_list.v1','hero.v1','section.v1','exam_card.v1','native_slot.v1','navigate.v1','text.v1','divider.v1','spacer.v1'].filter(k=>names.has(k));}
function mark(before){if(!can('dynamic_app.manage'))return;state.undo.push(before||deepcopy(state.doc));if(state.undo.length>50)state.undo.shift();state.redo=[];
  state.dirty=JSON.stringify(state.doc)!==JSON.stringify(state.saved);updateHead();renderPreview();}
function alter(change){if(!can('dynamic_app.manage'))return;const before=deepcopy(state.doc);change();if(nativemode())updateCaps();mark(before);}
function undo(){if(!state.undo.length)return;state.redo.push(deepcopy(state.doc));state.doc=state.undo.pop();state.dirty=JSON.stringify(state.doc)!==JSON.stringify(state.saved);renderAll();}
function redo(){if(!state.redo.length)return;state.undo.push(deepcopy(state.doc));state.doc=state.redo.pop();state.dirty=JSON.stringify(state.doc)!==JSON.stringify(state.saved);renderAll();}
function renderAll(){renderScreens();renderPreview();renderInspector();renderPalette();updateHead();}
async function loadScreen(id){if(!findSpec(id))throw Error('Unknown Android screen.');
  if(state.dirty&&!confirm('Unsaved changes will be discarded. Switch screens?'))return;
  state.loading=true;state.screen=id;state.spec=findSpec(id);state.doc=null;state.selected=id==='HOME'?'welcome':'';state.shellVersion=0;state.shellPublishedRevision=null;state.shellApiAvailable=false;
  state.undo=[];state.redo=[];state.dirty=false;updateHead();renderScreens();
  try{
    const data=await api(id==='HOME'?'screens/HOME':'builder/screens/'+encodeURIComponent(id));
    state.doc=upgradeDraft(deepcopy(data.document),state.spec);state.saved=deepcopy(state.doc);
    state.revision=Number(id==='HOME'?data.draftRevision:data.revision)||0;
    state.history=data.revisions||data.history||[];
    if(id==='HOME')state.liveVersion=Number(data.currentReleaseVersion)||0;
    else {
      state.selected=state.doc.widgets?.[0]?.id||'';
      const status=await api('builder/presentations/'+encodeURIComponent(id)).catch(()=>null);
      state.shellApiAvailable=Boolean(status && state.spec?.shellCapability);
      state.shellVersion=Number(status?.activeReleaseVersion)||0;
      state.shellPublishedRevision=status?.publishedRevision??null;
    }
    $('workspace-banner').textContent=id==='HOME'
      ?'HOME Native V1 — केवल valid components, approved routes और required slots Publish हो सकते हैं। Android HOME Sync opt-in build property और वास्तविक device testing के बाद ही चालू होगा।'
      :(state.spec?.functionalSlotIntegration?'Native V4 / v3 Renderer — इस Screen के असली Compiled Cards, Sections, Charts/Filters का सुरक्षित क्रम और Style बदलेगा। जरूरी Native Actions हमेशा दिखेंगे; Exam/Billing Logic नहीं बदलेगा।':state.screen==='PLANS'?'Plans — Billing Product IDs, Prices और Purchase Verification Native Google Play/Backend से आते हैं। अभी केवल सुरक्षित Presentation Cards बदलेंगे।':state.spec?.shellCapability?'Native Presentation — Design Cards, Images और Approved Data Display; सभी Original Functional Slots का Reordering अभी उपलब्ध नहीं।':'Protected Native — केवल Approved Theme Color; OTP/Player/Billing controls नहीं बदलेंगे।');
    $('workspace-banner').className='workspace-banner'+(id==='HOME'?' good':'');
    renderAll();
  }catch(e){state.doc=null;notice(asMessage(e),true);renderAll();}finally{state.loading=false;updateHead();}
}
function renderScreens(){const list=$('screen-list');const search=$('search-screen').value.trim().toLowerCase();let last='';let count=0;list.replaceChildren();
  for(const spec of state.catalog){if(search&&!([spec.title,spec.screenId,spec.group].join(' ').toLowerCase().includes(search)))continue;
    count++;if(last!==spec.group){const group=document.createElement('div');group.className='screen-group';group.textContent=spec.group;list.append(group);last=spec.group;}
    const b=document.createElement('button');b.type='button';b.className='screen-button'+(state.screen===spec.screenId?' selected':'');
    b.innerHTML='<span class="screen-symbol">'+(spec.nativePublishing?'◆':spec.mode==='native'?'▣':'▤')+'</span><span><strong>'+html(spec.title)+'</strong><small>'+html(spec.screenId)+' · '+html(spec.mode)+'</small></span><span class="mode-mark">'+(spec.nativePublishing?'LIVE*':'●')+'</span>';
    b.addEventListener('click',()=>loadScreen(spec.screenId));list.append(b);
  }
  $('screen-count').textContent=String(count)+' / 28';$('canvas-title').textContent=(state.spec?.title||'Screen')+' Preview';
}
function nodeLabel(node){const lang=state.lang==='hi'?'Hi':'En';return node['title'+lang]||node['title'+(lang==='Hi'?'En':'Hi')]||title(node.id);}
function nodeSubtitle(node){const lang=state.lang==='hi'?'Hi':'En';return node['subtitle'+lang]||node['subtitle'+(lang==='Hi'?'En':'Hi')]||'';}
function nodeHTML(node,root=false){const type=node.type,selected=state.selected===node.id?' selected':'';const meta='data-node="'+html(node.id)+'" draggable="'+(!root&&can('dynamic_app.manage')?'true':'false')+'"';
  if(type==='vertical_list')return '<div class="ui-node root" '+meta+'>'+(node.children||[]).map(c=>nodeHTML(c)).join('')+'</div>';
  if(type==='section')return '<div class="ui-node section'+selected+'" '+meta+'><strong>'+html(nodeLabel(node))+'</strong>'+(node.children||[]).map(c=>nodeHTML(c)).join('')+'</div>';
  if(type==='hero')return '<div class="ui-node hero'+selected+'" '+meta+'><strong>'+html(nodeLabel(node))+'</strong><p>'+html(nodeSubtitle(node))+'</p></div>';
  if(type==='exam_card')return '<div class="ui-node card'+selected+'" '+meta+'><span class="card-arrow">›</span><strong>'+html(nodeLabel(node))+'</strong><p>'+html(nodeSubtitle(node))+'</p></div>';
  if(type==='text')return '<div class="ui-node txt'+selected+'" '+meta+'>'+html(nodeLabel(node))+'</div>';
  if(type==='native_slot')return '<div class="ui-node slot'+selected+(PROTECTED.includes(node.slot)?' locked':'')+'" '+meta+'>◇ &nbsp; Native '+html(title(node.slot))+(PROTECTED.includes(node.slot)?' · Protected':'')+'<br><small>Real data shown in Android app only</small></div>';
  if(type==='spacer')return '<div class="ui-node spacer'+selected+'" '+meta+' style="height:'+Math.max(0,Math.min(64,Number(node.heightDp)||0))+'px">'+html(node.heightDp)+'dp spacer</div>';
  return '<div class="ui-node divider'+selected+'" '+meta+'></div>';
}
function renderPreview(){if(!state.doc)return;$('phone').className='phone device-'+state.device;
  $('phone').style.setProperty('--accent',state.theme.accent);
  $('appbar-subtitle').textContent=state.lang==='hi'?'बेहतर तैयारी':'Prepare Smarter';
  if(nativemode())$('phone-content').innerHTML=nodeHTML(state.doc.layout,true);
  else if(protectedMode()) {
    const color=COLOR_MAP[state.doc.settings.accent]||COLOR_MAP.primary;
    $('phone-content').innerHTML='<div class="ui-node hero" style="border-color:'+color+';background:'+color+'15"><strong>'+html(state.spec.title)+'</strong><p>Protected native theme preview only</p></div>'+
      '<div class="ui-node card" style="border-left:4px solid '+color+';padding:16px">The native '+html(state.screen)+' form, controls and session logic remain compiled and cannot be hidden or reordered here.</div>';
  } else{
    const cfg=state.doc.settings||{};const heading=cfg[state.lang==='hi'?'titleHi':'titleEn']||state.spec?.title;
    const subtitle=cfg[state.lang==='hi'?'subtitleHi':'subtitleEn']||'';
    const previewColor=COLOR_MAP[cfg.accent]||COLOR_MAP.primary;
    const density=cfg.layoutPreset==='compact'?4:cfg.layoutPreset==='spacious'?18:9;
    const visible=(state.doc.widgets||[]).filter(widgetShown);
    $('phone-content').innerHTML='<div class="ui-node hero" style="border-color:'+previewColor+'30;background:'+previewColor+'17"><strong style="color:'+previewColor+'">'+html(heading)+'</strong><p>'+html(subtitle)+'</p></div>'+
      visible.map(w=>{
        const localized=w.content?.[state.lang==='hi'?'titleHi':'titleEn']||state.spec?.widgets.find(x=>x.id===w.id)?.label||w.id;
        const sub=w.content?.[state.lang==='hi'?'subtitleHi':'subtitleEn']||'Preview design text — no real student data';
        return '<div draggable="'+can('dynamic_app.manage')+'" class="ui-node card'+(state.selected===w.id?' selected':'')+'" data-widget="'+html(w.id)+'" style="'+widgetStyle(w)+';margin-top:'+density+'px">'+(w.mediaId?'<img class="builder-media-img" data-media-preview="'+Number(w.mediaId)+'" alt="Staged design asset">':'')+'<strong>'+html(localized)+'</strong><p>'+html(sub)+'</p><small class="binding-tag">'+html(w.dataSource==='sample'?'Sample preview':w.dataSource+' · live count where supported')+'</small></div>';}).join('')+
      (!visible.length?'<p class="tiny">No preview sections match current language/device/audience.</p>':'');
    loadMediaPreviews();
  }

}
async function getMediaBlobUrl(id){
  if(state.mediaBlobs.has(id))return state.mediaBlobs.get(id);
  const response=await fetch(state.base+'/api/v1/admin/dynamic-app/builder/media/'+id+'/image',{
    headers:{Authorization:'Bearer '+state.token,Accept:'image/png,image/jpeg,image/webp'},credentials:'omit'});
  if(!response.ok)throw Error('Private asset preview failed ('+response.status+').');
  const blob=await response.blob();if(!['image/png','image/jpeg','image/webp'].includes(blob.type))throw Error('Unexpected media response type.');
  const url=URL.createObjectURL(blob);state.mediaBlobs.set(id,url);return url;
}
function loadMediaPreviews(){
  document.querySelectorAll('[data-media-preview]').forEach(el=>{
    const id=Number(el.dataset.mediaPreview);if(!Number.isInteger(id)||id<1)return;
    getMediaBlobUrl(id).then(src=>{if(el.isConnected)el.src=src;}).catch(()=>{el.alt='Image unavailable';});
  });
}
function stageField(ctrl){const val=state.doc.settings[ctrl.key];if(ctrl.type==='boolean')return '<div class="form-field"><label><input type="checkbox" data-setting="'+html(ctrl.key)+'"'+(val?' checked':'')+' '+(!can('dynamic_app.manage')?'disabled':'')+'> '+html(ctrl.label)+'</label><small>'+html(ctrl.helpHi||'Design-only; no change to native behavior.')+' · Suggested: '+html(ctrl.recommended||'On')+'</small></div>';
  if(ctrl.type==='enum')return '<div class="form-field"><label for="field-'+html(ctrl.key)+'">'+html(ctrl.label)+'</label><select id="field-'+html(ctrl.key)+'" data-setting="'+html(ctrl.key)+'" '+(!can('dynamic_app.manage')?'disabled':'')+'>'+ctrl.values.map(v=>'<option value="'+html(v)+'"'+(v===val?' selected':'')+'>'+html(title(v))+'</option>').join('')+'</select><small>'+html(ctrl.helpHi||'Approved preset.')+' · Suggested: '+html(ctrl.recommended||'balanced')+'</small></div>';
  return '<div class="form-field"><label for="field-'+html(ctrl.key)+'">'+html(ctrl.label)+'</label><input id="field-'+html(ctrl.key)+'" type="text" maxlength="'+ctrl.limit+'" data-setting="'+html(ctrl.key)+'" value="'+html(val)+'" '+(!can('dynamic_app.manage')?'disabled':'')+'><small>'+html(ctrl.helpHi||'Use concise text.')+' · Maximum '+ctrl.limit+' characters.</small></div>';
}
function renderInspector(){if(!state.doc)return;for(const [name,id]of [['properties','tab-properties'],['design','tab-design'],['data','tab-data'],['compare','tab-compare'],['layers','tab-layers'],['history','tab-history']])$(id).classList.toggle('selected',state.inspector===name);
  const out=$('inspector-content');
  if(state.inspector==='history'){out.innerHTML='<h2>Draft History</h2><p class="tiny">Revision restore loads a previous snapshot into the editor. Save Draft to create a new revision; it does not change published app UI.</p>'+
    (state.history.length?state.history.map(r=>'<div class="history-entry"><strong>Revision '+html(r.revision)+'</strong><small>'+html(r.created_at||'')+' · '+html(r.note||'No note')+'</small><button type="button" class="btn outline" data-history="'+r.revision+'">Load for review</button></div>').join(''):'<p class="tiny">No saved revisions yet.</p>');return;}
  if(state.inspector==='layers'){
    if(nativemode()){let indent=0;const rows=[];function run(node,depth){rows.push('<div style="padding-left:'+Math.min(depth*11,55)+'px"><button type="button" class="layer-button'+(node.id===state.selected?' selected':'')+'" data-select="'+html(node.id)+'"><span class="layer-label">'+html(title(node.type))+' · '+html(node.id)+'</span><span>↗</span></button></div>');for(const c of node.children||[])run(c,depth+1);}run(state.doc.layout,0);
      out.innerHTML='<h2>Native Component Tree</h2><p class="tiny">Select layers to edit. Drag cards inside the same section, or use the Move controls.</p>'+rows.join('');
    }else{out.innerHTML='<h2>Screen Sections</h2><p class="tiny">Reorder visually. Required native sections cannot be hidden.</p>'+state.doc.widgets.map((w,i)=>{
      const spec=state.spec.widgets.find(x=>x.id===w.id);return '<div class="history-entry"><strong>'+html(spec?.label||w.id)+'</strong><small>'+html(w.id)+(spec?.required?' · Protected':'')+'</small><div class="layer-actions"><button data-widget-move="'+html(w.id)+'" data-dir="-1" '+(i===0?'disabled':'')+'>↑</button><button data-widget-move="'+html(w.id)+'" data-dir="1" '+(i===state.doc.widgets.length-1?'disabled':'')+'>↓</button><button data-widget-visible="'+html(w.id)+'" '+(spec?.required?'disabled':'')+'>'+(w.visible?'Hide':'Show')+'</button></div></div>';}).join('');}
    return;
  }
  if(protectedMode()) {
    const accent=state.doc.settings.accent;
    out.innerHTML='<h2>Protected Native Core</h2><p class="tiny">Only this approved theme token can be published to Android v38+. OTP, scoring, timer, consent, navigation, identity and billing screens stay compiled. All other design draft values remain private and do not affect live users.</p>'+ 
      '<div class="form-field"><label>Approved Native Theme Accent</label><select data-setting="accent">'+selectOptions(Object.keys(COLOR_MAP),accent)+'</select><small>Recommended: primary. No arbitrary CSS or JavaScript is accepted.</small></div>'+
      '<div class="form-field"><label>Layout Density (draft reference)</label><select disabled>'+selectOptions(['compact','balanced','spacious'],state.doc.settings.layoutPreset)+'</select><small>Currently not applied to protected native controls.</small></div>';
    return;
  }
  if(!nativemode()){
    const w=currentWidget();const specW=state.spec.widgets.find(x=>x.id===state.selected);
    const sectionHead='<p class="tiny">Native V4 · approved content, order, style, media and read-only summary widgets publish to opt-in Android versionCode 38+. Original functional UI remains protected.</p>';
    const sectionSelect='<div class="form-field"><label for="select-staged-widget">Selected Section</label><select id="select-staged-widget" data-select-widget>'+state.doc.widgets.map(it=>'<option value="'+html(it.id)+'"'+(it.id===state.selected?' selected':'')+'>'+html(state.spec.widgets.find(v=>v.id===it.id)?.label||it.id)+'</option>').join('')+'</select></div>';
    if(state.inspector==='compare'){
      const prev=state.saved||state.doc;
      const changed=state.doc.widgets.filter(w=>JSON.stringify(w)!==JSON.stringify(prev.widgets?.find(x=>x.id===w.id))).map(x=>x.id);
      const keys=Object.keys(state.doc.settings).filter(k=>state.doc.settings[k]!==prev.settings?.[k]);
      out.innerHTML='<h2>Draft Difference Review</h2>'+sectionHead+'<div class="diff-grid"><div><h3>Saved revision '+state.revision+'</h3>'+html(JSON.stringify(prev.settings,null,2))+'</div><div><h3>Current draft</h3>'+html(JSON.stringify(state.doc.settings,null,2))+'</div></div><h3>Changed screen settings</h3><p class="tiny">'+html(keys.join(', ')||'None')+'</p><h3>Changed widgets</h3><p class="tiny">'+html(changed.join(', ')||'None')+'</p><p class="tiny">This compares saved draft vs current editor, not current Android rendering.</p>';
      return;
    }
    if(state.inspector==='design'){
      if(!w){out.innerHTML='<p>Select a widget to style.</p>';return;}
      const selections=[['variant','Card appearance',['card','flat','outlined','filled'],'Recommended: Card for exam/learning sections.'],
        ['accent','Accent theme',['primary','secondary','teal','indigo','neutral'],'Recommended: primary. Color tokens only.'],
        ['density','Content density',['compact','balanced','spacious'],'Recommended: balanced for normal phones.'],
        ['align','Text alignment',['start','center','end'],'Recommended: start for Hindi/English readability.']];
      out.innerHTML='<h2>Section Design</h2>'+sectionHead+sectionSelect+'<h3>'+html(specW?.label||w.id)+'</h3>'+
        selections.map(([key,label,opts,help])=>'<div class="form-field"><label>'+label+'</label><select data-widget-style="'+key+'">'+selectOptions(opts,w.style?.[key])+'</select><small>'+html(help)+'</small></div>').join('')+
        ['paddingDp','radiusDp'].map(key=>'<div class="form-field"><label>'+html(title(key))+' (0–32dp)</label><input type="range" min="0" max="32" step="2" data-widget-style="'+key+'" value="'+(w.style?.[key]??12)+'"><small>Current: '+(w.style?.[key]??12)+'dp · Supported range 0–32dp.</small></div>').join('')+
        '<h3>Quick Style Templates</h3><div class="template-choices">'+Object.keys(PRESENTATION_STYLES).map(key=>'<button type="button" data-style-preset="'+key+'" class="btn outline">'+html(title(key))+'</button>').join('')+'</div><small class="tiny">Style templates copy allowlisted native V4 tokens. Publish the saved draft after device verification.</small>';
      return;
    }
    if(state.inspector==='data'){
      if(!w){out.innerHTML='<p>Select a widget to manage preview data.</p>';return;}
      const restricted=Boolean(specW?.required);
      out.innerHTML='<h2>Data & Visibility</h2>'+sectionHead+sectionSelect+
        '<div class="form-field"><label>Approved data reference</label><select data-widget-source>'+selectOptions(specW?.dataSources||['sample'],w.dataSource)+'</select><small>Safe symbolic adapter; Android reads only already-verified local state. Unsupported adapters show no fabricated numbers.</small></div>'+
        '<div class="form-field"><label>Staged image (private asset)</label><select data-widget-media><option value="">No image</option>'+state.media.map(m=>'<option value="'+Number(m.id)+'"'+(w.mediaId===Number(m.id)?' selected':'')+'>'+html(m.display_name)+'</option>').join('')+'</select><small>Image is private until Publish. Public Android downloads only approved, SHA-256 verified assets from the active release.</small></div>'+
        '<h3>Conditional visibility</h3>'+
        [['audience','Audience',['all','free','premium'],'Recommended: all. Does not grant feature access.'],
          ['device','Window size',['all','compact','expanded'],'Recommended: all; based on preview viewport.'],
          ['language','Language',['all','hi','en'],'Recommended: all; labels stay bilingual.']].map(([key,label,values,help])=>'<div class="form-field"><label>'+label+'</label><select data-widget-rule="'+key+'" '+(restricted?'disabled':'')+'>'+selectOptions(values,w.visibilityRule?.[key])+'</select><small>'+html(help)+(restricted?' Required native slot must remain visible.':'')+'</small></div>').join('')+
        '<p class="tiny">Preview filters simulate visibility. Real Free/Premium access must be checked by Laravel; these rules are NOT authorization.</p>';
      return;
    }
    out.innerHTML='<h2>'+html(state.spec.title)+'</h2>'+sectionHead+'<h3>Screen-wide Settings</h3>'+state.spec.options.map(stageField).join('')+
      '<hr><h3>Selected Widget Content</h3>'+sectionSelect+
      (w?['titleHi','titleEn','subtitleHi','subtitleEn'].map(k=>'<div class="form-field"><label>'+html(title(k))+'</label><input type="text" data-widget-content="'+k+'" maxlength="'+(k.startsWith('title')?100:180)+'" value="'+html(w.content?.[k]||'')+'"><small>Native section label on verified v3 builds; critical actions stay compiled. Suggested under 40 characters.</small></div>').join(''):'<p class="tiny">Select a widget to edit.</p>');
    return;
  }
  const found=lookup(state.selected)||lookup('home_root');if(!found){out.innerHTML='<p>Select a component in the preview.</p>';return;}
  const n=found.node;const locked=n.type==='native_slot'&&PROTECTED.includes(n.slot);const root=n===state.doc.layout;
  const makeText=k=>'<div class="form-field"><label>'+html(title(k))+'</label><input data-node-prop="'+html(k)+'" value="'+html(n[k]??'')+'" maxlength="180" '+(!can('dynamic_app.manage')?'disabled':'')+'><small>Maximum 180 UTF-16 characters. Text expands differently in Hindi and English.</small></div>';
  const controls=['hero','section','text','exam_card'].includes(n.type)?['titleHi','titleEn',...(['hero','exam_card'].includes(n.type)?['subtitleHi','subtitleEn']:[])].map(makeText).join(''):'';
  const action=n.type==='exam_card'?'<div class="form-field"><label>Approved navigation route</label><select data-node-route '+(!can('dynamic_app.manage')?'disabled':'')+'>'+ROUTES.map(r=>'<option value="'+r+'"'+(n.action.route===r?' selected':'')+'>'+r+'</option>').join('')+'</select><small>No arbitrary URLs, payment actions or custom API calls.</small></div>':'';
  const spacing=n.type==='spacer'?'<div class="form-field"><label>Height (0–64 dp)</label><input type="number" min="0" max="64" data-node-height value="'+html(n.heightDp)+'"></div>':'';
  const slot=n.type==='native_slot'?'<p class="tiny"><strong>Native slot:</strong> '+html(n.slot)+'<br>Android owns its content and state. Protected slots cannot be deleted.</p>':'';
  const actions='<div class="layer-actions"><button type="button" data-node-move="-1" '+(root?'disabled':'')+'>↑ Move</button><button type="button" data-node-move="1" '+(root?'disabled':'')+'>↓ Move</button><button type="button" data-node-copy '+((root||n.type==='native_slot')?'disabled':'')+'>Duplicate</button><button type="button" data-node-remove '+((root||locked)?'disabled':'')+'>Remove</button></div>';
  out.innerHTML='<h2>'+html(title(n.type))+'</h2><p class="tiny">Node ID: '+html(n.id)+(locked?' · Required native workflow':'')+'</p>'+controls+action+spacing+slot+actions;
}
function renderPalette(){const out=$('widget-palette');if(!state.doc||!nativemode()){out.innerHTML='<div class="palette-title">Native widget support</div><p class="tiny">Screen-specific layouts are staged. New widgets require Kotlin registry integration before Android publish.</p>';return;}
  out.innerHTML='<div class="palette-title">ADD NATIVE COMPONENT</div><div class="widget-chips">'+NODE_TYPES.map(t=>'<button type="button" data-add-node="'+t+'" '+(!can('dynamic_app.manage')?'disabled':'')+'>+ '+html(title(t))+'</button>').join('')+'</div><p class="tiny">Only precompiled Compose elements. New widgets require a Play Store update.</p>';
}
function addNode(type){if(!NODE_TYPES.includes(type))return;alter(()=>{const found=lookup(state.selected);const parent=found?.node?.children?found.node:found?.parent?.children?found.parent:state.doc.layout;
    const node=makeNode(type);parent.children.push(node);state.selected=node.id;});renderInspector();renderPalette();}
function removeNode(){const f=lookup(state.selected);if(!f||!f.parent||f.node.type==='native_slot'&&PROTECTED.includes(f.node.slot))return;
  alter(()=>{f.parent.children.splice(f.index,1);state.selected=f.parent.id;});renderInspector();renderPalette();}
function moveNode(delta){const f=lookup(state.selected);if(!f?.parent)return;const next=f.index+delta;if(next<0||next>=f.parent.children.length)return;
  alter(()=>{const arr=f.parent.children;[arr[f.index],arr[next]]=[arr[next],arr[f.index]];});renderInspector();}
function cloneNode(){const f=lookup(state.selected);if(!f?.parent||f.node.type==='native_slot')return;alter(()=>{
  const clone=deepcopy(f.node);function rename(n){n.id='node_'+Math.random().toString(36).slice(2,10);for(const c of n.children||[])rename(c);}rename(clone);f.parent.children.splice(f.index+1,0,clone);state.selected=clone.id;});renderInspector();}
function moveWidget(id,delta){if(nativemode())return;const i=state.doc.widgets.findIndex(w=>w.id===id),j=i+delta;if(i<0||j<0||j>=state.doc.widgets.length)return;
  alter(()=>{[state.doc.widgets[i],state.doc.widgets[j]]=[state.doc.widgets[j],state.doc.widgets[i]];});renderInspector();}
function toggleWidget(id){if(nativemode()||state.spec.widgets.find(w=>w.id===id)?.required)return;const found=state.doc.widgets.find(w=>w.id===id);if(!found)return;alter(()=>{found.visible=!found.visible;});renderInspector();}
function touchProperty(el){if(!state.doc||!can('dynamic_app.manage'))return;
  if(!nativemode()&&el.hasAttribute('data-select-widget')){state.selected=el.value;renderPreview();renderInspector();return;}
  if(!nativemode()&&(el.hasAttribute('data-widget-content')||el.hasAttribute('data-widget-style')||el.hasAttribute('data-widget-rule')||el.hasAttribute('data-widget-source')||el.hasAttribute('data-widget-media'))){
    const w=currentWidget();if(!w)return;
    const c=el.dataset.widgetContent,st=el.dataset.widgetStyle,rule=el.dataset.widgetRule;
    const value=st&&['paddingDp','radiusDp'].includes(st)?Number(el.value):el.value;
    alter(()=>{if(c)w.content[c]=value;else if(st)w.style[st]=value;else if(rule)w.visibilityRule[rule]=value;else if(el.hasAttribute('data-widget-media'))w.mediaId=value===''?null:Number(value);else w.dataSource=value;});return;
  }

  if(el.dataset.setting){const key=el.dataset.setting;const c=state.spec.options.find(v=>v.key===key);if(!c)return;const value=c.type==='boolean'?el.checked:el.value;if(state.doc.settings[key]===value)return;alter(()=>state.doc.settings[key]=value);return;}
  const f=lookup(state.selected);if(!f)return;
  if(el.dataset.nodeProp){const key=el.dataset.nodeProp;if(!Object.hasOwn(f.node,key))return;const val=el.value;if(f.node[key]===val)return;alter(()=>{f.node[key]=val;});return;}
  if(el.hasAttribute('data-node-route')){alter(()=>{f.node.action.route=el.value;});return;}
  if(el.hasAttribute('data-node-height')){const n=Math.max(0,Math.min(64,Math.round(Number(el.value)||0)));alter(()=>{f.node.heightDp=n;});return;}
}
async function validateDraft(){
  if(!nativemode()&&!state.shellApiAvailable)throw Error('Screen shell API unavailable.');
  const path=nativemode()?'validate':'builder/presentations/'+encodeURIComponent(state.screen)+'/validate';
  const data=await api(path,'POST',{document:state.doc});
  notice((nativemode()?'HOME Native schema':'V4 approved native projection')+' validated: '+data.bytes+' bytes · '+data.sha256.slice(0,12)+'.');
  return data;
}
async function save(){if(!state.doc||!can('dynamic_app.manage')||!state.dirty)return;
  const oldRevision=state.revision;
  let payload={expected_revision:oldRevision,document:state.doc,note:'App Builder Pro visual draft'};
  if(nativemode()){await validateDraft();await api('screens/HOME/draft','PUT',payload);}
  else await api('builder/screens/'+encodeURIComponent(state.screen)+'/draft','PUT',payload);
  state.dirty=false;state.undo=[];state.redo=[];
  await loadScreen(state.screen);notice('Draft saved. '+(nativemode()?'HOME can be published after review.':'Native presentation can be separately published; protected flows stay native.'));
}
async function askReason(title,description,buttonLabel){return new Promise(resolve=>{
  const dialog=$('confirm-dialog'),form=$('confirm-form'),reason=$('dialog-reason');
  $('dialog-title').textContent=title;$('dialog-description').textContent=description;$('dialog-confirm').textContent=buttonLabel;reason.value='';
  const close=()=>{form.removeEventListener('submit',submit);dialog.removeEventListener('cancel',cancel);};
  const cancel=()=>{close();resolve(null);};
  const submit=e=>{e.preventDefault();if(e.submitter?.value!=='confirm'){dialog.close();cancel();return;}
    if(!reason.checkValidity()){reason.reportValidity();return;}const val=reason.value.trim();if(val.length<8){reason.setCustomValidity('Provide at least 8 characters.');reason.reportValidity();reason.setCustomValidity('');return;}
    close();dialog.close();resolve(val);};
  form.addEventListener('submit',submit);dialog.addEventListener('cancel',cancel,{once:true});dialog.showModal();reason.focus();
});}
async function publish(){
  if(!can('dynamic_app.publish')||state.dirty||state.revision<1||(!nativemode()&&!state.shellApiAvailable))
    throw Error('Save the draft and verify the publication API first.');
  await validateDraft();
  const isHome=nativemode();
  const reason=await askReason(isHome?'Publish HOME Native UI':'Publish '+state.screen+' Presentation Shell',
    isHome?'Updates the verified HOME release manifest. Actual Android device verification remains mandatory.':
    '16 Full/Hybrid screens use approved native V4 decoration and verified count widgets. 11 protected screens change ONLY a theme accent. Real exam controls, scores and billing remain compiled.', 'Publish Release');
  if(!reason)return;
  const r=isHome
    ? await api('publish','POST',{expected_revision:state.revision,expected_active_version:state.liveVersion,reason})
    : await api('builder/presentations/'+encodeURIComponent(state.screen)+'/publish','POST',{
        expected_revision:state.revision,expected_active_version:state.shellVersion,reason});
  if(isHome)state.liveVersion=Number(r.activeReleaseVersion);
  else state.shellVersion=Number(r.activeReleaseVersion);
  await loadScreen(state.screen);
  notice((isHome?'HOME':'Native presentation')+' release v'+r.activeReleaseVersion+' published on server. Android application requires an opt-in build and device QA.');
}
async function restoreHistory(revision){if(state.dirty&&!confirm('Discard unsaved edits before loading this historical revision?'))return;
  const key=nativemode()?'screens/HOME/revisions/':'builder/screens/'+encodeURIComponent(state.screen)+'/revisions/';
  const r=await api(key+revision);const before=deepcopy(state.doc);state.doc=upgradeDraft(deepcopy(r.document),state.spec);state.undo.push(before);state.redo=[];
  state.dirty=JSON.stringify(state.doc)!==JSON.stringify(state.saved);state.selected=nativemode()?'welcome':state.doc.widgets[0]?.id||'';
  state.inspector='properties';renderAll();notice('Historical revision '+revision+' loaded as unsaved draft. Publish status is unchanged.');}
async function renderReleaseCenter(){const root=$('misc-workspace');root.innerHTML='<div class="misc-head"><h1>Releases & Rollback</h1><p>HOME and presentation-shell releases use separate histories. Every rollback creates a NEW immutable version.</p></div><div class="misc-card">Loading release history…</div>';
  const data=await api('releases');state.liveVersion=Number(data.activeReleaseVersion)||0;state.releaseList=data.releases||[];
  const diagnostics=await api('diagnostics').catch(()=>null);
  root.innerHTML='<div class="misc-head"><h1>Production Release Management</h1><p>Versioned HOME releases · Active backend version '+state.liveVersion+'. Android SDUI-05 source integrated; enabled/tested build required.</p></div><section class="misc-card"><h2>Published Snapshot History</h2><div style="overflow:auto"><table class="release-table"><thead><tr><th>Version</th><th>Published</th><th>Reason / Author</th><th>SHA-256</th><th>Action</th></tr></thead><tbody>'+
    (state.releaseList.length?state.releaseList.map(r=>'<tr><td><strong>v'+html(r.version)+'</strong>'+(Number(r.version)===state.liveVersion?' · Active':'')+'</td><td>'+html(r.published_at)+'</td><td>'+html(r.reason)+'<br><small>Admin #'+html(r.published_by)+'</small></td><td><code>'+html(String(r.sha256).slice(0,14))+'…</code></td><td>'+((can('dynamic_app.publish')&&Number(r.version)<state.liveVersion)?'<button class="btn outline" data-rollback="'+r.version+'">Restore as new release</button>':'—')+'</td></tr>').join(''):'<tr><td colspan="5">No backend release published yet.</td></tr>')+
    '</tbody></table></div><p class="tiny">Rollback publishes a new manifest. Only opt-in Android builds with the verified HOME sync will receive it; the actual install/device status is not tracked here.</p></section>'+ 
    '<section class="misc-card"><h2>Server Delivery Diagnostics</h2><p>HOME Published: '+html(diagnostics?.homePublished===true?'Yes':diagnostics?.homePublished===false?'No':'Unknown')+
    ' · Minimum Android Version Code: '+html(diagnostics?.minAppVersionCode??'—')+'</p><p>SHA-256: <code>'+html(diagnostics?.sha256||'not published')+
    '</code></p><p>Actual Android device verified: <strong>Not yet tested in this environment</strong>. Device telemetry is not collected; publishing does not confirm device adoption.</p></section>';
  await appendShellReleases();
}
async function appendShellReleases(){
  const result=await api('builder/presentations/releases').catch(()=>null);
  if(!result)return;
  const rows=(result.releases||[]).map(r=>'<tr><td>v'+html(r.version)+'</td><td>'+html(r.changed_screen)+
    '</td><td>'+html(r.published_at)+'</td><td>'+html(r.reason)+'</td><td>'+
    (can('dynamic_app.publish')&&Number(r.version)<Number(result.activeReleaseVersion)
      ?'<button type="button" class="btn outline" data-shell-rollback="'+Number(r.version)+'">Rollback bundle</button>':'—')+'</td></tr>').join('');
  const section=document.createElement('section');section.className='misc-card';
  section.innerHTML='<h2>SDUI-06 Screen Presentation Bundles</h2><p class="tiny">Immutable bundle v'+Number(result.activeReleaseVersion)+
    ' · Presentation-only. Native exam/auth/payment elements are not editable.</p><div style="overflow:auto"><table class="release-table"><thead><tr><th>Version</th><th>Screen</th><th>Date</th><th>Reason</th><th>Action</th></tr></thead><tbody>'+
    (rows||'<tr><td colspan="5">No screen shell published.</td></tr>')+'</tbody></table></div>';
  $('misc-workspace').append(section);
}
async function rollbackShell(version){
  if(!can('dynamic_app.publish'))return;
  const reason=await askReason('Rollback presentation bundle v'+version,
    'This publishes a new immutable presentation bundle; native student workflows remain untouched.','Create Rollback');
  if(!reason)return;
  const data=await api('builder/presentations/releases');
  await api('builder/presentations/rollback','POST',{source_version:version,
    expected_active_version:Number(data.activeReleaseVersion),reason});
  await renderReleaseCenter();notice('Presentation rollback release created.');
}
async function rollback(version){if(!can('dynamic_app.publish'))return;const reason=await askReason('Rollback to v'+version,'A new version will be created with the previous layout. Current draft will be preserved.','Create Rollback');if(!reason)return;
  const r=await api('rollback','POST',{source_version:Number(version),expected_active_version:state.liveVersion,reason});state.liveVersion=Number(r.activeReleaseVersion);notice('Rollback release v'+state.liveVersion+' created.');await renderReleaseCenter();}
const TOKENS={primary:'#2858d7',teal:'#0d9488',indigo:'#4338ca',neutral:'#374151'};
async function globalDoc(kind,force=false){
  if(!force&&state.globals[kind])return state.globals[kind];
  const data=await api('builder/globals/'+kind);
  state.globals[kind]={doc:deepcopy(data.document),saved:deepcopy(data.document),revision:Number(data.revision)||0};
  return state.globals[kind];
}
async function saveGlobal(kind){
  const item=await globalDoc(kind);
  const data=await api('builder/globals/'+kind+'/draft','PUT',{expected_revision:item.revision,
    document:item.doc,note:'Visual Studio '+kind+' design draft'});
  item.revision=Number(data.revision);item.saved=deepcopy(item.doc);
  notice(title(kind)+' design draft saved as revision '+item.revision+'. Android UI is unchanged.');
  if(kind==='theme')await renderTheme();else await renderNavigation();
}
async function renderTheme(){
  const root=$('misc-workspace');root.innerHTML='<div class="misc-card">Loading staged theme…</div>';
  const record=await globalDoc('theme');if(state.view!=='theme')return;
  const doc=record.doc;state.theme.accent=TOKENS[doc.tokens.accent];state.theme.radius=doc.tokens.radiusDp;
  root.innerHTML='<div class="misc-head"><h1>Global Theme Studio</h1><p>Server-backed design draft · Revision '+record.revision+'. Theme changes are NOT sent to Android until Kotlin theme capability is implemented in a later phase.</p></div><div class="misc-grid">'+
    '<section class="misc-card"><h2>Approved Color Tokens</h2><p>Choose a supported theme token; arbitrary HTML/CSS is prohibited.</p>'+Object.entries(TOKENS).map(([token,color])=>'<label class="form-field"><span><input type="radio" name="theme-accent" value="'+token+'" '+(doc.tokens.accent===token?'checked':'')+' '+(!can('dynamic_app.manage')?'disabled':'')+'> '+html(title(token))+' · '+html(color)+'</span></label>').join('')+
    '<h2>Card radius: <span id="radius-value">'+doc.tokens.radiusDp+'</span>dp</h2><input type="range" min="4" max="24" step="2" value="'+doc.tokens.radiusDp+'" id="theme-radius" '+(!can('dynamic_app.manage')?'disabled':'')+'><h2>Section spacing: <span id="spacing-value">'+doc.tokens.spacingDp+'</span>dp</h2><input type="range" min="4" max="24" step="2" value="'+doc.tokens.spacingDp+'" id="theme-spacing" '+(!can('dynamic_app.manage')?'disabled':'')+'><div class="form-field"><label>Text scale</label><select id="theme-textscale" '+(!can('dynamic_app.manage')?'disabled':'')+'><option value="normal" '+(doc.tokens.textScale==='normal'?'selected':'')+'>Normal</option><option value="large" '+(doc.tokens.textScale==='large'?'selected':'')+'>Large</option></select></div><button class="btn primary" id="save-theme" '+(!can('dynamic_app.manage')?'disabled':'')+'>Save Staged Theme Draft</button></section>'+
    '<section class="misc-card"><h2>Instant Design Preview</h2><div id="theme-sample" style="padding:19px;border:1px solid #e5eaf2;border-radius:'+doc.tokens.radiusDp+'px"><div id="theme-hero" style="padding:12px;background:'+state.theme.accent+';color:white;border-radius:10px">VertexExam · Theme Card</div><p id="theme-example">Heading, body text, and CTA styling — sample data only.</p><button id="theme-cta" type="button" class="btn primary" style="background:'+state.theme.accent+'">Example Button</button></div><p class="tiny">Saving stores an audited design reference. Public manifests and native release screens do not receive these tokens yet.</p></section></div>';
  function updateSample(){state.theme.accent=TOKENS[doc.tokens.accent];state.theme.radius=doc.tokens.radiusDp;$('theme-hero').style.background=state.theme.accent;$('theme-cta').style.background=state.theme.accent;
    $('theme-sample').style.borderRadius=doc.tokens.radiusDp+'px';$('theme-sample').style.padding=doc.tokens.spacingDp+'px';$('theme-example').style.fontSize=doc.tokens.textScale==='large'?'17px':'13px';
    $('radius-value').textContent=doc.tokens.radiusDp;$('spacing-value').textContent=doc.tokens.spacingDp;}
  root.querySelectorAll('[name="theme-accent"]').forEach(el=>el.addEventListener('change',()=>{doc.tokens.accent=el.value;updateSample();}));
  $('theme-radius').addEventListener('input',e=>{doc.tokens.radiusDp=Number(e.target.value);updateSample();});
  $('theme-spacing').addEventListener('input',e=>{doc.tokens.spacingDp=Number(e.target.value);updateSample();});
  $('theme-textscale').addEventListener('change',e=>{doc.tokens.textScale=e.target.value;updateSample();});
  $('save-theme').onclick=()=>saveGlobal('theme').catch(e=>notice(asMessage(e),true));updateSample();
}
async function renderNavigation(){
  const root=$('misc-workspace');root.innerHTML='<div class="misc-card">Loading staged navigation…</div>';
  const record=await globalDoc('navigation');if(state.view!=='navigation')return;
  root.innerHTML='<div class="misc-head"><h1>Safe Navigation Studio</h1><p>Draft revision '+record.revision+' · Reorder approved routes and preview visibility. No arbitrary destination URLs, payment logic or Android route changes are released in SDUI-04.</p></div><section class="misc-card"><h2>Approved Android Routes</h2><p>All 14 registered routes must remain in the specification. HOME must remain visible. Display changes are staged only.</p>'+
    record.doc.items.map((item,i)=>'<div class="history-entry" style="display:flex;align-items:center;gap:10px;justify-content:space-between"><div><strong>'+html(item.route)+'</strong><small>Compiled Native route · position '+(i+1)+'</small></div><div class="layer-actions"><button type="button" data-nav-move="'+i+'" data-dir="-1" '+(i===0||!can('dynamic_app.manage')?'disabled':'')+'>↑</button><button type="button" data-nav-move="'+i+'" data-dir="1" '+(i===record.doc.items.length-1||!can('dynamic_app.manage')?'disabled':'')+'>↓</button><label><input type="checkbox" data-nav-visible="'+i+'" '+(item.visible?'checked':'')+' '+(item.route==='HOME'||!can('dynamic_app.manage')?'disabled':'')+'> Visible</label></div></div>').join('')+
    '<button class="btn primary" id="save-nav" '+(!can('dynamic_app.manage')?'disabled':'')+'>Save Staged Navigation Draft</button></section>';
  root.querySelectorAll('[data-nav-move]').forEach(el=>el.addEventListener('click',()=>{const i=Number(el.dataset.navMove),j=i+Number(el.dataset.dir);const items=record.doc.items;
    if(j<0||j>=items.length)return;[items[i],items[j]]=[items[j],items[i]];renderNavigation();}));
  root.querySelectorAll('[data-nav-visible]').forEach(el=>el.addEventListener('change',()=>{const i=Number(el.dataset.navVisible);if(record.doc.items[i].route==='HOME'){el.checked=true;return;}record.doc.items[i].visible=el.checked;}));
  $('save-nav').onclick=()=>saveGlobal('navigation').catch(e=>notice(asMessage(e),true));
}
async function renderMediaStudio(){
  const root=$('misc-workspace');root.innerHTML='<div class="misc-card">Loading private design assets…</div>';
  const data=await api('builder/media');state.media=data.media||[];if(state.view!=='media')return;
  root.innerHTML='<div class="misc-head"><h1>Private Media Studio</h1><p>Approved PNG, JPEG and WebP only · Maximum 2 MiB and 16 megapixels. Private before Publish; referenced images are served only through immutable SHA-256 verified release assets on opted-in Android v38+.</p></div>'+
    '<div class="misc-card"><h2>Upload Design Asset</h2><label class="form-field">Image file<input type="file" id="builder-image-file" accept="image/png,image/jpeg,image/webp"></label><label class="form-field">Display name<input id="builder-image-name" maxlength="100" placeholder="e.g. Home banner November"></label><button type="button" id="upload-builder-image" class="btn primary" '+(!can('dynamic_app.manage')?'disabled':'')+'>Upload private image</button></div>'+
    '<h2>Available Assets ('+state.media.length+')</h2><div class="misc-grid">'+(state.media.map(m=>'<article class="misc-card"><img class="asset-preview" data-media-preview="'+Number(m.id)+'" alt="Uploaded design asset"><h2>'+html(m.display_name)+'</h2><p>'+Number(m.pixel_width)+' × '+Number(m.pixel_height)+' · '+Math.round(Number(m.byte_count)/1024)+' KiB</p><button class="btn subtle" type="button" data-media-archive="'+Number(m.id)+'" '+(!can('dynamic_app.manage')?'disabled':'')+'>Archive</button></article>').join('')||'<p>No private design images uploaded.</p>')+'</div>';
  loadMediaPreviews();
  $('upload-builder-image').onclick=async()=>{
    const input=$('builder-image-file'),file=input.files?.[0];if(!file){notice('Choose an image.',true);return;}
    if(!['image/jpeg','image/png','image/webp'].includes(file.type)||file.size>2097152){notice('Only PNG/JPEG/WebP up to 2 MiB.',true);return;}
    const body=new FormData();body.append('image',file);const name=$('builder-image-name').value.trim();if(name)body.append('name',name);
    try{const res=await fetch(state.base+'/api/v1/admin/dynamic-app/builder/media',{method:'POST',headers:{Authorization:'Bearer '+state.token,Accept:'application/json'},body,credentials:'omit'});
      const data=await res.json();if(!res.ok||data.ok===false)throw Error(data.message||JSON.stringify(data.errors||data));
      notice('Private asset uploaded. Select it in a non-HOME screen Data tab.');await renderMediaStudio();}
    catch(e){notice(asMessage(e),true);}
  };
  root.querySelectorAll('[data-media-archive]').forEach(b=>b.onclick=async()=>{
    const id=Number(b.dataset.mediaArchive);if(!confirm('Archive this media item? Existing drafts referencing it must choose a different image before saving.'))return;
    try{await api('builder/media/'+id,'DELETE');if(state.mediaBlobs.has(id)){URL.revokeObjectURL(state.mediaBlobs.get(id));state.mediaBlobs.delete(id);}
      notice('Asset archived.');await renderMediaStudio();}catch(e){notice(asMessage(e),true);}
  });
}
async function renderTemplates(){
  const root=$('misc-workspace');
  root.innerHTML='<div class="misc-card">Loading safe style templates…</div>';
  const results=await api('builder/templates');if(state.view!=='templates')return;
  const saved=(results.templates||[]).filter(x=>x.style&&x.name);
  const entry=(k,style,serverId)=>'<article class="misc-card"><h2>'+html(title(k))+'</h2><div style="'+widgetStyle({style})+'">Example Card · '+html(k)+'</div><p>'+html(style.accent)+' · '+html(style.density)+'</p><div class="template-actions"><button type="button" class="btn outline" data-apply-template="'+html(serverId===null?k:'server:'+serverId)+'" '+(nativemode()||!can('dynamic_app.manage')?'disabled':'')+'>Apply style</button>'+
    (serverId!==null?'<button type="button" class="btn subtle" data-delete-template="'+serverId+'" '+(!can('dynamic_app.manage')?'disabled':'')+'>Archive</button>':'')+'</div></article>';
  root.innerHTML='<div class="misc-head"><h1>Reusable Style Templates</h1><p>Save a selected non-HOME widget style, reuse it on other staged screens, or archive it. Only approved design tokens are stored; native rendering changes only for approved V4 style tokens.</p></div>'+
    '<section class="misc-card"><h2>Save selected widget as a reusable template</h2><label class="form-field">Template name<input id="new-template-name" maxlength="60" placeholder="Example: Learning Card Blue"></label><button type="button" id="new-template-save" class="btn primary" '+(nativemode()||!can('dynamic_app.manage')?'disabled':'')+'>Save selected style to library</button><p class="tiny">Select a non-HOME widget in the Screens tab first. Templates copy only safe appearance tokens, never actions or personal data.</p></section>'+
    '<h2>Approved built-in presets</h2><div class="misc-grid">'+Object.entries(PRESENTATION_STYLES).map(([k,style])=>entry(k,style,null)).join('')+'</div>'+
    '<h2>Saved templates ('+saved.length+')</h2><div class="misc-grid">'+(saved.map(t=>entry(t.name,t.style,t.id)).join('')||'<p class="tiny">No custom templates yet.</p>')+'</div>';
  const map=new Map(saved.map(t=>['server:'+t.id,t.style]));
  root.querySelectorAll('[data-apply-template]').forEach(b=>b.addEventListener('click',()=>{
    const w=currentWidget();if(!w||nativemode()){notice('Select a non-HOME screen widget first.',true);return;}
    const style=map.get(b.dataset.applyTemplate)||PRESENTATION_STYLES[b.dataset.applyTemplate];
    if(!style)return;alter(()=>{w.style=deepcopy(style);});state.inspector='design';changeView('screens');notice('Template applied to unsaved screen draft.');
  }));
  root.querySelectorAll('[data-delete-template]').forEach(b=>b.addEventListener('click',async()=>{
    if(!confirm('Archive this saved style template? Existing screen designs will not change.'))return;
    try{await api('builder/templates/'+Number(b.dataset.deleteTemplate),'DELETE');notice('Template archived.');await renderTemplates();}
    catch(e){notice(asMessage(e),true);}
  }));
  $('new-template-save').addEventListener('click',async()=>{
    const w=currentWidget();const name=$('new-template-name').value.trim();
    if(!w||nativemode()){notice('Select a non-HOME screen widget first.',true);return;}
    if(!name||name.length>60){notice('Enter a name up to 60 characters.',true);return;}
    try{await api('builder/templates','POST',{name,style:w.style});notice('Template saved.');await renderTemplates();}
    catch(e){notice(asMessage(e),true);}
  });
}
function renderComponentLibrary(){const root=$('misc-workspace');root.innerHTML='<div class="misc-head"><h1>Native Component Registry</h1><p>Currently supported in the HOME Android renderer. Visual Studio never allows arbitrary Kotlin, JS execution, endpoints, payment or scoring commands.</p></div><div class="misc-grid">'+
  [['Hero','Localized welcome title and subtitle','hero.v1'],['Section','Section container with nested children','section.v1'],['Exam Card','Exam CTA with approved navigation','exam_card.v1'],['Text','Bilingual text','text.v1'],['Native Slot','Protected exam picker, active mock and learning flows','native_slot.v1'],['Divider','Visual separator','divider.v1'],['Spacer','0–64 dp spacing','spacer.v1'],['Vertical List','Root container (protected)','vertical_list.v1']].map(([name,description,capability])=>'<article class="misc-card"><h2>'+name+'</h2><p>'+description+'</p><code>'+capability+'</code></article>').join('')+'</div><p class="tiny">New Image, Carousel, Grid, Chart, Paywall and Form widgets require new native capabilities and explicit backend schema changes.</p>';}
function renderGuide(){const root=$('misc-workspace');root.innerHTML='<div class="misc-head"><h1>Admin Operating Guide</h1><p>Recommended safe workflow for screen drafts, validation and releases.</p></div><div class="misc-grid">'+
  [['1 · Screen Select','Choose HOME for a real Native V1 layout, or any other screen to stage independent design settings.'],
  ['2 · Edit Visually','Choose a layer, edit Hindi/English content, select approved actions, drag to reorder. The browser simulation updates immediately.'],
  ['3 · Save Draft','Changes stay private. Each save creates an audited revision. Concurrent edits require reload, never silent overwrites.'],
  ['4 · Validate & Publish','HOME publishes native V1. Full/Hybrid screens publish V4 style/order/media/approved count presentation; protected 11 screens publish theme accent only. Functional widgets never change.'],
  ['5 · Revision History','Load a previous draft into the editor as unsaved changes, compare visually, then save as a new draft.'],
  ['6 · Rollback','In Releases, select an earlier HOME snapshot. The system creates a new immutable release version.'],
  ['7 · Device Preview','Browser preview is illustrative. DEBUG-only Native V4 preview requires a one-time code from the selected screen, expiry 10 minutes, no live student actions. Verify on real test device.'],
  ['8 · Security','All critical exam, timer, scoring, OTP and billing logic stays native/server controlled. Free/Premium access is server verified.']]
    .map(([h,p])=>'<article class="misc-card"><h2>'+html(h)+'</h2><p>'+html(p)+'</p></article>').join('')+'</div>';}
async function start(payload){if(state.token)return;
  const url=new URL(String(payload.base||''));const local=url.protocol==='http:'&&['localhost','127.0.0.1',location.hostname].includes(url.hostname);
  if(url.protocol!=='https:'&&!local)throw Error('Use HTTPS or local development server.');
  state.base=url.href.replace(/\/+$/,'');state.token=payload.token;
  state.me=await adminMe();if(!can('dynamic_app.read'))throw Error('App Builder read permission is required.');
  const listing=await api('builder/catalog');state.catalog=listing.screens||[];
  if(state.catalog.length!==28)throw Error('Incomplete native screen registry: expected 28 routes.');
  try{const assets=await api('builder/media');state.media=assets.media||[];}catch{state.media=[];}
  $('studio').hidden=false;$('connection').hidden=true;await loadScreen('HOME');changeView('screens');notice('Connected to authenticated Laravel VDAE Studio.');}
window.addEventListener('message',e=>{if(e.source!==window.parent||e.origin!==location.origin)return;const d=e.data;
  if(!d||d.type!=='vertex-admin-session-v1'||typeof d.token!=='string'||d.token.length<10)return;
  start(d).catch(err=>{state.token='';$('studio').hidden=true;notice(asMessage(err),true);});});
$('search-screen').addEventListener('input',renderScreens);
document.querySelectorAll('[data-view]').forEach(b=>b.addEventListener('click',()=>{if(state.dirty&&b.dataset.view!=='screens'&&!confirm('Unsaved design changes will remain in memory, but may be lost when switching. Continue?'))return;changeView(b.dataset.view);}));
document.querySelectorAll('[data-device]').forEach(b=>b.addEventListener('click',()=>{state.device=b.dataset.device;document.querySelectorAll('[data-device]').forEach(x=>x.classList.toggle('on',x===b));renderPreview();}));
document.querySelectorAll('[data-audience]').forEach(b=>b.addEventListener('click',()=>{state.audience=b.dataset.audience;document.querySelectorAll('[data-audience]').forEach(x=>x.classList.toggle('on',x===b));renderPreview();}));
document.querySelectorAll('[data-lang]').forEach(b=>b.addEventListener('click',()=>{state.lang=b.dataset.lang;document.querySelectorAll('[data-lang]').forEach(x=>x.classList.toggle('on',x===b));renderPreview();}));
for(const [id,tab]of [['tab-properties','properties'],['tab-design','design'],['tab-data','data'],['tab-compare','compare'],['tab-layers','layers'],['tab-history','history']])$(id).addEventListener('click',()=>{state.inspector=tab;renderInspector();});
$('inspector-content').addEventListener('input',e=>{if(e.target.matches('input[data-node-prop],input[data-setting],textarea[data-setting],input[data-node-height],input[data-widget-content],input[data-widget-style]'))touchProperty(e.target);});
$('inspector-content').addEventListener('change',e=>{if(e.target.matches('select[data-setting],input[type=checkbox][data-setting],select[data-node-route],input[data-node-height],select[data-widget-style],select[data-widget-rule],select[data-widget-source],select[data-widget-media],select[data-select-widget]'))touchProperty(e.target);});
$('inspector-content').addEventListener('click',e=>{
  const preset=e.target.closest('[data-style-preset]');if(preset&&!nativemode()){const w=currentWidget();if(w&&PRESENTATION_STYLES[preset.dataset.stylePreset]){alter(()=>{w.style=deepcopy(PRESENTATION_STYLES[preset.dataset.stylePreset]);});renderInspector();}return;}
  const select=e.target.closest('[data-select]');if(select){state.selected=select.dataset.select;renderPreview();renderInspector();return;}
  if(e.target.closest('[data-node-remove]'))removeNode();else if(e.target.closest('[data-node-copy]'))cloneNode();
  else if(e.target.closest('[data-node-move]'))moveNode(Number(e.target.closest('[data-node-move]').dataset.nodeMove));
  else if(e.target.closest('[data-widget-move]'))moveWidget(e.target.dataset.widgetMove,Number(e.target.dataset.dir));
  else if(e.target.closest('[data-widget-visible]'))toggleWidget(e.target.dataset.widgetVisible);
  else if(e.target.closest('[data-history]'))restoreHistory(Number(e.target.dataset.history)).catch(err=>notice(asMessage(err),true));
});
$('widget-palette').addEventListener('click',e=>{const el=e.target.closest('[data-add-node]');if(el)try{addNode(el.dataset.addNode);}catch(err){notice(asMessage(err),true);}});
$('phone-content').addEventListener('click',e=>{if(nativemode()){const el=e.target.closest('[data-node]');if(el){state.selected=el.dataset.node;renderPreview();renderInspector();}}
  else{const el=e.target.closest('[data-widget]');if(el){state.selected=el.dataset.widget;renderPreview();state.inspector='properties';renderInspector();}}});
let dragging=null;
$('phone-content').addEventListener('dragstart',e=>{const el=e.target.closest(nativemode()?'[data-node]':'[data-widget]');if(!el||!can('dynamic_app.manage'))return;dragging=nativemode()?el.dataset.node:el.dataset.widget;e.dataTransfer.effectAllowed='move';e.dataTransfer.setData('text/plain',dragging);});
$('phone-content').addEventListener('dragover',e=>{if(dragging&&e.target.closest(nativemode()?'[data-node]':'[data-widget]'))e.preventDefault();});
$('phone-content').addEventListener('drop',e=>{
  const el=e.target.closest(nativemode()?'[data-node]':'[data-widget]');if(!el||!dragging)return;
  e.preventDefault();const source=dragging;dragging=null;
  if(!nativemode()){
    const from=state.doc.widgets.findIndex(w=>w.id===source),to=state.doc.widgets.findIndex(w=>w.id===el.dataset.widget);
    if(from<0||to<0||from===to)return;
    alter(()=>{const arr=state.doc.widgets;arr.splice(to,0,arr.splice(from,1)[0]);});renderInspector();return;
  }
  const a=lookup(source),b=lookup(el.dataset.node);
  if(!a?.parent||!b?.parent||a.parent!==b.parent||a.index===b.index)return;
  alter(()=>{const arr=a.parent.children;arr.splice(b.index,0,arr.splice(a.index,1)[0]);});renderInspector();
});
$('phone-content').addEventListener('dragend',()=>{dragging=null;});
$('undo').onclick=undo;$('redo').onclick=redo;
document.addEventListener('keydown',e=>{
  if(!(e.ctrlKey||e.metaKey)||e.altKey)return;
  const tag=e.target?.tagName?.toLowerCase();if(['input','textarea','select'].includes(tag)||e.target?.isContentEditable)return;
  if(e.key.toLowerCase()==='z'){
    if(!state.doc||!can('dynamic_app.manage'))return;e.preventDefault();if(e.shiftKey)redo();else undo();
  } else if(e.key.toLowerCase()==='y'&&state.doc&&can('dynamic_app.manage')){e.preventDefault();redo();}
});
window.addEventListener('beforeunload',e=>{if(state.dirty){e.preventDefault();e.returnValue='';}});
$('save').onclick=()=>save().catch(e=>notice(asMessage(e),true));
$('validate').onclick=()=>validateDraft().catch(e=>notice(asMessage(e),true));
$('publish').onclick=()=>publish().catch(e=>notice(asMessage(e),true));
$('preview-ticket').onclick=async()=>{
  if(state.dirty||state.revision<1||!can('dynamic_app.manage'))return;
  try {
    const result=await api('preview/issue','POST',{screenId:state.screen});
    $('preview-secret').value=result.code;
    $('preview-expiry').textContent='Expires: '+fmtDateTime(result.expiresAt)+' · Saved draft revision '+result.draftRevision;
    $('preview-code-dialog').showModal();
  } catch(e){notice(asMessage(e),true);}
};
$('preview-code-copy').onclick=()=>{
  const value=$('preview-secret').value;
  if(!value)return;
  if(navigator.clipboard?.writeText){navigator.clipboard.writeText(value).then(()=>notice('Code copied. Paste in your DEBUG Android build.')).catch(()=>{$('preview-secret').select();});}
  else $('preview-secret').select();
};
$('preview-code-close').onclick=()=>{$('preview-code-dialog').close();$('preview-secret').value='';};
$('preview-code-dialog').addEventListener('close',()=>{$('preview-secret').value='';});

$('misc-workspace').addEventListener('click',e=>{const b=e.target.closest('[data-rollback]');if(b)rollback(Number(b.dataset.rollback)).catch(err=>notice(asMessage(err),true));const shell=e.target.closest('[data-shell-rollback]');if(shell)rollbackShell(Number(shell.dataset.shellRollback)).catch(err=>notice(asMessage(err),true));});
document.addEventListener('keydown',e=>{if(!(e.ctrlKey||e.metaKey)||e.altKey)return;if(e.key.toLowerCase()==='s'){e.preventDefault();save().catch(err=>notice(asMessage(err),true));}
  if(e.target.matches('input,textarea,select,[contenteditable]'))return;
  if(e.key.toLowerCase()==='z'){e.preventDefault();if(e.shiftKey)redo();else undo();}});
window.addEventListener('beforeunload',e=>{if(state.dirty){e.preventDefault();e.returnValue='';}});
})();
