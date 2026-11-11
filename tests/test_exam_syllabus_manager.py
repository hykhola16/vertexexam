"""Part 4 source-level checks: maintain bilingual taxonomy/questions while restricting exam identity."""
from pathlib import Path
import unittest
ROOT=Path(__file__).resolve().parents[1]
def read(path):return (ROOT/path).read_text(encoding="utf-8")
class ExamSyllabusAdminTests(unittest.TestCase):
    def test_exam_english_taxonomy_original_language(self):
        ui=read('web/assets/exam-admin.js')
        self.assertIn("field('name_en','Exam Name (English only)'",ui)
        self.assertIn('Exam Description (English only)',ui)
        self.assertNotIn("field('name_hi','Hindi name',edit?e.name_hi",ui)
        self.assertIn("field('name','Name (Hindi OR English, as entered)'",ui)
        self.assertNotIn("field('name_en','English Name',row?.name_en",ui)
        self.assertNotIn("field('name_hi','Hindi Name',row?.name_hi",ui)
        self.assertNotIn('Conducting Authority',ui)
    def test_question_language_independence(self):
        schema=read('backend/database/migrations/2026_11_05_000010_create_exam_question_bank.php')
        for field in ('stem_en','stem_hi','text_en','text_hi','explanation_en','explanation_hi'):
            self.assertIn(field,schema)
    def test_fixed_difficulty_is_enforced_by_backend(self):
        writer=read('backend/app/Services/Taxonomy/TaxonomyWriter.php')
        validator=read('backend/app/Domain/Taxonomy/SyllabusRules.php')
        self.assertIn("$p['easy_pct']=20;$p['medium_pct']=50;$p['hard_pct']=30",writer)
        self.assertIn('$easy!==20||$medium!==50||$hard!==30',validator)
        self.assertIn('applyDifficulty',read('backend/app/Http/Controllers/Api/V1/Admin/ExamSyllabusAdminController.php'))
    def test_import_preserves_devanagari_and_does_not_translate(self):
        import_source=read('backend/app/Http/Controllers/Api/V1/Admin/TaxonomyImportController.php')
        for col in ['445 Categories','diagnostic_category','micro_{$n}_name',
                    'name','sample_nodes','source_code','stage','commit']:
            self.assertIn(col,import_source)
        self.assertIn('Each Subject, Topic, Category and Micro Concept has one original Name',import_source)
        self.assertNotIn('translation_pending_fields',import_source)
        self.assertIn("'name_en'=>$node['name']",import_source)
        self.assertIn("'name_hi'=>$node['name']",import_source)
        self.assertIn("if($preview['errors'])",import_source)
        self.assertIn("base_revision",import_source)
        self.assertNotIn('openai_api_key',import_source)
        self.assertNotIn('gemini_api_key',import_source)
    def test_new_tabs_and_security_routes(self):
        ui=read('web/exam-syllabus-admin.html')
        for id in ['tree','readiness','imports','impact']:
            self.assertIn('data-tab="'+id+'"',ui)
        routes=read('backend/routes/api.php')
        for method in ['summary','readiness','dependencies','applyDifficulty','stage','show','commit']:
            self.assertIn("'"+method+"']",routes)
        self.assertIn('permission:exams.manage',routes)
        self.assertIn('permission:exams.read',routes)
    def test_deployed_assets_identical(self):
        for name in ['assets/exam-admin.js','exam-syllabus-admin.html']:
            self.assertEqual((ROOT/'web'/name).read_bytes(),(ROOT/'backend/public'/name).read_bytes(),name)
if __name__=='__main__': unittest.main()
