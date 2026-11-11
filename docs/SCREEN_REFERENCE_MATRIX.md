# Approved 25-screen implementation / visual matrix

All 25 original design screenshots were subsequently supplied by the user in one ZIP and are now included, decoded and hash-verified. This mapping establishes reference-asset availability, **not** Native Compose UI implementation or pixel-level UI fidelity.

| Screen | Name | Approved Library filename | Major visual elements | Backend Part | Packaged reference |
|---|---|---|---|---|---|
| 01 | Welcome / Onboarding | `Vertex Exam Success Welcome Screen.png` | Student hero, eight feature tiles, brand, Get Started | 03 | **YES — `assets/reference-screens/screen01.png`** |
| 02 | Login | `Vertex Exam Login Screen.png` | Graduation illustration, mobile/password and WhatsApp OTP | 03 | **YES — `assets/reference-screens/screen02.png`** |
| 03 | Registration | `Vertex Exam Registration Screen.png` | Student image, step progress, form with optional email | 03 | **YES — `assets/reference-screens/screen03.png`** |
| 04 | OTP Verification | `Vertex Exam OTP Verification Screen.png` | Phone illustration, six OTP boxes, resend | 03 | **YES — `assets/reference-screens/screen04.png`** |
| 05 | Password Reset | `Vertex Exam Password Reset UI.png` | Recovery form with secure verification | 03 | **YES — `assets/reference-screens/screen05.png`** |
| 06 | Home Dashboard | `Vertex Exam Exam Dashboard.png` | Glowing book, live test banner, learning cards | 06-11 | **YES — `assets/reference-screens/screen06.png`** |
| 07 | Test Center | `Vertex Exam Test Center Dashboard.png` | Exam cards, test categories, filters | 06 | **YES — `assets/reference-screens/screen07.png`** |
| 08 | Mock Test List | `Vertex Exam Mock Test List.png` | Mock list and access state | 06 | **YES — `assets/reference-screens/screen08.png`** |
| 09 | Test Details | `Vertex Exam Test Instructions Screen.png` | Instructions, time, marks, start CTA | 06 | **YES — `assets/reference-screens/screen09.png`** |
| 10 | Shared Mock / Live Player | `Vertex Exam Mobile Mock Test Interface.png` | Timer, answer states, palette, purple review, submit | 07 | **YES — `assets/reference-screens/screen10.png`** |
| 11 | Mock Result | `Hindi Mock Test Result Dashboard.png` | Score, result charts, status, actions | 08 | **YES — `assets/reference-screens/screen11.png`** |
| 12 | Answer Review | `screen12_answer_review.png` | Review choices, answers, explanations | 08 | **YES — `assets/reference-screens/screen12.png`** |
| 13 | Live Leaderboard | `Live Test Leaderboard Dashboard.png` | Ranks and live test result table | 08 | **YES — `assets/reference-screens/screen13.png`** |
| 14 | Attempt History | `Hindi Test History Analytics Dashboard.png` | History list, score trend, filters | 08 | **YES — `assets/reference-screens/screen14.png`** |
| 15 | Weakness Dashboard | `Bilingual Weakness Dashboard UI.png` | Mastery ring, weak topics, next practice | 09 | **YES — `assets/reference-screens/screen15.png`** |
| 16 | Weak Concept Details | `Weak Concept Analytics Dashboard.png` | Weak evidence and micro-concepts | 09 | **YES — `assets/reference-screens/screen16.png`** |
| 17 | Smart Practice Player | `हिंदी स्मार्ट गणित अभ्यास क्विज़ UI.png` | Hindi questions, practice progress, purple mark | 10 | **YES — `assets/reference-screens/screen17.png`** |
| 18 | Recovery Verification | `Recovery Verification Dashboard.png` | Verification progress and evidence | 11 | **YES — `assets/reference-screens/screen18.png`** |
| 19 | Smart Revision | `Smart Revision Dashboard UI.png` | Due topics and revision schedule | 11 | **YES — `assets/reference-screens/screen19.png`** |
| 20 | Performance Analytics | `Vertex Exam Performance Analytics Dashboard.png` | Charts, graphs, KPI cards | 08-11 | **YES — `assets/reference-screens/screen20.png`** |
| 21 | Student Profile | `Vertex Exam Student Profile Dashboard.png` | Profile details and plan shortcuts | 03 | **YES — `assets/reference-screens/screen21.png`** |
| 22 | Edit Profile | `Vertex Exam Profile Update Screen.png` | Editable fields and validation | 03 | **YES — `assets/reference-screens/screen22.png`** |
| 23 | Plans and Billing | `Vertex Exam Plans and Billing Dashboard.png` | Crown badge, plan cards, GSM, history | 15 | **YES — `assets/reference-screens/screen23.png`** |
| 24 | Notifications | `Vertex Exam Notifications Dashboard.png` | Alerts, read/unread, reminders | 12 | **YES — `assets/reference-screens/screen24.png`** |
| 25 | Settings and Help | `Vertex Exam Settings and Help Screen.png` | Theme, language, privacy, logout, help | 03-12 | **YES — `assets/reference-screens/screen25.png`** |

## Upload ZIP member names

The uploaded archive uses canonical `Screen_01_Welcome.png` through `Screen_25_Settings_Help.png` names. Exact per-screen filenames, hashes and resolutions are in `assets/reference-25-screens/SCREEN_ASSET_MANIFEST.json`; use `manifests/screen_registry.json` for `screenNN.png` mapping.

## Mandatory fidelity QA

For each screen, inspect source PNG and list *every* visible UI element, icon, image, card and status. Each must have a real asset/component + semantic labels; no screenshot backgrounds. For variant PNGs, lock the final approved version; preserve dynamic type and window reflow. Repeat screenshot comparison at matching baseline viewport, then 320dp, 600dp+, 840dp+ and high font scales.

The `25/25` figure confirms **all 25 original uploaded screenshot assets are included**, not that 25 screens are implemented in code. The Part 01 Compose app is only the reusable foundation showcase.
