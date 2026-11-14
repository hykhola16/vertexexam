import unittest
from pathlib import Path
R=Path(__file__).resolve().parent.parent
B=R/'backend'
class Part03SourceTests(unittest.TestCase):
    def read(self,p):return (B/p).read_text()
    def test_migrations(self):
        s=self.read('database/migrations/2026_11_05_000005_create_authentication_flows.php')
        for n in ('otp_challenges','otp_delivery_attempts','password_reset_grants','auth_device_sessions','user_exam_preferences','auth_security_events'):
            self.assertIn("Schema::create('"+n+"'",s)
    def test_server_secrets(self):
        s=self.read('app/Services/Auth/Msg91WhatsAppProvider.php')
        self.assertIn("'authkey'=>$key",s)
        self.assertIn('https://control.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk',self.read('config/services.php'))
        self.assertNotIn('real-key',s)
    def test_registration_not_activated_before_otp(self):
        s=self.read('app/Http/Controllers/Api/V1/AuthController.php')
        self.assertIn('OtpPurpose::Registration',s)
        self.assertIn('User::create(',s)
        self.assertIn('->consume(',s)
        self.assertNotIn("'otp'=>'123456'",s)
    def test_no_plain_otp_in_db(self):
        s=self.read('database/migrations/2026_11_05_000005_create_authentication_flows.php')
        self.assertIn("code_digest",s)
        self.assertNotIn("$t->string('otp')",s)
    def test_reset_is_one_time(self):
        s=self.read('app/Http/Controllers/Api/V1/AuthController.php')
        self.assertIn('token_digest',s)
        self.assertIn('$grant->consumed_at=now()',s)
        self.assertIn('$user->tokens()->delete()',s)
    def test_admin_and_student_access_separated(self):
        s=self.read('routes/api.php')
        self.assertIn("'abilities:admin'",s)
        self.assertIn("'permission:users.manage'",s)
        self.assertIn("'throttle:student-api'",s)
    def test_release_identity_matches_sdui_native_capability(self):
        # Legacy Part 03 expected version 36. SDUI-06C intentionally advances to 39;
        # the important invariant is compatibility parity with the native V4 renderer.
        text=(R/'android/app/build.gradle.kts').read_text()
        schema=(R/'android/core/sdui/src/main/java/in/vertexexam/core/sdui/ScreenPresentationSchema.kt').read_text()
        server=(B/'app/Services/DynamicApp/PresentationBundleSchema.php').read_text()
        self.assertIn('versionCode = 39',text)
        self.assertIn('versionName = "2.0.17"',text)
        self.assertIn('MIN_ANDROID_VERSION = 39',schema)
        self.assertIn('MIN_NATIVE_VERSION = 39',server)
        self.assertIn('screen_widgets.v3',schema)
        self.assertIn('screen_widgets.v3',server)
    def test_asset_status_honest(self):
        import json
        m=json.loads((R/'assets/reference-25-screens/SCREEN_ASSET_MANIFEST.json').read_text())
        self.assertEqual(len(m['screens']),25)
        self.assertFalse(m['archive_embedded'])
        self.assertIsNone(m['archive_path'])
        self.assertTrue(all((R/x['file_path']).is_file() for x in m['screens']))
    def test_queue_sends_ciphertext_only(self):
        s=self.read('app/Jobs/DeliverAuthOtp.php')
        self.assertIn('Crypt::decryptString',s)
        self.assertIn('private string $encryptedOtp',s)
    def test_throttle_and_cooldown(self):
        s=self.read('app/Services/Auth/ChallengeService.php')
        self.assertIn('auth_flows.otp_daily_send_limit',s)
        self.assertIn('->lockForUpdate()',s)
        self.assertIn('wrong_attempts',s)
if __name__=='__main__':unittest.main()
