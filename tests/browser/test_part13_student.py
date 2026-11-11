"""Real Chromium DOM tests, simulated API fixture only (NOT Laravel/MySQL end-to-end)."""
import json, subprocess, time, urllib.request
from pathlib import Path
from urllib.parse import urlparse, parse_qs
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[2]
BASE='http://127.0.0.1:8080'
FUTURE='2030-12-01T20:00:00+00:00'
NOW='2030-12-01T19:30:00+00:00'

class MockBackend:
    def __init__(self):self.calls=[];self.rev={};self.submitted=set();self.notices=[]
    def reply(self,route):
        request=route.request
        u=urlparse(request.url);path=u.path.removeprefix('/api/v1');method=request.method
        self.calls.append((method,path))
        headers={'access-control-allow-origin':BASE,'access-control-allow-headers':'Authorization, Content-Type,Accept','access-control-allow-methods':'GET,POST,PUT,PATCH,DELETE,OPTIONS','content-type':'application/json'}
        if method=='OPTIONS':route.fulfill(status=204,headers=headers);return
        payload={}
        if request.post_data:
            try:payload=json.loads(request.post_data)
            except:pass
        data=None
        def paged(items):return {'data':items,'current_page':1,'last_page':1,'total':len(items)}
        if path=='/auth/login/password' and method=='POST':data={'access_token':'token_not_real_123456789012345','user':{'name':'Test Student'}}
        elif path=='/auth/me':data={'id':19,'name':'Test Student','phone_e164':'+919876543210','status':'active','locale':'hi','email':None,'exam_preferences':['haryana-police']}
        elif path=='/exams':data=[{'id':2,'slug':'haryana-police','name_en':'Haryana Police','name_hi':'हरियाणा पुलिस','version':4}]
        elif path=='/student/analytics/progress':data={'samples':1,'progress':[{'attempt_id':11,'accuracy_pct':72.5,'score':'35','finalized_at':NOW}]}
        elif path=='/student/analytics/subjects':data={'records':[]}
        elif path=='/student/analytics/topics':data={'records':[]}
        elif path=='/student/results':data=paged([{'attempt_id':11,'score':'35','maximum_score':'50','accuracy_pct':72.5,'correct':35}])
        elif path=='/attempts' and method=='GET':data=paged([])
        elif path=='/exams/haryana-police/revision/due':data={'due':[],'total':0}
        elif path=='/exams/haryana-police/weakness/priorities':data={'status':'ready','data':{'priorities':[]}}
        elif path=='/exams/haryana-police/weakness':data={'status':'ready','engine_version':'v2','data':{'profiles':[]}}
        elif path=='/exams/haryana-police/weakness/refresh':data={'status':'refresh_queued'}
        elif path=='/exams/haryana-police/mocks':data=paged([{'id':7,'type':'full','name_hi':'पुलिस मॉक टेस्ट','name_en':'Police Mock Test','question_count':2,'duration_seconds':1800,'is_free':True}])
        elif path=='/exams/haryana-police/mocks/7/instructions':data={'question_count':2,'duration_seconds':1800,'fifth_option_mode':'decline','instructions_en':'Check all answers carefully.'}
        elif path=='/exams/haryana-police/mocks/7/attempts':data={'attempt_id':41,'status':'active'}
        elif path=='/attempts/41':data={'attempt_id':41,'status':'submitted' if 41 in self.submitted else 'active','server_now':NOW,'deadline_at':FUTURE,'last_position':1,'palette':[{'position':p,'status':'answered' if self.rev.get((41,p)) else 'not_visited','selected_label': 'A' if self.rev.get((41,p)) else None,'response_revision':self.rev.get((41,p),0),'client_sequence':self.rev.get((41,p),0)} for p in (1,2)],'counts':{'marked':0}}
        elif path.startswith('/attempts/41/questions/'):
            p=int(path.split('/')[-1]);data={'position':p,'stem_hi':'<img src=x onerror=alert(1)>' if p==1 else 'दूसरा सवाल','stem_en':'Which answer?','options':[{'label':'A','text_hi':'पहला','role':'answer'},{'label':'B','text_hi':'दूसरा','role':'answer'},{'label':'E','text_hi':'नहीं करना','role':'decline_to_attempt'}],'response_policy':{'fifth_option_mode':'decline'},'total_questions':2,'saved':{'revision':self.rev.get((41,p),0),'client_sequence':self.rev.get((41,p),0)}}
        elif path.startswith('/attempts/41/responses/') and method=='PUT':
            p=int(path.split('/')[-1]);assert payload['client_sequence']>self.rev.get((41,p),0),payload;assert payload['expected_revision']==self.rev.get((41,p),0),payload
            self.rev[(41,p)]=payload['client_sequence'];data={'revision':self.rev[(41,p)],'client_sequence':self.rev[(41,p)]}
        elif path=='/attempts/41/submit':self.submitted.add(41);data={'status':'submitted'}
        elif path=='/attempts/41/result':data={'summary':{'attempt_id':41,'score':'2','maximum_score':'2','correct':2,'wrong':0,'accuracy_pct':100}}
        elif path=='/attempts/41/review':data={'questions':[{'position':1,'stem_hi':'परीक्षा सवाल','correct_label':'A','selected_label':'A','classification':'correct','explanation_hi':'समझाया गया उत्तर'}], 'pagination':{'page':1,'last_page':1}}
        elif path=='/exams/haryana-police/practice/modes':data={'default_questions':20,'max_questions':50,'weakness_status':'ready','modes':[{'key':k} for k in ['weakness','coverage_gap','subject','topic','smart_mixed']],'subjects':[{'id':2,'name_hi':'हिन्दी'}],'topics':[{'id':3,'name_hi':'व्याकरण'}]}
        elif path=='/exams/haryana-police/practice/sessions':data={'session':{'id':74,'status':'active'}}
        elif path=='/student/practice/sessions/74':data={'id':74,'status':'active','server_now':NOW,'deadline_at':FUTURE,'palette':[{'position':1,'revision':0,'client_sequence':0,'selected_label':None}],'question_count':1}
        elif path=='/student/practice/sessions/74/questions/1':data={'position':1,'stem_hi':'प्रैक्टिस प्रश्न','options':[{'label':'A','text_hi':'हां'},{'label':'B','text_hi':'ना'}]}
        elif path=='/exams/haryana-police/recovery':data={'concepts':[]}
        elif path=='/exams/haryana-police/recovery/active':data=None
        elif path=='/student/notifications':data=paged(self.notices)
        elif path=='/student/support/tickets' and method=='GET':data=paged([])
        elif path=='/student/support/tickets' and method=='POST':data={'id':5,'subject':payload.get('subject'),'status':'open'}
        elif path=='/auth/sessions':data=[]
        elif path=='/auth/logout':data={'status':'logged_out'}
        elif path=='/student/practice/history':data=paged([])
        elif path=='/student/practice/sessions/74/submit':data={'status':'completed'}
        elif path=='/student/practice/sessions/74/result':data={'score':1,'correct':1,'question_count':1}
        elif path=='/student/practice/sessions/74/responses/1':data={'revision':1,'client_sequence':1}
        else:
            route.fulfill(status=404,headers=headers,body=json.dumps({'ok':False,'error':f'Unexpected route {method} {path}'}));return
        route.fulfill(status=200,headers=headers,body=json.dumps({'ok':True,'data':data}))

