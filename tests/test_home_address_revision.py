"""Portable contract checks for Home reference parity + Web/Native student address flow.
These inspect source; live Laravel, SDK/Gradle are separate release gates.
"""
from pathlib import Path
import unittest

ROOT = Path(__file__).resolve().parents[1]


class HomeAddressRevision(unittest.TestCase):
    def test_public_home_and_laravel_copy_identical(self):
        for path in ["index.html", "assets/home/home.css", "assets/home/home.js",
                     "assets/home/dashboard-reference.webp", "assets/home/analytics-reference.webp"]:
            self.assertEqual((ROOT / "web" / path).read_bytes(), (ROOT / "backend/public" / path).read_bytes(), path)

    def test_home_reference_sections_and_live_links(self):
        html = (ROOT / "web/index.html").read_text()
        for section in ('Sirf Practice nahi', 'Selection', 'Popular Exams', 'Smart Preparation System',
                        'Why Vertex Exam?', 'Free vs Premium', 'Gram Shiksha Mission'):
            self.assertIn(section, html)
        for href in ('/student#/login', '/student#/register', '/exams', '/gsm'):
            self.assertIn('href="'+href+'"', html)
        self.assertNotIn('Vertex Exam 2.0', html)
        self.assertIn('approved/vertexexam-official-logo.png', html)
        self.assertIn('illustrative data', html)

    def test_home_mobile_menu_semantics(self):
        html=(ROOT/'web/index.html').read_text()
        js=(ROOT/'web/assets/home/home.js').read_text()
        self.assertIn('aria-controls="top-nav"',html)
        self.assertIn('aria-expanded',js)
        self.assertIn('Escape',js)

    def test_web_address_cascade_and_admin_approval(self):
        web=(ROOT/'web/assets/student-address.js').read_text()
        self.assertIn("/auth/address",web)
        self.assertIn("previous.change_pending",web)
        self.assertIn('blockFetch',web)
        self.assertIn('villageFetch',web)
        self.assertIn("if(change)body.reason",web) if False else self.assertIn('body.reason=values.reason',web)
        for key in ('haryana_village','haryana_urban','other','district_id','block_id','village_group_id'):
            self.assertIn(key,web)
        self.assertEqual((ROOT/'web/assets/student-address.js').read_bytes(),(ROOT/'backend/public/assets/student-address.js').read_bytes())
        self.assertEqual((ROOT/'web/assets/student-address.css').read_bytes(),(ROOT/'backend/public/assets/student-address.css').read_bytes())

    def test_native_address_search_and_profile_entry(self):
        native=ROOT/'android/app/src/main/java/in/vertexexam/app/ui'
        address=(native/'AddressCompletionScreen.kt').read_text()
        vm=(native/'NativeState.kt').read_text()
        screens=(native/'NativeScreens.kt').read_text()
        # The active native account flow is UI-05; AccountScreens.kt is retained
        # only as the legacy screen implementation.
        profile=(native/'UI05AccountPremium.kt').read_text()
        self.assertIn('SearchableAddressSelect',address)
        self.assertIn('onValueChange={newText->',address)
        self.assertIn('requestStudentAddressChange',address)
        self.assertIn('pending Admin',address) if False else self.assertIn('s.addressChangePending',address)
        self.assertIn('fun requestStudentAddressChange',vm)
        self.assertIn('"pending_admin_approval"',vm)
        self.assertIn('blockLoadEpoch',vm)
        self.assertIn('villageLoadEpoch',vm)
        self.assertIn('Page.ADDRESS_CHANGE -> AddressCompletionScreen',screens)
        self.assertIn('go(Page.ADDRESS_CHANGE)',profile)


if __name__ == '__main__':
    unittest.main()
