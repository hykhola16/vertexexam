/** Vertex Exam Part 13 student application. No sample student records; all learning data from Laravel. */
import {api,get,post,put,patch,del,segment,unwrapPage,setToken,hasToken,setUnauthorizedHandler,restoreBrowserSession} from './student-api.js';
import {esc,label,printable,bilingual,StudentPlayer} from './student-player.js?v=20261124-1';
import {mountAddress} from './student-address.js';
const root=document.querySelector('#root'),toast=document.querySelector('#toast');
const displayDateTime=value=>window.VertexDateTime.format(value);
const safePrefs={getItem(key){try{return localStorage.getItem(key);}catch{return null;}},setItem(key,value){try{localStorage.setItem(key,value);}catch{/* private mode */}}};
const ctx={user:null,exams:[],registrationExams:[],registrationCatalogLoaded:false,practicePreset:null,exam:null,lang:safePrefs.getItem('vx_lang')==='en'?'en':'hi',theme:safePrefs.getItem('vx_theme')==='dark'?'dark':'light',flow:null,player:null,routeVersion:0,pending:false,reviewTexts:new Map(),reviewTimers:[]};
const mockAttemptLabel=(record,lang=ctx.lang)=>{
 const name=label(record,lang);const clean=name==='—'?'Mock Test':name;
 const number=Number(record?.mock_attempt_number||record?.attempt_number||1);
 return number>1?`${clean} - #${number}`:clean;
};

// Original reference visual vocabulary: Lucide-style inline SVGs replace the old Unicode symbols.
// All icons use semantic names and inherit the same blue/nav/status color system as the approved screens.
const vxPaths={
 home:'<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/>',
 tests:'<rect x="5" y="3" width="14" height="19" rx="2"/><path d="M9 3h6v4H9zM9 12l1.5 1.5L13 11m-4 6h6"/>',
 weakness:'<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/><path d="m12 12 7-7m-2-1 3 1-1 3"/>',
 results:'<path d="M4 20V11h4v9M10 20V7h4v13M16 20V3h4v17"/>',
 profile:'<circle cx="12" cy="7" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
 exams:'<path d="m3 8 9-5 9 5-9 5-9-5zm0 4 9 5 9-5M3 16l9 5 9-5"/>',
 practice:'<circle cx="12" cy="12" r="8"/><path d="m12 12 6-6m-5-3 5 1 1 5"/>',
 recovery:'<path d="M3 11a9 9 0 1 1 2 6M3 5v6h6"/>',
 calendar:'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18"/>',
 chart:'<path d="M3 20V4m0 16h18M7 15l4-5 4 3 5-7"/>',
 alert:'<path d="M18 8a6 6 0 0 0-12 0c0 7-3 8-3 10h18c0-2-3-3-3-10zM10 21h4"/>',
 help:'<circle cx="12" cy="12" r="9"/><path d="M9 9a3 3 0 0 1 6 0c0 2-3 2-3 4m0 4h.01"/>',
 settings:'<circle cx="12" cy="12" r="3"/><path d="M12 2v3m0 14v3M2 12h3m14 0h3M4.9 4.9l2 2m10.2 10.2 2 2M19.1 4.9l-2 2M6.9 17.1l-2 2"/>',
 crown:'<path d="m2 8 5 4 5-7 5 7 5-4-2 12H4L2 8z"/>',
 chat:'<rect x="3" y="4" width="18" height="14" rx="3"/><path d="m8 18-3 3v-3m3-8h.01M12 10h.01M16 10h.01"/>',
 menu:'<path d="M4 6h16M4 12h16M4 18h16"/>',
 lock:'<rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>',
 target:'<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/>',
 book:'<path d="M3 4c4-1 7 0 9 2 2-2 5-3 9-2v15c-4-1-7 0-9 2-2-2-5-3-9-2V4zM12 6v15"/>',
 layers:'<path d="m12 3 9 5-9 5-9-5 9-5zm-9 9 9 5 9-5m-18 5 9 5 9-5"/>',
 arrow:'<path d="M4 12h16m-6-6 6 6-6 6"/>',
 clock:'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l4 2"/>',
 trophy:'<path d="M8 4h8v12a4 4 0 0 1-8 0V4zm0 2H4v3a4 4 0 0 0 4 4m8-7h4v3a4 4 0 0 1-4 4M12 20v2M8 22h8"/>',
 check:'<path d="m5 12 4 4L19 6"/>',
 search:'<circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/>',
 revise:'<path d="M20 11a8 8 0 1 0-3 6M20 4v7h-7"/>',
 cover:'<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 9h10M7 13h10M7 17h6"/>',
};
const vxIcon=(name,extra='')=>`<svg class="vx-icon ${extra}" aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.95" stroke-linecap="round" stroke-linejoin="round">${vxPaths[name]||vxPaths.tests}</svg>`;
const vxAsset=(name,cls='')=>`<img class="vx-asset ${cls}" src="./assets/approved/${name}.png" alt="" loading="lazy">`;

