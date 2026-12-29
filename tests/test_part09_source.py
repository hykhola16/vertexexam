"""Part 09 structural integration regression; complements portable PHP domain and real-DB CI."""
from pathlib import Path
import hashlib, unittest
ROOT=Path(__file__).resolve().parents[1]
def src(path): return (ROOT/path).read_text(encoding='utf-8')
class Part09SourceRegression(unittest.TestCase):
  def test_migration_tables_and_indexes(self):
    text=src('backend/database/migrations/2026_11_05_000020_create_weakness_detection_v2.php')
    for term in ('weakness_engine_versions','weakness_analysis_runs','student_exam_weakness_profiles',
                 'weakness_concept_scores','weakness_evidence_items','uq_weakness_idempotent_run',
                 'fk_current_weakness_run','source_sha256','report_sha256','result_item_id'):
      with self.subTest(term=term):self.assertIn(term,text)
  def test_isolation_to_user_exam_and_published_syllabus(self):
    s=src('backend/app/Services/Weakness/WeaknessAnalysisService.php')
    for x in ("where('user_id',$userId)","where('exam_id',$exam->id)",
              'PUBLISHED_SYLLABUS_TAMPERED','WEAKNESS_RESULT_SCOPE_MISMATCH','WEAKNESS_CONCEPT_OUTSIDE_FROZEN_SYLLABUS'):
      with self.subTest(x=x):self.assertIn(x,s)
    self.assertIn("whereIn('syllabus_version_id',$compatible)",s)
    self.assertIn('allowedSyllabusVersions',s)
  def test_result_hash_and_frozen_content(self):
    s=src('backend/app/Services/Weakness/WeaknessAnalysisService.php')
    for x in ('verifyResult','currentRevision','source_sha256','report_sha256',
              'report_json','WEAKNESS_REPORT_INTEGRITY_FAILED','flattenSyllabus'):
      with self.subTest(x=x):self.assertIn(x,s)
    self.assertNotIn('ExamMicroConcept::where',s)
  def test_correction_hold_and_reconciliation(self):
    s=src('backend/app/Services/Weakness/WeaknessAnalysisService.php')
    for x in ('WEAKNESS_CORRECTION_IN_PROGRESS','WEAKNESS_CORRECTION_NOT_RECONCILED','paper_correction_revision',
              'WEAKNESS_SOURCE_CHANGED_DURING_COMPUTE'):
      with self.subTest(x=x):self.assertIn(x,s)
  def test_e_and_blank_are_not_equated_with_incorrect(self):
    s=src('backend/app/Domain/Weakness/WeaknessEstimator.php')
    self.assertIn("$class==='explicit_skip'",s)
    self.assertIn("$class==='visited_blank'",s)
    self.assertIn("$class==='not_visited'",s)
    self.assertIn("$o['classification']==='correct'",s)
    self.assertIn('insufficient',s)
  def test_repeated_question_dedupe_and_confidence(self):
    s=src('backend/app/Domain/Weakness/WeaknessEstimator.php')
    for x in ('question_sha256','repeated_questions','minimum_distinct_tests','minimum_independent_questions',
              'confidence_half_sample','half_life_days'):
      with self.subTest(x=x):self.assertIn(x,s)
  def test_no_fake_speed_and_prerequisite_is_only_a_candidate(self):
    s=src('backend/app/Domain/Weakness/WeaknessEstimator.php')
    self.assertIn('unavailable_without_verified_active_time',s)
    self.assertIn('published_prerequisite_edge_not_proven_causation',s)
    self.assertIn('PrerequisiteGraph::assertAcyclic',s)
  def test_student_owner_routes_and_admin_rbac(self):
    t=src('backend/routes/api.php')
    self.assertIn('exams/{exam:slug}/weakness/practice-input',t)
    self.assertIn("permission:learning.manage",t)
    self.assertIn("permission:learning.read",t)
    c=src('backend/app/Http/Controllers/Api/V1/StudentWeaknessController.php')
    self.assertIn('$r->user()->id',c)
    self.assertNotIn("query('user_id'",c)
  def test_historical_run_and_versioned_rule_immutable(self):
    a=src('backend/app/Models/WeaknessAnalysisRun.php')
    b=src('backend/app/Models/WeaknessEngineVersion.php')
    self.assertIn('IMMUTABLE_COMPLETED_WEAKNESS_RUN',a)
    self.assertIn('IMMUTABLE_PUBLISHED_WEAKNESS_RULES',b)
    self.assertIn('WEAKNESS_RULE_HISTORY_IMMUTABLE',b)
  def test_result_event_and_recovery_scan(self):
    s=src('backend/app/Services/Results/ResultEngine.php')
    self.assertIn('DB::afterCommit',s)
    self.assertIn('RecomputeStudentWeakness',s)
    c=src('backend/routes/console.php')
    self.assertIn('weakness:recompute',c)
    self.assertIn('weakness:recovery-scan',c)
  def test_student_part10_contract(self):
    s=src('backend/app/Http/Controllers/Api/V1/StudentWeaknessController.php')
    for t in ('weakness_run_id','source_sha256','targeted_question_budget','coverage_revision_budget',
              'approved exam-specific pools','priority_bps'):
      self.assertIn(t,s)
  def test_versioning_seeders(self):
    self.assertIn('WeaknessEngineSeeder::class',src('backend/database/seeders/DatabaseSeeder.php'))
    self.assertIn('learning.read',src('backend/database/seeders/RolePermissionSeeder.php'))
    self.assertIn('learning.manage',src('backend/database/seeders/RolePermissionSeeder.php'))
  def test_recompute_works_only_with_released_results(self):
    s=src('backend/app/Services/Weakness/WeaknessAnalysisService.php')
    self.assertIn("visible($attempt,'result')",s)
    self.assertIn('WEAKNESS_RESULT_REVISION_MISSING',s)
  def test_web_admin_real_api_and_memory_only_token(self):
    s=src('web/assets/weakness-admin.js')
    self.assertIn('api/v1/',s)
    self.assertIn('textContent',s)
    self.assertNotIn('localStorage',s)
    self.assertIn("https:",s)
    self.assertTrue((ROOT/'web/weakness-admin.html').exists())
  def test_all_25_original_pngs(self):
    imgs=sorted((ROOT/'assets/reference-screens').glob('screen[0-9][0-9].png'))
    self.assertEqual(len(imgs),25)
    for img in imgs:
      self.assertTrue(img.read_bytes().startswith(bytes.fromhex('89504e470d0a1a0a')))
      self.assertGreater(img.stat().st_size,4000)
  def test_android_release_configuration_untouched(self):
    m=src('manifests/release_contract.json')
    self.assertIn('in.vertexexam.app',m)
    self.assertIn('2.0.22',m)
  def test_no_unsafe_cross_exam_global_mastery(self):
    s=src('backend/app/Domain/Weakness/WeaknessEstimator.php')
    self.assertIn('CROSS_EXAM_CONCEPT_EVIDENCE',s)
    self.assertIn('CROSS_SYLLABUS_PREREQUISITE',s)
  def test_portable_php_contract_present(self):
    p=ROOT/'backend/tools/verify_weakness_v2.php'
    self.assertIn('Weakness V2 portable domain assertions',p.read_text(encoding='utf-8'))
  def test_deep_reaudit_evidence_and_release_window(self):
    service=src('backend/app/Services/Weakness/WeaknessAnalysisService.php')
    estimator=src('backend/app/Domain/Weakness/WeaknessEstimator.php')
    window=src('backend/app/Domain/Weakness/ReleasedResultWindow.php')
    self.assertIn('ReleasedResultWindow::select',service)
    self.assertIn('MAX_SCANNED_RESULTS',service)
    self.assertIn('MAX_RESULTS',service)
    self.assertIn('candidate_scan_limit',service)
    self.assertIn('AnalysisClock::endOfUtcDay',service)
    self.assertIn('WEAKNESS_NONDETERMINISTIC_RECOMPUTE',service)
    self.assertIn('DUPLICATE_OR_INVALID_EVIDENCE_ORIGIN',estimator)
    self.assertIn('INVALID_PREREQUISITE_EDGE',estimator)
    self.assertIn('WEAKNESS_IMPOSSIBLE_SAMPLE_RULE',estimator)
    self.assertIn('if(!$eligible($result))continue;',window)
    self.assertIn('if(count($results)>=$limit)',window)
  def test_weakness_queue_retry_policy_and_eager_loading(self):
    job=src('backend/app/Jobs/RecomputeStudentWeakness.php')
    service=src('backend/app/Services/Weakness/WeaknessAnalysisService.php')
    self.assertIn('public int $tries=20',job)
    self.assertIn('retryUntil()',job)
    self.assertIn("with(['currentRevision','attempt'])",service)
    self.assertIn('latestCorrections',service)
  def test_read_only_history_and_schema_doc(self):
    self.assertIn('history',src('backend/app/Http/Controllers/Api/V1/StudentWeaknessController.php'))
    self.assertIn('WEAKNESS_RUN_HISTORY_IMMUTABLE',src('backend/app/Models/WeaknessAnalysisRun.php'))
if __name__=='__main__':unittest.main()
