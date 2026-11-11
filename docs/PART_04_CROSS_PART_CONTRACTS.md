# Locked downstream contract — Parts 04, 05, 06, 09, 10, 11

These are MANDATORY implementation requirements and should be copied verbatim into corresponding Part acceptance matrices:

- Part 04: each exam owns its subject/topic/concept hierarchy; composite keys + scoped APIs; independent published syllabus versions; independent difficulty policies. IMPLEMENTED SOURCE.
- Part 05: question eligibility is not inherited from global subject names; `question_exam_mappings` requires explicit approved exam-specific context and effective difficulty. PLANNED, NOT YET BUILT.
- Part 06: every test blueprint and attempt pins an exact `exam_id`/`syllabus_version_id` and chooses ONLY eligible approved question mappings. PLANNED, NOT YET BUILT.
- Part 09: weakness/evidence/mastery/coverage/confidence are keyed by `(student_id, exam_id, exam_micro_concept_id)`; no implicit transfer between exams. PLANNED, NOT YET BUILT.
- Part 10: personalized set building filters by selected exam's approved question pool and uses the exam's effective difficulty/weightage; never falls back to another exam on shortages. PLANNED, NOT YET BUILT.
- Part 11: recovery verification only counts independent fresh evidence of the SAME exam; revision and recovery milestones do not auto-transfer to an apparently identical subject in another exam. PLANNED, NOT YET BUILT.

Example: Haryana Police Mathematics and CET Group D Mathematics have the same display name and even same subject `code`, but DIFFERENT `exam_subjects.id`, topics, approved question pool, effective difficulty mix, time expectations, mocks, weakness evidence and mastery scores. A shared question may appear in both only after a reviewer approves TWO separate exam mappings.
