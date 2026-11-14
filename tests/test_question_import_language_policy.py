from pathlib import Path
import unittest

ROOT = Path(__file__).resolve().parents[1]


class QuestionImportLanguagePolicySource(unittest.TestCase):
    def read(self, path):
        return (ROOT / path).read_text(encoding="utf-8")

    def test_full_template_and_subject_rules_are_wired(self):
        policy = self.read("backend/app/Services/Questions/QuestionImportPolicy.php")
        for marker in [
            "subject_name_en", "micro_concept_name_hi", "'english'=>'en'", "'hindi'=>'hi'",
            "'easy'=>30", "'medium'=>60", "'hard'=>100", "unset($row['question_fingerprint'])",
            "PYQ_YEAR_REQUIRED", "QUESTION_OPTIONS_",
        ]:
            self.assertIn(marker, policy)
        service = self.read("backend/app/Services/Questions/CentralQuestionImportService.php")
        for marker in ["QuestionImportPolicy::assertFullContract", "QuestionImportPolicy::normalizeRow",
                       "content_language_mode", "'year'=>$row->source['year']"]:
            self.assertIn(marker, service)

    def test_normal_pyq_ui_and_xlsx_template_route_are_wired(self):
        controller = self.read("backend/app/Http/Controllers/Api/V1/Admin/CentralQuestionImportController.php")
        self.assertIn("question_type'=>'sometimes|in:normal,pyq", controller)
        self.assertIn("QuestionImportPolicy::FULL_COLUMNS", controller)
        self.assertIn("Taxonomy Reference", controller)
        routes = self.read("backend/routes/api.php")
        self.assertIn("central-question-imports/template", routes)
        web = self.read("web/assets/question-bank.js")
        self.assertIn('id="import-question-type"', web)
        self.assertIn("Download XLSX Template", web)
        self.assertEqual(
            (ROOT / "web/assets/question-bank.js").read_bytes(),
            (ROOT / "backend/public/assets/question-bank.js").read_bytes(),
        )


if __name__ == "__main__":
    unittest.main()
