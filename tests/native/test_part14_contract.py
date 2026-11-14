"""Offline native source/contract gates. These are NOT Android build or live E2E tests."""
from pathlib import Path
import hashlib, re, unittest, xml.etree.ElementTree as ET
ROOT=Path(__file__).resolve().parents[2]
APP=ROOT/'android/app/src/main/java/in/vertexexam/app'
SCREENS='\n'.join(f.read_text() for f in (APP/'ui').glob('*.kt'))
STATE=(APP/'ui/NativeState.kt').read_text()
POLICY=(APP/'ui/SessionWirePolicy.kt').read_text()
NET=(APP/'data/Network.kt').read_text()
VAULT=(APP/'security/TokenVault.kt').read_text()
ROUTES=(ROOT/'backend/routes/api.php').read_text()
MANIFEST=(ROOT/'android/app/src/main/AndroidManifest.xml').read_text()
USER_LOGO=ROOT/'assets/branding/vertexexam-user-approved-original.png'

PAGES=['WELCOME','LOGIN','REGISTER','OTP','FORGOT','HOME','CENTER','MOCKS','INSTRUCTIONS','PLAYER','RESULT','REVIEW',
 'LEADERBOARD','HISTORY','WEAKNESS','CONCEPT','PRACTICE','RECOVERY','REVISION','ANALYTICS','PROFILE','EDIT_PROFILE',
 'PLANS','NOTIFICATIONS','SETTINGS']
