"""Static contracts for 25-screen web translation; runtime tests live in tests/browser."""
from pathlib import Path
import unittest
ROOT=Path(__file__).resolve().parents[1]
class WebScreenParitySource(unittest.TestCase):
    def test_all_original_reference_files_still_available(self):
        original=ROOT/'assets/reference-screens'
        self.assertEqual(25,len(list(original.glob('screen[0-9][0-9].png'))))
    def test_css_is_real_components_not_screenshot_backgrounds(self):
        css=(ROOT/'web/assets/student-parity.css').read_text()
        for component in ['.mobile-bottom','.vx-home-hero','.vx-home-shortcuts','.mastery-ring','.practice-mode-cards','.question-layout','.auth-art','.premium-hero','.profile-banner']:
            self.assertIn(component,css)
        self.assertNotIn('reference-screens',css)
        self.assertNotIn('screen01.png',css)
    def test_all_screen_states_have_live_render_routes(self):
        js=(ROOT/'web/assets/student-app.js').read_text()
        for route in ['showWelcome','showAuth','dashboard','testCenter','testsPage','instructions','resultDetails','review','leaderboard','resultsPage','weakness','weaknessConcept','practicePage','recovery','revision','analytics','profile','editProfile','plans','notifications','settings']:
            self.assertIn(route,js)
        self.assertIn('const bottomNav=',js)
        self.assertIn('const tabLinks=',js)
        self.assertIn("case 'edit-profile'",js)
        self.assertIn("case 'revision'",js)
        self.assertIn("case 'test-center'",js)
    def test_practice_buttons_are_bound_to_existing_modes(self):
        js=(ROOT/'web/assets/student-app.js').read_text()
        self.assertIn("'choose-mode'",js)
        self.assertIn("select[name=mode]",js)
        self.assertIn("data-action=",js)
        for mode in ('weakness','coverage_gap','subject','topic','smart_mixed'):
            self.assertIn(mode,js)
    def test_reference_web_assets_copied_to_actual_laravel_public(self):
        for name in ['student.html','assets/student-app.js','assets/student-parity.css']:
            self.assertEqual((ROOT/'web'/name).read_bytes(),(ROOT/'backend/public'/name).read_bytes())
        self.assertIn('student-parity.css',(ROOT/'web/student.html').read_text())
    def test_no_client_side_scoring_added(self):
        js=(ROOT/'web/assets/student-app.js').read_text()
        self.assertNotIn('score +=',js)
        self.assertNotIn('Math.random()',js)
        self.assertIn('billing/cashfree/orders',js)
        self.assertNotIn('score +=',js)
if __name__=='__main__':unittest.main()
