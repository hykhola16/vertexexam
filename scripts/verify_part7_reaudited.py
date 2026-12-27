#!/usr/bin/env python3
from pathlib import Path
import hashlib,json,zipfile
ROOT=Path(__file__).resolve().parents[1]
B=ROOT/'backend'
checks=[]
def check(label,ok):
    if not ok:raise AssertionError(label)
    checks.append(label)
engine=(B/'app/Services/Attempts/AttemptEngine.php').read_text()
controller=(B/'app/Http/Controllers/Api/V1/TestAttemptController.php').read_text()
feature=(B/'tests/Feature/TestAttemptPart07Test.php').read_text()
model=(B/'app/Models/TestSubmissionReceipt.php').read_text()
presenter=(B/'app/Domain/Attempts/AttemptQuestionPresenter.php').read_text()
js=(ROOT/'web/assets/attempt-player-dev.js').read_text()
checks_src=[
    ('Atomic locked question read', 'ownedLocked($studentId,$attemptId)' in engine and 'markVisitedLocked($attempt,$position)' in engine),
    ('Deadline receipt transaction commit before throw', "if(isset($result['__error']))throw new DomainException" in engine),
    ('First visit deduplication', "['first_visit'=>true]" in engine and 'if(!$r)' in engine),
    ('Live resume schedule gate', '$this->canWork($existing);' in engine),
    ('Server-owned start and resume', 'lockForUpdate()' in engine and 'ATTEMPT_LIMIT_REACHED' in engine),
    ('Correct answer allowlist', 'AttemptQuestionPresenter::sanitize' in engine and "'correct_label'" not in presenter),
    ('Idempotency persisted', 'TestSaveRequest::create' in engine and 'IDEMPOTENCY_KEY_REUSED' in engine),
    ('Conflict includes owner-scoped state', "'current'=>$current" in controller and 'currentResponse' in engine),
    ('Submission stores evidence snapshot', "'responses_snapshot'=>$evidence['snapshot']" in engine),
    ('Immutable evidence model', 'SUBMISSION_RECEIPT_IMMUTABLE' in model),
    ('Receipt additive migration', (B/'database/migrations/2026_11_05_000017_harden_submission_evidence.php').is_file()),
    ('Five-option policy support', "'fifth_option_mode'" in engine),
    ('Verifiable evidence hash', 'AttemptEvidence::build($entries)' in engine),
    ('No-late join bounded admission', 'AttemptRules::liveJoinDeadline' in engine),
    ('One-time evidence proof unit test', (B/'tests/contract_attempts_deep_audit.php').is_file()),
    ('Feature test conflict', 'test_response_revision_conflict_returns_only_owner_server_state' in feature),
    ('Feature test expiry commit', 'test_question_request_after_expiry_commits_finalization_not_rollback' in feature),
    ('Feature test visit dedup', 'test_get_question_is_single_first_visit' in feature),
    ('Numeric route constraints', "Route::pattern('attempt'" in (B/'routes/api.php').read_text()),
    ('Monotonic UI timer', 'performance.now()' in js and 'remainingAtAnchor' in js),
    ('Secure UUID generation', 'crypto.getRandomValues' in js),
    ('UI conflict reconciliation', 'your change was NOT applied' in js),
    ('Final controls disabled', 'state.finished||state.expiredLocally' in js),
    ('Media URLs revoked on view change', 'URL.revokeObjectURL' in js),
    ('No frontend answer key leakage', "correct_label" not in js),
]
for a,b in checks_src:check(a,b)
manifest=json.loads((ROOT/'assets/reference-25-screens/SCREEN_ASSET_MANIFEST.json').read_text())
check('Screen manifest has 25',len(manifest['screens'])==25)
for i,entry in enumerate(manifest['screens'],1):
    p=ROOT/'assets/reference-screens'/f'screen{i:02d}.png'
    check(f'Screen {i:02d} original checksum',p.exists() and hashlib.sha256(p.read_bytes()).hexdigest()==entry['sha256'])
archive=ROOT/'assets/reference-25-screens/Vertex_Exam_25_Screens_PNG.zip'
check('Nested 25-screen ZIP intentionally excluded',not archive.exists())
check('Standalone 25-reference set complete',len(manifest['screens'])==25 and not manifest['archive_embedded'])
check('Native app versionName', 'versionName = "2.0.21"' in (ROOT/'android/app/build.gradle.kts').read_text())
check('Native app versionCode', 'versionCode = 43' in (ROOT/'android/app/build.gradle.kts').read_text())
print('PART07_DEEP_REAUDIT_STATIC_CHECKS='+str(len(checks)))
