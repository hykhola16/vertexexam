#!/usr/bin/env python3
"""Part10 UI behavior under mocked Laravel responses. Never claims live backend verification."""
from pathlib import Path
from playwright.sync_api import sync_playwright
from datetime import datetime,timedelta,timezone
import json
from functools import partial
from threading import Thread
from http.server import ThreadingHTTPServer,SimpleHTTPRequestHandler
from shutil import which

ROOT=Path(__file__).resolve().parents[2]
OUT=ROOT/'reports'/'screenshots'
OUT.mkdir(parents=True,exist_ok=True)
GUIDE=(ROOT/'web/assets/admin-rule-guides.js').read_text()
DATETIME=(ROOT/'web/assets/date-time.js').read_text()
GUIDE_CSS=(ROOT/'web/assets/admin-rule-guides.css').read_text()
NOW=datetime.now(timezone.utc)
NOW_ISO=NOW.isoformat()
DEADLINE=(NOW+timedelta(minutes=30)).isoformat()
widths=[320,360,390,768,1024,1440]
report=[]

def resp(payload):return {'ok': True, 'data':payload}

class FakeServer:
 def __init__(self):
  self.state='not_visited';self.revision=0;self.seq=0;self.token='demo-in-memory';self.visited=False
 def handle(self,route):
  request=route.request;url=request.url;method=request.method
  import urllib.parse
  p=urllib.parse.urlparse(url).path
  if method=='OPTIONS': return route.fulfill(status=204,headers=self.cors())
  if p.endswith('/auth/login/password'): body=resp({'access_token':'mock-token'});return route.fulfill(status=200,headers=self.cors(),json=body)
  if p.endswith('/practice/modes'): body=resp({'subjects':[{'id':3,'name_en':'Mathematics'}],
       'topics':[{'id':4,'subject_id':3,'name_en':'Percentage'}],'weakness_status':'ready',
       'default_questions':20,'max_questions':50,'modes':[{'key':x} for x in ['weakness','coverage_gap','subject','topic','smart_mixed']]})
  elif p.endswith('/practice/sessions') and method=='POST':body=resp({'resumed':False,'session':self.info()})
  elif p.endswith('/practice/sessions/12/questions/1') and method=='GET':
   self.visited=True
   body=resp({'position':1,'stem_hi':'25 का 20 प्रतिशत कितना होगा?', 'options':[
       {'label':'A','role':'answer','text_hi':'10'}, {'label':'B','role':'answer','text_hi':'5'},
       {'label':'C','role':'answer','text_hi':'15'},{'label':'D','role':'answer','text_hi':'20'},
       {'label':'E','role':'decline_to_attempt','text_hi':'Not Attempted'}],
       'media':[],'subject_id':3,'concept_id':5,'difficulty':'medium'})
  elif p.endswith('/practice/sessions/12/responses/1') and method=='PUT':
   data=request.post_data_json
   self.state='explicit_skip' if data['selected_label']=='E' else 'answered' if data['selected_label'] else 'blank'
   self.revision+=1;self.seq=data['client_sequence']
   body=resp({'position':1,'selected_label':data['selected_label'],
      'response_state':self.state,'revision':self.revision,'client_sequence':self.seq})
  elif p.endswith('/practice/sessions/12/submit') and method=='POST':
   self.state='submitted';body=resp({'status':'submitted','receipt_id':'example-only'})
  elif p.endswith('/practice/sessions/12/result'):body=resp({'mode':'topic','question_count':1,
       'accuracy_bps':None,'counts':{'correct':0,'wrong':0,'explicit_skip':1,'visited_blank':0,'not_visited':0}})
  elif p.endswith('/practice/sessions/12/review/1'):body=resp({'position':1,'correct_label':'B',
       'classification':'explicit_skip','explanation_hi':'25×20÷100=5'})
  elif p.endswith('/practice/sessions/12') and method=='GET':body=resp(self.info())
  elif p.endswith('/admin/practice/overview'):body=resp({'sessions':2,'active':1,'finished':1,
       'by_mode':{'topic':1,'weakness':1},'evidence_exports':1})
  elif p.endswith('/admin/practice/rules/schema'):
   defaults={'default_questions':20,'max_questions':50,'mixed_weakness_bps':6500,'repeat_cooldown_days':30,
       'recovery_holdout_bps':2000,'max_questions_per_concept':8,'session_duration_minutes':45,
       'feedback_mode':'after_submit'}
   fields=[{'key':key,'label':key,'type':'fixed' if key=='feedback_mode' else 'integer',
       'min':0,'max':10000,'step':1,'readonly':key=='feedback_mode','default':value,'help':'Test schema'}
       for key,value in defaults.items()]
   body=resp({'mode':'practice','title':'Smart Practice Rules','schema_version':1,'fields':fields})
  elif p.endswith('/admin/practice/rules'):
   body=resp([{'version':1,'status':'published','rules_json':{'default_questions':20,'max_questions':50,
       'mixed_weakness_bps':6500,'repeat_cooldown_days':30,'recovery_holdout_bps':2000,
       'max_questions_per_concept':8,'session_duration_minutes':45,'feedback_mode':'after_submit'}}])
  elif p.endswith('/admin/practice/sessions') or '/admin/practice/sessions?' in url:
   body=resp({'data':[{'id':12,'mode':'topic','status':'active'}], 'total':1})
  elif p.endswith('/admin/practice/rules/draft'):body=resp({'version':2,'status':'draft'})
  elif '/admin/practice/rules/' in p and p.endswith('/publish'):body=resp({'version':2,'status':'published'})
  elif p.endswith('/admin/practice/expire'):body=resp({'expired':1})
  else: return route.fulfill(status=404,headers=self.cors(),json={'ok':False,'error':'Mock route missing: '+p})
  return route.fulfill(status=200 if not p.endswith('/practice/sessions') else 201,headers=self.cors(),json=body)
 def cors(self):return {'access-control-allow-origin':'*','access-control-allow-methods':'GET, POST, PUT, OPTIONS','access-control-allow-headers':'*'}
 def info(self):
  label='E' if self.state=='explicit_skip' else None
  state=self.state if self.visited else 'not_visited'
  return {'id':12,'question_count':1,'status':'active',
      'started_at':NOW_ISO,'server_now':NOW_ISO,'deadline_at':DEADLINE,'last_position':1,
      'palette':[{'position':1,'state':state,'selected_label':label,'revision':self.revision,
          'client_sequence':self.seq,'marked_for_review':False}],
      'counts':{'answered':int(state=='answered'),'explicit_skip':int(state=='explicit_skip'),
          'blank':int(state=='blank'),'not_visited':int(state=='not_visited'),'marked':0}}

