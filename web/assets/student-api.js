/** Vertex Exam student API contract: access tokens stay in memory; refresh uses an HttpOnly browser session. */
export class ApiError extends Error {
  constructor(message, status=0, payload={}) { super(message); this.name='ApiError'; this.status=status; this.payload=payload; }
}
const clean = value => String(value??'').replace(/\/$/,'');
export function resolveApiOrigin() {
  const configured=clean(globalThis.VERTEX_API_ORIGIN || '');
  if (configured && !/^https:\/\//i.test(configured) && !/^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?$/i.test(configured)) throw new Error('Only HTTPS or local development HTTP API origins are allowed.');
  if(configured) return configured;
  if (typeof location!=='undefined' && location.protocol==='http:' && location.port==='8080') return `http://${location.hostname}:8000`;
  return '';
}
export const apiBase = () => `${resolveApiOrigin()}/api/v1`;
let accessToken=null;
let unauthorizedHandler=()=>{};
function browserCsrfToken(){
  if(typeof document==='undefined')return '';
  const row=document.cookie.split('; ').find(x=>x.startsWith('vertexexam_student_csrf='));
  return row?decodeURIComponent(row.slice(row.indexOf('=')+1)):'';
}
export function hasBrowserSessionCookie(){ return Boolean(browserCsrfToken()); }
export function setToken(value) { accessToken=typeof value==='string'&&value.length>10?value:null; }
export function hasToken() { return Boolean(accessToken); }
export function setUnauthorizedHandler(fn) { unauthorizedHandler=typeof fn==='function'?fn:()=>{}; }
export function segment(s) {const v=String(s??'');if(!/^[a-zA-Z0-9_-]+$/.test(v)) throw new ApiError('Invalid path identifier');return encodeURIComponent(v);}
export function unwrapPage(data) { if(Array.isArray(data)) return {items:data,current_page:1,last_page:1,total:data.length}; if(data && Array.isArray(data.data))return {items:data.data,current_page:data.current_page||1,last_page:data.last_page||1,total:data.total??data.data.length}; return {items:[],current_page:1,last_page:1,total:0}; }
export async function api(path,options={}) {
  if (!/^\/[a-zA-Z0-9/_?&=%.,-]*$/.test(path) || path.startsWith('//')) throw new ApiError('Invalid API path');
  const method=options.method||'GET', timeout=options.timeout||20000;
  const controller=new AbortController();const timer=setTimeout(()=>controller.abort(),timeout);
  const csrf=browserCsrfToken();
  const headers={Accept:'application/json',...(options.body!==undefined?{'Content-Type':'application/json'}:{}),...(accessToken?{Authorization:`Bearer ${accessToken}`}:{}),...(!accessToken&&csrf&&!['GET','HEAD','OPTIONS'].includes(method)?{'X-XSRF-TOKEN':csrf}:{})};
  headers['X-Vertex-Session-Scope']='student';
  try {
    const response=await fetch(`${apiBase()}${path}`,{method,headers,body:options.body===undefined?undefined:JSON.stringify(options.body),signal:controller.signal,credentials:'include',cache:'no-store',redirect:'error'});
    const contentType=response.headers.get('content-type')||'';
    const json=contentType.includes('application/json')?await response.json():{};
    if(!response.ok || json.ok===false){
      const errs=json.errors?Object.values(json.errors).flat().join(' • '):'';
      const msg=errs||json.message||json.error||`Request failed (${response.status})`;
      if(response.status===401 && accessToken){ setToken(null);unauthorizedHandler(); }
      throw new ApiError(String(msg),response.status,json);
    }
    return json.data??json;
  } catch(err) {
    if(err instanceof ApiError)throw err;
    if(err.name==='AbortError')throw new ApiError('Request timed out. Check your connection before retrying.');
    throw new ApiError('Network error. Check your connection and API configuration.');
  } finally { clearTimeout(timer); }
}
export const get = path=>api(path);
export const post = (path,body={})=>api(path,{method:'POST',body});
export const put = (path,body)=>api(path,{method:'PUT',body});
export const patch = (path,body)=>api(path,{method:'PATCH',body});
export const del = path=>api(path,{method:'DELETE'});
export async function upload(path,file) {
  if (!/^\/[a-zA-Z0-9/_?&=%.,-]*$/.test(path) || path.startsWith('//')) throw new ApiError('Invalid API path');
  const csrf=browserCsrfToken(),headers={Accept:'application/json','X-Vertex-Session-Scope':'student',...(accessToken?{Authorization:`Bearer ${accessToken}`}:{})};
  if(!accessToken&&csrf)headers['X-XSRF-TOKEN']=csrf;
  const form=new FormData();form.append('avatar',file,'avatar.jpg');
  const response=await fetch(`${apiBase()}${path}`,{method:'POST',headers,body:form,credentials:'include',cache:'no-store',redirect:'error'});
  const json=await response.json().catch(()=>({}));
  if(!response.ok||json.ok===false)throw new ApiError(json.message||json.error||`Request failed (${response.status})`,response.status,json);
  return json.data??json;
}
export async function media(path) {
  const headers={Accept:'image/webp',...(accessToken?{Authorization:`Bearer ${accessToken}`}:{})};
  const response=await fetch(`${apiBase()}${path}`,{headers,credentials:'include',cache:'no-store',redirect:'error'});
  if(!response.ok)throw new ApiError('Profile photo unavailable',response.status);
  const blob=await response.blob();if(blob.size>204800||!blob.type.startsWith('image/'))throw new ApiError('Invalid profile photo');
  return URL.createObjectURL(blob);
}
export const restoreBrowserSession = ()=>api('/auth/browser/restore',{method:'POST',body:{device_name:'vertex-student-web'}});
export function newIdempotencyKey() { if(!globalThis.crypto?.randomUUID)throw new ApiError('A modern secure browser is required.');return crypto.randomUUID(); }
export function getBearerTokenForMedia() { return accessToken; }
