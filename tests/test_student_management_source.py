"""Part 3 Student 360 source contracts.
These verify source wiring and security invariants, not Laravel/MySQL/browser E2E.
"""
from pathlib import Path
import unittest
ROOT=Path(__file__).resolve().parents[1]
def read(p):return (ROOT/p).read_text(encoding="utf-8")
class StudentManagementSourceTests(unittest.TestCase):
    def test_editor_asset_parity(self):
        for p in ['student-management-admin.html','assets/student-management-admin.js',
                  'assets/student-management-admin.css','assets/admin-panel.js']:
            self.assertEqual((ROOT/'web'/p).read_bytes(),(ROOT/'backend/public'/p).read_bytes(),p)
    def test_rbac_and_routes(self):
        api=read('backend/routes/api.php')
        for controller,method in [('StudentDirectoryController','overview'),('StudentDirectoryController','directory'),
           ('StudentDirectoryController','exams'),('StudentDirectoryController','export'),
           ('StudentInsightController','profile'),('StudentInsightController','section'),
           ('StudentInsightController','addNote'),('StudentInsightController','deletionQueue'),
           ('StudentInsightController','reviewDeletion')]:
            self.assertIn(controller+"::class,'"+method+"'",api)
        for permission in ['users.read','users.manage','users.export','users.notes.manage','users.privacy.review']:
            self.assertIn('permission:'+permission,api)
        self.assertIn('permission:users.premium.manage',api)
        self.assertIn("StudentAccountController::class,'grantPremium'",api)
        self.assertIn("StudentAccountController::class,'revokePremium'",api)
        self.assertIn("'kind'=>'editor','page'=>'student-management-admin'",read('backend/app/Services/Admin/AdminSections.php'))
        self.assertIn("'student-management-admin'",read('backend/routes/web.php'))
    def test_saved_filter_privacy(self):
        src=read('backend/app/Http/Controllers/Api/V1/Admin/StudentDirectoryController.php')
        self.assertIn('student_directory_saved_views',src)
        self.assertIn("unset($filters['search'])",src)
        self.assertIn("'learning'=>'nullable|in:practice_7d,weakness_available,recovery_due'",src)
        self.assertIn("'district_id'=>'nullable|integer|min:1'",src)
        ui=read('web/assets/student-management-admin.js')
        for required in ['loadSavedViews','loadDistrictChoices','save-view','load-view','delete-view']:
            self.assertIn(required,ui)
        self.assertIn("Route::",read('backend/routes/api.php'))
    def test_account_and_provider_safety(self):
        insight=read('backend/app/Http/Controllers/Api/V1/Admin/StudentInsightController.php')
        for item in ['GsmPolicy::studentCoverage','result_releases_at','where(\'a.user_id\'',
                     "'billing.read'","'gsm.manage'","'users.privacy.review'",
                     "'users.notes.read'","'learning.read'","'audit.read'",
                     'deletion_performed']:
            self.assertIn(item,insight)
        self.assertNotIn('premium_duration_days',insight)
        self.assertNotIn('WalletTransaction',insight)
        self.assertNotIn('ViniLog',insight)
        self.assertNotIn('provider_ref_hash',insight)
        self.assertNotIn('token_ciphertext',insight)
        self.assertNotIn("'password'=>$",insight)
    def test_no_direct_deletion_or_score_override(self):
        insight=read('backend/app/Http/Controllers/Api/V1/Admin/StudentInsightController.php')
        self.assertNotIn('->delete()',insight)
        self.assertNotIn("'deletion_performed'=>true",insight)
        self.assertNotIn("UPDATE test_result_revisions",insight)
        self.assertIn("Only pending deletion requests can be reviewed",insight)
    def test_masked_directory(self):
        src=read('backend/app/Http/Controllers/Api/V1/Admin/StudentDirectoryController.php')
        self.assertIn('maskPhone',src)
        self.assertIn('maskEmail',src)
        self.assertIn('student.directory.masked_export',src)
        self.assertIn('limit(1000)',src)
        self.assertIn('csvSafe',src)
        legacy=read('backend/app/Http/Controllers/Api/V1/Admin/StudentAccountController.php')
        self.assertIn('StudentDirectoryController::maskPhone',legacy)
        self.assertIn("['reason'=>'required|string|min:8|max:250']",legacy)
    def test_authorized_admin_full_contact_and_other_staff_masked(self):
        permissions=read('backend/database/seeders/RolePermissionSeeder.php')
        self.assertIn("'users.contact.read' =>",permissions)
        self.assertIn("'users.read','users.contact.read'",permissions)
        directory=read('backend/app/Http/Controllers/Api/V1/Admin/StudentDirectoryController.php')
        insight=read('backend/app/Http/Controllers/Api/V1/Admin/StudentInsightController.php')
        legacy=read('backend/app/Http/Controllers/Api/V1/Admin/StudentAccountController.php')
        for content in (directory,insight,legacy):
            self.assertIn("hasPermission('users.contact.read')",content)
            self.assertIn("contact_visibility",content)
            self.assertIn("maskPhone",content)
            self.assertIn("maskEmail",content)
        self.assertIn("student.contacts_directory_viewed",directory)
        self.assertIn("student.contact_profile_viewed",insight)
        self.assertIn("student.contact_profile_viewed",legacy)
        self.assertIn("self::maskPhone($row->phone_e164)",directory) # Exports remain masked
        js=read('web/assets/student-management-admin.js')
        self.assertIn("'Mobile: '+masked(st.phone)",js)
        self.assertIn("' · Email: '+masked(st.email)",js)
        self.assertIn("p.student.contact_visibility==='full'",js)
        self.assertIn("can('users.premium.manage')",js)
        self.assertIn("'/premium-grant'",js)
        self.assertIn("'/premium-revoke'",js)
    def test_ux_and_scope(self):
        editor=read('web/assets/student-management-admin.js')
        self.assertIn("['coverage','Coverage Gap'",editor)
        self.assertIn("['weakness','Weakness'",editor)
        self.assertIn('actionDialog',editor)
        self.assertNotIn('prompt(',editor)
        self.assertNotIn('eval(',editor)
        self.assertNotIn('openai_api_key',editor)
        self.assertNotIn('gemini_api_key',editor)
if __name__=='__main__':unittest.main()
