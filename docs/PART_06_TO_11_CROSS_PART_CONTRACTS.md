# Locked architecture: Part 06 → Parts 07, 08, 09, 10, 11

1. Test attempt is pinned to `exam_id`, `mock_test_version_id`, `syllabus_version_id`, and `pattern_version_id`. All four must agree. Never derive difficulty/answers directly from the latest mutable question.
2. Part 07 must fetch the **frozen** paper snapshots and remove correct_label/explanation before returning any question to the student. E=decline should appear as a distinct interactive skip response; blank is the absence of a chosen response, never a sixth answer button.
3. Server timer, auto-submit, autosave, offline/reconnect/resume and live join window enforcement belong to Part 07; client clocks do not change server authoritative expiry.
4. Part 08 must calculate scores with the `pattern_snapshot` saved at publication, preserving all four marking values (correct, wrong, explicit skip, blank) and the fifth-option mode. Historical scores do not silently recalculate on a new exam notice.
5. Student performance, weakness, practice and recovery contexts MUST be scoped by exam. `Haryana Police Mathematics` and `CET Group D Mathematics` are distinct exam subject records; a good Police score does not mark Group D concept mastery as verified.
6. Part 09: create evidence only after valid attempts and honor question reliability; do not count unvisited questions as wrong answers. Explicit skip and blank are separate behaviors.
7. Part 10: use `ApprovedQuestionPool` with matching exam/syllabus/pattern; never borrow from another exam because of similar topic name or empty pool.
8. Part 11: independent recovery verification requires unseen valid question evidence from the SAME exam context; cross-exam reuse needs explicit approval and must never auto-transfer verified mastery.
9. Part 12 and 16 enforce admin RBAC, security, audit, responsive/zoom and live scheduling edge-case checks. Metadata APIs must not expose answer keys before authorized answer review.
10. 25 original PNG designs preserved unchanged; functional Compose pages from Part 14 must follow their card/icon/visual references and adapt responsively. Test Center, Mock List, Instructions and Player correspond to Screens 07–10.

## Part 06 re-audit addition — immutable publication verification

- Full Mock subject counts and within-subject difficulty counts MUST be derived from published exam-specific syllabus weightage via deterministic largest-remainder rounding. Never use a global Mathematics distribution for Police/CET.
- Part 06 publishes immutable media metadata and SHA-256 references alongside question content. Actual binary blobs are checked at publication; retain secure media storage and do not expose explanations or `correct_label` in student catalog.
- A frozen `publication_sha256` binds the exam, syllabus and marking pattern snapshot to `paper_sha256`. **Part 07 MUST invoke `FrozenPaperVerifier::verify()` at attempt creation**, and must refuse to serve a corrupt or version-mismatched paper.
- Scheduled Live Tests MUST reference `active_version_id` of their owning mock; do not display stale-version schedules to students.
- Explicit `E = Not Attempted`, genuine E answer, and Blank remain three distinct states downstream. Pattern snapshots are immutable and score evaluation never trusts client-supplied marking rules.
