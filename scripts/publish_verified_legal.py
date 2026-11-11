#!/usr/bin/env python3
"""Release-gated publication of Vertex Exam's public legal documents.

Default is validation-only. Never auto-infers identities, GST, office addresses,
refund/retention policies, or regulatory sign-off.

  python scripts/publish_verified_legal.py --config /secure/legal-public.json
  python scripts/publish_verified_legal.py --config /secure/legal-public.json --publish

The --publish operation is intentionally irreversible in the current working tree;
keep a backup, provide independent legal approval evidence and rerun source tests.
"""
from __future__ import annotations
import argparse
import datetime as dt
import hashlib
import json
import re
import sys
from pathlib import Path
from html import escape
from bs4 import BeautifulSoup

ROOT=Path(__file__).resolve().parents[1]
POLICIES=['privacy.html','terms.html','refunds.html','cancellation.html','delivery.html','grievance.html','data-rights.html']
REQUIRED=['legal_name','entity_type','registration_identifier','office_address','support_email','support_phone',
          'grievance_officer_name','grievance_email','grievance_phone','tax_disclosure',
          'retention_account','retention_location','retention_learning','retention_financial','retention_support',
          'retention_backups','processor_disclosure','hosting_and_transfer_disclosure','minors_eligibility_policy',
          'refund_review_disclosure','complaint_process_disclosure','policy_version',
          'effective_date','legal_signoff_name','legal_signoff_date','approval_evidence_reference']
APPROVALS=['verified_entity_and_contacts','refund_and_tax_classification_checked','data_retention_and_processors_verified',
           'minors_age_guardian_controls_verified','consent_and_data_rights_workflows_verified',
           'cashfree_google_play_terms_checked','grievance_officer_and_sla_operational',
           '2027_ecommerce_amendment_readiness_reviewed','legal_review_signed']
PLACEHOLDERS=re.compile(r'REPLACE|EXAMPLE|YOUR_OWN|TBD|PLACEHOLDER|\.invalid|example\.com|sample@',re.I)

def validate(c:dict)->list[str]:
    problems=[]
    for k in REQUIRED:
        v=c.get(k)
        if not isinstance(v,str) or not v.strip() or PLACEHOLDERS.search(v):problems.append(f'{k}: confirmed non-placeholder value required')
        elif len(v.strip())<3:problems.append(f'{k}: too short')
    for k in ['support_email','grievance_email']:
        v=c.get(k,'')
        if not isinstance(v,str) or '@' not in v or not re.fullmatch(r'[^\s@]+@[^\s@]+\.[A-Za-z]{2,}',v):problems.append(f'{k}: invalid email format')
    for k in ['support_phone','grievance_phone']:
        v=re.sub(r'[^\d+]','',str(c.get(k,'') or ''))
        if not re.fullmatch(r'\+?[0-9]{10,15}',v):problems.append(f'{k}: invalid contact number')
    for k in ['effective_date','legal_signoff_date']:
        try:dt.date.fromisoformat(c.get(k,''))
        except (ValueError,TypeError):problems.append(f'{k}: YYYY-MM-DD required')
    if c.get('legal_signoff_date') and c.get('effective_date'):
        try:
            if dt.date.fromisoformat(c['legal_signoff_date'])>dt.date.today():problems.append('legal_signoff_date: cannot be in future')
        except ValueError:pass
    if not re.fullmatch(r'[A-Za-z0-9._-]{5,48}',str(c.get('policy_version',''))):problems.append('policy_version: unsafe')
    ap=c.get('approvals')
    if not isinstance(ap,dict):problems.append('approvals: object required')
    else:
        for k in APPROVALS:
            if ap.get(k) is not True:problems.append('approvals.'+k+': signed release check missing')
    return problems

