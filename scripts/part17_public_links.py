#!/usr/bin/env python3
"""Validate local href targets on Vertex Exam public pages (not live HTTP links)."""
from pathlib import Path
from html.parser import HTMLParser
from urllib.parse import urljoin,urlparse
import json,sys
R=Path(__file__).resolve().parent.parent/'web'
PAGES=['index.html','about.html','features.html','exams.html','pricing.html','help.html','contact.html','privacy.html','terms.html','refunds.html','cancellation.html','delivery.html','grievance.html','data-rights.html','gsm/index.html','gsm/register.html']
class Anchors(HTMLParser):
 def __init__(self):super().__init__();self.urls=[]
 def handle_starttag(self,tag,attrs):
  if tag=='a':
   a=dict(attrs)
   if a.get('href'):self.urls.append(a['href'])

def run():
 errors=[];tested=0
 for page in PAGES:
  parser=Anchors();parser.feed((R/page).read_text(encoding='utf-8'))
  for href in parser.urls:
   dest=urlparse(urljoin('https://vertexexam.in/'+page,href))
   if dest.scheme not in {'http','https'} or dest.netloc!='vertexexam.in':continue
   rel=dest.path.lstrip('/')
   # Resolve clean, extensionless marketing URLs exactly as the public Laravel
   # router and static Apache rewrite do, without masking broken links.
   aliases={'':'index.html','gsm':'gsm/index.html','gsm/register':'gsm/register.html',
            'gsm/dashboard':'gsm/register.html','student':'student.html'}
   rel=aliases.get(rel,rel)
   if rel.endswith('/'):rel+='index.html'
   tested+=1
   candidate=R/rel
   if not candidate.is_file() and not Path(rel).suffix:
    candidate=R/(rel+'.html')
   if not candidate.is_file():errors.append({'page':page,'href':href,'missing_target':rel})
 print(json.dumps({'public_pages':len(PAGES),'internal_links_checked':tested,'missing_targets':errors,'status':'PASS' if not errors else 'FAIL'},indent=2))
 return 0 if not errors else 1
if __name__=='__main__':sys.exit(run())
