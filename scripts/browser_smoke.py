#!/usr/bin/env python3
"""Playwright + installed Chromium optional test for static responsive Part 01 preview.
Does not claim production web/admin E2E success.
"""
from pathlib import Path
import json,sys,threading,http.server,socketserver,functools
ROOT=Path(__file__).resolve().parents[1]
try:
 from playwright.sync_api import sync_playwright
except ImportError:
 print('SKIP browser smoke: playwright not installed')
 sys.exit(0)
output=ROOT/'previews';output.mkdir(exist_ok=True)
errors=[];observations=[]
handler=functools.partial(http.server.SimpleHTTPRequestHandler,directory=str(ROOT/'web'))
server=socketserver.TCPServer(('127.0.0.1',0),handler)
server.daemon_threads=True
thread=threading.Thread(target=server.serve_forever,daemon=True)
thread.start()
local_url=f'http://127.0.0.1:{server.server_address[1]}/'
try:
    with sync_playwright() as p:
     browser=p.chromium.launch(headless=True,executable_path='/usr/bin/chromium',args=['--no-sandbox'])
     for width in [320,360,393,430,768,1024,1280,1440,1920]:
      page=browser.new_page(viewport={'width':width,'height':860},device_scale_factor=1)
      page.goto(local_url)
      for section in ['student','admin','auth']:
       page.locator(f'.switch[data-view="{section}"]').click()
       dimensions=page.evaluate("() => ({width: document.documentElement.clientWidth, body: document.documentElement.scrollWidth, height: document.body.scrollHeight})")
       ok=dimensions['body']<=dimensions['width']+2
       observations.append({'width':width,'section':section,'documentWidth':dimensions['body'],'viewport':dimensions['width'],'pass':ok})
       if not ok:errors.append(f'{width}px {section} overflows: {dimensions}')
       if (width,section) in [(1440,'student'),(393,'student'),(1440,'admin'),(393,'admin'),(393,'auth')]:
        page.screenshot(path=str(output/f'{section}_{width}.png'),full_page=True)
      if width==393:
       page.locator('.switch[data-view="admin"]').click()
       page.locator('.menu-toggle').click()
       if page.locator('.admin-sidebar').get_attribute('class').find('open')<0:errors.append('mobile drawer did not open')
       page.keyboard.press('Escape')
       if 'open' in page.locator('.admin-sidebar').get_attribute('class'):errors.append('mobile drawer did not close on Escape')
       page.locator('.theme-toggle').click()
       if 'theme-dark' not in page.locator('body').get_attribute('class'):errors.append('theme toggle did not apply dark')
      page.close()
     browser.close()
except Exception as exc:
    detail = str(exc)
    if "ERR_BLOCKED_BY_ADMINISTRATOR" in detail:
        print("SKIP: Chromium network and local-file navigation blocked by environment policy")
        report = {"status":"blocked_by_environment","reason":"ERR_BLOCKED_BY_ADMINISTRATOR","checks":observations,"errors":[],"browser_verified":False}
        (ROOT/"reports").mkdir(exist_ok=True)
        (ROOT/"reports/browser_smoke.json").write_text(json.dumps(report,indent=2))
        server.shutdown()
        sys.exit(0)
    server.shutdown()
    raise
server.shutdown()
report={'checks':observations,'errors':errors,'chromium':True,'note':'static foundation preview only; production browser zoom automation is Part 12/13/16'}
(ROOT/'reports').mkdir(exist_ok=True)
(ROOT/'reports/browser_smoke.json').write_text(json.dumps(report,indent=2))
print('browser checks:',len(observations),'errors:',len(errors))
for err in errors:print('FAIL:',err)
sys.exit(1 if errors else 0)