class FakeRoute:
 def __init__(self,url,method,body):
  class Req:
   pass
  self.request=Req();self.request.url=url;self.request.method=method;self.request.post_data=body
  self.output={}
 def fulfill(self,**k):self.output=k

def page_markup():
 html=(ROOT/'web/student.html').read_text()
 css=(ROOT/'web/assets/student.css').read_text()+'\n'+(ROOT/'web/assets/student-parity.css').read_text()
 code=[]
 for name in ['student-api.js','student-player.js','student-private-media.js','student-app.js']:
  text=(ROOT/'web/assets'/name).read_text()
  import re
  text=re.sub(r'^import .*?;\s*$', '',text,flags=re.M)
  text=re.sub(r'\bexport async function\b','async function',text)
  text=re.sub(r'\bexport (class|function|const)\b',r'\1',text)
  code.append(text)
 html=html.replace('<link rel="stylesheet" href="./assets/student.css"><link rel="stylesheet" href="./assets/student-parity.css">','<style>'+css+'</style>')
 html=html.replace('<script src="./config.js"></script><script type="module" src="./assets/student-app.js"></script>','<script>'+"\n".join(code)+'</script>')
 return html

def main():
 with sync_playwright() as p:
  b=p.chromium.launch(headless=True,executable_path='/usr/bin/chromium',args=['--no-sandbox'])
  doc=page_markup();all_ok=[]
  for width in (320,390,768,1280,1920):
   backend=MockBackend();page=b.new_page(viewport={'width':width,'height':900});errs=[]
   page.on('pageerror',lambda e:errs.append(str(e)))
   page.on('dialog',lambda d:d.accept())
   def simulated_fetch(url,method,body):
    fake=FakeRoute('http://localhost/api/v1'+url.split('/api/v1')[-1],method or 'GET',body)
    backend.reply(fake)
    response=fake.output
    return {'status':response.get('status',200),'data':json.loads(response.get('body','{}'))}
   page.expose_function('mockRequest',simulated_fetch)
   doc_with_mock=doc.replace('<script>'+ (ROOT/'web/assets/student-api.js').read_text()[:30], '<script>'+ (ROOT/'web/assets/student-api.js').read_text()[:30]) # marker validation only
   js_mock='''<script>/* about:blank is insecure: test-only randomUUID fixture, not shipped in app */Object.defineProperty(window.crypto,'randomUUID',{value:()=>`00000000-0000-4000-a000-${String(++window.__testKeyCounter).padStart(12,'0')}`,configurable:true});window.__testKeyCounter=0;window.fetch=async (url,options={})=>{const result=await window.mockRequest(String(url),options.method||"GET",options.body||"");return new Response(JSON.stringify(result.data),{status:result.status,headers:{"content-type":"application/json"}});};</script>'''
   page.set_content(doc.replace('<script>/** VertexExam student API',js_mock+'<script>/** VertexExam student API'),wait_until='load')
   page.locator('[name=identifier]').fill('9876543210');page.locator('[name=password]').fill('test-password')
   page.locator('#auth-form button[type=submit]').click()
   page.locator('#main').get_by_text('Test Student!',exact=False).first.wait_for(timeout=12000)
   assert page.evaluate('document.documentElement.scrollWidth <= innerWidth + 2'),f'Overflow at {width}'
   if width<=900:page.get_by_role('button',name='Open menu').click()
   page.locator('.nav a[href="#/tests"]').click()
   page.get_by_role('heading',name='Mock & Live Tests').wait_for()
   page.get_by_role('button',name='Instructions').click()
   page.get_by_role('heading',name='Test Instructions').wait_for()
   assert page.get_by_role('button',name='Start Test').is_disabled()
   page.locator('#instruction-consent').check()
   page.get_by_role('button',name='Start Test').click()
   page.get_by_role('heading',name='Question 1 of 2').wait_for()
   assert page.locator('#main img[src="x"]').count()==0,'Question injection must be escaped'
   page.locator('input[name=choice][value=A]').check();page.get_by_role('button',name='Save & Next').click()
   try:page.get_by_role('heading',name='Question 2 of 2').wait_for(timeout=5000)
   except Exception:
    print('DEBUG',width,'errors',errs,'calls',backend.calls,'body',page.locator('body').inner_text()[:1400]);raise
   page.get_by_role('button',name='Submit Test').click()
   page.get_by_role('heading',name='Your Verified Result').wait_for()
   page.get_by_role('button',name='Answer review').click()
   page.get_by_role('heading',name='Answer Review').wait_for()
   assert ('PUT','/attempts/41/responses/1') in backend.calls
   assert ('POST','/attempts/41/submit') in backend.calls
   assert not errs,(width,errs)
   all_ok.append(width)
   page.close()
  b.close()
  print('PART13 BROWSER PASS',all_ok, 'mocked API; auth/test/save/submit/result/review/XSS')
if __name__=='__main__':main()