def publish(c:dict)->dict:
    web=ROOT/'web'
    files={}
    for name in POLICIES:
        p=web/name
        soup=BeautifulSoup(p.read_text(encoding='utf-8'),'html.parser')
        meta=soup.find('meta',attrs={'name':'robots'})
        if meta:meta['content']='index,follow'
        else:soup.head.append(soup.new_tag('meta',attrs={'name':'robots','content':'index,follow'}))
        label=soup.select_one('.policy-meta')
        if not label:raise RuntimeError(f'missing policy version label on {name}')
        label.string=f"Version {c['policy_version']} · Effective {c['effective_date']}"
        disclaimer=soup.select_one('.policy-review')
        if disclaimer:disclaimer.decompose()
        fields=soup.select('[data-legal-field]')
        if len(fields)<7:raise RuntimeError(f'missing operator placeholders on {name}')
        for field in fields:
            key=field['data-legal-field']
            if key not in c:raise RuntimeError('unknown template key '+key)
            field.string=c[key]
        # Remove editorial/pre-release guidance ONLY after all approvals have passed.
        editorial_starts=('निश्चित अवधि और backup deletion windows संचालन से पहले',
                          'Publish करने से पहले वास्तविक कानूनी operating entity',
                          'Current age/guardian controls का production gate अलग audit होगा।')
        for paragraph in soup.select('.policy-article p'):
            t=paragraph.get_text(' ',strip=True)
            if any(t.startswith(prefix) for prefix in editorial_starts):paragraph.decompose()
        # Replace implementation caveats with verified operating facts, not future promises.
        text=str(soup)
        replacements={
          'Source में वर्तमान Website plans':'वर्तमान Website plans',
          'Source में अभी paid checkout sandbox production-verified नहीं है।':'',
          'आयु-अनुकूल notice, parental verification और ऐसी data practices के लिए product controls launch से पहले जाँचना अनिवार्य है।':'आयु और अभिभावक संबंधी लागू शर्तों का विवरण इस नीति तथा Terms में दिया गया है।',
          'अठारह वर्ष से कम आयु के उपयोगकर्ता के लिए age-appropriate notices, आवश्यकता होने पर verifiable parental consent और बच्चों के डेटा पर लागू प्रतिबंधों की तकनीकी जाँच production से पहले अनिवार्य है।':'अठारह वर्ष से कम आयु के उपयोगकर्ताओं के लिए आयु-उपयुक्त notices, आवश्यक अभिभावकीय सत्यापन और लागू प्रतिबंधों के अनुरूप संचालन किया जाता है।',
          'कानूनी शिकायत समय-सीमा, designated Grievance Officer की पहचान और संपर्क विवरण production launch से पहले verified operator द्वारा प्रकाशित किया जाना अनिवार्य है ; किसी अप्रमाणित अधिकारी, ईमेल या fixed response SLA को इस page पर गढ़ा नहीं गया है।':'नियुक्त अधिकारी और सत्यापित शिकायत संपर्क विवरण ऊपर दिए गए हैं; लागू शिकायत समय-सीमा के लिए हमारे grievance process और वैधानिक अधिकार देखें।',
          'इस policy का content वर्तमान product flows से मिलाया गया है;':'',
          'कार्यालय और contact की verified जानकारी ऊपर प्रकाशित operator section में प्रदर्शित होगी।':'सत्यापित कार्यालय और संपर्क का विवरण ऊपर उपलब्ध है।',
          'स्टूडेंट और GSM payment product flows source में':'स्टूडेंट और GSM payment product flows में',
        }
        for a,b in replacements.items():text=text.replace(a,b)
        p.write_text(text,encoding='utf-8')
        files[name]=hashlib.sha256(p.read_bytes()).hexdigest()
    # In the public Contact page, show exactly the same legal identity and verified contacts.
    p=web/'contact.html';s=BeautifulSoup(p.read_text(encoding='utf-8'),'html.parser')
    wrapper=s.select_one('main .split > div')
    if wrapper:
        for par in wrapper.find_all('p'):
            if 'Office:' in par.get_text():par.decompose()
        block=BeautifulSoup('<div class="published-operator-contact"><p><strong>Operated by:</strong> '+escape(c['legal_name'])+' ('+escape(c['entity_type'])+')</p><p><strong>Registered office:</strong> '+escape(c['office_address'])+'</p><p><strong>Customer support:</strong> '+escape(c['support_email'])+' · '+escape(c['support_phone'])+'</p><p><strong>Grievance Officer:</strong> '+escape(c['grievance_officer_name'])+' · '+escape(c['grievance_email'])+'</p></div>','html.parser').div
        wrapper.insert(1,block)
    p.write_text(str(s),encoding='utf-8')
    files['contact.html']=hashlib.sha256(p.read_bytes()).hexdigest()
    # Make approved public legal pages discoverable; retain private registration noindex.
    sitemap=web/'sitemap.xml'
    if sitemap.is_file():
        data=sitemap.read_text()
        for name in POLICIES:
            url=f'https://vertexexam.in/{name}'
            if url not in data:data=data.replace('</urlset>',f'<url><loc>{url}</loc></url>\n</urlset>')
        sitemap.write_text(data)
    # Keep Laravel static output synchronized with source only when publish called.
    for name in [*POLICIES,'contact.html','sitemap.xml']:
        src=web/name;dest=ROOT/'backend/public'/name
        if src.is_file():dest.parent.mkdir(parents=True,exist_ok=True);dest.write_bytes(src.read_bytes())
    manifest={'policy_version':c['policy_version'],'effective_date':c['effective_date'],
              'legal_signoff_name':c['legal_signoff_name'],'legal_signoff_date':c['legal_signoff_date'],
              'approval_evidence_reference':c['approval_evidence_reference'],
              'file_sha256':files,'release_checks':c['approvals']}
    output=ROOT/'docs/LEGAL_PUBLICATION_MANIFEST.json'
    output.write_text(json.dumps(manifest,ensure_ascii=False,indent=2)+'\n')
    return manifest

def main()->int:
    ap=argparse.ArgumentParser(description=__doc__)
    ap.add_argument('--config',type=Path,required=True)
    ap.add_argument('--publish',action='store_true',help='Publish after approvals; default checks only')
    args=ap.parse_args()
    try:c=json.loads(args.config.read_text(encoding='utf-8'))
    except (OSError,ValueError) as e:print('Invalid config:',e,file=sys.stderr);return 2
    issues=validate(c)
    if issues:
        print('BLOCKED: Legal publication requirements not met:')
        for issue in issues:print(' - '+issue)
        return 2
    if not args.publish:
        print('VALIDATED: operator-supplied details and signed checks present; no files modified. Run --publish only after independent verification.')
        return 0
    print('PUBLISHED after operator review: ',len(publish(c)['file_sha256']),'pages; run web + Laravel smoke tests.')
    return 0

if __name__=='__main__':raise SystemExit(main())
