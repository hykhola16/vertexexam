"""Part 12 browser smoke with *actual Laravel paginator shapes* and read-only permission cases.

Uses simulated server answers, not a MySQL/Laravel integration test.
"""
import json
from pathlib import Path
from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parents[2]
HTML = (ROOT/'web/admin.html').read_text().replace(
    '<link rel="stylesheet" href="./assets/admin-panel.css">',
    '<style>'+(ROOT/'web/assets/admin-panel.css').read_text()+'</style>')
SCRIPT = (ROOT/'web/assets/admin-panel.js').read_text()
NAV = [
    {'id':'dashboard','title':'Dashboard','kind':'native','status':'active'},
    {'id':'students','title':'Students','kind':'native','status':'active'},
    {'id':'content','title':'Website & Content','kind':'native','status':'active'},
    {'id':'support','title':'Support & Security','kind':'native','status':'active'},
]
JS = r'''
<script>
const nav = NAV_VALUE;
window.requestedPaths=[];
window.fetch = async (url, opts={}) => {
  const path=String(url).split('/api/v1/')[1]||'';
  window.requestedPaths.push(path);
  let response;
  const studentRow=(n)=>({id:n,name:n===4?'<img src=x onerror=alert(1)>':'Second Page Student',phone_e164:'+919111111111',status:'active',created_at:'2026-11-01'});
  if(path==='auth/login/password') response={ok:true,data:{access_token:'a'.repeat(50)}};
  else if(path==='admin/me') response={ok:true,data:{id:1,name:'Reader Staff',permissions:['dashboard.read','users.read','content.read','support.read','audit.read']}};
  else if(path==='admin/navigation') response={ok:true,data:nav};
  else if(path==='admin/dashboard') response={ok:true,data:{cards:[],activity:[]}};
  else if(path.startsWith('admin/students?')) {
    const page=Number(new URL(url).searchParams.get('page'))||1;
    // The existing students endpoint returns a bare Laravel paginator.
    response={current_page:page,last_page:2,total:2,data:[studentRow(page===1?4:5)]};
  }
  else if(path.startsWith('admin/audit-logs')) response={current_page:1,last_page:1,data:[{id:5,action:'staff.read',actor_id:8,entity_type:'user',entity_id:'4',created_at:'2026-11-06'}]};
  else if(path.startsWith('admin/support/tickets')) response={ok:true,data:{current_page:1,last_page:1,data:[]}};
  else if(path.startsWith('admin/content?')) response={ok:true,data:{current_page:1,last_page:1,data:[{id:9,slug:'about-vertexexam',title_en:'About app',status:'published',revision:2,type:'page'}]}};
  else if(path==='admin/content/9') response={ok:true,data:{id:9,slug:'about-vertexexam',title_en:'About app',status:'published',revision:2,body_en:'<img src=x onerror=alert(1)>',type:'page'}};
  else response={ok:false,message:'Unexpected request '+path};
  return {ok:response.ok!==false,status:response.ok===false?400:200,json:async()=>response};
};
</script>
'''.replace('NAV_VALUE', json.dumps(NAV))
DOC = HTML.replace('<script src="./assets/admin-panel.js" defer></script>',JS+'<script>'+SCRIPT+'</script>')


def main():
    results=[]
    with sync_playwright() as p:
        browser=p.chromium.launch(headless=True,executable_path='/usr/bin/chromium',args=['--no-sandbox'])
        for width in [320,390,1280]:
            page=browser.new_page(viewport={'width':width,'height':900})
            exceptions=[]
            page.on('pageerror',lambda e:exceptions.append(str(e)))
            page.set_content(DOC,wait_until='load')
            page.locator('[name=identifier]').fill('reader@vertexexam.in')
            page.locator('[name=password]').fill('not-a-real-password')
            page.locator('#login-form button').click()
            page.locator('#navigation [data-section="students"]').wait_for(timeout=10000)
            def switch(name):
                if width<=850:page.locator('#open-nav').click()
                page.locator(f'#navigation [data-section="{name}"]').click()
            switch('students')
            page.get_by_text('<img src=x onerror=alert(1)>',exact=True).wait_for()
            assert page.locator('#workspace img').count()==0, 'student name XSS escaped'
            page.get_by_role('button',name='Next →').click()
            page.get_by_text('Second Page Student',exact=True).wait_for()
            assert 'Page 2 of 2' in page.locator('#workspace').inner_text()
            page.get_by_role('button',name='← Previous').click()
            page.get_by_text('<img src=x onerror=alert(1)>',exact=True).wait_for()
            switch('content')
            assert not page.get_by_role('button',name='Save Content Draft').count(), 'read-only user sees no edit form'
            assert not page.get_by_role('button',name='Edit / Publish').count()
            page.get_by_role('button',name='View').click()
            page.get_by_text('Content: about-vertexexam').wait_for()
            assert page.locator('#workspace img').count()==0, 'published draft displayed as text'
            switch('support')
            page.get_by_text('Recent Audit Events').wait_for()
            page.get_by_text('staff.read',exact=True).wait_for()
            assert page.locator('#workspace').get_by_role('button',name='Create Ticket').count()==0
            assert page.evaluate('document.documentElement.scrollWidth') <= width+1
            assert not exceptions,exceptions
            results.append({'width':width,'real_paginator_contract':True,'pagination_next_previous':True,
                'read_only_content':True,'audit_log_visible':True,'xss_escaped':True,
                'horizontal_overflow':False,'js_errors':exceptions})
            page.close()
        # A system operator has audit.read but not support.read. It must see the
        # combined Security workspace WITHOUT querying forbidden ticket APIs.
        reader_only=DOC.replace("'support.read','audit.read'", "'audit.read'")
        page=browser.new_page(viewport={'width':1280,'height':900})
        exceptions=[]
        page.on('pageerror',lambda e:exceptions.append(str(e)))
        page.set_content(reader_only,wait_until='load')
        page.locator('[name=identifier]').fill('operator@vertexexam.in')
        page.locator('[name=password]').fill('not-a-real-password')
        page.locator('#login-form button').click()
        page.locator('#navigation [data-section="support"]').click()
        page.get_by_text('staff.read',exact=True).wait_for()
        assert 'admin/support/tickets' not in ' '.join(page.evaluate('window.requestedPaths'))
        assert not exceptions,exceptions
        results.append({'role':'audit_only_operator','audit_visible':True,'forbidden_support_api_calls':0,'js_errors':exceptions})
        page.close()
        browser.close()
    report=ROOT/'reports/PART_12_REAUDIT_BROWSER_RESULTS.json'
    report.write_text(json.dumps({'api':'realistic_simulation_not_live_Laravel','results':results},indent=2))
    print(json.dumps({'viewports':len(results),'passed':True,'mode':'mocked Laravel paginator shapes'}))

if __name__=='__main__':main()
