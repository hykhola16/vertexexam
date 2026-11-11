"""New policy regression assertions for the upgraded player/entitlement contracts.
These source checks do not replace Laravel/MySQL or Android instrumentation tests.
"""
from pathlib import Path
import unittest
R=Path(__file__).resolve().parents[1]
def get(path):return (R/path).read_text(encoding='utf-8')
class PlayerPolicyCloseout(unittest.TestCase):
    def test_android_repeated_explanation_taps_restart(self):
        player=get('android/app/src/main/java/in/vertexexam/app/ui/TestPlayerScreen.kt')
        review=get('android/app/src/main/java/in/vertexexam/app/ui/UpgradedReviewScreen.kt')
        self.assertIn('LaunchedEffect(text,nonce)',player)
        self.assertIn('remember(text,nonce)',player)
        self.assertIn('explainReplay++',player)
        self.assertIn('TypingExplanation(it,scroll,700,explainReplay)',player)
        self.assertIn('TypingExplanation(it,scroll,1500,explainReplay)',review)
    def test_free_policy_seed_and_admin_ui_match(self):
        seed=get('backend/database/seeders/BillingPlanSeeder.php')
        admin=get('web/assets/admin-panel.js')
        for k in ['free_weak_subjects','free_review_wrong_limit','free_mocks_per_period','free_mocks_period_days','free_practice_daily_questions']:
            self.assertIn(k,seed)
            self.assertIn(k,admin)
        self.assertEqual(admin,get('backend/public/assets/admin-panel.js'))
    def test_free_quotas_ignore_paid_sessions_and_live_is_separate(self):
        policy=get('backend/app/Services/Billing/FreePremiumPolicy.php')
        self.assertIn("where('access_tier_at_start','free')",policy)
        self.assertIn("if($testType==='live')return;",policy)
        self.assertIn("where('v.test_type','!=','live')",policy)
        self.assertIn("$testType==='expert'",policy)
    def test_session_creation_tracks_exact_tier(self):
        attempt=get('backend/app/Services/Attempts/AttemptEngine.php')
        practice=get('backend/app/Services/Practice/PracticeSessionService.php')
        schema=get('backend/database/migrations/2026_11_06_000028_track_access_tier_at_session_start.php')
        for t in [attempt,practice,schema]:self.assertIn('access_tier_at_start',t)
    def test_report_api_is_session_scoped_and_release_gated(self):
        c=get('backend/app/Http/Controllers/Api/V1/StudentPlayerUtilityController.php')
        api=get('backend/routes/api.php')
        self.assertIn('where(\'user_id\',$user)',c)
        self.assertIn('reviewQuestion($r,$id,$position)',c)
        self.assertNotIn("Route::post('exams/{exam:slug}/questions/{assignment}/report'",api)
    def test_no_gsm_in_new_player_routes(self):
        api=get('backend/routes/api.php')
        self.assertNotIn('gsm/registration',api)
if __name__=='__main__':unittest.main()
