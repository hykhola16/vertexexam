"""Part 15 Central Import source regression: portable structural checks only, not Laravel E2E."""
from pathlib import Path
import unittest, subprocess
R=Path(__file__).resolve().parents[1]
def src(p):return (R/p).read_text()
class CentralQuestionImport(unittest.TestCase):
    def test_portable_domain_rules(self):
        r=subprocess.run(['php','tests/portable_central_import_rules.php'],cwd=R,text=True,capture_output=True)
        self.assertEqual(0,r.returncode,r.stdout+r.stderr)
    def test_exam_create_three_decimal_e_and_draft(self):
        c=src('backend/app/Http/Controllers/Api/V1/Admin/ExamManagementController.php')
        self.assertIn('marking_policy.fifth_option_mode',c)
        self.assertIn("$this->patterns->draft",c)
        self.assertIn("$policy['fifth_option_mode']==='answer'?5:4",c)
    def test_no_four_decimal(self):
        m=src('backend/app/Services/Questions/PatternManager.php')
        self.assertIn('INVALID_MARKS_THREE_DECIMALS_MAX',m)
        self.assertIn('\\.\\d{1,3}',m)
    def test_canonical_claim_concurrent(self):
        m=src('backend/app/Services/Questions/CentralQuestionImportService.php')
        schema=src('backend/database/migrations/2026_11_07_000001_create_central_question_import_batches.php')
        registry=src('backend/app/Services/Questions/CentralQuestionRegistry.php')
        manager=src('backend/app/Services/Questions/QuestionManager.php')
        self.assertIn('central_question_identities',registry)
        self.assertIn('lockForUpdate()',registry)
        self.assertIn('$this->identities->claim($content)',m)
        self.assertIn('$this->identities->claim($content)',manager)
        self.assertIn('identity_sha256',schema)
        self.assertIn('primary()',schema)
    def test_canonical_shared_vs_skipped(self):
        m=src('backend/app/Services/Questions/CentralQuestionImportService.php')
        self.assertIn("'action'=>'skipped'",m)
        self.assertIn("'action'=>'shared'",m)
        self.assertIn("'action'=>'created'",m)
        registry=src('backend/app/Services/Questions/CentralQuestionRegistry.php')
        self.assertIn('SAME_QUESTION_DIFFERENT_ANSWER_REVIEW',registry)
        self.assertIn('EXISTING_CANONICAL_DUPLICATES_REVIEW_REQUIRED',registry)
    def test_taxonomy_parent_scope_and_source_exam_code(self):
        t=src('backend/app/Services/Questions/CentralTaxonomyResolver.php')
        m=src('backend/app/Services/Questions/CentralQuestionImportService.php')
        self.assertIn('where($parentColumn,$parent->id)',t)
        self.assertIn('AMBIGUOUS_TAXONOMY_NAME_REVIEW',t)
        self.assertIn('IMPORT_SOURCE_EXAM_CODE_NOT_FOUND',m)
        self.assertIn("$input['exam_code']=$source->slug",m)
        self.assertIn('PUBLISH_TARGET_SYLLABUS_FIRST_',m)
    def test_multi_exam_api_permissions_and_row_edit(self):
        r=src('backend/routes/api.php')
        self.assertIn('central-question-imports',r)
        self.assertIn("->middleware('permission:questions.import')",r)
        self.assertIn("CentralQuestionImportController::class,'edit'",r)
    def test_staging_partial_bulk_and_queue(self):
        s=src('backend/app/Services/Questions/CentralQuestionImportService.php')
        self.assertIn("$b->status='queued'",s)
        self.assertIn('ProcessCentralQuestionImport::dispatch',s)
        self.assertIn('LARGE_BATCH_REQUIRES_PARTIAL_MODE',s)
        self.assertIn('FIX_INVALID_ROWS_BEFORE_COMMIT',s)
        reader=src('backend/app/Services/Questions/ImportFileReader.php')
        self.assertIn('CENTRAL_MAX_ROWS=5000',reader)
        self.assertIn('MAX_ROWS=500;',reader)
    def test_ui_exam_and_central_import_controls(self):
        exam=src('web/assets/exam-admin.js')
        imp=src('web/assets/question-bank.js')
        for v in ['policy_fifth_option_mode','policy_correct_marks','policy_wrong_marks','policy_blank_marks','policy_explicit_skip_marks']:
            self.assertIn(v,exam)
        for v in ['target_exam_ids[]','partial_import','central-question-imports','data-edit-row','Upload → Automatic Checks → Preview']:
            self.assertIn(v,imp)
        for v in ['Source exam code (auto)',"systemDecline?'Not Attempted'",'प्रयास नहीं किया',"if(importType==='pyq')",'if(fullContract)']:
            self.assertIn(v,imp)
        self.assertEqual(exam,src('backend/public/assets/exam-admin.js'))
        self.assertEqual(imp,src('backend/public/assets/question-bank.js'))
    def test_no_gsm_routes(self):
        self.assertNotIn('gsm/registration',src('backend/routes/api.php'))
if __name__=='__main__':unittest.main()
