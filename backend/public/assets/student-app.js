import {mountCenter} from './test-center.js?v=20261223-4';
import {api,get,post,put,patch,del,segment,unwrapPage,setToken,hasToken,setUnauthorizedHandler,restoreBrowserSession,upload,media} from './student-api.js';
import {esc,label,printable,bilingual,StudentPlayer} from './student-player.js?v=20261224-1';
import {mountAddress} from './student-address.js';
const root=document.querySelector('#root'),toast=document.querySelector('#toast');
const displayDateTime=value=>window.VertexDateTime.format(value);
const safePrefs={getItem(key){try{return localStorage.getItem(key);}catch{return null;}},setItem(key,value){try{localStorage.setItem(key,value);}catch{/* private mode */}}};
const ctx={user:null,exams:[],registrationExams:[],registrationCatalogLoaded:false,practicePreset:null,exam:null,lang:safePrefs.getItem('vx_lang')==='en'?'en':'hi',theme:safePrefs.getItem('vx_theme')==='dark'?'dark':'light',flow:null,player:null,routeVersion:0,pending:false,reviewTexts:new Map(),reviewTimers:[],leaderboardAttempt:null,leaderboardRows:[],historyFilter:'all',historyRows:[],avatarUrl:null};
const H=(key,values)=>window.VXHome.text(ctx.lang,key,values);
const ht=(key,values)=>s(H(key,values));
const mockAttemptLabel=(record,lang=ctx.lang)=>{
 const name=label(record,lang);const clean=name==='—'?window.VXHome.text(lang,'mock'):name;
 const number=Number(record?.mock_attempt_number||record?.attempt_number||1);
 return number>1?`${clean} - #${number}`:clean;
};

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

