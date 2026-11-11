# Part 10 — Five independent practice modes (implemented source)

## Baseline
Cumulative Parts 01–09 Deep-Audited Revised. Laravel 12/MySQL. Original 25 reference PNGs remain unchanged. Native Kotlin/Compose screen 17 is **not** delivered in Part 10 (planned Part 14).

## Five modes (independent, not conflated)
| Mode | Required input | Selection scope | Why the item is selected |
|---|---|---|---|
| `weakness` | fresh Part 09 analysis | sufficient-evidence high/moderate/critical weakness concepts | severity, confidence and priority |
| `coverage_gap` | fresh Part 09 analysis | concepts with insufficient independent assessment evidence | lack of coverage, never 'proven weak' |
| `subject` | frozen-syllabus `subject_id` | that subject and its concepts, any profile status | user-chosen subject |
| `topic` | `subject_id` plus topic or concept | exactly that published topic/concept subtree | user-chosen topic |
| `smart_mixed` | fresh Part 09 analysis | weakness + under-assessed/strong revision | default 65/35 = 13/7 for 20 questions |

Only smart mixed may reallocate between the two internal selection lanes when shortage occurs. Other modes return a shortage instead of silently importing another category. Internal lane names are **not** persisted as reasons for `coverage_gap`, `subject` or `topic`: recorded reason preserves the selected mode.

## Safety, fairness, evidence
- Every candidate comes through `ApprovedQuestionPool` scoped to exam, approved syllabus version and published question pattern. Haryana Police and CET Group D cannot silently share question pools or difficulty.
- Exam-subject IDs and micro-concept IDs must exist in the same immutable syllabus snapshot. Admin-approved target exam mappings are required. The selected `exam_id`, pattern, revision and question content/media are frozen into a session.
- Distinct option policy: standard A–D; Haryana A–D + E explicit declined attempt; genuine five-answer A–E. Blank and not-visited remain distinct. Selected display label maps to frozen canonical label.
- `PracticeQuestionExposure` and prior mocks enforce freshness; deterministic exam/concept 20% default reserve for Part 11 unseen verification. Session question list is immutable after start; server deadline, idempotent save receipts and revision conflict recovery apply.
- Question correctness and explanations are server-side until submission. Feedback after submit only. Repeated practice evidence is exported separately and **not merged automatically into Part 08 official mock results or Part 09 mastery confidence**. Part 11 independent recovery will validate improvement.
- If a weakness report is stale or absent, the weakness/coverage/mixed modes return refresh_required; manual subject/topic practice remains possible. Debounced queue refresh is attempted. Incomplete/low-stock mode fails with explicit shortage information.
- Heuristic adaptive difficulty considers published per-exam difficulty mix for unknown concepts and weakness severity for known profiles; it is not a validated ML model.

## Server modules
`app/Domain/Practice/PracticePolicy.php` and `PracticeSyllabus.php`; `app/Services/Practice/PracticeSelector.php`, `PracticeSessionService.php`, `PracticeRulesManager.php`; `app/Http/Controllers/Api/V1/PracticeController.php` and `Admin/PracticeManagementController.php`; 8 new Part10 tables via `2026_11_05_000021_create_adaptive_practice.php`; rules seeder; scheduler command.

## UI source
`web/practice-center-dev.html`, `web/practice-admin.html`, `web/assets/practice*.js`, `web/assets/practice.css`. Responsive and API-connected; not the final native Kotlin app. Browser tests use **mocked** API replies and cannot prove integration.

## Known gaps / release gates
No Composer vendor packages/MySQL runtime available for integrated execution here. Migration FK compatibility, real race tests, authenticated upload/media flows, queue/scheduler processing, full device UI parity, accessibility zoom and production load have to be verified on staging. Source checks and static scans are not a production certification.
