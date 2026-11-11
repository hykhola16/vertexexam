"""Part 4 correction: Exam identity English-only; Taxonomy and Questions bilingual.
Source contract only; run PHP/MySQL and browser tests before deployment.
"""
from pathlib import Path
import unittest
ROOT=Path(__file__).resolve().parents[1]
def file(path):return (ROOT/path).read_text(encoding="utf-8")
class ExamLanguageRules(unittest.TestCase):
    def test_exam_name_only_english_admin(self):
        js=file("web/assets/exam-admin.js")
        self.assertIn("Exam Name (English only)",js)
        self.assertNotIn("field('name_hi','Hindi name',edit?e.name_hi",js)
        self.assertIn("Exam Description (English only)",js)
        self.assertNotIn("Conducting Authority",js)
    def test_taxonomy_keeps_both_language_fields(self):
        controller=file("backend/app/Http/Controllers/Api/V1/Admin/TaxonomyController.php")
        writer=file("backend/app/Services/Taxonomy/TaxonomyWriter.php")
        self.assertIn("'name_en'=>[$req,'string','max:160']",controller)
        self.assertIn("'name_hi'=>[$req,'string','max:160']",controller)
        self.assertNotIn("$p['name_hi']=$p['name_en']",writer)
        js=file("web/assets/exam-admin.js")
        self.assertIn("field('name_en','English Name'",js)
        self.assertIn("field('name_hi','Hindi Name'",js)
    def test_question_bank_bilingual_unchanged(self):
        schema=file("backend/database/migrations/2026_11_05_000010_create_exam_question_bank.php")
        for k in ["stem_en","stem_hi","explanation_en","explanation_hi","text_en","text_hi"]:
            self.assertIn(k,schema)
    def test_fixed_difficulty_server_and_editor(self):
        writer=file("backend/app/Services/Taxonomy/TaxonomyWriter.php")
        rules=file("backend/app/Domain/Taxonomy/SyllabusRules.php")
        self.assertIn("$p['easy_pct']=20;$p['medium_pct']=50;$p['hard_pct']=30",writer)
        self.assertIn("$easy!==20||$medium!==50||$hard!==30",rules)
        ui=file("web/assets/exam-admin.js")
        self.assertIn("Easy 20% · Medium 50% · Hard 30% = 100%",ui)
    def test_synced_frontend(self):
        for name in ["assets/exam-admin.js","exam-syllabus-admin.html"]:
            self.assertEqual((ROOT/"web"/name).read_bytes(),(ROOT/"backend/public"/name).read_bytes(),name)
if __name__=="__main__":unittest.main()
