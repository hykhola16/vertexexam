from playwright.sync_api import sync_playwright
from pathlib import Path
from bs4 import BeautifulSoup
import json
ROOT=Path(__file__).resolve().parents[2]
html=(ROOT/'web/gsm/register.html').read_text(encoding='utf-8')
soup=BeautifulSoup(html,'html.parser')
for t in soup.select('script,link[rel="stylesheet"]'):t.decompose()
for t in soup.select('img'):t.decompose()
css=(ROOT/'web/gsm/assets/gsm.css').read_text(encoding='utf-8')+(ROOT/'web/assets/unified-footer.css').read_text(encoding='utf-8')
style=soup.new_tag('style');style.string=css;soup.head.append(style)
js=(ROOT/'web/gsm/assets/gsm-register.js').read_text(encoding='utf-8')
with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=__import__('shutil').which('chromium') or __import__('shutil').which('google-chrome'),headless=True,args=['--no-sandbox','--disable-dev-shm-usage'])
    report=[]
    for width in [320,390,1280]:
        page=browser.new_page(viewport={'width':width,'height':810},device_scale_factor=1)
        errors=[]
        page.on('pageerror', lambda exc: errors.append(str(exc)))
        page.set_content(str(soup),wait_until='domcontentloaded',timeout=20000)
        page.evaluate('''() => {
        const json = obj=>new Response(JSON.stringify({ok:true,data:obj}),{status:200,headers:{'Content-Type':'application/json'}});
        window.fetch=async u=>{
          const url = new URL(u, 'https://vertexexam.in'); const p=url.pathname;
          if(p.endsWith('/config'))return json({annual_fee_paise:100000,activation_mode:'scheduled'});
          if(p.endsWith('/districts'))return json([{id:1,name:'Jhajjar'},{id:2,name:'Rewari'}]);
          if(p.endsWith('/blocks')){
            const id=url.searchParams.get('district_id');
            await new Promise(r=>setTimeout(r,id==='1'?100:10));
            return json(id==='1'?[{id:11,name:'Badli'}]:[{id:22,name:'Jatusana'},{id:23,name:'Khol'}]);
          }
          if(p.endsWith('/villages')){
            const id=url.searchParams.get('block_id');
            await new Promise(r=>setTimeout(r,id==='22'?100:10));
            return json(id==='22'?[{id:35,name:'Patauda / Khera'}]:[{id:36,name:'Other Group'}]);
          }
          if(p.includes('/groups/'))return json({annual_fee_sponsored:true,coverage_active:true,unlimited_supporters_allowed:true});
          if(p.endsWith('/register'))return json({registration_id:'reg1',access_secret:'a'.repeat(64),amount_paise:100000});
          if(p.endsWith('/checkout'))return json({order_id:'gsm_1',payment_session_id:'sandbox',environment:'sandbox'});
          if(p.includes('/contributions/'))return json({status:'paid',digital_assets_ready:true});
          return new Response('{}',{status:404,headers:{'Content-Type':'application/json'}});
        };
        globalThis.Cashfree=()=>({checkout:async()=>({})});
        }''')
        page.add_script_tag(content=js)
        page.wait_for_function("document.querySelector('#district').options.length > 2",timeout=10000)
        # Old slow district response must not overwrite newest district.
        page.select_option('#district','1')
        page.select_option('#district','2')
        page.wait_for_timeout(210)
        blocks=page.locator('#block option').all_text_contents()
        assert 'Jatusana' in blocks and 'Badli' not in blocks,(width,blocks)
        page.select_option('#block','22');page.select_option('#block','23')
        page.wait_for_timeout(210)
        villages=page.locator('#village option').all_text_contents()
        assert 'Other Group' in villages and 'Patauda / Khera' not in villages,(width,villages)
        page.select_option('#village','36')
        page.wait_for_function("document.querySelector('#additionalSupportBox').hidden===false",timeout=5000)
        assert page.locator('#sponsorshipNote').is_visible()
        w=page.evaluate('document.documentElement.scrollWidth'); assert w<=width+2,(width,w)
        assert not errors,(width,errors)
        report.append({'viewport':width,'dependent_dropdown_stale_response_protection':'PASS','existing_sponsorship_ui':'PASS','horizontal_overflow':False,'page_errors':0})
        if width==390:
            # Optional screenshot capture belongs to the local evidence script, not unit tests.
            pass
        page.close()
    browser.close()
    print(json.dumps(report,ensure_ascii=False,indent=2))
