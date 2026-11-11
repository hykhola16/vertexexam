"""Student Exams/Syllabus Chromium regression test: real Web JS and DOM, mocked API data.
Run: python tests/browser/test_student_exams_syllabus_browser.py
This is not a Laravel/MySQL integration or authenticated production test.
"""
import json
from pathlib import Path
import re
from urllib.parse import urlparse
from playwright.sync_api import sync_playwright

ROOT=Path(__file__).resolve().parents[2]
WEB=ROOT/'web'
SAMPLE_SUBJECTS=[{'id':4,'code':'mathematics','name_hi':'गणित','name_en':'Mathematics','weight_bps':5000,'masters':[
 {'id':8,'code':'arithmetic','name_hi':'अंकगणित','name_en':'Arithmetic','categories':[
  {'id':10,'code':'percentage','name_hi':'प्रतिशत','name_en':'Percentage','concepts':[
   {'id':22,'name_en':'Compound Percentage','name_hi':'चक्रवृद्धि प्रतिशत'},
   {'id':23,'name_en':'<img src=x onerror=alert(1)>','name_hi':'टैग टेस्ट'}
  ]}]}]}]
EXAMS=[{'id':1,'slug':'haryana-police','name_hi':'हरियाणा पुलिस','name_en':'Haryana Police','version':2},
 {'id':2,'slug':'cet-group-d','name_hi':'CET Group D','name_en':'CET Group D','version':3}]

def response_for(method,path,body,calls):
 calls.append((method,path))
 if method=='POST' and path=='/auth/login/password':return {'access_token':'fake-browser-regression-token-12345'}
 if path=='/auth/me':return {'id':42,'name':'Browser Student','address_completed':True,'exam_preferences':['haryana-police'],'locale':'hi'}
 if path=='/exams':return EXAMS
 if path.startswith('/exams/') and path.endswith('/syllabus'):
  slug=path.split('/')[2]
  if slug not in [x['slug'] for x in EXAMS]:return None
  ex=next(x for x in EXAMS if x['slug']==slug)
  return {'version':ex['version'],'published_at':'2026-10-25T10:00:00+05:30','syllabus':{'exam':ex,'subjects':SAMPLE_SUBJECTS if slug=='haryana-police' else []}}
 if method=='PUT' and path=='/auth/exam-preferences':
  return {'id':42,'name':'Browser Student','address_completed':True,'exam_preferences':[body.get('exam_slug')],'locale':'hi'}
 if path=='/student/analytics/progress':return {'progress':[],'samples':0}
 if path=='/student/results':return {'data':[],'current_page':1,'last_page':1,'total':0}
 if path=='/attempts':return {'data':[],'current_page':1,'last_page':1,'total':0}
 if path.endswith('/revision/due'):return {'due':[]}
 if path.endswith('/weakness/priorities'):return {'data':{'priorities':[]}}
 return None

def page_markup():
 html=(WEB/'student.html').read_text()
 css='\n'.join((WEB/'assets'/name).read_text() for name in ['student.css','student-parity.css','student-player-upgrade.css','student-address.css'])
 html=re.sub(r'<link rel="stylesheet" href="\./assets/[^"]+">','',html)
 html=html.replace('</head>','<style>'+css+'</style></head>')
 code=[]
 for name in ['student-api.js','student-private-media.js','student-player.js','student-address.js','student-app.js']:
  src=(WEB/'assets'/name).read_text()
  src=re.sub(r'^import .*?;\s*$', '',src,flags=re.M)
  src=re.sub(r'^export (?=(async |class |const |function ))','',src,flags=re.M)
  code.append(src)
 mock="""<script>window.fetch=async (url,options={})=>{const r=await window.mockRequest(String(url),options.method||'GET',options.body||null);return new Response(JSON.stringify(r.body),{status:r.status,headers:{'content-type':'application/json'}});};</script>"""
 html=html.replace('<script src="./config.js"></script><script type="module" src="./assets/student-app.js"></script>',mock+'<script>'+'\n'.join(code)+'</script>')
 return html

def main():
 with sync_playwright() as pw:
  browser=pw.chromium.launch(executable_path='/usr/bin/chromium',headless=True,args=['--no-sandbox'])
  html=page_markup()
  for width in [320,390,1280]:
   page=browser.new_page(viewport={'width':width,'height':860});errors=[];calls=[]
   page.on('pageerror',lambda e:errors.append(str(e)))
   def route_api(url,method,post_data):
    path=urlparse(url).path.removeprefix('/api/v1')
    body=json.loads(post_data) if post_data else {}
    data=response_for(method,path,body,calls)
    if data is None:return {'status':404,'body':{'ok':False,'message':'No test fixture for '+path}}
    return {'status':200,'body':{'ok':True,'data':data}}
   page.expose_function('mockRequest',route_api)
   page.set_content(html,wait_until='load')
   page.locator('[name="identifier"]').fill('9876543210')
   page.locator('[name="password"]').fill('example-password')
   page.locator('#auth-form button[type="submit"]').click()
   page.get_by_text('Browser Student!',exact=False).first.wait_for(timeout=15000)
   page.evaluate("location.hash='#/exams'")
   page.locator('.vx-catalog-card').first.wait_for(timeout=10000)
   assert page.locator('.vx-catalog-card').count()==2
   assert not page.locator('#main').get_by_text('examsPage is not defined').count()
   page.locator('[data-action="syllabus"]').first.click()
   page.locator('.vx-syllabus-subject').first.wait_for(timeout=10000)
   assert page.locator('.vx-syllabus-master').count()>=1
   page.locator('.vx-syllabus-master summary').first.click()
   page.locator('.vx-syllabus-category summary').first.click()
   assert page.get_by_text('चक्रवृद्धि प्रतिशत').count()>=1
   assert page.locator('img[src="x"]').count()==0,'Names must be HTML-escaped'
   assert ('GET','/exams/haryana-police/syllabus') in calls
   assert page.evaluate('document.documentElement.scrollWidth <= window.innerWidth + 2'),f'horizontal overflow at {width}'
   page.locator('.vx-syllabus-actions a[href="#/exams"]').click()
   page.locator('.vx-catalog-card').last.wait_for()
   page.locator('.vx-catalog-card').last.locator('[data-action="set-exam"]').click()
   page.get_by_text('Browser Student!',exact=False).first.wait_for(timeout=10000)
   assert ('PUT','/auth/exam-preferences') in calls
   page.evaluate("location.hash='#/syllabus/cet-group-d'")
   page.get_by_text('इस परीक्षा में अभी कोई प्रकाशित विषय नहीं है।').first.wait_for(timeout=10000)
   assert not errors,(width,errors)
   print(f'PASS width={width}: real UI routes, catalog, nested syllabus, switch exam, empty state, escaped HTML, no JS errors, no overflow')
   page.close()
  browser.close()

if __name__=='__main__':main()
