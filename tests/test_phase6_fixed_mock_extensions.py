"""Portable source contracts: staging DB/queue integration must still be tested on XAMPP/MySQL."""
import unittest
from pathlib import Path
P=Path(__file__).resolve().parents[1]
def source(file): return (P/file).read_text(encoding='utf-8')
class Phase6FixedMockSourceContract(unittest.TestCase):
    def test_fixed_workspace_isolated_and_reviewed(self):
        m=source('backend/app/Services/Mocks/FixedPaperWorkspace.php')
        for text in ['FIXED_WORKSPACE_ONLY_PYQ_EXPERT','FIXED_PAPER_REQUIRES_EXACTLY_100',
                     'INDEPENDENT_REVIEWER_REQUIRED','VERIFICATION_EVIDENCE_AND_REVIEW_NOTES_REQUIRED',
                     'FIXED_QUESTION_NOT_APPROVED','DUPLICATE_CANONICAL_IN_FIXED_PAPER',
                     'FIXED_PAPER_APPROVAL_STALE','FIXED_PAPER_REQUIRES_REVIEW',
                     'mock.fixed_verified','verified_pyq','fixed_paper_sources',
                     'central_import_batch_id','MockFixedPaperItem','questions->review',
                     'CentralQuestionImportService']:
            self.assertIn(text,m)
    def test_central_bank_remains_canonical_and_no_overwrite(self):
        svc=source('backend/app/Services/Questions/CentralQuestionImportService.php')
        for value in ['answer_conflict','explanation_conflict','DUPLICATE_IN_THIS_UPLOAD',
                      'CANONICAL_CONFLICT_','where(\'question_id\'','share_existing','already_linked_skip',
                      'EXISTING_EXAM_MAPPING_REVIEW_REQUIRED']:
            self.assertIn(value,svc)
        stage=source('backend/app/Services/Mocks/FixedPaperWorkspace.php')
        self.assertIn('[$exam->id]',stage)
        self.assertIn('->addRow(',stage)
        self.assertIn('->editRow(',stage)
        self.assertIn('->skipRow(',stage)
    def test_shuffle_correction_and_frozen_paper_integrity(self):
        attempt=source('backend/app/Services/Attempts/AttemptEngine.php')
        scorer=source('backend/app/Services/Results/ResultEngine.php')
        assembler=source('backend/app/Services/Mocks/MockAssembler.php')
        self.assertIn('PerAttemptPaperOrder::arrange',attempt)
        self.assertIn("'position'=>$index+1",attempt)
        self.assertIn('$attemptOverrides',scorer)
        self.assertIn('$paper->position',scorer)
        self.assertIn('INDEPENDENT_FIXED_PAPER_REVIEW_REQUIRED',assembler)
        self.assertIn('MockTestVersion::create',assembler)
        self.assertIn('FrozenPaperHash::paper',assembler)
        self.assertNotIn("$paper->position!==(int)$entry->position",scorer)
    def test_strict_canonical_cooling_and_no_pyq_swap(self):
        cool=source('backend/app/Services/Mocks/MockCooling.php')
        for x in ['lastMocks','days','question_id','pq.assignment_id',
                  "['pyq','expert']", "whereIn('pq.mock_test_version_id',$versionIds)"]:
            self.assertIn(x,cool)
        mock=source('backend/app/Services/Mocks/MockManager.php')
        self.assertNotIn('LIVE_PAPER_MUST_BE_FIXED',mock)
        self.assertIn('MOCK_COOLING_OUT_OF_RANGE',mock)
    def test_phase6_api_routes_and_permissions(self):
        routes=source('backend/routes/api.php')
        self.assertGreaterEqual(routes.count('FixedPaperWorkspaceController'),12)
        for x in ['permission:questions.import','permission:questions.review',
                  'permission:tests.manage','fixed-sessions']:
            self.assertIn(x,routes)
    def test_admin_ui_and_mirrored_public(self):
        for path in ['assets/mock-admin.js','assets/mock-admin.css','mock-builder-admin.html']:
            self.assertEqual((P/'web'/path).read_bytes(),(P/'backend/public'/path).read_bytes())
        js=source('web/assets/mock-admin.js')
        for x in ['renderFixed','fixedEditor','fixed-apply','fixed-review','showFixedBank',
                  'Per-Subject Difficulty Grid','cooldown_mocks','cooldown_days',
                  'Apply Subject Counts','question_order_mode','istISO','fixed-import']:
            self.assertIn(x,js)
        self.assertIn('PYQ / Expert Upload',source('web/mock-builder-admin.html'))
if __name__=='__main__': unittest.main()
