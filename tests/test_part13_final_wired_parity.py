"""Portable source-contract checks for Part 13 wired student web.

These are NOT a substitute for Laravel + MySQL integration tests.
"""
import hashlib
import re
import unittest
from pathlib import Path
from PIL import Image

ROOT = Path(__file__).resolve().parent.parent
WEB = ROOT / 'web'
PUBLIC = ROOT / 'backend/public'
API = (ROOT / 'backend/routes/api.php').read_text()
STUDENT = (WEB / 'assets/student-app.js').read_text()
PLAYER = (WEB / 'assets/student-player.js').read_text()


class FinalWiredParity(unittest.TestCase):
    def test_official_user_logo_is_used_without_placeholder(self):
        for path in [WEB / 'student.html', PUBLIC / 'student.html',
                     WEB / 'assets/student-app.js', PUBLIC / 'assets/student-app.js',
                     WEB / 'index.html', PUBLIC / 'index.html']:
            text = path.read_text()
            self.assertIn('vertexexam-official-', text, path)
            self.assertNotIn('vertexexam-approved-wordmark.png', text, path)
        img = WEB / 'assets/approved/vertexexam-official-logo.png'
        self.assertTrue(img.is_file())
        with Image.open(img) as raster:
            self.assertEqual(raster.size, (768, 768))

    def test_static_server_and_laravel_public_assets_are_identical(self):
        for name in ['student.html', 'assets/student-app.js', 'assets/student-player.js',
                     'assets/student-api.js', 'assets/student-parity.css',
                     'assets/approved/vertexexam-official-icon.png',
                     'assets/approved/vertexexam-official-logo.png']:
            a, b = WEB / name, PUBLIC / name
            self.assertTrue(a.exists() and b.exists(), name)
            self.assertEqual(hashlib.sha256(a.read_bytes()).digest(), hashlib.sha256(b.read_bytes()).digest(), name)

    def test_reference_25_images_not_removed(self):
        for i in range(1, 26):
            path = ROOT / f'assets/reference-screens/screen{i:02d}.png'
            self.assertGreater(path.stat().st_size, 100_000, str(path))

    def test_student_view_never_uses_demo_metrics(self):
        combined = STUDENT + PLAYER + (WEB/'assets/student-api.js').read_text()
        for fake in ['Math.random(', 'const demoUser', 'fakeLeaderboard', 'dummyScore', 'mockStudentData']:
            self.assertNotIn(fake, combined)
        self.assertIn("get('/auth/me')", STUDENT)
        self.assertIn("get('/exams')", STUDENT)

    def test_results_and_leaderboard_match_registered_routes(self):
        self.assertIn("Route::get('attempts/{attempt}/leaderboard'", API)
        self.assertIn('unwrapPage(data.entries||data)', STUDENT)
        self.assertIn('student_label', STUDENT)
        self.assertIn("Route::get('attempts/{attempt}/result'", API)
        self.assertIn("Route::get('attempts/{attempt}/review'", API)
        self.assertIn("['subjects',t('विषयवार प्रदर्शन','Subject performance')]", STUDENT)

    def test_separate_practice_and_recovery_endpoints(self):
        for route in ["Route::post('exams/{exam:slug}/practice/sessions'",
                      "Route::post('exams/{exam:slug}/recovery/sessions'",
                      "Route::get('student/practice/sessions/{session}/review/{position}'",
                      "Route::get('student/recovery/sessions/{session}/review/{position}'"]:
            self.assertIn(route, API)
        self.assertIn('newIdempotencyKey()', PLAYER)
        self.assertIn('expected_revision', PLAYER)
        self.assertIn('client_sequence', PLAYER)

    def test_deletion_and_notifications_have_real_endpoints(self):
        for route in ["Route::post('account/deletion-request'",
                      "Route::get('student/notifications'",
                      "Route::post('student/notifications/{notification}/read'",
                      "Route::post('student/support/tickets'"]:
            self.assertIn(route, API)
        self.assertIn('confirm_deletion', STUDENT)
        self.assertIn('event_key', STUDENT)

    def test_real_access_controls_for_mock_and_payment(self):
        self.assertIn('instruction-consent', STUDENT)
        self.assertIn('start.disabled=!event.target.checked', STUDENT)
        self.assertIn("get(epath(`mocks/${segment(mock)}/instructions`))", STUDENT)
        self.assertIn('billing/cashfree/orders', STUDENT)
        self.assertIn('cashfree.checkout(', STUDENT)
        self.assertIn('billing/entitlement', STUDENT)

    def test_explicit_decline_not_based_only_on_letter_e(self):
        # Part 15 uses a frozen backend role rather than inferring a skip from label E.
        self.assertIn("?.role==='decline_to_attempt'", PLAYER)
        self.assertIn("?.role==='decline_to_attempt'", PLAYER)
        self.assertNotIn("this.selectedLabel==='E'", PLAYER)

if __name__ == '__main__':
    unittest.main()
