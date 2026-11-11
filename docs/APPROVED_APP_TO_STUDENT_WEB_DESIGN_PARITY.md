# Vertex Exam — Approved App Design Parity (Part 13 Revised)

Date: 6 November 2026

## Executive result

Updated the original Parts 01–13 cumulative source ZIP to use the approved **25-app-screen visual language** for the Student Web, instead of using a separately invented Student Web theme. Public pages now share the same approved-wordmark. The Android original approved reference PNGs were preserved.

**Important provenance caveat:** A standalone original transparent Vertex Exam logo asset was **not confirmed in Library**. Instead, the blue-orange V + "Vertex Exam / PRACTICE ANALYZE IMPROVE" artwork was extracted without redrawing from the user-approved App reference `assets/reference-screens/screen01.png`. This is exactly the *approved reference artwork*, not an independently brand-authorized master vector logo. The previous glowing blue book icon is retained only as the dashboard **illustration**, not displayed as the website/company logo.

## App-to-Web design rules implemented

1. Branded V wordmark in Student login, registration, welcome, mobile header and sidebar, and in public website header/footer.
2. Original eight feature icon illustrations extracted from App Screen 01. No fake Unicode symbols in primary bottom navigation.
3. Consistent navy/royal blue, light-blue gradient, green success, red danger, amber/orange alert, violet topic, rounded cards and buttons.
4. Real original cropped App illustrations for onboarding, student registration, login, OTP, password recovery, test center, weakness dashboard checklist, and the book in Dashboard.
5. App's five bottom nav tabs: Home, Tests, Weakness, Results and Profile; responsive desktop sidebar.
6. Dashboard updated: greeting, target exam selector, Continue Practice, published tests CTA, 4 quick-access tiles, actual verified progress/weakness/results, no fake learner scores.
7. Test Center updated: illustrated hero banner, four colored basic test types plus Expert, dynamic exam cards. Weakness analysis UI now uses original App-style blue headline, mastery dial, four colored metric cards, subject/priority bars, recommended next practice and illustrated checklist; all numbers server-derived only.
8. Login separate OTP CTA **wired to existing backend**, not a decorative button. Login by password unchanged.
9. Public pages use matching logo and favicon. Laravel public deployment files resynced.
10. Original server-authoritative question scoring / E Not Attempted / mock state / practice mode and recovery business logic remain untouched.

## Verified tests in current container

- 150/150 portable Python source regression tests passed.
- 290/290 PHP syntax checks passed.
- Every top-level Web JavaScript asset passed `node --check`.
- Chromium Student mock save/submit/result/review flow passed at 320 / 390 / 768 / 1280 / 1920 px.
- Chromium separate OTP CTA flow passed at 320 / 390 / 1280 px (simulated REST API fixture only).
- 25 distinct Student Web route/state screenshots created using Chromium, with **no page errors or horizontal overflow** at 390 px.
- Four additional Dashboard screenshots taken at 390 / 768 / 1280 / 1920 px.
- Five-viewpoint Visual Parity browser navigation/mode tests passed; extended Practice, Recovery, Support, Account Deletion tests passed.
- Public Website 60/60 route-width layout checks passed.
- ZIP integrity, file inventory, and checksum are verified in the packaging script.

## Important limits — what has NOT been verified

- Exact pixel-level equality of all 25 app screens, including the original font family, radii, each SVG stroke and gradients. The approved screenshots do not contain canonical editable vector assets or design tokens; web icons visually match but are not a byte-for-byte copy.
- Standalone original corporate logo from Library is not independently verified. Cropped artwork from approved screenshot is the available authentic reference.
- Real Laravel/MySQL authenticated end-to-end, live OTP delivery, Cashfree billing, manual WCAG review, 400% native browser zoom, and production device testing remain pending.
- Screenshots display **simulated API fixture data**, never claimed as live Production Student data.
- Payment/GSM/Google Play billing stays in Part 15; no checkout has been switched on.

## Changed files

41 added and 31 modified, 0 deleted relative to uploaded prior Parts 01–13 ZIP.

### Added

- `backend/public/assets/approved/ASSET_PROVENANCE.json`
- `backend/public/assets/approved/analytics.png`
- `backend/public/assets/approved/approved-dashboard-book.png`
- `backend/public/assets/approved/auth-forgot.png`
- `backend/public/assets/approved/auth-login.png`
- `backend/public/assets/approved/auth-otp.png`
- `backend/public/assets/approved/auth-register.png`
- `backend/public/assets/approved/exams.png`
- `backend/public/assets/approved/live-test.png`
- `backend/public/assets/approved/mock-test.png`
- `backend/public/assets/approved/revision.png`
- `backend/public/assets/approved/smart-practice.png`
- `backend/public/assets/approved/test-center-illustration.png`
- `backend/public/assets/approved/vertexexam-approved-symbol.png`
- `backend/public/assets/approved/vertexexam-approved-wordmark.png`
- `backend/public/assets/approved/video-future.png`
- `backend/public/assets/approved/weakness-checklist.png`
- `backend/public/assets/approved/weakness.png`
- `backend/public/assets/approved/welcome-student-original.png`
- `docs/APPROVED_APP_TO_STUDENT_WEB_DESIGN_PARITY.md`
- `tests/browser/test_app_brand_otp.py`
- `tests/test_app_brand_alignment.py`
- `web/assets/approved/ASSET_PROVENANCE.json`
- `web/assets/approved/analytics.png`
- `web/assets/approved/approved-dashboard-book.png`
- `web/assets/approved/auth-forgot.png`
- `web/assets/approved/auth-login.png`
- `web/assets/approved/auth-otp.png`
- `web/assets/approved/auth-register.png`
- `web/assets/approved/exams.png`
- `web/assets/approved/live-test.png`
- `web/assets/approved/mock-test.png`
- `web/assets/approved/revision.png`
- `web/assets/approved/smart-practice.png`
- `web/assets/approved/test-center-illustration.png`
- `web/assets/approved/vertexexam-approved-symbol.png`
- `web/assets/approved/vertexexam-approved-wordmark.png`
- `web/assets/approved/video-future.png`
- `web/assets/approved/weakness-checklist.png`
- `web/assets/approved/weakness.png`
- `web/assets/approved/welcome-student-original.png`

### Modified

- `backend/public/about.html`
- `backend/public/admin.html`
- `backend/public/assets/site.css`
- `backend/public/assets/student-app.js`
- `backend/public/assets/student-parity.css`
- `backend/public/contact.html`
- `backend/public/exams.html`
- `backend/public/features.html`
- `backend/public/help.html`
- `backend/public/index.html`
- `backend/public/pricing.html`
- `backend/public/privacy.html`
- `backend/public/refunds.html`
- `backend/public/student.html`
- `backend/public/terms.html`
- `tests/browser/test_part13_visual_parity.py`
- `web/about.html`
- `web/admin.html`
- `web/assets/site.css`
- `web/assets/student-app.js`
- `web/assets/student-parity.css`
- `web/contact.html`
- `web/exams.html`
- `web/features.html`
- `web/help.html`
- `web/index.html`
- `web/pricing.html`
- `web/privacy.html`
- `web/refunds.html`
- `web/student.html`
- `web/terms.html`

### Deleted
