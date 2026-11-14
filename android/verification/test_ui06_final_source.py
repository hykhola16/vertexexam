"""UI-06 offline source contract checks; NOT a Gradle build or device acceptance test."""
import hashlib
import json
import re
import unittest
from pathlib import Path
from PIL import Image

ROOT = Path(__file__).resolve().parents[1]
UI = ROOT / 'app/src/main/java/in/vertexexam/app/ui'
SRC = (UI / 'NativeScreens.kt').read_text(encoding='utf-8')
STATE = (UI / 'NativeState.kt').read_text(encoding='utf-8')
OLD = json.loads((ROOT / 'verification/UI05_Protected_Baseline_Hashes.json').read_text())
PRE_FIX = json.loads((ROOT / 'verification/UI06_PreFix_UI05_Baseline_Hashes.json').read_text())
PROTECTED = ('NativeState.kt','TestPlayerScreen.kt','ResultScreens.kt',
             'UpgradedReviewScreen.kt','PlayBillingScreens.kt',
             'AuthScreens.kt','LearningScreens.kt','AccountScreens.kt')

class FinalUiSourceChecks(unittest.TestCase):
    def test_01_all_28_routes_still_declared_and_mapped(self):
        enum = STATE.split('enum class Page(val title:String) {',1)[1].split('\n}',1)[0]
        route_names = re.findall(r'\b([A-Z][A-Z_]+)\("',enum)
        self.assertEqual(len(route_names),28)
        self.assertEqual(len(set(route_names)),28)
        router = SRC.split('@Composable private fun NativeScreenBody(',1)[1]
        router = router.split('@Composable internal fun ExamPicker',1)[0]
        for name in route_names:
            with self.subTest(route=name): self.assertRegex(router,r'Page\.'+name+r'\b')

    def test_02_protected_core_sources_same_as_previous_release(self):
        for f in PROTECTED:
            path=f'app/src/main/java/in/vertexexam/app/ui/{f}'
            with self.subTest(file=f):
                self.assertEqual(hashlib.sha256((ROOT/path).read_bytes()).hexdigest(),OLD[path])
        path='app/src/main/java/in/vertexexam/app/data/Network.kt'
        self.assertEqual(hashlib.sha256((ROOT/path).read_bytes()).hexdigest(),OLD[path])

    def test_03_tablet_max_width_modifier_fixed(self):
        for file,size in [('UI02Dashboard.kt',900),('UI03ExamDesign.kt',850),
                          ('UI04LearningPremium.kt',900),('UI05AccountPremium.kt',840)]:
            with self.subTest(file=file):
                source=(UI/file).read_text()
                self.assertIn(f'.widthIn(max={size}.dp).fillMaxWidth()',source)
                self.assertNotIn(f'.fillMaxWidth().widthIn(max={size}.dp)',source)

    def test_04_safety_of_error_presentation(self):
        helper=(UI/'UI06SafeErrors.kt').read_text()
        for code in ('PRACTICE_SESSION_EXPIRED','PRACTICE_NO_ELIGIBLE_CONCEPTS',
                     'INSUFFICIENT_FRESH_APPROVED_QUESTIONS','TAKEADAPTIVE'):
            self.assertIn(code,helper)
        self.assertIn('current in setOf(Page.PLAYER, Page.PRACTICE, Page.RESULT, Page.REVIEW)',SRC)
        self.assertIn('AlertBar(if (protectedErrorUi) message else ui06StudentError(message)',SRC)
        self.assertIn('BuildConfig.DEBUG && showDeveloperTools',SRC)

    def test_05_all_25_approved_reference_images_valid(self):
        ref=ROOT/'verification/reference'
        for num in range(1,26):
            matches=list(ref.glob(f'*screen{num:02}.png'))
            with self.subTest(screen=num):
                self.assertTrue(matches,f'screen{num:02} missing')
                with Image.open(matches[0]) as img:
                    img.verify()

    def test_06_drawable_references_resolve(self):
        res=ROOT/'app/src/main/res'
        names={f.stem for f in res.rglob('*') if f.is_file()
               and (f.parent.name.startswith('drawable') or f.parent.name.startswith('mipmap'))}
        refs={ref for f in (ROOT/'app/src/main/java').rglob('*.kt')
              for ref in re.findall(r'R\.(?:drawable|mipmap)\.([\w]+)',f.read_text())}
        self.assertFalse(refs-names,f'Unknown resources: {refs-names}')

    def test_07_release_is_explicitly_flagged_safe(self):
        build=(ROOT/'app/build.gradle.kts').read_text()
        self.assertIn('vertexSduiRemoteHome',build)
        self.assertIn('vertexSduiScreenShells',build)
        self.assertRegex(build,r'versionCode\s*=\s*39')
        self.assertIn('Page.PLAYER -> PlayerScreen(s,vm,go)',SRC)
        self.assertIn('Page.REVIEW -> UpgradedReviewScreen(s,vm)',SRC)

    def test_08_review_baseline_annotated(self):
        old=PRE_FIX['app/src/main/java/in/vertexexam/app/ui/UI04LearningPremium.kt']
        fresh=json.loads((ROOT/'verification/UI05_Protected_Baseline_Hashes.json').read_text())
        self.assertNotEqual(old,fresh['app/src/main/java/in/vertexexam/app/ui/UI04LearningPremium.kt'])
        self.assertTrue((ROOT/'verification/UI06_SOURCE_CHANGELOG.md').exists())

    def test_09_android_15_safe_area_and_compact_reflow(self):
        chrome=(UI/'UI02Chrome.kt').read_text()
        exam=(UI/'UI03ExamDesign.kt').read_text()
        self.assertIn('.windowInsetsPadding(WindowInsets.safeDrawing)',SRC)
        self.assertIn('contentWindowInsets=WindowInsets(0,0,0,0)',SRC)
        self.assertIn('Modifier.fillMaxWidth().height(31.dp)',chrome)
        self.assertNotIn('Modifier.widthIn(min=55.dp).height(31.dp)',chrome)
        self.assertIn('val veryNarrow=maxWidth<330.dp',exam)
        self.assertIn('val narrow=maxWidth<400.dp',exam)
        self.assertIn('contentScale=ContentScale.Fit',exam)

    def test_10_five_primary_tabs_use_one_centered_header(self):
        chrome=(UI/'UI02Chrome.kt').read_text()
        home=(UI/'UI02Dashboard.kt').read_text()
        exam=(UI/'UI03ExamDesign.kt').read_text()
        learning=(UI/'UI04LearningPremium.kt').read_text()
        self.assertIn('setOf(Page.HOME,Page.CENTER,Page.WEAKNESS,Page.HISTORY,Page.PROFILE)',chrome)
        self.assertIn('if(isSharedMainPage(current)) SharedMainHeader(current)',SRC)
        for title in ('Vertex Exam','Test Center','Weakness Dashboard','Result History','My Profile'):
            self.assertIn('"'+title+'"',chrome)
        self.assertNotIn('painterResource(R.drawable.ui01_wordmark)',home)
        self.assertNotIn('UI03Hero("Test Center"',exam)
        self.assertNotIn('Hero04("Test History"',learning)
        self.assertNotIn('Hero04("Weakness Dashboard"',learning)

    def test_11_nested_learning_and_result_pages_have_one_header(self):
        chrome=(UI/'UI02Chrome.kt').read_text()
        learning=(UI/'LearningScreens.kt').read_text()
        result=(UI/'ResultScreens.kt').read_text()
        premium=(UI/'UI04LearningPremium.kt').read_text()
        self.assertIn('setOf(Page.RECOVERY,Page.PRACTICE,Page.RESULT,Page.LEADERBOARD)',chrome)
        self.assertIn('else if(isContextualDetailPage(current)) ContextualDetailHeader(current,::go)',SRC)
        for title in ('Recovery Verification','Smart Practice','Mock Result','Live Test Leaderboard'):
            self.assertIn('"'+title+'"',chrome)
        self.assertNotIn('Hero("Smart Practice"',learning)
        self.assertNotIn('Hero("Your Result"',result)
        self.assertNotIn('Hero04("Live Test Leaderboard"',premium)
        self.assertNotIn('Hero04("Recovery Verification"',premium)
        self.assertIn('Heading04("Recovery Journey"',premium)

if __name__ == '__main__':
    unittest.main(verbosity=2)
