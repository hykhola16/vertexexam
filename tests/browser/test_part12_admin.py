"""Real Chromium layout/interactions with explicit simulated API; never claimed as Laravel/MySQL E2E."""
import contextlib
import http.server
import json
import pathlib
import socketserver
import threading
from playwright.sync_api import sync_playwright

ROOT=pathlib.Path(__file__).resolve().parents[2]
PORT=8791
NAV=[('dashboard','Dashboard','native','active'),('students','Students','native','active'),('exams','Exams & Syllabus','editor','active'),
 ('questions','Question Bank','editor','active'),('mocks','Mock & Live Tests','editor','active'),('weakness','Weakness Intelligence','editor','active'),
 ('practice','Smart Practice','editor','active'),('recovery','Recovery & Revision','editor','active'),('results','Results & Analytics','editor','active'),
 ('billing','Plans & Billing','pending','part15'),('gsm','GSM Villages','pending','part15'),('communications','Communications','native','internal_only'),
 ('content','Website & Content','native','active'),('support','Support & Security','native','active'),('operations','System Operations','native','active')]

class Handler(http.server.SimpleHTTPRequestHandler):
    def __init__(self,*args,**kwargs):super().__init__(*args,directory=str(ROOT/'web'),**kwargs)
    def log_message(self,*args):pass

class Server(socketserver.ThreadingTCPServer):allow_reuse_address=True

def mock(path,method):
    if path=='auth/login/password':return {'access_token':'a'*55}
    if path=='admin/me':return {'id':1,'name':'Admin QA','email':None,'roles':['super_admin'],
       'permissions':['dashboard.read','users.read','users.manage','staff.manage','questions.read','questions.manage','exams.read','tests.read',
       'learning.read','results.read','content.read','content.manage','support.read','support.manage','communications.read','communications.manage','system.read','audit.read']}
    if path=='admin/navigation':return [{'id':i,'title':n,'kind':kind,'status':status,'permission':'dashboard.read'} for i,n,kind,status in NAV]
    if path=='admin/dashboard':return {'cards':[{'key':'accounts','label':'Registered Accounts','count':54},
       {'key':'mocks','label':'Mock Tests','count':12}],'activity':[{'id':1,'action':'test.audit','entity_type':'test','entity_id':'4','created_at':'2026-11-06'}]}
    if path.startswith('admin/students/'):return {'id':4,'name':'<img src=x onerror=alert(1)>','phone_e164':'+919876543210','status':'active','locale':'hi','active_session_count':1}
    if path.startswith('admin/students'):return {'data':[{'id':4,'name':'<img src=x onerror=alert(1)>','phone_e164':'+919876543210','status':'active','created_at':'2026-11-01'}], 'current_page':1,'last_page':1}
    if path=='admin/exams?per_page=100' or path.startswith('admin/exams?'):return {'data':[{'id':1,'name_en':'Haryana Police','slug':'police','status':'published'}]}
    if path=='admin/roles':return {'roles':[{'id':1,'slug':'support','name':'Support','permissions':[]},{'id':2,'slug':'super_admin','name':'Super Admin','permissions':[]}], 'permissions':[{'id':2,'slug':'support.read','description':'Read Support'}]}
    if path=='admin/staff':return {'data':[{'id':3,'name':'Support Staff','status':'active','roles':[{'id':1,'slug':'support'}]}]}
    if path=='admin/audit-logs?per_page=20':return {'data':[{'id':1,'action':'admin.login','actor_id':1,'entity_type':'user','entity_id':'1','created_at':'2026-11-06'}]}
    if path.startswith('admin/support/tickets/'):
        return {'id':14,'subject':'Help with mocks','description':'Unable to start mock test','priority':'normal','status':'open','resolution_note':None}
    if path.startswith('admin/support/tickets'):return {'data':[{'id':14,'subject':'Help with mocks','status':'open','priority':'normal','created_at':'2026-11-06'}]}
    if path.startswith('admin/content/'):return {'id':9,'slug':'about-app','type':'page','title_en':'About App','title_hi':'','body_en':'Hello','body_hi':'','meta_description':'','revision':1,'status':'draft'}
    if path.startswith('admin/content'):return {'data':[{'id':9,'slug':'about-app','type':'page','title_en':'About App','status':'draft','revision':1}]}
    if path.startswith('admin/notices'):return {'data':[{'id':8,'title':'Internal note','severity':'info','active':True}]}
    if path=='admin/operations/overview':return {'readiness':{'ready':False,'checks':{'database':'ok','queue_heartbeat':'not_observed','scheduler_heartbeat':'not_observed'}},
       'pending_jobs':2,'failed_jobs':0,'recent_failed_jobs':[], 'backup_status':'not_verified','backup_note':'No backup assertion.'}
    if path.startswith('admin/exams/police'):return []
    return {}

