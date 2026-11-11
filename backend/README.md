# Vertex Exam Backend — Parts 01 + 02

Laravel 12 + Sanctum 4 source scaffold and Part 02 real module implementation.

Read `../docs/PART_02_SETUP_AND_RUNBOOK.md` and `../docs/PART_02_API_AND_SECURITY.md`.

Run `composer install`, configure `.env`, migrate + seed, and `php artisan test` on a properly provisioned host. This ZIP contains code and tests but not vendor dependencies or a pre-built Laravel runtime; integration tests are not certified passing unless run by you/CI.

Backend endpoints are *not* full Student API yet. All privileged APIs require real Sanctum authentication. Part 03 implements login/OTP and token issuance.
