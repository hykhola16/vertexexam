from pathlib import Path
from playwright.sync_api import sync_playwright
import json
root=Path('/mnt/data/_vertex_fix/vertexexamai-feature-website-branding-admin-20261111')
html=(root/'web/question-bank-admin.html').read_text()
js=(root/'web/assets/question-bank.js').read_text()
html=html.replace('<script src="./assets/question-bank.js" defer></script>','<script>'+js+'</script>')
mock=r'''<script>
window.fetch=async function(url,opts={}) {
 let path=String(url).split('/api/v1/')[1]||'';
 let data={};let extra={};
 if(path==='auth/login/password') data={access_token:'x'.repeat(48)};
 else if(path==='admin/me') data={roles:['super_admin'],permissions:['questions.batch_publish','questions.import','questions.read','questions.manage']};
 else if(path.startsWith('admin/exams?')) data={data:[{id:1,slug:'cet',name_en:'CET Group D',status:'published'}]};
 else if(path==='admin/exams/cet/question-patterns') data=[{id:9,version:1,state:'published',fifth_option_mode:'none',answer_choice_count:4,correct_marks:1,wrong_marks:0,blank_marks:0,explicit_skip_marks:0}];
 else if(path==='admin/exams/cet/taxonomy/subjects') data=[{id:2,name_en:'Haryana GK',name_hi:'Haryana GK'}];
 else if(path==='admin/exams/cet/taxonomy/concepts') data=[{id:7,exam_subject_id:2,name_en:'History',name_hi:'इतिहास'}];
 else if(path.startsWith('admin/exams/cet/questions?')) data={data:[],current_page:1,last_page:1};
 else if(path==='admin/exams/cet/central-question-imports' && (!opts.method||opts.method==='GET')) data={data:[]};
 else if(path==='admin/exams/cet/central-question-imports' && opts.method==='POST') data={id:42,status:'staged',total_rows:2,ready_rows:1,error_rows:1,processed_rows:0,new_questions:0,shared_assignments:0,skipped_assignments:0,settings:{production_submit:true}};
 else if(path.startsWith('admin/exams/cet/central-question-imports/42/summary')) data={batch_id:42,status:'staged',total_rows:2,counts:{ready:1,invalid:1,skipped:0,processed:0},processing_percent:50,preview_decisions:{new_canonical:1},ready_difficulty:{easy:0,medium:1,hard:0},category_mix_warnings:[],production_submit:true,guidance:'Sample mocked preview.'};
 else if(path.startsWith('admin/exams/cet/central-question-imports/42?')) {extra={rows:{data:[{id:11,row_no:2,status:'ready',errors:[],resolved:{1:{preview:'new_canonical'}},source:{stem_en:'Example'}}],current_page:1,last_page:1}};data={id:42,status:'staged',total_rows:2,ready_rows:1,error_rows:1,processed_rows:0,new_questions:0,shared_assignments:0,skipped_assignments:0,settings:{production_submit:true}};}
 else if(path==='admin/exams/cet/central-question-imports/42/commit') data={id:42,status:'queued'};
 return new Response(JSON.stringify({ok:true,data,...extra}),{status:200,headers:{'Content-Type':'application/json'}})
}
</script>'''
html=html.replace('<script>'+js+'</script>',mock+'<script>'+js+'</script>')
results=[]
with sync_playwright() as p:
 b=p.chromium.launch(executable_path='/usr/bin/chromium',headless=True,args=['--no-sandbox'])
 for width in [320,390,1280]:
  page=b.new_page(viewport={'width':width,'height':900})
  errs=[];page.on('pageerror',lambda e:errs.append(str(e)))
  page.set_content(html,wait_until='load')
  page.locator('#login-form [name=identifier]').fill('admin@example.com')
  page.locator('#login-form [name=password]').fill('placeholder')
  page.locator('#login-form button').click()
  page.locator('#exam-select option[value="cet"]').wait_for(state='attached',timeout=5000)
  page.select_option('#exam-select','cet')
  page.locator('#tabs [data-tab="import"]').click()
  page.get_by_text('One-Click Production Batch',exact=False).wait_for(timeout=5000)
  prod=page.locator('input[name="production_submit"]')
  assert prod.is_checked() and prod.is_enabled()
  page.locator('textarea[name="production_reason"]').fill('QA batch approval by authorized user')
  page.locator('input[name=file]').set_input_files({'name':'test.csv','mimeType':'text/csv','buffer':b'hello'})
  page.locator('#central-import-form button[type=submit]').click()
  page.locator('#batch-result').get_by_text('Submit Eligible Questions',exact=False).wait_for(timeout=7000)
  assert page.locator('#batch-status-filter').count()==1
  doc_width=page.evaluate('document.documentElement.scrollWidth')
  results.append({'width':width,'page_errors':errs,'doc_width':doc_width,'overflow':doc_width>width+2,'stage_success':True})
  page.close()
 b.close()
print(json.dumps(results,ensure_ascii=False,indent=2))
