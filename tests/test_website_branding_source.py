"""Portable source contract for the Website-only Branding Admin module.

These tests validate source wiring but do not replace real Laravel/MySQL or browser E2E tests.
"""
from pathlib import Path
import unittest

ROOT = Path(__file__).resolve().parents[1]

def read(path):
    return (ROOT/path).read_text(encoding="utf-8")

class WebsiteBrandingSourceTests(unittest.TestCase):
    def test_branding_assets_published_identically(self):
        for path in [
            "website-branding-admin.html",
            "assets/website-branding-admin.js",
            "assets/website-branding-admin.css",
            "assets/admin-panel.js",
        ]:
            self.assertEqual((ROOT/"web"/path).read_bytes(),
                             (ROOT/"backend/public"/path).read_bytes(), path)

    def test_api_permissions_and_public_read_only(self):
        routes = read("backend/routes/api.php")
        self.assertIn("WebsiteBrandingController::class,'publicBranding'", routes)
        for method, permission in [
            ("'index'", "settings.read"),
            ("'draft'", "settings.write"),
            ("'publish'", "settings.write"),
            ("'restore'", "settings.write"),
            ("'upload'", "settings.write"),
        ]:
            # Exact route semantics: bracket closes before the route middleware call.
            self.assertIn("WebsiteBrandingController::class,"+method+"])->middleware('permission:"+permission+"')",routes)

    def test_public_html_is_server_rendered(self):
        web = read("backend/routes/web.php")
        self.assertIn("WebsiteBrandingHtml::class", web)
        html = read("backend/app/Services/WebsiteBrandingHtml.php")
        for item in ["seo_title", "seo_description", "og:title", "og:description", "og:image", "website_tagline", "website_description"]:
            self.assertIn(item, html)

    def test_publishing_does_not_mutate_existing_website_before_publish(self):
        service = read("backend/app/Services/WebsiteBranding.php")
        self.assertIn("published_json", service)
        self.assertIn("draft_json", service)
        self.assertIn("lockForUpdate()", service)
        self.assertIn("expected", service)
        self.assertIn("website.branding.restored", service)

    def test_media_upload_validated_and_limited(self):
        controller = read("backend/app/Http/Controllers/Api/V1/Admin/WebsiteBrandingController.php")
        self.assertIn("getimagesize", controller)
        self.assertIn("mimes:png,jpg,jpeg,webp", controller)
        self.assertIn("website-branding", controller)
        self.assertNotIn("image/svg+xml", controller)

    def test_no_android_or_ai_branding_controls(self):
        editor = read("web/website-branding-admin.html")
        self.assertIn("Android App यहाँ से नहीं बदलेगा", editor)
        self.assertNotIn("gemini_api_key", editor)
        self.assertNotIn("openai_api_key", editor)
        self.assertNotIn("ai_questions", editor)

if __name__ == "__main__":
    unittest.main()
