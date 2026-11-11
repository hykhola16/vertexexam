"""Chromium real DOM OTP action test with simulated API, not actual OTP delivery."""
from test_part13_student import FakeRoute,MockBackend,page_markup
from playwright.sync_api import sync_playwright
import json
class Backend(MockBackend):
 def reply(self,route):
  if route.request.url.endswith('/auth/login/otp/start'):
   self.calls.append((route.request.method,'/auth/login/otp/start'))
   body=json.loads(route.request.post_data or '{}')
   if body.get('phone')!='9876543210':raise AssertionError('Wrong phone passed')
   return route.fulfill(status=200,headers={'content-type':'application/json'},body=json.dumps({'ok':True,'data':{'challenge_id':'fixture-otp-001','description':'OTP sent'}}))
  return super().reply(route)
def main():
 with sync_playwright() as p:
  browser=p.chromium.launch(headless=True,executable_path='/usr/bin/chromium',args=['--no-sandbox'])
  for width in (320,390,1280):
   page=browser.new_page(viewport={'width':width,'height':840});backend=Backend();errors=[]
   page.on('pageerror',lambda err:errors.append(str(err)))
   def callback(url,method,body):
    fake=FakeRoute('http://localhost/api/v1'+url.split('/api/v1')[-1],method,body)
    backend.reply(fake);v=fake.output
    return {'status':v.get('status',200),'data':json.loads(v.get('body','{}'))}
   page.expose_function('mockRequest',callback)
   doc=page_markup()
   fixture="""<script>window.fetch=async(url,o={})=>{const r=await mockRequest(String(url),o.method||'GET',o.body||'');return new Response(JSON.stringify(r.data),{status:r.status,headers:{'content-type':'application/json'}});};</script>"""
   page.set_content(doc.replace('<script>/** VertexExam student API',fixture+'<script>/** VertexExam student API'),wait_until='load')
   page.locator('#auth-form input[name=identifier]').fill('9876543210')
   page.locator('.vx-otp-login').click()
   page.get_by_role('heading',name='Verify Your Mobile Number').wait_for(timeout=10000)
   assert ('POST','/auth/login/otp/start') in backend.calls,backend.calls
   assert not errors,(width,errors)
   assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+2')
   page.close()
  browser.close()
 print('BRAND LOGIN OTP BROWSER PASS (mock API): 320/390/1280')
if __name__=='__main__':main()
