# Vertex Exam — Part 13 Public + Student Website

## Status and scope

- Implemented: ten static, searchable public HTML pages with SEO meta/canonical, mobile menu, published exam catalog, privacy/legal drafts and server-backed contact inquiry.
- Implemented: authenticated student SPA (plain modular JavaScript/CSS), server-driven syllabus, exam preferences, password/WhatsApp OTP auth, mock/live player, five practice modes, recovery/revision, results, answer review, weaknesses, verified analytics, notifications, support, profile and sessions.
- Part 13 uses the **existing Laravel 12/REST domain APIs** rather than recreating scoring in browser or introducing a parallel Next.js service. This is a deliberate source-preserving implementation choice; the 16-part master scope does not mandate Next.js.
- Not implemented in Part 13: payment processing/GSM entitlements (Part 15), Kotlin Android (Part 14), YouTube Video Learning (V1.1), excluded V1 jobs/community/chat/referrals/partners.
- In tests: simulated API/real Chromium browser flows and static contracts. **Laravel/MySQL runtime, true OTP delivery, staging/production payment/access, real zoom 400% and real logged-in server E2E remain unverified.** No production-ready claim until gates pass.

## Frontend structure

- `web/index.html` + `features.html`, `exams.html`, `pricing.html`, `about.html`, `contact.html`, `help.html`, `privacy.html`, `terms.html`, `refunds.html`.
- `web/student.html`: authenticated browser shell; no private data in HTML; `noindex,nofollow`.
- `web/assets/site.css`, `public-site.js`: accessible public design system, responsive nav, published catalog and contact.
- `web/assets/student.css`, `student-app.js`, `student-api.js`, `student-player.js`, `student-private-media.js`: student shell, pages, auth, player logic, private binary media.
- `web/config.js`: empty API origin in production (uses same origin); development localhost:8080 defaults to localhost:8000. Never put credentials in this file.
- `backend/public/*`: mirrored static assets. Run `python3 scripts/sync_part13_web.py` after every edit; Laravel serves `/` and `/student` from this root, and plain `.html` from the web server's static public root.

## Security and integrity

1. Server owns grading, answer key release, question ordering, timeout, submission, recovery validation and entitlement.
2. Browser token lives **only in memory**, never localStorage/sessionStorage, indexedDB or cookie. Reload requires re-authentication; in-progress sessions remain on server.
3. Every attempt response uses `expected_revision`, monotonic `client_sequence`, UUID idempotency key; recoverable 409 refreshes state.
4. Fifth option E is presented with the server-provided `response_policy.fifth_option_mode`; no client scoring.
5. All user/question strings are HTML-escaped; image files use authorized bearer requests and short-lived blob URLs only. No public question/answer image URLs.
6. New notification list/read: logged-in student and **owner-scoped**. New public inquiry inbox: staff role + `support.read`/`support.manage` via backend middleware. Staff ticket transitions notify the owner.
7. Account deletion requires password and affirmative confirmation in accordance with existing `AuthController` validation and logs the user out after accepted request.
8. New contact form enforces validation, throttle and honeypot; spam/human moderation still advisable before heavy public use.
9. Legal text is explicitly draft and requires owner/lawyer approval before launch. No published price/active checkout invented.

## What is and is not an E2E test

`tests/browser/test_part13_student.py`: real Chromium DOM, simulated REST backend for login→mock→save→submit→result/review, XSS escaping, 5 widths 320/390/768/1280/1920. `test_part13_extended.py`: practice/recovery/auth deletion/support workflows. `test_part13_public.py`: ten public pages at six widths 320/390/768/1024/1280/1920. These **do not validate Laravel/MySQL connectivity**.

`backend/tests/Feature/StudentWebPart13Test.php` covers Laravel route, public contact, notifications owner scope and staff inquiry permission on migrated test DB. It must run after Composer install + test DB config. This environment lacked `backend/vendor`, so was not executed.

## Production acceptance gates

- Install Composer and PHP extensions for Laravel 12; provision `.env` and migrated MySQL database; run PHPUnit API feature tests with seeded roles; ensure HTTPS, proper Sanctum auth and CORS.
- Verify real MSG91 production WhatsApp OTP and valid approved templates; test 401/403/409/410/423/425 server flows, double-submit and abort/reconnect.
- Test all five practice modes with actual approved questions, fifth option E under each policy, recovery/revision stages, deadline, multi-device and concurrency, masked media and 10+ question review pages.
- Verify real owner-specific data after exam-switch; published syllabus; dashboard filters; live-test release times and privacy for unreleased result/leaderboard.
- Browser zoom 50–400%, keyboard navigation, NVDA/TalkBack, Hindi font and low-bandwidth devices; Core Web Vitals, accessibility and spam protections.
- Approve public legal policies and legal business information before SEO indexing; check redirects, robots/sitemap and outbound links.
- Run **Part 15** Cashfree/Play Billing/GSM integration and **Part 16** performance, security, backup and release QA before live deployment.
