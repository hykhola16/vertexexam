import json
from pathlib import Path
import unittest
ROOT=Path(__file__).resolve().parents[1]
class ReleaseContractTests(unittest.TestCase):
 def setUp(self):
     self.contract=json.loads((ROOT/'manifests/release_contract.json').read_text(encoding='utf-8'))
     self.screens=json.loads((ROOT/'manifests/screen_registry.json').read_text(encoding='utf-8'))
 def test_identity_and_versions(self):
  self.assertEqual(self.contract['android']['applicationId'],'in.vertexexam.app')
  self.assertEqual(self.contract['android']['versionName'],'2.0.22')
  self.assertEqual(self.contract['android']['versionCode'],44)
 def test_screen_ids_complete(self):
  self.assertEqual([s['id'] for s in self.screens['screens']],[f'{i:02d}' for i in range(1,26)])
  self.assertEqual(len(set(s['reference_filename'] for s in self.screens['screens'])),25)
 def test_no_legacy_modules(self):
  self.assertTrue({'jobs','community','vini_chat','referrals','partners','youtube_video_v1'}.issubset(self.contract['excluded_v1']))
 def test_otp_password_login(self):
  self.assertEqual(self.contract['otp']['digits'],6)
  self.assertEqual(self.contract['otp']['expires_minutes'],10)
  self.assertIn('whatsapp_otp',self.contract['otp']['login_modes'])
  self.assertIn('password',self.contract['otp']['login_modes'])
 def test_docs_and_sources(self):
  self.assertTrue((ROOT/'android/core/adaptive/src/main/java/in/vertexexam/core/adaptive/VertexAdaptive.kt').exists())
  self.assertTrue((ROOT/'backend/routes/api.php').exists())
  self.assertTrue((ROOT/'web/assets/styles.css').exists())
  self.assertTrue((ROOT/'docs/SCREEN_REFERENCE_MATRIX.md').exists())
if __name__=='__main__':unittest.main()
