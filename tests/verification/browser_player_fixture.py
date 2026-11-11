"""Visual smoke tests of genuine StudentPlayer.render() with local in-memory model states.
No real backend or production student data; do not present these as E2E screenshots.
"""
from pathlib import Path
from playwright.sync_api import sync_playwright
import json
B=Path(__file__).resolve().parents[2]
CSS=(B/'web/assets/student-player-upgrade.css').read_text()
CODE=(B/'web/assets/student-player.js').read_text()
CODE=CODE.replace("import {get,post,put,segment,newIdempotencyKey} from './student-api.js';",'const get=()=>Promise.resolve({});const post=()=>Promise.resolve({});const put=()=>Promise.resolve({});const segment=x=>x;const newIdempotencyKey=()=>"test-only";')
CODE=CODE.replace('export const ','const ').replace('export function ','function ').replace('export class ','class ')
CODE+='\nwindow.UpgradedStudentPlayer=StudentPlayer;'
# Helpers: explicit non-production fixtures, no server interaction.
hi='निम्नलिखित चित्र और विवरण के आधार पर सही विकल्प चुनें। यदि विकल्प कई पंक्तियों में हो तो सभी शब्द पढ़े जा सकें। '*4
en='Choose the correct option using the following diagrams and statements. Every word must remain readable even when options have many sentences. '*4
q={'stem_hi':hi,'stem_en':en,'media':[],
   'options':[{'label':x,'text_hi':'दीर्घ विकल्प जिसमें हिन्दी शब्द हैं। '*9,'text_en':'Very long English option with multiple words. '*9,'role':'answer'} for x in 'ABCD']}
baseSession={'status':'active','attempt_id':1,'id':1,'question_count':20,
 'palette':[{'position':p,'state':'answered' if p%3==0 else 'blank','marked_for_review':p%5==0} for p in range(1,21)]}
correct={'correct_label':'B','selected_label':'C','classification':'wrong',
'explanation_hi':('भारत का संविधान प्रश्नों के संदर्भ में यह विस्तृत हिन्दी व्याख्या है। '*30),
'explanation_en':('This is a detailed explanatory text for an examination question. '*30)}
OUT=B/'docs/qa/player_fixture_evidence';OUT.mkdir(exist_ok=True,parents=True)
with sync_playwright() as pw:
 browser=pw.chromium.launch(executable_path='/usr/bin/chromium',headless=True,args=['--no-sandbox'])
 for typ,name,w,h in [('practice','phone_320',320,640),('practice','phone_393',393,852),('practice','tablet_820',820,1180),('practice','desktop_1366',1366,768),('mock','mock_393',393,852),('practice','landscape_640',640,360),('practice','small_phone_320x568',320,568)]:
  page=browser.new_page(viewport={'width':w,'height':h},device_scale_factor=1)
  page.set_content(f'<html><head><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{{margin:0;font-family:Arial,sans-serif;--bg:#f4f7fc;--surface:#fff;--ink:#182842;--edge:#dbe4f0;--muted:#526279}}.btn{{border:1px solid #ccd5e1;border-radius:8px;background:white;padding:8px;font-size:14px}}.btn.primary{{background:#2563eb;color:white}}</style><style>{CSS}</style></head><body><div id="root"></div></body></html>')
  page.add_script_tag(content=CODE)
  state={**baseSession, 'server_now':'2026-11-06T10:00:00Z','deadline_at':'2026-11-06T12:00:00Z'}
  page.evaluate('''({typ,q,state,feedback})=>{
      const root=document.querySelector('#root');
      const player=new window.UpgradedStudentPlayer(typ,1,{onView:html=>root.innerHTML=html,onToast:()=>{},onDone:()=>{}});
      player.state=state;player.question=q;player.position=1;player.bookmarked=true;player.selectedLabel=typ==='practice'?'C':'A';
      player.feedback=typ==='practice'?feedback:null;player.loadMedia=async()=>{};
      player.render();window.demoPlayer=player;
  }''',{'typ':typ,'q':q,'state':state,'feedback':correct})
  d=page.evaluate('''()=>{const h=document.querySelector('.vx-p-header').getBoundingClientRect(),f=document.querySelector('.vx-p-footer').getBoundingClientRect(),c=document.querySelector('.vx-p-scroll');
     return{vw:innerWidth,pageWidth:document.documentElement.scrollWidth,footerTop:f.top,footerBottom:f.bottom,headBottom:h.bottom,contentTop:c.getBoundingClientRect().top,contentHeight:c.clientHeight,contentScrollHeight:c.scrollHeight}}''')
  assert d['pageWidth']<=w+2,(name,'horizontal overflow',d)
  assert d['footerBottom']<=h+2,(name,'footer clipped',d)
  assert d['contentHeight']>50,(name,'not enough content viewport',d)
  assert d['contentScrollHeight']>d['contentHeight'],(name,'content not scrolling',d)
  assert page.locator('.vx-lang-hi').count()>=5
  assert page.locator('.vx-lang-en').count()>=5
  if typ=='mock':
   assert page.locator('.vx-p-correct').count()==0
   assert page.locator('.vx-p-wrong').count()==0
   assert page.locator('[data-player="report-open"]').count()==0
  else:
   assert page.locator('.vx-p-wrong').count()==1
   assert page.locator('.vx-p-correct').count()==1
   assert page.locator('[data-player="report-open"]').count()==1
   page.evaluate("()=>window.demoPlayer.explain('hi')")
   page.wait_for_timeout(1350)
   assert len(page.locator('#vx-p-explanation-text').inner_text())>10
  page.screenshot(path=str(OUT/(name+'.png')),full_page=False)
  print(name,'PASS',d)
  page.close()
 browser.close()
print('OFFLINE_VISUAL_FIXTURE_CASES=7; NO BACKEND E2E')
