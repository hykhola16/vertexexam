"""Part 5: Smart Bulk Production import source contracts.
Source-only: does not replace Laravel/MySQL or 5k-row queue integration tests.
"""
from pathlib import Path
import unittest
ROOT=Path(__file__).resolve().parents[1]
def read(name):return (ROOT/name).read_text(encoding="utf-8")
class SmartBatchProductionContracts(unittest.TestCase):
    def test_5000_limit_unchanged(self):
        src=read("backend/app/Services/Questions/ImportFileReader.php")
        self.assertIn("public const CENTRAL_MAX_ROWS=5000;",src)
        service=read("backend/app/Services/Questions/CentralQuestionImportService.php")
        self.assertIn("ImportFileReader::CENTRAL_MAX_ROWS",service)
        self.assertIn("if($b->total_rows>500)",service)
        self.assertIn("ProcessCentralQuestionImport::dispatch",service)
    def test_nonprivileged_user_cannot_batch_publish(self):
        seed=read("backend/database/seeders/RolePermissionSeeder.php")
        self.assertIn("'questions.batch_publish' =>",seed)
        self.assertIn("'super_admin' => []",seed)
        self.assertNotIn("'questions.batch_publish'"," ".join(
            l for l in seed.splitlines() if "'content_manager' =>" in l or "'question_reviewer' =>" in l))
        code=read("backend/app/Services/Questions/CentralQuestionImportService.php")
        self.assertGreaterEqual(code.count("hasPermission('questions.batch_publish')"),2)
        self.assertIn("'production_submit'=>$production",code)
        controller=read("backend/app/Http/Controllers/Api/V1/Admin/CentralQuestionImportController.php")
        self.assertIn("CONFIRM_BATCH_PRODUCTION_REQUIRED",controller)
    def test_invalid_questions_never_batch_publish(self):
        code=read("backend/app/Services/Questions/CentralQuestionImportService.php")
        for conflict in ["answer_conflict","explanation_conflict",
                         "canonical_duplicate_review","mapping_change_review",
                         "DUPLICATE_IN_THIS_UPLOAD"]:
            self.assertIn(conflict,code)
        self.assertIn("if(!empty($settings['production_submit']))self::batchProductionChecks($content)",code)
        self.assertIn("$row->status='processed'",code)
        self.assertIn("'status'=>'invalid'",code)
    def test_only_failed_rows_can_retry_after_partial_batch(self):
        service=read("backend/app/Services/Questions/CentralQuestionImportService.php")
        self.assertIn("['staged','completed_with_errors']",service)
        self.assertIn("ONLY_FAILED_ROWS_CAN_BE_RETRIED",service)
        self.assertIn("ONLY_FAILED_ROWS_CAN_BE_SKIPPED",service)
        self.assertIn("$b->status='staged'",service)
        self.assertIn("if($row->status!=='ready')return",service)
        ui=read("web/assets/question-bank.js")
        self.assertIn("Edit & Recheck",ui)
        self.assertIn("Successfully processed questions will not be replayed",ui)
    def test_question_provenance_is_not_independently_verified(self):
        manager=read("backend/app/Services/Questions/QuestionManager.php")
        for marker in ["publishImportedBatchAssignment","BATCH_PUBLISH_DRAFT_ONLY",
             "BATCH_PRODUCTION_REQUIRES_HINDI_AND_ENGLISH_QUESTIONS",
             "BATCH_PRODUCTION_REQUIRES_HINDI_AND_ENGLISH_EXPLANATIONS",
             "BATCH_PRODUCTION_REQUIRES_BILINGUAL_OPTIONS","DUPLICATE_QUESTION_OPTION_",
             "'independently_verified']=false","'batch_approved'",
             "'question.batch_publish'","$row->status='approved'",
             "CONCEPT_MAPPING_REQUIRED_FOR_APPROVAL","QUESTION_PATTERN_INCOMPATIBLE",
             "QUESTION_OPTIONS_INCOMPLETE"]:
            self.assertIn(marker,manager)
    def test_routes_and_admin_ui(self):
        api=read("backend/routes/api.php")
        for operation in ["'batches'","'summary'","'errorsCsv'","'stage'","'commit'"]:
            self.assertIn(operation,api)
        self.assertIn("permission:questions.import",api)
        ui=read("web/assets/question-bank.js")
        for marker in ["One-Click Production Batch","Submit Eligible Questions → Production Active",
          "Not Independently Verified","Download Error CSV","loadImportHistory",
          "batch-search-apply","batch-status-filter","confirm_production:prod",
          "questions.batch_publish"]:
            self.assertIn(marker,ui)
    def test_student_question_reports_retained(self):
        src=read("backend/app/Http/Controllers/Api/V1/Admin/QuestionReportController.php")
        self.assertIn("public function reports",src)
        self.assertIn("public function resolve",src)
        ui=read("web/assets/question-bank.js")
        self.assertIn("Student Question Reports",ui)
    def test_batch_submit_progress_refreshes_automatically(self):
        ui=read("web/assets/question-bank.js")
        self.assertIn("S.batch=b;",ui)
        self.assertIn("Progress refreshes automatically every 3 seconds",ui)
        self.assertIn("S.batch=result;",ui)
        self.assertIn("Batch completed. Eligible questions are now Production Active.",ui)
        self.assertNotIn("Eligible questions will enter Production Active after background processing.",ui)
    def test_question_editor_opens_at_viewport_top(self):
        ui=read("web/assets/question-bank.js")
        css=read("web/assets/question-bank.css")
        self.assertIn("editor.scrollTop=0;editor.showModal()",ui)
        self.assertIn("#editor.qb-dialog{position:fixed;top:max(12px,env(safe-area-inset-top))",css)
        self.assertIn("#editor.qb-dialog>form>.line{position:sticky",css)
    def test_admin_report_and_sharing_forms_have_no_technical_prompts(self):
        ui=read("web/assets/question-bank.js")
        self.assertIn("function reasonDialog(",ui)
        self.assertIn("async function shareWizard(",ui)
        self.assertIn("Open & Correct Question",ui)
        self.assertNotIn("prompt('Target EXAM numeric ID",ui)
        self.assertNotIn("prompt('Rejection reason",ui)
        self.assertNotIn("prompt('Reason / resolution",ui)
    def test_frontend_asset_parity(self):
        for p in ["assets/question-bank.js","question-bank-admin.html"]:
            self.assertEqual((ROOT/"web"/p).read_bytes(),(ROOT/"backend/public"/p).read_bytes(),p)
if __name__=="__main__":unittest.main()
