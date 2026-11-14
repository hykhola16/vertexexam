"""Safety regression: bounded preview/commit jobs and UI report unverified status.
Portable source contract; MySQL concurrency and queue load remain staging gates.
"""
from pathlib import Path
import subprocess,unittest
ROOT=Path(__file__).resolve().parents[1]
def read(path):return (ROOT/path).read_text()
class QueuedCentralImportContracts(unittest.TestCase):
 def test_5000_prepared_in_bounded_async_jobs(self):
  src=read('backend/app/Services/Questions/CentralQuestionImportService.php')
  for marker in ('CENTRAL_MAX_ROWS','stageQueued(',"'status'=>'pending'", "'status'=>'preparing'", 'prepareStagingChunk(',"->limit(60)",'StageCentralQuestionImport::dispatch','LARGE_IMPORT_NEEDS_ASYNC_QUEUE_WORKER'):
   self.assertIn(marker,src,marker)
  job=read('backend/app/Jobs/StageCentralQuestionImport.php')
  self.assertIn('ShouldQueue',job)
  self.assertIn('status',job)
 def test_5000_commit_is_chunked_and_idempotent(self):
  src=read('backend/app/Services/Questions/CentralQuestionImportService.php')
  for marker in ("$chunked=$batch->total_rows>500",'$rows->limit(60)',"if($row->status!=='ready')return",'ProcessCentralQuestionImport::dispatch',"'status'=>'invalid'"):
   self.assertIn(marker,src,marker)
 def test_difficulty_contract_is_informational_and_never_blocks(self):
  src=read('backend/app/Services/Questions/CentralQuestionImportService.php')
  self.assertNotIn('requireProductionReady(',src)
  src=read('backend/app/Services/Questions/CentralImportDifficultyPolicy.php')
  self.assertIn("'category_distributions'=>$distributions",src)
  self.assertNotIn('throw new DomainException(',src)
  r=subprocess.run(['php','tests/portable_category_mix.php'],cwd=ROOT,text=True,capture_output=True)
  self.assertEqual(r.returncode,0,r.stdout+r.stderr)
 def test_preview_poll_and_resume_auth(self):
  controller=read('backend/app/Http/Controllers/Api/V1/Admin/CentralQuestionImportController.php')
  routes=read('backend/routes/api.php')
  ui=read('web/assets/question-bank.js')
  for marker in ("'status'=>'sometimes|in:pending",'resumeStaging(','batchForUser('):self.assertIn(marker,controller)
  self.assertIn("/resume-stage'",routes)
  for marker in ("['preparing','queued','processing']",'Retry Pending Preview Rows',"summary.counts.pending"):
   self.assertIn(marker,ui)
if __name__=='__main__':unittest.main()
