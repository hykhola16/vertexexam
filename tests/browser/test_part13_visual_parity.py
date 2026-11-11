"""Chromium interaction smoke for the screen-reference based Student Web UI.
Simulated Laravel JSON; never treated as production E2E.
"""
import json
from playwright.sync_api import sync_playwright
from test_part13_student import MockBackend, FakeRoute, page_markup

def main():
    with sync_playwright() as p:
        browser=p.chromium.launch(headless=True,executable_path='/usr/bin/chromium',args=['--no-sandbox'])
        for width in (320,390,768,1280,1920):
            backend=MockBackend(); page=browser.new_page(viewport={'width':width,'height':900}); js_errors=[]
            page.on('pageerror',lambda e:js_errors.append(str(e)))
            def simulated(url,method,body):
                fake=FakeRoute('http://localhost/api/v1'+url.split('/api/v1')[-1],method or 'GET',body)
                backend.reply(fake)
                return {'status':fake.output.get('status',200),'data':json.loads(fake.output.get('body','{}'))}
            page.expose_function('simulatedRequest',simulated)
            mock='''<script>window.fetch=async(url,o={})=>{const r=await simulatedRequest(String(url),o.method||'GET',o.body||'');return new Response(JSON.stringify(r.data),{status:r.status,headers:{'content-type':'application/json'}});};</script>'''
            page.set_content(page_markup().replace('<script>/** VertexExam student API',mock+'<script>/** VertexExam student API'),wait_until='load')
            page.locator('[name=identifier]').fill('9876543210');page.locator('[name=password]').fill('dev-only')
            page.locator('#auth-form button[type=submit]').click()
            page.get_by_role('heading',name='नमस्ते, Test Student!').wait_for()
            if width<=900:
                assert page.locator('.mobile-bottom a').count()==5
                assert page.locator('.mobile-bottom').is_visible()
                page.locator('.mobile-bottom a[href="#/tests"]').click()
                page.get_by_role('heading',name='Mock & Live Tests').wait_for()
                page.locator('.mobile-bottom a[href="#/weakness"]').click()
                page.get_by_role('heading',name='कमज़ोरी विश्लेषण डैशबोर्ड').wait_for()
            else:
                assert not page.locator('.mobile-bottom').is_visible()
                page.locator('.nav a[href="#/tests"]').click()
                page.get_by_role('heading',name='Mock & Live Tests').wait_for()
            for route,label in [('test-center','Test Center'),('revision','Smart Revision'),('edit-profile','Edit Profile')]:
                page.evaluate('(h)=>location.hash="#/"+h',route)
                page.get_by_role('heading',name=label).wait_for()
                assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+2'),(width,route)
            page.evaluate('location.hash="#/practice"')
            page.get_by_role('heading',name='Smart Practice').wait_for()
            cards=page.locator('.practice-mode-card')
            assert cards.count()==5
            for val in ('weakness','coverage_gap','subject','topic','smart_mixed'):
                page.locator(f'.practice-mode-card[data-value="{val}"]').click()
                assert page.locator('#practice-form select[name=mode]').input_value()==val
                assert page.locator(f'.practice-mode-card[data-value="{val}"]').get_attribute('aria-pressed')=='true'
            assert not js_errors,(width,js_errors)
            page.close()
        browser.close()
    print('PART13 VISUAL PARITY BROWSER PASS: 5 viewports; bottom tabs; new routes; five interactive modes')
if __name__=='__main__':main()
