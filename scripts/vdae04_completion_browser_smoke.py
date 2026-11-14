import asyncio,json,base64,subprocess,os
from pathlib import Path
from playwright.async_api import async_playwright
PROJECT=Path(__file__).resolve().parent.parent
ROOT=PROJECT/'backend/public'
PHP=r'''require 'app/Services/DynamicApp/BuilderPresentation.php'; require 'app/Services/DynamicApp/BuilderCatalog.php'; echo json_encode(\App\Services\DynamicApp\BuilderCatalog::screens(),JSON_UNESCAPED_UNICODE);'''
CATALOG=json.loads(subprocess.check_output(['php','-r',PHP],cwd=PROJECT/'backend'))
HOME=json.loads((PROJECT/'backend/resources/vdae/home_default.json').read_text())
OUTPUT=Path(os.environ.get('VDAE04_TEST_OUTPUT',str(PROJECT/'docs/vdae')))
OUTPUT.mkdir(parents=True,exist_ok=True)
ONE_BY_ONE_PNG=base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO3/qWkAAAAASUVORK5CYII=')
state={'home':HOME,'homeRevision':0,'screens':{},'revisions':{},'templates':[],'media':[], 'version':0}

def default_doc(id):
 spec=next(s for s in CATALOG if s['screenId']==id)
 widgets=[]
 for w in spec['widgets']:
  widgets.append({'id':w['id'],'visible':True,'content':{'titleHi':w['label'],'titleEn':w['label'],'subtitleHi':'','subtitleEn':''},
      'style':{'variant':'card','accent':'primary','density':'balanced','align':'start','paddingDp':12,'radiusDp':12},
      'visibilityRule':{'audience':'all','device':'all','language':'all'},'dataSource':'sample','mediaId':None})
 return {'schemaVersion':2,'screenId':id,'settings':{o['key']:o['default'] for o in spec['options']},'widgets':widgets}

