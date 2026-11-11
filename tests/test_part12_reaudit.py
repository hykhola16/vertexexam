"""Deep Part 12 regression contracts. These are static tests, not substitutes for Laravel E2E."""
import pathlib, unittest
ROOT=pathlib.Path(__file__).resolve().parents[1]
class Part12Reaudit(unittest.TestCase):
    def read(self,path):return (ROOT/path).read_text()
    def test_student_staff_isolation(self):
        s=self.read('backend/app/Http/Controllers/Api/V1/Admin/StudentAccountController.php')
        self.assertIn("whereDoesntHave('roles')",s)
        self.assertIn("abort_if($user->roles()->exists()",s)
        self.assertIn("if($locked->roles()->exists()",s)
    def test_role_mutation_revokes_stale_sessions(self):
        s=self.read('backend/app/Http/Controllers/Api/V1/Admin/AdminStaffController.php')
        self.assertIn("DB::table('personal_access_tokens')",s)
        self.assertIn("DB::table('auth_device_sessions')",s)
        self.assertIn('lockForUpdate()',s)
    def test_ui_normalizes_real_pagination_and_navigates(self):
        s=self.read('web/assets/admin-panel.js')
        self.assertIn("Object.prototype.hasOwnProperty.call(r,'current_page')",s)
        self.assertIn('function paged(root,response,columns,onPage)',s)
        self.assertIn("'admin/students?'",s)
        self.assertIn("'admin/audit-logs?per_page=20&page='",s)
    def test_content_read_only_does_not_offer_create_and_publish(self):
        s=self.read('web/assets/admin-panel.js')
        self.assertIn("if(!can('content.manage')){await load();return;}",s)
        self.assertIn("button('View',()=>inspectContent(r.id))",s)
    def test_audit_only_support_section(self):
        sections=self.read('backend/app/Services/Admin/AdminSections.php')
        ui=self.read('web/assets/admin-panel.js')
        self.assertIn("$user->hasPermission('audit.read')",sections)
        self.assertIn("if(can('support.read')){",ui)
        self.assertIn("if(can('audit.read'))await auditPanel(root)",ui)
    def test_part12_new_admin_writes_atomic_with_audit(self):
        for f in ['AdminSupportController','AdminNoticeController','AdminContentController']:
            s=self.read('backend/app/Http/Controllers/Api/V1/Admin/'+f+'.php')
            self.assertIn('DB::transaction(',s)
            self.assertIn('$this->audit->record(',s)
if __name__=='__main__':unittest.main()
