# Part 4 — Language and Difficulty Rules (corrected by user)

The requester clarified: **Only the Exam Name must be English-only**; never change the existing bilingual question-bank standards.

**Final contract**
- Exam Name: English only. The legacy \`exams.name_hi\` column is populated from the English exam name for compatibility; no separate Hindi Exam Name is edited.
- Exam Description: English only (separate earlier requirement).
- Subject Catalog, Subject, Master Topic, Category Topic, Micro Concept: **one Name field only**. Admin writes Hindi OR English; the identical original language/text is preserved. No translation, second-language field or translation-pending requirement.
- Legacy non-null `name_en`/`name_hi` columns store the same original literal for newly created/edited entries, solely for schema compatibility. Existing immutable published versions stay unchanged.
- Question Bank: \`stem_en/stem_hi\`, \`explanation_en/explanation_hi\`, \`question_revision_options.text_en/text_hi\` unchanged. Correct answers, option plausibility, sources and independent verification remain under existing Gold Standard question-bank rules.
- Difficulty: Exam Subjects are fixed to Easy 20%, Medium 50%, Hard 30% exactly; old mismatched draft records need explicit correction before publish.
- Conducting Authority: no Admin field.
- Bulk XLSX import accepts Hindi, English and mixed-language names exactly as supplied in each source cell. No automatic translation, fabricated second name or required translation.
- \`main\` unchanged; changes stay in Draft PR #1.

Source contract: \`tests/test_exam_language_contract.py\`. Real Laravel/MySQL and browser tests still required.
