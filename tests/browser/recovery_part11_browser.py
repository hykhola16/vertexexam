from pathlib import Path
from playwright.sync_api import sync_playwright
from datetime import datetime,timedelta,timezone
import json
from functools import partial
from shutil import which
from threading import Thread
from http.server import SimpleHTTPRequestHandler,ThreadingHTTPServer
R=Path(__file__).resolve().parents[2]
GUIDE=(R/'web/assets/admin-rule-guides.js').read_text()
DATETIME=(R/'web/assets/date-time.js').read_text()
GUIDE_CSS=(R/'web/assets/admin-rule-guides.css').read_text()
now=datetime.now(timezone.utc)
T=now.isoformat();D=(now+timedelta(minutes=30)).isoformat()
class Fake:
 def __init__(self):self.answer=None;self.rev=0;self.sequence=0;self.finished=False;self.started=False;self.mode='recovery';self.stage='initial'
 def info(self):
  return {'id':22,'question_count':1,'mode':self.mode,'phase':self.stage,'status':'active' if not self.finished else 'submitted',
  'deadline_at':D,'server_now':T,'last_position':1,
  'palette':[{'position':1,'state':'explicit_skip' if self.answer=='E' else 'blank' if self.rev else 'not_visited',
  'selected_label':self.answer,'revision':self.rev,'client_sequence':self.sequence,'marked_for_review':False}],
  'counts':{'answered':0,'explicit_skip':int(self.answer=='E'),'blank':int(self.rev>0 and self.answer is None),'not_visited':int(self.rev==0)}}
 def handle(self,route):
  r=route.request;p=r.url.split('/api/v1/')[-1].split('?')[0];method=r.method
  response=None
  if p=='auth/login/password':response={'access_token':'mock-token'}
  elif p.endswith('/recovery') and method=='GET':response={'exam_id':1,'concepts':[
      {'concept_id':6,'name_hi':'प्रतिशत','name_en':'Percentage','recovery_status':'not_ready',
       'eligible_for_initial_recovery':True,'practice_correct_unique':6,'schedules':[]},
      {'concept_id':7,'name_hi':'लाभ हानि','recovery_status':'provisional','eligible_for_initial_recovery':False,
       'practice_correct_unique':5,'schedules':[{'day_offset':1,'due_at':(now-timedelta(hours=1)).isoformat(),'status':'pending'}]}]}
  elif p.endswith('/recovery/active') and method=='GET':response=self.info() if self.started and not self.finished else None
  elif p.endswith('/revision/due') and method=='GET':response={'due':[{'concept_id':7,'name_en':'Profit & Loss','day_offset':1,'due_at':(now-timedelta(hours=1)).isoformat(),'mode':'revision'}],'total':1}
  elif p.endswith('/recovery/sessions') and method=='POST':
   self.started=True;self.mode=r.post_data_json['mode'];self.stage='initial' if self.mode=='recovery' else 'day_1';response={'resumed':False,'session':self.info()}
  elif p.endswith('/recovery/sessions/22') and method=='GET':response=self.info()
  elif p.endswith('/recovery/sessions/22/questions/1') and method=='GET':
   response={'position':1,'stem_hi':'25 का 20% कितना?', 'options':[
    {'label':'A','role':'answer','text_hi':'10'},{'label':'B','role':'answer','text_hi':'5'},
    {'label':'C','role':'answer','text_hi':'15'},{'label':'D','role':'answer','text_hi':'20'},
    {'label':'E','role':'decline_to_attempt','text_hi':'Not Attempted'}], 'difficulty':'medium','media':[]}
  elif p.endswith('/recovery/sessions/22/responses/1') and method=='PUT':
   self.answer=r.post_data_json['selected_label'];self.rev+=1;self.sequence=r.post_data_json['client_sequence'];response={'position':1,'revision':self.rev,'client_sequence':self.sequence,'response_state':'explicit_skip' if self.answer=='E' else 'answered'}
  elif p.endswith('/recovery/sessions/22/submit') and method=='POST':
   self.finished=True;response={'receipt_id':'fake','status':'submitted','recovery_status':'needs_practice'}
  elif p.endswith('/recovery/sessions/22/result'):response={'recovery_status':'needs_practice','phase':self.stage,
   'score':{'score_bps':0,'correct':0,'wrong':0,'explicit_skip':1,'total':1,'passed':False}}
  elif p.endswith('/recovery/sessions/22/review/1'):
   response={'position':1,'correct_label':'B','explanation_hi':'5','classification':'explicit_skip'}
  elif p=='admin/recovery/overview':response={'active_sessions':1,'provisional_concepts':1,'verified_concepts':0,'needs_practice':0,'revisions_due':1}
  elif p=='admin/recovery/sessions':response={'data':[{'id':22,'status':'active'}],'total':1}
  elif p=='admin/recovery/events':response={'data':[{'state_id':1,'reason':'test'}],'total':1}
  elif p=='admin/recovery/rules/schema':
   defaults={'verification_questions':6,'verification_pass_bps':8000,'minimum_practice_correct':3,
    'minimum_delay_hours':24,'revision_questions':5,'revision_pass_bps':7000,
    'revision_days':[1,3,7,15],'session_minutes':30,'max_eligible_pool_scan':3000}
   response={'mode':'recovery','title':'Recovery & Revision Rules','schema_version':1,'fields':[
    {'key':key,'label':key,'type':'fixed' if key=='revision_days' else 'integer','min':0,'max':10000,
     'step':1,'readonly':key=='revision_days','default':value,'help':'Test schema'} for key,value in defaults.items()]}
  elif p=='admin/recovery/rules':response={'data':[{'version':1,'status':'published','rules_json':{
   'verification_questions':6,'verification_pass_bps':8000,'minimum_practice_correct':3,
   'minimum_delay_hours':24,'revision_questions':5,'revision_pass_bps':7000,
   'revision_days':[1,3,7,15],'session_minutes':30,'max_eligible_pool_scan':3000}}],'total':1}
  elif p=='admin/recovery/rules/draft':response={'version':2,'status':'draft'}
  elif p=='admin/recovery/rules/2/publish':response={'version':2,'status':'published'}
  else:return route.fulfill(status=404,headers={'access-control-allow-origin':'*'},json={'ok':False,'error':'Missing mock '+p})
  return route.fulfill(status=200 if not p.endswith('recovery/sessions') else 201,
    headers={'access-control-allow-origin':'*'},json={'ok':True,'data':response})