# Serve local static assets over HTTP; Chromium blocks file:// on this host.
class QuietHandler(SimpleHTTPRequestHandler):
 def log_message(self,*args):pass
httpd=ThreadingHTTPServer(('127.0.0.1',0),partial(QuietHandler,directory=str(ROOT/'web')))
thread=Thread(target=httpd.serve_forever,daemon=True);thread.start()
with sync_playwright() as pw:
 chromium=which('chromium') or which('chromium-browser')
 browser=pw.chromium.launch(headless=True,args=['--no-sandbox'],**({'executable_path':chromium} if chromium else {}))
 for width in widths:
  for name in ['practice-center-dev.html','practice-admin.html']:
   fake=FakeServer()
   page=browser.new_page(viewport={'width':width,'height':850})
   errors=[]
   page.on('pageerror',lambda e:errors.append(str(e)))
   page.route('**/api/v1/**',fake.handle)
   page.set_content((ROOT/'web'/name).read_text())
   page.add_style_tag(content=(ROOT/'web/assets/practice.css').read_text())
   if name=='practice-admin.html':page.add_style_tag(content=GUIDE_CSS)
   if name=='practice-admin.html':
    page.add_script_tag(content=DATETIME)
    page.add_script_tag(content=GUIDE)
   page.add_script_tag(content=(ROOT/'web/assets'/('practice-center.js' if name.startswith('practice-center') else 'practice-admin.js')).read_text())
   page.locator('#auth input[name=identifier]' if name.startswith('practice-center') else '#login-form input[name=identifier]').fill('test@example.com')
   page.locator('#auth input[name=password]' if name.startswith('practice-center') else '#login-form input[name=password]').fill('Test123!')
   page.locator('#auth button[type=submit]' if name.startswith('practice-center') else '#login-form button[type=submit]').click()
   page.wait_for_timeout(250)
   assert page.locator('#workspace' if name.startswith('practice-center') else '#dashboard').is_visible(),(width,name,'login failed',page.locator('#notice').inner_text())
   if name.startswith('practice-center'):
    page.locator('#load-modes').click();page.wait_for_timeout(150)
    for practice_mode in ['weakness','coverage_gap','subject','topic','smart_mixed']:
     page.locator('[data-mode="'+practice_mode+'"]').click()
     assert page.locator('[data-mode="'+practice_mode+'"]').get_attribute('aria-pressed')=='true',(width,practice_mode,'not selected')
    page.locator('[data-mode="topic"]').click()
    page.locator('#subject').select_option('3');page.locator('#topic').select_option('4')
    page.locator('#quantity').select_option('10')
    page.locator('#start button[type=submit]').click();page.wait_for_timeout(270)
    assert page.locator('#player').is_visible(),(width,'player not visible',page.locator('#notice').inner_text())
    assert not page.locator('body').inner_text().__contains__('correct_label'), 'Answer leakage before submit'
    page.locator('input[name=answer][value=E]').check()
    page.locator('#save').click();page.wait_for_timeout(220)
    assert fake.state=='explicit_skip', (width,fake.state,page.locator('#save-state').inner_text())
    page.on('dialog',lambda dialog:dialog.accept())
    page.locator('#submit').click();page.wait_for_timeout(250)
    assert page.locator('#result-panel').is_visible(),(width,'result not visible')
    page.locator('#review-btn').click();page.wait_for_timeout(180)
    assert 'correct_label' in page.locator('#review').inner_text(),(width,'review not loaded')
   else:
    page.locator('[data-tab=sessions]').click()
    page.locator('#reload-sessions').click()
    page.locator('[data-tab=rules]').click()
    assert page.locator('#draft [name=rules]').input_value().strip()!='', 'Admin rules not loaded'
    page.locator('[data-tab=overview]').click()
    assert page.locator('#overview .admin-metric').first.locator('strong').inner_text()=='2'
   horizontal=page.evaluate('document.documentElement.scrollWidth > innerWidth + 1')
   assert not horizontal,(width,name,'horizontal overflow')
   assert not errors,(width,name,'JS errors',errors)
   if width==390:page.screenshot(path=str(OUT/name.replace('.html','_390.png')),full_page=True)
   report.append({'width':width,'page':name,'functional':'passed','overflow':False,'js_errors':0})
   page.close()
 browser.close()
(OUT.parent/'PART_10_BROWSER_RESULTS.json').write_text(json.dumps(report,indent=2))
httpd.shutdown()
print('PASS',len(report),'browser interaction/layout checks')
