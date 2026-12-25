"""Run the local Test Center UI against deterministic API fixtures."""
import os
from pathlib import Path
from urllib.parse import urlsplit,parse_qs
from playwright.sync_api import sync_playwright,expect

web=Path(__file__).resolve().parents[1]/'web'
exams=[dict(slug='cet',id=1,name_hi='सीईटी',name_en='CET',version=2,logo_id=4),
       dict(slug='police',id=2,name_hi='पुलिस',name_en='Police',version=1,logo_id=2)]
errors=[]
writes=[]
queries=[]

def serve(route):
    url=urlsplit(route.request.url)
    if not url.path.startswith('/api/v1/'):
        f=web/url.path.lstrip('/')
        if f.is_file() and web in f.resolve().parents:
            return route.fulfill(path=f)
        return route.abort()
    key=url.path[8:]
    params=parse_qs(url.query)
    if route.request.method!='GET' and key!='auth/browser/restore':
        writes.append((key,route.request.post_data_json))
    me={'name':'Student','address_completed':True,'locale':lang,'exam_preferences':['cet']}
    if key=='auth/browser/restore': data={'access_token':'student-example'}
    elif key=='auth/me': data=me
    elif key=='auth/exam-preferences': data=dict(me,exam_preferences=['police'])
    elif key=='exams': data=exams
    elif key=='billing/entitlement':data={'premium':False}
    elif key.endswith('/practice/modes'):
        data=dict(billing_access=dict(premium=False,free_practice_remaining=30),modes=[dict(key=k) for k in ['weakness','subject','topic']],subjects=[dict(id=i,name_en=str(i)) for i in [1,2]],topics=[dict(id=i*10,subject_id=i,name_en=str(i)) for i in [1,2]])
    elif key.endswith('/practice/sessions'):return route.fulfill(status=422,json={'message':'fixture stop'})
    elif key.endswith('/syllabus'): data=dict(syllabus=dict(exam=exams[1],subjects=[dict(id=i,name_en=str(i),masters=[dict(categories=[dict(id=i*10,name_en="Topic "+str(i))])]) for i in [1,2]]),version=1)
    elif key.endswith('/mocks'):
        queries.append((key,params))
        if params.get('q')==['error']:return route.fulfill(status=503,json={'message':'offline'})
        paid=params.get('type')==['expert']
        rows=[dict(id=15,type='expert' if paid else 'full',is_free=not paid,name_en='Practice paper',name_hi='अभ्यास पत्र',question_count=20,duration_seconds=1200)]
        if params.get('type')==['full']:
            rows=[dict(rows[0],attempt_id=70,attempt_state='resume'),dict(rows[0],id=16,attempt_id=71,attempt_state='completed')]
        data={'data':[] if params.get('q')==['none'] else rows,'current_page':int(params['page'][0]),'last_page':2}
    elif key=='exams/police/mocks/15/instructions':data={'test_id':15,'version_id':4,'question_count':20,'duration_seconds':1200,'marks':{}}
    elif key=='exams/police/mocks/15/attempts': return route.fulfill(status=422,json={'message':'fixture stop'})
    else: errors.append(key);data={}
    route.fulfill(json={'data':data})

with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=os.getenv('CHROMIUM_PATH'),args=['--disable-gpu'])
    page=browser.new_page()
    page.route('**/*',serve)
    page.on('pageerror',lambda e:errors.append(str(e)))
    page.set_default_timeout(4000)
    def btn(action):
        return page.locator('[data-center="'+action+'"]').first
    def load():
        page.goto('https://vertex.test/student.html?run='+str(len(queries))+'#/test-center')
        btn('instructions').wait_for()
    for width in (320,390,768,1366):
        page.set_viewport_size(dict(width=width,height=820))
        for lang in ('hi','en'):
            writes.clear()
            load()
            assert not page.locator('#main .pagehead, #main h1').count()
            assert page.locator('.tc-types button').count()==5
            assert page.locator('.mobile-bottom a.active').get_attribute('href')=='#/test-center'
            assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),width
            page.locator('[data-action=theme]').click()
            btn('instructions').wait_for()
            assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
            assert page.locator('.tc-target strong').text_content()==('CET' if lang=='en' else 'सीईटी')
            page.locator('#tc input').fill('पुलिस')
            btn('instructions').wait_for()
            assert queries[-1][1]['q']==['पुलिस']
            assert page.locator('.tc-exams article').count()==1
            btn('browse').click()
            btn('instructions').wait_for()
            assert queries[-1][0]=='student/exams/police/mocks' and not writes
            page.locator('[data-id=full]').click()
            btn('resume').wait_for()
            assert btn('resume').get_attribute('data-id')=='70' and btn('result').get_attribute('data-id')=='71'
            page.locator('[data-id=subject]').click()
            page.select_option('#tc-subject','1')
            btn('instructions').wait_for()
            assert not page.locator('#tc-topic').count()
            assert queries[-1][1]['subject_id']==['1'] and 'topic_id' not in queries[-1][1]
            page.locator('[data-id=topic]').click()
            page.select_option('#tc-subject','1')
            assert page.locator('#tc-topic option').count()==2
            page.select_option('#tc-topic','10')
            btn('instructions').wait_for()
            assert queries[-1][1]['topic_id']==['10']
            page.select_option('#tc-subject','2')
            assert page.locator('#tc-topic').input_value()=='' and not page.locator('#tc-topic option[value="10"]').count()
            btn('live').click()
            btn('instructions').wait_for()
            assert queries[-1][1]['mode']==['live']
            page.locator('[data-id=expert]').click()
            btn('unlock').wait_for()
            assert not btn('instructions').count()
            btn('mock').click()
            btn('instructions').wait_for()
            btn('next').click()
            btn('previous').wait_for()
            assert queries[-1][1]['page']==['2']
            page.locator('#tc input').fill('none')
            expect(page.locator('.tc-results')).to_contain_text('No matching' if lang=='en' else 'कोई प्रकाशित')
            page.locator('#tc input').fill('error')
            btn('retry').wait_for()
            page.locator('#tc input').fill('')
            btn('instructions').click()
            page.locator('#instruction-consent').check()
            page.locator('[data-action=start-mock]').click()
            page.wait_for_timeout(100)
            assert writes==[('exams/police/mocks/15/attempts',{'selected_exam_slug':'police','instruction_version_id':4,'instructions_accepted':True})],writes
            load()
            btn('target').click()
            expect(page.locator('.tc-target strong')).to_have_text('Police' if lang=='en' else 'पुलिस')
            assert writes[-1]==('auth/exam-preferences',{'exam_slug':'police'})
            page.locator('a[href="#/syllabus/police"]').click()
            page.locator('.vx-syllabus-tree').wait_for()
            if width==390:
                page.goto('https://vertex.test/student.html?practice='+lang+'#/practice')
                form=page.locator('#practice-form')
                form.wait_for()
                mode=form.locator('[name=mode]')
                subject=form.locator('[name=subject_id]')
                topic=form.locator('[name=topic_id]')
                assert mode.input_value()=='subject' and not topic.is_visible()
                subject.select_option('1')
                mode.select_option('topic')
                topic.select_option('10')
                subject.select_option('2')
                assert topic.input_value()=='' and topic.locator('option').count()==2
                topic.select_option('20')
                mode.select_option('subject')
                assert not topic.is_visible() and topic.is_disabled()
                with page.expect_request('**/practice/sessions') as req:
                    form.locator('button[type=submit]').click()
                body=req.value.post_data_json
                assert body['subject_id']==2 and 'topic_id' not in body
            print('PASS',width,lang)
    browser.close()
    assert not errors,errors
