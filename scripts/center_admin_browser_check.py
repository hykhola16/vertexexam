from playwright.sync_api import sync_playwright
from urllib.parse import urlsplit
from pathlib import Path
import os
payloads=[]
errors=[]
def respond(route):
    path=urlsplit(route.request.url).path
    if path.startswith('/api/v1/'):
        data=[]
        if path.endswith('password'):data={'access_token':'dev-placeholder'}
        if path.endswith('/exams'):data=[dict(id=1,slug='cet',name_en='CET',name_hi='सीईटी',revision=1,status='published',logo_id=4)]
        if route.request.method=='PATCH':payloads.append(route.request.post_data_json)
        return route.fulfill(json={'data':data})
    f=Path(__file__).resolve().parents[1]/'web'/path[1:]
    if f.is_file():return route.fulfill(path=f)
    route.abort()
with sync_playwright() as p:
 b=p.chromium.launch(executable_path=os.getenv('CHROMIUM_PATH'),args=['--disable-gpu'])
 page=b.new_page()
 page.set_default_timeout(3200)
 page.on('pageerror',lambda e:errors.append(str(e)))
 page.route('**/*',respond)
 page.goto('https://vertex.test/exam-syllabus-admin.html')
 for k,v in [('api','https://vertex.test'),('identifier','example'),('password','test-fixture')]:page.fill('[name='+k+']',v)
 page.click('#login-form button')
 page.click('[data-exam=cet]')
 page.click('#edit-exam')
 assert page.locator('input[name=logo_id]:checked').input_value()=='4'
 page.fill('[name=name_hi]','परीक्षा')
 page.check('input[name=logo_id][value="3"]')
 page.click('#save-node')
 page.locator('#editor').wait_for(state='hidden')
 assert payloads[0]['name_hi']=='परीक्षा' and payloads[0]['logo_id']=='3' and not errors
 print('PASS admin Hindi name and logo selection')
 b.close()
