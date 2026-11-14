"""Source-only tests. Must not be mistaken for Android compilation or Device QA."""
import hashlib,json,unittest
from pathlib import Path
from PIL import Image
ROOT=Path(__file__).resolve().parents[1]
UI=ROOT/'app/src/main/java/in/vertexexam/app/ui'
NATIVE=(UI/'NativeScreens.kt').read_text(encoding='utf8')
NEW=(UI/'UI05AccountPremium.kt').read_text(encoding='utf8')
BASE=json.loads((ROOT/'verification/UI05_Protected_Baseline_Hashes.json').read_text())
class UI05Contracts(unittest.TestCase):
 def test_01_six_screen_routes(self):
  for page,call in [('BOOKMARKS','UI05Bookmarks(s,vm,go,presentation)'),
                     ('PROFILE','UI05Profile(s,vm,go,presentation)'),
                     ('EDIT_PROFILE','UI05EditProfile(s,vm,go)'),
                     ('PLANS','UI05Billing()'),
                     ('NOTIFICATIONS','UI05Notifications(s,vm,presentation)'),
                     ('SETTINGS','UI05Settings(s,vm,go,presentation)')]:
   with self.subTest(page=page):self.assertIn(f'Page.{page} -> {call}',NATIVE)
 def test_02_protected_player_result_review_practice_unchanged(self):
  for page,call in [('PLAYER','PlayerScreen(s,vm,go)'),
                    ('RESULT','ResultScreen(s,vm,go,presentation)'),
                    ('REVIEW','UpgradedReviewScreen(s,vm)'),
                    ('PRACTICE','PracticeScreen(s,vm,go,presentation)')]:
   with self.subTest(page=page):self.assertIn(f'Page.{page} -> {call}',NATIVE)
 def test_03_original_business_files_identical(self):
  for file,sha in BASE.items():
   with self.subTest(file=file):self.assertEqual(hashlib.sha256((ROOT/file).read_bytes()).hexdigest(),sha)
 def test_04_billing_transaction_callbacks_unchanged(self):
  for cb in ('vm.buy(activity!!,productId,base,accountId)',
             'vm.restore()','vm.refresh()','vm.connect()'):
   self.assertIn(cb,NEW)
  self.assertIn('product?.subscriptionOfferDetails',NEW)
  self.assertIn('pricingPhaseList',NEW)
  for fake in ('₹129','₹999','₹1999'):
   self.assertNotIn(fake,NEW)
 def test_05_bookmark_gate_and_review_navigation(self):
  for code in ('s.payload.optBoolean("locked",false)','vm.openBookmark(item){go(it)}',
               'go(Page.PLANS)','BilingualLines(item,"stem")'):
   self.assertIn(code,NEW)
 def test_06_profile_edit_only_existing_api_fields(self):
  self.assertIn('vm.editProfile(name.trim(),locale)',NEW)
  self.assertIn('vm.chooseExam(exam)',NEW)
  self.assertIn('go(Page.ADDRESS_CHANGE)',NEW)
  for field in ('"date_of_birth" to', '"gender" to', '"photo" to'):
   self.assertNotIn(field,NEW)
 def test_07_notifications_and_settings_callbacks(self):
  for cb in ('vm.markNotification(n.long("id"))','vm.setTheme(id)',
             'vm.loadSessions()','vm.revokeSession(session.long("id"))',
             'vm.support(subject.trim(),detail.trim())','vm.loadSupport()',
             'vm.deletionRequest(deletionPassword,confirmDeletion){go(Page.WELCOME)}',
             'vm.logout{go(Page.LOGIN)}'):
   self.assertIn(cb,NEW)
 def test_08_sdui_slots_preserved(self):
  for slot in ('"profile_header"','"statistics"','"achievements"',
               '"filters"','"empty_state"','"bookmarked_questions"',
               '"categories"','"notification_cards"','"preferences"',
               '"help"','"about"'):
   self.assertIn(slot,NEW)
 def test_09_auth_and_previous_ui_route_mapping_unchanged(self):
  for route in ('Page.WELCOME -> Welcome(', 'Page.ADDRESS -> AddressCompletionScreen(',
                'Page.HOME -> SduiHomeHost(', 'Page.CENTER -> CenterScreen(',
                'Page.LEADERBOARD -> UI04Leaderboard(', 'Page.ANALYTICS -> UI04Analytics('):
   self.assertIn(route,NATIVE)
 def test_10_header_scoped_no_billing_core_changes(self):
  self.assertIn('if(isSharedMainPage(current)) SharedMainHeader(current)',NATIVE)
  self.assertIn('else if(isContextualDetailPage(current)) ContextualDetailHeader(current,::go)',NATIVE)
  self.assertIn('if(isUI05AccountPage(current)) UI05AccountHeader(current,::go)',NATIVE)
  self.assertIn('else if(isUI04PremiumPage(current)) UI04PremiumHeader(current,::go)',NATIVE)
  self.assertIn('if(BuildConfig.DEBUG && page==Page.SETTINGS)',NEW)
 def test_11_original_references_embedded(self):
  for number in (21,22,23,24,25):
   f=ROOT/f'verification/reference/screen{number}.png'
   with self.subTest(image=number):
    with Image.open(f) as im:
     self.assertTrue(im.width>=900 and im.height>=1600)
 def test_12_no_false_profile_or_billing_scores(self):
  for fake in ('"78%"','"72%"','"24"','"31 Dec 2027"','"₹199"'):
   self.assertNotIn(fake,NEW)
  self.assertIn('s.historyRows.isNotEmpty()',NEW)
  self.assertIn('state.entitlement.optBoolean("premium",false)',NEW)
if __name__=='__main__':unittest.main(verbosity=2)
