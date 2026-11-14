# VertexExam Parts 1–5 — Local-First Post-Audit Repair Release

**Input**: `vertexexamai-feature-website-branding-admin-20261111.zip` (original preserved).
**Deliverable**: consolidated source ZIP with the confirmed defects from `VertexExam_ZIP_Deep_Audit_2026-11-11.md` addressed.
**GitHub**: No push, PR update or merge. Source only; no production-deployment certification.

## Fixed defects

1. **Website CMS fatal parse**: missing bracket in `backend/app/Services/WebsiteCms.php` corrected. Portable CMS contract passes.
2. **GSM district→block→village stale responses**: request tickets and selected-parent guards; typing over parent selection also invalidates pending child lookups. The payment status-check response also uses a ticket guard. Changes mirrored into Laravel public assets.
3. **GSM registration footer**: now shares the same canonical footer markup as the other 15 public pages; both web + backend public copies updated.
4. **Part 17 release tooling**: current supporter registration API recognized; parity excludes intentionally different static-web `.htaccess`, PHP router and README (but still compares all production assets). Public link checker recognizes extensionless routes and continues reporting truly missing targets. Responsive test creates `reports/` itself before writing.
5. **Regression drift**: obsolete tests updated to inspect real route semantics, required consent in GSM's JS wizard + server validation, current Android native billing/response implementation and 16-section Admin navigation. Tests no longer require outdated placeholder behavior.
6. **Large XLSX upload**: 501–5,000 raw question rows are inserted in a short DB transaction, then **preview preparation runs asynchronously** in 60-row jobs, with progress, pending-row status, and a retry endpoint. Import submission also runs in 60-row queue chunks. Only Admin-owned batches may be resumed. Ordinary <=500-row sync preview still works as before.
7. **Production quality**: a complete group of 100/200/etc. questions with the same Exam/Subject/Category must meet the 20/50/30 difficulty ratio or **privileged one-click production submission is refused**. Partial groups are advisory. This does NOT replace factual verification; batch-approved questions remain explicitly **not independently verified**.
8. **Failed import row workflow**: the existing `completed_with_errors` flow now also allows `Skip` only on failed rows; already processed rows are not replayed.

## Queue setup — required for 501–5,000 questions

- Copy `backend/.env.example` to `backend/.env` if not already configured, and set the real MySQL details locally. **Never upload `.env`.**
- Install Composer dependencies in `backend` (source ZIP intentionally does not bundle vendor dependencies), configure MySQL, and run Laravel migrations.
- Set `QUEUE_CONNECTION=database`, `DB_QUEUE_RETRY_AFTER=420`; start worker with:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "C:\xampp\htdocs\vertexexamai\tools\Start_VertexExam_Queue_Worker.ps1" -ProjectPath "C:\xampp\htdocs\vertexexamai"
```

- If you use Redis instead, configure a shared Redis connection and an appropriate `retry_after` (greater than the 300-second worker timeout).
- **The Queue Worker console must stay open** for Preview and Commit. Without an async driver the API fails closed with `LARGE_IMPORT_NEEDS_ASYNC_QUEUE_WORKER` rather than risk a long HTTP request.
- Status stays `preparing` while preview runs and `processing` while import runs. If stage preparation fails, check the job/`backend/storage/logs` and click **Retry Pending Preview Rows**. The operation is row-idempotent and will not redo already prepared rows.

## Still NOT independently tested

- Real PHP/Laravel + MySQL migrations, 5,000-row performance/concurrency, queue interruption and retry under a real worker, Cashfree, MSG91, Play Billing, Android APK/device builds, user accounts and private data migrations.
- A passing portable regression suite checks source/contracts, not production correctness. Do not call this release 100% production-ready until these separate checks have verified evidence.
- GitHub Actions workflows remain in the source for future local/controlled CI runs; do not enable them on a new account without checking Actions budget.

## Local verification

```bash
python -m unittest discover -s tests -p 'test_*.py' -q
python -m unittest discover -s tests/native -p 'test_*.py' -q
php tests/portable_category_mix.php
python scripts/part17_public_links.py
python scripts/part17_release_preflight.py --mode source
python scripts/part17_release_preflight.py --mode production   # should return NO_GO without external evidence
python tests/browser/part17_public_responsive_browser.py
python tests/browser/gsm_async_race_browser.py
```
