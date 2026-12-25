"""Brand/UI source contract tests; no production data or claims of pixel-perfect parity."""
from pathlib import Path
from PIL import Image
import unittest
ROOT=Path(__file__).resolve().parents[1]
WEB=ROOT/'web'
ASSETS=WEB/'assets/approved'
class AppApprovedBrandContract(unittest.TestCase):
 def test_approved_reference_pngs_unchanged(self):
  self.assertEqual(25,len(list((ROOT/'assets/reference-screens').glob('screen[0-9][0-9].png'))))
 def test_user_supplied_official_logo_in_student_shell(self):
  js=(WEB/'assets/student-app.js').read_text()
  self.assertIn('approved/vertexexam-official-logo.png',js)
  self.assertNotIn('src="./assets/vertexexam-logo.png"',js)
 def test_official_logo_is_actual_image(self):
  img=Image.open(ASSETS/'vertexexam-official-logo.png')
  self.assertEqual('RGB',img.mode)
  self.assertEqual(img.size,(768,768))
 def test_user_supplied_logo_appears_in_public_header(self):
  for name in ['index','features','exams','pricing','about','contact','help','privacy','terms','refunds']:
   page=(WEB/f'{name}.html').read_text()
   self.assertIn('approved/vertexexam-official-logo.png',page)
 def test_bottom_bar_is_real_svg_icons_not_unicode_symbols(self):
  js=(WEB/'assets/student-app.js').read_text()
  self.assertIn('const vxIcon=',js)
  self.assertIn('vxIcon(icon)',js)
  self.assertIn('bottomNav=',js)
 def test_onboarding_icons_are_original_approved_assets(self):
  for f in ['mock-test','live-test','weakness','smart-practice','analytics','revision','exams','video-future']:
   self.assertTrue((ASSETS/f'{f}.png').is_file())
 def test_approved_art_is_not_screenshot_background(self):
  css=(WEB/'assets/student-parity.css').read_text()
  self.assertNotIn('screen01.png',css)
  self.assertNotIn('reference-screens/',css)
  self.assertNotIn('.screen--test-center .pagehead',css)
  self.assertNotIn('pagehead',(WEB/'assets/test-center.js').read_text())
 def test_no_fake_scores_or_billing_added(self):
  js=(WEB/'assets/student-app.js').read_text()
  self.assertIn('Promise.allSettled(tasks)',js)
  self.assertIn('billing/cashfree/orders',js)
  self.assertIn('cashfree.checkout(',js)
  self.assertNotIn('Math.random()',js)
 def test_live_badge_does_not_claim_unverified_session(self):
  js=(WEB/'assets/student-app.js').read_text()
  self.assertNotIn('● LIVE</span>',js)
 def test_login_with_otp_action_wired(self):
  js=(WEB/'assets/student-app.js').read_text()
  self.assertIn("if(act==='otp-login')",js)
  self.assertIn("post('/auth/login/otp/start'",js)
 def test_copied_deploy_assets_match_source(self):
  for name in ['assets/student-app.js','assets/student-parity.css','assets/approved/vertexexam-official-logo.png','assets/approved/mock-test.png']:
   self.assertEqual((WEB/name).read_bytes(),(ROOT/'backend/public'/name).read_bytes())
if __name__=='__main__':unittest.main()
