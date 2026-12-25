"""Part 15 upgraded-player contracts: static security assertions + executable bilingual JS.
Not a substitute for Android compilation or Laravel/MySQL integration tests.
"""
import subprocess
import unittest
from pathlib import Path

ROOT=Path(__file__).resolve().parents[1]
def src(name): return (ROOT/name).read_text(encoding='utf-8')
WEB=src('web/assets/student-player.js')
PAGE=src('web/assets/student-app.js')
CSS=src('web/assets/student-player-upgrade.css')
API=src('backend/routes/api.php')
BOOK=src('backend/app/Http/Controllers/Api/V1/StudentPlayerUtilityController.php')
POLICY=src('backend/app/Services/Billing/FreePremiumPolicy.php')
PRACTICE=src('backend/app/Services/Practice/PracticeSessionService.php')
NATIVE=src('android/app/src/main/java/in/vertexexam/app/ui/TestPlayerScreen.kt')
REVIEW=src('android/app/src/main/java/in/vertexexam/app/ui/UpgradedReviewScreen.kt')

class UpgradedPlayerContracts(unittest.TestCase):
 def test_old_style_mock_actions(self):
  for s in ['Mark & Next','Save & Next','Clear','Question Palette','data-player="previous"','data-player="next"']:
   self.assertIn(s,WEB)
 def test_three_fixed_regions(self):
  for s in ['.vx-p-header','.vx-p-scroll','.vx-p-footer','flex:1 1 0','overflow-y:auto','overflow-x:auto','position:fixed']:
   self.assertIn(s,CSS)
 def test_mobile_tablet_desktop_css(self):
  for s in ['max-width:599px','max-height:420px','min-width:1100px','safe-area-inset-bottom']:
   self.assertIn(s,CSS)
 def test_mock_no_live_feedback(self):
  self.assertIn("if(this.type==='practice' && this.locked())",WEB)
  self.assertIn("if(this.type==='practice' && row.status==='answered')",WEB)
  self.assertNotIn('correct_label:',WEB) # never sends client-provided answer key
 def test_bilingual_data_not_subject(self):
  self.assertIn('export function bilingual(record,prefix)',WEB)
  self.assertIn('record?.[`${prefix}_en`]',WEB)
  self.assertIn('record?.[`${prefix}_hi`]',WEB)
  self.assertIn('if(hi && hi!==en)',WEB)
  self.assertNotIn('subject===',WEB)
 def test_explanation_animation(self):
  for text in ['vx-p-ring','explain-hi','explain-en','scrollTop=scroller.scrollHeight','this.cancelExplanation()']:
   self.assertIn(text,WEB)
  self.assertNotIn('Skip Animation',WEB)
  self.assertNotIn('Show Full Explanation',WEB)
 def test_bookmark_server_not_local_only(self):
  self.assertIn('student/bookmarks/toggle',WEB)
  self.assertIn('student/bookmarks/status',WEB)
  self.assertIn('student/bookmarks/toggle',API)
  self.assertIn('student/bookmarks',[s for s in [WEB,API]][0] if False else API)
  self.assertIn('PREMIUM_REQUIRED_FOR_BOOKMARK_LIBRARY',BOOK)
  self.assertIn('student_question_bookmarks',BOOK)
  self.assertIn('premium',src('backend/app/Services/Billing/Entitlements.php'))
 def test_report_practice_and_released_mock_only(self):
  self.assertIn("const canReport=this.type==='practice'",WEB)
  self.assertIn("if($report){",BOOK)
  self.assertIn('reviewQuestion($r,$id,$position)',BOOK)
  self.assertNotIn("Route::post('exams/{exam:slug}/questions/{assignment}/report'",API)
  self.assertIn('student/question-reports',API)
 def test_expert_locked_also_in_backend(self):
  self.assertIn("$testType==='expert'",POLICY)
  self.assertIn('PREMIUM_REQUIRED_FOR_EXPERT_MOCK',POLICY)
  self.assertIn('premium_only',src('backend/app/Http/Controllers/Api/V1/MockCatalogController.php'))
  ui=src('android/app/src/main/java/in/vertexexam/app/ui/UI03ExamDesign.kt')
  self.assertIn('if(type.key=="expert")Text(copy(R.string.vx_home_center_premium)',ui)
  self.assertIn('val paid=mock.string("type")=="expert"',ui)
  self.assertIn('paid&&!premium',ui)
 def test_free_quota_and_weakness(self):
  self.assertIn("now('Asia/Kolkata')->startOfDay()->utc()",POLICY)
  self.assertIn("free_practice_daily_questions",POLICY)
  self.assertIn('weak_subject_preview',src('backend/app/Http/Controllers/Api/V1/StudentWeaknessController.php'))
  self.assertIn('free_review_wrong_limit',src('backend/app/Http/Controllers/Api/V1/TestResultController.php'))
 def test_practice_feedback_after_locked(self):
  self.assertIn('PRACTICE_ANSWER_ALREADY_LOCKED',PRACTICE)
  self.assertIn("$accepted->response_state!=='answered'",PRACTICE)
  self.assertIn('student/practice/sessions/{session}/feedback/{position}',API)
  self.assertIn('feedbackQuestion',PRACTICE)
 def test_native_fixed_header_footer_and_bilingual(self):
  for s in ['Modifier.weight(1f)','verticalScroll(scroll)','LazyRow','BilingualLines(q,"stem"','BilingualLines(option,"text"','vm::toggleBookmark']:
   self.assertIn(s,NATIVE)
  self.assertIn('QuestionReportDialog',NATIVE)
 def test_native_review_release_only(self):
  self.assertIn('Review Question Palette',REVIEW)
  self.assertIn('BilingualLines(item,"stem"',REVIEW)
  self.assertIn('correct_label',REVIEW)
  self.assertIn('QuestionReportDialog',REVIEW)
  self.assertIn('reviewLimited',src('android/app/src/main/java/in/vertexexam/app/ui/NativeState.kt'))
 def test_native_bookmarks_premium_library(self):
  self.assertIn('premiumAccess',src('android/app/src/main/java/in/vertexexam/app/ui/NativeState.kt'))
  self.assertIn('BookmarksScreen',src('android/app/src/main/java/in/vertexexam/app/ui/UpgradedReviewScreen.kt'))
  self.assertIn('My Bookmarks',src('android/app/src/main/java/in/vertexexam/app/ui/AccountScreens.kt'))
 def test_no_gsm_in_part15(self):
  self.assertNotIn('billing/gsm',API)
 def test_deployed_web_identical(self):
  for name in ['student.html','assets/student-app.js','assets/student-player.js','assets/student-player-upgrade.css']:
   self.assertEqual((ROOT/'web'/name).read_bytes(),(ROOT/'backend/public'/name).read_bytes())
 def test_actual_javascript_bilingual_escaping(self):
  script="""import {bilingual} from './web/assets/student-player.js';
  const eq=(got,expected)=>{if(got!==expected)throw new Error('bad bilingual output: '+got);};
  eq(bilingual({stem_en:'Hello',stem_hi:'नमस्ते'},'stem'),'<span lang="en" class="vx-lang-en">Hello</span><span lang="hi" class="vx-lang-hi">नमस्ते</span>');
  eq(bilingual({stem_hi:'केवल हिंदी'},'stem'),'<span lang="hi" class="vx-lang-hi">केवल हिंदी</span>');
  eq(bilingual({stem_en:'English only'},'stem'),'<span lang="en" class="vx-lang-en">English only</span>');
  eq(bilingual({stem_en:'42',stem_hi:'42'},'stem'),'<span lang="en" class="vx-lang-en">42</span>');
  const safe=bilingual({text_en:'<script>',text_hi:'<img onerror=x>'},'text');
  if(safe.includes('<script>')||safe.includes('<img'))throw new Error('XSS');
  console.log('bilingual JS behavioral checks passed');
  """
  proc=subprocess.run(['node','--input-type=module','-e',script],cwd=ROOT,capture_output=True,text=True,timeout=15)
  self.assertEqual(0,proc.returncode,proc.stderr)

if __name__=='__main__':unittest.main()
