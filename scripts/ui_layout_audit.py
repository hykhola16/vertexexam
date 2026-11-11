#!/usr/bin/env python3
"""Local static UI reflow smoke. No live API / login is exercised.

Uses Playwright + Chromium; injects original HTML/CSS/JS through set_content
because sandbox file:// and localhost navigation may be blocked. Screen-size
checks are layout smoke only, not visual parity with 25 reference PNGs.
"""
from pathlib import Path
import json
import shutil
import sys

ROOT=Path(__file__).resolve().parents[1]
WEB=ROOT/'web'

def main():
    try:
        from playwright.sync_api import sync_playwright
    except ImportError:
        print('Playwright missing. Install playwright and Chromium to run this optional preview test.',file=sys.stderr)
        return 2
    result=[]
    with sync_playwright() as p:
        chromium=shutil.which('chromium')
        browser=p.chromium.launch(executable_path=chromium if chromium else None,headless=True,
                                  args=['--no-sandbox','--disable-dev-shm-usage'])
        try:
            for html_file,css,js in [
                ('index.html','styles.css','app.js'),
                ('exam-syllabus-admin.html','exam-admin.css','exam-admin.js'),
            ]:
                html=(WEB/html_file).read_text(encoding='utf-8')
                css_content=(WEB/'assets'/css).read_text(encoding='utf-8')
                js_content=(WEB/'assets'/js).read_text(encoding='utf-8')
                for width,height in [(320,720),(360,800),(390,844),(430,932),(768,1024),(1024,768),(1440,900)]:
                    page=browser.new_page(viewport={'width':width,'height':height})
                    errs=[]
                    page.on('pageerror',lambda e:errs.append(str(e)))
                    page.set_content(html,wait_until='load')
                    page.add_style_tag(content=css_content)
                    page.add_script_tag(content=js_content)
                    page.wait_for_timeout(70)
                    data=page.evaluate('''() => ({
                        scrollWidth: document.documentElement.scrollWidth,
                        viewportWidth: document.documentElement.clientWidth,
                        buttons: [...document.querySelectorAll('button')].filter(x=>!x.hidden).length,
                        headline: document.querySelector('h1')?.textContent || ''
                    })''')
                    ok=data['scrollWidth']<=data['viewportWidth']+2 and not errs
                    result.append({'page':html_file,'viewport_px':width,'pass':ok,'layout':data,'page_errors':errs})
                    page.close()
        finally:
            browser.close()
    output=ROOT/'reports'/'UI_LAYOUT_BROWSER_AUDIT.json'
    output.write_text(json.dumps({'scope':'STATIC PREVIEW ONLY (not actual login/backend/Android)',
                                 'method':'Playwright HTML/CSS/JS set_content injection',
                                 'results':result},indent=2,ensure_ascii=False)+'\n')
    print('Static preview layout:',sum(x['pass'] for x in result),'/',len(result),'passed')
    return 0 if all(x['pass'] for x in result) else 1

if __name__=='__main__':sys.exit(main())
