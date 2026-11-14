import json,re,unittest,zipfile
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
B=ROOT/'backend'
def read(path):return (ROOT/path).read_text(encoding='utf-8')
class TestPart04Isolation(unittest.TestCase):
 def test_all_original_images_present_and_valid(self):
  assets=ROOT/'assets/reference-screens'
  self.assertEqual(25,len(list(assets.glob('screen??.png'))))
  for i in range(1,26):
   b=(assets/f'screen{i:02}.png').read_bytes()
   self.assertTrue(b.startswith(b'\x89PNG\r\n\x1a\n'))
  z=ROOT/'assets/reference-25-screens/Vertex_Exam_25_Screens_PNG.zip'
  self.assertFalse(z.exists())  # standalone references replace bundled ZIP
 def test_scoped_table_boundaries(self):
  s=read('backend/database/migrations/2026_11_05_000006_create_exam_scoped_taxonomy.php')
  for name in ['exams','exam_subjects','exam_master_topics','exam_category_topics','exam_micro_concepts','exam_concept_prerequisites']:
   self.assertIn("Schema::create('"+name+"'",s)
  for v in ["['exam_subject_id','exam_id']","['master_topic_id','exam_id','exam_subject_id']","['category_topic_id','exam_id','exam_subject_id']","['concept_id','exam_id']","['prerequisite_concept_id','exam_id']"]:
   self.assertIn(v,s)
 def test_no_auto_cross_exam_sharing_and_distinct_difficulty(self):
  code=read('backend/app/Domain/Taxonomy/ExamIsolation.php')
  self.assertIn('explicit admin approval',code)
  schema=read('backend/database/migrations/2026_11_05_000006_create_exam_scoped_taxonomy.php')
  for v in ['easy_pct','medium_pct','hard_pct','expected_time_seconds']:
   self.assertIn(v,schema)
 def test_published_immutable_snapshots(self):
  s=read('backend/app/Services/Taxonomy/SyllabusPublisher.php')
  for k in ['snapshot_sha256','snapshot_json','lockForUpdate','SyllabusRules::validateExamTree','PrerequisiteGraph::assertAcyclic']:
   self.assertIn(k,s)
  self.assertIn('where(\'exam_id\',$exam->id)',s)
  self.assertIn('where(\'status\',\'published\')',read('backend/app/Http/Controllers/Api/V1/ExamCatalogController.php'))
 def test_public_scoping_and_admin_permission(self):
  routes=read('backend/routes/api.php')
  for k in ['ExamCatalogController','ExamManagementController','TaxonomyController','permission:exams.read','permission:exams.manage','abilities:admin']:
   self.assertIn(k,routes)
  self.assertIn('admin',read('backend/app/Services/Auth/SessionIssuer.php'))
 def test_student_preference_is_published_exam_only(self):
  s=read('backend/app/Http/Controllers/Api/V1/AuthController.php')
  self.assertGreaterEqual(s.count("Rule::exists('exams','slug')->where('status','published')"),2)
  self.assertIn("'exam_id'=>$exam->id",s)
 def test_future_part_contracts_unambiguous(self):
  s=read('docs/PART_04_CROSS_PART_CONTRACTS.md')
  for n in ['Part 04:','Part 05:','Part 06:','Part 09:','Part 10:','Part 11:']:
   self.assertIn(n,s)
  self.assertIn('PLANNED, NOT YET BUILT',s)
 def test_admin_ui_real_backend_apis_and_no_local_storage_tokens(self):
  s=read('web/assets/exam-admin.js')
  self.assertIn("'auth/login/password'",s)
  self.assertIn('admin/exams/',s)
  self.assertNotIn('localStorage',s)
  self.assertNotIn('sessionStorage',s)
  html=read('web/exam-syllabus-admin.html')
  self.assertIn('name="viewport"',html)
  css=read('web/assets/exam-admin.css')
  self.assertIn('@media(max-width:560px)',css)
 def test_same_subject_code_under_two_exam_is_supported(self):
  s=read('backend/database/migrations/2026_11_05_000006_create_exam_scoped_taxonomy.php')
  self.assertIn("$t->unique(['exam_id','code']);",s)
 def test_release_identity(self):
  # Part 04's version-36 pin is superseded by the explicit V4 Native SDUI contract.
  g=''.join(p.read_text(encoding='utf8') for p in (ROOT/'android').rglob('*.gradle.kts'))
  self.assertIn('2.0.17',g)
  self.assertRegex(g,r'versionCode\s*=\s*39')
  self.assertIn('VDAE_SCREEN_PRESENTATIONS',g)
if __name__=='__main__':unittest.main()
