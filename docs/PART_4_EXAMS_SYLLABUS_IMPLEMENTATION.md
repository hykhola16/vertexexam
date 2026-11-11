# Part 4 — Exam & Syllabus Admin Implementation (draft branch)

Scope corrected during implementation:
- **Exam Name** is English-only; no separate Hindi Exam Name input.
- **Exam Description** English-only as previously requested.
- **Subjects, Master Topics, Categories and Micro Concepts:** one Name only. The Admin may enter Hindi or English; XLSX values retain the original source language without translation. New/edited values are mirrored literally into the two required legacy database columns, without generating another language.
- **Questions** retain original bilingual stems, options and explanations. The Question Bank and its review, evidence and distractor quality standards are unchanged.
- **Easy/Medium/Hard** is exactly **20%/50%/30%** at the Subject writer and published syllabus validator; current mismatched draft Subjects may be explicitly normalized with a reason/audit event.
- No **Conducting Authority** field.

## Added source components
- Exam editor with automatic code, English-only name and description, scope selector and source reference.
- Taxonomy editor with one original-language Name, percentage weightage and fixed difficulty summary.
- New Syllabus Tree, Coverage & Readiness, Bulk XLSX Import and Dependencies tabs.
- Source-level Readiness and Dependency API, audited correction of legacy difficulty mix.
- Staged XLSX import for the Gold Standard \`445 Categories\` sheet with preview, code-conflict checks, revision locking, and draft-only commit. Hindi or English Master/Category/Micro names are preserved as supplied; translation or a second name is never required. Case-normalized codes retain source_code in preview. Incomplete micro coverage warnings require editorial follow-up.
- Existing Published Version and Comparison screens preserved, and all writes remain permission-scoped (\`exams.manage\`).
- Official syllabus source URL/reference and effective date metadata on Exams (not conducting authority).

## Important limitations and release gates
**Not deployed or certified.** Current new taxonomy nodes are draft-only with zero-weight allocations; weights must be reviewed and total 100% at every applicable branch before publishing. The category list is a proposed diagnostic taxonomy, not a government-certified syllabus, so an official source must be reviewed separately.

Real staging tests required: PHP 8.3 lint, PhpSpreadsheet opening the actual 445 Categories file, source-language preservation, 445-row conflict tests, transaction rollback on race, revision locking, source code normalization interoperability with Question Bank mapping, MySQL migration up/down, visual iframe session, permission checks, accessibility and mobile browser verification. Verify full question bilingual rendering in the Student App and Question Bank separately. GitHub Actions currently has runner/unexecuted-step failures and is not a pass/fail verdict on code.

Keep **Draft PR #1**, main untouched; Android and OpenAI/Gemini/AI Question Generation unchanged.