async def main():
 async with async_playwright() as p:
  binary=os.environ.get('CHROMIUM_BIN','/usr/bin/chromium')
  opts={'headless':True,'args':['--no-sandbox']}
  if Path(binary).is_file():opts['executable_path']=binary
  browser=await p.chromium.launch(**opts)
  page=await browser.new_page(viewport={'width':1536,'height':940})
  errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
  async def handler(route):
   path=route.request.url.split('/api/v1/')[-1];data={};method=route.request.method
   if path=='admin/me':data={'permissions':['dynamic_app.read','dynamic_app.manage','dynamic_app.publish'],'name':'Completion QA'}
   elif path=='admin/dynamic-app/builder/catalog':data={'screens':CATALOG}
   elif path=='admin/dynamic-app/builder/media':
    if method=='POST':
     item={'id':7,'display_name':'Test banner','byte_count':len(ONE_BY_ONE_PNG),'pixel_width':1,'pixel_height':1}
     state['media'].append(item);data={'id':7,'name':'Test banner','status':'private_design_asset_only'}
    else:data={'media':state['media'],'publishable':False}
   elif path=='admin/dynamic-app/builder/media/7/image':
    await route.fulfill(status=200,content_type='image/png',body=ONE_BY_ONE_PNG);return
   elif path=='admin/dynamic-app/builder/templates':
    if method=='POST':
     item={'id':1,'name':route.request.post_data_json['name'],'style':route.request.post_data_json['style']}
     state['templates'].append(item);data=item
    else:data={'templates':state['templates'],'publishable':False}
   elif path.startswith('admin/dynamic-app/builder/templates/'):data={'archived':True}
   elif path=='admin/dynamic-app/screens/HOME':data={'document':state['home'],'draftRevision':state['homeRevision'],'revisions':[],'currentReleaseVersion':state['version']}
   elif path.startswith('admin/dynamic-app/builder/screens/'):
    id=path.split('/')[4]
    if method=='PUT':
     doc=route.request.post_data_json['document'];state['screens'][id]=doc;state['revisions'][id]=state['revisions'].get(id,0)+1
     data={'revision':state['revisions'][id],'screenId':id}
    elif '/revisions/' in path:data={'document':state['screens'][id]}
    else:data={'document':state['screens'].get(id,default_doc(id)),'revision':state['revisions'].get(id,0),'history':[], 'publishable':False}
   elif path=='admin/dynamic-app/validate':data={'valid':True,'bytes':2200,'sha256':'abcde1234567890'}
   elif path=='admin/dynamic-app/releases':data={'releases':[],'activeReleaseVersion':0}
   else:data={'unexpected':path}
   await route.fulfill(content_type='application/json',body=json.dumps({'ok':True,'data':data},ensure_ascii=False))
  await page.route('**/api/v1/**',handler)
  await page.set_content((ROOT/'app-builder-admin.html').read_text())
  await page.add_style_tag(content=(ROOT/'assets/app-builder-admin.css').read_text())
  await page.add_script_tag(content=(ROOT/'assets/app-builder-admin.js').read_text())
  await page.evaluate("window.postMessage({type:'vertex-admin-session-v1',base:'https://mock.vertexexam.local',token:'TEST_ADMIN_TOKEN_COMPLETION_12345'},'*')")
  await page.wait_for_selector('#studio:not([hidden])')
  assert await page.locator('#screen-count').inner_text()=='28 / 28'
  await page.locator('button.screen-button').filter(has_text='Weakness Intelligence').click()
  await page.wait_for_selector('[data-widget-content="titleHi"]')
  await page.locator('[data-widget-content="titleHi"]').fill('कमजोर टॉपिक्स')
  assert 'कमजोर टॉपिक्स' in await page.locator('#phone-content').inner_text()
  await page.locator('#tab-design').click()
  await page.locator('select[data-widget-style="variant"]').select_option('outlined')
  await page.locator('select[data-widget-style="accent"]').select_option('teal')
  await page.locator('#tab-data').click()
  await page.locator('select[data-widget-source]').select_option('weakness_summary')
  await page.locator('select[data-widget-rule="audience"]').select_option('premium')
  assert await page.locator('#phone-content [data-widget="weak_topics"]').count()==0
  await page.locator('[data-audience="premium"]').click()
  assert await page.locator('#phone-content [data-widget="weak_topics"]').count()==1
  await page.locator('#tab-compare').click()
  assert 'weak_topics' in await page.locator('#inspector-content').inner_text()
  await page.screenshot(path=str(OUTPUT/'VDAE_SDUI04_Completion_Advanced_Weakness_Preview.png'),full_page=True)
  await page.locator('#save').click()
  await page.wait_for_timeout(200)
  assert state['screens']['WEAKNESS']['schemaVersion']==2
  assert state['screens']['WEAKNESS']['widgets'][0]['dataSource']=='weakness_summary'
  assert state['screens']['WEAKNESS']['widgets'][0]['style']['accent']=='teal'
  await page.locator('button[data-view="templates"]').click()
  await page.wait_for_selector('#new-template-name')
  await page.locator('#new-template-name').fill('My Weakness Card')
  await page.locator('#new-template-save').click()
  await page.wait_for_timeout(240)
  assert len(state['templates'])==1
  await page.locator('button[data-view="media"]').click()
  await page.wait_for_selector('#builder-image-file')
  await page.locator('#builder-image-file').set_input_files({'name':'demo.png','mimeType':'image/png','buffer':ONE_BY_ONE_PNG})
  await page.locator('#upload-builder-image').click()
  await page.wait_for_timeout(250)
  assert len(state['media'])==1
  await page.locator('button[data-view="screens"]').click()
  await page.locator('#tab-data').click()
  await page.locator('select[data-widget-media]').select_option('7')
  await page.wait_for_timeout(200)
  assert await page.locator('#phone-content [data-media-preview="7"]').count()==1
  await page.locator('#save').click()
  await page.wait_for_timeout(200)
  assert state['screens']['WEAKNESS']['widgets'][0]['mediaId']==7
  await page.locator('button.screen-button').filter(has_text='Mock / Live Player').click()
  await page.locator('#tab-data').click()
  assert await page.locator('select[data-widget-rule="audience"]').count()==0
  assert await page.locator('select[data-setting="accent"]').count()==1
  assert 'only this approved theme' in (await page.locator('#inspector-content').inner_text()).lower()
  await page.screenshot(path=str(OUTPUT/'VDAE_SDUI04_Completion_Player_Safety_Preview.png'),full_page=True)
  assert not errors,errors
  print(json.dumps({'checks':16,'status':'PASS','errors':errors,'templateCount':len(state['templates']),'mediaCount':len(state['media'])},indent=2))
  await browser.close()
asyncio.run(main())
