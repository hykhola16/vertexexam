#!/usr/bin/env python3
"""Browser-only mock API smoke: proves admin Preview Code workflow UI, NOT real Laravel auth."""
import asyncio,json,subprocess
from pathlib import Path
from playwright.async_api import async_playwright
ROOT=Path(__file__).resolve().parent.parent
CATALOG=json.loads(subprocess.check_output(['php','-r',
 "require 'app/Services/DynamicApp/BuilderPresentation.php'; require 'app/Services/DynamicApp/BuilderCatalog.php'; echo json_encode(\\App\\Services\\DynamicApp\\BuilderCatalog::screens(), JSON_UNESCAPED_UNICODE);"],cwd=ROOT/'backend'))
HOME=json.loads((ROOT/'backend/resources/vdae/home_default.json').read_text())
ISSUED='VDAE-'+'a'*32
async def main():
 async with async_playwright() as play:
  opts={'headless':True,'args':['--no-sandbox']}
  if Path('/usr/bin/chromium').exists():opts['executable_path']='/usr/bin/chromium'
  browser=await play.chromium.launch(**opts)
  page=await browser.new_page(viewport={'width':1500,'height':900})
  errors=[];calls=[]
  page.on('pageerror',lambda e:errors.append(str(e)))
  async def respond(route):
   uri=route.request.url
   part=uri.split('/api/v1/')[-1]
   if part=='admin/me':data={'permissions':['dynamic_app.read','dynamic_app.manage','dynamic_app.publish']}
   elif part=='admin/dynamic-app/builder/catalog':data={'screens':CATALOG}
   elif part=='admin/dynamic-app/builder/media':data={'media':[]}
   elif part=='admin/dynamic-app/screens/HOME':data={'document':HOME,'draftRevision':1,'currentReleaseVersion':0,'revisions':[]}
   elif part=='admin/dynamic-app/preview/issue':
    calls.append(route.request.post_data_json)
    data={'code':ISSUED,'screenId':'HOME','draftRevision':1,'expiresAt':'2026-11-12T14:00:00+05:30'}
   else: data={}
   await route.fulfill(content_type='application/json',body=json.dumps({'ok':True,'data':data},ensure_ascii=False))
  await page.route('**/api/v1/**',respond)
  public=ROOT/'backend/public'
  await page.set_content((public/'app-builder-admin.html').read_text())
  await page.add_style_tag(content=(public/'assets/app-builder-admin.css').read_text())
  await page.add_script_tag(content=(public/'assets/app-builder-admin.js').read_text())
  await page.evaluate("window.postMessage({type:'vertex-admin-session-v1',base:'https://test.vertexexam.invalid',token:'MOCK_AUTH_TOKEN_1234567890'},'*')")
  await page.wait_for_selector('#studio:not([hidden])')
  assert await page.locator('#preview-ticket').is_enabled()
  await page.locator('#preview-ticket').click()
  await page.wait_for_selector('#preview-code-dialog[open]')
  assert await page.locator('#preview-secret').input_value()==ISSUED
  assert calls==[{'screenId':'HOME'}]
  await page.locator('#preview-code-close').click()
  assert await page.locator('#preview-secret').input_value()==''
  assert await page.locator('#preview-code-dialog[open]').count()==0
  assert not errors,errors
  print(json.dumps({'status':'PASS','checks':5,'pageErrors':errors,'previewCodeIssuedCalls':len(calls)}))
  await browser.close()
asyncio.run(main())
