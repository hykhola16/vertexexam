"""Part 13 portable source and contract guardrails. Not a Laravel E2E substitute."""
from pathlib import Path
import re, unittest
BASE=Path(__file__).resolve().parents[1]
class WebsitePart13Tests(unittest.TestCase):
    def test_public_pages_exist_with_canonical_and_description(self):
        for page in ['index','features','exams','pricing','about','contact','help','privacy','terms','refunds']:
            content=(BASE/'web'/f'{page}.html').read_text()
            self.assertIn('name="description"',content,page)
            self.assertIn('rel="canonical"',content,page)
    def test_student_app_routes_are_not_fake_static_data(self):
        code=(BASE/'web/assets/student-app.js').read_text()
        for route in ['/auth/me','/student/results','/student/notifications','/student/analytics/progress','/student/support/tickets','practice/sessions','recovery/sessions','weakness','mocks']:
            self.assertIn(route,code)
        self.assertNotIn('Math.random()',code)
    def test_authentication_token_is_memory_only(self):
        code=(BASE/'web/assets/student-api.js').read_text()
        self.assertIn('let accessToken=null',code)
        self.assertNotIn('localStorage.setItem(',code)
        self.assertNotIn('sessionStorage',code)
    def test_no_fake_checkout_actions_or_v1_exclusions(self):
        public=(BASE/'web/pricing.html').read_text()
        self.assertIn('No surprise checkout',public)
        for excluded in ['youtube-video-library','vini-chat','referral-commission']:
            self.assertNotIn(excluded,(BASE/'web/assets/student-app.js').read_text().lower())
    def test_private_assets_disallow_public_media_urls(self):
        src=(BASE/'web/assets/student-private-media.js').read_text()
        self.assertIn('Authorization:`Bearer ${token}`',src)
        self.assertIn("cache:'no-store'",src)
    def test_student_inbox_is_owner_scoped(self):
        src=(BASE/'backend/app/Http/Controllers/Api/V1/StudentNotificationController.php').read_text()
        self.assertGreaterEqual(src.count("where('user_id',$request->user()->id)"),2)
    def test_public_form_requires_real_contact_information(self):
        src=(BASE/'backend/app/Http/Controllers/Api/V1/PublicContactController.php').read_text()
        self.assertIn("empty($d['email']) && empty($d['phone'])",src)
        self.assertIn('throttle:auth-public',(BASE/'backend/routes/api.php').read_text())
    def test_part13_public_assets_copied_to_backend(self):
        for path in [Path('student.html'),Path('index.html'),Path('config.js'),Path('assets/student-app.js'),Path('assets/site.css')]:
            self.assertEqual((BASE/'web'/path).read_bytes(),(BASE/'backend/public'/path).read_bytes())
    def test_two_server_authoritative_player_endpoints(self):
        src=(BASE/'web/assets/student-player.js').read_text()
        self.assertIn('newIdempotencyKey()',src)
        self.assertIn('expected_revision',src)
        self.assertIn('client_sequence',src)
        self.assertIn('marked_for_review',src)
        self.assertIn('heartbeat',src)
        # Upgraded Practice receives correct_label ONLY after an accepted response;
        # active Mock/Live still never receives an answer key.
        self.assertIn("this.type==='practice'",src)
        self.assertIn("review?.correct_label",src)
        self.assertIn("this.io.feedback(this.id,pos)",src)
        self.assertNotIn('correct_label:',src)
    def test_laravel_routes_have_no_open_admin_inbox(self):
        src=(BASE/'backend/routes/api.php').read_text()
        self.assertIn("permission:support.read",src)
        self.assertIn("permission:support.manage",src)
        self.assertIn('StudentNotificationController',src)
    def test_account_deletion_requires_credential_confirmation(self):
        src=(BASE/'web/assets/student-app.js').read_text()
        self.assertIn('delete-account-form',src)
        self.assertIn("confirm_deletion:d.confirm_deletion==='1'",src)
        self.assertIn('password:d.password',src)
        self.assertNotIn("post('/auth/account/deletion-request',{})",src)
    def test_practice_recovery_review_uses_position_contract(self):
        src=(BASE/'web/assets/student-app.js').read_text()
        self.assertIn('The Part 10/11 backend exposes review by POSITION only',src)
        self.assertIn('positions.map(p=>get(`${base}/review/${p}`))',src)
        self.assertIn('Math.min(10,count-(page-1)*10)',src)
    def test_part13_client_has_no_grading_or_answer_key_exposure(self):
        for name in ['student-api.js','student-player.js']:
            src=(BASE/'web/assets'/name).read_text()
            self.assertNotIn('correct_label:',src)
            self.assertNotIn('score =',src)
        self.assertIn('return json.data??json',(BASE/'web/assets/student-api.js').read_text())
    def test_public_policy_pages_are_approval_drafts(self):
        for name in ['privacy','terms','refunds']:
            src=(BASE/'web'/f'{name}.html').read_text().lower()
            self.assertTrue(any(w in src for w in ['draft','review','approval']),name)
    def test_staff_support_status_changes_notify_student_owner(self):
        src=(BASE/'backend/app/Http/Controllers/Api/V1/Admin/AdminSupportController.php').read_text()
        self.assertIn("event_key'=>'support.status'",src)
        self.assertIn('if($from!==$r->status && $r->user_id)',src)
    def test_private_media_accepts_only_server_image_formats(self):
        src=(BASE/'web/assets/student-private-media.js').read_text()
        self.assertIn('png|jpeg|webp|gif|avif',src)
        self.assertNotIn('svg\\+xml',src)
    def test_main_website_routes_are_served_by_laravel(self):
        src=(BASE/'backend/routes/web.php').read_text()
        self.assertIn("Route::get('/',",src)
        self.assertIn('WebsiteBrandingHtml::class',src)
        self.assertIn("Route::get('/student'",src)
        self.assertIn('no-store',src)
    def test_project_release_manifest_tracks_part13_without_payment_claim(self):
        import json
        data=json.loads((BASE/'manifests/release_contract.json').read_text())
        self.assertIn('13',data['parts_status'])
        self.assertIn('pending',data['parts_status']['13'])
        self.assertIn('14-16',data['parts_status'])
if __name__=='__main__': unittest.main()
