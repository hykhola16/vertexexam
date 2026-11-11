"""Chromium Part13 functional smoke: simulated API ONLY; not server integration."""
import json
from pathlib import Path
from playwright.sync_api import sync_playwright
from test_part13_student import ROOT, MockBackend, FakeRoute, page_markup, NOW, FUTURE
class LearningBackend(MockBackend):
 def __init__(self):super().__init__();self.review_count=0;self.deletion_body=None
 def reply(self,route):
  r=route.request; path=r.url.split('/api/v1')[-1].split('?')[0];method=r.method
  defaults={
   '/student/practice/sessions/74/result':{'session_id':74,'question_count':1,'counts':{'correct':1,'wrong':0},'accuracy_bps':10000},
   '/student/practice/sessions/74/review/1':{'position':1,'stem_hi':'प्रैक्टिस समीक्षा','correct_label':'A','selected_label':'A','classification':'correct','explanation_hi':'सही जवाब'},
   '/student/recovery/sessions/81':{'id':81,'status':'active','server_now':NOW,'deadline_at':FUTURE,'question_count':1,'palette':[{'position':1,'state':'not_visited','revision':0,'client_sequence':0}],'last_position':1,'counts':{}},
   '/student/recovery/sessions/81/questions/1':{'position':1,'stem_hi':'Recovery Question','options':[{'label':'A','text_hi':'A सही'},{'label':'B','text_hi':'B गलत'}]},
   '/student/recovery/sessions/81/result':{'session_id':81,'mode':'recovery','score':{'question_count':1,'correct':1,'wrong':0,'passed':True,'accuracy_bps':10000},'recovery_status':'provisional'},
   '/student/recovery/sessions/81/review/1':{'position':1,'stem_hi':'रिकवरी समीक्षा','correct_label':'A','selected_label':'A','classification':'correct','explanation_hi':'रिकवरी व्याख्या'},
   '/auth/account/deletion-request':{'status':'deletion_requested'},
   '/student/recovery/sessions/81/submit':{'receipt_id':'recovery-1','status':'submitted'},
   '/student/recovery/sessions/81/responses/1':{'revision':1,'client_sequence':1},
  }
  if path in defaults:
   self.calls.append((method,path));body=defaults[path]
   if path=='/auth/account/deletion-request':self.deletion_body=json.loads(r.post_data)
   route.fulfill(status=200,headers={'content-type':'application/json'},body=json.dumps({'ok':True,'data':body}));return
  return super().reply(route)

def run():
 with sync_playwright() as p:
  b=p.chromium.launch(headless=True,executable_path='/usr/bin/chromium',args=['--no-sandbox'])
  backend=LearningBackend();page=b.new_page(viewport={'width':390,'height':860});errors=[]
  page.on('pageerror',lambda e:errors.append(str(e)))
  page.on('dialog',lambda d:d.accept())
  def simulate(url,method,body):
   route=FakeRoute('http://localhost/api/v1'+url.split('/api/v1')[-1],method or 'GET',body)
   backend.reply(route)
   return {'status':route.output.get('status',200),'data':json.loads(route.output.get('body','{}'))}
  page.expose_function('mockRequest',simulate)
  mock='''<script>Object.defineProperty(window.crypto,'randomUUID',{value:(()=>{let n=0;return()=>`00000000-0000-4000-a000-${String(++n).padStart(12,'0')}`;})(),configurable:true});window.fetch=async (url,opts={})=>{const r=await mockRequest(String(url),opts.method||'GET',opts.body||'');return new Response(JSON.stringify(r.data),{status:r.status,headers:{'content-type':'application/json'}});};</script>'''
  page.set_content(page_markup().replace('<script>/** VertexExam student API',mock+'<script>/** VertexExam student API'),wait_until='load')
  page.locator('[name=identifier]').fill('9876543210');page.locator('[name=password]').fill('test')
  page.locator('#auth-form button[type=submit]').click();page.locator('#main').get_by_text('Test Student!').first.wait_for()
  # Exercise Part10 actual session player via browser UI.
  page.evaluate('location.hash="#/practice"');page.get_by_role('heading',name='Smart Practice').wait_for()
  page.get_by_role('button',name='Generate server-selected practice set').click()
  page.get_by_role('heading',name='Question 1 of 1').wait_for()
  page.locator('input[name=choice][value=A]').check()
  page.get_by_role('button',name='Submit Test').click();page.get_by_role('heading',name='Your Verified Result').wait_for()
  assert page.get_by_text('Accuracy',exact=True).count()>0
  page.get_by_role('button',name='Answer review').click();page.get_by_role('heading',name='Answer Review').wait_for()
  assert 'प्रैक्टिस समीक्षा' in page.locator('#main').inner_text()
  # Exercise Part11 recovery result parsing and question-by-position review.
  page.evaluate('location.hash="#/play/recovery/81"');page.get_by_role('heading',name='Question 1 of 1').wait_for()
  page.locator('input[name=choice][value=A]').check()
  page.get_by_role('button',name='Submit Test').click();page.get_by_role('heading',name='Your Verified Result').wait_for()
  assert 'provisional' in page.locator('#main').inner_text()
  page.get_by_role('button',name='Answer review').click();page.get_by_role('heading',name='Answer Review').wait_for()
  assert 'रिकवरी समीक्षा' in page.locator('#main').inner_text()
  # Student support receipt is a persisted server event, not hardcoded.
  page.evaluate('location.hash="#/support"');page.get_by_role('heading',name='Help & Support').wait_for()
  page.locator('#support-form input[name=subject]').fill('Mock Test Question')
  page.locator('#support-form textarea').fill('The displayed answer seems incorrect, please verify.')
  page.get_by_role('button',name='Create ticket').click()
  page.locator('#toast').get_by_text('Support ticket created.').wait_for()
  # The deletion endpoint REQUIRES password+explicit confirmation.
  page.evaluate('location.hash="#/settings"');page.get_by_role('heading',name='Settings & Security').wait_for()
  page.locator('summary').filter(has_text='Account deletion request').click()
  page.locator('#delete-account-form input[name=password]').fill('my-test-password')
  page.locator('#delete-account-form input[name=confirm_deletion]').check()
  page.get_by_role('button',name='Request Account Deletion').click()
  page.get_by_role('heading',name='Login to Your Account').wait_for()
  assert backend.deletion_body=={'password':'my-test-password','confirm_deletion':True},backend.deletion_body
  assert not errors,errors
  b.close()
  print('PART13 EXTENDED BROWSER PASS: practice, recovery, indexed review, account deletion confirmation, support')
if __name__=='__main__':run()
