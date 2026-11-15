import asyncio,json,shutil
from pathlib import Path
from playwright.async_api import async_playwright
ROOT=Path(__file__).resolve().parents[2]
HTML=(ROOT/'web/weakness-admin.html').read_text().replace('<script src="./assets/weakness-admin.js" defer></script>','')
CSS=(ROOT/'web/assets/result-admin.css').read_text()+'\n'+(ROOT/'web/assets/weakness-admin.css').read_text()+'\n'+(ROOT/'web/assets/admin-rule-guides.css').read_text()
GUIDE=(ROOT/'web/assets/admin-rule-guides.js').read_text()
SCRIPT=(ROOT/'web/assets/weakness-admin.js').read_text()
MOCK=r'''(()=>{const s={reads:0,reruns:0,drafts:0,publishes:0};window.__weakMock=s;window.confirm=()=>true;
const reply=(data,status=200)=>new Response(JSON.stringify({ok:status<400,data}),{status,headers:{'Content-Type':'application/json'}});
window.fetch=async(url,opts={})=>{const p=String(url),method=opts.method||'GET';
if(p.endsWith('/auth/login/password'))return reply({access_token:'test-authorized-token'});
if(p.endsWith('/admin/weakness/overview'))return reply({completed_runs:3});
if(p.endsWith('/admin/weakness/rules/schema'))return reply({mode:'weakness',title:'Weakness Analysis Rules',schema_version:1,fields:[
 ['minimum_independent_questions',1,3650,6],['minimum_distinct_tests',1,3650,2],['confidence_half_sample',1,3650,12],
 ['recent_days',1,3650,30],['half_life_days',1,3650,90],['critical_mastery_bps',1,10000,3500],
 ['high_mastery_bps',1,10000,5500],['moderate_mastery_bps',1,10000,7500]
].map(x=>({key:x[0],label:x[0],type:'integer',min:x[1],max:x[2],step:1,readonly:false,default:x[3],help:'Test schema'}))});
if(p.endsWith('/admin/weakness/rules')&&method==='GET')return reply([{version:1,status:s.publishes?'superseded':'published',rules_sha256:'abcdefabcdefabcdef',rules_json:{minimum_independent_questions:6,minimum_distinct_tests:2,confidence_half_sample:12,recent_days:30,half_life_days:90,critical_mastery_bps:3500,high_mastery_bps:5500,moderate_mastery_bps:7500}},{version:2,revision:1,status:s.publishes?'published':'draft',rules_sha256:'1234567890123456',rules_json:{minimum_independent_questions:7,minimum_distinct_tests:2,confidence_half_sample:12,recent_days:30,half_life_days:90,critical_mastery_bps:3500,high_mastery_bps:5500,moderate_mastery_bps:7500}}]);
if(p.includes('/admin/weakness/jobs'))return reply({data:[{id:12,student_id:18,user_id:18,exam_id:7,status:'completed',result_count:5,evidence_count:40,coverage_bps:5000}],total:1});
if(p.includes('/admin/weakness/users/18/exams/police')){s.reads++;return reply({status:'ready',engine_version:1,syllabus_version_id:4,sample_truncated:false,data:{concept_count:2,coverage_bps:5000,assessed_coverage_bps:5000,method:'explainable_bayesian_weighted_evidence_not_proven_mastery',profiles:[{id:7,subject_id:1,name_hi:'Percentage & Math',name_en:'Percentage',severity:'high',evidence_status:'sufficient',confidence_bps:7000,independent_questions:8,recommendation:'targeted_practice',potential_prerequisites:[{concept_id:6,severity:'unknown'}]},{id:6,subject_id:1,name_hi:'Ratio',name_en:'Ratio',severity:'unknown',evidence_status:'insufficient',confidence_bps:0,independent_questions:0,recommendation:'assessment',potential_prerequisites:[]}]}});}
if(p.endsWith('/admin/weakness/recompute')){s.reruns++;return reply({run_id:12,status:'completed'});}
if((p.endsWith('/admin/weakness/rules/draft')&&method==='POST')||(p.endsWith('/admin/weakness/rules/2/draft')&&method==='PATCH')){s.drafts++;return reply({version:2,status:'draft',revision:2},method==='POST'?201:200);}
if(p.endsWith('/admin/weakness/rules/2/publish')){s.publishes++;return reply({version:2,status:'published'});}
if(p.endsWith('/auth/logout'))return reply({});
return new Response(JSON.stringify({ok:false,error:'UNMOCKED_API'}),{status:404,headers:{'Content-Type':'application/json'}});
};})();'''
async def main():
  results=[]
  async with async_playwright() as p:
    browser=await p.chromium.launch(headless=True,executable_path=shutil.which('chromium'),args=['--no-sandbox','--disable-dev-shm-usage'])
    for width in (320,360,390,768,1024,1440):
      page=await browser.new_page(viewport={'width':width,'height':880});errors=[]
      page.on('pageerror',lambda err:errors.append(str(err)))
      await page.set_content(HTML,wait_until='domcontentloaded')
      await page.add_style_tag(content=CSS)
      await page.add_script_tag(content=MOCK)
      await page.add_script_tag(content=GUIDE)
      await page.add_script_tag(content=SCRIPT)
      await page.locator('#login-form [name=identifier]').fill('9999999999')
      await page.locator('#login-form [name=password]').fill('safe password')
      await page.locator('#login-form button[type=submit]').click()
      await page.locator('#dashboard').wait_for(state='visible',timeout=10000)
      assert await page.locator('#stat-total').inner_text()=='3'
      assert await page.locator('#stat-engine').inner_text()=='v1'
      await page.locator('#report-form [name=user]').fill('18')
      await page.locator('#report-form [name=exam]').fill('police')
      await page.locator('#report-form button').click()
      await page.wait_for_function('window.__weakMock.reads===1')
      await page.locator('.concept-card').first.wait_for(state='visible')
      assert 'Prerequisite candidates' in await page.locator('#concept-list').inner_text()
      await page.locator('#recompute-form [name=user_id]').fill('18')
      await page.locator('#recompute-form [name=exam_id]').fill('7')
      await page.locator('#recompute-form button').click()
      await page.wait_for_function('window.__weakMock.reruns===1')
      await page.locator('[data-tab=rules]').click()
      await page.locator('#rules-form button[type=submit]').click()
      await page.wait_for_function('window.__weakMock.drafts===1')
      await page.locator('#publish-form [name=version]').fill('2')
      await page.locator('#publish-form button').click()
      await page.wait_for_function('window.__weakMock.publishes===1')
      await page.wait_for_function('document.querySelector("#stat-engine").textContent === "v2"')
      await page.locator('[data-tab=jobs]').click()
      assert 'Run #12' in await page.locator('#jobs-list').inner_text()
      size=await page.evaluate('({w:document.documentElement.scrollWidth,v:document.documentElement.clientWidth})')
      assert size['w']<=size['v']+1,(width,size)
      assert not errors,(width,errors)
      if width==390:
        (ROOT/'reports/screenshots').mkdir(exist_ok=True,parents=True)
        await page.screenshot(path=str(ROOT/'reports/screenshots/part09_weakness_admin_390.png'),full_page=True)
      results.append({'viewport_px':width,'auth':True,'student_exam_report':True,'recompute':True,'versioned_rules':True,'jobs':True,'horizontal_overflow':False,'uncaught_js_errors':0})
      await page.close()
    await browser.close()
  print(json.dumps(results,indent=2))
if __name__=='__main__':asyncio.run(main())