API_ROUTES=[
 ('auth/login/password','passwordLogin'),('auth/register/start','registerStart'),('auth/register/verify','verifyOtp'),
 ('auth/login/otp/start','beginOtp'),('auth/login/otp/verify','verifyOtp'),('auth/password/forgot','beginOtp'),
 ('auth/password/verify','verifyOtp'),('auth/password/reset','finishPasswordReset'),
 ('auth/me','load'),('auth/exam-preferences','chooseExam'),('auth/logout','logout'),
 ('auth/account/deletion-request','deletionRequest'),('auth/sessions','loadSessions'),
 ('exams/','refreshExams'),('attempts','openFinishedAttempt'),('student/results','loadResults'),
 ('student/notifications','markNotification'),('student/support/tickets','support'),
 ('recovery/sessions','startRecovery'),('practice/sessions','startPractice'),
]
class Part14StaticContract(unittest.TestCase):
    def test_25_named_routes(self):
        declared=STATE.split('enum class Page(',1)[1].split('\n}',1)[0]
        for p in PAGES:self.assertRegex(declared,r'\b'+p+r'\(')
        self.assertEqual(len(PAGES),25)
    def test_all_25_dispatch_branches(self):
        for p in PAGES:self.assertIn('Page.'+p+' ->',SCREENS)
    def test_every_reference_preserved(self):
        for i in range(1,26): self.assertTrue((ROOT/f'assets/reference-screens/screen{i:02}.png').is_file())
    def test_official_image_byte_equal(self):
        actual=ROOT/'android/app/src/main/res/drawable-nodpi/vertex_brand_logo.jpg'
        self.assertEqual(hashlib.sha256(actual.read_bytes()).hexdigest(),hashlib.sha256(USER_LOGO.read_bytes()).hexdigest())
    def test_drawing_resources_present(self):
        resources=set(re.findall(r'R\.drawable\.(\w+)',SCREENS))
        for name in resources: self.assertTrue((ROOT/f'android/app/src/main/res/drawable-nodpi/{name}.png').is_file(),name)
    def test_manifest_xml(self):ET.parse(ROOT/'android/app/src/main/AndroidManifest.xml')
    def test_backup_rules_xml(self):ET.parse(ROOT/'android/app/src/main/res/xml/data_extraction_rules.xml')
    def test_https_only_manifest(self):
        self.assertIn('usesCleartextTraffic="false"',MANIFEST)
        self.assertIn('allowBackup="false"',MANIFEST)
    def test_keystore_gcm(self):
        for part in ('AndroidKeyStore','AES/GCM/NoPadding','KeyProperties.PURPOSE_ENCRYPT','clear()'):
            self.assertIn(part,VAULT)
    def test_network_prohibits_absolute_urls(self):
        self.assertIn('Only relative allow-listed API paths',NET)
        self.assertIn('require(releaseBaseUrl.startsWith("https://")', (ROOT/'android/app/build.gradle.kts').read_text())
    def test_no_cleartext_token_log(self):
        self.assertNotRegex(VAULT, r'Log\.(?:d|i|e|w)')
    def test_actual_apis(self):
        for path,fn in API_ROUTES:
            self.assertIn(path,STATE,path)
            self.assertIn('fun '+fn+'(',STATE,fn)
    def test_server_scoring_only(self):
        self.assertNotIn('correct_option_index',STATE)
        self.assertNotIn('clientScore',STATE)
        self.assertIn('attempts/{attempt}/submit',ROUTES)
    def test_native_uses_auth_server_sessions(self):
        self.assertIn('auth/logout',STATE)
        self.assertIn('SessionIssuer', (ROOT/'backend/app/Http/Controllers/Api/V1/AuthController.php').read_text())
    def test_server_revision_client_sequence_idempotency(self):
        for tag in ('expected_revision','client_sequence','idempotency_key','pendingSaveKey'):
            self.assertIn(tag,STATE)
    def test_e_is_role_based(self):
        self.assertIn('decline_to_attempt',SCREENS)
        self.assertIn('fun explicitSkip(',POLICY)
        self.assertIn('role=="decline_to_attempt"',SCREENS)
    def test_topic_mode_includes_subject(self):
        self.assertIn('selected in listOf("subject","topic")',SCREENS)
        self.assertIn('array("categories")',STATE)
        self.assertIn('exams/$slug/syllabus',STATE)
    def test_dynamic_mock_filter(self):
        self.assertIn('chooseMockType',STATE)
        self.assertIn('?type=${_ui.value.mockFilter}',STATE)
    def test_private_media_auth(self):
        self.assertIn('fun media(path: String)',NET)
        self.assertIn('questionImages',STATE)
        self.assertIn('SessionWirePolicy.media',STATE)
    def test_real_api_not_webview(self):
        self.assertNotIn('WebView',SCREENS)
        self.assertIn('NavHost(',SCREENS)
    def test_no_fake_billings(self):
        # Real billing UI supersedes the original placeholder message.
        self.assertIn('class PlayGateway',SCREENS)
        self.assertIn('BillingClient.newBuilder',SCREENS)
        self.assertIn('billing/google/verify',SCREENS)
        self.assertIn('purchase',SCREENS.lower())
        self.assertNotIn('Primary("Buy Plan",enabled=true',SCREENS)
        self.assertNotIn('checkout/success',STATE)
    def test_no_removed_v1_modules(self):
        self.assertNotIn('Vini Chat',SCREENS)
        self.assertNotIn('Community Posts',SCREENS)
        self.assertNotIn('Partner Commission',SCREENS)
    def test_worker_public_catalog_only(self):
        worker=(APP/'data/CatalogRefreshWorker.kt').read_text()
        self.assertIn('catalogRepository().refresh()',worker)
        self.assertNotIn('submit(',worker)
    def test_server_result_policies(self):
        self.assertIn('Page.LEADERBOARD',STATE)
        self.assertIn('LEADERBOARD_PARTICIPANT_ONLY',(ROOT/'backend/app/Services/Results/ResultEngine.php').read_text())
    def test_result_embargo_is_real_api_state(self):
        self.assertIn('RESULT_NOT_RELEASED',STATE)
        self.assertIn('LEADERBOARD_NOT_PUBLISHED',STATE)
        self.assertIn('result_pending_release',STATE)
        self.assertIn('fun refreshQuestionFromServer()',STATE)
    def test_notifications_support_and_sessions_paginated_array_contract(self):
        self.assertIn('optJSONArray("items")',SCREENS)
        self.assertIn('fun loadSupport()',STATE)
        self.assertIn('fun loadSessions()',STATE)
    def test_official_logo_is_portable_in_zip(self):
        self.assertTrue(USER_LOGO.is_file())
        self.assertEqual(USER_LOGO.read_bytes(),(ROOT/'android/app/src/main/res/drawable-nodpi/vertex_brand_logo.jpg').read_bytes())
    def test_no_redundant_android_dummy_showcase(self):
        self.assertNotIn('Part01DesignShowcase', (APP/'MainActivity.kt').read_text())

if __name__=='__main__':unittest.main(verbosity=1)
