"""Offline Chromium browser test of asynchronous GSM dropdown dependencies.
Mocks only the HTTP API; does not assert Laravel/MySQL or real OTP/payment.
"""
from pathlib import Path
from bs4 import BeautifulSoup
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[2]
soup=BeautifulSoup((ROOT/'web/gsm/register.html').read_text(),'html.parser')
for tag in soup.select('script,link[rel="stylesheet"],img[src]'):tag.decompose()
js=(ROOT/'web/gsm/assets/gsm-register.js').read_text()
bootstrap=r'''
const cache={'vertex-gsm-supporter-token-v1':'fake-test-token'};
Object.defineProperty(window,'localStorage',{value:{
 getItem:key=>cache[key]||null,setItem:(key,value)=>cache[key]=value,
 removeItem:key=>delete cache[key]
},configurable:true});
window.history.pushState=function(){};
window.fetch=function(request){
 const url=String(request),params=new URL(url,'https://vertexexam.in');
 let data=[],delay=5;
 if(url.includes('supporter/session')) data={phone:'9999999999',draft:null,next_step:'location'};
 else if(url.includes('districts'))data=[{id:1,name:'District Alpha'},{id:2,name:'District Beta'}];
 else if(url.includes('/blocks')){
  const district=params.searchParams.get('district_id');delay=district==='1'?550:10;
  data=district==='1'?[{id:11,name:'Block Alpha One'}]:[{id:21,name:'Block Beta One'},{id:22,name:'Block Beta Two'}];
 } else if(url.includes('/villages')){
  const block=params.searchParams.get('block_id');delay=block==='21'?550:10;
  data=block==='21'?[{id:2101,name:'Village Beta One'}]:[{id:2201,name:'Village Beta Two'}];
 }
 return new Promise(resolve=>setTimeout(()=>resolve({ok:true,json:async()=>({ok:true,data})}),delay));
};
'''
with sync_playwright() as p:
 browser=p.chromium.launch(executable_path='/usr/bin/chromium',headless=True,args=['--no-sandbox','--disable-dev-shm-usage'])
 page=browser.new_page(viewport={'width':390,'height':850})
 errors=[];page.on('pageerror',lambda error:errors.append(str(error)))
 try:
  page.set_content(str(soup),wait_until='domcontentloaded')
  page.evaluate(bootstrap)
  page.add_script_tag(content=js)
  page.locator('#districtSearch').wait_for(timeout=5000)
  page.locator('#districtSearch').click()
  page.get_by_role('button',name='District Alpha').click()
  page.locator('#districtSearch').fill('')
  page.get_by_role('button',name='District Beta').click()
  page.wait_for_timeout(800)
  page.locator('#blockSearch').click()
  assert page.get_by_role('button',name='Block Beta One').count()==1
  assert page.get_by_role('button',name='Block Alpha One').count()==0
  page.get_by_role('button',name='Block Beta One').click()
  page.locator('#blockSearch').fill('')
  page.get_by_role('button',name='Block Beta Two').click()
  page.wait_for_timeout(800)
  page.locator('#village_groupSearch').click()
  assert page.get_by_role('button',name='Village Beta Two').count()==1
  assert page.get_by_role('button',name='Village Beta One').count()==0
  assert not errors,errors
  print('GSM_ASYNC_RACE_PASS (390px; delayed District A/Block Beta One ignored)')
 finally:page.close();browser.close()
