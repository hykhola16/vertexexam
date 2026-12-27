import unittest
import re
from pathlib import Path
from bs4 import BeautifulSoup

ROOT=Path(__file__).resolve().parents[1]
WEB=ROOT/'web'
PUBLIC=['index.html','features.html','exams.html','pricing.html','about.html','contact.html','help.html','privacy.html','terms.html','refunds.html','cancellation.html','delivery.html','grievance.html','data-rights.html','gsm/index.html','gsm/register.html']
POLICY=['privacy.html','terms.html','refunds.html','cancellation.html','delivery.html','grievance.html','data-rights.html']

class PublicFooterAndLegalTests(unittest.TestCase):
 def test_one_identical_footer_on_every_public_page(self):
  html=[]
  for name in PUBLIC:
   doc=BeautifulSoup((WEB/name).read_text(),'html.parser');f=doc.select('footer.ve-footer');self.assertEqual(len(f),1,name)
   html.append(re.search(r"<footer\b.*?</footer>", (WEB/name).read_text(),re.S).group())
  self.assertTrue(all(item==html[0] for item in html))
 def test_all_public_pages_load_footer_stylesheet(self):
  for name in PUBLIC:
   d=BeautifulSoup((WEB/name).read_text(),'html.parser')
   self.assertTrue(any('unified-footer.css' in a.get('href','') for a in d.select('link[rel=stylesheet]')),name)
 def test_footer_internal_links_resolve(self):
  d=BeautifulSoup((WEB/'index.html').read_text(),'html.parser')
  for a in d.select('footer.ve-footer a[href]'):
   href=a.get('href','')
   if href.startswith('https://play.google.com/store/apps/details?id=in.vertexexam.app'):
    continue
   self.assertTrue(href.startswith('/'),href)
   url=href.split('#')[0].split('?')[0]
   if url=='/': name='index.html'
   elif url=='/gsm':name='gsm/index.html'
   elif url=='/gsm/register':name='gsm/register.html'
   else:name=url.lstrip('/')+'.html'
   self.assertTrue((WEB/name).is_file(),href)
 def test_all_legals_are_substantive_and_accurate_scope(self):
  for filename in POLICY:
   d=BeautifulSoup((WEB/filename).read_text(),'html.parser')
   self.assertTrue(d.select_one('main#main'))
   self.assertGreaterEqual(len(d.select('main h2')),4,filename)
   self.assertGreater(len(d.main.get_text(' ',strip=True)),1300,filename)
   self.assertTrue(d.select_one('.policy-meta'),filename)
   self.assertNotIn('Part 13 does not collect any payment',str(d))
   manifest=ROOT/'docs/LEGAL_PUBLICATION_MANIFEST.json'
   self.assertIn('index,follow' if manifest.exists() else 'noindex,follow', d.select_one('meta[name=robots]')['content'])
 def test_mandatory_public_consent_links_to_legal(self):
  # GSM is a session-based wizard. The mandatory consent checkbox is rendered
  # at the payment step, not in the anonymous registration shell.
  html=(WEB/'gsm/register.html').read_text()
  js=(WEB/'gsm/assets/gsm-register.js').read_text()
  self.assertIn('gsm-register.js',html)
  self.assertIn('name="agree" value="1" required',js)
  for path in ['/privacy','/terms','/refunds','/delivery']:
   self.assertIn('href="'+path+'"',js)
  backend=(ROOT/'backend/app/Http/Controllers/Api/V1/Gsm/GsmSupporterController.php').read_text()
  self.assertIn("'agree'=>'required|accepted'",backend)
 def test_student_signup_and_billing_have_disclosures(self):
  source=(WEB/'assets/student-app.js').read_text()
  for k in ['accepted_terms','/refunds','/privacy','/cancellation']:
   self.assertIn(k,source)
 def test_no_stale_payment_content_in_marketing_pages(self):
  for name in ['about.html','help.html','refunds.html']:
   content=(WEB/name).read_text()
   self.assertNotIn('Part 13 does not collect any payment',content)
   self.assertNotIn('Part 15 will add verified checkout',content)
   self.assertNotIn('Payment processing and GSM activation are scheduled for a later release',content)
 def test_laravel_copy_in_sync(self):
  for name in PUBLIC+['assets/unified-footer.css','assets/legal-pages.css','assets/student-app.js','gsm/assets/gsm-register.js','gsm/assets/gsm.css']:
   self.assertEqual((WEB/name).read_bytes(),(ROOT/'backend/public'/name).read_bytes(),name)
 def test_contact_support_form_has_valid_link(self):
  d=BeautifulSoup((WEB/'contact.html').read_text(),'html.parser')
  self.assertTrue(d.select_one('#public-contact'))
  self.assertTrue(d.select_one('form#public-contact'))
 def test_pricing_gsm_and_home_footer_not_duplicated(self):
  for name in ['index.html','pricing.html','gsm/index.html','gsm/register.html']:
   d=BeautifulSoup((WEB/name).read_text(),'html.parser')
   self.assertEqual(len(d.find_all('footer')),1,name)

if __name__=='__main__':unittest.main()
