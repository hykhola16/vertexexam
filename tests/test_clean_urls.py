from pathlib import Path
import unittest


ROOT = Path(__file__).resolve().parents[1]


class CleanUrlContracts(unittest.TestCase):
    def test_browser_facing_source_uses_extensionless_urls(self):
        checked = []
        for pattern in ("*.html", "*.js", "*.xml"):
            for path in (ROOT / "web").rglob(pattern):
                checked.append(path)
                self.assertNotIn(".html", path.read_text(encoding="utf-8"), str(path))
        self.assertTrue(checked)

    def test_local_and_apache_routers_preserve_old_links(self):
        router = (ROOT / "web/router.php").read_text(encoding="utf-8")
        static_htaccess = (ROOT / "web/.htaccess").read_text(encoding="utf-8")
        laravel_htaccess = (ROOT / "backend/public/.htaccess").read_text(encoding="utf-8")
        self.assertIn("301", router)
        self.assertIn("$path.'.html'", router)
        for source in (static_htaccess, laravel_htaccess):
            self.assertIn("[R=301", source)
            self.assertIn("index\\.html", source)


if __name__ == "__main__":
    unittest.main()
