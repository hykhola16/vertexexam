from playwright.sync_api import sync_playwright
from urllib.parse import urlsplit
from pathlib import Path
import os
payloads=[]
errors=[]
mock=dict(id=9,test_type='subject',status='published',name_en='Math',revision=1,allocations=[dict(exam_subject_id=2,question_count=10,difficulty='medium')],blueprint=dict(question_count=10))
def respond(route):
    path=urlsplit(route.request.url).path
    if path.startswith('/api/v1/'):
        method=route.request.method
        data=[]
        if path.endswith('password'):data={'access_token':'dev-placeholder'}
        elif path.endswith('/exams'):data=dict(data=[dict(slug='cet',name_en='CET',status='published')])
        elif path.endswith('/subjects'):data=[dict(id=2,name_en='Math',code='M')]
        elif path.endswith('/mocks'):data=dict(data=[mock] if mock else [])
        elif method!='GET':
            body=route.request.post_data_json
            payloads.append((method,path,body))
            assert body['expected_revision']==mock['revision']
            if path.endswith('/publish'):
                return route.fulfill(json={'data':dict(version=1,unchanged=True)})
            mock['revision']+=1
            if method=='DELETE':
                if body['permanent']:mock.clear()
                else:mock['status']='archived'
            elif method=='PUT':mock.update(body)
            elif path.endswith('/restore'):mock['status']='published'
        elif path.endswith('/9'):data=mock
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
 page.goto('https://vertex.test/mock-builder-admin.html')
 for k,v in [('api','https://vertex.test'),('identifier','example'),('password','test-fixture')]:page.fill('[name='+k+']',v)
 page.click('#login-form button')
 page.on('dialog',lambda d:d.accept('DELETE') if d.type=='prompt' else d.accept())
 page.select_option('#exam-select','cet')
 page.select_option('#mock-select','9')
 page.fill('#blueprint-form [name=name_en]','Edited')
 assert not page.locator('.a-category,.a-concept').count()
 page.click('#blueprint-form [type=submit]')
 page.wait_for_function('document.querySelector("#mock-title").textContent==="Edited"')
 assert payloads[0][1].endswith('/9/blueprint') and payloads[0][2]['allocations'][0]['exam_micro_concept_id'] is None
 page.click('[data-tab=validate]')
 page.click('#publish-mock')
 page.wait_for_function('document.querySelector("#notice").textContent.includes("No changes")')
 assert mock['revision']==2 and payloads[-1][1].endswith('/9/publish')
 def trash():
    page.click('#delete-mock')
    page.wait_for_function('document.querySelector("#notice").textContent.includes("moved")')
    page.select_option('#mock-folder','trash')
    page.select_option('#mock-select','9')
    page.wait_for_selector('#restore-mock')
    assert not page.locator('#view').is_visible()
 trash()
 page.click('#restore-mock')
 page.wait_for_selector('#delete-mock')
 trash()
 page.click('#purge-mock')
 page.wait_for_function('document.querySelector("#notice").textContent.includes("permanently")')
 assert not mock and not errors,errors
 print('PASS mock edit, subject-only allocation, trash, restore and permanent delete')
 b.close()
