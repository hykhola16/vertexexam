from pathlib import Path
import json,re
from playwright.sync_api import sync_playwright

WEB=Path(__file__).resolve().parents[2]/'web'
def test():
 html=(WEB/'mock-builder-admin.html').read_text()
 for rel in ['exam-admin.css','mock-admin.css','admin-structured.css']:
  html=html.replace('<link rel="stylesheet" href="./assets/'+rel+'">','<style>'+ (WEB/'assets'/rel).read_text() +'</style>')
 html=re.sub(r'<script src="\./assets/mock-admin\.js[^>]*></script>','<script>'+ (WEB/'assets/mock-admin.js').read_text() +'</script>',html)
 with sync_playwright() as pw:
    browser=pw.chromium.launch(headless=True,executable_path='/usr/bin/chromium',args=['--no-sandbox'])
    for width in [1280,390,320]:
     page=browser.new_page(viewport={'width':width,'height':900});issues=[];calls=[]
     mock={'id':3,'exam_id':1,'name_en':'Expert 100','test_type':'expert','status':'draft','revision':1,'blueprint':None,'allocations':[],'manual_questions':[], 'active_version_id':None,'schedule':None}
     exam={'id':1,'slug':'cet-groupd','name_en':'CET Group D','status':'published','published_syllabus_version_id':1}
     source={'stem_hi':'राज्य में कितने जिले हैं?','stem_en':'How many districts are there?','effective_difficulty':'easy','correct_label':'A','explanation_hi':'आधिकारिक दस्तावेज के अनुसार','explanation_en':'As per the official document', 'options':[{'label':l,'text_hi':'विकल्प '+l,'text_en':'Option '+l} for l in 'ABCD']}
     item={'id':9,'position':1,'import_row_id':11,'assignment_id':None,'upload_row':{'id':11,'source':source,'status':'ready','errors':[]},'assignment':None}
     session={'id':5,'mock_test_id':3,'created_by':2,'status':'editing','batch':{'status':'staged'}}
     fakeFetch = r'''
window.fetch=async function(url,opts={}){
 const path=String(url).split('/api/v1/').pop().split('?')[0];
 let data={};
 if(path==='auth/login/password')data={access_token:'TEST_ONLY_VALID_TOKEN_12345'};
 else if(path==='admin/exams')data={data:[{id:1,slug:'cet-groupd',name_en:'CET Group D',status:'published',published_syllabus_version_id:1}]};
 else if(path.endsWith('/taxonomy/subjects'))data=[{id:7,name_en:'Haryana GK',name_hi:'हरियाणा सामान्य ज्ञान',code:'hgk'}];
 else if(path.endsWith('/taxonomy/concepts'))data=[{id:27,exam_subject_id:7,name_en:'Districts',name_hi:'जिले'}];
 else if(path.endsWith('/taxonomy/categories'))data=[{id:33,exam_subject_id:7,name_en:'Districts Category',name_hi:'जिले'}];
 else if(path.endsWith('/question-patterns'))data=[{id:13,state:'published',version:1,correct_marks:'1',wrong_marks:'0',explicit_skip_marks:'0',blank_marks:'0',answer_choice_count:4,fifth_option_mode:'decline'}];
 else if(path.endsWith('/mocks'))data={data:[{id:3,exam_id:1,name_en:'Expert 100',test_type:'expert',status:'draft',revision:1}]};
 else if(path.endsWith('/mocks/3'))data={id:3,exam_id:1,name_en:'Expert 100',test_type:'expert',status:'draft',revision:1,blueprint:null,allocations:[],manual_questions:[],active_version_id:null,schedule:null};
 else if(path.endsWith('/mocks/3/fixed-sessions'))data=[{id:5,status:'editing',created_by:2}];
 else if(path.endsWith('/fixed-sessions/5'))data={session:{id:5,mock_test_id:3,created_by:2,status:'editing',batch:{status:'staged'}},items:[{id:9,position:1,import_row_id:11,assignment_id:null,upload_row:{id:11,source:{stem_hi:'राज्य में कितने जिले हैं?',stem_en:'How many districts are there?',effective_difficulty:'easy',correct_label:'A',explanation_hi:'कारण',explanation_en:'Reason',options:'ABCD'.split('').map(x=>({label:x,text_hi:x,text_en:x}))},status:'ready',errors:[]},assignment:null}],count:1,target:100};
 else if(path.endsWith('/fixed-sessions/5/picker'))data={data:[{id:42,effective_difficulty:'easy',exam_subject_id:7,revision:{stem_hi:'पुराना approved Question'}}],last_page:1};
 return new Response(JSON.stringify({ok:true,data}),{status:200,headers:{'Content-Type':'application/json'}});
};
'''

     doc=html.replace('<script>'+ (WEB/'assets/mock-admin.js').read_text() +'</script>','<script>'+fakeFetch+'</script><script>'+ (WEB/'assets/mock-admin.js').read_text() +'</script>')
     page.on('pageerror',lambda e:issues.append(str(e)))
     page.set_content(doc,wait_until='load')
     page.locator('#login-form [name=identifier]').fill('1234567890')
     page.locator('#login-form [name=password]').fill('x')
     page.locator('#login-form').locator('button[type=submit]').click()
     page.locator('#exam-select').select_option('cet-groupd')
     page.locator('#mock-select').select_option('3')
     page.locator('[data-tab=fixed]').click()
     page.get_by_text('Paper #5',exact=False).wait_for(timeout=8000)
     page.get_by_role('button',name='Write / Add Question').click()
     assert page.locator('#fixed-editor').count()==1
     page.locator('#fixed-cancel').click()
     page.get_by_role('button',name='Pick from Central Bank').click()
     page.get_by_text('पुराना approved Question').wait_for(timeout=8000)
     page.locator('[data-link="42"]').click()
     page.locator('[data-tab=blueprint]').click()
     page.get_by_text('Per-Subject Difficulty Grid').wait_for(timeout=8000) if mock['test_type']!='expert' else None
     assert page.locator('[name=cooldown_mocks]').count()==1
     assert page.locator('[name=question_order_mode] option[value=shuffle]').count()==1
     if width<=390:
      overflow=page.evaluate('document.documentElement.scrollWidth > window.innerWidth + 2')
      if overflow:issues.append('horizontal-overflow')
     if issues:raise AssertionError(f'width {width} issue {issues}')
     print('Phase6 UI PASSED',width,'px')
     page.close()
    browser.close()

if __name__=='__main__':test()
