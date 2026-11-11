# Part 4 — Language and Difficulty Rules (corrected by user)

The requester clarified: **Only the Exam Name must be English-only**; never change the existing bilingual question-bank standards.

**Final contract**
- Exam Name: English only. The legacy \`exams.name_hi\` column is populated from the English exam name for compatibility; no separate Hindi Exam Name is edited.
- Exam Description: English only (separate earlier requirement).
- Subject Catalog / Subjects / Master Topics / Category Topics / Micro Concepts: \`name_en\` and \`name_hi\` remain independent, editable. Hindi names must never be overwritten with English labels or forced to ASCII.
- Question Bank: \`stem_en/stem_hi\`, \`explanation_en/explanation_hi\`, \`question_revision_options.text_en/text_hi\` unchanged. Correct answers, option plausibility, sources and independent verification remain under existing Gold Standard question-bank rules.
- Difficulty: Exam Subjects are fixed to Easy 20%, Medium 50%, Hard 30% exactly; old mismatched draft records need explicit correction before publish.
- Conducting Authority: no Admin field.
- Bulk XLSX import must accept Devanagari source text and preserve it in Hindi columns. It must not pretend to translate names automatically.
- \`main\` unchanged; changes stay in Draft PR #1.

Source contract: \`tests/test_exam_language_contract.py\`. Real Laravel/MySQL and browser tests still required.
