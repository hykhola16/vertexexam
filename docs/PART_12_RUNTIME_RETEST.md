# Mandatory Runtime Retest Before Production

1. Install a locked dependency graph in an internet-enabled build (the cumulative ZIP has no `vendor` or `composer.lock`); validate composer dependencies and extensions.
2. Create a **separate MySQL 8.4 test database**, ensure APP_KEY and DB permissions are safe, back up any existing DB, and run `php artisan migrate --force` in staging. Confirm migration `000024_create_admin_console_modules` creates support/content/publications/notices tables and that schema rollback works.
3. `php artisan db:seed --class=RolePermissionSeeder` then `php artisan test --configuration phpunit.mysql.xml --filter Part12AdminConsoleTest`. Finally run the **entire suite**, not only Part 12.
4. Test auth with a real active super-admin, support-only user, a no-role student and a revoked/suspended user. Verify 401/403 responses for server routes independently of sidebar visibility.
5. Test concurrent role assignment, token revocation, ticket transition, and publishing the same content revision twice; confirm no silent lost updates or duplicate publications.
6. Serve `web/admin.html` and seven editors under the **same HTTPS origin**, configure correct CORS and restrictive CSP, inspect console errors, input handling and keyboard navigation at 50%, 100%, 200% and 400% browser zoom.
7. Test PHP queue & scheduler heartbeat observation; do not treat present but idle processes as proven. Restore from an actual backup before claiming verified recovery.
8. Confirm React Native/old Expo code is not accidentally revived; native Kotlin implementation remains Part 14, outbound messages and all paid billing/GSM flows remain Part 15.

Portable static checks in this package:

```bash
python3 -m unittest discover -s tests -p 'test_*.py' -q
php -d zend.assertions=1 -d assert.exception=1 tests/contract_admin_v2.php
find backend -name '*.php' -print0 | xargs -0 -n1 php -l
find web/assets -name '*.js' -print0 | xargs -0 -n1 node --check
python3 tests/browser/test_part12_admin.py
```

Browser test runs actual Chromium on an **injected, simulated API** because browser network navigation is restricted in the current build runtime. Existing iframe editor session handoffs are source-verified, not end-to-end browser authenticated against Laravel. It must not be described as a Laravel integration pass.


## Additional gates from the deep re-audit

9. Create a staff member with `users.read` and `users.manage` via a non-superadmin role. Verify that **all staff accounts** are excluded from `/admin/students`, and `GET`, `PATCH /status` and `POST /revoke-sessions` against another staff ID are denied, while normal students still work.
10. Create a custom role, attach a bearer-token staff account, update that role's permissions, and verify tokens + `auth_device_sessions` are revoked together. Test concurrent role mutations in real MySQL.
11. Log in as the built-in `system_operator` (`audit.read`, no `support.read`) and verify the Support & Security workspace shows Audit Logs without fetching Support Tickets. Confirm backend `/support/tickets` remains 403.
12. Log in as a custom `content.read`-only role: content details are visible, but no Save/Publish controls appear. Backend writes remain forbidden. Test pages 1 and 2 for Students/Audit/Content/Support/Notices/Staff with the actual Laravel paginator response format.
13. Force an AuditWriter/DB failure during Part 12 content, ticket and notice mutations and assert the content mutation and audit event are atomic.

See `reports/PART_12_DEEP_REAUDIT_FINDINGS.md` for scope and exact test evidence.
