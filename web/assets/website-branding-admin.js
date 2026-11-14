(() => {
  'use strict';
  const $ = id => document.getElementById(id);
  const fmtDateTime = value => window.VertexDateTime.format(value);
  const form = $('branding-form');
  const keys = ['website_name','website_title','website_tagline','website_description','primary_color','accent_color','seo_title','seo_description','og_title','og_description'];
  const media = {logo:'logo_url',favicon:'favicon_url',social:'social_image_url'};
  const state = {base:'',token:'',revision:0,defaults:null,assets:{},saved:null,canManage:false,dirty:false,ready:false};

  function notice(message, error=false) {
    $('notice').textContent = String(message);
    $('notice').classList.toggle('error',error);
  }
  async function api(path,method='GET',body) {
    if (!state.token) throw Error('Admin authentication required.');
    const headers = {Accept:'application/json', Authorization:'Bearer '+state.token};
    const multipart = body instanceof FormData;
    if (body!==undefined && !multipart) headers['Content-Type']='application/json';
    const response = await fetch(state.base+'/api/v1/'+path,{
      method,headers,credentials:'omit',
      body:body===undefined?undefined:(multipart?body:JSON.stringify(body))
    });
    let data;
    try {data = await response.json();} catch {throw Error('Invalid backend response (HTTP '+response.status+').');}
    if (!response.ok || data.ok===false) throw Error(data.message || data.error || Object.values(data.errors||{}).flat().join(', ') || 'Request failed (HTTP '+response.status+').');
    return data.data??data;
  }
  function values() {
    const out={};
    for (const key of keys) out[key]=String(form.elements.namedItem(key).value).trim();
    for (const key of Object.values(media)) out[key]=state.assets[key];
    return out;
  }
  function preview() {
    if (!state.ready) return;
    const data=values();
    $('preview-name').textContent=data.website_name;
    $('preview-title').textContent=data.website_title;
    $('preview-tagline').textContent=data.website_tagline;
    $('preview-seo-title').textContent=data.seo_title;
    $('preview-seo-description').textContent=data.seo_description;
    $('preview-og-title').textContent=data.og_title;
    $('preview-og-description').textContent=data.og_description;
    $('preview-logo').src=data.logo_url;
    $('preview-social').src=data.social_image_url;
    $('preview-cta').style.backgroundColor=data.accent_color;
    $('preview-title').style.color=data.primary_color;
    $('brand-preview').style.borderColor=data.primary_color;
    $('logo-thumb').src=data.logo_url;
    $('favicon-thumb').src=data.favicon_url;
    $('social-thumb').src=data.social_image_url;
    $('version').textContent=state.dirty?'Unsaved Changes':'Draft Saved · rev '+state.revision;
  }
  function populate(data) {
    state.revision=data.revision;
    state.defaults=data.defaults;
    state.saved=data.draft;
    state.assets={logo_url:data.draft.logo_url,favicon_url:data.draft.favicon_url,social_image_url:data.draft.social_image_url};
    for (const key of keys) form.elements.namedItem(key).value=data.draft[key]??'';
    $('history').replaceChildren(new Option('Select previous version',''));
    for (const item of data.history) {
      $('history').append(new Option('Version '+item.version+' · '+fmtDateTime(item.published_at)+' · '+item.reason,item.version));
    }
    $('version').textContent='Published v'+data.published_version+' · Draft rev '+data.revision;
    state.dirty=false;
    state.ready=true;
    form.hidden=false;
    preview();
  }
  async function load() {
    const [data,me]=await Promise.all([api('admin/website-branding'),api('admin/me')]);
    state.canManage=Array.isArray(me.permissions)&&me.permissions.includes('settings.write');
    populate(data);
    for (const control of form.querySelectorAll('input, textarea, select, button')) {
      if (control.id==='history') continue;
      control.disabled=!state.canManage;
    }
    if (!state.canManage) notice('Read-only branding preview. Changes require settings.write permission.');
    else notice('Branding Draft तैयार है। Publish से पहले सभी sections और previews देखें।');
  }
  function markDirty(){state.dirty=true;preview();}
  form.addEventListener('input',markDirty);
  form.addEventListener('change',markDirty);
  for(const mode of ['desktop','mobile']) {
    $('preview-'+mode).addEventListener('click',()=>{
      $('brand-preview').classList.toggle('mobile-preview',mode==='mobile');
      $('preview-desktop').setAttribute('aria-pressed',String(mode==='desktop'));
      $('preview-mobile').setAttribute('aria-pressed',String(mode==='mobile'));
    });
  }
  $('reset-draft').onclick=()=>load().catch(e=>notice(e.message,true));
  form.onsubmit=async event=>{
    event.preventDefault();
    if (!form.reportValidity()) return;
    const button=$('save-draft');button.disabled=true;
    try {
      const saved=await api('admin/website-branding/draft','PUT',{...values(),expected_revision:state.revision});
      populate(saved);
      notice('Draft saved. Public Website तब तक नहीं बदलेगी जब तक Publish नहीं किया जाता।');
    }catch(e){notice(e.message,true)}finally{button.disabled=!state.canManage;}
  };
  for (const [slot,key] of Object.entries(media)) {
    document.querySelector('[data-upload="'+slot+'"]').addEventListener('click',async()=>{
      const file=$(slot+'-file').files?.[0];
      if(!file){notice('पहले image file चुनें।',true);return;}
      const button=document.querySelector('[data-upload="'+slot+'"]');button.disabled=true;
      try{
        const data=new FormData();data.append('slot',slot);data.append('file',file);
        const result=await api('admin/website-branding/upload','POST',data);
        state.assets[key]=result.url;
        markDirty();
        notice('Image uploaded ('+result.width+' × '+result.height+'). Save Draft और Publish करना बाकी है।');
      }catch(e){notice(e.message,true)}finally{button.disabled=!state.canManage;}
    });
    document.querySelector('[data-reset="'+slot+'"]').addEventListener('click',()=>{
      if(!state.defaults) return;
      state.assets[key]=state.defaults[key];
      markDirty();notice('Official image selected. Save Draft और Publish के बाद लागू होगी।');
    });
  }
  $('publish').onclick=async()=>{
    if(state.dirty){notice('पहले Save Draft करें। Unsaved values Publish नहीं होंगी।',true);return;}
    const reason=$('publish-reason').value.trim();
    if(reason.length<8){notice('Publish reason कम से कम 8 characters लिखें।',true);return;}
    if(!confirm('यह बदलाव public website पर लागू होगा। Publish करें?'))return;
    const b=$('publish');b.disabled=true;
    try{
      const result=await api('admin/website-branding/publish','POST',{expected_revision:state.revision,reason});
      populate(result);$('publish-reason').value='';
      notice('Website Branding version '+result.published_version+' published. Public cache को refresh होने में 60 seconds तक लग सकते हैं।');
    }catch(e){notice(e.message,true)}finally{b.disabled=!state.canManage;}
  };
  $('restore').onclick=async()=>{
    const version=Number($('history').value),reason=$('restore-reason').value.trim();
    if(!version){notice('Restore करने के लिए पुराना published version चुनें।',true);return;}
    if(reason.length<8){notice('Restore reason कम से कम 8 characters लिखें।',true);return;}
    if(!confirm('Version '+version+' की published branding फिर लागू करें?'))return;
    const b=$('restore');b.disabled=true;
    try{
      const result=await api('admin/website-branding/restore','POST',{version,expected_revision:state.revision,reason});
      populate(result);$('restore-reason').value='';
      notice('Version '+version+' का snapshot नई published version '+result.published_version+' के रूप में restored।');
    }catch(e){notice(e.message,true)}finally{b.disabled=!state.canManage;}
  };
  window.addEventListener('message',async event=>{
    if(event.source!==window.parent||event.origin!==location.origin)return;
    const data=event.data;
    if(!data||data.type!=='vertex-admin-session-v1'||typeof data.token!=='string'||data.token.length<10)return;
    try {
      const url=new URL(String(data.base));
      const local=url.protocol==='http:'&&['localhost','127.0.0.1',location.hostname].includes(url.hostname);
      if(url.protocol!=='https:'&&!local)throw Error('HTTPS required.');
      state.base=url.href.replace(/\/+$/,'');
      state.token=data.token;
      await load();
    }catch(e){notice(e.message,true);}
  });
})();