report=[]
class QuietHandler(SimpleHTTPRequestHandler):
 def log_message(self,*args):pass
httpd=ThreadingHTTPServer(('127.0.0.1',0),partial(QuietHandler,directory=str(R/'web')))
Thread(target=httpd.serve_forever,daemon=True).start()
with sync_playwright() as p:
 chromium=which('chromium') or which('chromium-browser')
 browser=p.chromium.launch(headless=True,args=['--no-sandbox'],**({'executable_path':chromium} if chromium else {}))
 for width in [320,360,390,768,1024,1440]:
  for name in ['recovery-revision','recovery-admin']:
   f=Fake();page=browser.new_page(viewport={'width':width,'height':850})
   errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
   page.route('**/api/v1/**',f.handle)
   page.set_content((R/'web'/f'{name}.html').read_text())
   page.add_style_tag(content=(R/'web/assets/recovery-revision.css').read_text())
   if name=='recovery-admin':page.add_style_tag(content=GUIDE_CSS)
   if name=='recovery-admin':
    page.add_script_tag(content=DATETIME)
    page.add_script_tag(content=GUIDE)
   page.evaluate("Object.defineProperty(window.crypto,'randomUUID',{configurable:true,value:()=> '11111111-1111-4111-8111-111111111111'})")
   page.add_script_tag(content=(R/'web/assets'/f'{name}.js').read_text())
   page.locator('#login-form input[name=identifier]').fill('test@example.com')
   page.locator('#login-form input[name=password]').fill('TestStrong!234')
   page.locator('#login-form button[type=submit]' if name=='recovery-revision' else '#login-form button').click()
   page.wait_for_timeout(150)
   assert page.locator('#workspace').is_visible(),(width,name,'auth',page.locator('#notice').inner_text())
   if name=='recovery-revision':
    page.locator('#load').click();page.wait_for_timeout(180)
    assert page.locator('#concept-count').inner_text()=='1 Available',(width,'recovery count',page.locator('#concept-count').inner_text())
    page.locator('#mode-revision').click();page.wait_for_timeout(180)
    assert page.locator('#concept-count').inner_text()=='1 Available',(width,'revision count')
    page.locator('#mode-recovery').click();page.wait_for_timeout(180)
    page.locator('#concept-list button').first.click();page.wait_for_timeout(200)
    assert page.locator('#player').is_visible(),(width,'player',page.locator('#notice').inner_text())
    assert 'correct_label' not in page.locator('#player').inner_text(),(width,'answer leakage')
    page.locator('input[name=answer][value=E]').check()
    page.locator('#save').click();page.wait_for_timeout(200)
    assert f.answer=='E',(width,'E not saved',page.locator('#notice').inner_text())
    page.locator('#load').click();page.wait_for_timeout(150)
    resume=page.get_by_role('button',name='Resume Active Session')
    assert resume.count()==1,(width,'active resume missing')
    resume.click();page.wait_for_timeout(150)
    assert page.locator('input[name=answer][value=E]').is_checked(),(width,'resume lost E')
    page.on('dialog',lambda d:d.accept())
    page.locator('#submit').click();page.wait_for_timeout(250)
    assert page.locator('#result-panel').is_visible(),(width,'result hidden',page.locator('#notice').inner_text())
    page.locator('#review-btn').click();page.wait_for_timeout(160)
    assert 'correct_label' in page.locator('#review-data').inner_text(),(width,'review absent')
   else:
    assert page.locator('#overview').inner_text(),(width,'overview')
    assert 'verification_questions' in page.locator('#rule-json').input_value(),(width,'rules')
   overflow=page.evaluate('document.documentElement.scrollWidth > innerWidth + 1')
   assert not overflow,(width,name,'overflow')
   assert not errors,(width,name,errors)
   if width==390:
    (R/'reports/screenshots').mkdir(parents=True,exist_ok=True)
    page.screenshot(path=str(R/'reports/screenshots'/f'part11_{name}_390.png'),full_page=True)
   report.append({'width':width,'page':name,'result':'passed','overflow':False,'js_errors':0})
   page.close()
 browser.close()
(R/'reports/PART_11_BROWSER_TESTS.json').write_text(json.dumps(report,indent=2))
httpd.shutdown()
print('PASS:',len(report),'browser interaction/layout cases')
