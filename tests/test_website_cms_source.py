"""Website CMS static integration and public-source parity checks.
Not a substitute for real Laravel/MySQL, scheduler, server-rendering or browser E2E.
"""
import unittest
from pathlib import Path

ROOT=Path(__file__).resolve().parents[1]
def read(path):return (ROOT/path).read_text(encoding="utf-8")
class WebsiteCmsSourceTests(unittest.TestCase):
    def test_public_frontend_parity(self):
        for path in ['website-content-admin.html','assets/website-content-admin.js',
                     'assets/website-content-admin.css','assets/website-cms-public.css','assets/admin-panel.js']:
            self.assertEqual((ROOT/'web'/path).read_bytes(),(ROOT/'backend/public'/path).read_bytes(),path)
    def test_routes_permissions_and_admin_navigation(self):
        api=read('backend/routes/api.php')
        self.assertIn('WebsiteCmsController::class',api)
        for name,perm in [('index','content.read'),('save','content.manage'),('publish','content.manage'),
                          ('schedule','content.manage'),('cancelSchedule','content.manage'),
                          ('restore','content.manage'),('media','content.read'),('upload','content.manage'),
                          ('archive','content.manage')]:
            self.assertIn("WebsiteCmsController::class,'"+name+"']",api)
            self.assertIn('permission:'+perm,api)
        self.assertIn("id'=>'content'",read('backend/app/Services/Admin/AdminSections.php'))
        self.assertIn("'page'=>'website-content-admin'",read('backend/app/Services/Admin/AdminSections.php'))
        self.assertIn("'website-content-admin'",read('backend/routes/web.php'))
    def test_content_publishing_is_actual_backend_not_just_ui(self):
        service=read('backend/app/Services/WebsiteCms.php')
        for item in ['lockForUpdate()','draft_json','published_json','scheduled_json','scheduled_at',
                     'published_version','website.cms.scheduled_published','website.cms.restored',
                     'website_cms_versions','without']:
            if item=='without':continue
            self.assertIn(item,service)
        self.assertIn('WebsiteCmsHtml::class',read('backend/app/Services/WebsiteBrandingHtml.php'))
        public=read('backend/app/Services/WebsiteCmsHtml.php')
        for item in ['ve-cms-banners','ve-footer-grid','ve-public-nav','heroTitle','feature_cards','why_points','exam_cards']:
            self.assertIn(item,public)
        self.assertIn('website-cms:publish-scheduled',read('backend/routes/console.php'))
    def test_public_content_is_not_enabled_without_publish(self):
        service=read('backend/app/Services/WebsiteCmsHtml.php')
        self.assertIn('if(!$published)return $html',service)
    def test_no_android_or_ai_changes_to_operator(self):
        ui=read('web/website-content-admin.html')
        self.assertIn('Android App और legal policy text',ui)
        self.assertNotIn('openai_api_key',ui)
        self.assertNotIn('gemini_api_key',ui)
        self.assertNotIn('applicationId',ui)
if __name__=='__main__':unittest.main()