const links=[['dashboard','home','home'],['exams','exams','exams'],['test-center','tests','center'],['tests','tests','mock_live'],['practice','practice','smart'],['bookmarks','book','bookmarks'],['weakness','weakness','weakness'],['recovery','recovery','recover'],['results','results','results'],['analytics','chart','analytics'],['notifications','alert','notifications'],['profile','profile','profile'],['support','help','support'],['plans','crown','plans'],['settings','settings','settings']];
const tabLinks=[['dashboard','home','home'],['test-center','tests','tests'],['weakness','weakness','weakness'],['results','results','results'],['profile','profile','profile']];
const screenTitle={exams:'परीक्षा चुनें',syllabus:'पाठ्यक्रम',tests:'टेस्ट सेंटर',instructions:'टेस्ट निर्देश',play:'मॉक / प्रैक्टिस',result:'परीक्षा परिणाम',review:'उत्तर एवं समाधान',leaderboard:'लाइव लीडरबोर्ड',practice:'स्मार्ट अभ्यास',weakness:'कमज़ोरी विश्लेषण', 'weak-concept':'कमजोर टॉपिक',recovery:'रिकवरी एवं रिवीज़न',revision:'स्मार्ट रिवीज़न',results:'टेस्ट इतिहास',analytics:'प्रदर्शन विश्लेषण',profile:'मेरी प्रोफाइल','edit-profile':'प्रोफाइल बदलें',plans:'प्लान और भुगतान',notifications:'सूचनाएँ',settings:'सेटिंग्स और सहायता',support:'सहायता'};
const bottomNav=page=>{const current=['tests','instructions'].includes(page)?'test-center':page;return `<nav class="mobile-bottom" aria-label="${ht('main_nav')}">${tabLinks.map(([key,icon,title])=>`<a href="#/${key}" class="${current===key?'active':''}" ${current===key?'aria-current="page"':''}><span class="tab-symbol" aria-hidden="true">${vxIcon(icon)}</span><span>${ht(title)}</span></a>`).join('')}</nav>`;};
const t=(hi,en)=>ctx.lang==='hi'?hi:en;
const s=v=>esc(v);const route=()=>location.hash.replace(/^#\/?/,'').split('/').filter(Boolean).map(decodeURIComponent);
const head=(name,desc='',action='')=>`<div class="pagehead"><div><h1>${s(name)}</h1><p class="lead">${s(desc)}</p></div>${action}</div>`;
const empty=(message)=>`<div class="blank">${s(message)}</div>`;
const panel=(content,title='')=>`<section class="panel">${title?`<h2>${s(title)}</h2>`:''}${content}</section>`;
const btn=(text,action,value='',cls='')=>`<button type="button" class="btn ${cls}" data-action="${s(action)}" data-value="${s(value)}">${s(text)}</button>`;
const pager=(page,action)=>`<div class="row between section"><span class="muted">Page ${Number(page.current_page||1)} of ${Number(page.last_page||1)} · ${Number(page.total||0)} records</span><div class="row">${btn('Previous',action,Math.max(1,Number(page.current_page)-1),'small')}${btn('Next',action,Math.min(Number(page.last_page||1),Number(page.current_page||1)+1),'small')}</div></div>`;
function notify(message,error=false){toast.textContent=message;toast.classList.toggle('error',error);toast.hidden=false;clearTimeout(notify.timeout);notify.timeout=setTimeout(()=>toast.hidden=true,5500);}
function stopPlayer(){if(ctx.player){ctx.player.stop();ctx.player=null;}for(const x of ctx.reviewTimers){clearTimeout(x);clearInterval(x);}ctx.reviewTimers=[];ctx.reviewTexts.clear();}
function navigate(target){location.hash=`#/${target}`;}
function updateSettings(){document.body.dataset.theme=ctx.theme;document.body.dataset.lang=ctx.lang;document.documentElement.lang=ctx.lang;}
function navMarkup(){const current=route()[0]||'dashboard';return links.map(([key,icon,name])=>`<a href="#/${key}" class="${current===key?'active':''}" ${current===key?'aria-current="page"':''}><span class="nav-symbol" aria-hidden="true">${vxIcon(icon)}</span><span>${ht(name)}</span></a>`).join('');}
function frame(content,title='Dashboard'){
 const curr=route()[0]||'dashboard';const labelHi=screenTitle[curr]||title;
 document.querySelector('.skip').textContent=H('skip');
 document.title=H('workspace')+' | Vertex Exam';
 root.innerHTML=`<div class="app-shell screen--${s(curr)}"><aside class="side" id="nav-side" aria-label="${ht('navigation')}"><a href="./" class="brand"><img class="vx-wordmark" src="./assets/approved/vertexexam-official-logo.png" alt="${ht('logo')}"></a><h2>${ht('study')}</h2><nav class="nav" aria-label="${ht('sections')}">${navMarkup()}</nav><div class="spacer"></div><a class="btn small" href="./">↗ ${ht('public')}</a><button type="button" class="btn small" data-action="logout">${ht('logout')}</button></aside><button id="mobile-mask" class="mobile-mask" aria-label="${ht('close')}" data-action="menu-close"></button><div class="main"><header class="topbar"><div class="title-row"><button class="btn small navbutton" type="button" data-action="menu-open" aria-label="${ht('menu')}">${vxIcon("menu")}</button><img class="vx-mobile-brand" src="./assets/approved/vertexexam-official-logo.png" alt="Vertex Exam"><strong class="vx-page-name">${s(ctx.lang==='hi'?labelHi:title)}</strong></div><div class="actions"><span class="tag blue">${s(ctx.exam?label(ctx.exam,ctx.lang):H('choose'))}</span><span class="userchip">${s(ctx.user?.name||H('student'))}</span><button type="button" class="btn small" data-action="theme" aria-label="${ht('theme')}">${ctx.theme==='dark'?'☀':'☾'}</button></div></header><main id="main" tabindex="-1" class="container">${content}</main></div>${bottomNav(curr)}</div>`;
}
function loading(){frame(head(H('loading'))+panel(''),(route()[0]||'dashboard')==='dashboard'?H('home'):route()[0]==='test-center'?H('center'):'Dashboard');}
function fail(error,title=H('failed')){if((route()[0]||'dashboard')==='dashboard'){frame(head(title)+panel(`<div role="alert">${ht('unavailable')}</div>`+btn(H('retry'),'refresh')),H('home'));return;}frame(head(title,'Server data could not be retrieved.')+panel(`<div class="error" role="alert">${s(error.message||error)}</div><div class="section">${btn('Retry','refresh')}</div>`));}
const examSlug=()=>ctx.exam?.slug||null;
const epath=suffix=>`/exams/${segment(examSlug())}/${suffix}`;
const examGuard=()=>!ctx.exam?`${head('Choose your exam','Set a primary exam to keep all learning records exam-scoped.')}${panel(`${empty('Choose a published exam on the Exams page before taking a test or using practice.')}${btn('Choose exam','go','exams','primary')}`)}`:null;
async function refreshIdentity(){const [user,exams]=await Promise.all([get('/auth/me'),get('/exams')]);ctx.user=user;ctx.lang=ctx.user?.locale==='en'?'en':'hi';safePrefs.setItem('vx_lang',ctx.lang);ctx.exams=exams;const preferred=ctx.user.exam_preferences?.[0];ctx.exam=ctx.exams.find(e=>e.slug===preferred)||null;}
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
 const version=ctx.routeVersion;
 const tasks=[get(`/student/analytics/progress${ctx.exam?`?exam_id=${Number(ctx.exam.id)}`:''}`),get(`/student/results?per_page=5${ctx.exam?`&exam_id=${Number(ctx.exam.id)}`:''}`),get('/attempts?status=active&per_page=5'),...(ctx.exam?[get(epath('revision/due')),get(epath('weakness/priorities'))]:[])];
 const results=await Promise.allSettled(tasks),data=i=>results[i]?.status==='fulfilled'?results[i].value:null;
 if(version!==ctx.routeVersion)return;
 const progress=data(0)?.progress||[],last=progress.at(-1),active=unwrapPage(data(2)).items,due=data(3)?.due||[],weak=data(4)?.data?.priorities||[];
 const errors=results.some(x=>x.status==='rejected');
 const examName=ctx.exam?label(ctx.exam,ctx.lang):H('choose_target');
 const streak=ctx.user?.streak_days??'—';
 const severity=raw=>{
   const key=String(raw||'').toLowerCase();
   const levels={critical:'critical',high:'high',moderate:'moderate',needs:'moderate',strong:'strong',weak:'weak',medium:'medium',low:'low'};
   return Object.hasOwn(levels,key)?ht(levels[key]):ht('priority');
 };
 const title=H('continue');
 const split=title.indexOf(' ');
 const heroTitle=split<0?s(title):s(title.slice(0,split))+' <span>'+s(title.slice(split+1))+'</span>';
 const hero=`<section class="vx-home-greeting"><div class="vx-avatar">${vxIcon('profile')}</div><div><h1>${ht('greeting')}, ${s(ctx.user?.name||H('student'))}!</h1><p>${ht('intro')}</p></div><a href="#/notifications" class="vx-alert-btn" aria-label="${ht('notifications')}">${vxIcon('alert')}</a></section><a href="#/exams" class="vx-target-chip">${vxIcon('target')} <span>${ht('target')}: <strong>${s(examName)}</strong></span><span aria-hidden="true">⌄</span></a><section class="vx-home-hero"><div class="vx-home-hero-copy"><h2>${heroTitle}</h2><p>${ht('prepare',{exam:ctx.exam?examName:H('your_exam')})}</p>${btn(H('resume'),'go','practice','primary')}<div class="vx-streak"><span aria-hidden="true">🔥</span><b>${Number(streak)===1?ht('day'):ht('days',{count:streak})}</b><small>${ht('streak')}</small></div></div><img class="vx-book-art" src="./assets/approved/approved-dashboard-book.png" alt="${ht('book')}"></section>`;
 const live=`<div class="vx-upcoming"><span class="vx-upcoming-icon">${vxIcon('calendar')}</span><div><strong>${ht('mock_live')} <span class="vx-live-pill">${ht('explore')}</span></strong><small>${ctx.exam?ht('find',{exam:examName}):ht('browse')}</small></div>${btn(H('details'),'go','test-center/live','small')}</div>`;
 const links=`<nav class="vx-home-shortcuts" aria-label="${ht('shortcuts')}"><a href="#/test-center">${vxAsset('mock-test')}<strong>${ht('mocks')}</strong></a><a href="#/practice">${vxAsset('weakness')}<strong>${ht('weak_practice')}</strong></a><a href="#/results">${vxAsset('analytics')}<strong>${ht('results')}</strong></a><a href="#/revision">${vxAsset('revision')}<strong>${ht('revision')}</strong></a></nav>`;
 const cards=`<div class="vx-home-section-title"><h2>${ht('progress')}</h2><span>${s(examName)}</span></div><div class="grid cols3 vx-progress-stats">${metric(H('accuracy'),last?.accuracy_pct!==undefined?percent(last.accuracy_pct):'—','target')}${metric(H('total'),unwrapPage(data(1)).total,'layers')}${metric(H('score'),last?.score??'—','trophy')}</div>`;
 const weakness=`<div class="vx-home-section-title"><h2>${ht('topics')}</h2><a href="#/weakness">${ht('all')} ${vxIcon('arrow')}</a></div><div class="vx-home-weak-grid">${weak.length?weak.slice(0,3).map((x,i)=>`<article class="vx-topic-card"><span class="vx-topic-icon">${vxIcon(['target','layers','practice'][i])}</span><strong>${s(label(x,ctx.lang))}</strong><span class="vx-severity ${s(['weak','needs','medium'].includes(String(x.severity).toLowerCase())?'alert':'')}">${severity(x.severity)}</span>${btn(H('practice')+' →','go','practice','small')}</article>`).join(''):panel(empty(H('no_weak')))}</div>`;
 const recent=`<div class="vx-home-section-title"><h2>${ht('recent')}</h2><a href="#/results">${ht('view_all')} ${vxIcon('arrow')}</a></div>${panel(progress.length?progress.slice(-3).reverse().map(x=>listRow(mockAttemptLabel(x),H('summary',{score:printable(x.score),accuracy:percent(x.accuracy_pct)}),btn(H('view_analysis'),'result-mock',x.attempt_id,'primary small'))).join(''):empty(H('no_results')))}`;
 const resume=active.length?`<div class="section">${panel(active.map(x=>listRow(H('attempt',{id:x.id}),H('started',{time:displayDateTime(x.started_at)}),btn(H('resume_test'),'play-mock',x.id,'small'))).join(''),H('active_tests'))}</div>`:'';
 const revisions=due.length?`<div class="section">${panel(due.slice(0,3).map(x=>listRow(label(x,ctx.lang),H('rev_day',{day:x.day_offset??'—'}),btn(H('open'),'go','revision','small'))).join(''),H('due'))}</div>`:'';
 frame(hero+live+links+cards+weakness+recent+resume+revisions+(errors?`<div class="section error">${ht('partial')}</div>`:''),H('home'));
}
async function testCenter(){
 mountCenter({ctx,frame,H,icon:vxIcon,notify,navigate,live:route()[1]==='live'});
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
 mountCenter({ctx,frame,H,icon:vxIcon,notify,navigate,live:type==='live',initialType:type,initialPage:page});
}
function instructionExam(){
 const slug=route()[2]||ctx.exam?.slug;
 if(!slug||!ctx.exams.some(ex=>ex.slug===slug))throw new Error(H('choose'));
 return segment(slug);
}
async function instructions(mock){
 const info=route()[2] ? await get(`/exams/${instructionExam()}/mocks/${segment(mock)}/instructions`) : await get(epath(`mocks/${segment(mock)}/instructions`));
 const rules=String(info[`instructions_${ctx.lang}`]||info.instructions_en||info.instructions_hi||'').trim()|| (ctx.lang==='hi'?'प्रश्न हल करें और अपने उत्तर जमा करें।':'Answer the questions and submit your responses.');
 if(!info.version_id||!info.question_count||!info.duration_seconds)throw new Error('Mock instructions are unavailable. Refresh and try again.');
 const tr=(hi,en)=>ctx.lang==='hi'?hi:en;
 const marks=info.marks||{};
 const actual=(k)=>marks[k]===null||marks[k]===undefined?'—':String(marks[k]);
 const fifth=info.fifth_option_mode==='decline'?tr('E = उत्तर नहीं दिया','E = Not Attempted'):info.fifth_option_mode==='answer'?tr('E = उत्तर का विकल्प','E = Answer option'):tr('परीक्षा के अनुसार','Exam specific');
 const metrics=`<div class="grid cols3 vx-instruction-metrics">${metric(tr('प्रश्न','Questions'),info.question_count,'tests')}${metric(tr('समय','Time'),Math.round(Number(info.duration_seconds||0)/60)+tr(' मिनट',' min'),'clock')}${metric(tr('पाँचवाँ विकल्प','Fifth option'),fifth,'cover')}</div>`;
 const status=info.schedule?.admission_state;
 const schedule=status?`<div class="vx-notice-line"><strong>${tr('लाइव टेस्ट','Live test')}:</strong> ${s(tr(status==='open'?'प्रवेश खुला है':status==='upcoming'?'जल्द शुरू होगा':status==='closed'?'प्रवेश बंद है':'रद्द',status==='open'?'Admission open':status==='upcoming'?'Upcoming':status==='closed'?'Admission closed':'Cancelled'))}${info.schedule.starts_at?`<div>${tr('शुरू','Starts')} · ${fmtDate(info.schedule.starts_at)}</div>`:''}${info.schedule.join_closes_at?`<div>${tr('प्रवेश बंद','Join closes')} · ${fmtDate(info.schedule.join_closes_at)}</div>`:''}${info.schedule.ends_at?`<div>${tr('समाप्त','Ends')} · ${fmtDate(info.schedule.ends_at)}</div>`:''}</div>`:'';
 const instructionHtml=rules.split(/\n+/).filter(Boolean).map((line,i)=>`<li><span>${i+1}</span><p>${s(line)}</p></li>`).join('');
 const ready=!status || status==='open';
 const content=metrics+(info.total_marks?`<div class="vx-notice-line">${tr('कुल अंक','Total marks')} · ${s(info.total_marks)}</div>`:'')+schedule+`<div class="vx-instruction-card"><h2>${tr('टेस्ट शुरू करने से पहले','Before you start')}</h2><ol class="vx-rule-list">${instructionHtml}</ol><div class="vx-marks-grid"><div>${tr('सही उत्तर','Correct')} <b>${s(actual('correct_marks'))}</b></div><div>${tr('गलत उत्तर','Incorrect')} <b>${s(actual('wrong_marks'))}</b></div><div>${tr('E / छोड़ें','E / Skip')} <b>${s(actual('explicit_skip_marks'))}</b></div><div>${tr('खाली प्रश्न','Blank')} <b>${s(actual('blank_marks'))}</b></div></div><label class="vx-consent"><input type="checkbox" id="instruction-consent" ${ready?'':'disabled'}> ${tr('मैंने निर्देश और परीक्षा के नियम पढ़ लिए हैं।','I have read and accept these instructions and exam rules.')}</label><div class="vx-instruction-actions"><a class="btn" href="#/tests">${tr('वापस जाएँ','Back to tests')}</a><button type="button" class="btn primary" data-action="start-mock" data-value="${s(mock)}" disabled>${tr('टेस्ट शुरू करें','Start test')}</button></div>${!ready?`<p class="muted" role="status">${tr('यह टेस्ट अभी उपलब्ध नहीं है।','This test is not available now.')}</p>`:''}</div>`;
 frame(head(tr('टेस्ट के निर्देश','Test instructions'),tr('परीक्षा के नियम server द्वारा लागू होते हैं।','Exam rules are enforced by the server.'))+content,tr('निर्देश','Instructions'));
}
async function startMock(id){const slug=route()[0]==='instructions'?instructionExam():segment(ctx.exam?.slug);const info=await get(`/exams/${slug}/mocks/${segment(id)}/instructions`);const data=await post(`/exams/${slug}/mocks/${segment(id)}/attempts`,{selected_exam_slug:slug,instruction_version_id:info.version_id,instructions_accepted:true});const attempt=data.attempt_id;if(!attempt)throw new Error('Server did not provide an attempt ID.');navigate(`play/mock/${attempt}`);}
async function practicePage(){
 const guard=examGuard();if(guard){frame(guard,'Practice');return;}
 const data=await get(epath('practice/modes'));
 const policy=data.billing_access||{},premium=!!policy.premium;
 const modes=data.modes||[],preset=ctx.practicePreset||{};
 const modeNames={weakness:t('सुधार अभ्यास','Weakness Practice'),coverage_gap:t('छूटे हुए कॉन्सेप्ट','Coverage Gap'),
   subject:t('विषयवार अभ्यास','Subject Practice'),topic:t('टॉपिकवार अभ्यास','Topic Practice'),smart_mixed:t('स्मार्ट मिश्रित अभ्यास','Smart Mixed')};
 const restricted=key=>!premium&&!['subject','topic'].includes(key);
 const enabled=key=>modes.some(x=>x.key===key&&x.enabled!==false)&&!restricted(key);
 const first=[preset.mode,'smart_mixed','subject','topic'].find(enabled);
 const focused=preset.mode===first&&Number(preset.concept_id)>0&&premium;
 ctx.practicePreset=null;
 const countFor=key=>Number(modes.find(x=>x.key===key)?.eligible_concepts||0);
 const max=Math.min(Number(data.max_questions)||50,premium?50:Number(policy.free_practice_remaining||0));
 const active=data.active_session;
 const intro=data.analysis_stage==='initial'?t('पहले नतीजों के आधार पर सुझाव','Initial recommendations from released results'):
   data.analysis_stage==='assessed'?t('आपके प्रदर्शन के आधार पर अभ्यास','Practice based on your results'):
   data.analysis_stage==='syllabus'?t('सिलेबस के आधार पर अभ्यास','Syllabus practice'):t('विषय या टॉपिक चुनें','Choose a subject or topic');
 const opts=modes.map(x=>`<option value="${s(x.key)}" ${x.key===first?'selected':''} ${enabled(x.key)?'':'disabled'}>${s(modeNames[x.key]||x.key)}${restricted(x.key)?' · Premium':x.enabled===false?' · '+t('अभी उपलब्ध नहीं','Unavailable'):''}</option>`).join('');
 const subjects=(data.subjects||[]).map(x=>`<option value="${Number(x.id)}">${s(label(x,ctx.lang))}</option>`).join('');
 const cards=modes.map((x,i)=>`<button type="button" class="practice-mode-card" data-action="choose-mode" data-value="${s(x.key)}" ${enabled(x.key)?'':'disabled'}><span>${vxAsset(['weakness','smart-practice','mock-test','exams','revision'][i%5])}</span><strong>${s(modeNames[x.key]||x.key)}${restricted(x.key)?' · Premium':''}</strong></button>`).join('');
 const summary=premium?`<p>${intro}</p><p>${t('सुधार के लिए कॉन्सेप्ट','Concepts to revisit')} · ${countFor('weakness')} &nbsp; ${t('कम जानकारी वाले कॉन्सेप्ट','Limited evidence')} · ${countFor('coverage_gap')}</p>`:
   `<p>${t('आज बचे प्रश्न','Questions left today')} · ${max} ${btn(t('प्रीमियम देखें','View Premium'),'go','plans')}</p>`;
 const form=`<div class="practice-mode-cards" role="group">${cards}</div>
   <form id="practice-form" class="form-grid" data-concept="${focused?Number(preset.concept_id):0}">
   <label class="field">${t('अभ्यास मोड','Practice mode')}<select name="mode" required>${opts}</select></label>
   <label class="field">${t('प्रश्नों की संख्या','Questions')}<input name="question_count" type="number" min="1" max="${max}" value="${Math.min(max,Number(data.default_questions)||20)}" required></label>
   <label class="field">${ht('center_subject_name')}<select name="subject_id"><option value="">${ht('center_pick_subject')}</option>${subjects}</select></label>
   <label class="field">${ht('center_topic_name')}<select name="topic_id"></select></label>
   <label class="field">${t('कठिनाई','Difficulty')}<select name="difficulty"><option value="adaptive">${t('अपने आप','Adaptive')}</option><option value="easy">${t('आसान','Easy')}</option><option value="medium">${t('मध्यम','Medium')}</option><option value="hard">${t('कठिन','Hard')}</option></select></label>
   <div class="full"><p role="status" id="practice-note">${focused?t('चुने हुए कॉन्सेप्ट का अभ्यास','Practising the selected concept'):''}</p>${btnSubmit(t('अभ्यास शुरू करें','Start practice'))}</div></form>`;
 const content=active?btn(t('अधूरा अभ्यास जारी रखें','Resume practice'),'play-practice',active.id,'primary'):max>0?form:t('आज के निःशुल्क प्रश्न पूरे हो गए हैं।','Daily question limit reached.');
 frame(head(t('स्मार्ट अभ्यास','Smart Practice'),s(ctx.exam?.name_en||''))+panel(summary+content,t('आपका अभ्यास','Your practice'))+btn(t('पिछले सत्र','Previous sessions'),'go','practice-history'),'Practice');
 if(active||max<1)return;
 const formEl=root.querySelector('#practice-form');
 const {mode,subject_id:subject,topic_id:topic}=formEl.elements;
 function syncScope(){
   root.querySelectorAll('.practice-mode-card').forEach(card=>{
     const active=card.dataset.value===mode.value;
     card.classList.toggle('active',active);card.setAttribute('aria-pressed',String(active));
   });
   const byTopic=mode.value==='topic',bySubject=byTopic||mode.value==='subject';
   subject.disabled=!bySubject;subject.required=bySubject;subject.parentElement.style.display=bySubject?'':'none';
   if(!bySubject)subject.value='';
   topic.replaceChildren(new Option(H('center_pick_topic'),''));
   topic.disabled=!byTopic||!subject.value;topic.required=byTopic;topic.parentElement.style.display=topic.disabled?'none':'';
   if(!topic.disabled)for(const row of data.topics||[]){
     if(Number(row.subject_id)===Number(subject.value))topic.add(new Option(label(row,ctx.lang),String(row.id)));
   }
 }
 mode.addEventListener('change',()=>{formEl.dataset.concept='0';formEl.querySelector('#practice-note').textContent='';syncScope();});
 subject.addEventListener('change',syncScope);syncScope();
}
async function startPractice(form){
 const d=Object.fromEntries(new FormData(form));
 const body={mode:d.mode,question_count:Number(d.question_count),difficulty:d.difficulty,check_size:true};
 if(['subject','topic'].includes(d.mode))body.subject_id=Number(d.subject_id);
 if(d.mode==='topic')body.topic_id=Number(d.topic_id);
 if(Number(form.dataset.concept)>0&&['weakness','coverage_gap','smart_mixed'].includes(d.mode))body.concept_id=Number(form.dataset.concept);
 const note=form.querySelector('#practice-note');
 try{
   const data=await post(epath('practice/sessions'),body);
   if(!form.isConnected)return;
   if(data.available>0){
     form.elements.question_count.value=Number(data.available);
     note.textContent=t(`${data.available} नए प्रश्न उपलब्ध हैं। शुरू करने के लिए फिर दबाएँ।`,`${data.available} fresh questions available. Press Start again for the shorter session.`);
     return;
   }
   const id=data.session?.id;if(!id)throw new Error(t('सत्र उपलब्ध नहीं है।','Session unavailable.'));
   navigate(`play/practice/${id}`);
 }catch(e){
   if(!['PRACTICE_QUESTION_SHORTAGE','PRACTICE_NO_ELIGIBLE_CONCEPTS'].includes(e.payload?.error))throw e;
   note.textContent=t('नए प्रश्न उपलब्ध नहीं हैं। दूसरा टॉपिक या मोड चुनें।','No fresh questions here. Choose another topic or mode.');
   form.dataset.concept='0';
 }
}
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
 const data=overview.data||{},all=Array.isArray(data.profiles)?data.profiles:[],priorities=[...(Array.isArray(priority.data?.priorities)?priority.data.priorities:all)]
  .sort((a,b)=>Number(a.evidence_status!=='sufficient')-Number(b.evidence_status!=='sufficient')||Number(b.priority_bps||0)-Number(a.priority_bps||0));
 const numberBps=v=>{if(v===null||v===undefined||v==='')return null;const n=Number(v);return Number.isFinite(n)&&n>=0&&n<=10000?Math.round(n/100):null;};
 const assessed=all.filter(x=>x.evidence_status==='sufficient');
 const vals=assessed.map(x=>numberBps(x.mastery_bps)).filter(v=>v!==null);
 const overall=vals.length?Math.round(vals.reduce((a,b)=>a+b,0)/vals.length):null;
 const conf=assessed.map(x=>numberBps(x.confidence_bps)).filter(v=>v!==null);
 const confidence=conf.length?Math.round(conf.reduce((a,b)=>a+b,0)/conf.length):null;
 const strongCount=all.filter(x=>String(x.severity||'').toLowerCase()==='strong').length;
 const needsWork=all.filter(x=>['high','critical'].includes(String(x.severity||'').toLowerCase())).length;
 const coverage=all.length?Math.round(100*assessed.length/all.length):0;
 const percent=v=>v===null?'—':`${v}%`;
 const hue=v=>v===null?'neutral':v<50?'bad':v<70?'warn':'good';
 const sevLevel=x=>['critical','high'].includes(String(x.severity||'').toLowerCase())?'bad':String(x.severity||'').toLowerCase()==='moderate'?'warn':'good';
 const segmentName=x=>x.subject&&typeof x.subject==='object'?label(x.subject,ctx.lang):(x.subject_name||x.subject_title||x.subject||'');
 const groups=new Map();for(const p of all){const key=typeof segmentName(p)==='string'?segmentName(p):'';if(!key)continue;const found=groups.get(key)||[];found.push(p);groups.set(key,found);}
 const suppliedSubjects=Array.isArray(data.subjects)?data.subjects:[];
 const subjects=suppliedSubjects.length?suppliedSubjects.map(row=>({name:label(row,ctx.lang)||`Subject ${row.subject_id??''}`,pct:numberBps(row.mastery_bps),assessed:Number(row.assessed||0),concepts:Number(row.concepts||0)})):
   [...groups.entries()].map(([name,rows])=>{const eligible=rows.filter(x=>x.evidence_status==='sufficient'),a=eligible.map(x=>numberBps(x.mastery_bps)).filter(v=>v!==null);return{name,pct:a.length?Math.round(a.reduce((u,v)=>u+v,0)/a.length):null,assessed:eligible.length,concepts:rows.length};}).sort((a,b)=>(a.pct??101)-(b.pct??101));
 const badge=(v)=>v===null?t('आँकड़ा उपलब्ध नहीं','Not available'):v<50?t('उच्च प्राथमिकता','High priority'):v<70?t('अभ्यास आवश्यक','Needs practice'):t('अच्छी प्रगति','Good progress');
 const subjectCards=subjects.length?subjects.slice(0,8).map((q,i)=>`<div class="vx-ws-row"><span class="vx-ws-icon ${hue(q.pct)}">${vxIcon(['cover','target','practice','book','tests','exams'][i%6])}</span><div class="vx-ws-main"><strong>${s(q.name)}</strong><div class="vx-bar"><i class="${hue(q.pct)}" style="width:${q.pct??0}%"></i></div><small>${t('आकलित टॉपिक','Assessed concepts')}: ${q.assessed}/${q.concepts}</small></div><b>${percent(q.pct)}</b><span class="vx-ws-badge ${hue(q.pct)}">${badge(q.pct)}</span></div>`).join(''):`<p class="muted">${t('सत्यापित परिणाम आने के बाद विषयवार अंक यहाँ दिखेंगे।','Subject scores will appear after verified results are available.')}</p>`;
 const weakItems=priorities.slice(0,6).map((x,i)=>{const p=x.evidence_status==='sufficient'?numberBps(x.mastery_bps):null,level=sevLevel(x),mode=x.evidence_status==='sufficient'?'weakness':'coverage_gap',status=x.evidence_status==='sufficient'?({critical:t('बहुत अधिक प्राथमिकता','Critical priority'),high:t('उच्च प्राथमिकता','High priority'),moderate:t('अभ्यास की ज़रूरत','Needs practice'),strong:t('मज़बूत अवधारणा','Strong concept')}[x.severity]||t('पर्याप्त प्रमाण','Sufficient evidence')):t('और प्रमाण चाहिए','More evidence needed');return`<div class="vx-weak-row"><span class="vx-weak-num">${i+1}</span><div class="vx-weak-body"><strong>${s(label(x,ctx.lang))}</strong><div class="vx-bar"><i class="${p===null?level:hue(p)}" style="width:${p??0}%"></i></div><small>${s(status)}</small></div><div class="vx-weak-side"><b class="${p===null?level:hue(p)}">${percent(p)}</b>${btn(t('अभ्यास','Practice'),'practice-concept',`${x.id}:${mode}`,'small')}${btn(t('विवरण','Details'),'weak-concept',x.id,'small')}</div></div>`;}).join('');
 const first=priorities[0];
 const candidate=first?label(first,ctx.lang):'';
 const summary=`<div class="vx-weakness-shell">
  <div class="vx-weak-hero"><div>${vxIcon('weakness')}<h1>${t('कमज़ोरी विश्लेषण डैशबोर्ड','Weakness Analysis Dashboard')}</h1><p>${t('सत्यापित प्रमाण के अनुसार अभ्यास करें','Practice using verified evidence')}</p></div><div class="vx-weak-hero-art">${vxIcon('target')}${vxIcon('chart')}</div></div>
 <div class="vx-target"><span>${vxIcon('target')} ${t('लक्षित परीक्षा','Target Exam')}</span><strong>${s(label(ctx.exam,ctx.lang))}</strong></div>
 <div class="vx-weak-master">
  <div class="mastery-summary vx-mastery-card"><div class="mastery-ring" style="--ring-val:${overall??0}%"><span>${percent(overall)}</span></div><div class="vx-weak-master-copy"><h2>${t('आकलित महारत','Assessed Mastery')}</h2><span class="vx-weak-status ${hue(overall)}">${overall===null?t('अभी पर्याप्त प्रमाण नहीं','Not enough verified evidence yet'):overall<65?t('सुधार की आवश्यकता है','Improvement needed'):t('अभ्यास जारी रखें','Keep improving')}</span><div class="vx-bar"><i class="${hue(overall)}" style="width:${overall??0}%"></i></div><small>${t('केवल पर्याप्त सत्यापित प्रमाण वाले टॉपिक शामिल हैं।','Based only on concepts with sufficient verified evidence.')}</small><small>${t('प्रमाण कवरेज','Evidence coverage')}: ${coverage}% (${assessed.length}/${all.length} ${t('टॉपिक','concepts')})</small></div>${vxAsset('weakness-checklist','vx-weak-clip')}</div>
  <div class="vx-weak-metrics">
   <div class="vx-weak-stat bad">${vxIcon('target')}<strong>${needsWork}</strong><small>${t('उच्च प्राथमिकता अवधारणाएँ','High priority concepts')}</small></div>
   <div class="vx-weak-stat good">${vxIcon('chart')}<strong>${strongCount}</strong><small>${t('मज़बूत अवधारणाएँ','Strong concepts')}</small></div>
   <div class="vx-weak-stat blue">${vxIcon('check')}<strong>${percent(confidence)}</strong><small>${t('प्रमाण भरोसेमंद','Evidence confidence')}</small></div>
   <div class="vx-weak-stat purple">${vxIcon('weakness')}<strong>${priorities.length}</strong><small>${t('अगली प्राथमिकताएँ','Priority concepts')}</small></div>
  </div>
 </div>
 <div class="vx-weak-pillbar"><span class="selected">${vxIcon('chart')}${t('विषयवार विश्लेषण','Subject analysis')}</span><span>${vxIcon('book')}${t('कमज़ोर टॉपिक','Weak topics')}</span><span>${vxIcon('recovery')}${t('सुधार प्रगति','Improvement')}</span></div>
 <div class="vx-weak-columns"><section class="vx-weak-panel"><h2>${t('विषयवार आकलित महारत','Subject-wise Assessed Mastery')}</h2>${subjectCards}</section><section class="vx-weak-panel"><h2>${vxIcon('target')}${t('कमज़ोर विषय और प्रमाण की कमी','Weak Topics and Evidence Gaps')}</h2>${weakItems||empty(t('कोई कमज़ोरी या प्रमाण की कमी नहीं मिली।','No weakness or evidence gap was found.'))}</section></div>
 <section class="vx-weak-reco"><div class="vx-weak-reco-title">${vxIcon('help')}<h2>${t('आपके लिए अगला अभ्यास','Recommended Next Practice')}</h2></div>${first?`<div class="vx-weak-reco-topic">${vxIcon('target')}<strong>${s(candidate)}</strong><span>${t('प्राथमिकता','Priority')}</span></div>`:`<p class="muted">${t('अगली प्राथमिकता अभी उपलब्ध नहीं है।','No priority available yet.')}</p>`}<p>${t('सर्वर की मौजूदा प्राथमिकताओं के आधार पर अभ्यास करें।','Start practice based on current verified server priorities.')}</p>${first?btn(t('इस टॉपिक का अभ्यास शुरू करें','Practice This Topic'),'practice-concept',`${first.id}:${first.evidence_status==='sufficient'?'weakness':'coverage_gap'}`,'primary'):btn(t('कमज़ोरी के अनुसार अभ्यास शुरू करें','Start Weakness Practice'),'go','practice','primary')}</section>
 <div class="vx-weak-footer-actions">${btn(t('विस्तृत विश्लेषण देखें','Detailed Analytics'),'go','analytics')}${btn(t('सुधार की प्रगति देखें','Recovery Progress'),'go','recovery')}${btn(t('दोबारा विश्लेषण','Recompute'),'refresh-weakness')}</div>
 </div>`;
 frame(summary,'Weakness');
}
async function weaknessConcept(id){
 const guard=examGuard();if(guard){frame(guard,'Weakness');return;}
 let response;
 try{response=await get(epath(`weakness/concepts/${segment(id)}`));}
 catch(err){
  if(err.status===403&&err.payload?.error==='PREMIUM_REQUIRED_FOR_WEAKNESS_DETAILS'){
   frame(head(t('Premium में विस्तृत टॉपिक विश्लेषण','Detailed concept analysis in Premium'),t('Evidence और इस टॉपिक के अनुसार अभ्यास Premium में उपलब्ध हैं।','Evidence and adaptive practice for this concept are Premium features.'))+
    panel(`<p>${t('पूरा concept analysis और targeted practice खोलने के लिए Premium सक्रिय करें।','Activate Premium to unlock the full concept analysis and targeted practice.')}</p>${btn(t('Premium सक्रिय करें','Activate Premium'),'go','plans','primary')}${btn(t('Weakness Dashboard पर वापस','Back to Weakness Dashboard'),'go','weakness')}`),t('विषय विवरण','Concept Details'));return;
  }
  throw err;
 }
 const data=response.data||{},c=data.concept;
 if(response.status!=='ready'){
  frame(head(t('कमज़ोरी विवरण','Weakness Details'),t('विश्लेषण तैयार हो रहा है।','The analysis is being prepared.'))+
   panel(empty(t('यहाँ सत्यापित विश्लेषण उपलब्ध होने पर विवरण दिखेगा।','Verified concept details will appear here when analysis is ready.'))+btn(t('फिर से जाँचें','Retry'),'refresh-weakness','','primary')),t('विषय विवरण','Concept Details'));return;
 }
 if(!c){frame(head(t('टॉपिक नहीं मिला','Concept not found'))+panel(empty(t('यह टॉपिक चुनी हुई परीक्षा के विश्लेषण में उपलब्ध नहीं है।','This concept is not available in the selected exam analysis.'))+btn(t('Weakness Dashboard पर वापस','Back to Weakness Dashboard'),'go','weakness')),t('विषय विवरण','Concept Details'));return;}
 const percentBps=v=>v===null||v===undefined||v===''?null:Number.isFinite(Number(v))?Math.max(0,Math.min(100,Number(v)/100)):null;
 const asPercent=v=>v===null?t('अभी उपलब्ध नहीं','Not available yet'):`${v.toFixed(1)}%`;
 const sufficient=c.evidence_status==='sufficient',mastery=sufficient?percentBps(c.mastery_bps):null,confidence=sufficient?percentBps(c.confidence_bps):null;
 const severity=String(c.severity||'unknown');
 const statuses={critical:t('बहुत अधिक प्राथमिकता','Critical priority'),high:t('उच्च प्राथमिकता','High priority'),moderate:t('अभ्यास की ज़रूरत','Needs practice'),unknown:t('और प्रमाण चाहिए','More evidence needed'),strong:t('मज़बूत अवधारणा','Strong concept')};
 const recommendation={assessment:t('आकलन पूरा करें','Complete the assessment'),targeted_practice:t('इस टॉपिक पर लक्षित अभ्यास करें','Practise this concept'),revision:t('इस टॉपिक का दोहराव करें','Revise this concept')}[c.recommendation]||t('सत्यापित प्रमाण के आधार पर अगला अभ्यास करें।','Continue with practice based on verified evidence.');
 const trend={improving:t('सुधार हो रहा है','Improving'),declining:t('अधिक अभ्यास ज़रूरी','Needs more practice'),stable:t('स्थिर','Stable'),insufficient_evidence:t('अभी पर्याप्त प्रमाण नहीं','Not enough evidence yet')}[c.trend]||t('उपलब्ध नहीं','Not available');
 const requirements=data.evidence_requirements||{},minQuestions=Math.max(1,Number(requirements.independent_questions)||6),minTests=Math.max(1,Number(requirements.distinct_tests)||2);
 const independent=Math.max(0,Number(c.independent_questions)||0),distinctTests=Math.max(0,Number(c.distinct_tests)||0);
 const cap=(n,limit)=>Math.min(n,limit);
 const mode=!sufficient?'coverage_gap':severity==='strong'?'smart_mixed':'weakness';
 const diagnosis=`<section class="vx-concept-hero"><div class="vx-concept-symbol">${vxIcon('weakness')}</div><div><span class="tag blue">${s(label(ctx.exam,ctx.lang))}</span><h1>${s(label(c,ctx.lang)||t('टॉपिक','Concept'))}</h1><p>${s(statuses[severity]||t('आकलन की स्थिति उपलब्ध नहीं','Assessment status unavailable'))}</p></div></section>`;
 const facts=`<div class="grid cols2">${metric(t('आकलित महारत','Assessed mastery'),asPercent(mastery),'target')}${metric(t('विश्वसनीयता','Confidence'),asPercent(confidence),'check')}</div>`;
 const evidenceRows=[
  [t('स्वतंत्र प्रश्न','Independent questions'),c.independent_questions],[t('अलग टेस्ट','Separate tests'),c.distinct_tests],
  [t('सही','Correct'),c.correct],[t('गलत','Incorrect'),c.wrong],[t('छोड़े','Skipped'),c.explicit_skip],
  [t('देखे, उत्तर नहीं दिया','Visited, unanswered'),c.visited_blank],[t('नहीं देखे','Not visited'),c.not_visited]
 ].map(([name,value])=>`<div class="vx-concept-evidence-row"><span>${s(name)}</span><strong>${Math.max(0,Number(value)||0)}</strong></div>`).join('');
 const explanation=`<div class="vx-concept-grid"><section class="panel"><h2>${t('सत्यापित प्रमाण','Verified evidence')}</h2><div class="vx-concept-status"><span>${s(sufficient?t('पर्याप्त प्रमाण','Sufficient evidence'):t('और प्रमाण चाहिए','More evidence needed'))}</span><span>${s(statuses[severity]||'')}</span></div>${sufficient?`<p>${t('हाल का रुझान','Recent trend')}: ${s(trend)}</p>`:`<p>${t('आकलन पूरा होने के लिए प्रगति','Progress to assessment')}: ${cap(independent,minQuestions)}/${minQuestions} ${t('स्वतंत्र प्रश्न','independent questions')} · ${cap(distinctTests,minTests)}/${minTests} ${t('अलग टेस्ट','separate tests')}</p>`}<div class="vx-concept-evidence-list">${evidenceRows}</div></section><section class="panel"><h2>${t('अगला कदम','Your next step')}</h2><p>${s(recommendation)}</p>${btn(t('इस टॉपिक का अभ्यास करें','Practise this concept'),'practice-concept',`${c.id}:${mode}`,'primary')}${btn(t('Recovery प्रगति देखें','View recovery progress'),'go','recovery')}${btn(t('Weakness Dashboard पर वापस','Back to Weakness Dashboard'),'go','weakness')}</section></div>`;
 frame(diagnosis+facts+explanation,t('विषय विवरण','Concept Details'));
}
async function recovery(){
 const guard=examGuard();if(guard){frame(guard,'Recovery');return;}
 const [dash,active]=await Promise.all([get(epath('recovery')),get(epath('recovery/active'))]);
 const concepts=dash.concepts||[],dueRows=dash.due_revisions||[],requirements=dash.requirements||{},activeId=Number(active?.id||0);
 const candidates=concepts.filter(c=>c.recovery_candidate||c.recovery_tracked);
 const tracked=concepts.filter(c=>c.recovery_tracked).length;
 const ready=concepts.filter(c=>c.eligible_for_initial_recovery).length;
 const needsPractice=concepts.filter(c=>c.recovery_candidate&&['practice_needed','new_practice_needed'].includes(c.eligibility_reason)).length;
 const recovered=concepts.filter(c=>c.recovery_tracked&&c.recovery_status==='verified').length;
 const days=Array.isArray(requirements.revision_days)&&requirements.revision_days.length?requirements.revision_days:[1,3,7,15];
 const modeLabel=raw=>raw==='revision'?t('दोहराव','Revision'):t('Recovery सत्यापन','Recovery verification');
 const statusLabel=c=>{
  const labels={ready:t('सत्यापन के लिए तैयार','Ready to verify'),provisional:t('पहला सत्यापन पूरा','Initial verification passed'),verified:t('रिकवरी सत्यापित','Recovery verified'),needs_practice:t('और अभ्यास चाहिए','More practice needed'),reassessment_required:t('दोबारा आकलन ज़रूरी','Reassessment required'),not_ready:t('अभी शुरू नहीं','Not started')};
  return labels[c.recovery_status]||t('स्थिति अपडेट','Status update');
 };
 const reasonLabel=c=>{
  const labels={
   not_eligible:t('पर्याप्त सत्यापित कमजोरी प्रमाण चाहिए।','Sufficient verified weakness evidence is required.'),
   reassessment_required:t('आधिकारिक प्रमाण बदला है; फिर से अभ्यास और आकलन करें।','Official evidence changed; practise and reassess.'),
   verified:t('इस टॉपिक की रिकवरी सत्यापित हो चुकी है।','Recovery for this concept is verified.'),
   revision_schedule:t('अब निर्धारित revision चरण पूरे करें।','Continue with the scheduled revision stages.'),
   verification_in_progress:t('सत्यापन session चल रहा है।','A verification session is in progress.'),
   new_practice_needed:`${t('नए सही अभ्यास उत्तर पूरे करें','Complete new correct practice answers')} (${Number(c.practice_remaining||requirements.practice_correct||0)})`,
   practice_needed:`${t('अभी और सही अभ्यास उत्तर चाहिए','More correct practice answers needed')} (${Number(c.practice_remaining||0)}/${Number(requirements.practice_correct||0)})`,
   delay_pending:t('अभ्यास पूरा है; verification से पहले तय समय पूरा होने दें।','Practice is complete; wait for the configured delay before verification.'),
   ready:t('Verification शुरू की जा सकती है।','Verification can start now.')
  };
  return labels[c.eligibility_reason]||t('Recovery की शर्तें पूरी होने पर यहाँ स्थिति अपडेट होगी।','Status updates when recovery requirements are met.');
 };
 const conceptRows=candidates.map(c=>{
  const readyNow=!!c.eligible_for_initial_recovery;
  const when=c.eligibility_reason==='delay_pending'&&c.earliest_initial_verification?`<small>${t('उपलब्ध होगा','Available after')}: ${fmtDate(c.earliest_initial_verification)}</small>`:'';
  const action=readyNow&&!activeId?btn(t('Recovery सत्यापन शुरू करें','Start recovery verification'),'start-recovery',c.concept_id,'primary small'):
   activeId?`<small>${t('पहले active session resume करें।','Resume the active session before starting another.')}</small>`:'';
  return `<article class="vx-recovery-item"><div><strong>${s(label(c,ctx.lang))}</strong><small>${s(statusLabel(c))} · ${t('सही अभ्यास','Correct practice')}: ${Number(c.practice_correct_unique||0)}/${Number(requirements.practice_correct||0)}</small><small>${s(reasonLabel(c))}</small>${when}</div>${action}</article>`;
 }).join('');
 const resume=activeId?`<section class="panel vx-recovery-active"><h2>${t('सक्रिय session','Active session')}</h2><p>${modeLabel(active.mode)} · ${t('प्रश्न','Question')} ${Number(active.last_position||1)} ${t('में से','of')} ${Number(active.question_count||0)}</p>${btn(t('Session resume करें','Resume session'),'play-recovery',activeId,'primary')}</section>`:'';
 const dueItems=dueRows.map(c=>`<article class="vx-recovery-item"><div><strong>${s(label(c,ctx.lang))}</strong><small>${t('दिन','Day')} ${Number(c.day_offset)} · ${fmtDate(c.due_at)}</small></div>${activeId?`<small>${t('पहले active session resume करें।','Resume the active session first.')}</small>`:btn(t('Revision शुरू करें','Start revision'),'start-revision',`${c.concept_id}:${c.mode||'revision'}`,'primary small')}</article>`).join('');
 const content=head(t('Recovery Verification','Recovery Verification'),t('सत्यापित कमजोरी के बाद recovery और scheduled revision पूरा करें।','Verify recovery after practising a verified weak concept, then complete scheduled revisions.'))+resume+
  `<div class="revision-pills">${days.map(day=>`<span>${t('दिन','Day')} ${Number(day)}</span>`).join('')}</div>`+
  `<div class="grid cols3">${metric(t('Tracked concepts','Tracked concepts'),tracked,'◎')}${metric(t('सत्यापन के लिए तैयार','Ready to verify'),ready,'✓')}${metric(t('अभ्यास बाकी','Need practice'),needsPractice,'↻')}</div>`+
  `<div class="grid cols2 section">${panel(conceptRows||empty(t('अभी कोई verified recovery candidate नहीं है।','No verified recovery candidates are available yet.')) ,t('Concept recovery','Concept recovery'))}${panel(dueItems||empty(t('अभी कोई revision due नहीं है।','No revision is due right now.')),t('Due revisions','Due revisions'))}</div>`+
  `<div class="section">${panel(`<p>${t('हर योग्य टॉपिक के लिए','For each eligible concept')}: ${Number(requirements.practice_correct||0)} ${t('अलग सही अभ्यास उत्तर और','distinct correct practice answers and')} ${Number(requirements.delay_hours||0)} ${t('घंटे का wait लागू है।','hours of waiting are required.')}</p><p>${t('सत्यापित रिकवरी','Verified recoveries')}: ${recovered}</p>${btn(t('Scheduled Revision खोलें','Open scheduled revision'),'go','revision')}` ,t('Recovery rules','Recovery rules'))}</div>`;
 frame(content,t('Recovery','Recovery'));
}
async function revision(){
 const guard=examGuard();if(guard){frame(guard,'Revision');return;}
 const [data,active]=await Promise.all([get(epath('revision/due')),get(epath('recovery/active'))]);
 const due=data.due||[],scheduled=data.scheduled||due,summary=data.revision_summary||{},tracked=Number(data.tracked_concepts||0),activeId=Number(active?.id||0),requirements=data.requirements||{};
 const days=Array.isArray(requirements.revision_days)&&requirements.revision_days.length?requirements.revision_days:[1,3,7,15];
 const dueNow=scheduled.filter(x=>x.due_now!==false),upcoming=scheduled.filter(x=>x.due_now===false);
 const counts=days.map(day=>({day,due:dueNow.filter(x=>Number(x.day_offset)===Number(day)).length,next:upcoming.filter(x=>Number(x.day_offset)===Number(day)).length}));
 const schedule=`<div class="vx-revision-path" aria-label="${t('दोहराव चक्र','Revision cycle')}">${counts.map(x=>`<div class="vx-revision-stage"><span>${t('दिन','Day')} ${Number(x.day)}</span><b>${x.due+x.next}</b><small>${x.due} ${t('बाकी','due')} · ${x.next} ${t('आगे','upcoming')}</small></div>`).join('')}</div>`;
 const rows=scheduled.map(c=>{const isDue=c.due_now!==false;return `<article class="vx-revision-item"><span class="vx-revision-icon">${vxIcon('revise')}</span><div><strong>${s(label(c,ctx.lang))}</strong><small>${t('दिन','Day')} ${s(c.day_offset)} · ${fmtDate(c.due_at)}</small><small>${isDue?t('अभी due','Due now'):t('आगे निर्धारित','Upcoming')}</small></div>${activeId?`<small>${t('पहले active session resume करें।','Resume the active session first.')}</small>`:isDue?btn(t('Revision शुरू करें','Start revision'),'start-revision',`${c.concept_id}:${c.mode||'revision'}`,'primary small'):`<small>${t('निर्धारित तारीख पर खुलेगा।','Available on the scheduled date.')}</small>`}</article>`;}).join('');
 const resume=activeId?panel(`<p>${active.mode==='revision'?t('दोहराव','Revision'):t('Recovery सत्यापन','Recovery verification')} · ${t('प्रश्न','Question')} ${Number(active.last_position||1)} ${t('में से','of')} ${Number(active.question_count||0)}</p>${btn(t('Session resume करें','Resume session'),'play-recovery',activeId,'primary')}`,t('सक्रिय recovery session','Active recovery session')):'';
 frame(head(t('स्मार्ट रिवीज़न','Smart Revision'),t('अभी due और अगला निर्धारित revision stage देखें।','See revisions due now and the next scheduled stage.'))+schedule+`<div class="grid cols3">${metric(t('अभी due','Due now'),dueNow.length,'calendar')}${metric(t('आगे निर्धारित','Upcoming'),upcoming.length,'target')}${metric(t('पूरे revision stages','Stages completed'),Number(summary.completed_stages||0),'check')}</div><p class="muted">${t('Tracked concepts','Tracked concepts')}: ${tracked}</p>${resume}<div class="section">${panel(rows||empty(t('अभी कोई बाकी या आगामी revision stage नहीं है।','There are no due or upcoming revision stages.')),t('Due और upcoming revisions','Due and upcoming revisions'))}</div><div class="section row">${btn(t('Recovery Verification','Recovery verification'),'go','recovery')}${btn(t('Weakness Dashboard','Weakness dashboard'),'go','weakness')}</div>`,t('स्मार्ट रिवीज़न','Smart Revision'));
}
async function startRecovery(concept,mode){try{const data=await post(epath('recovery/sessions'),{concept_id:Number(concept),mode});const id=data.session?.id;if(!id)throw new Error('Server did not return a recovery session.');navigate(`play/recovery/${id}`);}catch(err){const code=err.payload?.error;const message=({RECOVERY_ACTIVE_SESSION_EXISTS:t('एक session पहले से चल रहा है; उसे resume करें।','An active session already exists. Resume it first.'),RECOVERY_NEEDS_PRACTICE_EVIDENCE:t('Recovery से पहले ज़रूरी सही अभ्यास उत्तर पूरे करें।','Complete the required correct practice answers before recovery.'),RECOVERY_NEW_PRACTICE_REQUIRED:t('पिछले verification के बाद नए सही अभ्यास उत्तर पूरे करें।','Complete new correct practice answers after the previous verification.'),RECOVERY_DELAY_NOT_ELAPSED:t('अंतिम सही उत्तर के बाद तय समय पूरा होने पर verification खुलेगा।','Verification opens after the configured wait following the latest correct answer.'),REVISION_NOT_DUE:t('यह revision अभी due नहीं है; schedule refresh करें।','This revision is not due yet. Refresh the schedule.'),RECOVERY_STATUS_NOT_ELIGIBLE:t('यह concept अभी recovery के लिए eligible नहीं है।','This concept is not eligible for recovery yet.')})[code];if(message){notify(message,true);navigate(mode==='revision'?'revision':'recovery');await (mode==='revision'?revision():recovery());return;}throw err;}}
async function resultsPage(p=1,filter='all'){
 filter=['all','in_progress','completed'].includes(filter)?filter:'all';
 if(Number(p)===1||ctx.historyFilter!==filter)ctx.historyRows=[];
 ctx.historyFilter=filter;
 const query=`/attempts?page=${Math.max(1,Number(p)||1)}&per_page=20${filter==='all'?'':`&status=${filter}`}${ctx.exam?`&exam_id=${Number(ctx.exam.id)}`:''}`;
 const page=unwrapPage(await get(query));ctx.historyRows=ctx.historyRows.concat(page.items);const rows=ctx.historyRows;
 const done=rows.filter(x=>x.result_status==='released').map(x=>x.result_summary||{});
 const history=done.filter(x=>x.accuracy_pct!=null&&Number(x.accuracy_pct)>=0&&Number(x.accuracy_pct)<=100).slice(0,9).reverse();
 const trend=history.length?`<div class="history-trend"><h2>${t('सटीकता में प्रगति','Accuracy Progress')}</h2><div class="trend-bars" role="img" aria-label="${t('प्रकाशित टेस्टों में सत्यापित सटीकता','Verified accuracy across released tests')}">${history.map(x=>`<div class="trend-bar" style="--trend:${Number(x.accuracy_pct)}%" title="${s(mockAttemptLabel(x))}: ${s(percent(x.accuracy_pct))}"><span></span><small>#${Number(x.mock_attempt_number||1)}</small></div>`).join('')}</div></div>`:'';
 const summary=`<div class="grid cols3 vx-history-summary">${metric(t('कुल प्रयास','Total attempts'),page.total,'tests')}${metric(t('लोड किए परिणाम','Released results loaded'),done.length,'check')}${metric(t('नवीनतम सटीकता','Latest accuracy'),history.length?percent(history.at(-1).accuracy_pct):'—','chart')}</div>`;
 const items=rows.map(x=>{
  const status=String(x.status||'');const resumable=status==='active'||status==='paused';const result=x.result_summary||{};
  const stateLabel=resumable?(status==='paused'?t('रुका हुआ','Paused'):t('जारी','In progress')):t('पूरा हुआ','Completed');
  const kind=x.test_type==='live'?t('लाइव टेस्ट','Live Test'):t('मॉक टेस्ट','Mock Test');
  const outcome=x.result_status==='released'?`${t('अंक','Score')}: ${s(printable(result.score))} / ${s(printable(result.maximum_score))} · ${t('सटीकता','Accuracy')}: ${s(percent(result.accuracy_pct))}`:resumable?t('जवाब सुरक्षित हैं; आप टेस्ट फिर शुरू कर सकते हैं।','Your answers are saved; you can resume this test.'):x.result_status==='pending_release'?t('परिणाम जारी होने की प्रतीक्षा है।','Waiting for the result to be released.'):t('परिणाम तैयार हो रहा है।','The result is being prepared.');
  const action=resumable?btn(t('टेस्ट फिर शुरू करें','Resume Test'),'play-mock',x.attempt_id,'primary small'):x.result_status==='released'?btn(t('परिणाम देखें','View Result'),'result-mock',x.attempt_id,'primary small'):'';
  return `<article class="vx-history-card"><span class="vx-history-icon">${vxIcon('tests')}</span><div><strong>${s(mockAttemptLabel(x))}</strong><p>${kind} · <span class="tag">${stateLabel}</span></p><p>${outcome}</p><small>${x.started_at?s(fmtDate(x.started_at)):''}</small></div>${action}</article>`;
 }).join('');
 const filters=[['all','सभी','All'],['in_progress','जारी','In progress'],['completed','पूरे हुए','Completed']].map(([value,hi,en])=>btn(t(hi,en),'history-filter',value,filter===value?'primary small':'soft small')).join('');
 const more=Number(page.current_page||p)<Number(page.last_page||1)?btn(t('और प्रयास देखें','More attempts'),'history-more',`${Number(page.current_page||p)+1}:${filter}`,'primary'):'';
 frame(head(t('टेस्ट इतिहास','Test History'),t('अपना टेस्ट फिर शुरू करें या जारी परिणाम देखें।','Resume an attempt or open a released result.'))+`<div class="row section vx-history-filters">${filters}${btn(t('इतिहास refresh करें','Refresh history'),'refresh')}</div>`+summary+trend+panel(items||empty(t('इस filter में कोई टेस्ट प्रयास नहीं है।','No test attempts found for this filter.')))+more,'Results');
}
// The Part 10/11 backend exposes review by POSITION only; never use an array index as a question ID.
async function resultDetails(type,id,view='overview'){
 let data;try{data=await get(type==='mock'&&view==='detail'?`/attempts/${segment(id)}/result/details`:type==='mock'?`/attempts/${segment(id)}/result`:`/student/${type==='practice'?'practice':'recovery'}/sessions/${segment(id)}/result`);}
 catch(err){if(err.status===403&&err.code==='PREMIUM_REQUIRED_FOR_DETAILED_RESULT'){frame(head(t('विस्तृत परिणाम','Detailed Result'))+panel(`<div class="stack"><h2>${t('Active Premium आवश्यक है','Active Premium required')}</h2><p>${t('विस्तृत अंक और प्रश्न विश्लेषण देखने के लिए Premium सक्रिय करें।','Activate Premium to unlock detailed scores and question analysis.')}</p>${btn(t('Premium सक्रिय करें','Activate Premium'),'go','plans','primary')}</div>`,'Premium analysis'),'Detailed Result');return;}
  if(err.status===423||err.status===425){frame(head(t('परिणाम जारी होना बाकी है','Result Pending Release'),t('आधिकारिक परिणाम जारी होने के बाद यहाँ दिखेगा।','The official result will appear here after release.'))+panel(`<p>${s(err.message)}</p>${btn(t('फिर देखें','Try again'),'refresh')}`),'Result');return;}throw err;}
 const result=data.summary||data.result||data,breakdown=data.breakdown||{};
 let previousAttempt=null;
 if(view==='detail'&&type==='mock'&&Number(result.mock_test_id)>0){try{const progress=await get(`/student/analytics/progress${result.exam_id?`?exam_id=${Number(result.exam_id)}`:''}`);previousAttempt=(progress.progress||[]).filter(x=>Number(x.mock_test_id)===Number(result.mock_test_id)&&Number(x.attempt_id)<Number(id)).sort((a,b)=>Number(b.attempt_id)-Number(a.attempt_id))[0]||null;}catch{}}
 const total=Number(result.question_count||result.score?.question_count||0),correct=Number(result.correct||result.counts?.correct||result.score?.correct||0);
 const wrong=Number(result.wrong||result.counts?.wrong||result.score?.wrong||0),attempted=Number(result.attempted??correct+wrong);
 const accuracy=result.accuracy_pct!=null&&Number.isFinite(Number(result.accuracy_pct))?Number(result.accuracy_pct):result.accuracy_bps!=null?Number(result.accuracy_bps)/100:result.score?.accuracy_bps!=null?Number(result.score.accuracy_bps)/100:null;
 const scoreLabel=typeof result.score==='object'?'Verified evaluation':`${printable(result.score??'—')}${result.maximum_score!=null?'/'+printable(result.maximum_score):''}`;
 const hero=accuracy!=null&&Number.isFinite(accuracy)?`<div class="result-hero"><div class="result-ring" style="--ring-val:${Math.max(0,Math.min(100,accuracy))}%"><span>${s(accuracy.toFixed(1))}%</span></div><div><h2>${t('Attempted accuracy','Attempted accuracy')}</h2><p>${s(scoreLabel)}</p><small>${t('Attempted प्रश्नों में सही उत्तर','Correct answers among attempted questions')}: ${correct}/${attempted}</small><br><small>${t('पूरे पेपर में सही','Correct across the full paper')}: ${total?((correct*100/total).toFixed(1)+'%'):'—'} (${correct}/${total||'—'})</small></div></div>`:'';
 const countLabels={Attempted:['हल किए','Attempted'],Correct:['सही','Correct'],Wrong:['गलत','Wrong'],Unattempted:['नहीं किए','Unattempted']};
 const countCards=[['Attempted',attempted],['Correct',correct],['Wrong',wrong],['Unattempted',Number(result.explicit_skip||result.counts?.explicit_skip||result.score?.explicit_skip||0)+Number(result.visited_blank||result.counts?.visited_blank||result.score?.blank||0)+Number(result.not_visited||result.counts?.not_visited||result.score?.not_visited||0)]];
 const categoryNames={correct:['सही उत्तर','Correct answers'],wrong:['गलत उत्तर','Wrong answers'],explicit_skip:['जानबूझकर छोड़े','Explicit skip'],visited_blank:['देखे, उत्तर नहीं दिया','Visited blank'],not_visited:['नहीं देखे','Not visited']};
 const breakdownRows=(rows)=>rows.length?rows.map(x=>{const graded=Number(x.correct||0)+Number(x.wrong||0),pct=graded?Number(x.correct||0)*100/graded:null;return `<article class="vx-score-row"><div class="row between"><strong>${s(label(x,ctx.lang))}</strong><b>${s(printable(x.score_milli!=null?(Number(x.score_milli)/1000).toFixed(3):x.score??'—'))}</b></div><span>${t('सही','Correct')} ${Number(x.correct||0)} · ${t('गलत','Wrong')} ${Number(x.wrong||0)} · ${t('छोड़े','Skipped')} ${Number(x.explicit_skip||0)+Number(x.visited_blank||0)+Number(x.not_visited||0)} / ${Number(x.questions||0)}</span><div class="vx-bar"><i style="width:${pct??0}%"></i></div><small>${pct==null?t('ग्रेडेड उत्तर नहीं','No graded answers'):`${pct.toFixed(1)}% ${t('प्रयास किए सवालों में सही','accuracy among attempted questions')}`}</small></article>`;}).join(''):empty(t('अभी कोई प्रकाशित रिकॉर्ड नहीं।','No published records yet.'));
 const resultTitle=type==='mock'?mockAttemptLabel(result):t('सत्यापित परिणाम','Verified Result');
 if(view==='detail'){
   const scoreRows=Object.entries(data.score_breakdown||{}).map(([key,row])=>`<div class="row between"><span>${t(categoryNames[key]?.[0]||key,categoryNames[key]?.[1]||key)} · ${Number(row.question_count||0)}</span><strong>${s(row.score||'0.000')}</strong></div>`).join('');
   const groups=type==='mock'?[['subjects',t('विषयवार प्रदर्शन','Subject performance')],['topics',t('टॉपिकवार प्रदर्शन','Topic performance')],['concepts',t('कॉन्सेप्टवार प्रदर्शन','Concept performance')],['difficulty',t('कठिनाई के अनुसार','By difficulty')]]:[];
   const previousScore=previousAttempt?Number(previousAttempt.score):NaN,currentScore=Number(result.score);
   const comparison=previousAttempt?panel(`<div class="stack"><h2>${t('पिछले समान Mock से तुलना','Compared with previous attempt of this mock')}</h2><p>${t('पिछला अंक','Previous score')}: ${s(printable(previousAttempt.score))} · ${t('पिछली accuracy','Previous accuracy')}: ${s(percent(previousAttempt.accuracy_pct))}</p><p>${t('अंक में बदलाव','Score change')}: ${Number.isFinite(previousScore)&&Number.isFinite(currentScore)?`${currentScore-previousScore>=0?'+':''}${(currentScore-previousScore).toFixed(3)}`:'—'}</p></div>`,'Attempt comparison'):'';
   const details=`${type==='mock'?panel(`<div class="stack"><h2>${t('अंकों का विवरण','Score breakdown')}</h2>${scoreRows||empty(t('स्कोर योगदान उपलब्ध नहीं।','Score contributions unavailable.'))}<hr><strong>${t('अंतिम अंक','Final score')}: ${s(printable(result.score))} / ${s(printable(result.maximum_score))}</strong></div>`,'Score breakdown'):panel(`<div class="stack"><h2>${t('सत्र का परिणाम','Session outcome')}</h2><p>${t('सत्यापित सही उत्तर','Verified correct')}: ${correct} · ${t('गलत उत्तर','Wrong')}: ${wrong}</p>${result.recovery_status?`<p>${t('रिकवरी स्थिति','Recovery state')}: ${s(result.recovery_status)}</p>`:''}</div>`,'Session outcome')}${comparison}${groups.length?`<div class="vx-breakdown-grid">${groups.map(([key,title])=>`<section class="panel"><h2>${title}</h2>${breakdownRows(Array.isArray(breakdown[key])?breakdown[key]:[])}</section>`).join('')}</div>`:''}`;
   frame(head(resultTitle,t('विषय, टॉपिक और अंक का विस्तृत विश्लेषण','Detailed score, subject and topic analysis'))+hero+`<div class="grid cols4">${countCards.map(([k,v])=>metric(t(...countLabels[k]),v)).join('')}</div>${details}<div class="section row">${btn(t('उत्तर समीक्षा','Answer review'),'review',`${type}:${id}`,'primary')}${btn(t('परिणाम पर वापस','Back to result'),'result-view',`${type}:${id}`)}${type==='mock'&&result.test_type==='live'?btn(t('लीडरबोर्ड','Leaderboard'),'leaderboard',id):''}</div>`,'Detailed Result');return;
 }
 const subjects=Array.isArray(breakdown.subjects)?breakdown.subjects:[];
 const concepts=Array.isArray(breakdown.concepts)?breakdown.concepts:[];
 const enough=concepts.filter(x=>Number(x.correct||0)+Number(x.wrong||0)>=5).sort((a,b)=>Number(a.correct||0)/(Number(a.correct||0)+Number(a.wrong||0))-Number(b.correct||0)/(Number(b.correct||0)+Number(b.wrong||0))).slice(0,3);
 const weak=enough.length?panel(`<div class="stack"><h2>${t('अभ्यास के लिए प्राथमिक टॉपिक','Topics to practise next')}</h2>${enough.map(x=>listRow(label(x,ctx.lang),`${Number(x.correct||0)} सही · ${Number(x.wrong||0)} गलत · ${Number(x.accuracy_pct??(100*x.correct/(x.correct+x.wrong))).toFixed(1)}%`,btn(t('इस टॉपिक का अभ्यास','Practise topic'),'practice-concept',`${Number(x.id)}:weakness`,'primary small'))).join('')}</div>`,'Focus Topics'):'';
 const weakest=subjects.filter(x=>Number(x.correct||0)+Number(x.wrong||0)>=5).sort((a,b)=>Number(a.correct||0)/(Number(a.correct||0)+Number(a.wrong||0))-Number(b.correct||0)/(Number(b.correct||0)+Number(b.wrong||0)))[0];
 const unattempted=countCards[3][1];
 const insightRows=[wrong?`${wrong} ${t('प्रश्न गलत हुए; उनके समाधान देखें।','questions were wrong; review their solutions.')}`:t('इस प्रयास में कोई गलत उत्तर नहीं था।','There were no wrong answers in this attempt.'),
   unattempted>0?`${unattempted} ${t('प्रश्नों के उत्तर नहीं दिए गए।','questions were unattempted.')}`:null,
   weakest?`${label(weakest,ctx.lang)} · ${t('प्रयास किए प्रश्नों में सबसे कम सटीकता','lowest attempted accuracy')}: ${(100*Number(weakest.correct||0)/(Number(weakest.correct||0)+Number(weakest.wrong||0))).toFixed(1)}%`:null].filter(Boolean);
 const insights=panel(`<div class="stack"><h2>${t('परिणाम से मिली जानकारी','Result insights')}</h2>${insightRows.map(x=>`<p>${s(x)}</p>`).join('')}</div>`,'Result insights');
 const subjectPreview=subjects.length?`<section class="panel"><div class="row between"><h2>${t('विषयवार प्रदर्शन','Subject performance')}</h2>${btn(t('सभी विवरण','View all details'),'result-detail',`${type}:${id}`)}</div>${breakdownRows(subjects.slice(0,5))}</section>`:'';
 const detailLabel=data.details_locked?t('Active Premium से विस्तृत परिणाम खोलें','Unlock detailed results with Active Premium'):t('विस्तृत परिणाम','Detailed result');
 const action=`<div class="section row">${btn(detailLabel,'result-detail',`${type}:${id}`,'primary')}${btn(t('उत्तर समीक्षा','Answer review'),'review',`${type}:${id}`)}${type==='mock'&&result.test_type==='live'?btn(t('लीडरबोर्ड','Leaderboard'),'leaderboard',id):''}${btn(t('सभी परिणाम','All results'),'go','results')}</div>`;
 frame(head(resultTitle,`Session #${id} · ${type}`)+hero+`<div class="grid cols4">${countCards.map(([k,v])=>metric(t(...countLabels[k]),v)).join('')}${total?metric(t('प्रयास दर','Attempt rate'),`${(attempted*100/total).toFixed(1)}%`):''}</div>${subjectPreview}${weak||panel(t('अभी कमजोर टॉपिक तय करने के लिए पर्याप्त प्रश्नों का प्रमाण नहीं है।','There is not enough attempted evidence to identify weak topics yet.'),'Focus Topics')}${insights}${action}`,'Result Overview');
}
async function review(type,id,page=1,position=0,filter='all'){
 if(!['mock','practice','recovery'].includes(type))throw Error('Unsupported review type');
 page=Math.max(1,Math.floor(Number(page)||1));let data,rows=[],pages=1;
 if(type==='mock'){
  if(position>0){data=await get(`/attempts/${segment(id)}/review/${segment(position)}`);rows=Array.isArray(data.questions)?data.questions:[data.question||data];}
  else {data=await get(`/attempts/${segment(id)}/review?page=${page}&per_page=20${filter!=='all'?`&classification=${encodeURIComponent(filter)}`:''}`);rows=Array.isArray(data.questions)?data.questions:[];pages=Number(data.pagination?.last_page||1);}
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
 const statusLabels={correct:['सही','Correct'],wrong:['गलत','Wrong'],incorrect:['गलत','Wrong'],explicit_skip:['जानबूझकर छोड़ा','Explicitly skipped'],visited_blank:['देखा, उत्तर नहीं दिया','Viewed, left blank'],not_visited:['नहीं देखा','Not visited']};
 const activeFilter=limited?'wrong':filter;
 const filterNames=[['all','सभी','All'],['wrong','गलत','Wrong'],['correct','सही','Correct'],['explicit_skip','जानबूझकर छोड़े','Explicit skips'],['visited_blank','देखे, खाली छोड़े','Viewed blank'],['not_visited','नहीं देखे','Not visited']];
 const filters=type==='mock'?`<div class="row section vx-review-filters">${filterNames.filter(([key])=>!limited||key==='wrong').map(([key,hi,en])=>btn(t(hi,en)+(key!=='all'?` (${Number(data?.classification_counts?.[key]||0)})`:''),'review-filter',`${type}:${id}:${key}`,activeFilter===key?'primary small':'soft small')).join('')}</div>`:'';
 const cards=rows.map(r=>{
  const position=Number(r.position)||1;
  const answers=(r.options||[]).map(o=>{
   const correct=o.label===r.correct_label,wrong=o.label===r.selected_label&&!correct;
   return `<div class="vx-p-option ${correct?'vx-p-correct':wrong?'vx-p-wrong':''}"><b class="vx-p-letter">${s(o.label)}</b><span class="vx-p-opt-text">${bilingual(o,'text')}</span>${correct?'✓':wrong?'✕':''}
   ${Number(o.media_asset_id)>0?`<span data-review-media="${type}:${id}:${position}:${Number(o.media_asset_id)}"></span>`:''}</div>`;
  }).join('');
  for(const lang of ['hi','en'])if(r[`explanation_${lang}`])ctx.reviewTexts.set(`${type}:${id}:${position}:${lang}`,r[`explanation_${lang}`]);
  const explain=['hi','en'].filter(lang=>r[`explanation_${lang}`]).map(lang=>btn(
   lang==='hi'?t('हिंदी में समाधान देखें','View Hindi Explanation'):t('अंग्रेज़ी में समाधान देखें','View English Explanation'),
   'review-explain',`${type}:${id}:${position}:${lang}`,'soft')).join('');
  const report=type==='mock'?`<details class="vx-p-report"><summary>⚑ ${t('प्रश्न की शिकायत','Report Question')}</summary><label>${t('कारण','Reason')}<select data-report-reason="${position}"><option value="wrong_answer">${t('गलत उत्तर','Wrong answer')}</option><option value="explanation">${t('व्याख्या','Explanation')}</option><option value="translation">${t('अनुवाद','Translation')}</option><option value="typo">${t('टाइप की गलती','Typo')}</option><option value="image">${t('चित्र / डायग्राम','Image / Diagram')}</option><option value="other">${t('अन्य','Other')}</option></select></label><textarea data-report-text="${position}" maxlength="2000" rows="2" placeholder="${t('वैकल्पिक जानकारी','Optional details')}"></textarea>${btn(t('शिकायत भेजें','Submit Question Report'),'review-report',`${type}:${id}:${position}`,'primary')}</details>`:'';
  const status=statusLabels[r.classification]||['स्थिति उपलब्ध नहीं','Status unavailable'];
  return `<article class="panel vx-p-review-card"><div class="row between"><strong>${t('प्रश्न','Question')} ${position}</strong><span class="tag">${t(...status)}</span></div><div class="row between"><small>${t('प्राप्त अंक','Marks awarded')}: <b>${s(r.score??'0.000')}</b></small><small>${t('आपका उत्तर','Your answer')}: ${s(r.selected_label||t('उत्तर नहीं दिया','Not answered'))} · ${t('सही उत्तर','Correct answer')}: ${s(r.correct_label||'—')}</small></div><div class="vx-p-stem">${bilingual(r,'stem')}</div><div class="vx-p-review-media">${(r.media||[]).filter(m=>Number(m.media_asset_id)>0).map(m=>`<span data-review-media="${type}:${id}:${position}:${Number(m.media_asset_id)}"></span>`).join('')}</div><div class="vx-p-options">${answers}</div><div class="vx-p-explain-actions">${explain}</div><div class="vx-p-review-explanation" id="vx-review-explanation-${position}" hidden><div class="vx-p-ring"></div><p class="vx-p-typed"></p></div>${report}</article>`;
 }).join('');
 const premiumNote=limited?panel(`<div class="stack"><b>${t('Active Premium से विस्तृत परिणाम और पूरा प्रश्न विश्लेषण खोलें।','Activate Premium for detailed results and full question analysis.')}</b>${btn(t('Premium सक्रिय करें','Activate Premium'),'go','plans','primary')}</div>`,'Premium review'):'';
 frame(head(t('उत्तर समीक्षा','Answer Review'),limited?t('Free में अधिकतम गलत प्रश्नों की सीमित समीक्षा','Limited wrong question review on Free'):t('उत्तर स्थिति के अनुसार सवाल छाँटें','Filter questions by answer status'))+filters+premiumNote+cards+`<div class="row section">${position>0?'':page>1?btn(t('पिछला पेज','Previous page'),'review-page',`${type}:${id}:${page-1}:${activeFilter}`):''}${position>0?'':page<pages?btn(t('अगला पेज','Next page'),'review-page',`${type}:${id}:${page+1}:${activeFilter}`):''}${btn(t('परिणाम पर वापस','Back to Result'),'go',`result/${type}/${id}`)}</div>`,'Answer Review');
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
 let data;try{data=await get(`/attempts/${segment(id)}/leaderboard?page=${Number(page)}`);}
 catch(err){
  const states={RESULT_NOT_RELEASED:'result_pending',LEADERBOARD_NOT_PUBLISHED:'not_published',LEADERBOARD_REPUBLISH_REQUIRED:'republish_required',LEADERBOARD_PARTICIPANT_ONLY:'not_eligible',LEADERBOARD_LIVE_ONLY:'not_live'};
  const state=states[err.payload?.error];if(!state)throw err;
  const messages={result_pending:['परिणाम जारी होने के बाद लीडरबोर्ड खुलेगा।','Leaderboard opens after your result is released.'],not_published:['लीडरबोर्ड अभी प्रकाशित नहीं हुआ है।','The leaderboard has not been published yet.'],republish_required:['रैंकिंग अपडेट हो रही है। थोड़ी देर बाद फिर देखें।','Rankings are being updated. Please check again shortly.'],not_eligible:['यह प्रयास प्रकाशित लीडरबोर्ड में शामिल नहीं है।','This attempt is not included in the published leaderboard.'],not_live:['लीडरबोर्ड केवल Live Test के लिए उपलब्ध है।','Leaderboard is available only for Live Tests.']};
  const [hi,en]=messages[state];frame(head(t('लाइव टेस्ट लीडरबोर्ड','Live Test Leaderboard'))+panel(`<p>${t(hi,en)}</p>${btn(t('फिर देखें','Try again'),'refresh')}`),'Leaderboard');return;
 }
 const pg=unwrapPage(data.entries||data);const pageRows=pg.items;
 if(Number(page)===1||ctx.leaderboardAttempt!==String(id)){ctx.leaderboardAttempt=String(id);ctx.leaderboardRows=[];}
 ctx.leaderboardRows=ctx.leaderboardRows.concat(pageRows);const rows=ctx.leaderboardRows;
 const top=rows.filter(x=>Number(x.rank)>=1&&Number(x.rank)<=3).sort((a,b)=>Number(a.rank)-Number(b.rank));
 const podium=top.length?`<section class="vx-leader-podium" aria-label="${t('प्रकाशित शीर्ष तीन रैंक','Top three published ranks')}">${[2,1,3].map(rank=>{const x=top.find(row=>Number(row.rank)===rank);if(!x)return `<div class="vx-podium-slot empty"><span>${rank}</span></div>`;return `<div class="vx-podium-slot rank-${rank}"><span class="vx-podium-medal">${['🥇','🥈','🥉'][rank-1]}</span><div class="vx-podium-avatar">${vxIcon('profile')}</div><strong>${s(x.student_label||t('प्रतिभागी','Participant'))}</strong><span>#${rank} · ${s(printable(x.score))} ${t('अंक','pts')}</span></div>`;}).join('')}</section>`:'';
 const banner=data.your_rank!=null?`<div class="vx-your-rank">${vxIcon('trophy')} ${t('आपकी रैंक','Your rank')}: <strong>#${s(data.your_rank)}</strong>${data.your_percentile_pct==null?'':` · ${t('प्रतिशतक','Percentile')}: ${s(percent(data.your_percentile_pct))}`}</div>`:'';
 const ranking=rows.map(x=>`<div class="vx-leader-row ${x.is_you?'is-you':''}"><b>#${s(x.rank)}</b><span class="vx-leader-avatar">${vxIcon('profile')}</span><div><strong>${s(x.student_label||t('प्रतिभागी','Participant'))}</strong>${x.is_you?`<small>${t('आप','You')}</small>`:''}</div><span class="vx-leader-score">${s(printable(x.score))}</span></div>`).join('');
 const more=Number(pg.current_page||page)<Number(pg.last_page||1)?btn(t('और रैंकिंग देखें','More rankings'),'leaderboard-more',`${id}:${Number(pg.current_page||page)+1}`,'primary'):'';
 frame(head(t('लाइव टेस्ट लीडरबोर्ड','Live Test Leaderboard'),t('केवल प्रकाशित ranking दिखाई जाएगी।','Only published rankings are shown.'))+banner+podium+panel(ranking||empty(t('लीडरबोर्ड अभी प्रकाशित नहीं हुई है।','The leaderboard has not been published yet.')),t('सत्यापित रैंकिंग','Verified rankings'))+more,'Leaderboard');
}
async function analytics(){
 const progress=await get(`/student/analytics/progress${ctx.exam?`?exam_id=${Number(ctx.exam.id)}`:''}`);
 const items=Array.isArray(progress.progress)?progress.progress:[],bars=items.slice(-12);
 const graphic=bars.length?`<div class="chart-bars" role="img" aria-label="${t('जारी किए गए टेस्टों में सटीकता का रुझान','Accuracy trend across released tests')}">${bars.map(x=>`<div title="${s(mockAttemptLabel(x,ctx.lang))} · ${t('सटीकता','Accuracy')} ${s(percent(x.accuracy_pct))} · ${t('तारीख','Date')} ${s(fmtDate(x.finalized_at))}" style="height:${Math.max(0,Math.min(100,Number(x.accuracy_pct)||0))}%"></div>`).join('')}</div><div class="chart-label">${bars.map(x=>`<span title="${s(fmtDate(x.finalized_at))}">${s(mockAttemptLabel(x,ctx.lang))}</span>`).join('')}</div>`:empty(t('अभी कोई जारी किया हुआ परिणाम उपलब्ध नहीं है।','No released results are available yet.'));
 const records=data=>Array.isArray(data?.records)?data.records:[];
 const breakdown=data=>records(data).length?records(data).slice().sort((a,b)=>(Number(a.accuracy_pct??101)-Number(b.accuracy_pct??101))).slice(0,30).map(x=>listRow((x.name_hi||x.name_en)?label(x,ctx.lang):`${t('विषय','Section')} #${s(x.dimension_id||'—')}`,`${t('सटीकता','Accuracy')}: ${x.accuracy_pct==null?'—':s(percent(x.accuracy_pct))} · ${t('सही','Correct')} ${Number(x.correct||0)} · ${t('गलत','Wrong')} ${Number(x.wrong||0)} · ${t('प्रश्न','Questions')} ${Number(x.questions||0)}`)).join(''):empty(t('जारी परिणामों से अभी पर्याप्त विषयवार जानकारी उपलब्ध नहीं है।','There is not enough released evidence for this breakdown yet.'));
 const latest=items.at(-1),timing=progress.timing_precision==='not_available_until_verified_timing_evidence'?t('अभी उपलब्ध नहीं','Not available yet'):t('उपलब्ध','Available'),scope=ctx.exam?label(ctx.exam,ctx.lang):t('सभी परीक्षाएँ','All exams');
 frame(head(t('प्रदर्शन विश्लेषण','Performance Analytics'),t('जारी हुए परिणामों के रुझान देखें; यह परीक्षा सफलता का अनुमान नहीं है।','Review trends from released results; these are not predictions of exam success.'))+`<p class="muted">${t('परीक्षा दायरा','Exam scope')}: ${s(scope)}</p><div class="grid cols3">${metric(t('विश्लेषित परिणाम','Results analyzed'),progress.samples??items.length)}${metric(t('नवीनतम सटीकता','Latest accuracy'),latest?percent(latest.accuracy_pct):'—')}${metric(t('नवीनतम स्कोर','Latest score'),latest?printable(latest.score):'—')}</div><p class="muted">${t('समय-आधारित विश्लेषण','Timing analysis')}: ${timing}</p><div class="section">${panel(graphic,t('सटीकता का रुझान','Accuracy timeline'))}</div><div class="grid cols2 section">${panel(breakdown(progress.subjects),t('विषय विश्लेषण','Subject analysis'))}${panel(breakdown(progress.topics),t('टॉपिक विश्लेषण','Topic analysis'))}</div>`,'Analytics');
}
async function notifications(pageNo=1){
 const page=unwrapPage(await get(`/student/notifications?page=${Number(pageNo)}`));
 const classify=key=>{const v=String(key||'').toLowerCase();return /result|score|attempt/.test(v)?'result':/support|ticket/.test(v)?'support':/revision|recover|practice/.test(v)?'revision':'account';};
 const rows=page.items.map(x=>{const group=classify(x.event_key);const ico={result:'results',support:'help',revision:'revise',account:'alert'}[group];return `<article class="vx-notification ${x.read_at?'read':'unread'} type-${group}"><span class="vx-notice-icon">${vxIcon(ico)}</span><div><strong>${s(x.title)}</strong><p>${s(x.message||'')}</p><small>${fmtDate(x.created_at)}</small></div>${x.read_at?'':btn('पढ़ लिया','read-notification',x.id,'small')}</article>`;}).join('');
 const unread=page.items.filter(x=>!x.read_at).length;
 frame(head('Notifications',t('आपकी तैयारी और अकाउंट से जुड़ी सूचनाएँ','Your account notifications'))+`<div class="vx-notification-summary">${vxIcon('alert')} <strong>${unread}</strong> ${t('इस पेज पर नई सूचनाएँ','Unread on this page')}</div>`+panel(rows||empty('अभी कोई सूचना नहीं है।'))+pager(page,'notifications-page'),'Notifications');
}
async function profile(){
 const u=ctx.user||{};await loadAvatar();const exam=ctx.exam?label(ctx.exam,ctx.lang):t('परीक्षा नहीं चुनी गई','No exam selected');
 const [entitlementResult,historyResult]=await Promise.allSettled([get('/billing/entitlement'),get('/student/results?per_page=5')]);
 const entitlement=entitlementResult.status==='fulfilled'?entitlementResult.value:null;
 const history=historyResult.status==='fulfilled'?unwrapPage(historyResult.value):null;
 const results=history?.items||[],recent=results[0],recentLabel=recent?.status==='result_pending_release'?t('परिणाम जारी होना बाकी','Result pending release'):recent?(label(recent,ctx.lang)||t('नवीनतम परिणाम','Latest result')):'';
 const phoneVerified=Boolean(u.phone_verified_at),email=String(u.email||'');
 const emailStatus=u.email_verified_at?t('सत्यापित','Verified'):email?t('सत्यापित नहीं','Not verified'):u.pending_email?t('सत्यापन बाकी','Verification pending'):t('जोड़ा नहीं गया','Not added');
 const accountStatus=({active:t('सक्रिय','Active'),deletion_requested:t('खाता हटाने का अनुरोध','Deletion requested'),suspended:t('निलंबित','Suspended'),pending:t('लंबित','Pending')})[String(u.status||'').toLowerCase()]||t('स्थिति उपलब्ध नहीं','Status unavailable');
 const membership=entitlement?entitlement.premium?`<span class="tag green">${t('प्रीमियम सक्रिय','Premium active')}</span>${entitlement.expires_at?` <span>${t('समाप्ति','Expires')} ${s(fmtDate(entitlement.expires_at))}</span>`:''}`:`<span class="tag">${t('मुफ़्त प्लान','Free plan')}</span>`:`<span class="tag">${t('स्थिति उपलब्ध नहीं','Status unavailable')}</span>`;
 const headcard=`<section class="vx-profile-hero"><div class="vx-profile-avatar">${ctx.avatarUrl?`<img src="${s(ctx.avatarUrl)}" alt="">`:s((u.name||'S').trim().charAt(0).toUpperCase())}</div><div><span class="vx-profile-pill">${vxIcon(phoneVerified?'check':'profile')} ${phoneVerified?t('सत्यापित विद्यार्थी','Verified student'):t('विद्यार्थी खाता','Student account')}</span><h1>${s(u.name||t('विद्यार्थी','Student'))}</h1><p>${s(u.phone_e164||email||t('खाता जानकारी उपलब्ध नहीं','Account details unavailable'))}</p><span class="vx-profile-exam">${vxIcon('target')} ${s(exam)}</span></div></section>`;
 const fields=`<div class="grid cols2">${panel(`${listRow(t('मोबाइल नंबर','Mobile number'),u.phone_e164||t('उपलब्ध नहीं','Not available'))}${listRow(t('मोबाइल स्थिति','Mobile status'),phoneVerified?t('सत्यापित','Verified'):t('सत्यापित नहीं','Not verified'))}${listRow(t('ईमेल','Email'),email||t('जोड़ा नहीं गया','Not added'))}${listRow(t('ईमेल स्थिति','Email status'),emailStatus)}${u.pending_email?listRow(t('सत्यापन बाकी ईमेल','Pending email'),u.pending_email):''}`,t('व्यक्तिगत जानकारी','Personal Information'))}${panel(`${listRow(t('लक्ष्य परीक्षा','Target exam'),exam)}${listRow(t('पसंदीदा भाषा','Preferred language'),u.locale==='hi'?'हिंदी':'English')}${listRow(t('खाता स्थिति','Account status'),accountStatus)}${listRow(t('सदस्यता','Membership'),entitlement?(entitlement.premium?t('प्रीमियम सक्रिय','Premium active'):t('मुफ़्त प्लान','Free plan')):t('स्थिति उपलब्ध नहीं','Status unavailable'))}`,t('परीक्षा और खाता','Exam & Account'))}</div>`;
 const activity=`<div class="grid cols2 section">${panel(`${membership}${recent?`<p><strong>${s(recentLabel)}</strong></p><p class="muted">${s(fmtDate(recent.finalized_at))}</p>`:''}<p class="muted">${history?`${Number(history.total??results.length)} ${t('परिणाम','results')}`:t('टेस्ट गतिविधि उपलब्ध नहीं','Test activity unavailable')}</p>${btn(t('टेस्ट इतिहास','Test History'),'go','results')}`,t('सदस्यता','Membership'))}${panel(`${listRow(t('लक्ष्य परीक्षा','Target exam'),exam)}${btn(t('प्रोफ़ाइल संपादित करें','Edit Profile'),'go','edit-profile','primary')}`,t('प्रोफ़ाइल कार्रवाई','Profile actions'))}</div>`;
 const actions=`<section class="panel vx-profile-menu"><h2>${t('खाता और गतिविधि','Account & Activity')}</h2><div class="vx-profile-links">${btn(t('मेरी कमज़ोरी','My Weakness'),'go','weakness')}${btn(t('प्लान और भुगतान','Plans & Billing'),'go','plans')}${btn(t('मेरे बुकमार्क','My Bookmarks'),'go','bookmarks')}${btn(t('सूचनाएँ','Notifications'),'go','notifications')}${btn(t('सेटिंग्स और सुरक्षा','Settings & Security'),'go','settings')}${btn(t('सहायता','Help & Support'),'go','support')}</div></section>`;
 frame(head(t('मेरी प्रोफ़ाइल','Student Profile'),t('आपकी व्यक्तिगत जानकारी, परीक्षा प्राथमिकता और खाता स्थिति','Personal details, exam preference and account status'))+headcard+fields+activity+actions,'Profile');
}
async function editProfile(){
 const u=ctx.user||{};await loadAvatar();const examOptions=ctx.exams.map(ex=>`<option value="${s(ex.slug)}" ${ctx.exam?.slug===ex.slug?'selected':''}>${s(label(ex,ctx.lang))}</option>`).join('');
 const examForm=ctx.exams.length?`<form id="exam-form" class="stack"><label class="field">${t('लक्ष्य परीक्षा','Target exam')}<select name="exam_slug" required><option value="" disabled ${ctx.exam?'':'selected'}>${t('परीक्षा चुनें','Select an exam')}</option>${examOptions}</select></label>${btnSubmit(t('परीक्षा सहेजें','Save exam'))}</form>`:`${empty(t('अभी कोई प्रकाशित परीक्षा उपलब्ध नहीं है।','No published exams are available right now.'))}${btn(t('परीक्षाएँ देखें','Browse exams'),'go','exams')}`;
 frame(head(t('प्रोफ़ाइल संपादित करें','Edit Profile'),t('अपना नाम, भाषा, पता और लक्ष्य परीक्षा अपडेट करें।','Update your name, language, address and target exam.'))+`<section class="panel profile-banner"><div class="vx-profile-avatar">${ctx.avatarUrl?`<img src="${s(ctx.avatarUrl)}" alt="${t('प्रोफ़ाइल फ़ोटो','Profile photo')}">`:s((u.name||'S').trim().slice(0,1).toUpperCase())}</div><div><h2>${s(u.name||t('विद्यार्थी','Student'))}</h2><p>${s(u.phone_e164||u.email||t('खाता जानकारी उपलब्ध नहीं','Account details unavailable'))}</p><input id="avatar-file" type="file" accept="image/jpeg,image/png,image/webp" hidden>${btn(t('फ़ोटो बदलें','Change photo'),'pick-avatar')}${ctx.avatarUrl?btn(t('फ़ोटो हटाएँ','Remove photo'),'delete-avatar','','danger'):''}<small>${t('फ़ोटो अपने आप 512 × 512 px और 200 KB तक संकुचित होगी।','Photo is automatically cropped to 512 × 512 px and compressed to 200 KB.')}</small></div></section><div class="grid cols2">${panel(`<form id="profile-form" class="stack"><label class="field">${t('पूरा नाम','Full name')}<input name="name" required minlength="2" maxlength="160" autocomplete="name" value="${s(u.name||'')}"></label><label class="field">${t('पसंदीदा भाषा','Preferred language')}<select name="locale"><option value="hi" ${u.locale==='hi'?'selected':''}>हिंदी</option><option value="en" ${u.locale==='en'?'selected':''}>English</option></select></label>${btnSubmit(t('बदलाव सहेजें','Save changes'))}</form>${btn(t('पता जोड़ें या बदलें','Add or change address'),'edit-address')}`,t('व्यक्तिगत जानकारी','Personal information'))}${panel(examForm,t('परीक्षा प्राथमिकता','Exam preference'))}</div><div class="section">${btn(t('प्रोफ़ाइल पर वापस','Back to profile'),'go','profile')}</div>`,t('प्रोफ़ाइल संपादित करें','Edit Profile'));
}
async function support(){
 const parts=route(),provider=parts[1]||'',reference=parts[2]||'';
 const hasBillingContext=Boolean(provider&&reference);
 const contextLabel=provider==='google_play'?'Google Play':provider==='cashfree'?'Cashfree':provider;
 const contextSubject=hasBillingContext?t('Payment help / refund request','Payment help / refund request'):'';
 const contextDescription=hasBillingContext?t(`Provider: ${contextLabel}\nSafe order reference: ${reference}\n\nकृपया समस्या और refund सहायता का विवरण लिखें। OTP, PIN, CVV, password या payment-session secret साझा न करें।`,`Provider: ${contextLabel}\nSafe order reference: ${reference}\n\nDescribe the issue or refund request. Do not share an OTP, PIN, CVV, password, or payment-session secret.`):'';
 const page=unwrapPage(await get('/student/support/tickets'));
 frame(head(t('सहायता और भुगतान शिकायत','Help & Support'),t('आपके support messages केवल authorized support staff को दिखते हैं।','Your support messages are private and visible only to authorized support staff.'))+`<div class="grid cols2">${panel(`<form class="stack" id="support-form">${hasBillingContext?`<p class="muted">${s(t('Provider और safe order reference पहले से भरे हैं। आप request edit कर सकते हैं।','Provider and safe order reference are prefilled. You can edit the request.'))}</p>`:''}<label class="field">${t('विषय','Subject')}<input required maxlength="200" minlength="4" name="subject" value="${s(contextSubject)}"></label><label class="field">${t('समस्या का विवरण','Describe your issue')}<textarea required minlength="10" maxlength="10000" name="description">${s(contextDescription)}</textarea></label>${btnSubmit(t('टिकट बनाएँ','Create ticket'))}</form>`,t('भुगतान सहायता','Payment help'))}${panel(page.items.length?page.items.map(x=>listRow(`#${x.id} · ${x.subject}`,`${x.status} · ${fmtDate(x.created_at)}`)).join(''):empty(t('अभी कोई support ticket नहीं है।','No support tickets have been created.')),t('मेरे tickets','My tickets'))}</div>`,'Support');
}
async function plans(historyPage=1){
 const [catalog,status,history]=await Promise.all([get('/billing/plans'),get('/billing/entitlement'),get(`/billing/history?page=${Math.max(1,Number(historyPage)||1)}&per_page=10`)]);
 const features=['Unlimited eligible Mock Tests (subject to published exam rules)','Weakness details, recovery and smart practice','Results, Analysis and revision'];
 const plans=(catalog.plans||[]).map(p=>`<section class="panel"><span class="tag blue">${s(p.name)}</span><h2>₹${(Number(p.web_price_paise)/100).toLocaleString('en-IN')}</h2><p class="muted">${Number(p.duration_days)} दिन का Website Premium Access · One-time Cashfree payment</p><button class="btn primary" type="button" data-action="cashfree-buy" data-value="${s(p.slug)}">Cashfree से Premium लें</button></section>`).join('');
 const ent=status.premium?`<span class="tag green">Premium Active</span> <span>Expiry ${s(fmtDate(status.expires_at))}</span>`:'<span class="tag">Free Plan</span>';
 const page=unwrapPage(history),rows=page.items;
 const amount=x=>x.amount_paise==null?t('राशि provider से उपलब्ध नहीं','Amount unavailable from provider'):`${s(x.currency||'INR')} ${(Number(x.amount_paise)/100).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2})}`;
 const provider=x=>x.provider==='cashfree'?t('Cashfree · One-time prepaid · Auto-debit नहीं','Cashfree · One-time prepaid · No auto-debit'):t('Google Play · Auto-renewing subscription','Google Play · Auto-renewing subscription');
 const historyHtml=rows.length?rows.map(x=>{const supportValue=`${encodeURIComponent(x.provider||'')}:${encodeURIComponent(x.support_reference||'')}`;const play=x.provider==='google_play'&&x.play_subscription_management_url;const actions=`${btn(t('Payment help / Request refund','Payment help / Request refund'),'billing-support',supportValue,'small')}${play?`<a class="btn small" href="${s(x.play_subscription_management_url)}" target="_blank" rel="noopener noreferrer">${s(t('Google Play में subscription manage करें','Manage subscription in Google Play'))}</a>`:''}`;return `<article class="list-item billing-history-row"><div><strong>${s(x.plan_name||x.plan||t('Premium Plan','Premium Plan'))}</strong><small>${s(provider(x))}</small><small>${s(t('राशि','Amount'))}: ${amount(x)} · ${s(t('खरीद की तारीख','Purchased'))}: ${x.purchase_date?s(displayDateTime(x.purchase_date)):s(t('उपलब्ध नहीं','Unavailable'))}</small><small>${s(t('स्थिति','Status'))}: ${s(x.status||'—')} · ${s(t('Access शुरू','Access start'))}: ${x.access_start?s(displayDateTime(x.access_start)):s(t('उपलब्ध नहीं','Unavailable'))} · ${s(t('समाप्ति','Expiry'))}: ${x.access_expiry?s(displayDateTime(x.access_expiry)):s(t('उपलब्ध नहीं','Unavailable'))}</small><small>${s(t('Support reference','Support reference'))}: ${s(x.support_reference||'—')}</small></div><div class="row">${actions}</div></article>`}).join(''):empty(t('कोई verified purchase history नहीं है।','No verified purchase history yet.'));
 const historyPager=rows.length&&Number(page.last_page||1)>1?pager(page,'billing-history-page'):'';
 frame(head(t('प्लान और भुगतान','Plans & Billing'),t('Android में Cashfree one-time prepaid या Google Play auto-renewing subscription चुनें। Cashfree पर auto-debit नहीं है।','On Android, choose Cashfree one-time prepaid or a Google Play auto-renewing subscription. Cashfree has no auto-debit.'))+`<section class="vx-premium-hero"><div class="vx-premium-crown">${vxIcon('crown')}</div><div><h1>Vertex Exam Premium</h1><p>Current Access: ${ent}</p></div></section><div class="grid cols3">${plans||empty('Plans temporarily unavailable.')}</div><div class="grid cols2 section">${panel(features.map(x=>`<p>✓ ${s(x)}</p>`).join(''),'Premium Benefits')}${panel(`<p>${t('Cashfree: one-time prepaid payment, auto-debit नहीं।','Cashfree: one-time prepaid payment, no auto-debit.')}</p><p>${t('Google Play: subscription auto-renew होती है और cancellation Google Play में manage करें।','Google Play: subscription auto-renews; manage cancellation in Google Play.')}</p><p>${t('Premium access केवल server/provider verification के बाद मिलता है।','Premium access is granted only after server/provider verification.')}</p>`,'Payment Security')}</div><p class="muted" style="font-size:13px;margin:14px 0">Before purchase, read <a href="/terms" target="_blank" rel="noopener noreferrer">Terms</a>, <a href="/privacy" target="_blank" rel="noopener noreferrer">Privacy</a>, <a href="/refunds" target="_blank" rel="noopener noreferrer">Refunds</a>, and <a href="/cancellation" target="_blank" rel="noopener noreferrer">Cancellation</a>. Provider-confirmed price and validity apply.</p>${panel(historyHtml+historyPager,t('Verified purchase and order history','Verified purchase and order history'))}`,'Plans');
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
async function editAddress(){stopPlayer();await mountAddress(root,{get,post,profileMode:true,change:Boolean(ctx.user?.address_completed),onComplete:async()=>{const wasComplete=Boolean(ctx.user?.address_completed);if(ctx.user)ctx.user.address_completed=true;notify(wasComplete?t('पता अपडेट अनुरोध Admin approval के लिए भेजा गया।','Address change request sent for Admin approval.'):t('पता सहेजा गया।','Address saved.'));navigate('edit-profile');await editProfile();},onExit:()=>{navigate('edit-profile');editProfile();}});}
async function loadAvatar(){if(!ctx.user?.avatar_url){if(ctx.avatarUrl)URL.revokeObjectURL(ctx.avatarUrl);ctx.avatarUrl=null;return;}try{const next=await media('/auth/me/avatar?v='+encodeURIComponent(String(ctx.user.avatar_updated_at||Date.now())));if(ctx.avatarUrl)URL.revokeObjectURL(ctx.avatarUrl);ctx.avatarUrl=next;}catch{if(ctx.avatarUrl)URL.revokeObjectURL(ctx.avatarUrl);ctx.avatarUrl=null;}}
async function compressAvatar(file){const image=await createImageBitmap(file);const side=Math.min(image.width,image.height),canvas=document.createElement('canvas');canvas.width=canvas.height=512;canvas.getContext('2d',{alpha:false}).drawImage(image,(image.width-side)/2,(image.height-side)/2,side,side,0,0,512,512);image.close();for(const quality of [.84,.76,.68,.6,.52]){const blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/webp',quality));if(blob&&blob.size<=204800)return blob;}throw Error(t('फ़ोटो 200 KB तक संकुचित नहीं हो सकी। दूसरी फ़ोटो चुनें।','Photo could not be compressed below 200 KB. Choose another image.'));}
async function studentPage(parts){const key=parts[0]||'dashboard';const version=++ctx.routeVersion;stopPlayer();if(key==='address-change'){navigate('edit-profile');await editProfile();return;}if(key!=='test-center')loading();try{
 if(key==='play'&&['mock','practice','recovery'].includes(parts[1])&&/^\d+$/.test(parts[2]||'')){const player=new StudentPlayer(parts[1],parts[2],{onView:html=>{if(!player.stopped)frame(html,'Test Player');},onToast:notify,onDone:(type,id)=>navigate(`result/${type}/${id}`),getLanguage:()=>ctx.lang,getUser:()=>ctx.user?.id||'guest'});ctx.player=player;await player.init(parts[3]);return;}
 if(key==='result'&&parts[1]&&parts[2])return await resultDetails(parts[1],parts[2],parts[3]==='detail'?'detail':'overview');
 if(key==='review'&&parts[1]&&parts[2])return await review(parts[1],parts[2],Number(parts[3]||1),Number(parts[4]||0),parts[5]||'all');
 if(key==='syllabus'&&parts[1])return await syllabus(parts[1]);
 if(key==='weak-concept'&&parts[1])return await weaknessConcept(parts[1]);
 if(key==='leaderboard'&&parts[1])return await leaderboard(parts[1],Number(parts[2]||1));
 if(key==='instructions'&&parts[1])return await instructions(parts[1]);
 switch(key){case 'dashboard':await dashboard();break;case 'test-center':await testCenter();break;case 'revision':await revision();break;case 'edit-profile':await editProfile();break;case 'exams':await examsPage();break;case 'tests':await testsPage(Number(parts[1]||1),parts[2]||'');break;case 'practice':await practicePage();break;case 'bookmarks':await bookmarksPage(Number(parts[1]||1));break;case 'practice-history':await practiceHistory();break;case 'weakness':await weakness();break;case 'recovery':await recovery();break;case 'results':await resultsPage(Number(parts[1]||1),parts[2]||'all');break;case 'analytics':await analytics();break;case 'notifications':await notifications(Number(parts[1]||1));break;case 'profile':await profile();break;case 'support':await support();break;case 'plans':await plans();break;case 'settings':await settings();break;default:navigate('dashboard');}
 }catch(err){if(version!==ctx.routeVersion)return;fail(err);}}
async function dispatch(){updateSettings();const p=route();if(!hasToken()){if(p[0]==='welcome')showWelcome();else{if(p[0]==='register')await ensureRegistrationCatalog();showAuth(authMode());}return;}if(['login','register','otp','forgot','reset'].includes(p[0])){navigate('dashboard');return;}await studentPage(p);}
window.addEventListener('hashchange',dispatch);
root.addEventListener('submit',async event=>{const form=event.target;if(!(form instanceof HTMLFormElement))return;event.preventDefault();try{if(form.id==='auth-form'){await submitAuth(form);return;}if(ctx.pending)return;ctx.pending=true;const button=form.querySelector('[type=submit]');if(button)button.disabled=true;
 if(form.id==='practice-form')await startPractice(form);
 if(form.id==='support-form'){const d=Object.fromEntries(new FormData(form));await post('/student/support/tickets',d);notify('Support ticket created.');await support();}
 if(form.id==='profile-form'){const d=Object.fromEntries(new FormData(form));ctx.user=await patch('/auth/me',{name:d.name.trim(),locale:d.locale});ctx.lang=ctx.user?.locale==='en'?'en':'hi';safePrefs.setItem('vx_lang',ctx.lang);updateSettings();notify(t('प्रोफ़ाइल अपडेट हुई।','Profile updated.'));await editProfile();}
 if(form.id==='exam-form'){const slug=new FormData(form).get('exam_slug');if(!slug)throw new Error(t('पहले परीक्षा चुनें।','Select an exam first.'));ctx.user=await put('/auth/exam-preferences',{exam_slug:slug});ctx.exam=ctx.exams.find(e=>e.slug===slug)||null;notify(t('लक्ष्य परीक्षा अपडेट हुई।','Target exam updated.'));if(route()[0]==='edit-profile')await editProfile();else await settings();}
 if(form.id==='delete-account-form'){const d=Object.fromEntries(new FormData(form));if(!confirm('Submit a permanent deletion request and sign out all sessions?'))return;await post('/auth/account/deletion-request',{password:d.password,confirm_deletion:d.confirm_deletion==='1'});callbackLogout();notify('Deletion request accepted. All sessions signed out.');}
 }catch(err){notify(err.message,true);}finally{ctx.pending=false;const button=form.querySelector('[type=submit]');if(button)button.disabled=false;}});
root.addEventListener('change',async event=>{if(event.target.id==='avatar-file'&&event.target.files?.[0]){const file=event.target.files[0];event.target.value='';try{if(file.size>10*1024*1024)throw Error(t('फ़ोटो 10 MB से छोटी चुनें।','Choose a photo smaller than 10 MB.'));const packed=await compressAvatar(file);const result=await upload('/auth/me/avatar',packed);if(ctx.avatarUrl)URL.revokeObjectURL(ctx.avatarUrl);ctx.user={...ctx.user,avatar_url:result.avatar_url};ctx.avatarUrl=await media('/auth/me/avatar?v='+Date.now());notify(t('प्रोफ़ाइल फ़ोटो अपडेट हुई।','Profile photo updated.'));await editProfile();}catch(err){notify(err.message,true);}return;}if(event.target.matches('.vx-p-option input[name=choice]')&&ctx.player){ctx.player.perform('answer',event.target.value);return;}if(event.target.id==='test-type')navigate(`tests/1/${event.target.value}`);if(event.target.id==='instruction-consent'){const start=root.querySelector('[data-action=start-mock]');if(start)start.disabled=!event.target.checked;}});
root.addEventListener('click',async event=>{const button=event.target.closest('button[data-action],button[data-player]');if(!button)return;
 const pAction=button.dataset.player;if(pAction){if(ctx.player)await ctx.player.perform(pAction,button.dataset.position);return;}
 const act=button.dataset.action,val=button.dataset.value||'';
 if(act==='cashfree-buy'){if(ctx.pending)return;ctx.pending=true;button.disabled=true;try{await buyWebsitePremium(val);}catch(e){notify(e.message,true);}finally{ctx.pending=false;button.disabled=false;}return;}
 if(act==='choose-mode'){const select=document.querySelector('#practice-form select[name=mode]');if(select&&[...select.options].some(o=>!o.disabled&&o.value===val)){select.value=val;select.dispatchEvent(new Event('change'));document.querySelectorAll('.practice-mode-card').forEach(b=>{const active=b.dataset.value===val;b.classList.toggle('active',active);b.setAttribute('aria-pressed',String(active));});select.focus();}return;}
 if(act==='otp-login'){const input=root.querySelector('#auth-form [name=identifier]');if(!input||!input.value.trim()){notify('Enter your mobile number first.',true);input?.focus();return;}if(ctx.pending)return;ctx.pending=true;button.disabled=true;try{const challenge=await post('/auth/login/otp/start',{phone:input.value.trim()});ctx.flow={purpose:'login',...challenge,description:'WhatsApp login OTP'};navigate('otp');}catch(err){notify(err.message,true);}finally{ctx.pending=false;button.disabled=false;}return;}
 if(act==='menu-open'||act==='menu-close'){const open=act==='menu-open';document.querySelector('#nav-side')?.classList.toggle('is-open',open);document.querySelector('#mobile-mask')?.classList.toggle('is-open',open);return;}if(act==='pick-avatar'){root.querySelector('#avatar-file')?.click();return;}if(act==='edit-address'){await editAddress();return;}if(act==='delete-avatar'){if(!confirm(t('प्रोफ़ाइल फ़ोटो हटाएँ?','Remove profile photo?')))return;try{await del('/auth/me/avatar');if(ctx.avatarUrl)URL.revokeObjectURL(ctx.avatarUrl);ctx.avatarUrl=null;if(ctx.user)ctx.user.avatar_url=null;notify(t('प्रोफ़ाइल फ़ोटो हटाई गई।','Profile photo removed.'));await editProfile();}catch(err){notify(err.message,true);}return;}
 if(act==='go'){if(val==='practice'&&button.closest('.vx-topic-card')){const topicName=button.closest('.vx-topic-card').querySelector('strong')?.textContent?.trim()||'';try{const rows=await get(epath('weakness/priorities'));const match=(rows.data?.priorities||[]).find(x=>label(x,ctx.lang)===topicName);if(match?.id){ctx.practicePreset={mode:match.evidence_status==='sufficient'?'weakness':'coverage_gap',concept_id:Number(match.id)};}}catch{} }navigate(val);return;}if(act==='theme'){ctx.theme=ctx.theme==='dark'?'light':'dark';safePrefs.setItem('vx_theme',ctx.theme);updateSettings();dispatch();return;}if(act==='lang'){if(ctx.pending)return;ctx.pending=true;button.disabled=true;try{const next=ctx.lang==='hi'?'en':'hi';ctx.user=await patch('/auth/me',{locale:next});ctx.lang=ctx.user?.locale==='en'?'en':'hi';safePrefs.setItem('vx_lang',ctx.lang);updateSettings();await dispatch();notify(t('भाषा अपडेट हो गई।','Language updated.'));}catch(err){notify(err.message,true);}finally{ctx.pending=false;button.disabled=false;}return;}
 if(act==='refresh'){dispatch();return;}if(act==='logout'){try{await post('/auth/logout',{});}catch{}callbackLogout();return;}
 if(act==='resend'){try{if(!ctx.flow?.challenge_id)throw new Error('No active OTP request');ctx.flow={...ctx.flow,...await post('/auth/otp/resend',{challenge_id:ctx.flow.challenge_id})};notify('OTP resend request accepted.');}catch(err){notify(err.message,true);}return;}
 if(ctx.pending)return;ctx.pending=true;button.disabled=true;try{
  switch(act){case 'set-exam':ctx.user=await put('/auth/exam-preferences',{exam_slug:val});ctx.exam=ctx.exams.find(x=>x.slug===val)||null;notify('Target exam changed.');navigate('dashboard');break;
 case 'syllabus':navigate(`syllabus/${val}`);break;case 'start-mock':await startMock(val);break;case 'instructions':navigate(`instructions/${val}`);break;
 case 'play-mock':navigate(`play/mock/${val}`);break;case 'play-practice':navigate(`play/practice/${val}`);break;case 'play-recovery':navigate(`play/recovery/${val}`);break;
 case 'test-page':navigate(`tests/${val}/${document.querySelector('#test-type')?.value||''}`);break;case 'result-page':navigate(`results/${val}`);break;
 case 'result-mock':navigate(`result/mock/${val}`);break;case 'result-practice':navigate(`result/practice/${val}`);break;case 'result-detail':navigate(`result/${val.replace(':','/')}/detail`);break;case 'result-view':navigate(`result/${val.replace(':','/')}`);break;case 'result-page':navigate(`results/${val}/${ctx.historyFilter}`);break;case 'history-filter':navigate(`results/1/${val}`);break;case 'history-more':{const [page,filter]=val.split(':');await resultsPage(Number(page),filter);break;}case 'review':{const [kind,id]=val.split(':');navigate(`review/${kind}/${id}`);break;}case 'review-page':{const [kind,id,page,filter]=val.split(':');navigate(`review/${kind}/${id}/${page}/0/${filter||'all'}`);break;}case 'review-filter':{const [kind,id,filter]=val.split(':');navigate(`review/${kind}/${id}/1/0/${filter}`);break;}
 case 'leaderboard':ctx.leaderboardAttempt=null;ctx.leaderboardRows=[];navigate(`leaderboard/${val}`);break;case 'leaderboard-page':navigate(`leaderboard/${route()[1]}/${val}`);break;case 'leaderboard-more':{const [id,page]=val.split(':');await leaderboard(id,Number(page));break;}case 'weak-concept':navigate(`weak-concept/${val}`);break;case 'practice-concept':{const [rawConcept,rawMode]=String(val).split(':');const conceptId=Number(rawConcept);const mode=['weakness','coverage_gap','smart_mixed'].includes(rawMode)?rawMode:'weakness';if(!Number.isInteger(conceptId)||conceptId<1)throw new Error('This topic is not available for practice yet.');ctx.practicePreset={mode,concept_id:conceptId};navigate('practice');break;}
  case 'billing-support':{const [rawProvider,rawReference]=String(val).split(':');if(!rawProvider||!rawReference)throw Error('Billing reference unavailable');navigate(`support/${decodeURIComponent(rawProvider)}/${decodeURIComponent(rawReference)}`);break;}
  case 'billing-history-page':await plans(Number(val));break;
  case 'refresh-weakness':await post(epath('weakness/refresh'),{});notify('Weakness recomputation requested.');await weakness();break;
 case 'start-recovery':await startRecovery(val,'recovery');break;case 'start-revision':{const [concept,requestedMode]=String(val).split(':');const mode=['recovery','revision'].includes(requestedMode)?requestedMode:'revision';await startRecovery(concept,mode);break;}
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
