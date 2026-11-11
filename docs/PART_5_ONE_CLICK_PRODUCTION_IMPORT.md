# Part 5 — Central Question Bank / One-Click Batch Production Upgrade

Branch: \`feature/website-branding-admin-20261111\` / Draft PR #1. Source implementation only.

## One-click workflow

1. Select published exam and explicit allowed target exams.
2. Upload CSV, JSON or XLSX, **up to 5,000 questions** and existing 10 MB file limit (PHP upload_max_filesize must also permit it).
3. Choose **One-Click Production Batch**, available **only** with the new \`questions.batch_publish\` permission (Super Admin by default). Supply a reason of at least 10 characters. Normal Draft Import remains available to content managers.
4. Preview all rows in 100-row pages, filter Ready/Errors/Skipped/Processed, search uploaded text, check duplicate/canonical outcomes, edit and revalidate rows or skip them.
5. The **Submit Eligible Questions → Production Active** button requires explicit confirmation. It cannot force-publish invalid rows. Large batches run in the existing queued, idempotent processing workflow.
6. Eligible newly created / shared exam assignments pass server-side final checks: current published syllabus and pattern, mapped Micro Concept, matching choice count, valid answer label, bilingual stems/options/explanations, nonempty distinct option texts. Canonical answer, explanation, mapping and duplicated-question conflicts are blocked.
7. Eligible assignments enter the pre-existing \`approved\` Question Pool, and each receives:
   - source metadata: \`approval_mode=batch_automatic_checks\`, \`independently_verified=false\`, batch/row IDs;
   - immutable \`question_review_events\` action \`batch_approved\`;
   - audited \`question.batch_publish\` action;
   - batch-level audit and owner-only progress/status history.
8. Errors remain blocked, with a CSV of original row numbers and errors. After a partially successful batch, the Admin can edit/revalidate **only failed rows** and submit the same batch again. Already processed rows remain immutable and are not duplicated. Existing Student **Report Question** and audited question revision/correction workflow remain in place.

**Important:** Automatic checks do NOT establish factual accuracy. \`Batch Approved — Automatic Checks Only\` is not \`Independently Verified\`. Editors should prepare and source-check the XLSX before upload and conduct periodic sampling. Other question-management operations retain their existing reviewer-separation rule.

## Technical changes
- \`RolePermissionSeeder.php\`: \`questions.batch_publish\` Super Admin permission.
- \`CentralQuestionImportController.php\`: explicit opt-in validation, submit confirmation, resumable batches, searchable preview, live summary, error CSV.
- \`CentralQuestionImportService.php\`: 5,000-row preflight/quality checks, canonical conflict blocking, permission gates, idempotent queued production publishing and audit records.
- \`QuestionManager.php\`: independently audited batch-publication function; old manual reviewer approval unchanged.
- \`backend/routes/api.php\`: history/summary/errors endpoints under existing authenticated Admin namespace.
- \`web/assets/question-bank.js\` mirrored to \`backend/public/assets/question-bank.js\`: production mode, confirmation, progress polling, batch history, row filters/search, error CSV and question-level batch provenance labels.
- \`tests/test_question_batch_production_source.py\` and \`tests/contract_batch_production_preview.php\`.

## Admin usability improvements

- Question rejection and student report resolution now use structured dialogs with mandatory reasons, not browser prompts.
- Cross-Exam sharing uses searchable exam/subject/micro-concept selections instead of technical numeric IDs; sharing is Draft-only.
- Student Question Reports include **Open & Correct Question**, linking the reported assignment to the immutable revision editor and existing audited correction workflow.

## Staging tests required
- PHP syntax checks, Composer dependencies, queue worker active and supervised.
- New permission seeding; ordinary content manager unable to enable production flag even by direct API call.
- Actual Gold Standard 23-column and VertexExam 100-question XLSX files, small and 5,000-row CSV/XLSX imports; multilingual UTF-8, duplicates, conflicting answers, missing bilingual fields, stale syllabus/pattern, missing mappings and intentional retry.
- Confirm \`approved\` + \`batch_automatic_checks\` provenance in approved pools, Mock/Practice player, reporting and history.
- Test queued batch job timeout/recovery (5k), row-wise atomic transaction, summary counts, error export, cross-exam permissions.
- Test flagged reported question, audited revision and historical Mock Result Correction without silently changing old attempts.
- Browser on mobile/desktop, authenticated central Admin iframe, status polling and content escaping.
- GitHub Actions currently have runner/step setup failures; source remains **not production-certified** until live staging checks pass.

No Main merge, no Android changes, no OpenAI/Gemini settings or AI generation work.