const links=[['dashboard','home','Home'],['exams','exams','Exams & Syllabus'],['test-center','tests','Test Center'],['tests','tests','Mock & Live Tests'],['practice','practice','Smart Practice'],['bookmarks','book','My Bookmarks'],['weakness','weakness','Weakness'],['recovery','recovery','Recovery & Revision'],['results','results','Results'],['analytics','chart','Analytics'],['notifications','alert','Notifications'],['profile','profile','Profile'],['support','help','Support'],['plans','crown','Plans & Billing'],['settings','settings','Settings']];
const tabLinks=[['dashboard','home','Home'],['tests','tests','Tests'],['weakness','weakness','Weakness'],['results','results','Results'],['profile','profile','Profile']];
const screenTitle={dashboard:'होम डैशबोर्ड',exams:'परीक्षा चुनें',syllabus:'पाठ्यक्रम',tests:'टेस्ट सेंटर','test-center':'टेस्ट सेंटर',instructions:'टेस्ट निर्देश',play:'मॉक / प्रैक्टिस',result:'परीक्षा परिणाम',review:'उत्तर एवं समाधान',leaderboard:'लाइव लीडरबोर्ड',practice:'स्मार्ट अभ्यास',weakness:'कमज़ोरी विश्लेषण', 'weak-concept':'कमजोर टॉपिक',recovery:'रिकवरी एवं रिवीज़न',revision:'स्मार्ट रिवीज़न',results:'टेस्ट इतिहास',analytics:'प्रदर्शन विश्लेषण',profile:'मेरी प्रोफाइल','edit-profile':'प्रोफाइल बदलें',plans:'प्लान और भुगतान',notifications:'सूचनाएँ',settings:'सेटिंग्स और सहायता',support:'सहायता'};
const bottomNav=current=>`<nav class="mobile-bottom" aria-label="Primary student navigation">${tabLinks.map(([key,icon,title])=>`<a href="#/${key}" class="${current===key?'active':''}" ${current===key?'aria-current="page"':''}><span class="tab-symbol" aria-hidden="true">${vxIcon(icon)}</span><span>${title}</span></a>`).join('')}</nav>`;
const t=(hi,en)=>ctx.lang==='hi'?hi:en;
const s=v=>esc(v);const route=()=>location.hash.replace(/^#\/?/,'').split('/').filter(Boolean).map(decodeURIComponent);
const head=(name,desc='',action='')=>`<div class="pagehead"><div><p class="eyebrow">Vertex Exam · STUDENT LEARNING</p><h1>${s(name)}</h1><p class="lead">${s(desc)}</p></div>${action}</div>`;
const empty=(message)=>`<div class="blank">${s(message)}</div>`;
const panel=(content,title='')=>`<section class="panel">${title?`<h2>${s(title)}</h2>`:''}${content}</section>`;
const btn=(text,action,value='',cls='')=>`<button type="button" class="btn ${cls}" data-action="${s(action)}" data-value="${s(value)}">${s(text)}</button>`;
const pager=(page,action)=>`<div class="row between section"><span class="muted">Page ${Number(page.current_page||1)} of ${Number(page.last_page||1)} · ${Number(page.total||0)} records</span><div class="row">${btn('Previous',action,Math.max(1,Number(page.current_page)-1),'small')}${btn('Next',action,Math.min(Number(page.last_page||1),Number(page.current_page||1)+1),'small')}</div></div>`;
function notify(message,error=false){toast.textContent=message;toast.classList.toggle('error',error);toast.hidden=false;clearTimeout(notify.timeout);notify.timeout=setTimeout(()=>toast.hidden=true,5500);}
function stopPlayer(){if(ctx.player){ctx.player.stop();ctx.player=null;}for(const x of ctx.reviewTimers){clearTimeout(x);clearInterval(x);}ctx.reviewTimers=[];ctx.reviewTexts.clear();}
function navigate(target){location.hash=`#/${target}`;}
function updateSettings(){document.body.dataset.theme=ctx.theme;document.body.dataset.lang=ctx.lang;document.documentElement.lang=ctx.lang;}
function navMarkup(){const current=route()[0]||'dashboard';return links.map(([key,icon,name])=>`<a href="#/${key}" class="${current===key?'active':''}" ${current===key?'aria-current="page"':''}><span class="nav-symbol" aria-hidden="true">${vxIcon(icon)}</span><span>${s(name)}</span></a>`).join('');}
function frame(content,title='Dashboard'){
 const curr=route()[0]||'dashboard';const labelHi=screenTitle[curr]||title;
 root.innerHTML=`<div class="app-shell screen--${s(curr)}"><aside class="side" id="nav-side" aria-label="Student navigation"><a href="./" class="brand"><img class="vx-wordmark" src="./assets/approved/vertexexam-official-logo.png" alt="Vertex Exam — Practice Analyze Improve"></a><h2>Study & Practice</h2><nav class="nav" aria-label="Sections">${navMarkup()}</nav><div class="spacer"></div><a class="btn small" href="./">↗ Public website</a><button type="button" class="btn small" data-action="logout">Sign out</button></aside><button id="mobile-mask" class="mobile-mask" aria-label="Close menu" data-action="menu-close"></button><div class="main"><header class="topbar"><div class="title-row"><button class="btn small navbutton" type="button" data-action="menu-open" aria-label="Open menu">${vxIcon("menu")}</button><img class="vx-mobile-brand" src="./assets/approved/vertexexam-official-logo.png" alt="Vertex Exam"><strong class="vx-page-name">${s(ctx.lang==='hi'?labelHi:title)}</strong></div><div class="actions"><span class="tag blue">${s(ctx.exam?label(ctx.exam,ctx.lang):t('परीक्षा चुनें','Select Exam'))}</span><span class="userchip">${s(ctx.user?.name||'Student')}</span><button type="button" class="btn small" data-action="theme" aria-label="Change theme">${ctx.theme==='dark'?'☀':'☾'}</button></div></header><main id="main" tabindex="-1" class="container">${content}</main></div>${bottomNav(curr)}</div>`;
}
function loading(){frame(head(t('लोड हो रहा है…','Loading…'))+panel('<p role="status" class="muted">Fetching your latest information securely…</p>'));}
function fail(error,title='Unable to load'){frame(head(title,'Server data could not be retrieved.')+panel(`<div class="error" role="alert">${s(error.message||error)}</div><div class="section">${btn('Retry','refresh')}</div>`));}
const examSlug=()=>ctx.exam?.slug||null;
const epath=suffix=>`/exams/${segment(examSlug())}/${suffix}`;
const examGuard=()=>!ctx.exam?`${head('Choose your exam','Set a primary exam to keep all learning records exam-scoped.')}${panel(`${empty('Choose a published exam on the Exams page before taking a test or using practice.')}${btn('Choose exam','go','exams','primary')}`)}`:null;
async function refreshIdentity(){ctx.user=await get('/auth/me');ctx.lang=ctx.user?.locale==='en'?'en':'hi';safePrefs.setItem('vx_lang',ctx.lang);ctx.exams=await get('/exams');const preferred=ctx.user.exam_preferences?.[0];ctx.exam=ctx.exams.find(e=>e.slug===preferred)||null;}
async function ensureRegistrationCatalog(){if(ctx.registrationCatalogLoaded)return;try{ctx.registrationExams=await get('/exams/registration-catalog');}catch{ctx.registrationExams=[];}ctx.registrationCatalogLoaded=true;}
function callbackLogout(){stopPlayer();setToken(null);ctx.user=null;ctx.exam=null;ctx.flow=null;navigate('login');showAuth('login');}
setUnauthorizedHandler(()=>{callbackLogout();notify('Session ended. Please sign in again.',true);});
function authField(name,title,type='text',extra=''){const symbol=({identifier:'profile',phone:'profile',email:'profile',name:'profile',password:'lock',password_confirmation:'lock',otp:'lock'})[name]||'check';return `<label class="field vx-auth-field"><span class="vx-auth-label">${vxIcon(symbol)} ${s(title)}</span><input name="${s(name)}" type="${s(type)}" ${extra}></label>`;}
function registrationExamField(){const rows=ctx.registrationExams||[];if(!rows.length)return '';return `<fieldset class="vx-registration-exams"><legend>Choose Your Target Exam <span>(optional)</span></legend>${rows.map(exam=>{const selectable=exam.selectable===true||exam.status==='published';const name=s(label(exam,ctx.lang)||exam.name_en||exam.slug);return `<label class="vx-registration-exam ${selectable?'':'is-coming'}"><input type="radio" name="exam_slug" value="${s(exam.slug)}" ${selectable?'':'disabled'}><span><strong>${name}</strong><small>${selectable?(ctx.lang==='hi'?'Active exam':'Active'):(ctx.lang==='hi'?'जल्द आ रहा है':'Coming Soon')}</small></span></label>`}).join('')}</fieldset>`;}
function authMode(){return ['login','register','otp','forgot','reset'].includes(route()[0])?route()[0]:'login';}
function showWelcome(){
 const features=[['mock-test','Mock Tests','Exam-like experience'],['live-test','Live Tests','Compete & improve'],['weakness','Find Weakness','Know your gaps'],['smart-practice','Smart Practice','Personalized questions'],['analytics','Detailed Analysis','Track progress'],['revision','Recovery & Revision','Turn weakness into strength'],['exams','Multiple Exams','Exam-wise practice'],['video-future','Learn from Videos','Coming in future update']];
 root.innerHTML=`<div class="vx-welcome"><div class="vx-welcome-card"><div class="vx-welcome-top"><img class="vx-wordmark" src="./assets/approved/vertexexam-official-logo.png" alt="Vertex Exam"></div><div class="vx-welcome-main"><div class="vx-welcome-intro"><h1>Your <em>Success</em><br>Our Focus.</h1><p>Smart Practice. Real Analysis.<br>Better Results.</p></div><img class="vx-welcome-student" src="./assets/approved/welcome-student-original.png" alt="Student holding books"></div><div class="vx-welcome-grid">${features.map(([im,title,desc])=>`<div class="vx-welcome-feature">${vxAsset(im)}<strong>${s(title)}</strong></div>`).join('')}</div><div class="vx-welcome-actions"><a href="#/register" class="btn primary">Get Started ${vxIcon('arrow')}</a><a href="#/login" class="btn">Login to Your Account</a></div><p class="vx-welcome-foot">Join aspirants preparing with <b>Vertex Exam</b></p></div></div>`;
}
function showAuth(type=authMode()){
 stopPlayer();const form={login:`${authField('identifier','Mobile number / Verified email','text','required autocomplete="username"')}${authField('password','Password','password','required autocomplete="current-password"')}${btnSubmit('Login')}`,register:`${authField('name','Full name','text','required minlength="2" maxlength="160" autocomplete="name"')}${authField('phone','Indian mobile number','tel','required inputmode="tel"')}${authField('email','Email (optional)','email','autocomplete="email"')}${authField('password','Password (minimum 8 characters)','password','required minlength="8" autocomplete="new-password"')}${authField('password_confirmation','Confirm password','password','required minlength="8" autocomplete="new-password"')}${registrationExamField()}<label class="row"><input type="checkbox" name="accepted_terms" value="1" required> I accept the <a href="./terms" target="_blank" rel="noopener">Terms</a> & <a href="./privacy" target="_blank" rel="noopener">Privacy Policy</a>.</label>${btnSubmit('Request WhatsApp OTP')}`,otp:`<p class="muted">${s(ctx.flow?.description||'Enter the OTP received for your account.')}</p>${authField('otp','6-digit OTP','text','class="vx-otp-six" required inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code"')}${btnSubmit('Verify OTP')}${ctx.flow?.challenge_id?btn('Resend OTP','resend'):''}`,forgot:`${authField('phone','Registered mobile number','tel','required')}${btnSubmit('Send password reset OTP')}`,reset:`${ctx.flow?.reset_token?`${authField('password','New password','password','minlength="8" required autocomplete="new-password"')}${authField('password_confirmation','Confirm password','password','minlength="8" required autocomplete="new-password"')}`:`${authField('otp','6-digit OTP','text','class="vx-otp-six" required inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code"')}`}${btnSubmit(ctx.flow?.reset_token?'Set new password':'Verify reset OTP')}`};
 const titles={login:'Login to Your Account',register:'Create Your Account',otp:'Verify Your Mobile Number',forgot:'Forgot Password?',reset:'Set New Password'};
 root.innerHTML=`<div class="auth"><aside class="auth-art"><a class="brand" href="./"><img class="vx-wordmark" src="./assets/approved/vertexexam-official-logo.png" alt="Vertex Exam"></a><p class="eyebrow" style="color:#b6d1ff">HARYANA EXAM PREPARATION</p><div class="auth-illustration" aria-hidden="true"><img src="./assets/approved/auth-${({login:"login",register:"register",otp:"otp",forgot:"forgot",reset:"forgot"})[type]||"login"}.png" alt=""></div><h2>Prepare smarter.<br>Improve every day.</h2><p>Mock Tests · Weakness-based Practice · Reliable Results · Independent Recovery</p><div class="row"><span class="tag" style="color:white">✧ Personalized</span><span class="tag" style="color:white">◎ Server-verified</span></div></aside><div class="auth-card"><p class="eyebrow">SECURE STUDENT ACCESS</p><h1>${titles[type]||titles.login}</h1><span class="sr-only">Welcome back</span><p class="muted">${type==='login'?'अपनी परीक्षा तैयारी जारी रखें।':'सत्यापन पूरा होने पर ही अकाउंट सक्रिय होगा।'}</p><form id="auth-form" data-mode="${s(type)}">${type==='login'?`<input type="checkbox" name="otp_login" class="vx-sr-otp-checkbox" aria-hidden="true" tabindex="-1">`:''}${form[type]||form.login}</form>${type==='login'?`<div class="vx-otp-divider"><span>Or continue with</span></div><button type="button" class="btn vx-otp-login" data-action="otp-login">${vxIcon("chat")} Login with OTP</button><div class="vx-new-account">New to Vertex Exam?<p>Create your account and start your preparation today.</p><a class="btn" href="#/register">Create New Account</a></div>`:''}<div class="authlinks"><a href="#/login">Sign in</a><a href="#/register">Create account</a><a href="#/forgot">Forgot password?</a></div><div class="auth-quick">${vxIcon("lock")} Your information is safe with us</div></div></div>`;
}
function btnSubmit(str){return `<button type="submit" class="btn primary" style="width:100%">${s(str)} →</button>`;}
async function authenticate(data){const token=data?.access_token;if(!token)throw new Error('Login response did not include an access token');setToken(token);try{await refreshIdentity();ctx.flow=null;navigate('dashboard');}catch(err){setToken(null);throw err;}}
async function submitAuth(form){if(ctx.pending)return;ctx.pending=true;const btn=form.querySelector('[type=submit]');btn.disabled=true;const d=Object.fromEntries(new FormData(form));const mode=form.dataset.mode;try{
 if(mode==='login'){if(d.otp_login){const challenge=await post('/auth/login/otp/start',{phone:d.identifier});ctx.flow={purpose:'login',...challenge,description:'WhatsApp login OTP'};navigate('otp');}else{await authenticate(await post('/auth/login/password',{identifier:d.identifier,password:d.password,device_name:'Vertex Exam Student Web'}));}}
 if(mode==='register'){const challenge=await post('/auth/register/start',{name:d.name,phone:d.phone,email:d.email||null,password:d.password,password_confirmation:d.password_confirmation,accepted_terms:d.accepted_terms==='1',locale:ctx.lang,exam_slug:d.exam_slug||null});ctx.flow={purpose:'register',...challenge,description:'Registration OTP sent to your mobile'};navigate('otp');}
 if(mode==='otp'){if(!ctx.flow?.challenge_id)throw new Error('Your OTP session has expired. Start again.');const p=ctx.flow.purpose==='register'?'/auth/register/verify':'/auth/login/otp/verify';const data=await post(p,{challenge_id:ctx.flow.challenge_id,otp:d.otp,device_name:'Vertex Exam Student Web'});await authenticate(data);}
 if(mode==='forgot'){const challenge=await post('/auth/password/forgot',{phone:d.phone});ctx.flow={purpose:'reset',...challenge};navigate('reset');}
 if(mode==='reset'){if(!ctx.flow)throw new Error('Start password recovery again');if(!ctx.flow.reset_token){const got=await post('/auth/password/verify',{challenge_id:ctx.flow.challenge_id,otp:d.otp});ctx.flow.reset_token=got.reset_token;navigate('reset');showAuth('reset');}else{await post('/auth/password/reset',{reset_token:ctx.flow.reset_token,password:d.password,password_confirmation:d.password_confirmation});ctx.flow=null;navigate('login');notify('Password updated. Sign in with your new password.');}}
 }catch(err){notify(err.message,true);}finally{ctx.pending=false;btn.disabled=false;}}
const fmtDate=x=>s(displayDateTime(x));
const listRow=(title,subtitle,actions='')=>`<div class="list-item"><div><strong>${s(title)}</strong>${subtitle?`<small>${s(subtitle)}</small>`:''}</div><div class="row">${actions}</div></div>`;
const percent=v=>v===null||v===undefined?'—':`${Number(v).toFixed(1)}%`;
const metric=(title,value,icon='results')=>`<section class="panel"><div class="row between"><span class="metric-label">${s(title)}</span><span class="badge-icon">${vxIcon(({"▥":"results","◎":"target","▣":"tests","↗":"recovery","▦":"cover","◉":"practice"})[icon]||icon)}</span></div><div class="metric">${s(printable(value))}</div></section>`;
async function dashboard(){
 const tasks=[get(`/student/analytics/progress${ctx.exam?`?exam_id=${Number(ctx.exam.id)}`:''}`),get(`/student/results?per_page=5${ctx.exam?`&exam_id=${Number(ctx.exam.id)}`:''}`),get('/attempts?status=active&per_page=5'),...(ctx.exam?[get(epath('revision/due')),get(epath('weakness/priorities'))]:[])];
 const results=await Promise.allSettled(tasks),data=i=>results[i]?.status==='fulfilled'?results[i].value:null;
 const progress=data(0)?.progress||[],last=progress.at(-1),active=unwrapPage(data(2)).items,due=data(3)?.due||[],weak=data(4)?.data?.priorities||[];
 const errors=results.filter(x=>x.status==='rejected').map(x=>x.reason?.message).filter(Boolean),examName=ctx.exam?label(ctx.exam,ctx.lang):'Select target exam';
 const hero=`<section class="vx-home-greeting"><div class="vx-avatar">${vxIcon('profile')}</div><div><h1>${t('नमस्ते','Good to see you')}, ${s(ctx.user?.name||'Student')}!</h1><p>${t('अपनी तैयारी आगे बढ़ाएँ','Let’s continue your preparation')}</p></div><a href="#/notifications" class="vx-alert-btn" aria-label="Notifications">${vxIcon('alert')}</a></section><a href="#/exams" class="vx-target-chip">${vxIcon('target')} <span>Target Exam: <strong>${s(examName)}</strong></span><span aria-hidden="true">⌄</span></a><section class="vx-home-hero"><div class="vx-home-hero-copy"><h2>Continue <span>Practice</span></h2><p>Pick up where you left off and prepare for ${s(examName)}.</p>${btn('Resume Practice','go','practice','primary')}<div class="vx-streak"><span aria-hidden="true">🔥</span><b>${s(ctx.user?.streak_days??'—')} Days</b><small>Practice Streak</small></div></div><img class="vx-book-art" src="./assets/approved/approved-dashboard-book.png" alt="Vertex Exam study illustration"></section>`;
 const live=`<div class="vx-upcoming"><span class="vx-upcoming-icon">${vxIcon('calendar')}</span><div><strong>Mock & Live Tests <span class="vx-live-pill">EXPLORE</span></strong><small>Find available tests for ${s(examName)}</small></div>${btn('View Details','go','tests','small')}</div>`;
 const links=`<nav class="vx-home-shortcuts" aria-label="Study quick actions"><a href="#/tests">${vxAsset('mock-test')}<strong>Mock Tests</strong></a><a href="#/practice">${vxAsset('weakness')}<strong>Weakness Practice</strong></a><a href="#/results">${vxAsset('analytics')}<strong>Results</strong></a><a href="#/revision">${vxAsset('revision')}<strong>Revision</strong></a></nav>`;
 const cards=`<div class="vx-home-section-title"><h2>Your Progress</h2><span>${s(examName)}</span></div><div class="grid cols3 vx-progress-stats">${metric('Accuracy',last?.accuracy_pct!==undefined?percent(last.accuracy_pct):'—','target')}${metric('Questions / Tests',unwrapPage(data(1)).total,'layers')}${metric('Latest Mock Score',last?.score??'—','trophy')}</div>`;
 const weakness=`<div class="vx-home-section-title"><h2>Weak Topics</h2><a href="#/weakness">Practice All ${vxIcon('arrow')}</a></div><div class="vx-home-weak-grid">${weak.length?weak.slice(0,3).map((x,i)=>`<article class="vx-topic-card"><span class="vx-topic-icon">${vxIcon(['target','layers','practice'][i])}</span><strong>${s(label(x,ctx.lang))}</strong><span class="vx-severity ${s(['weak','needs','medium'].includes(String(x.severity).toLowerCase())?'alert':'')}">${s(x.severity||'Priority')}</span>${btn('Practice →','go','practice','small')}</article>`).join(''):panel(empty('Your weak topics will appear after sufficient verified test evidence.'))}</div>`;
 const recent=`<div class="vx-home-section-title"><h2>Recent Performance</h2><a href="#/results">View All Results ${vxIcon('arrow')}</a></div>${panel(progress.length?progress.slice(-3).reverse().map(x=>listRow(mockAttemptLabel(x),`Score ${printable(x.score)} · Accuracy ${percent(x.accuracy_pct)}`,btn('View Analysis','result-mock',x.attempt_id,'primary small'))).join(''):empty('Your verified results will appear after a completed test.'))}`;
 const resume=active.length?`<div class="section">${panel(active.map(x=>listRow(`Attempt #${x.id}`,`Started ${fmtDate(x.started_at)}`,btn('Resume Test','play-mock',x.id,'small'))).join(''),'Continue Active Tests')}</div>`:'';
 const revisions=due.length?`<div class="section">${panel(due.slice(0,3).map(x=>listRow(label(x,ctx.lang),`Revision day ${x.day_offset||'—'}`,btn('Open','go','revision','small'))).join(''),'Revision Due')}</div>`:'';
 frame(hero+live+links+cards+weakness+recent+resume+revisions+(errors.length?`<div class="section error">Some sections could not load: ${s([...new Set(errors)].join(' • '))}</div>`:''),'Home');
}
async function testCenter(){
 const types=[['full','Full Mock Test','tests'],['subject','Subject Test','target'],['topic','Topic Test','layers'],['pyq','Previous Year (PYQ)','clock'],['expert','Expert Test','trophy']];
 const typeButtons=`<nav class="vx-test-types" aria-label="Test categories">${types.map(([kind,title,icon])=>`<a href="#/tests/1/${s(kind)}" class="vx-test-type">${vxIcon(icon)}<span>${s(title)}</span></a>`).join('')}</nav>`;
 const exCards=ctx.exams.length?ctx.exams.map(ex=>`<section class="panel vx-exam-card"><div class="row between"><span class="badge-icon">${vxIcon('exams')}</span>${ctx.exam?.slug===ex.slug?'<span class="tag green">Primary exam</span>':''}</div><h2>${s(label(ex,ctx.lang))}</h2><p class="muted">Syllabus version ${s(ex.version||'—')}</p><div class="row card-action">${ctx.exam?.slug!==ex.slug?btn('Select exam','set-exam',ex.slug,'primary'):btn('Open Tests','go','tests','primary')}${btn('Syllabus','syllabus',ex.slug)}</div></section>`).join(''):empty('No published exam is available yet.');
 frame(head('Test Center','Mock Tests, Live Tests और Exam-wise Practice — सब कुछ एक ही जगह')+typeButtons+`<h2 class="vx-select-exam-title">Select Exam</h2><div class="grid cols3">${exCards}</div>`,'Test Center');
}
// Published exam catalog and immutable syllabus snapshots; never read unpublished admin taxonomy.
const syllabusItems=value=>Array.isArray(value)?value:[];
const syllabusWeight=node=>Number.isFinite(Number(node?.weight_bps))&&node?.weight_bps!==undefined
  ?`${(Number(node.weight_bps)/100).toLocaleString('en-IN',{maximumFractionDigits:2})}%`:'—';

async function examsPage(){
 const exams=syllabusItems(ctx.exams).filter(ex=>ex&&typeof ex.slug==='string'&&/^[a-zA-Z0-9_-]+$/.test(ex.slug));
 const cards=exams.map(ex=>{
  const selected=ctx.exam?.slug===ex.slug;
  const title=label(ex,ctx.lang);
  return `<article class="panel vx-catalog-card"><div class="row between"><span class="badge-icon">${vxIcon('exams')}</span><span class="tag ${selected?'green':'blue'}">${selected?t('मुख्य परीक्षा','Primary exam'):t('प्रकाशित','Published')}</span></div><h2>${s(title)}</h2><p class="muted">${t('प्रकाशित पाठ्यक्रम संस्करण','Published syllabus version')}: ${s(ex.version??'—')}</p><div class="row card-action">${selected?btn(t('मॉक टेस्ट देखें','View Mock Tests'),'go','tests','primary'):btn(t('मुख्य परीक्षा चुनें','Select Exam'),'set-exam',ex.slug,'primary')}${btn(t('पाठ्यक्रम देखें','View Syllabus'),'syllabus',ex.slug)}</div></article>`;
 }).join('');
 frame(head(t('परीक्षा और पाठ्यक्रम','Exams & Syllabus'),t('परीक्षा चुनें और उसका आधिकारिक प्रकाशित पाठ्यक्रम देखें।','Choose your target exam and explore its published syllabus.'))+`<div class="grid cols3 vx-exam-catalog">${cards||empty(t('अभी कोई प्रकाशित परीक्षा उपलब्ध नहीं है।','No published exams are available yet.'))}</div>`,'Exams & Syllabus');
}

async function syllabus(slug){
 // The slug comes from the route. Validate before using it in an API path.
 const clean=segment(slug);
 const snapshot=await get(`/exams/${clean}/syllabus`);
 if(!snapshot?.syllabus||!Array.isArray(snapshot.syllabus.subjects))throw new Error('Published syllabus is not available for this exam.');
 const exam=snapshot.syllabus.exam||ctx.exams.find(x=>x.slug===slug)||{};
 const subjects=snapshot.syllabus.subjects;
 const allMasters=subjects.flatMap(sub=>syllabusItems(sub?.masters));
 const allCategories=allMasters.flatMap(master=>syllabusItems(master?.categories));
 const allConcepts=allCategories.flatMap(category=>syllabusItems(category?.concepts));
 const selected=ctx.exam?.slug===slug;
 const banner=`<div class="row vx-syllabus-actions"><a class="btn" href="#/exams">${vxIcon('arrow')} ${t('सभी परीक्षाएँ','All Exams')}</a>${selected?btn(t('मॉक टेस्ट देखें','View Mock Tests'),'go','tests','primary'):btn(t('इसे मुख्य परीक्षा चुनें','Set as Primary Exam'),'set-exam',slug,'primary')}</div>`;
 const subjectMarkup=subjects.map((sub,idx)=>{
  const masters=syllabusItems(sub?.masters);
  const masterMarkup=masters.map(master=>{
   const categories=syllabusItems(master?.categories);
   const catMarkup=categories.map(cat=>{
    const concepts=syllabusItems(cat?.concepts);
    return `<details class="vx-syllabus-category"><summary><strong>${s(label(cat,ctx.lang))}</strong><span class="muted">${concepts.length} ${t('सूक्ष्म विषय','micro concepts')}</span></summary><ul class="vx-syllabus-concepts">${concepts.map(con=>`<li>${s(label(con,ctx.lang))}</li>`).join('')||`<li class="muted">${t('कोई विषय उपलब्ध नहीं।','No micro concepts published.')}</li>`}</ul></details>`;
   }).join('');
   return `<details class="vx-syllabus-master"><summary><strong>${s(label(master,ctx.lang))}</strong><span class="muted">${categories.length} ${t('श्रेणियाँ','categories')}</span></summary><div class="vx-syllabus-nested">${catMarkup||empty(t('इस टॉपिक में अभी कोई श्रेणी नहीं है।','No categories published in this topic.'))}</div></details>`;
  }).join('');
  return `<details class="panel vx-syllabus-subject" ${idx===0?'open':''}><summary><span class="vx-syllabus-subject-name">${vxIcon('book')}<strong>${s(label(sub,ctx.lang))}</strong></span><span class="vx-syllabus-meta">${masters.length} ${t('मुख्य टॉपिक','master topics')} · ${t('भार','Weight')} ${s(syllabusWeight(sub))}</span></summary><div class="vx-syllabus-nested">${masterMarkup||empty(t('इस विषय में अभी टॉपिक नहीं हैं।','No topics published in this subject.'))}</div></details>`;
 }).join('');
 const summary=`<div class="grid cols4 vx-syllabus-stats">${metric(t('विषय','Subjects'),subjects.length,'book')}${metric(t('मुख्य टॉपिक','Master Topics'),allMasters.length,'layers')}${metric(t('श्रेणियाँ','Categories'),allCategories.length,'cover')}${metric(t('सूक्ष्म विषय','Micro Concepts'),allConcepts.length,'target')}</div>`;
 frame(head(label(exam,ctx.lang),t('प्रकाशित पाठ्यक्रम · पूरा विषय-विभाजन','Published Syllabus · Subject-wise Breakdown'),`<span class="tag blue">Version ${s(snapshot.version??'—')}</span>`)+banner+summary+`<div class="section vx-syllabus-tree"><h2>${t('विषय → मुख्य टॉपिक → श्रेणी → सूक्ष्म विषय','Subjects → Master Topics → Categories → Micro Concepts')}</h2>${subjectMarkup||empty(t('इस परीक्षा में अभी कोई प्रकाशित विषय नहीं है।','No published subjects for this exam.'))}</div>`,'Syllabus');
}

async function testsPage(page=1,type=''){
 const guard=examGuard();if(guard){frame(guard,'Tests');return;}
 const query=`?page=${Number(page)}&per_page=12${type?`&type=${segment(type)}`:''}`;
 const [response,entitlement]=await Promise.all([get(epath(`mocks${query}`)),get('/billing/entitlement')]);
 const premium=Boolean(entitlement.premium),paged=unwrapPage(response);
 const options=['','full','subject','topic','expert','pyq','live'];
 const controls=`<div class="category-tabs" aria-label="Test type filters">${[['','सभी टेस्ट'],['full','Full Mock'],['expert','Expert Mock'],['subject','Subject Test'],['topic','Topic Test'],['pyq','PYQ'],['live','Live Tests']].map(([k,v])=>`<a href="#/tests/1/${k}" ${k===type?'aria-current="page"':''}>${s(v)}</a>`).join('')}</div><div class="toolbar"><label class="field">Filter test type<select id="test-type">${options.map(o=>`<option value="${s(o)}" ${o===type?'selected':''}>${s(o||'All types')}</option>`).join('')}</select></label></div>`;
 const cards=paged.items.map(item=>{const expert=item.type==='expert';const locked=!premium && (expert || item.premium_only || !item.is_free);
  return `<section class="panel"><div class="row between"><span class="tag blue">${vxIcon('tests')} ${s(item.type||'Test')}</span><span class="tag ${locked?'':'green'}">${locked?'🔒 Premium Only':premium?'Premium Active':'Free Eligible'}</span></div><h2 style="margin-top:13px">${s(label(item,ctx.lang))}</h2><p class="muted">${Number(item.question_count)||0} questions · ${Math.round(Number(item.duration_seconds||0)/60)} minutes</p>${item.scheduled?`<p class="muted">${s(item.scheduled.admission_state||'Scheduled')} · ${fmtDate(item.scheduled.starts_at)}</p>`:''}<div class="row card-action">${btn('Instructions','instructions',item.id,'soft')}${locked?btn('🔒 Unlock Premium','go','plans','primary'):btn('Start / Resume','start-mock',item.id,'primary')}</div></section>`;
 }).join('');
 frame(head('Mock & Live Tests',`Published tests for ${label(ctx.exam,ctx.lang)}. All eligibility checks are server enforced.`)+controls+`<div class="grid cols3">${cards||empty('There are no published tests for this filter.')}</div>${pager(paged,'test-page')}`,'Tests');
}
async function instructions(mock){
 const info=await get(epath(`mocks/${segment(mock)}/instructions`));
 const rules=String(info[`instructions_${ctx.lang}`]||info.instructions_hi||info.instructions_en||'परीक्षा शुरू करने से पहले सभी निर्देश पढ़ें।');
 const marks=info.marks||{};
 const actual=(k)=>marks[k]===null||marks[k]===undefined?'—':String(marks[k]);
 const fifth=info.fifth_option_mode==='decline'?'E = Not Attempted':info.fifth_option_mode==='answer'?'E = Answer option':'Exam specific';
 const metrics=`<div class="grid cols3 vx-instruction-metrics">${metric('प्रश्न',info.question_count,'tests')}${metric('समय',Math.round(Number(info.duration_seconds||0)/60)+' मिनट','clock')}${metric('पाँचवाँ विकल्प',fifth,'cover')}</div>`;
 const status=info.schedule?.admission_state;
 const schedule=status?`<div class="vx-notice-line"><strong>Live Test:</strong> ${s(status)}${info.schedule.starts_at?` · ${fmtDate(info.schedule.starts_at)}`:''}</div>`:'';
 const instructionHtml=rules.split(/\n+/).filter(Boolean).map((line,i)=>`<li><span>${i+1}</span><p>${s(line)}</p></li>`).join('');
 const ready=status && status!=='open'?false:true;
 const content=metrics+schedule+`<div class="vx-instruction-card"><h2>टेस्ट शुरू करने से पहले</h2><ol class="vx-rule-list">${instructionHtml}</ol><div class="vx-marks-grid"><div>सही उत्तर <b>${s(actual('correct_marks'))}</b></div><div>गलत उत्तर <b>${s(actual('wrong_marks'))}</b></div><div>E / Skip <b>${s(actual('explicit_skip_marks'))}</b></div><div>खाली प्रश्न <b>${s(actual('blank_marks'))}</b></div></div><label class="vx-consent"><input type="checkbox" id="instruction-consent" ${ready?'':'disabled'}> मैंने निर्देश और परीक्षा के नियम पढ़ लिए हैं।</label><div class="vx-instruction-actions"><a class="btn" href="#/tests">वापस जाएँ</a><button type="button" class="btn primary" data-action="start-mock" data-value="${s(mock)}" ${ready?'disabled':'disabled'}>Start Test</button></div>${!ready?'<p class="muted" role="status">यह टेस्ट अभी उपलब्ध नहीं है।</p>':''}</div>`;
 frame(head('Test Instructions','हर परीक्षा के नियम server से लागू होते हैं।')+content,'Instructions');
}
async function startMock(id){if(!ctx.exam)throw new Error('Select an exam first.');const data=await post(epath(`mocks/${segment(id)}/attempts`),{});const attempt=data.attempt_id;if(!attempt)throw new Error('Server did not provide an attempt ID.');navigate(`play/mock/${attempt}`);}
async function practicePage(){const guard=examGuard();if(guard){frame(guard,'Practice');return;}const data=await get(epath('practice/modes'));const policy=data.billing_access||{},premium=!!policy.premium;const modeNames={weakness:'Weakness Practice',coverage_gap:'Coverage Gap',subject:'Subject-wise',topic:'Topic-wise',smart_mixed:'Smart Mixed (13:7)'};const preset=ctx.practicePreset||{};const presetMode=modeNames[preset.mode]?preset.mode:'weakness';const opts=(data.modes||[]).map(x=>{const restricted=!premium && ['weakness','coverage_gap','smart_mixed'].includes(x.key);return `<option value="${s(x.key)}" ${x.key===presetMode?'selected':''} ${restricted?'disabled':''}>${s(modeNames[x.key]||x.key)}${restricted?' · Premium':x.requires_fresh_weakness?' · Needs analysis':''}</option>`;}).join('');const subjects=(data.subjects||[]).map(x=>`<option value="${Number(x.id)}">${s(label(x,ctx.lang))}</option>`).join('');const topics=(data.topics||[]).map(x=>`<option value="${Number(x.id)}">${s(label(x,ctx.lang))}</option>`).join('');const targetNote=preset.concept_id?`<p class="notice-inline">${t('चयनित कमजोर टॉपिक के लिए अभ्यास तैयार है।','Practice is preset for the selected weak topic.')}</p>`:'';const form=`${!premium?`<p class="attention">Free: ${Number(policy.free_practice_remaining||0)} प्रश्न आज बाकी हैं। Adaptive modes Premium में उपलब्ध हैं। ${btn('Premium Upgrade','go','plans')}</p>`:''}${targetNote}<div class="practice-mode-cards" role="group" aria-label="Practice mode shortcuts">${(data.modes||[]).map((x,i)=>`<button type="button" class="practice-mode-card" data-action="choose-mode" data-value="${s(x.key)}"><span>${vxAsset(['weakness','smart-practice','mock-test','exams','revision'][i%5])}</span><strong>${s(modeNames[x.key]||x.key)}</strong></button>`).join('')}</div><form id="practice-form" class="form-grid"><label class="field">Practice Mode<select name="mode" required>${opts}</select></label><label class="field">Number of questions<input name="question_count" type="number" min="1" max="${Number(data.max_questions)||50}" value="${Number(data.default_questions??20)}" required></label><label class="field">Subject (required for subject mode)<select name="subject_id"><option value="">Choose subject</option>${subjects}</select></label><label class="field">Topic (required for topic mode)<select name="topic_id"><option value="">Choose topic</option>${topics}</select></label><label class="field">Difficulty<select name="difficulty"><option value="adaptive">Adaptive</option><option value="easy">Easy</option><option value="medium">Medium</option><option value="hard">Hard</option></select></label><div class="full">${(!premium && Number(policy.free_practice_remaining||0)===0)?btn('Daily Limit Reached · View Premium','go','plans','primary'):btnSubmit('Start Practice')}</div></form>`;frame(head('Smart Practice','Select a mode. Approved questions and repeat protection are computed by the backend.')+`<div class="grid cols2">${panel(form,'Personalized session')}${panel(`<p class="tag blue">Weakness analysis: ${s(data.weakness_status)}</p><div class="stack section">${Object.values(modeNames).map(n=>`<div class="list-item"><span>${s(n)}</span><span class="tag">Available mode</span></div>`).join('')}</div>`,'Five separate modes')}</div><div class="section">${btn('Previous practice sessions','go','practice-history')}</div>`,'Practice');}
async function startPractice(form){const d=Object.fromEntries(new FormData(form));if(d.mode==='subject'&&!d.subject_id)throw new Error('Select a subject for subject-wise practice.');if(d.mode==='topic'&&!d.topic_id)throw new Error('Select a topic for topic-wise practice.');const body={mode:d.mode,question_count:Number(d.question_count),difficulty:d.difficulty};if(d.subject_id)body.subject_id=Number(d.subject_id);if(d.topic_id)body.topic_id=Number(d.topic_id);if(ctx.practicePreset?.concept_id&&['weakness','coverage_gap','smart_mixed'].includes(d.mode))body.concept_id=Number(ctx.practicePreset.concept_id);const data=await post(epath('practice/sessions'),body);const id=data.session?.id;if(!id)throw new Error('Backend did not return a practice session.');ctx.practicePreset=null;navigate(`play/practice/${id}`);}
async function practiceHistory(){const page=unwrapPage(await get('/student/practice/history'));frame(head('Practice History')+panel(page.items.map(a=>listRow(`Practice #${a.id}`,`${a.mode||'Practice'} · ${a.status||'—'}`,btn(a.status==='active'?'Resume':'Result',a.status==='active'?'play-practice':'result-practice',a.id,'small'))).join('')||empty('You have no practice sessions yet.')),'Practice History');}
async function weakness(){
 const guard=examGuard();if(guard){frame(guard,'Weakness');return;}
 const overview=await get(epath('weakness'));
 if(overview.status==='ready' && overview.data?.upgrade_required){
  const count=Number(overview.data?.concept_count||0);const weakPreview=overview.data?.weak_subject_preview||[];
  frame(head(t('कमज़ोरी का विश्लेषण','Weakness Analysis'),t('आपकी परीक्षा के आधार पर तैयार विश्लेषण','Your exam-specific analysis'))+
    `<section class="panel"><h2>${vxIcon('lock')} ${t('Premium में Detailed Weakness','Detailed Weakness in Premium')}</h2>`+
    `<p>${weakPreview.length?`Top weak subject ${s(label(weakPreview[0],ctx.lang))} · Accuracy ${Number(weakPreview[0].accuracy_pct)}% (${Number(weakPreview[0].graded_count)} graded answers)`:'Not enough graded evidence yet.'}</p><p>${count>0?`${s(count)} ${t('अवधारणाओं का डेटा तैयार है।','concepts analyzed.')}`:t('Analysis उपलब्ध होने पर दिखेगा।','Analysis will appear when available.')}</p>`+
    `<p>${t('Weakness evidence, Concept Priorities और कमज़ोरी के अनुसार Practice Premium में उपलब्ध हैं।','Weakness evidence and adaptive practice need Premium.')}</p>`+
    `${btn(t('Premium Plans देखें','View Premium Plans'),'go','plans','primary')}${btn(t('Subject-wise Practice','Subject-wise Practice'),'go','practice')}</section>`,'Weakness');return;
 }
 if(overview.status!=='ready'){
  frame(head(t('कमज़ोरी विश्लेषण डैशबोर्ड','Weakness Analysis Dashboard'),t('सत्यापित विश्लेषण तैयार होने पर यहाँ दिखेगा।','Evidence analysis is not ready yet.'))+panel(`<p class="tag blue">${s(overview.status||'pending')}</p><p>${t('जब तक विश्लेषण तैयार हो, Subject-wise Practice करें।','Use subject-wise practice until the report is available.')}</p>${btn(t('विश्लेषण रीफ्रेश करें','Refresh analysis'),'refresh-weakness','','primary')}`),'Weakness');return;
 }
 const priority=await get(epath('weakness/priorities'));
 const data=overview.data||{},all=Array.isArray(data.profiles)?data.profiles:[],priorities=Array.isArray(priority.data?.priorities)?priority.data.priorities:all;
 const numberBps=v=>{if(v===null||v===undefined||v==='')return null;const n=Number(v);return Number.isFinite(n)&&n>=0&&n<=10000?Math.round(n/100):null;};
 const vals=all.map(x=>numberBps(x.mastery_bps)).filter(v=>v!==null);
 const overall=vals.length?Math.round(vals.reduce((a,b)=>a+b,0)/vals.length):null;
 const conf=all.map(x=>numberBps(x.confidence_bps)).filter(v=>v!==null);
 const confidence=conf.length?Math.round(conf.reduce((a,b)=>a+b,0)/conf.length):null;
 const recovered=all.filter(x=>['recovered','recovery_verified','strong'].includes(String(x.status||x.recovery_status||'').toLowerCase())).length;
 const needsWork=all.filter(x=>['high','critical','weak'].includes(String(x.severity||'').toLowerCase())).length;
 const percent=v=>v===null?'—':`${v}%`;
 const hue=v=>v===null?'neutral':v<50?'bad':v<70?'warn':'good';
 const sevLevel=x=>['critical','high'].includes(String(x.severity||'').toLowerCase())?'bad':String(x.severity||'').toLowerCase()==='medium'?'warn':'good';
 const segmentName=x=>x.subject&&typeof x.subject==='object'?label(x.subject,ctx.lang):(x.subject_name||x.subject_title||x.subject||'');
 const groups=new Map();for(const p of all){const key=typeof segmentName(p)==='string'?segmentName(p):'';if(!key)continue;const found=groups.get(key)||[];found.push(p);groups.set(key,found);}
 const suppliedSubjects=Array.isArray(data.subjects)?data.subjects:[];
 const subjects=suppliedSubjects.length?suppliedSubjects.map(row=>({name:label(row,ctx.lang)||`Subject ${row.subject_id??''}`,pct:numberBps(row.mastery_bps)})):
   [...groups.entries()].map(([name,rows])=>{const a=rows.map(x=>numberBps(x.mastery_bps)).filter(v=>v!==null);return{name,pct:a.length?Math.round(a.reduce((u,v)=>u+v,0)/a.length):null};}).sort((a,b)=>(a.pct??101)-(b.pct??101));
 const badge=(v)=>v===null?t('आँकड़ा उपलब्ध नहीं','Not available'):v<50?t('उच्च प्राथमिकता','High priority'):v<70?t('अभ्यास आवश्यक','Needs practice'):t('अच्छी प्रगति','Good progress');
 const subjectCards=subjects.length?subjects.slice(0,8).map((q,i)=>`<div class="vx-ws-row"><span class="vx-ws-icon ${hue(q.pct)}">${vxIcon(['cover','target','practice','book','tests','exams'][i%6])}</span><div class="vx-ws-main"><strong>${s(q.name)}</strong><div class="vx-bar"><i class="${hue(q.pct)}" style="width:${q.pct??0}%"></i></div></div><b>${percent(q.pct)}</b><span class="vx-ws-badge ${hue(q.pct)}">${badge(q.pct)}</span></div>`).join(''):`<p class="muted">${t('सत्यापित परिणाम आने के बाद विषयवार अंक यहाँ दिखेंगे।','Subject scores will appear after verified results are available.')}</p>`;
 const weakItems=priorities.slice(0,6).map((x,i)=>{const p=numberBps(x.mastery_bps),level=sevLevel(x),mode=x.evidence_status==='sufficient'?'weakness':'coverage_gap';return`<div class="vx-weak-row"><span class="vx-weak-num">${i+1}</span><div class="vx-weak-body"><strong>${s(label(x,ctx.lang))}</strong><div class="vx-bar"><i class="${p===null?level:hue(p)}" style="width:${p??0}%"></i></div><small>${s(x.evidence_status||t('सर्वर के प्रमाण पर आधारित','Server evidence'))}</small></div><div class="vx-weak-side"><b class="${p===null?level:hue(p)}">${percent(p)}</b>${btn(t('अभ्यास','Practice'),'practice-concept',`${x.id}:${mode}`,'small')}${btn(t('विवरण','Details'),'weak-concept',x.id,'small')}</div></div>`;}).join('');
 const first=priorities[0];
 const candidate=first?label(first,ctx.lang):'';
 const summary=`<div class="vx-weakness-shell">
 <div class="vx-weak-hero"><div>${vxIcon('weakness')}<h1>${t('कमज़ोरी विश्लेषण डैशबोर्ड','Weakness Analysis Dashboard')}</h1><p>Practice According to Weakness</p></div><div class="vx-weak-hero-art">${vxIcon('target')}${vxIcon('chart')}</div></div>
 <div class="vx-target"><span>${vxIcon('target')} ${t('लक्षित परीक्षा','Target Exam')}</span><strong>${s(label(ctx.exam,ctx.lang))}</strong></div>
 <div class="vx-weak-master">
  <div class="mastery-summary vx-mastery-card"><div class="mastery-ring" style="--ring-val:${overall??0}%"><span>${percent(overall)}</span></div><div class="vx-weak-master-copy"><h2>${t('आपकी वर्तमान तैयारी','Current Preparation')}</h2><span class="vx-weak-status ${hue(overall)}">${overall===null?t('विश्लेषण उपलब्ध नहीं','Evidence unavailable'):overall<65?t('सुधार की आवश्यकता है','Improvement needed'):t('अभ्यास जारी रखें','Keep improving')}</span><div class="vx-bar"><i class="${hue(overall)}" style="width:${overall??0}%"></i></div><small>${t('यह अनुमान उपलब्ध concept mastery evidence का औसत है।','Average of available concept mastery evidence.')}</small></div>${vxAsset('weakness-checklist','vx-weak-clip')}</div>
  <div class="vx-weak-metrics">
   <div class="vx-weak-stat bad">${vxIcon('target')}<strong>${needsWork}</strong><small>${t('उच्च प्राथमिकता अवधारणाएँ','High priority concepts')}</small></div>
   <div class="vx-weak-stat good">${vxIcon('chart')}<strong>${recovered}</strong><small>${t('सुधारी गई अवधारणाएँ','Recovered concepts')}</small></div>
   <div class="vx-weak-stat blue">${vxIcon('check')}<strong>${percent(confidence)}</strong><small>${t('प्रमाण भरोसेमंद','Evidence confidence')}</small></div>
   <div class="vx-weak-stat purple">${vxIcon('weakness')}<strong>${priorities.length}</strong><small>${t('अगली प्राथमिकताएँ','Priority concepts')}</small></div>
  </div>
 </div>
 <div class="vx-weak-pillbar"><span class="selected">${vxIcon('chart')}${t('विषयवार विश्लेषण','Subject analysis')}</span><span>${vxIcon('book')}${t('कमज़ोर टॉपिक','Weak topics')}</span><span>${vxIcon('recovery')}${t('सुधार प्रगति','Improvement')}</span></div>
 <div class="vx-weak-columns"><section class="vx-weak-panel"><h2>${t('विषयवार तैयारी','Subject-wise Mastery')}</h2>${subjectCards}</section><section class="vx-weak-panel"><h2>${vxIcon('target')}${t('सबसे कमज़ोर टॉपिक','Top Weak Topics')}</h2>${weakItems||empty('No weak topics were returned by this analysis.')}</section></div>
 <section class="vx-weak-reco"><div class="vx-weak-reco-title">${vxIcon('help')}<h2>${t('आपके लिए अगला अभ्यास','Recommended Next Practice')}</h2></div>${first?`<div class="vx-weak-reco-topic">${vxIcon('target')}<strong>${s(candidate)}</strong><span>${t('प्राथमिकता','Priority')}</span></div>`:`<p class="muted">${t('अगली प्राथमिकता अभी उपलब्ध नहीं है।','No priority available yet.')}</p>`}<p>${t('सर्वर की मौजूदा प्राथमिकताओं के आधार पर अभ्यास करें।','Start practice based on current verified server priorities.')}</p>${first?btn(t('इस टॉपिक का अभ्यास शुरू करें','Practice This Topic'),'practice-concept',`${first.id}:${first.evidence_status==='sufficient'?'weakness':'coverage_gap'}`,'primary'):btn(t('कमज़ोरी के अनुसार अभ्यास शुरू करें','Start Weakness Practice'),'go','practice','primary')}</section>
 <div class="vx-weak-footer-actions">${btn(t('विस्तृत विश्लेषण देखें','Detailed Analytics'),'go','analytics')}${btn(t('सुधार की प्रगति देखें','Recovery Progress'),'go','recovery')}${btn(t('दोबारा विश्लेषण','Recompute'),'refresh-weakness')}</div>
 </div>`;
 frame(summary,'Weakness');
}
async function weaknessConcept(id){
 const guard=examGuard();if(guard){frame(guard,'Weakness');return;}
 const response=await get(epath(`weakness/concepts/${segment(id)}`));
 if(response.status!=='ready'){frame(head('कमज़ोर टॉपिक','विश्लेषण तैयार हो रहा है।')+panel(empty('अभी इस टॉपिक के लिए पर्याप्त सत्यापित प्रमाण उपलब्ध नहीं हैं।')),'Concept');return;}
 const c=response.data?.concept;
 if(!c){frame(head('कमज़ोर टॉपिक')+panel(empty('यह टॉपिक वर्तमान परीक्षा विश्लेषण में नहीं मिला।')),'Concept');return;}
 const percentBps=(v)=>v===null||v===undefined?null:Number.isFinite(Number(v))?Math.max(0,Math.min(100,Number(v)/100)):null;
 const asPercent=v=>v===null?'आँकड़ा उपलब्ध नहीं':`${v.toFixed(1)}%`;
 const mastery=percentBps(c.mastery_bps),confidence=percentBps(c.confidence_bps),coverage=percentBps(c.coverage_bps);
 const statuses={critical:'बहुत अधिक सुधार आवश्यक',high:'उच्च प्राथमिकता',moderate:'अभ्यास की जरूरत',unknown:'और प्रश्न हल करें',strong:'अच्छी तैयारी'};
 const severity=String(c.severity||'unknown');
 const diagnosis=`<section class="vx-concept-hero"><div class="vx-concept-symbol">${vxIcon('weakness')}</div><div><span class="tag blue">${s(label(ctx.exam,ctx.lang))}</span><h1>${s(label(c,ctx.lang))}</h1><p>${s(statuses[severity]||'सुधार का स्तर उपलब्ध नहीं')}</p></div></section>`;
 const facts=`<div class="grid cols3">${metric('महारत',asPercent(mastery),'target')}${metric('विश्वसनीयता',asPercent(confidence),'check')}${metric('अभ्यास कवरेज',asPercent(coverage),'cover')}</div>`;
 const explanations=`<div class="vx-concept-grid"><section class="panel"><h2>कमज़ोरी का कारण</h2><p>${s(c.recommendation||'मौजूदा सवालों और अभ्यास के आधार पर आगे अभ्यास करें।')}</p><div class="vx-concept-status"><span>${vxIcon('target')} ${s(statuses[severity]||'जानकारी नहीं')}</span><span>${s(c.evidence_status==='sufficient'?'पर्याप्त प्रमाण':'सीमित प्रमाण')}</span></div></section><section class="panel"><h2>आगे क्या करें?</h2><p>अपनी चुनी हुई परीक्षा के approved question pool से इसी टॉपिक का अभ्यास शुरू करें।</p>${btn('इस टॉपिक का Practice','practice-concept',`${c.id}:${c.evidence_status==='sufficient'?'weakness':'coverage_gap'}`,'primary')}${btn('सभी कमज़ोर टॉपिक','go','weakness')}</section></div>`;
 frame(diagnosis+facts+explanations,'Concept');
}
async function recovery(){const guard=examGuard();if(guard){frame(guard,'Recovery');return;}const [dash,due,active]=await Promise.all([get(epath('recovery')),get(epath('revision/due')),get(epath('recovery/active'))]);const concepts=dash.concepts||[],dueRows=due.due||[];const item=c=>listRow(label(c,ctx.lang),`Status: ${c.recovery_status||'Pending'} · Correct practice: ${c.practice_correct_unique??0}`,`${c.eligible_for_initial_recovery?btn('Verify recovery','start-recovery',c.concept_id,'primary small'):''}`);frame(head('Recovery & Smart Revision','Independent recovery verification and spaced 1/3/7/15 day revision are enforced on the server.')+`<div class="revision-pills"><span>Day 1</span><span>Day 3</span><span>Day 7</span><span>Day 15</span></div><div class="grid cols3">${metric('Tracked concepts',concepts.length,'◎')}${metric('Ready to verify',concepts.filter(x=>x.eligible_for_initial_recovery).length,'✓')}${metric('Revisions due',dueRows.length,'◷')}</div>${active?.id?`<div class="section">${panel(`${listRow(`Active ${active.mode||'recovery'} session #${active.id}`,`Question ${active.last_position||1} of ${active.question_count}`,btn('Resume','play-recovery',active.id,'primary'))}`,'Continue session')}</div>`:''}<div class="grid cols2 section">${panel(concepts.length?concepts.map(item).join(''):empty('No concepts have sufficient verified weakness evidence yet.'),'Concept recovery')}${panel(dueRows.length?dueRows.map(c=>listRow(label(c,ctx.lang),`Day ${c.day_offset} · Due ${fmtDate(c.due_at)}`,btn('Start Revision','start-revision',c.concept_id,'primary small'))).join(''):empty('No revisions are currently due.'),'Due revision')}</div>`,'Recovery');}
async function revision(){
 const guard=examGuard();if(guard){frame(guard,'Revision');return;}
 const [data,overview]=await Promise.all([get(epath('revision/due')),get(epath('recovery'))]);
 const due=data.due||[],tracked=overview.concepts||[];
 const counts=[1,3,7,15].map(day=>({day,n:due.filter(x=>Number(x.day_offset)===day).length}));
 const schedule=`<div class="vx-revision-path" aria-label="Revision cycle">${counts.map(x=>`<div class="vx-revision-stage"><span>Day ${x.day}</span><b>${x.n}</b><small>Due now</small></div>`).join('')}</div>`;
 const rows=due.map(c=>`<article class="vx-revision-item"><span class="vx-revision-icon">${vxIcon('revise')}</span><div><strong>${s(label(c,ctx.lang))}</strong><small>Day ${s(c.day_offset)} · ${fmtDate(c.due_at)}</small></div>${btn('Revise Now','start-revision',c.concept_id,'primary small')}</article>`).join('');
 frame(head('Smart Revision',`अभी ${due.length} scheduled revision items उपलब्ध हैं।`)+schedule+`<div class="grid cols2">${metric('Revisions due',due.length,'calendar')}${metric('Tracked concepts',tracked.length,'target')}</div><div class="section">${panel(rows||empty('अभी कोई Revision Due नहीं है।'),'आज का रिवीज़न प्लान')}</div><div class="section row">${btn('Recovery Verification','go','recovery')}${btn('Weakness Dashboard','go','weakness')}</div>`,'Revision');
}
async function startRecovery(concept,mode){const data=await post(epath('recovery/sessions'),{concept_id:Number(concept),mode});const id=data.session?.id;if(!id)throw new Error('Server did not return a recovery session.');navigate(`play/recovery/${id}`);}
async function resultsPage(p=1){
 const page=unwrapPage(await get(`/student/results?page=${Number(p)}&per_page=20${ctx.exam?`&exam_id=${Number(ctx.exam.id)}`:''}`));
 const ready=page.items.filter(x=>x.status!=='result_pending_release');
 const history=ready.filter(x=>x.accuracy_pct!=null&&Number(x.accuracy_pct)>=0&&Number(x.accuracy_pct)<=100).slice(0,9).reverse();
 const trend=history.length?`<div class="history-trend"><h2>Accuracy Progress</h2><div class="trend-bars" role="img" aria-label="Verified test accuracy trend">${history.map(x=>`<div class="trend-bar" style="--trend:${Number(x.accuracy_pct)}%" title="${s(mockAttemptLabel(x))}: ${s(percent(x.accuracy_pct))}"><span></span><small>#${Number(x.mock_attempt_number||x.attempt_number||1)}</small></div>`).join('')}</div></div>`:'';
 const summary=`<div class="grid cols3 vx-history-summary">${metric('Total Results',page.total,'tests')}${metric('Published on page',ready.length,'check')}${metric('Latest Accuracy',history.length?percent(history.at(-1).accuracy_pct):'—','chart')}</div>`;
 const items=page.items.map(x=>`<article class="vx-history-card"><span class="vx-history-icon">${vxIcon('tests')}</span><div><strong>${x.status==='result_pending_release'?'Result not released':mockAttemptLabel(x)}</strong><p>${x.status==='result_pending_release'?'Official result will appear after release.':`Score: ${s(printable(x.score))} / ${s(printable(x.maximum_score))} · Accuracy: ${s(percent(x.accuracy_pct))}`}</p></div>${x.status==='result_pending_release'?'':btn('View Result','result-mock',x.attempt_id,'primary small')}</article>`).join('');
 frame(head('Test History','केवल प्रकाशित और सत्यापित परीक्षा परिणाम')+summary+trend+panel(items||empty('अभी कोई परीक्षा परिणाम नहीं है।'))+pager(page,'result-page'),'Results');
}
// The Part 10/11 backend exposes review by POSITION only; never use an array index as a question ID.
async function resultDetails(type,id){let data;try{data=await get(type==='mock'?`/attempts/${segment(id)}/result`:`/student/${type==='practice'?'practice':'recovery'}/sessions/${segment(id)}/result`);}catch(err){if(err.status===423||err.status===425){frame(head('Result Pending Release','The official result has not been released by the server yet.')+panel(`<p>${s(err.message)}</p>${btn('Try again','refresh')}`),'Result');return;}throw err;}
 const result=data.summary||data.result||data;
 const fields=['score','maximum_score','correct','wrong','attempted','explicit_skip','not_visited','question_count','accuracy_pct','status','decision','passed','recovery_status'];
 const cards=[];
 if(type==='practice' && result.counts){
   cards.push(metric('Questions',result.question_count||0));
   for(const [key,value] of Object.entries(result.counts))cards.push(metric(key.replaceAll('_',' '),value));
   cards.push(metric('Accuracy',result.accuracy_bps==null?'No graded evidence':`${(Number(result.accuracy_bps)/100).toFixed(1)}%`));
 }else if(type==='recovery' && result.score && typeof result.score==='object'){
   const grade=result.score;
   for(const [key,value] of Object.entries(grade))if(['correct','wrong','explicit_skip','blank','not_visited','question_count','passed','accuracy_bps'].includes(key))cards.push(metric(key.replaceAll('_',' '),key==='accuracy_bps'?`${(Number(value)/100).toFixed(1)}%`:String(value)));
   cards.push(metric('Recovery state',result.recovery_status||'Under review'));
 }else{
   for(const key of fields)if(result[key]!==undefined)cards.push(metric(key.replaceAll('_',' '),key==='accuracy_pct'?percent(result[key]):printable(result[key])));
 }
 let details='';if(data.breakdown){
  const groups=[['subjects','विषयवार प्रदर्शन'],['topics','टॉपिक अनुसार'],['difficulty','कठिनाई के अनुसार']];
  details=`<div class="vx-breakdown-grid">${groups.map(([k,title])=>{const rows=Array.isArray(data.breakdown[k])?data.breakdown[k]:[];return `<section class="panel"><h2>${title}</h2>${rows.length?rows.map(x=>{const total=Number(x.correct||0)+Number(x.wrong||0);const pct=total?Math.round(Number(x.correct||0)*100/total):null;return `<div class="vx-score-row"><strong>${s(label(x,ctx.lang))}</strong><span>${Number(x.correct||0)} सही / ${Number(x.questions||0)} प्रश्न</span><div class="vx-bar"><i style="width:${pct??0}%"></i></div><small>${pct===null?'ग्रेडेड उत्तर नहीं':pct+'% ग्रेडेड सटीकता'}</small></div>`;}).join(''):empty('अभी कोई प्रकाशित रिकॉर्ड नहीं।')}</section>`;}).join('')}</div>`;
 }
 const accCandidate=result.accuracy_pct!=null?Number(result.accuracy_pct):result.accuracy_bps!=null?Number(result.accuracy_bps)/100:result.score&&typeof result.score==='object'&&result.score.accuracy_bps!=null?Number(result.score.accuracy_bps)/100:null;
  const showAccuracy=accCandidate!==null&&Number.isFinite(accCandidate)&&accCandidate>=0&&accCandidate<=100;
  const scoreLabel=typeof result.score==='object'?'Verified evaluation':`${printable(result.score??'—')}${result.maximum_score!=null?'/'+printable(result.maximum_score):''}`;
  const resultHero=showAccuracy?`<div class="result-hero"><div class="result-ring" style="--ring-val:${accCandidate}%"><span>${s(accCandidate.toFixed(1))}%</span></div><div><h2>${t('परीक्षा परिणाम','Verified Result')}</h2><p>${s(scoreLabel)}</p><span class="tag green">✓ Server-verified evaluation</span></div></div>`:'';
  const resultTitle=type==='mock'?mockAttemptLabel(result):'Your Verified Result';
  frame(head(resultTitle,`Session #${id} · ${type}`)+resultHero+`<div class="grid cols4">${cards.join('')||metric('Result status',result.status||'Published')}</div>${details}<div class="section row">${btn('Answer review','review',`${type}:${id}`,'primary')}${type==='mock'?btn('Live leaderboard','leaderboard',id):''}${btn('All Results','go','results')}</div>`,'Result Details');}
async function review(type,id,page=1,position=0){
 if(!['mock','practice','recovery'].includes(type))throw Error('Unsupported review type');
 page=Math.max(1,Math.floor(Number(page)||1));let data,rows=[],pages=1;
 if(type==='mock'){
  if(position>0){data=await get(`/attempts/${segment(id)}/review/${segment(position)}`);rows=Array.isArray(data.questions)?data.questions:[data.question||data];}
  else {data=await get(`/attempts/${segment(id)}/review?page=${page}&per_page=20`);rows=Array.isArray(data.questions)?data.questions:[];pages=Number(data.pagination?.last_page||1);}
 }else{
  const base=`/student/${type}/sessions/${segment(id)}`;
  if(position>0){rows=[await get(`${base}/review/${segment(position)}`)];}
  else {const result=await get(`${base}/result`);const count=Number(result.question_count||result.score?.question_count||0);
   if(!Number.isInteger(count)||count<1||count>1000)throw Error('Verified question count unavailable');
   pages=Math.ceil(count/10);page=Math.min(page,pages);
   const positions=Array.from({length:Math.min(10,count-(page-1)*10)},(_,i)=>(page-1)*10+i+1);
   rows=await Promise.all(positions.map(p=>get(`${base}/review/${p}`)));
  }
 }
 ctx.reviewTexts.clear();const limited=Boolean(data?.limited);
 const cards=rows.map(r=>{
  const position=Number(r.position)||1;
  const answers=(r.options||[]).map(o=>{
   const correct=o.label===r.correct_label,wrong=o.label===r.selected_label&&!correct;
   return `<div class="vx-p-option ${correct?'vx-p-correct':wrong?'vx-p-wrong':''}"><b class="vx-p-letter">${s(o.label)}</b><span class="vx-p-opt-text">${bilingual(o,'text')}</span>${correct?'✓':wrong?'✕':''}
   ${Number(o.media_asset_id)>0?`<span data-review-media="${type}:${id}:${position}:${Number(o.media_asset_id)}"></span>`:''}</div>`;
  }).join('');
  for(const lang of ['hi','en'])if(r[`explanation_${lang}`])ctx.reviewTexts.set(`${type}:${id}:${position}:${lang}`,r[`explanation_${lang}`]);
  const explain=['hi','en'].filter(lang=>r[`explanation_${lang}`]).map(lang=>btn(`✦ Explain with AI ${lang.toUpperCase()}`,'review-explain',`${type}:${id}:${position}:${lang}`,'soft')).join('');
  const report=type==='mock'?`<details class="vx-p-report"><summary>⚑ Report Question</summary><label>Reason<select data-report-reason="${position}"><option value="wrong_answer">Wrong answer</option><option value="explanation">Explanation</option><option value="translation">Translation</option><option value="typo">Typo</option><option value="image">Image / Diagram</option><option value="other">Other</option></select></label><textarea data-report-text="${position}" maxlength="2000" rows="2" placeholder="Optional details"></textarea>${btn('Submit Question Report','review-report',`${type}:${id}:${position}`,'primary')}</details>`:'';
  return `<article class="panel vx-p-review-card"><div class="row between"><strong>Question ${position}</strong><span class="tag">${s(r.classification||r.response_state||'Review')}</span></div><div class="vx-p-stem">${bilingual(r,'stem')}</div><div class="vx-p-review-media">${(r.media||[]).filter(m=>Number(m.media_asset_id)>0).map(m=>`<span data-review-media="${type}:${id}:${position}:${Number(m.media_asset_id)}"></span>`).join('')}</div><div class="vx-p-options">${answers}</div><div class="vx-p-explain-actions">${explain}</div><div class="vx-p-review-explanation" id="vx-review-explanation-${position}" hidden><div class="vx-p-ring"></div><p class="vx-p-typed"></p></div>${report}</article>`;
 }).join('');
 frame(head('Answer Review',limited?'Free basic review · Upgrade for full review & explanations':'Mock/Live answers only after official release')+cards+`<div class="row section">${position>0?'':page>1?btn('Previous Page','review-page',`${type}:${id}:${page-1}`):''}${position>0?'':page<pages?btn('Next Page','review-page',`${type}:${id}:${page+1}`):''}${limited?btn('Unlock Full Review','go','plans','primary'):''}${btn('Back to Result','go',`result/${type}/${id}`)}</div>`,'Answer Review');
 // Private images never use unauthenticated public URLs.
 const {requestBinary}=await import('./student-private-media.js');
 for(const node of root.querySelectorAll('[data-review-media]')){
  const [kind,session,position,asset]=node.dataset.reviewMedia.split(':');
  const path=kind==='mock'?`/attempts/${session}/review/${position}/media/${asset}`:`/student/${kind}/sessions/${session}/questions/${position}/media/${asset}`;
  try{const blobUrl=await requestBinary(path);if(!node.isConnected){URL.revokeObjectURL(blobUrl);continue;}
   const img=document.createElement('img');img.className='vx-p-question-media';img.alt='Question diagram';img.src=blobUrl;
   img.addEventListener('load',()=>setTimeout(()=>URL.revokeObjectURL(blobUrl),60000),{once:true});node.append(img);
  }catch{node.textContent='Image unavailable';}
 }
}
function animateReviewExplanation(key){
 const text=ctx.reviewTexts.get(key);if(!text)return;
 const parts=key.split(':'),position=Number(parts[2]);
 const region=document.querySelector(`#vx-review-explanation-${position}`);if(!region)return;
 const target=region.querySelector('.vx-p-typed'),ring=region.querySelector('.vx-p-ring');
 region.hidden=false;target.textContent='';ring.hidden=false;
 const words=text.split(/(\s+)/).filter(Boolean);let n=0;
 const delay=setTimeout(()=>{if(!region.isConnected)return;ring.hidden=true;
  const timer=setInterval(()=>{if(!region.isConnected){clearInterval(timer);return;}
   const nearBottom=document.documentElement.scrollHeight-window.scrollY-window.innerHeight<160;
   target.textContent+=words.slice(n,n+2).join('');n+=2;
   if(nearBottom)window.scrollTo({top:document.documentElement.scrollHeight,behavior:'smooth'});
   if(n>=words.length)clearInterval(timer);
  },55);ctx.reviewTimers.push(timer);
 },1500);ctx.reviewTimers.push(delay);region.scrollIntoView({block:'nearest'});
}

async function bookmarksPage(page=1){
 const access=await get('/billing/entitlement');
 if(!access.premium){frame(head('My Bookmarks','Saved questions are preserved on your account')+
  panel(`<div class="row"><span class="tag">🔒 Premium Only</span></div><p>Free में Bookmark Save कर सकते हैं। Premium पर आपके पुराने Saved Questions भी खुलेंगे।</p>${btn('Unlock with Premium','go','plans','primary')}`),'Bookmarks');return;}
 const data=unwrapPage(await get(`/student/bookmarks?page=${Math.max(1,Number(page)||1)}`));
 const cards=data.items.map(x=>`<article class="panel"><div class="row between"><span class="tag">${s(x.source_kind)} · Q${Number(x.source_position)}</span><span class="muted">${fmtDate(x.created_at)}</span></div><div class="vx-p-stem">${bilingual(x,'stem')}</div><p class="muted">Question version #${Number(x.revision_id)} · Source #${Number(x.source_session_id)}</p>${btn('Open saved question','go',`review/${x.source_kind}/${Number(x.source_session_id)}/1/${Number(x.source_position)}`)}</article>`).join('');
 frame(head('My Bookmarks','Your questions saved on any device')+cards+(!cards?empty('No bookmarked questions yet.'):''), 'Bookmarks');
}
async function leaderboard(id,page=1){
 const data=await get(`/attempts/${segment(id)}/leaderboard?page=${Number(page)}`);
 const pg=unwrapPage(data.entries||data);const rows=pg.items;
 const top=rows.filter(x=>Number(x.rank)>=1&&Number(x.rank)<=3).sort((a,b)=>Number(a.rank)-Number(b.rank));
 const podium=top.length?`<section class="vx-leader-podium" aria-label="Top three published ranks">${[2,1,3].map(rank=>{const x=top.find(row=>Number(row.rank)===rank);if(!x)return `<div class="vx-podium-slot empty"><span>${rank}</span></div>`;return `<div class="vx-podium-slot rank-${rank}"><span class="vx-podium-medal">${['🥇','🥈','🥉'][rank-1]}</span><div class="vx-podium-avatar">${vxIcon('profile')}</div><strong>${s(x.student_label||'Participant')}</strong><span>#${rank} · ${s(printable(x.score))} pts</span></div>`;}).join('')}</section>`:'';
 const banner=data.your_rank!=null?`<div class="vx-your-rank">${vxIcon('trophy')} आपकी रैंक: <strong>#${s(data.your_rank)}</strong>${data.your_percentile_pct==null?'':` · Percentile: ${s(percent(data.your_percentile_pct))}`}</div>`:'';
 const ranking=rows.map(x=>`<div class="vx-leader-row ${x.is_you?'is-you':''}"><b>#${s(x.rank)}</b><span class="vx-leader-avatar">${vxIcon('profile')}</span><div><strong>${s(x.student_label||'Participant')}</strong>${x.is_you?'<small>आप</small>':''}</div><span class="vx-leader-score">${s(printable(x.score))}</span></div>`).join('');
 frame(head('Live Leaderboard','सिर्फ server द्वारा प्रकाशित ranking दिखाई जाएगी।')+banner+podium+panel(ranking||empty('Leaderboard अभी प्रकाशित नहीं हुई है।'),'सत्यापित रैंकिंग')+(pg.last_page>1?pager(pg,'leaderboard-page'):'') ,'Leaderboard');
}
async function analytics(){const [progress,subjects,topics]=await Promise.all([get(`/student/analytics/progress${ctx.exam?`?exam_id=${Number(ctx.exam.id)}`:''}`),get(`/student/analytics/subjects${ctx.exam?`?exam_id=${Number(ctx.exam.id)}`:''}`),get(`/student/analytics/topics${ctx.exam?`?exam_id=${Number(ctx.exam.id)}`:''}`)]);const items=progress.progress||[];const bars=items.slice(-12);const max=Math.max(1,...bars.map(v=>Math.max(0,Number(v.accuracy_pct)||0)));const graphic=bars.length?`<div class="chart-bars" role="img" aria-label="Historical accuracy by completed test">${bars.map(x=>`<div title="Attempt #${Number(x.attempt_id)} · Accuracy ${percent(x.accuracy_pct)}" style="height:${Math.max(4,Math.min(100,(Number(x.accuracy_pct)||0)/Math.max(max,100)*100))}%"></div>`).join('')}</div><div class="chart-label">${bars.map(v=>`<span>${s(v.attempt_id)}</span>`).join('')}</div>`:empty('No verified results available for analytics yet.');const records=data=>data.records||[];const breakdown=r=>records(r).length?records(r).slice(0,30).map(x=>listRow((x.name_hi||x.name_en)?label(x,ctx.lang):(x.label||`${s(r.dimension||'Section')} #${s(x.dimension_id||'—')}`),`Accuracy: ${printable(x.accuracy_pct)} · Samples: ${printable(x.questions)}`)).join(''):empty('Insufficient released evidence for this breakdown.');frame(head('Performance Analytics','Trends are descriptive, not guaranteed exam readiness predictions.')+`<div class="grid cols3">${metric('Verified results',progress.samples||0)}${metric('Latest accuracy',items.length?percent(items.at(-1).accuracy_pct):'—')}${metric('Timing confidence',progress.timing_precision||'Not available')}</div><div class="section">${panel(graphic,'Accuracy timeline')}</div><div class="grid cols2 section">${panel(breakdown(subjects),'Subject analysis')}${panel(breakdown(topics),'Topic analysis')}</div>`,'Analytics');}
async function notifications(pageNo=1){
 const page=unwrapPage(await get(`/student/notifications?page=${Number(pageNo)}`));
 const classify=key=>{const v=String(key||'').toLowerCase();return /result|score|attempt/.test(v)?'result':/support|ticket/.test(v)?'support':/revision|recover|practice/.test(v)?'revision':'account';};
 const rows=page.items.map(x=>{const group=classify(x.event_key);const ico={result:'results',support:'help',revision:'revise',account:'alert'}[group];return `<article class="vx-notification ${x.read_at?'read':'unread'} type-${group}"><span class="vx-notice-icon">${vxIcon(ico)}</span><div><strong>${s(x.title)}</strong><p>${s(x.message||'')}</p><small>${fmtDate(x.created_at)}</small></div>${x.read_at?'':btn('पढ़ लिया','read-notification',x.id,'small')}</article>`;}).join('');
 const unread=page.items.filter(x=>!x.read_at).length;
 frame(head('Notifications',t('आपकी तैयारी और अकाउंट से जुड़ी सूचनाएँ','Your account notifications'))+`<div class="vx-notification-summary">${vxIcon('alert')} <strong>${unread}</strong> ${t('इस पेज पर नई सूचनाएँ','Unread on this page')}</div>`+panel(rows||empty('अभी कोई सूचना नहीं है।'))+pager(page,'notifications-page'),'Notifications');
}
async function profile(){
 const u=ctx.user;const exam=ctx.exam?label(ctx.exam,ctx.lang):'Exam not selected';
 const headcard=`<section class="vx-profile-hero"><div class="vx-profile-avatar">${s((u.name||'S').trim().charAt(0).toUpperCase())}</div><div><span class="vx-profile-pill">${vxIcon('check')} Verified Student</span><h1>${s(u.name||'Student')}</h1><p>${s(u.email||u.phone_e164||'Student account')}</p><span class="vx-profile-exam">${vxIcon('target')} ${s(exam)}</span></div></section>`;
 const fields=`<div class="grid cols2">${panel(`${listRow('Mobile number',u.phone_e164)}${listRow('Email',u.email||u.pending_email||'Not added')}${listRow('Verified mobile',u.phone_verified_at?'Verified':'Not verified')}`,'Personal Information')}${panel(`${listRow('Target exam',exam)}${listRow('Preferred language',u.locale==='hi'?'हिंदी':'English')}${listRow('Account status',u.status)}`,'Exam & Account')}</div>`;
 const actions=`<section class="panel vx-profile-menu"><h2>My Account</h2><div class="vx-profile-links">${btn('Edit Profile','go','edit-profile','primary')}${btn('Change Address','go','address-change')}${btn('My Test History','go','results')}${btn('My Weakness','go','weakness')}${btn('Plans & Billing','go','plans')}${btn('Settings & Security','go','settings')}${btn('Help & Support','go','support')}</div></section>`;
 frame(head('Student Profile','आपकी व्यक्तिगत परीक्षा तैयारी')+headcard+fields+actions,'Profile');
}
async function editProfile(){
 const u=ctx.user;const examSelect=ctx.exams.map(ex=>`<option value="${s(ex.slug)}" ${ctx.exam?.slug===ex.slug?'selected':''}>${s(label(ex,ctx.lang))}</option>`).join('');
 frame(head('Edit Profile',t('अपनी जानकारी और प्राथमिक परीक्षा बदलें।','Update your personal details and primary exam.'))+`<div class="profile-banner"><div class="avatar-medal" aria-hidden="true">${s((u.name||'S').trim().slice(0,1).toUpperCase())}</div><div><h2>${s(u.name||'Student')}</h2><p>${s(u.email||u.phone_e164||'Student account')}</p></div></div><div class="grid cols2">${panel(`<form id="profile-form" class="stack"><label class="field">Full Name<input name="name" required minlength="2" maxlength="160" autocomplete="name" value="${s(u.name)}"></label><label class="field">Preferred Language<select name="locale"><option value="hi" ${u.locale==='hi'?'selected':''}>हिंदी</option><option value="en" ${u.locale==='en'?'selected':''}>English</option></select></label>${btnSubmit('Save Changes')}</form>`,'प्रोफाइल संपादित करें')}${panel(`<form id="exam-form" class="stack"><label class="field">Target Exam<select name="exam_slug" required>${examSelect}</select></label>${btnSubmit('Save Exam Preference')}</form><div class="section">${btn('Back to profile','go','profile')}</div>`,'Exam Preference')}</div>`,'Edit Profile');
}
async function support(){const page=unwrapPage(await get('/student/support/tickets'));frame(head('Help & Support','Your support messages are private and are visible to authorized support staff.')+`<div class="grid cols2">${panel(`<form class="stack" id="support-form"><label class="field">Subject<input required maxlength="200" minlength="4" name="subject"></label><label class="field">Describe your issue<textarea required minlength="10" maxlength="10000" name="description"></textarea></label>${btnSubmit('Create ticket')}</form>`,'Contact support')}${panel(page.items.length?page.items.map(x=>listRow(`#${x.id} · ${x.subject}`,`${x.status} · ${fmtDate(x.created_at)}`)).join(''):empty('No support tickets have been created.'),'My tickets')}</div>`,'Support');}
async function plans(){
 const [catalog,status,history]=await Promise.all([get('/billing/plans'),get('/billing/entitlement'),get('/billing/history')]);
 const features=['Unlimited eligible Mock Tests (subject to published exam rules)','Weakness details, recovery and smart practice','Results, Analysis and revision'];
 const plans=(catalog.plans||[]).map(p=>`<section class="panel"><span class="tag blue">${s(p.name)}</span><h2>₹${(Number(p.web_price_paise)/100).toLocaleString('en-IN')}</h2><p class="muted">${Number(p.duration_days)} दिन का Website Premium Access · One-time Cashfree payment</p><button class="btn primary" type="button" data-action="cashfree-buy" data-value="${s(p.slug)}">Cashfree से Premium लें</button></section>`).join('');
 const ent=status.premium?`<span class="tag green">Premium Active</span> <span>Expiry ${s(fmtDate(status.expires_at))}</span>`:'<span class="tag">Free Plan</span>';
 const rows=unwrapPage(history).items;
 const historyHtml=rows.length?rows.map(x=>listRow(`${x.plan_name||x.plan} · ${x.provider}`,`${x.status} · ${fmtDate(x.expires_at)}`)).join(''):empty('कोई verified purchase history नहीं है।');
 frame(head('Plans & Billing','Website पर केवल Cashfree · Android में केवल Google Play')+`<section class="vx-premium-hero"><div class="vx-premium-crown">${vxIcon('crown')}</div><div><h1>Vertex Exam Premium</h1><p>Current Access: ${ent}</p></div></section><div class="grid cols3">${plans||empty('Plans temporarily unavailable.')}</div><div class="grid cols2 section">${panel(features.map(x=>`<p>✓ ${s(x)}</p>`).join(''),'Premium Benefits')}${panel(`<p>Payment केवल Cashfree की सुरक्षित checkout screen पर होगा।</p><p>Premium Access backend द्वारा successful transaction verify करने पर ही मिलेगा।</p><p>Website की खरीद इसी account के Android App में भी valid होगी।</p>`,'Payment Security')}</div><p class="muted" style="font-size:13px;margin:14px 0">Before purchase, read <a href="/terms" target="_blank" rel="noopener noreferrer">Terms</a>, <a href="/privacy" target="_blank" rel="noopener noreferrer">Privacy</a>, <a href="/refunds" target="_blank" rel="noopener noreferrer">Refunds</a>, and <a href="/cancellation" target="_blank" rel="noopener noreferrer">Cancellation</a>. Provider-confirmed price and validity apply.</p>${panel(historyHtml,'Verified Purchase History')}`,'Plans');
}
let cashfreeSdkPromise=null;
function cashfreeSdk(){
 if(!cashfreeSdkPromise)cashfreeSdkPromise=new Promise((resolve,reject)=>{
  if(typeof globalThis.Cashfree==='function'){resolve(globalThis.Cashfree);return;}
  const script=document.createElement('script');script.src='https://sdk.cashfree.com/js/v3/cashfree.js';script.async=true;
  script.onload=()=>typeof globalThis.Cashfree==='function'?resolve(globalThis.Cashfree):reject(Error('Cashfree checkout not available'));
  script.onerror=()=>reject(Error('Unable to load secure Cashfree checkout'));document.head.append(script);
 }).catch(e=>{cashfreeSdkPromise=null;throw e;});
 return cashfreeSdkPromise;
}
async function buyWebsitePremium(slug){
 if(!['monthly','half_yearly','yearly'].includes(slug))throw Error('Invalid plan selected');
 const order=await post('/billing/cashfree/orders',{plan:slug});
 if(!order.payment_session_id||!order.order_id)throw Error('Payment session was not generated');
 const Cashfree=await cashfreeSdk();const cashfree=Cashfree({mode:order.environment==='production'?'production':'sandbox'});
 const outcome=await cashfree.checkout({paymentSessionId:order.payment_session_id,redirectTarget:'_modal'});
 if(outcome?.error){notify('Checkout closed or interrupted. Use purchase history to retry verification.',true);return;}
 const check=await get(`/billing/cashfree/orders/${segment(order.order_id)}`);
 if(check.status==='paid'){notify('Cashfree payment verified. Premium access updated.');await plans();}
 else notify('Payment is not verified yet. No Premium access granted.');
}
async function settings(){
 const data=await get('/auth/sessions'),rows=Array.isArray(data)?data:[];
 const examSelect=ctx.exams.map(x=>`<option value="${s(x.slug)}" ${ctx.exam?.slug===x.slug?'selected':''}>${s(label(x,ctx.lang))}</option>`).join('');
 const preferences=`<section class="panel"><h2>Preferences</h2><form id="exam-form" class="stack"><label class="field">Primary Exam<select name="exam_slug" required>${examSelect}</select></label>${btnSubmit('Save Exam')}</form><div class="vx-settings-row">${vxIcon('settings')} <span>Theme</span><button class="btn" data-action="theme">${ctx.theme==='dark'?'Light Mode':'Dark Mode'}</button></div><div class="vx-settings-row">${vxIcon('book')} <span>Language</span><button class="btn" data-action="lang">${ctx.lang==='hi'?'English':'हिंदी'}</button></div></section>`;
 const sessions=`<section class="panel"><h2>Security & Devices</h2>${rows.length?rows.map(x=>listRow(x.device_name||'Device',`${x.current?'Current session · ':''}Last seen ${fmtDate(x.last_seen_at)}`,x.current?'':btn('Revoke Session','revoke-session',x.id,'danger small'))).join(''):empty('कोई active session नहीं मिला।')}</section>`;
 const privacy=`<section class="panel"><h2>Privacy & Account</h2><div class="vx-settings-row">${vxIcon('lock')} <a href="./privacy" target="_blank" rel="noopener">Privacy Policy</a></div><div class="vx-settings-row">${vxIcon('help')} <a href="./terms" target="_blank" rel="noopener">Terms and Conditions</a></div><details><summary class="danger">Account deletion request</summary><p>इससे सभी active sessions समाप्त हो जाएँगे।</p><form id="delete-account-form" class="stack"><label class="field">Confirm password<input type="password" name="password" autocomplete="current-password" required></label><label class="row"><input type="checkbox" name="confirm_deletion" value="1" required> मैं अकाउंट बंद करने के अनुरोध की पुष्टि करता हूँ।</label>${btnSubmit('Request Account Deletion')}</form></details></section>`;
 frame(head('Settings & Security','Account, Exam और सुरक्षा की सेटिंग्स')+`<div class="vx-settings-stack">${preferences}${sessions}${privacy}<section class="panel"><h2>Help & Logout</h2><div class="row">${btn('Help & Support','go','support','primary')}${btn('Sign Out','logout','','danger')}</div></section></div>`,'Settings');
}
async function mandatoryAddress(change=false){
 stopPlayer();await mountAddress(root,{get,post,change,
  onComplete:async()=>{if(!change){ctx.user.address_completed=true;navigate('dashboard');if(route()[0]==='dashboard')await dispatch();}
   else {notify('Address change pending Admin approval.');navigate('profile');}},
  onExit:()=>{if(change)navigate('profile');else callbackLogout();}});
}
async function studentPage(parts){const key=parts[0]||'dashboard';const version=++ctx.routeVersion;stopPlayer();if(!ctx.user?.address_completed||key==='address-change'){try{await mandatoryAddress(key==='address-change'&&Boolean(ctx.user?.address_completed));}catch(e){root.textContent=e.message;}return;}loading();try{
 if(key==='play'&&['mock','practice','recovery'].includes(parts[1])&&/^\d+$/.test(parts[2]||'')){const player=new StudentPlayer(parts[1],parts[2],{onView:html=>{if(!player.stopped)frame(html,'Test Player');},onToast:notify,onDone:(type,id)=>navigate(`result/${type}/${id}`),getLanguage:()=>ctx.lang});ctx.player=player;await player.init(parts[3]);return;}
 if(key==='result'&&parts[1]&&parts[2])return await resultDetails(parts[1],parts[2]);
 if(key==='review'&&parts[1]&&parts[2])return await review(parts[1],parts[2],Number(parts[3]||1),Number(parts[4]||0));
 if(key==='syllabus'&&parts[1])return await syllabus(parts[1]);
 if(key==='weak-concept'&&parts[1])return await weaknessConcept(parts[1]);
 if(key==='leaderboard'&&parts[1])return await leaderboard(parts[1],Number(parts[2]||1));
 if(key==='instructions'&&parts[1])return await instructions(parts[1]);
 switch(key){case 'dashboard':await dashboard();break;case 'test-center':await testCenter();break;case 'revision':await revision();break;case 'edit-profile':await editProfile();break;case 'exams':await examsPage();break;case 'tests':await testsPage(Number(parts[1]||1),parts[2]||'');break;case 'practice':await practicePage();break;case 'bookmarks':await bookmarksPage(Number(parts[1]||1));break;case 'practice-history':await practiceHistory();break;case 'weakness':await weakness();break;case 'recovery':await recovery();break;case 'results':await resultsPage(Number(parts[1]||1));break;case 'analytics':await analytics();break;case 'notifications':await notifications(Number(parts[1]||1));break;case 'profile':await profile();break;case 'support':await support();break;case 'plans':await plans();break;case 'settings':await settings();break;default:navigate('dashboard');}
 }catch(err){if(version!==ctx.routeVersion)return;fail(err);}}
async function dispatch(){updateSettings();const p=route();if(!hasToken()){if(p[0]==='welcome')showWelcome();else{if(p[0]==='register')await ensureRegistrationCatalog();showAuth(authMode());}return;}if(['login','register','otp','forgot','reset'].includes(p[0])){navigate('dashboard');return;}await studentPage(p);}
window.addEventListener('hashchange',dispatch);
root.addEventListener('submit',async event=>{const form=event.target;if(!(form instanceof HTMLFormElement))return;event.preventDefault();try{if(form.id==='auth-form'){await submitAuth(form);return;}if(ctx.pending)return;ctx.pending=true;const button=form.querySelector('[type=submit]');if(button)button.disabled=true;
 if(form.id==='practice-form')await startPractice(form);
 if(form.id==='support-form'){const d=Object.fromEntries(new FormData(form));await post('/student/support/tickets',d);notify('Support ticket created.');await support();}
 if(form.id==='profile-form'){const d=Object.fromEntries(new FormData(form));ctx.user=await patch('/auth/me',{name:d.name,locale:d.locale});ctx.lang=ctx.user?.locale==='en'?'en':'hi';safePrefs.setItem('vx_lang',ctx.lang);updateSettings();notify('Profile saved.');await profile();}
 if(form.id==='exam-form'){const slug=new FormData(form).get('exam_slug');ctx.user=await put('/auth/exam-preferences',{exam_slug:slug});ctx.exam=ctx.exams.find(e=>e.slug===slug)||null;notify('Primary exam updated.');await settings();}
 if(form.id==='delete-account-form'){const d=Object.fromEntries(new FormData(form));if(!confirm('Submit a permanent deletion request and sign out all sessions?'))return;await post('/auth/account/deletion-request',{password:d.password,confirm_deletion:d.confirm_deletion==='1'});callbackLogout();notify('Deletion request accepted. All sessions signed out.');}
 }catch(err){notify(err.message,true);}finally{ctx.pending=false;const button=form.querySelector('[type=submit]');if(button)button.disabled=false;}});
root.addEventListener('change',event=>{if(event.target.matches('.vx-p-option input[name=choice]')&&ctx.player){ctx.player.perform('answer',event.target.value);return;}if(event.target.id==='test-type')navigate(`tests/1/${event.target.value}`);if(event.target.id==='instruction-consent'){const start=root.querySelector('[data-action=start-mock]');if(start)start.disabled=!event.target.checked;}});
root.addEventListener('click',async event=>{const button=event.target.closest('button[data-action],button[data-player]');if(!button)return;
 const pAction=button.dataset.player;if(pAction){if(ctx.player)await ctx.player.perform(pAction,button.dataset.position);return;}
 const act=button.dataset.action,val=button.dataset.value||'';
 if(act==='cashfree-buy'){if(ctx.pending)return;ctx.pending=true;button.disabled=true;try{await buyWebsitePremium(val);}catch(e){notify(e.message,true);}finally{ctx.pending=false;button.disabled=false;}return;}
 if(act==='choose-mode'){const select=document.querySelector('#practice-form select[name=mode]');if(select&&[...select.options].some(o=>o.value===val)){select.value=val;document.querySelectorAll('.practice-mode-card').forEach(b=>{const active=b.dataset.value===val;b.classList.toggle('active',active);b.setAttribute('aria-pressed',String(active));});select.focus();}return;}
 if(act==='otp-login'){const input=root.querySelector('#auth-form [name=identifier]');if(!input||!input.value.trim()){notify('Enter your mobile number first.',true);input?.focus();return;}if(ctx.pending)return;ctx.pending=true;button.disabled=true;try{const challenge=await post('/auth/login/otp/start',{phone:input.value.trim()});ctx.flow={purpose:'login',...challenge,description:'WhatsApp login OTP'};navigate('otp');}catch(err){notify(err.message,true);}finally{ctx.pending=false;button.disabled=false;}return;}
 if(act==='menu-open'||act==='menu-close'){const open=act==='menu-open';document.querySelector('#nav-side')?.classList.toggle('is-open',open);document.querySelector('#mobile-mask')?.classList.toggle('is-open',open);return;}
 if(act==='go'){if(val==='practice'&&button.closest('.vx-topic-card')){const topicName=button.closest('.vx-topic-card').querySelector('strong')?.textContent?.trim()||'';try{const rows=await get(epath('weakness/priorities'));const match=(rows.data?.priorities||[]).find(x=>label(x,ctx.lang)===topicName);if(match?.id){ctx.practicePreset={mode:match.evidence_status==='sufficient'?'weakness':'coverage_gap',concept_id:Number(match.id)};}}catch{} }navigate(val);return;}if(act==='theme'){ctx.theme=ctx.theme==='dark'?'light':'dark';safePrefs.setItem('vx_theme',ctx.theme);updateSettings();dispatch();return;}if(act==='lang'){if(ctx.pending)return;ctx.pending=true;button.disabled=true;try{const next=ctx.lang==='hi'?'en':'hi';ctx.user=await patch('/auth/me',{locale:next});ctx.lang=ctx.user?.locale==='en'?'en':'hi';safePrefs.setItem('vx_lang',ctx.lang);updateSettings();await dispatch();notify(t('भाषा अपडेट हो गई।','Language updated.'));}catch(err){notify(err.message,true);}finally{ctx.pending=false;button.disabled=false;}return;}
 if(act==='refresh'){dispatch();return;}if(act==='logout'){try{await post('/auth/logout',{});}catch{}callbackLogout();return;}
 if(act==='resend'){try{if(!ctx.flow?.challenge_id)throw new Error('No active OTP request');ctx.flow={...ctx.flow,...await post('/auth/otp/resend',{challenge_id:ctx.flow.challenge_id})};notify('OTP resend request accepted.');}catch(err){notify(err.message,true);}return;}
 if(ctx.pending)return;ctx.pending=true;button.disabled=true;try{
 switch(act){case 'set-exam':ctx.user=await put('/auth/exam-preferences',{exam_slug:val});ctx.exam=ctx.exams.find(x=>x.slug===val)||null;notify('Target exam changed.');navigate('dashboard');break;
 case 'syllabus':navigate(`syllabus/${val}`);break;case 'start-mock':await startMock(val);break;case 'instructions':navigate(`instructions/${val}`);break;
 case 'play-mock':navigate(`play/mock/${val}`);break;case 'play-practice':navigate(`play/practice/${val}`);break;case 'play-recovery':navigate(`play/recovery/${val}`);break;
 case 'test-page':navigate(`tests/${val}/${document.querySelector('#test-type')?.value||''}`);break;case 'result-page':navigate(`results/${val}`);break;
 case 'result-mock':navigate(`result/mock/${val}`);break;case 'result-practice':navigate(`result/practice/${val}`);break;case 'review':{const [kind,id]=val.split(':');navigate(`review/${kind}/${id}`);break;}case 'review-page':{const [kind,id,page]=val.split(':');navigate(`review/${kind}/${id}/${page}`);break;}
 case 'leaderboard':navigate(`leaderboard/${val}`);break;case 'leaderboard-page':navigate(`leaderboard/${route()[1]}/${val}`);break;case 'weak-concept':navigate(`weak-concept/${val}`);break;case 'practice-concept':{const [rawConcept,rawMode]=String(val).split(':');const conceptId=Number(rawConcept);const mode=['weakness','coverage_gap','smart_mixed'].includes(rawMode)?rawMode:'weakness';if(!Number.isInteger(conceptId)||conceptId<1)throw new Error('This topic is not available for practice yet.');ctx.practicePreset={mode,concept_id:conceptId};navigate('practice');break;}
 case 'refresh-weakness':await post(epath('weakness/refresh'),{});notify('Weakness recomputation requested.');await weakness();break;
 case 'start-recovery':await startRecovery(val,'recovery');break;case 'start-revision':await startRecovery(val,'revision');break;
 case 'revoke-session':if(confirm('Revoke this device session?')){await del(`/auth/sessions/${segment(val)}`);notify('Session revoked.');await settings();}break;
 case 'read-notification':await post(`/student/notifications/${segment(val)}/read`,{});await notifications();break;
 case 'notifications-page':navigate(`notifications/${val}`);break;
 case 'review-explain':animateReviewExplanation(val);break;
   case 'review-report':{const [kind,id,position]=val.split(':');const reason=root.querySelector(`[data-report-reason="${Number(position)}"]`)?.value;const description=root.querySelector(`[data-report-text="${Number(position)}"]`)?.value||'';await post('/student/question-reports',{source_kind:kind,session_id:Number(id),position:Number(position),reason,description});notify('Question report submitted.');break;}
   case 'dispute':{const [id,position]=val.split(':');const reason=prompt('Explain the issue with this answer (at least 15 characters):');if(reason){await post(`/attempts/${segment(id)}/result-disputes`,{position:Number(position),reason});notify('Dispute submitted for review.');}break;}
 }}catch(err){notify(err.message,true);}finally{ctx.pending=false;button.disabled=false;}});
async function boot(){
 try{
  const restored=await restoreBrowserSession();
  if(!restored?.access_token)throw new Error('Browser session token missing');
  setToken(restored.access_token);await refreshIdentity();
  if(!location.hash||['welcome','login','register','otp','forgot','reset'].includes(route()[0]))navigate('dashboard');else await dispatch();
 }catch{if(!location.hash)navigate('login');else await dispatch();}
}
boot();
