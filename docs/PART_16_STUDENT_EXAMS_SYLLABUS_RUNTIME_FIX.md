# Vertex Exam — Part 16 Student Exams & Syllabus Runtime Fix

**Source baseline:** `Vertex_Exam_Parts_01_to_16_GSM_WEB_STUDENT_SOURCE.zip`.
**Deliverable:** Complete cumulative Parts 01–16 development-source ZIP with a focused Student Web fix.

## Confirmed cause

`web/assets/student-app.js` routes to `examsPage()` and `syllabus()` but neither function was defined. JavaScript parsing does not identify undefined calls, so existing syntax checks passed while navigation raised a `ReferenceError` at runtime.

## Changes made

- Implemented `examsPage()` using the existing `/api/v1/exams` published-exam catalog loaded at authentication. Shows selection state, a primary-exam selection action, and a syllabus action for each published exam. No hardcoded exam cards.
- Implemented `syllabus(slug)` using the existing `/api/v1/exams/{slug}/syllabus` immutable published snapshot. Displays the full **Subject → Master Topic → Category → Micro Concept** structure, published version, counters, and the current/other-exam action. Uses native keyboard-accessible `details/summary` elements, not a new API.
- Added responsive styles for desktop and 320px+ mobile widths, dark mode compatible.
- Escapes taxonomy names before insertion into HTML. Validates the route slug via the existing `segment()` helper, and handles empty published catalogs/syllabi without claiming records exist.
- Synced `web/assets/student-app.js` and `web/assets/student-parity.css` to matching `backend/public/assets/` copies.
- Added a Chromium browser regression test running the actual source JavaScript and CSS with **simulated API responses**; checks catalog, nested syllabus, changing primary exam, empty syllabus, escaped injection-like names, JS errors and overflow across 320/390/1280 pixels.
- Added six focused Python source regression tests.

## Verification performed in this environment

- Python source/portable tests: **254 / 254 PASSED**.
- Browser runtime test: **3 / 3 viewport scenarios PASSED** (320, 390, 1280 pixels). It runs real source JS in an isolated Chromium DOM with mocked authenticated API data, **not** real backend authentication or production data.
- PHP syntax: **337 / 337 PASSED**.
- JS syntax: **44 / 44 PASSED**.
- Web/backend-public changed asset copies: **identical**.
- ZIP integrity: `ZipFile.testzip()` passed, new source file inventory compared with input archive to verify every existing file retained (except four deliberate changes).

## Limits / remaining release gates

- Vendor dependencies and real Laravel + MySQL integration were not available in the environment, so live published syllabus data, database migrations and permissions have **not** been verified here.
- Real student OTP/authentication and address verification, Cashfree payment, GSM activation, and Android Gradle/device tests are outside this targeted fix and remain subject to staging testing.
- This does **not** certify the full Vertex Exam project for production deployment; it resolves the two confirmed missing Student Web routes and adds focused runtime verification.

## Reproduce

```bash
python -m unittest discover -s tests -p 'test_*.py' -q
python tests/browser/test_student_exams_syllabus_browser.py
node --check web/assets/student-app.js
```

The browser test requires Python Playwright and Chromium.
