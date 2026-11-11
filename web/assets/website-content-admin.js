(() => {
'use strict';
const $=id=>document.getElementById(id);
const app=$('app'), workspace=$('workspace');
const state={base:'',token:'',doc:null,defaults:null,published:null,revision:0,publishedVersion:0,
             history:[],scheduledAt:null,dirty:false,manage:false,tab:'home',media:[],mediaPage:1,mediaLast:1,viewport:'desktop'};
const allowed=[
  ['/','Home'],['/exams','Exams & Syllabus'],['/features','Features'],['/pricing','Plans'],
  ['/about','About Us'],['/help','Help & FAQ'],['/contact','Contact'],['/student#/login','Student Login'],
  ['/student#/register','Student Registration'],['/student#/plans','Premium Plans'],
  ['/student#/test-center','Test Center'],['/student#/practice','Practice'],['/student#/weakness','Weakness'],
  ['/student#/revision','Revision'],['/student#/support','Student Support'],
  ['/gsm','Gram Shiksha Mission'],['/gsm/register','GSM Registration'],
  ['/privacy','Privacy Policy'],['/terms','Terms'],['/refunds','Refund Policy'],
  ['/cancellation','Cancellation Policy'],['/delivery','Digital Delivery'],
  ['/grievance','Grievance'],['/data-rights','Data Rights'],['/contact#public-contact','Contact Form']
];
const mandatory=new Set(['/privacy','/terms','/refunds','/cancellation','/delivery','/grievance','/data-rights']);
const esc=value=>String(value??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;','\'':'&#39;'}[c]));
const cpy=value=>JSON.parse(JSON.stringify(value));
const makeId=prefix=>prefix+Array.from(crypto.getRandomValues(new Uint8Array(8)),b=>b.toString(16).padStart(2,'0')).join('');
function note(message,kind='info'){
  $('notice').textContent=String(message);$('notice').className='cms-notice'+(kind==='error'?' error':kind==='success'?' success':'');
}
async function api(path,method='GET',payload) {
  const headers={Accept:'application/json'};
  if(state.token)headers.Authorization='Bearer '+state.token;
  const isForm=payload instanceof FormData;
  if(payload!==undefined&&!isForm)headers['Content-Type']='application/json';
  const r=await fetch(state.base+'/api/v1/'+path,{method,headers,credentials:'omit',
    body:payload===undefined?undefined:(isForm?payload:JSON.stringify(payload))});
  let obj;try{obj=await r.json()}catch{throw Error('Server response JSON नहीं है। HTTP '+r.status)}
  if(!r.ok||obj.ok===false){
    const details=obj.errors?Object.values(obj.errors).flat().join(' · '):'';
    throw Error(details||obj.message||obj.error||'HTTP '+r.status);
  }
  return obj.data??obj;
}
function get(path){
  let obj=state.doc;for(const part of path.split('.'))obj=obj?.[part];return obj;
}
function set(path,value){
  const parts=path.split('.');let obj=state.doc;
  for(let i=0;i<parts.length-1;i++)obj=obj[parts[i]];
  obj[parts[parts.length-1]]=value;mark();
}
function mark(){state.dirty=true;$('dirty-status').textContent='Unsaved changes · Save Draft करें';updatePreview();updateHeader();}
function updateHeader(){
  $('version-pill').textContent='Published v'+state.publishedVersion+' · Draft rev '+state.revision+(state.dirty?' · Unsaved':'');
  $('save').disabled=!state.manage;
  $('reset').disabled=!state.manage;
}
function field(path,label,{type='text',hint='',rows=2,min='',max='',required=false}={}){
  const val=get(path)??'';
  const input=type==='textarea'
    ?'<textarea data-path="'+esc(path)+'" rows="'+rows+'" maxlength="'+(max||5000)+'">'+esc(val)+'</textarea>'
    :'<input data-path="'+esc(path)+'" type="'+esc(type)+'" value="'+esc(val)+'"'+
      (min!==''?' min="'+esc(min)+'"':'')+(max!==''?' max="'+esc(max)+'"':'')+
      (required?' required':'')+(type==='text'&&max!==''?' maxlength="'+esc(max)+'"':'')+'>';
  return '<label class="cms-field">'+esc(label)+input+'<small>'+esc(hint)+'</small></label>';
}
function toggle(path,label,locked=false){
  return '<label class="cms-toggle"><input type="checkbox" data-path="'+esc(path)+'"'+(get(path)?' checked':'')+
    (locked?' disabled':'')+'><span>'+esc(label)+'</span></label>';
}
function linkField(path,label='Open Page'){
  const chosen=get(path)??'';
  const options=[...allowed,...(state.doc?.custom_pages||[]).filter(p=>p.visible).map(p=>['/pages/'+p.slug,p.title])]
    .map(([val,label])=>'<option value="'+esc(val)+'"'+(val===chosen?' selected':'')+'>'+esc(label)+' · '+esc(val)+'</option>').join('');
  return '<label class="cms-field">'+esc(label)+'<select data-path="'+esc(path)+'">'+
    '<option value="">No Link</option>'+options+'</select><small>केवल verified internal Vertex Exam pages। कोई raw URL या JavaScript नहीं।</small></label>';
}
function buttons(path,index,count,{removable=true,protectedItem=false}={}){
  return '<div class="cms-actions">'+
    '<button type="button" class="secondary" data-move="'+esc(path)+'" data-index="'+index+'" data-dir="-1"'+(index===0?' disabled':'')+'>↑ ऊपर</button>'+
    '<button type="button" class="secondary" data-move="'+esc(path)+'" data-index="'+index+'" data-dir="1"'+(index>=count-1?' disabled':'')+'>↓ नीचे</button>'+
    (removable?'<button type="button" class="danger" data-remove="'+esc(path)+'" data-index="'+index+'"'+(protectedItem?' disabled title="Required navigation/legal item"':'')+'>Remove</button>':'')+'</div>';
}
function imageField(path,slot,label){
  const value=get(path)||'';
  const choices=[['','No image']];
  if(value && !state.media.some(m=>m.url===value))choices.push([value,'Current image']);
  if(!choices.some(([url])=>url==='/assets/home/dashboard-reference.webp'))choices.push(['/assets/home/dashboard-reference.webp','Approved home dashboard']);
  choices.push(...state.media.map(m=>[m.url,m.name+' · '+m.width+'×'+m.height]));
  const options=choices.map(([url,name])=>'<option value="'+esc(url)+'"'+(value===url?' selected':'')+'>'+esc(name)+'</option>').join('');
  return '<div class="cms-item"><label class="cms-field">'+esc(label)+
   '<select data-path="'+esc(path)+'">'+options+'</select><small>Media Library से चित्र चुनें या नया Upload करें।</small></label>'+
   (value?'<img loading="lazy" alt="" src="'+esc(value)+'">':'')+
   '<label class="cms-field">New image file<input type="file" data-file="'+esc(path)+'" accept=".png,.jpg,.jpeg,.webp"><small>PNG/JPG/WebP, max 4 MB. Banner ratio 1.2–3.5.</small></label>'+
   '<button type="button" class="secondary" data-upload="'+esc(path)+'" data-slot="'+esc(slot)+'">Upload Image</button></div>';
}
function panel(title,description,body){
  return '<section class="cms-panel"><h2>'+esc(title)+'</h2><p class="cms-help">'+esc(description)+'</p>'+body+'</section>';
}
function renderHome(){
  const home=state.doc.homepage,idx=Object.fromEntries(home.sections.map((x,i)=>[x.id,i]));
  const sectionCards=home.order.map((id,pos)=>{
    const i=idx[id],x=home.sections[i],p='homepage.sections.'+i;
    return '<article class="cms-item"><div class="cms-item-title"><div><span class="cms-section-number">'+(pos+1)+'</span> <strong>'+esc(id.toUpperCase())+'</strong></div>'+
      '<div class="cms-row">'+toggle(p+'.visible','Show section')+
      buttons('homepage.order',pos,home.order.length,{removable:false})+'</div></div>'+
      '<div class="cms-grid two">'+field(p+'.title','Section Heading',{max:170,required:true})+
      (id==='hero'||id==='exams'||id==='gsm'?field(p+'.cta_label','CTA Button Label',{max:75}):'<div></div>')+
      '</div>'+field(p+'.description','Section Description',{type:'textarea',max:500,rows:2})+
      (id==='hero'||id==='exams'||id==='gsm'?linkField(p+'.cta_url','CTA Destination'):'')+
      (['hero','why','gsm'].includes(id)?imageField(p+'.image_url','section',id==='hero'?'Hero Image':id==='why'?'Why Illustration':'GSM Promotion Image'):'')+
      '</article>';
  }).join('');
  const exams=home.exam_cards.map((card,i)=>'<article class="cms-item"><div class="cms-item-title"><strong>'+esc(({cet:'Haryana CET',police:'Haryana Police',group:'Group D',ssc:'SSC',railway:'Railway'})[card.id]||card.id)+'</strong>'+
     toggle('homepage.exam_cards.'+i+'.visible','Visible')+buttons('homepage.exam_cards',i,home.exam_cards.length,{removable:false})+'</div></article>').join('');
  const features=home.feature_cards.map((x,i)=>{
    const p='homepage.feature_cards.'+i;
    return '<article class="cms-item"><div class="cms-item-title"><strong>'+esc(x.id.toUpperCase())+'</strong>'+
      toggle(p+'.visible','Show')+buttons('homepage.feature_cards',i,home.feature_cards.length,{removable:false})+'</div>'+
      '<label class="cms-field">Feature Icon<select data-path="'+esc(p+'.icon')+'">'+
        [['mock','Mock'],['weak','Weakness'],['coverage','Coverage'],['revision','Revision'],['star','Star'],['book','Book'],['target','Target'],['clock','Clock']]
          .map(([id,name])=>'<option value="'+id+'"'+(x.icon===id?' selected':'')+'>'+name+'</option>').join('')+
        '</select><small>Approved icon presets — कोई raw HTML या CSS नहीं।</small></label>'+
      field(p+'.title','Feature Title',{max:80,required:true})+
      field(p+'.description','Feature Description',{type:'textarea',max:240})+
      linkField(p+'.url','Open Feature Page')+'</article>';
  }).join('');
  const points=home.why_points.map((point,i)=>'<div class="cms-item"><div class="cms-row between"><strong>Benefit '+(i+1)+'</strong>'+
    buttons('homepage.why_points',i,home.why_points.length,{removable:home.why_points.length>3})+'</div>'+
    field('homepage.why_points.'+i,'Benefit Text',{max:200})+'</div>').join('');
  return panel('01 · Homepage Sections','सभी छह sections Show/Hide और Up/Down से क्रम बदल सकते हैं। User login, legal, billing values सुरक्षित रहेंगे।',sectionCards)+
    panel('Popular Exam Cards','ये Homepage के मौजूदा exam cards हैं। यहाँ visibility/order चुनें; Exam syllabus का वास्तविक data Exams module से आएगा।',exams)+
    panel('Smart Preparation Feature Cards','Feature title, description, target screen और order बदलें।',features)+
    panel('Why Vertex Exam — Benefits','3–8 clear benefit points रखें।',points+
      '<button class="secondary" data-add="homepage.why_points" type="button"'+(home.why_points.length>=8?' disabled':'')+'>+ Add Benefit</button>');
}
function renderHeader(){
  const items=state.doc.navigation;
  const html=items.map((x,i)=>{
    const path='navigation.'+i,locked=['home','exams','plans'].includes(x.id);
    return '<article class="cms-item"><div class="cms-item-title"><strong>'+esc(x.id)+'</strong>'+
      '<div class="cms-row">'+toggle(path+'.visible',locked?'Required · Visible':'Show in Header',locked)+
      buttons('navigation',i,items.length,{removable:true,protectedItem:locked})+'</div></div>'+
      field(path+'.label','Menu Name',{max:40,required:true})+
      linkField(path+'.url','Linked Page')+'<small class="cms-help">Desktop/Mobile menu में change होगा। Login और Register system buttons सुरक्षित रहेंगे।</small></article>';
  }).join('');
  return panel('02 · Header & Navigation','Home, Exams और Plans mandatory हैं। दूसरे verified internal menu links add/reorder कर सकते हैं।',html+
    '<button class="secondary" type="button" data-add="navigation"'+(items.length>=12?' disabled':'')+'>+ Add Menu Link</button>');
}
function renderBanners(){
  const b=state.doc.banners;
  let top='<div class="cms-grid two">'+field('banners.max_visible','Visible Banner Limit',{type:'number',min:1,max:8,
    hint:'Recommended 4 · 1–8 banners at a time.'})+'</div>';
  const items=b.items.map((x,i)=>{
    const p='banners.items.'+i;
    return '<article class="cms-item"><div class="cms-item-title"><strong>Banner '+(i+1)+'</strong><div class="cms-row">'+
      toggle(p+'.active','Active')+buttons('banners.items',i,b.items.length)+'</div></div>'+
      '<div class="cms-grid two">'+field(p+'.title','Banner Title',{max:150,required:true})+
      field(p+'.priority','Priority (-100 to 100)',{type:'number',min:-100,max:100,hint:'Higher priority shows first.'})+'</div>'+
      field(p+'.subtitle','Subtitle',{type:'textarea',max:400})+
      '<div class="cms-grid two">'+field(p+'.cta_label','CTA Button',{max:65})+linkField(p+'.cta_url','Destination')+'</div>'+
      imageField(p+'.desktop_image','banner-desktop','Desktop Image (required)')+
      imageField(p+'.mobile_image','banner-mobile','Mobile Image (optional)')+
      '<div class="cms-grid two">'+dateField(p+'.start_at','Start Date (IST)')+dateField(p+'.end_at','End Date (IST)')+'</div>'+
      '<small class="cms-help">Visible only when Active और current server UTC time, Start/End range के अंदर हो।</small></article>';
  }).join('');
  return panel('03 · Home Banner Manager','Desktop/Mobile responsive images, Active, priority, date range और CTA. Scheduling browser के भरोसे नहीं होगी।',
    top+items+'<button type="button" class="secondary" data-add="banners.items"'+(b.items.length>=30?' disabled':'')+'>+ Add Banner</button>');
}
function dateField(path,label){
  const iso=get(path),local=toIst(iso);
  return '<label class="cms-field">'+esc(label)+'<input type="datetime-local" data-datetime="'+esc(path)+'" value="'+esc(local)+'">'+
    '<small>India Standard Time (UTC+05:30). Empty = no date limit.</small></label>';
}
function toIst(iso){
  if(!iso)return '';
  const date=new Date(iso);if(!Number.isFinite(date.getTime()))return '';
  return new Date(date.getTime()+330*60000).toISOString().slice(0,16);
}
function fromIst(value){
  if(!value)return null;
  const date=new Date(value+':00+05:30');
  if(!Number.isFinite(date.getTime()))throw Error('Invalid IST date and time.');
  return date.toISOString();
}
function renderFooter(){
  const f=state.doc.footer;
  const html=f.map((group,i)=>{
    const p='footer.'+i;
    const links=group.links.map((link,j)=>{
      const key=p+'.links.'+j,locked=mandatory.has(link.url);
      return '<div class="cms-item"><div class="cms-grid two">'+field(key+'.label','Link Label',{max:60})+
      linkField(key+'.url','Open Page')+'</div>'+buttons(p+'.links',j,group.links.length,{removable:true,protectedItem:locked})+'</div>';
    }).join('');
    return '<article class="cms-item"><div class="cms-item-title"><strong>'+esc(group.id.toUpperCase())+'</strong>'+
     buttons('footer',i,f.length,{removable:true,protectedItem:['platform','mission','support','legal'].includes(group.id)})+'</div>'+
     field(p+'.title','Footer Column Title',{max:60,required:true})+
     '<h3>Links</h3>'+links+'<button type="button" class="secondary" data-add="'+esc(p+'.links')+'"'+(group.links.length>=12?' disabled':'')+'>+ Add Footer Link</button></article>';
  }).join('');
  return panel('04 · Footer Manager','Footer column names, reorder और custom links. Privacy, Terms, Refunds, Cancellation, Delivery, Grievance तथा Data Rights links हटाए नहीं जा सकते।',
    html+'<button type="button" data-add="footer" class="secondary"'+(f.length>=6?' disabled':'')+'>+ Add Footer Column</button>');
}
function renderPages(){
  const pages=state.doc.pages.map((page,i)=>{
    const p='pages.'+i;
    return '<article class="cms-item"><div class="cms-item-title"><strong>'+esc(page.slug.toUpperCase())+'</strong>'+toggle(p+'.enabled','Use this page intro')+'</div>'+
      '<small class="cms-help">Original page का legal/security content सुरक्षित रहता है। Optional body नीचे additional formatted paragraphs के रूप में दिखाई देगा। HTML code स्वीकार नहीं होगा।</small>'+
      field(p+'.heading','Page Heading',{max:150})+
      field(p+'.intro','Introduction',{type:'textarea',max:500,rows:3})+
      field(p+'.body','Additional Paragraphs',{type:'textarea',max:6000,rows:6})+'</article>';
  }).join('');
  const faqs=state.doc.faqs.map((item,i)=>{
    const p='faqs.'+i;
    return '<article class="cms-item"><div class="cms-item-title"><strong>FAQ '+(i+1)+'</strong>'+
      '<div class="cms-row">'+toggle(p+'.visible','Visible')+buttons('faqs',i,state.doc.faqs.length)+'</div></div>'+
      field(p+'.question','Question',{max:240,required:true})+
      field(p+'.answer','Answer',{type:'textarea',max:2500,rows:4})+'</article>';
  }).join('');

  const custom=(state.doc.custom_pages||[]).map((page,i)=>{
    const p='custom_pages.'+i;
    return '<article class="cms-item"><div class="cms-item-title"><strong>'+esc(page.title)+' · /pages/'+esc(page.slug)+'</strong>'+
      '<div class="cms-row">'+toggle(p+'.visible','Published visibility')+
      buttons('custom_pages',i,state.doc.custom_pages.length)+'</div></div>'+
      '<small class="cms-help">Address automatically generated; केवल published और visible custom pages public खुलेंगे। Existing footer/header menu में Link Dropdown से select करें।</small>'+
      field(p+'.title','Page Title',{max:150,required:true})+
      field(p+'.intro','Introduction',{type:'textarea',max:500,rows:3})+
      field(p+'.body','Page Body — Plain Text Paragraphs',{type:'textarea',max:10000,rows:7})+
      imageField(p+'.image_url','page','Optional Page Image')+'</article>';
  }).join('');
  return panel('05 · Page Content Manager','About, Features और Help के approved informational content को editable रखें। Legal, Contact Form, GSM payments और policies यहाँ से override नहीं होंगी।',pages)+
    panel('Help & FAQ Entries','Only published FAQ entries Help page पर दिखेंगी। 25 तक entries।',faqs+
      '<button type="button" data-add="faqs" class="secondary"'+(state.doc.faqs.length>=25?' disabled':'')+'>+ Add FAQ</button>')+
    panel('Custom Informational Pages','नया page बिना HTML बनाएँ। Legal policy या GSM transaction pages को यहाँ से बदलना allow नहीं।',custom+
      '<button type="button" class="secondary" data-add="custom_pages"'+(state.doc.custom_pages.length>=20?' disabled':'')+'>+ Add Custom Page</button>');
}
function renderMedia(){
  const cards=state.media.map(x=>'<article class="cms-media-card"><img src="'+esc(x.url)+'" alt="'+esc(x.name)+'" loading="lazy">'+
    '<strong title="'+esc(x.name)+'">'+esc(x.name)+'</strong><small>'+x.width+' × '+x.height+' · '+esc(x.slot)+'</small>'+
    '<button class="secondary" data-copy="'+esc(x.url)+'" type="button">Copy Image Path</button>'+
    '<button class="danger" data-archive="'+x.id+'" type="button">Archive Unused</button></article>').join('');
  const more='<button type="button" data-more="media" class="secondary"'+(state.mediaPage>=state.mediaLast?' disabled':'')+'>Load More Images</button>';
  return panel('06 · Media Library','Allowed PNG/JPG/WebP images only. Published, Draft या Version History में इस्तेमाल हो रही image Archive नहीं हो सकती।',
    '<div class="cms-grid two"><label class="cms-field">Upload File<input id="library-file" type="file" accept=".png,.jpg,.jpeg,.webp"></label>'+
    '<label class="cms-field">Image Purpose<select id="library-slot">'+
    ['banner-desktop','banner-mobile','section','page','general'].map(v=>'<option value="'+v+'">'+v+'</option>').join('')+
    '</select></label></div><div class="cms-row"><button type="button" class="primary" data-upload-library="1">Upload to Media Library</button>'+
    '<button type="button" class="secondary" data-media-refresh="1">↻ Refresh Library</button></div><hr class="cms-divider">'+
    '<div class="cms-media-grid">'+cards+'</div><hr class="cms-divider">'+more);
}
function renderPublish(){
  const versions=state.history.map(x=>'<option value="'+x.version+'">Version '+x.version+' · '+esc(x.reason)+' · '+esc(new Date(x.published_at).toLocaleDateString('en-IN'))+'</option>').join('');
  const scheduled=state.scheduledAt?'Scheduled: '+new Date(state.scheduledAt).toLocaleString('en-IN',{timeZone:'Asia/Kolkata'})+' IST':'No scheduled publication.';
  return panel('07 · Preview & Publish','Draft save करने के बाद ही Publish या Schedule करें। Scheduled publish में approved snapshot freeze होगा; बाद के draft edits उसे नहीं बदलेंगे।',
    '<div class="cms-progress">Current Published: v'+state.publishedVersion+' · Draft Revision: '+state.revision+
      ' · '+esc(scheduled)+'</div>'+
    '<label class="cms-field">Publish / Schedule Reason<input id="release-reason" maxlength="250" minlength="8" placeholder="उदाहरण: Reviewed website homepage update">'+
    '<small>Reason कम से कम 8 characters, audit log में सुरक्षित रहेगा।</small></label>'+
    '<div class="cms-row"><button type="button" class="primary" data-publish="1">Publish Now</button>'+
      '<button type="button" class="secondary" data-cancel-schedule="1"'+(state.scheduledAt?'':' disabled')+'>Cancel Schedule</button></div>'+
    '<hr class="cms-divider">'+
    '<label class="cms-field">Schedule Publication — IST<input type="datetime-local" id="scheduled-at"><small>Staging Scheduler हर minute due snapshots check करेगा। Production में scheduler क्रियाशील होना जरूरी है।</small></label>'+
    '<button class="secondary" type="button" data-schedule="1">Schedule Approved Draft</button>'+
    '<hr class="cms-divider">'+
    '<h3>Previous Published Versions</h3><label class="cms-field">Restore Snapshot<select id="restore-version"><option value="">Select version</option>'+versions+'</select>'+
    '<small>Restore नया version बनाएगा। मौजूदा data history में बना रहेगा।</small></label>'+
    '<label class="cms-field">Restore Reason<input id="restore-reason" minlength="8" maxlength="250" placeholder="Reason for rollback"></label>'+
    '<button class="secondary" type="button" data-restore="1">Restore Selected Version</button>');
}
function render(){
  if(!state.doc)return;
  document.querySelectorAll('[data-tab]').forEach(btn=>btn.setAttribute('aria-selected',String(btn.dataset.tab===state.tab)));
  const contents={home:renderHome,header:renderHeader,banners:renderBanners,footer:renderFooter,
    pages:renderPages,media:renderMedia,publish:renderPublish};
  workspace.innerHTML=contents[state.tab]();
  if(!state.manage)workspace.querySelectorAll('input,textarea,select,button').forEach(x=>x.disabled=true);
  updatePreview();updateHeader();
}
function updatePreview(){
  if(!state.doc)return;
  const doc=state.doc, nav=doc.navigation.filter(x=>x.visible);
  $('preview-header').innerHTML='<strong>Vertex Exam</strong><small>'+nav.map(x=>esc(x.label)).join(' · ')+'</small>';
  const visibleBanners=doc.banners.items.filter(x=>x.active).slice(0,Math.max(0,doc.banners.max_visible));
  $('preview-banners').innerHTML=visibleBanners.map(x=>'<article>'+(x.desktop_image?'<img src="'+esc(x.desktop_image)+'" alt="">':'')+
    '<b>'+esc(x.title)+' · Banner preview (scheduled timing enforced on server)</b></article>').join('');
  const sections=Object.fromEntries(doc.homepage.sections.map(x=>[x.id,x]));
  $('preview-sections').innerHTML=doc.homepage.order.map(id=>{
    const x=sections[id];if(!x.visible)return '';
    let extra='';
    if(id==='exams')extra='<small>'+doc.homepage.exam_cards.filter(y=>y.visible).map(y=>esc(y.id)).join(' · ')+'</small>';
    if(id==='features')extra='<small>'+doc.homepage.feature_cards.filter(y=>y.visible).map(y=>esc(y.title)).join(' · ')+'</small>';
    if(id==='why')extra='<small>'+doc.homepage.why_points.map(esc).join(' · ')+'</small>';
    if(id==='hero' && x.image_url)extra+='<img src="'+esc(x.image_url)+'" style="display:block;width:100%;max-height:92px;object-fit:contain;margin:8px 0" alt="">';
    return '<article><h3>'+esc(x.title)+'</h3><p>'+esc(x.description)+'</p>'+extra+'</article>';
  }).join('');
  $('preview-footer').innerHTML=doc.footer.map(group=>'<div><b>'+esc(group.title)+'</b>'+group.links.slice(0,5).map(link=>'<small>'+esc(link.label)+'</small>').join('')+'</div>').join('');
  // Custom pages remain draft-only until publication. The existing public pages are never replaced.
  $('preview-window').classList.toggle('mobile',state.viewport==='mobile');
}
function move(path,index,delta){
  const array=get(path),next=index+delta;
  if(!Array.isArray(array)||next<0||next>=array.length)return;
  [array[index],array[next]]=[array[next],array[index]];mark();render();
}
function add(path){
  const arr=get(path);if(!Array.isArray(arr))return;
  if(path==='homepage.why_points')arr.push('New benefit');
  else if(path==='navigation')arr.push({id:makeId('nav-'),label:'New Menu',url:'/features',visible:true});
  else if(path==='footer')arr.push({id:makeId('col-'),title:'New Footer Group',links:[]});
  else if(path.startsWith('footer.')&&path.endsWith('.links'))arr.push({label:'New Link',url:'/features'});
  else if(path==='faqs')arr.push({question:'New question',answer:'Add a clear answer.',visible:true});
  else if(path==='custom_pages')arr.push({slug:makeId('page-'),title:'New Information Page',intro:'',body:'',image_url:'',visible:false});
  else if(path==='banners.items')arr.push({
    id:makeId('banner-'),title:'New Banner',subtitle:'',desktop_image:'',mobile_image:'',
    cta_label:'Learn More',cta_url:'/features',active:false,priority:0,start_at:null,end_at:null
  });
  mark();render();
}
function remove(path,index){
  const arr=get(path);if(!Array.isArray(arr)||index<0||index>=arr.length)return;
  if(!confirm('Remove this item from your unpublished draft? Existing published version remains unchanged.'))return;
  arr.splice(index,1);mark();render();
}
async function mediaLoad(page=1){
  const result=await api('admin/website-cms/media?page='+page+'&per_page=50');
  if(page===1)state.media=result.data||[];else state.media.push(...(result.data||[]));
  state.mediaPage=result.current_page||1;state.mediaLast=result.last_page||1;
}
async function upload(file,slot){
  if(!state.manage)throw Error('Content management permission required.');
  if(!file||!file.size)throw Error('पहले image चुनें।');
  if(file.size>4*1024*1024)throw Error('Image 4 MB से बड़ी नहीं हो सकती।');
  const payload=new FormData();payload.append('slot',slot);payload.append('file',file);
  return api('admin/website-cms/media','POST',payload);
}
async function load(){
  const [cms,me]=await Promise.all([api('admin/website-cms'),api('admin/me')]);
  state.manage=Array.isArray(me.permissions)&&me.permissions.includes('content.manage');
  state.defaults=cms.defaults;state.published=cms.published;
  state.revision=Number(cms.revision);state.publishedVersion=Number(cms.published_version);
  state.doc=cpy(cms.draft);state.history=cms.history||[];state.scheduledAt=cms.scheduled_at||null;state.dirty=false;
  await mediaLoad(1);
  app.hidden=false;render();note(state.manage?'Draft loaded. Changes first Save Draft, then Publish.':'Read-only Content Manager: content.manage permission required.');
}
async function save(){
  if(!state.manage)return;
  const btn=$('save');btn.disabled=true;
  try{
    const out=await api('admin/website-cms/draft','PUT',{content:state.doc,expected_revision:state.revision});
    state.revision=Number(out.revision);state.doc=cpy(out.draft);
    state.scheduledAt=out.scheduled_at||null;state.dirty=false;render();
    note('Draft saved successfully. Public Website अभी unchanged है।','success');
  }catch(e){note(e.message,'error');render()}finally{btn.disabled=!state.manage;}
}
async function release(kind){
  if(state.dirty)throw Error('पहले Save Draft करें। Unsaved values Publish नहीं होंगी।');
  const reason=(kind==='restore' ? $('restore-reason'):$('release-reason')).value.trim();
  if(reason.length<8)throw Error('Reason कम से कम 8 characters होना चाहिए।');
  let result;
  if(kind==='publish'){
    if(!confirm('Publish approved website content publicly now?'))return;
    result=await api('admin/website-cms/publish','POST',{expected_revision:state.revision,reason});
  }else if(kind==='schedule'){
    const local=$('scheduled-at').value;
    if(!local)throw Error('पहले IST publication time चुनें।');
    const scheduled_at=fromIst(local);
    if(!confirm('Schedule this reviewed snapshot for '+local+' IST?'))return;
    result=await api('admin/website-cms/schedule','POST',{expected_revision:state.revision,reason,scheduled_at});
  }else if(kind==='restore'){
    const version=Number($('restore-version').value);
    if(!version)throw Error('पहले historical published version चुनें।');
    if(!confirm('Publish old version '+version+' as a new restored version?'))return;
    result=await api('admin/website-cms/restore','POST',{expected_revision:state.revision,reason,version});
  }
  state.revision=Number(result.revision);state.publishedVersion=Number(result.published_version);
  state.history=result.history;state.scheduledAt=result.scheduled_at||null;
  state.doc=cpy(result.draft);state.dirty=false;render();
  note(kind==='publish'?'Public Website content published.':kind==='schedule'?'Scheduled content snapshot saved.':'Previous version restored as new publication.','success');
}
async function run(action){
  if(action==='cancel'){
    if(!state.scheduledAt||!confirm('Cancel the pending scheduled website publication?'))return;
    const data=await api('admin/website-cms/cancel-schedule','POST',{expected_revision:state.revision});
    state.revision=Number(data.revision);state.scheduledAt=null;state.dirty=false;render();note('Scheduled publication cancelled.','success');return;
  }
  await release(action);
}
workspace.addEventListener('input',e=>{
  const element=e.target, path=element.dataset.path;
  if(!path||!state.manage)return;
  let value=element.type==='checkbox'?element.checked:element.value;
  if(element.type==='number')value=value.trim()===''?0:Number(value);
  set(path,value);
});
workspace.addEventListener('change',e=>{
  const field=e.target;
  if(!state.manage)return;
  if(field.dataset.datetime){try{set(field.dataset.datetime,fromIst(field.value))}catch(err){note(err.message,'error')}}
  else if(field.dataset.path){
    const value=field.type==='checkbox'?field.checked:field.type==='number'?Number(field.value):field.value;
    set(field.dataset.path,value);
  }
});
workspace.addEventListener('click',async e=>{
  const button=e.target.closest('button');
  if(!button||!state.manage)return;
  if(button.dataset.move){move(button.dataset.move,Number(button.dataset.index),Number(button.dataset.dir));return}
  if(button.dataset.add){add(button.dataset.add);return}
  if(button.dataset.remove){remove(button.dataset.remove,Number(button.dataset.index));return}
  if(button.dataset.copy){try{await navigator.clipboard.writeText(button.dataset.copy);note('Image path copied.')}catch{note('Copy unavailable; select from image dropdown instead.','error')}return}
  if(button.dataset.mediaRefresh){try{await mediaLoad(1);render();note('Media library refreshed.')}catch(err){note(err.message,'error')}return}
  if(button.dataset.more){try{await mediaLoad(state.mediaPage+1);render()}catch(err){note(err.message,'error')}return}
  if(button.dataset.uploadLibrary){
    const file=$('library-file').files?.[0],slot=$('library-slot').value;button.disabled=true;
    try{const r=await upload(file,slot);await mediaLoad(1);render();note('Image uploaded '+r.width+'×'+r.height+'. अब dropdown में उपलब्ध है।','success')}
    catch(err){note(err.message,'error')}finally{button.disabled=false}
    return;
  }
  if(button.dataset.upload){
    const path=button.dataset.upload,slot=button.dataset.slot;
    const file=workspace.querySelector('[data-file="'+CSS.escape(path)+'"]')?.files?.[0];
    button.disabled=true;
    try{const data=await upload(file,slot);await mediaLoad(1);set(path,data.url);render();
      note('Image uploaded. Save Draft और Publish करने पर live होगी।','success');
    }catch(err){note(err.message,'error')}finally{button.disabled=false}
    return;
  }
  if(button.dataset.archive){
    if(!confirm('Archive unused image? Files in published history cannot be archived.'))return;
    try{await api('admin/website-cms/media/'+Number(button.dataset.archive),'DELETE',{});await mediaLoad(1);render();
      note('Unused image archived.','success')}catch(err){note(err.message,'error')}
    return;
  }
  const kind=button.dataset.publish?'publish':button.dataset.schedule?'schedule':button.dataset.restore?'restore':button.dataset.cancelSchedule?'cancel':null;
  if(kind){button.disabled=true;try{await run(kind)}catch(err){note(err.message,'error')}finally{button.disabled=false}}
});
document.querySelectorAll('[data-tab]').forEach(button=>button.addEventListener('click',()=>{
  state.tab=button.dataset.tab;if(state.doc)render();
}));
$('save').onclick=()=>save();
$('refresh').onclick=()=>load().catch(e=>note(e.message,'error'));
$('reset').onclick=()=>{
  if(state.dirty && !confirm('Discard your unsaved changes and reload saved draft?'))return;
  load().catch(e=>note(e.message,'error'));
};
for(const mode of ['desktop','mobile']){
  $(mode+'-preview').onclick=()=>{
    state.viewport=mode;
    $('desktop-preview').setAttribute('aria-pressed',String(mode==='desktop'));
    $('mobile-preview').setAttribute('aria-pressed',String(mode==='mobile'));
    updatePreview();
  };
}
window.addEventListener('message',async event=>{
  if(event.source!==window.parent || event.origin!==location.origin)return;
  const data=event.data;
  if(!data||data.type!=='vertex-admin-session-v1'||typeof data.token!=='string'||data.token.length<10)return;
  try{
    const u=new URL(String(data.base));
    const local=u.protocol==='http:'&&['localhost','127.0.0.1',location.hostname].includes(u.hostname);
    if(u.protocol!=='https:'&&!local)throw Error('Use HTTPS or a local development server.');
    state.base=u.href.replace(/\/+$/,'');state.token=data.token;
    await load();
  }catch(e){note(e.message,'error')}
});
})();