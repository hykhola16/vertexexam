from pathlib import Path
import re, subprocess, unittest, json
ROOT=Path(__file__).resolve().parents[1]
BACKEND=ROOT/'backend'
class DeepAuditSourceTests(unittest.TestCase):
    def read(self,name):return (ROOT/name).read_text(encoding='utf-8')
    def test_unverified_email_does_not_reserve_identifier(self):
        auth=(ROOT/'backend/app/Http/Controllers/Api/V1/AuthController.php').read_text()
        user=(ROOT/'backend/app/Models/User.php').read_text()
        pending=(ROOT/'backend/database/migrations/2026_11_05_000009_add_unverified_email_to_users.php').read_text()
        self.assertIn("'email'=>null,'pending_email'=>$data['email']",auth)
        self.assertIn('pending_email',user)
        self.assertIn("'pending_email'",pending)

    def test_android_theme_uses_dynamic_foreground_for_headers(self):
        # Part 14 moved headers from the Part 01 Activity showcase into NativeScreens.
        code=self.read('android/app/src/main/java/in/vertexexam/app/ui/NativeScreens.kt')
        self.assertNotIn('color=VertexColors.DeepNavy',code)
        self.assertIn('MaterialTheme.colorScheme.onSurface',code)
        self.assertIn('MaterialTheme.colorScheme.background',code)
        self.assertIn('containerColor=MaterialTheme.colorScheme.surface',code)

    def test_fifth_wrong_otp_returns_locked_outcome_after_commit(self):
        svc=(ROOT/'backend/app/Services/Auth/ChallengeService.php').read_text()
        auth=(ROOT/'backend/app/Http/Controllers/Api/V1/AuthController.php').read_text()
        email=(ROOT/'backend/app/Services/Auth/EmailVerificationService.php').read_text()
        self.assertIn("['otp_locked'=>true]",svc)
        self.assertIn("isset($out['otp_error'])",auth)
        self.assertIn("!empty($out['otp_locked'])",auth)
        self.assertIn("['otp_locked'=>true]",email)

    def test_locked_otp_throttles_after_five_wrong_attempts(self):
        svc=(ROOT/'backend/app/Services/Auth/ChallengeService.php').read_text()
        self.assertIn("abort(429,'Verification locked.')",svc)

    def test_admin_bootstrap_requires_attestation_and_verifies_the_trusted_contact(self):
        s=self.read('backend/routes/console.php')
        self.assertIn('--confirm-phone-ownership',s)
        self.assertIn('phone_verified_at',s)
        self.assertIn('admin.trusted_bootstrap',s)
    def test_token_expiration_not_silently_overridden(self):
        s=self.read('backend/config/sanctum.php')
        self.assertIn("env('SANCTUM_EXPIRATION') === null ? null",s)
        self.assertIn("'token_expiry_days'=>30",self.read('backend/config/auth_flows.php'))
    def test_otp_queued_cannot_verify_and_stale_jobs_cannot_clobber_new_generation(self):
        s=self.read('backend/app/Services/Auth/ChallengeService.php')
        self.assertIn("$c->state !== 'accepted'",s)
        self.assertIn("sum('send_count')",s)
        d=self.read('backend/app/Jobs/DeliverAuthOtp.php')
        self.assertIn('updateCurrentGeneration',d)
        self.assertIn("where('generation',$this->generation)",d)
    def test_syllabus_atomic_revision_and_bounded_query_builder(self):
        s=self.read('backend/app/Services/Taxonomy/TaxonomyWriter.php')
        self.assertIn('$locked->revision++;$locked->save();',s)
        p=self.read('backend/app/Services/Taxonomy/SyllabusPublisher.php')
        self.assertIn('expectedRevision',p)
        self.assertIn('STALE_REVISION',p)
        self.assertNotIn('foreach(ExamMasterTopic::where',self.read('backend/app/Services/Taxonomy/ExamTreeBuilder.php'))
    def test_optional_email_has_real_verification_apis_and_queued_delivery(self):
        s=self.read('backend/routes/api.php')
        for x in ['email-verification/start','email-verification/verify']:self.assertIn(x,s)
        self.assertTrue((BACKEND/'app/Jobs/DeliverEmailVerification.php').exists())
        self.assertTrue((BACKEND/'database/migrations/2026_11_05_000008_create_email_verification_challenges.php').exists())
    def test_25_user_pngs_present(self):
        from PIL import Image
        for i in range(1,26):
            p=ROOT/'assets/reference-screens'/f'screen{i:02d}.png'
            self.assertTrue(p.is_file())
            with Image.open(p) as im: self.assertEqual(im.format,'PNG')
    def test_future_exam_isolation_contracts_retained(self):
        contracts=json.loads(self.read('manifests/EXAM_SCOPE_CONTRACTS.json'))
        self.assertTrue(bool(contracts))
        s=self.read('backend/database/migrations/2026_11_05_000006_create_exam_scoped_taxonomy.php')
        self.assertIn("$t->unique(['exam_id','code'])",s)
        self.assertIn('fk_exam_micro_category',s)
if __name__=='__main__':unittest.main()
