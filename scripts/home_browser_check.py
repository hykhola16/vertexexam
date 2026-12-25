"""Local Playwright checks. All network responses come from local files or fixtures."""
from pathlib import Path
from urllib.parse import urlsplit
import os
from playwright.sync_api import sync_playwright

WEB = Path(__file__).resolve().parents[1]/'web'
BASE = 'https://vertex.test/'
errors = []


def serve(route):
    path = urlsplit(route.request.url).path
    if not path.startswith('/api/v1/'):
        file = WEB / (path.strip('/') or 'index.html')
        if file.is_file() and WEB in file.resolve().parents:
            return route.fulfill(path=file)
        return route.abort()
    key = path[8:]
    if state == 'error' and key == 'student/analytics/progress':
        return route.fulfill(status=503, json={'message':'Test error'})
    full = state == 'full'
    item = {'id':1,'name_hi':'गणित','name_en':'Math','severity':'high','day_offset':0}
    payload = {
        'auth/browser/restore':{'access_token':'sample-student-fixture'},
        'auth/me':{'locale':lang,'name':'Home','address_completed':True,'exam_preferences':['cet'],'streak_days':1},
        'exams':[{'id':2,'slug':'cet','name_hi':'सीईटी','name_en':'CET'}],
        'student/analytics/progress':{'progress':[dict(item,attempt_id=8,score=84,accuracy_pct=85)] if full else []},
        'student/results':[item] if full else [],
        'attempts':[dict(item,started_at='2026-01-01T08:00:00Z')] if full else [],
        'exams/cet/revision/due':{'due':[item] if full else []},
        'exams/cet/weakness/priorities':{'data':{'priorities':[item] if full else []}},
    }
    if key not in payload:
        errors.append(key)
    return route.fulfill(json={'data':payload.get(key,{})})


def check_width(page):
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1'), (page.url, page.viewport_size, page.evaluate('document.documentElement.scrollWidth'))


with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=os.getenv('CHROMIUM_PATH'),args=['--disable-gpu'])
    page = browser.new_page()
    page.set_default_timeout(3500)
    page.route('**/*',serve)
    page.on('pageerror',lambda e:errors.append(str(e)))
    for width in (320,390,768,1366):
        page.set_viewport_size({'width':width,'height':850})
        page.goto(BASE)
        for i in range(2):
            if not page.locator('#homeLanguage').is_visible():
                page.locator('#homeMenu').click()
            expected='en' if page.locator('html').get_attribute('lang')=='hi' else 'hi'
            page.locator('#homeLanguage').click()
            assert page.locator('html').get_attribute('lang')==expected
            assert ('Prepare' if expected=='en' else 'चयन') in page.locator('h1').inner_text()
            check_width(page)
        for lang in ('hi','en'):
            hi = lang=='hi'
            for state in ('full','empty','error'):
                page.goto(BASE+f'student.html?case={lang}-{state}#/dashboard')
                page.locator('.vx-home-greeting').wait_for()
                text=page.locator('#main').inner_text()
                assert ('नमस्ते, Home!' if hi else 'Good to see you, Home!') in text, text
                assert ('सटीकता' if hi else 'Accuracy') in text
                assert page.locator('.mobile-bottom a span:last-child').all_text_contents()==(['होम','टेस्ट','कमजोरी','परिणाम','प्रोफ़ाइल'] if hi else ['Home','Tests','Weakness','Results','Profile'])
                if state=='full':
                    assert ('दोहराव का दिन 0' if hi else 'Revision day 0') in text
                    assert ('अधिक ध्यान' if hi else 'High') in text
                    assert page.locator('[data-action="play-mock"]').get_attribute('data-value')=='1'
                elif state=='empty':
                    assert ('टेस्ट पूरा होने' if hi else 'Your verified results') in text, (lang,state,text)
                else:
                    assert ('कुछ अनुभाग' if hi else 'Some sections') in text
                check_width(page)
        print('Passed',width)
    browser.close()
    assert not errors,errors
