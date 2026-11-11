# Part 08 API Contracts — Result & Analytics

## Source of truth

Result Engine uses only `(test_submission_receipts.responses_snapshot + answers_sha256 + snapshot_schema_version)` and `MockTestVersion` frozen `question_snapshot`, `pattern_snapshot`, `paper_sha256`, `publication_sha256`. `AttemptEvidence::verify` and `FrozenPaperVerifier::verify` must pass. Live response rows are not rescored as mutable input.

Marking is represented in integer **millimarks** (1 point = 1000 millimarks). Decimal fields are displayed with 3 decimal places. `not_visited` is classified distinctly and receives `blank_marks` **once**. `E` in `decline` mode = `explicit_skip_marks`; `E` in `answer` mode may be correct or wrong.

## Student APIs (auth:sanctum + student ability + account.active)

- `GET /api/v1/attempts/{attempt}/result` — owner-scoped, result release check; response `data.summary` and `data.breakdown` (subjects, topics, concepts, difficulty).
- `GET /api/v1/attempts/{attempt}/review` — owner-scoped, separate answer-review release check; correct answers, explanations and original shuffled labels.
- `GET /api/v1/attempts/{attempt}/review/{position}` — single-question review.
- `GET /api/v1/attempts/{attempt}/review/{position}/media/{media}` — frozen private image after review release, verifies SHA-256 on read.
- `POST /api/v1/attempts/{attempt}/result-disputes` — `{position:int,reason:string(15..3000)}`; one dispute per student/question/attempt.
- `GET /api/v1/student/results?exam_id=&per_page=` — owner-only paginated computed results. Held results return a pending status without score.
- `GET /api/v1/student/analytics/progress?exam_id=&limit=` — released scores only, never invented mastery.
- `GET /api/v1/student/analytics/{subjects|topics|concepts|difficulty}?exam_id=&sample_limit=` — exam-isolated observed evidence, NOT calibrated mastery.
- `GET /api/v1/exams/{exam:slug}/mocks/{mock}/leaderboard` — live participant only; requires release policy + fresh published snapshot. No answer key.

Response when held: HTTP 423 `RESULT_NOT_RELEASED` (not HTTP 200 or answer leakage).

## Admin APIs

- `GET /api/v1/admin/results` `results.read`
- `GET /api/v1/admin/results/{result}` `results.read`
- `GET /api/v1/admin/results/{result}/audit` `results.read`
- `POST /api/v1/admin/results/{result}/recalculate` `results.correct`: `expected_revision`, `reason` length >=15, `corrections` positional map: e.g. `{ "2":"B" }`. Appends immutable new revision; original evidence unchanged.
- `GET /api/v1/admin/result-releases/{version}` `results.read`
- `PUT /api/v1/admin/result-releases/{version}` `results.release`: optimistic `expected_revision` (when policy exists), result/review/leaderboard UTC release fields, `leaderboard_enabled`.
- `POST /api/v1/admin/leaderboards/{version}/publish` `results.release`: live only, server End Time reached; snapshot preserved, no live-score changes.
- `GET /api/v1/admin/result-disputes` `results.read`; `PATCH /api/v1/admin/result-disputes/{dispute}` `results.correct`.

## Score contract

```
score = Σ (correct? correct_marks : wrong? wrong_marks : E-skip? explicit_skip_marks : blank_marks)
```

`accuracy_pct = correct / (correct + wrong) × 100` when answered > 0, otherwise 0 with sample_count=0.
`not_visited` and `visited_blank` remain separate; both receive blank scoring exactly once. Exam context, paper version and original option shuffle must match before scoring.

## Live rankings

Only final submitted attempts from ONE mock version, best score per student, competition rank ties by score (1,1,3). Elapsed seconds used only for deterministic ordering inside ties. Student names/phones are NOT returned; anonymous aliases are shown. Correction/new calculation requires leaderboard re-publication.

## Pending instrumentation

Historical Part 07 visit/save events cannot reliably reconstruct active-time intervals. `time_confidence=unavailable`; do not calculate fake per-question timings. Phase 09 should treat missing timing as missing evidence, not an arbitrary value.
