from pathlib import Path
import unittest


ROOT = Path(__file__).resolve().parents[1]


class CleanUrlContracts(unittest.TestCase):
    def test_browser_facing_source_uses_extensionless_urls(self):
        checked = []
        # HTML DOM identifiers like `htmlFor` and download filenames aren't URLs.
        # Check actual browser-facing link destinations instead of arbitrary substrings.
        from html.parser import HTMLParser
        from urllib.parse import urlparse
        class Links(HTMLParser):
            def __init__(self):
                super().__init__();self.destinations=[]
            def handle_starttag(self, tag, attrs):
                attrs=dict(attrs)
                for name in ('href','src','action'):
                    if attrs.get(name):self.destinations.append(attrs[name])
        for path in (ROOT/'web').rglob('*.html'):
            checked.append(path)
            links=Links();links.feed(path.read_text(encoding='utf-8'))
            for url in links.destinations:
                route=urlparse(url).path
                # JS, CSS and image files legitimately have extensions; browser page
                # destinations should be extensionless under Laravel/Apache rewrites.
                if route.endswith('.html'):
                    self.fail(f'{path}: legacy page URL {url}')
        for path in (ROOT/'web').rglob('*.xml'):
            checked.append(path)
            self.assertNotRegex(path.read_text(encoding='utf-8'),r'<loc>[^<]*\.html(?:[?#]|</loc>)',str(path))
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
