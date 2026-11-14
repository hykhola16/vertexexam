"""User-facing product name is Vertex Exam (not the development project codename)."""
from pathlib import Path
import re,unittest
ROOT=Path(__file__).resolve().parents[1]
class VertexExamBrandingTests(unittest.TestCase):
 def test_web_html_brand(self):
  for p in (ROOT/'web').glob('*.html'):
   s=p.read_text('utf-8')
   self.assertNotRegex(s,r'(?i)vertex\s*exam\s*(?:v?2\.0)')
 def test_android_welcome(self):
  s=(ROOT/'android/app/src/main/java/in/vertexexam/app/ui/AuthScreens.kt').read_text()
  self.assertIn('UI01BrandHeader(',s)
  design=(ROOT/'android/app/src/main/java/in/vertexexam/app/ui/UI01Design.kt').read_text()
  self.assertIn('Text("Vertex Exam"',design)
 def test_android_app_label(self):
  s=(ROOT/'android/app/src/main/AndroidManifest.xml').read_text()
  self.assertIn('android:label="Vertex Exam"',s)
 def test_app_name(self):
  self.assertIn('APP_NAME="Vertex Exam"',(ROOT/'backend/.env.example').read_text())
 def test_web_deployment_copy(self):
  for p in (ROOT/'web').glob('*.html'):
   self.assertEqual(p.read_bytes(),(ROOT/'backend/public'/p.name).read_bytes(),p.name)
 def test_single_active_wordmark(self):
  from PIL import Image
  a=ROOT/'web/assets/approved/vertexexam-approved-wordmark.png'
  b=ROOT/'backend/public/assets/approved/vertexexam-approved-wordmark.png'
  self.assertEqual(a.read_bytes(),b.read_bytes())
  self.assertEqual(Image.open(a).size,(478,116))
if __name__=='__main__':unittest.main()
