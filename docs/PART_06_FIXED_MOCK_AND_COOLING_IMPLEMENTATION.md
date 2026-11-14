# VertexExam Phase 6 — Mock Builder, PYQ/Expert Fixed Papers, and Question Cooling

## Development source

This consolidated Parts 1–6 source builds on the **repaired Parts 1–5 baseline**. No GitHub changes were made during this work. All edits are packaged locally.

## Mock creation and paper order

- Mock types supported: Full, Subject, Topic, Expert, PYQ, Live.
- Admin can choose **Fixed** (one frozen editorial order for everyone) or **Shuffle** (one independently persisted random question order per student attempt) on Mock, Live, PYQ/Expert.
- The published paper remains immutable; student attempts persist their own attempt-position to frozen-question mapping. Scoring, corrections and result verification translate answer-key overrides from frozen positions into each student's positions.
- Answer **option shuffle** is a separate setting and preserves option-label mapping.
- Full/Subject/Live Mock UI has an Easy/Medium/Hard per-subject allocation grid; exact quota rows are validated server-side. Full Mock uses the published syllabus weightage. Topic Mock can target multiple Micro Concepts of one Subject; a Category filter requires a chosen Micro Concept rather than silently selecting the whole Subject.
- Live scheduling UI accepts Indian Standard Time (IST) and converts to ISO timestamps with a +05:30 offset. Server-side window and duration rules remain authoritative.

## Question Cooling

- Default: exclude canonical Questions used in the **previous 100 published/superseded Mock paper versions**, plus papers within the last **30 days**; both limits are configurable (0–100 mocks, 0–365 days).
- The exclusion is exam scoped, based on canonical `question_id`, and enforced on both manually selected and automatically selected Question Pool candidates.
- PYQ/Expert fixed editorial papers are excluded from cooling and do not contribute to the automatic-paper cooling pool. This preserves original published-paper integrity.
- When available eligible Questions cannot meet allocation quotas, publication fails with a detailed shortage; no silent reuse/fallback.
- Publication uses exam-scoped DB lock to serialize mock selection and cooldown checks. For production, verify this with two concurrent publish requests in staging.

## Separate PYQ / Expert 100-Question workspace

1. Create a `PYQ` or `Expert` Mock in Admin → Mock Builder.
2. Open **PYQ / Expert Upload** and upload a 100-row-or-smaller CSV/JSON/XLSX. Source may start with fewer than 100, remaining slots are filled with **Write / Add Question** or **Pick from Central Bank**.
3. Preview all Questions and Options/Answer/Explanation. Edit & Recheck uploaded rows, remove items from this draft (not from Central Bank), and reorder by Move Up/Move Down. Exactly 100 distinct canonical Questions required.
4. **Import/Link 100 into Central Bank**: canonical import adds truly new Questions and shares existing canonical Questions in the explicit target Exam; conflicting answer keys/explanations/mappings and duplicates are blocked (never overwrite existing Questions).
5. A different authorized Question Reviewer checks the 100 items and records a source reference plus verification notes in **Independent Reviewer Sign-off**. The workflow audits each sign-off and updates new draft assignments through existing QuestionManager submit/review permissions. Upload alone never grants verified status. Reviewer sign-off is not automated factual truth verification.
6. The author applies the reviewed ordered 100-question blueprint; choose Fixed/Shuffle, duration, option shuffle.
7. Validate and Publish freezes an immutable paper. Backend checks the `attached` reviewer-approved session ID and exact 100 approved canonical assignments in order; direct blueprint requests cannot bypass this gate.

## Backend and security change inventory

- New `MockCooling`, `PerAttemptPaperOrder`, `FixedPaperWorkspace`, `FixedPaperWorkspaceController`, `MockFixedPaperSession`, `MockFixedPaperItem`.
- New database migration `backend/database/migrations/2026_11_12_000001_mock_fixed_paper_sessions.php`.
- Updated `MockAssembler`, `MockManager`, `MockManagementController`, `AttemptEngine`, `ResultEngine`, `QuestionPoolController`, `CentralQuestionImportService`, API routes, role permissions.
- Web/Admin assets mirrored in both `web` and `backend/public`.
- New portable backend contract, Python source regressions, Chromium admin browser test.

## Deployment checklist — XAMPP / Windows

1. Back up the entire working project folder, database, and private environment configuration (`backend/.env`). **Never overwrite production `.env` with example file.**
2. Extract ZIP into a separate folder first and compare local configuration, storage paths and dependencies. Keep `backend/vendor`/Composer dependencies and local file storage, and run Composer install if required.
3. In the backend directory, run `php artisan migrate --force` and `php artisan db:seed --class=RolePermissionSeeder` in the target environment after database backup. Do not run seeders blindly against production without reviewing existing admin roles.
4. Confirm the queue worker for large Part 5 Question Import is up and supervised; existing Part 5 queue settings remain in effect.
5. Create a Draft PYQ/Expert Mock, import an actual source XLSX with 87 Questions, add 13, include duplicates/conflicts in a second test, and test independent reviewer approval and exact paper Freeze. Test 100-row XLSX, CSV and JSON individually.
6. Make two different-student attempts on Shuffle and verify each attempt's question-position map. Validate that Result scoring, paper-wide answer-key corrections, regrading and result revisions remain correct.
7. Publish 100 Mocks with a prepared eligible pool to test strict 100-Mock cooling, shortage handling, cross-exam isolation and concurrent publishers.
8. Test Live Fixed/Shuffle schedule, join window, duration, Cancel/Reschedule, Free/Premium entitlement and result release.
9. Test desktop/mobile Admin browser behavior with **real authenticated Laravel API**, not just simulated browser responses.
10. Run full PHP/Laravel/MySQL integration suite and Android device tests before claiming production readiness. Check log and storage permissions.

## Verification limits

Static syntax, source regressions, portable PHP contracts and simulated Chromium Admin flows pass locally. This environment does **not** have a configured production Laravel/MySQL app, live queue worker, payment/OTP providers, or Android hardware. Consequently, this ZIP is **source-implemented and locally code-tested**, not end-to-end production-certified.
