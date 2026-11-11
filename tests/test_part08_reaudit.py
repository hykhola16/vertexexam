"""Portable structural regressions for Part 08 hardening. Runtime tests run in MySQL CI."""
import unittest
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]

def source(path): return (ROOT/path).read_text(encoding='utf-8')

class TestPart08Reaudit(unittest.TestCase):
    def test_exam_and_paper_scoped_correction(self):
        s=source('backend/app/Services/Results/ResultEngine.php')
        for term in ('beginPaperCorrection','mock_test_version_id','paper_correction_revision',
                     'NO_ANSWER_KEY_CHANGE','PAPER_CORRECTION_ALREADY_PROCESSING','EXPLICIT_ANSWER_KEY_CORRECTION_REQUIRED'):
            with self.subTest(term=term): self.assertIn(term,s)
    def test_correction_is_applied_to_all_finalized_attempts(self):
        s=source('backend/app/Services/Results/ResultEngine.php')
        for term in ('processPaperCorrection',"whereIn('status',['submitted','auto_submitted'])",
                     "whereDoesntHave('result')",'paper_correction_revision', 'RESULT_NOT_RELEASED'):
            with self.subTest(term=term): self.assertIn(term,s)
    def test_old_student_specific_key_no_longer_written(self):
        s=source('backend/app/Services/Results/ResultEngine.php')
        b=s[s.index('public function correct('):s.index('private function context(')]
        self.assertIn('beginPaperCorrection',b)
        self.assertNotIn('array_keys($overrides)',b)
    def test_integrity_checks_in_result_and_review(self):
        s=source('backend/app/Services/Results/ResultEngine.php')
        for term in ('verifyResult','STORED_RESULT_ITEM_MISMATCH','STORED_RESULT_SCORING_HASH_MISMATCH',
                     'RESULT_CORRECTION_LEDGER_MISMATCH','AttemptEvidence::verify','FrozenPaperVerifier'):
            with self.subTest(term=term): self.assertIn(term,s)
        c=source('backend/app/Http/Controllers/Api/V1/TestResultController.php')
        self.assertIn('verifyResult((int)$res->id)',c)
    def test_historical_live_version_release_window(self):
        manager=source('backend/app/Services/Mocks/LiveScheduleManager.php')
        engine=source('backend/app/Services/Results/ResultEngine.php')
        self.assertIn('TestResultLiveWindow::updateOrCreate',manager)
        self.assertIn('TestResultLiveWindow::where(',engine)
        migration=source('backend/database/migrations/2026_11_05_000019_harden_result_corrections.php')
        self.assertIn('chunkById(200',migration)
    def test_response_isolation_and_precision(self):
        scorer=source('backend/app/Domain/Results/ResultScorer.php')
        for token in ('INVALID_FROZEN_MARKS_PRECISION','NON_SEQUENTIAL_PAPER_POSITIONS',
                      "'explicit_skip'",'visited_blank','not_visited'):
            with self.subTest(token=token): self.assertIn(token,scorer)
    def test_pending_live_attempt_blocks_leaderboard(self):
        s=source('backend/app/Services/Results/ResultEngine.php')
        self.assertIn('LIVE_ATTEMPTS_PENDING_FINALIZATION',s)
        self.assertIn("'student_label'=>'Aspirant '.strtoupper(substr(hash_hmac(",s)
    def test_admin_routes_require_permissions(self):
        routes=source('backend/routes/api.php')
        for key in ('result-papers/{version}/correct-key','result-papers/{version}/correction-status',
                    'result-papers/{version}/process-correction','results/{result}/integrity',
                    'attempts/{attempt}/leaderboard'):
            with self.subTest(key=key): self.assertIn(key,routes)
        self.assertIn("->middleware('permission:results.correct')",routes)
    def test_historical_analytics_uses_published_syllabus(self):
        s=source('backend/app/Services/Results/ResultEngine.php')
        self.assertIn('ExamSyllabusVersionItem::where(',s)
        self.assertIn('RESULT_SUBJECT_OUTSIDE_FROZEN_SYLLABUS',s)
        self.assertIn('RESULT_TOPIC_OUTSIDE_FROZEN_SYLLABUS',s)
        self.assertIn('conceptBySyllabus',s)
    def test_review_pagination_and_ownership(self):
        c=source('backend/app/Http/Controllers/Api/V1/TestResultController.php')
        self.assertIn("'per_page'=>'sometimes|integer|min:1|max:100'",c)
        s=source('backend/app/Services/Results/ResultEngine.php')
        self.assertIn('owner($studentId,$attemptId)',s)
        self.assertIn("'pagination'=>['page'",s)
    def test_mysql_ci_feature_tests_present(self):
        x=source('.github/workflows/backend-part08.yml')
        self.assertIn('mysql:8.4',x)
        y=source('backend/tests/Feature/TestResultPart08Test.php')
        self.assertIn('test_published_paper_correction_recalculates_every_students_result',y)
        self.assertIn('test_stored_question_score_tampering_is_rejected',y)
    def test_reference_pngs(self):
        paths=list((ROOT/'assets/reference-screens').glob('screen[0-9][0-9].png'))
        self.assertEqual(len(paths),25)
        for file in paths:self.assertEqual(file.read_bytes()[:8],bytes.fromhex('89504e470d0a1a0a'))
    def test_android_application_id_preserved(self):
        m=source('manifests/release_contract.json')
        self.assertIn('in.vertexexam.app',m)

if __name__=='__main__':unittest.main()
