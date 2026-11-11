# Part 05 local setup / test / release gates

1. Start from this cumulative ZIP (includes Parts01–04 audited and all 25 original PNG references).
2. Install PHP 8.2+ with `pdo_mysql`, `mbstring`, `dom`, `xml`, `gd`, `zip`, `fileinfo`, `simplexml`, `xmlreader`, `xmlwriter` and Composer v2. PhpSpreadsheet requires the spreadsheet-related extensions.
3. `cd backend && composer install` (there is no vendored dependency tree or lockfile; freeze/commit a composer.lock in your deploy repository).
4. Create a local `.env` from `.env.example` and a fresh MySQL database. Never reuse a production database for a test migration.
5. `php artisan key:generate && php artisan migrate --force && php artisan db:seed --class=RolePermissionSeeder`.
6. Verify trusted admin bootstrap from Part02/04; content_manager creates/questions/imports; question_reviewer performs approvals (editor cannot self-approve).
7. Start API (`php artisan serve`) and serve `web/` from HTTP localhost. Open `question-bank-admin.html`.
8. First publish a valid exam syllabus (Part04), then create/publish an exam marking policy (Part05). Create question, submit, sign in with separate reviewer, approve.
9. Validate the 5-option meaning: `decline` gives A–D + E skip, blank response remains distinct; `answer` gives five answer choices and E may be correct; `none` gives A–D only.
10. Test cross-exam isolation using Haryana Police and CET Group D with independent Maths subjects/concepts, difficulty. Test explicit sharing as draft and reviewer approval.
11. `php backend/tests/contract_questionbank.php` — standalone domain tests with no dependencies.
12. `cd backend && php artisan test --filter QuestionBankPart05Test` — integration with migrations/fixtures, requires Composer and DB.
13. `python3 -m unittest discover -s tests -v` and `python3 scripts/verify_part5.py`, `node --check web/assets/question-bank.js`.
14. CI: `.github/workflows/backend-part05.yml` runs static, PHP, SQLite and MySQL tests after Composer dependencies install.

## Remaining release blockers
- This environment lacks Composer and PHP PDO database drivers: Laravel migrations/API/feature tests are included but cannot be executed here. Run on CI/your local machine before deployment.
- No real MSG91 delivery, merchant billing or Android device QA here.
- Native Screen10 and Screen17 still require compose player UI implementation (Part14).
- The web question bank editor is an authenticated development UI, not a complete production panel (Part12).

Do not deploy to a live exam server before the integrated MySQL and security tests are green.
