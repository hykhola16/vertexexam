"""Part 15 central-closeout structural contracts: not a substitute for MySQL integration tests."""
from pathlib import Path
import unittest, subprocess
R=Path(__file__).resolve().parents[1]
def src(p): return (R/p).read_text()
class Part15Closeout(unittest.TestCase):
    def test_all_creates_use_shared_registry(self):
        registry=src('backend/app/Services/Questions/CentralQuestionRegistry.php')
        manager=src('backend/app/Services/Questions/QuestionManager.php')
        old_import=src('backend/app/Services/Questions/QuestionImportManager.php')
        central=src('backend/app/Services/Questions/CentralQuestionImportService.php')
        self.assertIn('central_question_identities',registry)
        self.assertIn('insertOrIgnore',registry)
        self.assertIn('lockForUpdate()',registry)
        self.assertIn('IDENTITY_BACKFILL_REQUIRED',registry)
        self.assertIn('EXISTING_CANONICAL_DUPLICATES_REVIEW_REQUIRED',registry)
        for token in ["$this->identities->claim($content)","$this->identities->attachNew($content",'canonical_reused']:
            self.assertIn(token,manager)
        self.assertIn('claim($content,(int)$question->id)',manager)
        self.assertIn('claim(CentralQuestionRegistry::revisionContent($revision)',manager)
        self.assertIn('$this->manager->create($exam,$record->payload,$actor)',old_import)
        self.assertIn('$this->identities->claim($content)',central)
    def test_legacy_backfill_never_silent_merge(self):
        b=src('backend/app/Console/Commands/BackfillCentralQuestionIdentities.php')
        for k in ['questions:identity-backfill','--commit','--report',
                  'MULTIPLE_CANONICAL_QUESTIONS','STORED_HASH_MISMATCH','LEDGER_CANONICAL_ID_CONFLICT']:
            self.assertIn(k,b)
        self.assertIn("whereNull('identity_sha256')",b)
    def test_queue_atomicity(self):
        central=src('backend/app/Services/Questions/CentralQuestionImportService.php')
        self.assertIn("where('status','ready')",central)
        self.assertIn("$row->status='processed';$row->outcome=$outcome",central)
        self.assertIn('lockForUpdate()->firstOrFail()',central)
        self.assertIn("if($row->status!=='ready')return;",central)
        job=src('backend/app/Jobs/ProcessCentralQuestionImport.php')
        self.assertIn("->whereIn('status',['staged','queued','processing'])",job)
    def test_row_and_image_safety(self):
        central=src('backend/app/Services/Questions/CentralQuestionImportService.php')
        self.assertIn('DUPLICATE_IN_THIS_UPLOAD',central)
        self.assertIn('Nested transaction/savepoint',central)
        reader=src('backend/app/Services/Questions/ImportFileReader.php')
        self.assertIn('XLSX_EMBEDDED_IMAGES_UNSUPPORTED_USE_MEDIA_ASSET_IDS',reader)
        tax=src('backend/app/Services/Questions/CentralTaxonomyResolver.php')
        self.assertIn('TAXONOMY_GENERATED_CODE_COLLISION_REVIEW',tax)
    def test_row_target_policy_portable_runtime(self):
        result=subprocess.run(['php','tests/portable_part15_row_targets.php'],cwd=R,capture_output=True,text=True)
        self.assertEqual(0,result.returncode,result.stdout+result.stderr)
        self.assertIn('8 checks passed',result.stdout)
    def test_php_files_parse(self):
        for f in ['backend/app/Services/Questions/CentralQuestionRegistry.php',
                  'backend/app/Services/Questions/QuestionManager.php',
                  'backend/app/Services/Questions/CentralQuestionImportService.php',
                  'backend/app/Console/Commands/BackfillCentralQuestionIdentities.php']:
            result=subprocess.run(['php','-l',str(R/f)],capture_output=True,text=True)
            self.assertEqual(result.returncode,0,result.stderr)
if __name__=='__main__':unittest.main()
