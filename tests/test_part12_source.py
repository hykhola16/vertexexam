import pathlib
import re
import unittest

ROOT = pathlib.Path(__file__).resolve().parents[1]

class AdminPart12SourceContracts(unittest.TestCase):
    def test_unique_sections_and_all_modern_modules(self):
        s=(ROOT/'backend/app/Services/Admin/AdminSections.php').read_text()
        items=re.findall(r"\['id'=>'([a-z]+)'",s)
        self.assertGreaterEqual(len(items),16)  # Phase 8 adds permission-gated Integrations module
        self.assertEqual(len(set(items)),len(items))
        for key in ('dashboard','students','exams','questions','mocks','weakness','practice','recovery','results','billing','gsm','communications','content','support','operations','branding','integrations'):
            self.assertIn(key,items)
    def test_pending_payment_modules_are_not_faked(self):
        s=(ROOT/'backend/app/Services/Admin/AdminSections.php').read_text()
        self.assertRegex(s,r"'id'=>'billing'.*'kind'=>'api'.*'status'=>'active'")
        self.assertRegex(s,r"'id'=>'gsm'.*'kind'=>'editor'.*'status'=>'active'")
    def test_secure_browser_session_without_script_token_storage(self):
        s=(ROOT/'web/assets/admin-panel.js').read_text()
        self.assertNotIn('localStorage',s)
        self.assertNotIn('sessionStorage',s)
        self.assertIn('credentials:\'include\'',s)
        self.assertIn("'X-Vertex-Session-Scope':'admin'",s)
        self.assertIn('vertexexam_admin_csrf',s)
        self.assertIn("api('auth/browser/restore','POST'",s)
        self.assertIn("'vertex-admin-session-v1'",s)
        cookies=(ROOT/'backend/app/Services/Auth/BrowserSessionCookies.php').read_text()
        self.assertIn('Crypt::encryptString($plainTextToken)',cookies)
        self.assertIn("$secure, true, false, 'strict'",cookies)
        self.assertIn("'strict'",cookies.lower())
    def test_same_origin_restricts_module_token_transfer(self):
        for name in ('exam-admin','question-bank','mock-admin','result-admin','weakness-admin','practice-admin','recovery-admin'):
            s=(ROOT/f'web/assets/{name}.js').read_text()
            self.assertIn("event.origin!==window.location.origin",s)
            self.assertIn("event.source!==window.parent",s)
    def test_staff_has_two_layer_authorization_and_audit(self):
        s=(ROOT/'backend/app/Http/Controllers/Api/V1/Admin/AdminStaffController.php').read_text()
        r=(ROOT/'backend/routes/api.php').read_text()
        self.assertIn('super_admin',s)
        self.assertIn('lockForUpdate()',s)
        self.assertIn('tokens()->delete()',s)
        self.assertIn('admin.staff.roles_assigned',s)
        self.assertIn("'permission:staff.manage'",r)
    def test_content_publishing_is_versioned_and_immutable(self):
        a=(ROOT/'backend/app/Http/Controllers/Api/V1/Admin/AdminContentController.php').read_text()
        b=(ROOT/'backend/app/Http/Controllers/Api/V1/PublicContentController.php').read_text()
        self.assertIn('site_content_publications',a)
        self.assertIn('site_content_publications',b)
        self.assertIn('hash_equals',b)
        self.assertIn('expected_revision',a)
    def test_selected_exam_isolation_endpoints_are_reused(self):
        s=(ROOT/'backend/app/Services/Admin/AdminSections.php').read_text()
        self.assertIn("'page'=>'question-bank-admin'",s)
        self.assertIn("'page'=>'mock-builder-admin'",s)
        self.assertIn("'page'=>'weakness-admin'",s)
        self.assertIn("'page'=>'practice-admin'",s)
        self.assertIn("'page'=>'recovery-admin'",s)
    def test_public_content_never_exposes_drafts(self):
        src=(ROOT/'backend/app/Http/Controllers/Api/V1/PublicContentController.php').read_text()
        self.assertIn("site_content_publications",src)
        self.assertNotIn('updated_by',src)
    def test_part11_recovery_and_all_25_reference_pngs_carried(self):
        self.assertTrue((ROOT/'backend/app/Services/Recovery/RecoverySessionService.php').is_file())
        refs=list((ROOT/'assets/reference-screens').rglob('*.png'))
        self.assertEqual(len(refs),25)
