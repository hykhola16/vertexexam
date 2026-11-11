import asyncio, json, shutil
from pathlib import Path
from playwright.async_api import async_playwright
ROOT=Path(__file__).resolve().parents[2]
HTML=(ROOT/'web/result-analytics-admin.html').read_text().replace('<script src="./assets/result-admin.js" defer></script>','')
SCRIPT=(ROOT/'web/assets/result-admin.js').read_text()
MOCK=r'''
(() => {
 const data={corrections:0,releases:0,disputes:0,published:0,verified:0,checked:0,reconciled:0};window.__part08mock=data;
 const reply=(payload,status=200)=>new Response(JSON.stringify(payload),{status,headers:{'Content-Type':'application/json'}});
 window.confirm=()=>true;
 window.fetch=async (input,options={})=>{
   const path=String(input), method=options.method||'GET';
   if(path.endsWith('/auth/login/password'))return reply({ok:true,data:{access_token:'testing-admin-token'}});
   if(path.includes('/admin/results?'))return reply({ok:true,data:{current_page:1,last_page:1,total:1,data:[{
     result_id:81,attempt_id:71,exam_id:7,score:'0.030',maximum_score:'3.000',correct:1,wrong:0,
     explicit_skip:1,visited_blank:0,not_visited:1,accuracy_pct:100
   }]}});
   if(path.endsWith('/admin/results/81/integrity')){data.verified++;return reply({ok:true,data:{valid:true,items_verified:3}});}
   if(path.endsWith('/admin/result-papers/33/correction-status')){data.checked++;return reply({ok:true,data:{status:'processing',batch_id:7,revision:1}});}
   if(path.endsWith('/admin/result-papers/33/process-correction')){data.reconciled++;return reply({ok:true,data:{status:'completed',remaining:0}});}
   if(path.endsWith('/admin/results/81')&&method==='GET')return reply({ok:true,data:{summary:{result_id:81,mock_test_version_id:33,revision:data.corrections+1,
     score:'0.030',maximum_score:'3.000',correct:1,wrong:0,explicit_skip:1,visited_blank:0,not_visited:1,accuracy_pct:100},
     breakdown:{subjects:[{name_en:'Mathematics',correct:1,questions:3}],concepts:[],topics:[],difficulty:[]}}});
   if(path.endsWith('/admin/results/81/recalculate')){data.corrections++;return reply({ok:true,data:{revision:2,score:'-0.970'}});}
   if(path.includes('/admin/result-disputes?'))return reply({ok:true,data:{total:1,data:[{id:9,attempt_id:71,position:2,status:'open',reason:'Incorrect option'}]}});
   if(path.endsWith('/admin/result-disputes/9')&&method==='PATCH'){data.disputes++;return reply({ok:true,data:{status:'resolved'}});}
   if(path.endsWith('/admin/result-releases/33')&&method==='GET')return reply({ok:true,data:{mock_test_version_id:33,policy:{revision:1,leaderboard_enabled:true}}});
   if(path.endsWith('/admin/result-releases/33')&&method==='PUT'){data.releases++;return reply({ok:true,data:{revision:2,leaderboard_enabled:true}});}
   if(path.endsWith('/admin/leaderboards/33/publish')){data.published++;return reply({ok:true,data:{revision:1,count:3}});}
   if(path.endsWith('/auth/logout'))return reply({ok:true,data:{}});
   return reply({ok:false,error:'UNMOCKED '+method+' '+path},404);
 };
})();
'''
async def main():
  results=[]
  async with async_playwright() as p:
    browser=await p.chromium.launch(headless=True, executable_path=shutil.which('chromium') or shutil.which('chromium-browser'),args=['--no-sandbox','--disable-dev-shm-usage'])
    for width in (320,360,390,768,1024,1440):
      page=await browser.new_page(viewport={'width':width,'height':850});errors=[]
      page.on('pageerror',lambda e:errors.append(str(e)))
      await page.set_content(HTML,wait_until='domcontentloaded')
      await page.add_style_tag(content=(ROOT/'web/assets/result-admin.css').read_text())
      await page.add_script_tag(content=MOCK)
      await page.add_script_tag(content=SCRIPT)
      await page.locator('#login-form [name=identifier]').fill('9999999999')
      await page.locator('#login-form [name=password]').fill('safe test password')
      await page.locator('#login-form button[type=submit]').click()
      await page.locator('#dashboard').wait_for(state='visible')
      assert await page.locator('#stat-total').inner_text()=='1'
      await page.locator('.record button').first.click()
      await page.locator('#result-detail').wait_for(state='visible')
      await page.locator('#correction-form [name=position]').fill('1')
      await page.locator('#correction-form [name=reason]').fill('Verified official correction reference')
      await page.locator('#correction-form button[type=submit]').click()
      await page.wait_for_function('window.__part08mock.corrections===1')
      await page.locator('#verify-result').click()
      await page.wait_for_function('window.__part08mock.verified===1')
      await page.locator('#check-paper-correction').click()
      await page.wait_for_function('window.__part08mock.checked>=1')
      await page.locator('#reconcile-paper').click()
      await page.wait_for_function('window.__part08mock.reconciled===1')
      await page.locator('[data-tab="releases"]').click()
      await page.locator('#release-form [name=version]').fill('33')
      await page.locator('#load-release').click()
      await page.wait_for_function('document.querySelector("#release-form").dataset.revision==="1"')
      await page.locator('#release-form button[type=submit]').click()
      await page.wait_for_function('window.__part08mock.releases===1')
      await page.locator('[data-tab="disputes"]').click()
      await page.locator('#disputes-list .record').wait_for(state='visible')
      await page.locator('#dispute-form [name=id]').fill('9')
      await page.locator('#dispute-form [name=resolution]').fill('Re-evaluated against the approved answer key')
      await page.locator('#dispute-form [name=status]').select_option('resolved')
      await page.locator('#dispute-form button[type=submit]').click()
      await page.wait_for_function('window.__part08mock.disputes===1')
      await page.locator('[data-tab="leaderboard"]').click()
      await page.locator('#leaderboard-form [name=version]').fill('33')
      await page.locator('#leaderboard-form button[type=submit]').click()
      await page.wait_for_function('window.__part08mock.published===1')
      d=await page.evaluate('({full:document.documentElement.scrollWidth, viewport:document.documentElement.clientWidth})')
      assert d['full']<=d['viewport']+1,(width,d)
      assert not errors,(width,errors)
      if width==390:
        (ROOT/'reports/screenshots').mkdir(parents=True,exist_ok=True)
        await page.screenshot(path=str(ROOT/'reports/screenshots/part08_result_admin_390.png'),full_page=True)
      results.append({'viewport_px':width,'login':True,'results':True,'corrections':True,
                      'releases':True,'disputes':True,'leaderboard':True,'integrity':True,'reconciliation':True,'overflow':False,'js_errors':0})
      await page.close()
    await browser.close()
  print(json.dumps(results,indent=2))
asyncio.run(main())
