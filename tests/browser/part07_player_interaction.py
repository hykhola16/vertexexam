import asyncio,json
from pathlib import Path
from playwright.async_api import async_playwright
root=Path(__file__).resolve().parents[2]/'web'
html=(root/'attempt-player-dev.html').read_text().replace('<script src="assets/attempt-player-dev.js"></script>','')
script=(root/'assets/attempt-player-dev.js').read_text()
mock=r'''(() => {
 const server={selected:null,revision:0,seq:0,final:false,forceConflict:false};
 window.__mockServer=server;
 const origin=new Date('2027-02-20T10:00:00.000Z');
 const deadline=new Date('2027-02-20T10:10:00.000Z');
 const respond=(data,status=200)=>new Response(JSON.stringify(data),{status,headers:{'Content-Type':'application/json'}});
 const state=()=>({attempt_id:100,status:server.final?'submitted':'active',
   exam_id:1,mock_test_id:2,mock_test_version_id:3,
   started_at:origin.toISOString(),server_now:origin.toISOString(),deadline_at:deadline.toISOString(),last_position:1,
   counts:{answered:0,explicit_skip:server.selected==='E'?1:0,blank:server.selected===null?1:0,not_visited:0,marked:0},
   palette:[{position:1,status:server.selected==='E'?'explicit_skip':'blank',marked_for_review:false,
   selected_label:server.selected,response_revision:server.revision,client_sequence:server.seq}]});
 window.fetch=async (url,opts={})=>{
   const p=String(url),m=opts.method||'GET';
   if(p.endsWith('/exams/police/mocks/2/attempts')&&m==='POST')return respond({ok:true,data:state()},201);
   if(p.endsWith('/attempts/100')&&m==='GET')return respond({ok:true,data:state()});
   if(p.endsWith('/attempts/100/heartbeat')&&m==='POST')return respond({ok:true,data:{status:server.final?'submitted':'active',server_now:origin.toISOString(),deadline_at:deadline.toISOString()}});
   if(p.endsWith('/attempts/100/questions/1')&&m==='GET'){
     if(server.final)return respond({ok:false,error:'ATTEMPT_NOT_ACTIVE'},410);
     return respond({ok:true,data:{position:1,total_questions:1,stem_hi:'25 का 20 प्रतिशत?',effective_difficulty:'medium',media:[],
       options:['A','B','C','D','E'].map(label=>({label,role:label==='E'?'decline_to_attempt':'answer',
         text_hi:label==='E'?'प्रश्न नहीं करना चाहता':'विकल्प '+label,media_asset_id:null})),
       saved:{selected_label:server.selected,marked_for_review:false,revision:server.revision,client_sequence:server.seq}}});
   }
   if(p.endsWith('/attempts/100/responses/1')&&m==='PUT'){
     const data=JSON.parse(opts.body);
     if(server.forceConflict){server.forceConflict=false;server.selected='E';server.revision+=1;server.seq+=1;
       return respond({ok:false,error:'STALE_RESPONSE_REVISION',recoverable:true,current:{position:1,selected_label:'E',marked_for_review:false,
         revision:server.revision,client_sequence:server.seq,response_state:'explicit_skip',attempt_status:'active'}},409);}
     if(data.expected_revision!==server.revision)return respond({ok:false,error:'STALE_RESPONSE_REVISION'},409);
     server.selected=data.selected_label;server.revision++;server.seq=data.client_sequence;
     return respond({ok:true,data:{attempt_id:100,position:1,selected_label:server.selected,response_state:server.selected==='E'?'explicit_skip':'blank',
       marked_for_review:false,revision:server.revision,client_sequence:server.seq,server_saved_at:origin.toISOString()}});
   }
   if(p.endsWith('/attempts/100/submit')&&m==='POST'){server.final=true;return respond({ok:true,data:state()});}
   return respond({ok:false,error:'UNMOCKED '+m+' '+p},404);
 };
 window.confirm=()=>true;
})();'''
async def main():
  output=[]
  async with async_playwright() as p:
    browser=await p.chromium.launch(headless=True,executable_path=__import__('shutil').which('chromium') or __import__('shutil').which('chromium-browser'),args=['--no-sandbox','--disable-dev-shm-usage'])
    for width in (320,360,390,768,1024,1440):
      page=await browser.new_page(viewport={'width':width,'height':840})
      errors=[]
      page.on('pageerror',lambda e:errors.append(str(e)))
      await page.set_content(html,wait_until='domcontentloaded')
      await page.add_script_tag(content=mock)
      await page.add_script_tag(content=script)
      await page.locator('#exam').fill('police')
      await page.locator('#mock').fill('2')
      await page.locator('#token').fill('dummy-test-token')
      await page.locator('#start').click()
      await page.locator('#qindex').wait_for(state='visible')
      await page.locator('.option').last.click()
      await page.wait_for_function('document.querySelector("#saveState").textContent.includes("Saved on server")')
      is_skip=await page.locator('#skipped').inner_text()
      assert is_skip=='1',(width,is_skip)
      # Verify client-side deadline display is monotonic despite wall-clock manipulation
      before=await page.locator('#time').inner_text()
      await page.evaluate('Date.now=()=>Date.parse("2028-01-01T00:00:00Z")')
      await page.wait_for_timeout(2500)
      after=await page.locator('#time').inner_text()
      assert before.startswith('00:09') or before.startswith('00:10'),(width,before)
      assert after.startswith('00:09'),(width,after)
      # Simulate conflict: newer server event wins. Client must NOT automatically overwrite.
      await page.evaluate('window.__mockServer.forceConflict=true')
      await page.locator('#clear').click()
      await page.wait_for_function('document.querySelector("#saveState").textContent.includes("your change was NOT applied")')
      current=await page.locator('.option.active strong').inner_text()
      assert current=='E',(width,current)
      assert (await page.locator('#skipped').inner_text())=='1'
      await page.locator('#submit').click()
      await page.wait_for_function('document.querySelector("#saveState").textContent.includes("Submitted")')
      assert await page.locator('#next').is_disabled()
      assert await page.locator('.pnum').first.is_disabled()
      scroll=await page.evaluate('({total:document.documentElement.scrollWidth,visible:document.documentElement.clientWidth})')
      assert scroll['total']<=scroll['visible']+1,(width,scroll)
      assert not errors,(width,errors)
      output.append({'viewport':width,'started':True,'explicit_skip':True,'clock_monotonic':True,'conflict_recovered':True,'submitted':True,'no_overflow':True,'js_errors':0})
      if width==390:await page.screenshot(path=str(root.parent/'reports/screenshots/part07_player_390.png'),full_page=True)
      await page.close()
    await browser.close()
  print(json.dumps(output,indent=2))
asyncio.run(main())
