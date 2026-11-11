# Vertex Exam — Student Web Visual Parity for Approved 25 App Screens

**Date:** 6 November 2026

## Scope and fidelity

The 25 approved reference PNGs were read from `assets/reference-screens/screen01.png`–`screen25.png` and were treated as *visual specifications*. The web now uses live HTML/CSS/JS components that adapt the blue/white design, rounded status cards, exam navigation, five-tab mobile footer, test palette, weakness, practice, revision and profile components. No screenshots are used as screen backgrounds. Screen-specific illustrations and the exact native glyph/layout are **not pixel-identical**; desktop views reflow the native mobile layouts.

The new implementation extends Part 13; source data and scoring still belong to the existing Laravel APIs. In particular, 5 exam-scoped practice modes remain separate and E/Not Attempted rules remain server-authoritative. No new grading logic or fake learner scores are shipped.

## Screen-by-screen web route map

| Ref | Approved App Screen | Web route (after /student#/) | Student Web treatment |
|---|---|---|---|
| 01 | Welcome / Onboarding | `welcome` | Public welcome |
| 02 | Login | `login` | Password / OTP login |
| 03 | Registration | `register` | OTP-backed signup |
| 04 | OTP Verification | `otp` | Challenge verification |
| 05 | Password Reset | `forgot` | Request reset flow |
| 06 | Home Dashboard | `dashboard` | Signed-in personalized home |
| 07 | Test Center | `test-center` | Published exam selection |
| 08 | Mock Test List | `tests` | Server published tests |
| 09 | Test Details | `instructions/7` | Server test instructions |
| 10 | Shared Mock / Live Player | `play/mock/{attempt_id}` | Authoritative mock attempt player |
| 11 | Mock Result | `result/mock/{attempt_id}` | Released score summary |
| 12 | Answer Review | `review/mock/{attempt_id}` | Released answer review |
| 13 | Live Leaderboard | `leaderboard/{attempt_id}` | Server published ranking |
| 14 | Attempt History | `results` | Owner-scoped history |
| 15 | Weakness Dashboard | `weakness` | Computed weakness evidence |
| 16 | Weak Concept Details | `weak-concept/{concept_id}` | Read-only weakness explanation |
| 17 | Smart Practice Player | `play/practice/{session_id}` | Server practice session player |
| 18 | Recovery Verification | `recovery` | Recovery concepts + verification actions |
| 19 | Smart Revision | `revision` | Server revision due dates |
| 20 | Performance Analytics | `analytics` | Real charts from analytics API |
| 21 | Student Profile | `profile` | Editable account summary |
| 22 | Edit Profile | `edit-profile` | Explicit update form |
| 23 | Plans and Billing | `plans` | No checkout before Part 15 |
| 24 | Notifications | `notifications` | Owner-scoped inbox |
| 25 | Settings and Help | `settings` | Theme/language/security/help |

## Source changes

- `web/assets/student-parity.css`: new responsive reference-derived design system; app-like gradients, cards, visual states, mobile bottom navigation, five mode cards, live hero and color semantics.
- `web/assets/student-app.js`: responsive shell and screen-specific markup; new Welcome, Test Center, Smart Revision and Edit Profile routes; clickable practice mode selection and safe real-data visualizations.
- `web/student.html`: includes parity stylesheet, with no additional JavaScript framework or dependency.
- `backend/public/`: synced copies of frontend assets for existing Laravel deployment.
- `tests/test_part13_25screen_web_parity.py` and `tests/browser/test_part13_visual_parity.py`: new source/interaction checks.
- Earlier Chromium test harness updated to inline the additional CSS and to expect the improved login heading.

## Test evidence and important limitations

- 25 distinct state screenshots captured in headless Chromium at 390px, plus four desktop previews at 1440px. Their data are **simulated Laravel REST fixtures**. Gallery and screenshot ZIP provided separately.
- Python portable regression suite: **139/139** passed.
- Existing Part 13 browser flow: **5/5 viewport widths** (320/390/768/1280/1920) passed (login, mock test, save, submit, result, review, XSS safety).
- Extended browser flow: Practice, Recovery, per-position Review, Support and password-confirmed Account Deletion passed.
- New interactive visual-parity browser flow: five viewport widths, bottom navigation, new routes and all five mode selectors passed.
- Unchanged public website Chromium checks: 60/60 page-width cases passed.
- 290/290 PHP files passed syntax checks; existing web JS assets passed `node --check`.
- Source reference PNG integrity script: **25/25 exact match** (SHA-256 and ZIP contents).
- **NOT run:** Laravel/MySQL authenticated end-to-end, production OTP, network-failure concurrency, automated WCAG evaluation, exact pixel-diff approval of every screenshot or native 400% browser zoom.
- Payments/GSM/Google Play billing intentionally remain Part 15; this UI does not collect payments.

## How to review

1. Open screenshot gallery `VertexExam_Student_Web_25_States_Gallery.png` and compare with original `assets/reference-screens/screen01.png`–`screen25.png`.
2. For a running server, host existing Laravel `backend/public` and open `/student`. The default login route is `#/login`, and first-run welcome is `#/welcome`.
3. Configure and authenticate against real Laravel endpoints; test all flows and actual device sizes before launching.
4. To sync edits from `web` into Laravel, run `python3 scripts/sync_part13_web.py`.

## Acceptance boundary

This is a visually aligned, responsive **source-code implementation**, not a guarantee of pixel-exact reproduction of all 25 designs and not a live production deployment. The web has all 25 corresponding view states or routes, and some are intentionally analogous states within the same learning workflow.
