#!/usr/bin/env python3
"""V4 Admin workflow in Chromium against mock API; not real Laravel/device verification."""
import asyncio,json,subprocess
from pathlib import Path
from playwright.async_api import async_playwright
ROOT=Path(__file__).resolve().parents[1]
CATALOG=json.loads(subprocess.check_output(['php','-r',
 "require 'app/Services/DynamicApp/BuilderPresentation.php';require 'app/Services/DynamicApp/BuilderCatalog.php';echo json_encode(\\App\\Services\\DynamicApp\\BuilderCatalog::screens());"],cwd=ROOT/'backend'))
HOME=json.loads((ROOT/'backend/resources/vdae/home_default.json').read_text())
S={'version':0,'drafts':{},'revisions':{},'published':{},'issued':[],'publishCalls':[]}
def default(id):
 s=next(item for item in CATALOG if item['screenId']==id)
 return {'schemaVersion':2,'screenId':id,'settings':{o['key']:o['default'] for o in s['options']},
    'widgets':[{'id':w['id'],'visible':True,
        'content':{'titleHi':w['label'],'titleEn':w['label'],'subtitleHi':'','subtitleEn':''},
        'style':{'variant':'card','accent':'primary','density':'balanced','align':'start','paddingDp':12,'radiusDp':12},
        'visibilityRule':{'audience':'all','device':'all','language':'all'},'dataSource':'sample','mediaId':None} for w in s['widgets']]}
async def main():
 async with async_playwright() as playwright:
  opts={'headless':True,'args':['--no-sandbox']}
  if Path('/usr/bin/chromium').exists():opts['executable_path']='/usr/bin/chromium'
  browser=await playwright.chromium.launch(**opts)
  page=await browser.new_page(viewport={'width':1536,'height':900})
  errors=[];page.on('pageerror',lambda err:errors.append(str(err)))
  async def handle(route):
   path=route.request.url.split('/api/v1/')[-1];method=route.request.method
   data={}
   if path=='admin/me':data={'permissions':['dynamic_app.read','dynamic_app.manage','dynamic_app.publish']}
   elif path=='admin/dynamic-app/builder/catalog':data={'screens':CATALOG}
   elif path=='admin/dynamic-app/builder/media':data={'media':[]}
   elif path=='admin/dynamic-app/screens/HOME':data={'document':HOME,'draftRevision':0,'revisions':[],'currentReleaseVersion':0}
   elif path.startswith('admin/dynamic-app/builder/screens/'):
    id=path.split('/')[4]
    if method=='PUT':
     S['drafts'][id]=route.request.post_data_json['document'];S['revisions'][id]=S['revisions'].get(id,0)+1
     data={'revision':S['revisions'][id]}
    else:data={'document':S['drafts'].get(id,default(id)),'revision':S['revisions'].get(id,0),'history':[]}
   elif path.startswith('admin/dynamic-app/builder/presentations/'):
    parts=path.split('/');id=parts[4];action=parts[-1]
    if method=='POST' and action=='validate':data={'valid':True,'bytes':1000,'sha256':'a'*64}
    elif method=='POST' and action=='publish':
     S['version']+=1;S['published'][id]=S['revisions'][id];S['publishCalls'].append(id)
     data={'activeReleaseVersion':S['version'],'screenId':id}
    else:data={'screenId':id,'activeReleaseVersion':S['version'],
                'publishedRevision':S['published'].get(id),'presentationOnly':True}
   elif path=='admin/dynamic-app/preview/issue':
    S['issued'].append(route.request.post_data_json['screenId'])
    data={'screenId':S['issued'][-1],'code':'VDAE-'+'a'*32,
        'expiresAt':'2026-11-12T16:00:00+05:30','draftRevision':1}
   else:data={}
   await route.fulfill(content_type='application/json',body=json.dumps({'ok':True,'data':data},ensure_ascii=False))
  await page.route('**/api/v1/**',handle)
  public=ROOT/'backend/public'
  await page.set_content((public/'app-builder-admin.html').read_text())
  await page.add_style_tag(content=(public/'assets/app-builder-admin.css').read_text())
  await page.add_script_tag(content=(public/'assets/app-builder-admin.js').read_text())
  await page.evaluate("window.postMessage({type:'vertex-admin-session-v1',base:'https://test.vertexexam.invalid',token:'MOCK_AUTH_TOKEN_1234567890'},'*')")
  await page.wait_for_selector('#studio:not([hidden])')
  await page.locator('button.screen-button').filter(has_text='Weakness Intelligence').click()
  await page.wait_for_selector('[data-widget-content="titleHi"]')
  await page.locator('[data-widget-content="titleHi"]').fill('कमजोर विषय')
  await page.locator('#tab-data').click()
  await page.locator('select[data-widget-source]').select_option('weakness_summary')
  await page.locator('#save').click()
  await page.wait_for_timeout(200)
  assert S['drafts']['WEAKNESS']['widgets'][0]['dataSource']=='weakness_summary'
  assert await page.locator('#preview-ticket').is_enabled()
  await page.locator('#preview-ticket').click()
  await page.wait_for_selector('#preview-code-dialog[open]')
  assert S['issued']==['WEAKNESS']
  await page.locator('#preview-code-close').click()
  await page.locator('#publish').click()
  await page.wait_for_selector('#confirm-dialog[open]')
  await page.locator('#dialog-reason').fill('Approved weakness widget V4 test')
  await page.locator('#dialog-confirm').click()
  await page.wait_for_timeout(300)
  assert 'WEAKNESS' in S['publishCalls']
  await page.locator('button.screen-button').filter(has_text='Mock / Live Player').click()
  await page.wait_for_selector('select[data-setting="accent"]')
  assert await page.locator('select[data-widget-rule="audience"]').count()==0
  await page.locator('select[data-setting="accent"]').select_option('teal')
  await page.locator('#save').click()
  await page.wait_for_timeout(200)
  assert S['drafts']['PLAYER']['settings']['accent']=='teal'
  await page.locator('#publish').click()
  await page.wait_for_selector('#confirm-dialog[open]')
  await page.locator('#dialog-reason').fill('Approved protected player theme only')
  await page.locator('#dialog-confirm').click()
  await page.wait_for_timeout(300)
  assert S['publishCalls']==['WEAKNESS','PLAYER']
  assert not errors,errors
  print(json.dumps({'status':'PASS','checks':12,'issued':S['issued'],'published':S['publishCalls'],'pageErrors':errors}))
  await browser.close()
asyncio.run(main())
