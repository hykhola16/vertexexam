# Part 05 — Exam-scoped Question Bank, Import, Review, Fifth Option

## Hard requirements implemented
1. `questions.owner_exam_id` identifies original owner, NOT a global pool. `question_exam_assignments` is the explicit exam membership boundary. No `Question::all()` in a test selector.
2. `question_exam_assignments.exam_id`, `exam_subject_id`, `exam_micro_concept_id` are protected by composite MySQL foreign keys. Each mapping pins `revision_id`, `approved_syllabus_version_id`, and `pattern_version_id` when approved.
3. Question content is versioned (`question_revisions`, `question_revision_options`). A rewrite creates a **new** revision. Shared exam approvals remain pinned to their previously approved revision.
4. `exam_question_pattern_versions` independently configures each exam advertisement/year: `fifth_option_mode`, `answer_choice_count`, correct/wrong/explicit-skip/blank marks, official source reference. Pattern publish supersedes prior pattern without changing prior scores/rules.
5. `fifth_option_mode=none` = answers A–D; `decline` = answers A–D + E explicitly not attempted; `answer` = answers A–E and E may be correct. `null` response ALWAYS means Blank, never E. Scoring domain enforces this distinction.
6. Question workflow: author creates DRAFT → submits IN_REVIEW → **different** reviewer approves/rejects. Approval checks current published syllabus, full concept mapping, explanation, option count and published pattern. Source/question versions cannot auto-share.
7. A question belongs to a second exam only after an explicit `share` request mapping target exam subject/concept/effective difficulty, then independent review. No auto-mix even for same-named Mathematics.
8. `ApprovedQuestionPool` restricts by exam, pinned syllabus version, pinned pattern version, status approved, optional exam subject, concept and difficulty. It returns only assignments explicitly approved for that exam/version. Parts 06–11 MUST use this selector.
9. Uploaded question media: via Part02 private `/api/v1/admin/media`; include its ID in `metadata.stem_media_asset_id`, `metadata.explanation_media_asset_id`, or `options[].media_asset_id` at question revision creation. Private media remains authenticated. HTML/Math rendering should be sanitized in Part07/14.
10. CSV/JSON/XLSX stage/validate then explicit commit. Whole import commit is one transaction (≤500 rows/2MB); it creates DRAFT questions only. Authoritative approval remains separate. Excel support uses `phpoffice/phpspreadsheet`; PHP extensions must be installed.

## Important intentional limits
- The Question Editor is an **API-connected responsive development admin UI**, not the entire production admin (Part12). HTML/CSS/JS and PHP endpoints exist; user must run Laravel and sign in with authorized role.
- There is **NO student question API exposing answers**. `StudentQuestionPresenter::forPlayer` removes answer key and explanation; it is a contract for secure Test/Practice Players in Parts 07 and 10.
- A fifth UI card will be added to native Compose Screen10/17 when implemented in Part14; the original 25 PNGs remain untouched.
- `question_reports` admin review is available, but student report submission is deferred until there is a verified student attempt in Part07/08.
- Source metadata supports PYQ year/shift; a richer dedup/AI-quality pipeline needs dedicated data and is not represented as a complete ML feature. Exact normalized-content duplicates are rejected within an exam and import batch; fuzzy near-duplicates are NOT fully implemented.
- Changing the marking pattern requires re-approval or specifically pinned historical testing; Part06 will choose a compatible pattern and syllabus when publishing a mock.
- Current import commit is synchronous and bounded to 500 rows; production bulk millions of questions need queued chunk imports with checkpoints in Part12.

## Example policies (EXAMPLES ONLY, confirm latest official notice per exam)
- Haryana CET Group C variant: `decline`, 4 answer options + E skip, blank -1, wrong 0, right +1 (if current official notice says so).
- Haryana Police 2026 variant: `decline`, 4 answer options + E skip, blank -0.970, wrong 0, right +0.970 (if applicable to selected specific notice).
- Five-real-answer exam: `answer`, 5 answer options, E may be correct.
Never seed these values into all Haryana exams: admin must verify the actual exam notification and publish the correct version.

## Cross-part contracts
- Part06/07: use ApprovedQuestionPool with pinned versions, never global lookup. The Test player must distinguish `{response_state: 'answered'|'explicit_skip'|'blank'}`; question-not-visited is an additional navigation telemetry state, not a scorer response.
- Part08: score from pinned policy version; published mock attempt history cannot change retroactively.
- Part09: wrong answer, intentional skip (E), and blank are separate evidence signals, per exam/context.
- Part10/11: allocate questions for same exam, same subject/concept, matching approved pattern; never auto-transfer mastery/recovery across exams.
- Part12: finalize content queue, full enterprise admin, XLSX async import and question dispute dashboards.
- Part14: Screen10 and Screen17 reflow for a fifth card while keeping blue/white premium card design and image zoom. System font scaling and foldables remain mandatory.
