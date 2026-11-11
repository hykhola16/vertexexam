# Next steps after Part 02

1. On a machine with PHP extensions, Composer, MySQL and optional Redis follow `PART_02_SETUP_AND_RUNBOOK.md`.
2. Run `composer install`, produce/commit a trusted `composer.lock`, run migrations/seeder and full PHPUnit SQLite/MySQL suites, then queue + scheduler + protected readiness checks.
3. Confirm Part 01 Android Gradle assembly; the exact 25 user-uploaded PNG references are now embedded. Run `python3 scripts/verify_screen_reference_zip.py` and use them for visual design implementation in Part 14.
4. Conduct a local/staging MySQL backup + restore drill. Production needs encrypted managed backups.
5. Begin Part 03 WhatsApp OTP only after these integration gates. Do not use fake login endpoints or live credentials in source.

## Asset verification now unblocked
- Original exact archive plus all 25 verified PNG references are included. Source-asset import is complete.
- Continue actual UI component implementation separately; verify baseline screenshots and adaptive modes in Part 14.
