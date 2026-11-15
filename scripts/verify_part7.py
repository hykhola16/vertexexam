#!/usr/bin/env python3
"""Portable static/source gates. NOT a substitute for MySQL/PHPUnit runtime."""
from pathlib import Path
import zipfile, json, re
r=Path(__file__).resolve().parents[1]; b=r/'backend'
checks=[]
def need(cond,why):
    assert cond,why
    checks.append(why)
def contains(path,needle):
    t=(r/path).read_text()
    need(needle in t,f'{path}:{needle}')
for p in ['backend/app/Services/Attempts/AttemptEngine.php','backend/app/Models/TestAttempt.php',
          'backend/app/Models/TestResponse.php','backend/app/Models/TestAttemptQuestion.php',
          'backend/app/Domain/Attempts/AttemptRules.php','backend/app/Domain/Attempts/AttemptQuestionPresenter.php',
          'backend/app/Http/Controllers/Api/V1/TestAttemptController.php',
          'backend/app/Http/Controllers/Api/V1/Admin/TestAttemptMonitorController.php',
          'backend/database/migrations/2026_11_05_000016_create_test_attempt_engine.php',
          'backend/tests/Feature/TestAttemptPart07Test.php',
          'web/attempt-player-dev.html','web/assets/attempt-player-dev.js']:
    need((r/p).is_file(),f'{p}: exists')
for s in ['test_attempts','test_attempt_questions','test_responses','test_save_requests',
          'test_submission_receipts','test_attempt_events']:
    contains('backend/database/migrations/2026_11_05_000016_create_test_attempt_engine.php',"Schema::create('"+s+"'")
for needle in ["'fk_attempt_ver_mock_exam'","'fk_aq_attempt_ver_exam'","'fk_aq_paper_ver_exam'",
               "'fk_response_attempt_position'","'uq_attempt_idempotency'"]:
    contains('backend/database/migrations/2026_11_05_000016_create_test_attempt_engine.php',needle)
for s in ['start(User $student','finalizeExpired','lockForUpdate','QuestionPresenter',
          'IDEMPOTENCY_KEY_REUSED','STALE_RESPONSE_REVISION','EXAM_NOT_SELECTED_BY_STUDENT',
          'FreePremiumPolicy::class','LIVE_JOIN_WINDOW_CLOSED',
          'FROZEN_MEDIA_HASH_MISMATCH','test_submission_receipts']:
    # Some names are class and table names in other files; test only expected wiring strings.
    if s=='QuestionPresenter':s='AttemptQuestionPresenter'
    if s=='test_submission_receipts':
        contains('backend/database/migrations/2026_11_05_000016_create_test_attempt_engine.php',s)
    else:contains('backend/app/Services/Attempts/AttemptEngine.php',s)
for s in ['auth:sanctum','abilities:student','account.active','attempts/{attempt}/submit',
          'attempts/{attempt}/heartbeat','attempts/{attempt}/responses/{position}',
          'attempts/{attempt}/questions/{position}/media/{media}',
          'permission:tests.read']:
    contains('backend/routes/api.php',s)
contains('backend/routes/console.php','attempts:finalize-expired')
contains('backend/app/Domain/Attempts/AttemptQuestionPresenter.php',"'role'=>'decline_to_attempt'")
contains('backend/app/Domain/Attempts/AttemptQuestionPresenter.php','FROZEN_OPTION_MAPPING_BROKEN')
contains('backend/app/Domain/Attempts/AttemptRules.php','explicit_skip')
contains('backend/app/Domain/Attempts/AttemptRules.php','blank')
contains('backend/tests/Feature/TestAttemptPart07Test.php','test_live_schedule_blocks_early_join')
contains('web/assets/attempt-player-dev.js','idempotency_key')
manifest=r/'assets/references/approved_screens_manifest.json'
# Asset folder paths of earlier parts are preserved; check actual image bytes rather than guessing layout.
pngs=list(r.rglob('screen??.png'))
need(len(pngs)>=25,f'at least 25 separately addressable PNG reference images, found {len(pngs)}')
for img in pngs:need(img.read_bytes()[:8]==b'\x89PNG\r\n\x1a\n',f'{img.name} PNG signature')
zips=list(r.rglob('Vertex_Exam_25_Screens_PNG.zip'))
need(not zips,'redundant 25-screen ZIP removed from source')
import hashlib
refs=json.loads((r/'assets/reference-25-screens/SCREEN_ASSET_MANIFEST.json').read_text())['screens']
for rec in refs:
    need(hashlib.sha256((r/rec['file_path']).read_bytes()).hexdigest()==rec['sha256'],rec['file_path']+' checksum')
print('PART_07_STATIC_SOURCE_CHECKS='+str(len(checks)))
