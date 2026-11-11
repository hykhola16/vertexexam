"""Part 16 student Exams/Syllabus frontend regression source contracts."""
import unittest
from pathlib import Path
BASE=Path(__file__).resolve().parents[1]
WEB=BASE/'web'
PUBLIC=BASE/'backend/public'
JS=(WEB/'assets/student-app.js').read_text()
CSS=(WEB/'assets/student-parity.css').read_text()
ROUTES=(BASE/'backend/routes/api.php').read_text()
CONTROLLER=(BASE/'backend/app/Http/Controllers/Api/V1/ExamCatalogController.php').read_text()

class StudentExamsSyllabusContracts(unittest.TestCase):
 def test_missing_navigation_handlers_are_implemented(self):
  self.assertIn('async function examsPage()',JS)
  self.assertIn('async function syllabus(slug)',JS)
  self.assertIn("case 'exams':await examsPage()",JS)
  self.assertIn("return await syllabus(parts[1])",JS)
 def test_only_published_snapshot_route_is_used(self):
  self.assertIn('await get(`/exams/${clean}/syllabus`)',JS)
  self.assertIn('const clean=segment(slug)',JS)
  self.assertIn("Route::get('{exam:slug}/syllabus', 'syllabus')",ROUTES)
  self.assertIn("$this->readable($exam)",CONTROLLER)
 def test_nested_taxonomy_and_escaped_names(self):
  for part in ['subjects','masters','categories','concepts']:
   self.assertIn('syllabusItems(',JS)
   self.assertIn(part,JS)
  self.assertIn('s(label(con,ctx.lang))',JS)
  self.assertIn('s(label(cat,ctx.lang))',JS)
 def test_existing_primary_exam_api_is_reused(self):
  self.assertIn("btn(t('मुख्य परीक्षा चुनें','Select Exam'),'set-exam'",JS)
  self.assertIn("put('/auth/exam-preferences'",JS)
  self.assertNotIn('/api/v1/admin',JS)
 def test_public_asset_copies_are_identical(self):
  for asset in ['student-app.js','student-parity.css']:
   self.assertEqual((WEB/'assets'/asset).read_bytes(),(PUBLIC/'assets'/asset).read_bytes())
 def test_mobile_and_keyboard_accessibility_styles(self):
  self.assertIn('.vx-syllabus-subject>summary',CSS)
  self.assertIn('@media(max-width:580px)',CSS)
  self.assertIn('aria-current',JS)

if __name__=='__main__':unittest.main()
