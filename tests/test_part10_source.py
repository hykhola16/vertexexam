"""Portable source/asset contract checks; not a substitute for MySQL integration."""
from pathlib import Path
import unittest, re
ROOT=Path(__file__).resolve().parents[1]
def read(p):return (ROOT/p).read_text(encoding='utf-8')
class PracticePart10Source(unittest.TestCase):
 def test_modes_all_five(self):
  s=read('backend/app/Domain/Practice/PracticePolicy.php')
  for m in ['weakness','coverage_gap','subject','topic','smart_mixed']:self.assertIn("'"+m+"'",s)
 def test_coverage_independent(self):
  s=read('backend/app/Services/Practice/PracticeSelector.php')
  self.assertIn("if($mode==='weakness')$groups['coverage_revision']=[];",s)
  self.assertIn("if($mode==='coverage_gap')$groups['weakness']=[];",s)
  self.assertIn("'coverage_gap'=>'coverage_gap','subject'=>'subject','topic'=>'topic'",s)
 def test_mixed_only_fallback(self):
  s=read('backend/app/Services/Practice/PracticeSelector.php')
  self.assertIn("if($mode==='smart_mixed')",s)
  self.assertIn('PRACTICE_NO_ELIGIBLE_CONCEPTS',s)
 def test_pool_is_exam_specific(self):
  s=read('backend/app/Services/Practice/PracticeSelector.php')
  self.assertIn('$this->approved->query($exam,(int)$syllabus->id,(int)$pattern->id)',s)
  self.assertIn('exam_micro_concept_id',s)
  self.assertIn('PRACTICE_APPROVAL_CHANGED_DURING_SELECTION',read('backend/app/Services/Practice/PracticeSessionService.php'))
 def test_recovery_holdout_and_exposures(self):
  self.assertIn('PracticePolicy::holdout',read('backend/app/Services/Practice/PracticeSelector.php'))
  self.assertIn('practice_question_exposures',read('backend/app/Services/Practice/PracticeSelector.php'))
 def test_weakness_freshness(self):
  s=read('backend/app/Services/Practice/PracticeSessionService.php')
  self.assertIn('PRACTICE_WEAKNESS_REFRESH_REQUIRED',s)
  self.assertIn('weakness_run_id',s)
 def test_immutable_answers_hash(self):
  s=read('backend/app/Services/Practice/PracticeSessionService.php')
  for word in ['answers_sha256','paper_sha256','PracticeSubmissionReceipt','PRACTICE_FROZEN_PAPER_TAMPERED']:self.assertIn(word,s)
 def test_explicit_skip_and_fifth(self):
  s=read('backend/app/Domain/Practice/PracticePolicy.php')
  self.assertIn("$mode==='decline'&&$label==='E'",s)
  self.assertIn('explicit_skip',s)
 def test_owner_secured(self):
  s=read('backend/app/Services/Practice/PracticeSessionService.php')
  self.assertIn("->where('user_id',$user)",s)
  self.assertIn('lockForUpdate()',s)
 def test_api_auth_and_permissions(self):
  s=read('backend/routes/api.php')
  self.assertIn('PracticeController::class',s)
  self.assertIn('PracticeManagementController::class',s)
  self.assertIn('permission:learning.manage',s)
 def test_practice_is_not_official_mock(self):
  s=read('backend/app/Http/Controllers/Api/V1/Admin/PracticeManagementController.php')
  self.assertIn('Practice evidence exports are distinct',s)
 def test_feedback_after_submit(self):
  s=read('backend/app/Services/Practice/PracticeSessionService.php')
  self.assertIn('PRACTICE_FEEDBACK_NOT_RELEASED',s)
 def test_browser_interfaces(self):
  for name in ['practice-center-dev.html','practice-admin.html','assets/practice.css','assets/practice-center.js','assets/practice-admin.js']:
   self.assertTrue((ROOT/'web'/name).is_file(),name)
 def test_png_25(self):
  png=list((ROOT/'assets/reference-screens').glob('*.png'))
  self.assertEqual(len(png),25)
  self.assertTrue(all(x.stat().st_size>10240 for x in png))
 def test_no_video_library(self):
  self.assertNotIn('video-library',read('backend/routes/api.php'))
 def test_separate_practice_progress(self):
  s=read('backend/routes/api.php');self.assertIn('practice/progress',s)
 def test_admin_and_user_endpoints(self):
  s=read('backend/routes/api.php')
  for x in ['practice/modes','practice/sessions','practice/overview','practice/rules','practice/expire']:
   self.assertIn(x,s)
 def test_portable_contract_exists(self):
  self.assertTrue((ROOT/'backend/tests/contract_practice.php').exists())
 def test_mysql_feature_test_exists(self):
  self.assertTrue((ROOT/'backend/tests/Feature/PracticePart10Test.php').exists())
 def test_original_01_09_present(self):
  for x in ['docs/PART_09_DEEP_REAUDIT_RUNBOOK.md','backend/app/Services/Weakness/WeaknessAnalysisService.php']:
   self.assertTrue((ROOT/x).is_file(),x)
if __name__=='__main__':unittest.main()
