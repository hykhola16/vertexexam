"""Fail-closed legal release and source-integrity tests (without live provider calls)."""
from __future__ import annotations
import importlib.util
import json
import tempfile
import unittest
from pathlib import Path
from bs4 import BeautifulSoup

ROOT=Path(__file__).resolve().parents[1]
WEB=ROOT/'web'
SPEC=importlib.util.spec_from_file_location('legal_publisher', ROOT/'scripts/publish_verified_legal.py')
publisher=importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(publisher)

class PublicLegalGateTests(unittest.TestCase):
 def test_example_config_does_not_authorize_publication(self):
  c=json.loads((ROOT/'config/legal-public.example.json').read_text())
  issues=publisher.validate(c)
  self.assertGreater(len(issues),10)
  self.assertIn('approvals.legal_review_signed: signed release check missing',issues)
 def test_all_seven_policy_pages_have_prepublication_safety_and_identity(self):
  for name in publisher.POLICIES:
   s=BeautifulSoup((WEB/name).read_text(),'html.parser')
   approved=(ROOT/'docs/LEGAL_PUBLICATION_MANIFEST.json').exists()
   self.assertIn('index,follow' if approved else 'noindex,follow',s.select_one('meta[name=robots]')['content'])
   self.assertEqual(bool(s.select_one('.policy-review')),not approved,name)
   self.assertTrue(s.select_one('[data-legal-operator]'),name)
   self.assertGreaterEqual(len(s.select('[data-legal-field]')),7,name)
   self.assertTrue(s.select_one('nav.policy-next'),name)
 def test_privacy_disclosures_have_real_retention_release_fields(self):
  s=BeautifulSoup((WEB/'privacy.html').read_text(),'html.parser')
  self.assertEqual(len(s.select('.policy-table tbody tr')),5)
  names=[x['data-legal-field'] for x in s.select('[data-legal-field]')]
  for key in ['retention_account','retention_learning','retention_financial','retention_support','retention_backups','processor_disclosure']:
   self.assertIn(key,names)
 def test_public_contact_has_notice_and_receipt_copy(self):
  s=BeautifulSoup((WEB/'contact.html').read_text(),'html.parser')
  self.assertTrue(s.select_one('#privacy-notice-ack[required]'))
  self.assertTrue(s.select_one('select[name=category][required]'))
  self.assertIn('response.complaint_copy',(WEB/'assets/public-site.js').read_text())
  api=(ROOT/'backend/app/Http/Controllers/Api/V1/PublicContactController.php').read_text()
  self.assertIn('privacy_notice_acknowledged',api)
  self.assertIn('complaint_copy',api)
 def test_consent_receipts_have_additive_migration(self):
  migration=(ROOT/'backend/database/migrations/2026_11_08_000101_add_legal_consent_evidence.php').read_text()
  self.assertIn('privacy_notice_acknowledged_at',migration)
  self.assertIn('public_recognition_consented_at',migration)
  self.assertIn('terms_accepted_at',migration)
  gsm=(ROOT/'backend/app/Http/Controllers/Api/V1/Gsm/GsmPublicController.php').read_text()
  self.assertIn("'policy_version'=>config('legal.policy_version')",gsm)
 def test_publication_only_in_mocked_approved_directory(self):
  c=json.loads((ROOT/'config/legal-public.example.json').read_text())
  for k in publisher.REQUIRED:
   c[k]={
     'support_email':'support@alpha.test','grievance_email':'grievance@alpha.test',
     'support_phone':'+919123456789','grievance_phone':'+919123456788',
     'effective_date':'2026-11-08','legal_signoff_date':'2026-11-08',
     'policy_version':'2026-11-08-v1.1'} .get(k,'Confirmed Alpha Institute details for CI test')
  c['approvals']={k:True for k in publisher.APPROVALS}
  self.assertEqual(publisher.validate(c),[])
  with tempfile.TemporaryDirectory() as td:
   folder=Path(td);(folder/'web').mkdir();(folder/'backend/public').mkdir(parents=True);(folder/'docs').mkdir()
   for name in publisher.POLICIES+['contact.html','sitemap.xml']:
    (folder/'web'/name).write_bytes((WEB/name).read_bytes())
   old=publisher.ROOT
   try:
    publisher.ROOT=folder
    report=publisher.publish(c)
   finally:publisher.ROOT=old
   self.assertEqual(len(report['file_sha256']),8)
   s=BeautifulSoup((folder/'web/privacy.html').read_text(),'html.parser')
   self.assertIn('index,follow',s.select_one('meta[name=robots]')['content'])
   self.assertNotIn('noindex',s.select_one('meta[name=robots]')['content'])
   self.assertFalse(s.select('.policy-review'))
   self.assertIn(c['legal_name'],s.select_one('[data-legal-operator]').get_text())
   self.assertIn('Confirmed Alpha Institute',s.get_text())
   self.assertEqual((folder/'backend/public/privacy.html').read_bytes(),(folder/'web/privacy.html').read_bytes())

if __name__=='__main__':unittest.main()
