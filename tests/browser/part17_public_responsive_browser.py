from pathlib import Path
from bs4 import BeautifulSoup
from urllib.parse import urljoin,urlparse
from playwright.sync_api import sync_playwright
from base64 import b64encode
import json,mimetypes
ROOT=Path(__file__).resolve().parents[2]
web=ROOT/'web'
files=['index.html','about.html','features.html','exams.html','pricing.html','help.html','contact.html','privacy.html','terms.html','refunds.html','cancellation.html','delivery.html','grievance.html','data-rights.html','gsm/index.html','gsm/register.html']
report=[];fails=[]
with sync_playwright() as p:
  browser=p.chromium.launch(executable_path='/usr/bin/chromium',headless=True,args=['--no-sandbox','--disable-dev-shm-usage'])
  for f in files:
    soup=BeautifulSoup((web/f).read_text(encoding='utf-8'),'html.parser')
    url='https://vertexexam.in/'+f
    for t in soup.select('script'): t.decompose()
    for t in soup.select('link[rel="stylesheet"]'):
      href=t.get('href','')
      u=urlparse(urljoin(url,href))
      local=web/u.path.lstrip('/')
      if local.is_file():
        st=soup.new_tag('style');st.string=local.read_text(encoding='utf-8');t.replace_with(st)
      else:t.decompose()
    for img in soup.select('img[src]'):
      src=img.get('src','');u=urlparse(urljoin(url,src));local=web/u.path.lstrip('/')
      if local.is_file() and local.stat().st_size<3000000:
        mime=mimetypes.guess_type(str(local))[0] or 'application/octet-stream'
        img['src']='data:'+mime+';base64,'+b64encode(local.read_bytes()).decode('ascii')
    for width in [320,390,1280]:
      page=browser.new_page(viewport={'width':width,'height':850})
      errs=[];page.on('pageerror',lambda e:errs.append(str(e)))
      page.set_content(str(soup),wait_until='domcontentloaded',timeout=15000)
      page.wait_for_timeout(60)
      actual=page.evaluate('document.documentElement.scrollWidth')
      ok=actual<=width+2 and not errs
      if not ok:fails.append({'page':f,'width':width,'scroll_width':actual,'errors':errs})
      report.append({'page':f,'viewport':width,'scroll_width':actual,'no_horizontal_overflow':actual<=width+2,'page_errors':len(errs)})
      page.close()
  browser.close()
summary={'tested_pages':len(files),'viewports':[320,390,1280],'total_cases':len(report),'failed_cases':len(fails),'failures':fails,'checks':report}
(ROOT/'reports').mkdir(parents=True,exist_ok=True)
(ROOT/'reports/PART17_PUBLIC_LAYOUT.json').write_text(json.dumps(summary,indent=2,ensure_ascii=False))
print('LAYOUT_STATUS', 'PASS' if not fails else 'FAIL','cases',len(report),'fails',len(fails));print(json.dumps(fails[:25],ensure_ascii=False,indent=2))
