# Part 3 — Students Management / Student 360° (Website Admin)

**GitHub:** \`hykhola/vertexexamai\`, feature branch \`feature/website-branding-admin-20261111\`, **Draft PR #1**.  
**Status:** source implementation committed; NOT deployed, NOT production-certified.

## Admin functions implemented

- **Students Dashboard:** total, active/suspended, recently registered, deletion requested, verified paid Premium, paid expiry, GSM address pending. Real DB aggregates only; no invented counts.
- **Student Directory:** name, phone/email or ID search; status; verified paid plan and provider; selected exam dropdown; Haryana District dropdown; GSM address verification; last-device activity; learning status (recent practice, weakness evidence, recovery due); registered date range; pagination; up to 15 per-staff persistent Saved Filter Views (search text intentionally not stored). Authorized Admin users (Super Admin and Support by default) see full mobile and email through `users.contact.read`; other staff see masked contacts. Full-contact views are audited without logging PII. A separately permissioned (users.export), reason-audited, 1,000-row **masked CSV export** protects against CSV formula injection.
- **Student 360° Overview:** safe profile, selected exam, **verified** paid/GSM access, expiry and activity summary. Not an editable source of Premium eligibility.
- **Exam Preferences:** student-selected exams and exam-level attempt counts, no direct profile edits.
- **Mock Tests:** named exam/mocks, session lifecycle; score/accuracy only after result release. Unreleased scores and keys are not exposed.
- **Weakness:** exam picker with evidence-based severity, confidence, concept, subject/category, trends.
- **Coverage Gap:** separate tab with assessed coverage, unassessed/insufficient-evidence concepts; never mislabels an unattempted concept as a poor answer.
- **Practice:** recent session history (read only).
- **Recovery:** verified concept states, recent sessions, due revision count.
- **Billing:** provider purchases and order status; never reveals provider tokens, payment ciphertext or payment secrets.
- **GSM:** district/block/village-group and verification, eligibility resolved through existing GsmPolicy, pending address changes. Cannot alter entitlement.
- **Security:** device sessions and non-sensitive security event summaries; audited suspend/reactivate and mandatory-reason revoke sessions from the existing StudentAccount API.
- **Support:** linked support tickets, inbox notifications, category-scoped private staff notes with audit, and creation of a ticket linked to the currently selected Student ID.
- **Deletion / Privacy:** consent evidence, pending deletion requests, non-destructive audited review decision. Actual processing, data destruction and required financial retention deliberately stay outside this UI.
- **Audit:** compact student-related audit event history with separate audit.read authorization.

## New source

- \`backend/app/Http/Controllers/Api/V1/Admin/StudentDirectoryController.php\`: directory filters, permission-based full/partially masked contacts, always-masked CSV.
- \`backend/app/Http/Controllers/Api/V1/Admin/StudentInsightController.php\`: 360° sections, notes, deletion review.
- \`backend/database/migrations/2026_11_11_000004_create_student_admin_management.php\`: private notes + deletion review records.
- \`backend/database/seeders/RolePermissionSeeder.php\`: granular privacy/note/export permissions.
- \`backend/routes/api.php\`: all endpoints under existing authenticated Admin token + student-scoped per-section permissions.
- \`backend/app/Http/Controllers/Api/V1/Admin/StudentAccountController.php\`: returns full contact details only with `users.contact.read`, masks for other staff, requires revocation reason.
- \`backend/app/Services/Admin/AdminSections.php\`: existing Students nav item points to responsive editor.
- \`web/student-management-admin.html\`, \`web/assets/student-management-admin.{js,css}\`, mirrored to \`backend/public\`.
- \`tests/test_student_management_source.py\` and \`tests/contract_student_admin.php\`.

## Security / usability decisions

**No AI coins, Vini, AI questions or OpenAI/Gemini settings. Android App untouched.**

Every Student 360 section requires both \`users.read\` and its own sensitive permission:
\`results.read\`, \`learning.read\`, \`billing.read\`, \`gsm.manage\`, \`users.manage\`,
\`support.read\`, \`users.notes.read/manage\`, \`users.privacy.review\`, \`audit.read\`.
Only super admin has \`users.export\` by default. Existing Staff users are excluded from every Student endpoint.

- Student Directory, Student 360 and legacy Student Admin APIs show **full Mobile and Email** to authorized `users.contact.read` staff (Super Admin and Support by default). Other staff see masked contact details. Full-contact access creates an audit event without including phone/email values. Exports remain masked under a separate `users.export` permission.
- No arbitrary password reset, email/mobile verification bypass, score edit, manual Premium grant, manual GSM eligibility override, impersonation, or deletion execution.
- Device/IP credentials and provider secrets are not included in section payloads.
- High-risk account actions use confirmation forms and mandatory reasons, with audited backend mutations.
- Full and original question/evidence data stay with their respective Results/Learning backend; Student view is monitoring-only.

## Staging release gates

1. Run \`php artisan migrate\` and \`php artisan db:seed --class=RolePermissionSeeder\` in a staging database after backup; verify migration down/up.
2. Run PHP linter + portable contract: \`php -d zend.assertions=1 -d assert.exception=1 tests/contract_student_admin.php\`, and Python unit tests.
3. Verify \`web/\` and \`backend/public/\` copies identical via \`python3 scripts/sync_part13_web.py\`.
4. Login as Super Admin and roles: Support, Finance, GSM, Content Manager, unauthorized Staff, Student. Verify permissions, no privilege escalation, no staff target access.
5. Inspect Student with Free, verified Cashfree Premium, verified Google Play, GSM coverage, expired paid, deletion_requested statuses. Compare with direct backend entitlement policies.
6. Confirm result release restrictions, separate Weakness vs Coverage, 100-row cap, no leaked result answers or private payment identifiers.
7. Test suspension and revocation: all issued tokens invalidated; reason required; reactivation blocked for deletion_requested.
8. Test Support Note create, linked Ticket create, deletion review (no data deletion), audit records.
9. Try malicious search, stored XSS, CSV formula injection, large filters, invalid params and missing permissions.
10. Verify mobile 320/360/393/820px and desktop 1366px, accessibility, screen readers, pagination, date filters.
11. Confirm no real student PII is emitted to public, CDN, web console or test screenshots.
12. Review CI and existing Part 17 NO-GO status; do **not** merge into \`main\` until all settings sections and final integration tests pass.

This implementation is a source change, not a claim of successful authenticated staging deployment.
