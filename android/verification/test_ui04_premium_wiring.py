"""Source-only safety tests for seven UI04 screens; not a replacement for Gradle/device tests."""
from pathlib import Path
import hashlib, json, re, unittest

ROOT=Path(__file__).resolve().parents[1]
UI=ROOT/'app/src/main/java/in/vertexexam/app/ui'
NATIVE=(UI/'NativeScreens.kt').read_text(encoding='utf-8')
NEW=(UI/'UI04LearningPremium.kt').read_text(encoding='utf-8')
BASELINE=Path(__file__).with_name('UI04_Protected_Baseline_Hashes.json')

class UI04WiringSafety(unittest.TestCase):
 def test_01_premium_screen_routes_exactly_seven(self):
  pages=['LEADERBOARD','HISTORY','WEAKNESS','CONCEPT','RECOVERY','REVISION','ANALYTICS']
  for p in pages:
   with self.subTest(p=p):
    self.assertIn('Page.'+p+' -> UI04'+p.title().replace('_','')+'(',NATIVE)
    self.assertIn('Page.'+p,NEW)

 def test_02_player_review_result_and_practice_dispatch_unchanged(self):
  expected={
   'PLAYER':'PlayerScreen(s,vm,go)',
   'RESULT':'ResultScreen(s,vm,go,presentation)',
   'REVIEW':'UpgradedReviewScreen(s,vm)',
   'PRACTICE':'PracticeScreen(s,vm,go,presentation)',
  }
  for p,call in expected.items():
   with self.subTest(p=p):self.assertIn('Page.'+p+' -> '+call,NATIVE)

 def test_03_protected_source_files_hash_identical(self):
  old=json.loads(BASELINE.read_text())
  for rel,sha in old.items():
   with self.subTest(file=rel):
    self.assertEqual(hashlib.sha256((ROOT/rel).read_bytes()).hexdigest(),sha)

 def test_04_original_viewmodel_callbacks_preserved(self):
  for line in [
   'vm.load(Page.LEADERBOARD)','vm.loadMoreLeaderboard()',
   'vm.loadResults()','vm.load(Page.HISTORY)', 'vm.loadMoreHistory()',
   'vm.resume(SessionKind.MOCK,id){go(Page.PLAYER)}',
   'vm.openFinishedAttempt(id){go(Page.RESULT)}',
   'vm.selectConcept(id);go(Page.CONCEPT)',
   'go(if(locked)Page.PLANS else Page.PRACTICE)',
   'vm.load(Page.CONCEPT)',
   'vm.resume(SessionKind.RECOVERY,active.long("id")){go(Page.PLAYER)}',
   'vm.startRecovery(id,"recovery"){go(Page.PLAYER)}',
   'vm.startRecovery(id,c.string("mode").ifBlank{"revision"}){go(Page.PLAYER)}',
   'vm.load(Page.ANALYTICS)',
  ]:
   with self.subTest(callback=line):self.assertIn(line,NEW)

 def test_05_live_screen_schema_preserves_native_functional_sections(self):
  for name in ['UI04Leaderboard','UI04History','UI04Weakness','UI04Concept','UI04Recovery','UI04Revision','UI04Analytics']:
   start=NEW.index('internal fun '+name)
   nxt=NEW.find('/** Screen ',start+10)
   body=NEW[start:] if nxt<0 else NEW[start:nxt]
   with self.subTest(screen=name):self.assertIn('NativeFunctionalSections(presentation,s,listOf(',body)

 def test_06_read_only_metrics_not_reference_demo_hardcoded(self):
  for suspect in ['12,480','97.8%','24/100','+13%','89/100','78%','74/100','38%','72%']:
   with self.subTest(text=suspect):self.assertNotIn('"'+suspect+'"',NEW)
  self.assertIn('number04(data:JSONObject',NEW)
  self.assertIn('if(points.isEmpty())',NEW)
  self.assertIn('if(concepts.isEmpty() && active==null)',NEW)

 def test_07_approved_png_references_and_artwork(self):
  from PIL import Image
  for i in (13,14,15,16,18,19,20):
   file=ROOT/f'verification/reference/UI04_Approved_screen{i}.png'
   with self.subTest(name=file.name):
    with Image.open(file) as im:self.assertEqual(im.size,(941,1671 if i in (15,16) else 1670 if i==19 else 1672))
  for name in ('ui04_trophy.png','ui04_target.png','ui04_calendar.png'):
   file=ROOT/'app/src/main/res/drawable-nodpi'/name
   with Image.open(file) as im:im.verify()

 def test_08_primary_tabs_share_one_header_and_detail_headers_remain_scoped(self):
  self.assertIn('if(isSharedMainPage(current)) SharedMainHeader(current)',NATIVE)
  self.assertIn('else if(isContextualDetailPage(current)) ContextualDetailHeader(current,::go)',NATIVE)
  self.assertIn('else if(isUI04PremiumPage(current)) UI04PremiumHeader(current,::go)',NATIVE)
  self.assertIn('else UI02TopHeader(current,state.examName,::go)',NATIVE)
  self.assertIn('Page.PLAYER -> PlayerScreen(',NATIVE)

if __name__=='__main__':
 unittest.main(verbosity=2)
