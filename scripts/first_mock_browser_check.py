"""Exercise initial recommendations and short sessions against deterministic API fixtures."""
import os
from pathlib import Path
from urllib.parse import urlsplit
from playwright.sync_api import sync_playwright,expect

root=Path(__file__).resolve().parents[1]/'web'
errors=[]
writes=[]
def serve(route):
    path=urlsplit(route.request.url).path
    if not path.startswith('/api/v1/'):
        f=(root/path.lstrip('/')).resolve()
        return route.fulfill(path=f) if root in f.parents and f.is_file() else route.abort()
    key=path[8:]
    if key=='auth/browser/restore':data={'access_token':'student-example'}
    elif key=='auth/me':data={'name':'Student','address_completed':True,'locale':lang,'exam_preferences':['cet']}
    elif key=='exams':data=[dict(id=1,slug='cet',name_en='CET',name_hi='सीईटी')]
    elif key=='billing/entitlement':data=dict(premium=True)
    elif key.endswith('/practice/modes'):
        data=dict(analysis_stage='initial',weakness_status='ready',refresh_pending=True,
                  billing_access=dict(premium=True),default_questions=20,max_questions=50,
                  modes=[dict(key=k,enabled=k!='weakness',eligible_concepts=0 if k=='weakness' else 4)
                         for k in ('weakness','coverage_gap','subject','topic','smart_mixed')],
                  active_session=dict(id=47,status='paused') if active else None)
    elif key.endswith('/practice/sessions'):
        writes.append(route.request.post_data_json)
        if len(writes)==1:data=dict(available=18,requested=20)
        else:return route.fulfill(status=409,json={'error':'PRACTICE_QUESTION_SHORTAGE'})
    else:
        print(key);errors.append(key)
        return route.abort()
    route.fulfill(json={'data':data})

with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=os.getenv('CHROMIUM_PATH'),args=['--disable-gpu'])
    for lang in ('hi','en'):
        active=False
        writes.clear()
        page=browser.new_page(viewport=dict(width=360,height=800))
        page.set_default_timeout(4500)
        page.on('pageerror',lambda e:errors.append(str(e)))
        page.route('**/*',serve)
        page.goto('https://vertex.test/student.html#/practice')
        form=page.locator('#practice-form')
        expect(form.locator('[name=mode]')).to_have_value('smart_mixed')
        assert form.locator('[name=mode] option[value=weakness]').get_attribute('disabled') is not None
        assert not form.locator('[name=subject_id]').is_visible()
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
        submit=form.locator('[type=submit]')
        submit.click()
        expect(form.locator('[name=question_count]')).to_have_value('18')
        assert writes[0]==dict(mode='smart_mixed',difficulty='adaptive',question_count=20,check_size=True)
        submit.click()
        expect(form.locator('#practice-note')).to_contain_text('No fresh' if lang=='en' else 'नए प्रश्न उपलब्ध नहीं')
        assert writes[1]['question_count']==18
        active=True
        page.reload()
        page.locator('[data-action=play-practice][data-value="47"]').wait_for()
        assert not page.locator('#practice-form').count()
        print('PASS',lang,'first mock, shorter session, empty pool, paused session')
        page.close()
    browser.close()
    assert not errors,errors