def main():
    # The runtime blocks localhost and fake host navigations. Use a self-contained
    # Chromium document with actual Part 12 JS/CSS and a deliberately simulated fetch.
    html=(ROOT/'web/admin.html').read_text()
    css=(ROOT/'web/assets/admin-panel.css').read_text()
    js=(ROOT/'web/assets/admin-panel.js').read_text()
    html=html.replace('<link rel="stylesheet" href="./assets/admin-panel.css">','<style>'+css+'</style>')
    fake="""<script>
    window.fetch=async function(url,opts={}){
      const p=String(url).split('/api/v1/')[1]||'';
      const lookup={
        'auth/login/password':{access_token:'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'},
        'admin/me':{id:1,name:'Admin QA',permissions:['dashboard.read','users.read','users.manage','staff.manage','content.read','content.manage','support.read','support.manage','communications.read','communications.manage','system.read','audit.read']},
        'admin/navigation': NAV_VALUE,
        'admin/dashboard':{cards:[{label:'Registered Accounts',count:54},{label:'Mock Tests',count:12}],activity:[]},
        'admin/students':{data:[{id:4,name:'<img src=x onerror=alert(1)>',phone_e164:'+919876543210',status:'active',created_at:'2026-11-06'}]},
        'admin/students/4':{id:4,name:'<img src=x onerror=alert(1)>',status:'active',phone_e164:'+919876543210',active_session_count:1},
        'admin/operations/overview':{readiness:{ready:false,checks:{database:'ok',queue_heartbeat:'not_observed',scheduler_heartbeat:'not_observed'}},pending_jobs:2,failed_jobs:0,recent_failed_jobs:[],backup_status:'not_verified',backup_note:'Backup not tested'},
        'admin/support/tickets':{data:[]},'admin/staff':{data:[]},'admin/audit-logs':{data:[]},
        'admin/roles':{roles:[{id:1,slug:'support',name:'Support'}],permissions:[]},
        'admin/content':{data:[]},'admin/notices':{data:[]}
      };
      const exact=lookup[p]||lookup[p.split('?')[0]];
      const result=exact||{};
      return {ok:true,status:200,json:async()=>({ok:true,data:result})};
    };
    </script>""".replace('NAV_VALUE',json.dumps([{'id':i,'title':n,'kind':kind,'status':status,'permission':'dashboard.read'} for i,n,kind,status in NAV]))
    html=html.replace('<script src="./assets/admin-panel.js" defer></script>',fake+'<script>'+js+'</script>')
    with sync_playwright() as p:
        browser=p.chromium.launch(headless=True,executable_path='/usr/bin/chromium',args=['--no-sandbox'])
        results=[]
        for width in (320,360,390,768,1024,1440):
            page=browser.new_page(viewport={'width':width,'height':900})
            errors=[]
            page.on('pageerror',lambda e:errors.append(str(e)))
            page.set_content(html,wait_until='load')
            page.locator('#login-form [name=identifier]').fill('admin@example.org')
            page.locator('#login-form [name=password]').fill('placeholder-test')
            page.locator('#login-form button').click()
            page.get_by_text('Registered Accounts').wait_for(timeout=10000)
            assert page.locator('#navigation .nav-button').count()==15
            assert '54' in page.locator('#workspace').inner_text()
            def switch(key):
                if width<=850:page.locator('#open-nav').click()
                page.locator(f'#navigation [data-section="{key}"]').click()
            switch('students')
            page.locator('table tbody tr').first.wait_for()
            assert page.locator('table img').count()==0, 'XSS input is escaped'
            assert '<img src=x' in page.locator('table tbody tr').first.inner_text()
            page.get_by_role('button',name='Inspect').click()
            page.get_by_text('Student #4').wait_for()
            switch('billing')
            assert 'Not activated in Part 12' in page.locator('#workspace').inner_text()
            switch('operations')
            assert 'not_observed' in page.locator('#workspace').inner_text()
            docwidth=page.evaluate('document.documentElement.scrollWidth')
            assert docwidth<=width+1,(width,docwidth)
            assert not errors,(width,errors)
            if width<=850:page.locator('#open-nav').click()
            page.locator('#logout').click()
            assert page.locator('#login').is_visible()
            results.append({'width':width,'admin_login':True,'sections':15,'student_xss_safe':True,
                            'operations':True,'no_page_overflow':True,'page_errors':errors,'api':'mocked'})
            page.close()
        browser.close()
        output=ROOT/'reports/PART_12_BROWSER_RESULTS.json'
        output.write_text(json.dumps({'api':'simulated_injected_fetch','results':results},indent=2))
        print(json.dumps({'viewports':len(results),'successful':True,'editor_bridge':'source_verified_not_browser_verified'}))

if __name__=='__main__':main()
