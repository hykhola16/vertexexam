# Part 14 — Native Kotlin Android, 25 approved screen routes

## Source map

| Folder / file | Responsibility |
|---|---|
| `android/app/src/main/java/in/vertexexam/app/MainActivity.kt` | Compose entry + Hilt activity |
| `android/app/src/main/java/in/vertexexam/app/VertexApplication.kt` | Application entry and public catalog refresh schedule |
| `android/app/src/main/java/in/vertexexam/app/ui/NativeScreens.kt` | Routing, design shell, reusable controls, approved five tabs |
| `android/app/src/main/java/in/vertexexam/app/ui/AuthScreens.kt` | Pages 01–05: Welcome, Login, Registration, OTP, Password Reset |
| `android/app/src/main/java/in/vertexexam/app/ui/TestCatalogScreens.kt` | Pages 06–09: Home, Center, Mock List, Instructions |
| `android/app/src/main/java/in/vertexexam/app/ui/TestPlayerScreen.kt` | Page 10: server-owned Mock/Practice/Recovery player |
| `android/app/src/main/java/in/vertexexam/app/ui/ResultScreens.kt` | Pages 11–14: Result, Review, Leaderboard, History |
| `android/app/src/main/java/in/vertexexam/app/ui/LearningScreens.kt` | Pages 15–20: Weakness, Concept, Practice, Recovery, Revision, Analytics |
| `android/app/src/main/java/in/vertexexam/app/ui/AccountScreens.kt` | Pages 21–25: Profile, Edit Profile, Plans, Notifications, Settings and Support |
| `android/app/src/main/java/in/vertexexam/app/ui/NativeState.kt` | Hilt ViewModel + 25 Page state + API actions |
| `android/app/src/main/java/in/vertexexam/app/ui/SessionWirePolicy.kt` | Pure Kotlin route / sequence / explicit-skip policy checks |
| `android/app/src/main/java/in/vertexexam/app/data/Network.kt` | Retrofit API, JSON envelope, owner-scoped private media, Room public Exam Catalog |
| `android/app/src/main/java/in/vertexexam/app/data/CatalogRefreshWorker.kt` | WorkManager public catalog only |
| `android/app/src/main/java/in/vertexexam/app/security/TokenVault.kt` | Keystore AES/GCM authenticated token storage |
| `assets/branding/vertexexam-user-approved-original.png` | User-supplied official blue glowing book/V logo |
| `assets/reference-screens/screen01.png` through `screen25.png` | Original reference UI, unchanged |

## Real API contracts reused; no substitute scoring

- Auth: `POST /api/v1/auth/login/password`, `register/start`, `register/verify`, `login/otp/start`, `login/otp/verify`, `otp/resend`, password reset flows, `GET/PATCH auth/me`, preferences, sessions, logout, account deletion.
- Catalog: public `GET /api/v1/exams`; published exam `mocks` filtered by `type` and `instructions`; published `syllabus` used to obtain category IDs for Topic-wise Practice.
- Mock: `/api/v1/exams/{exam}/mocks/{mock}/attempts` and `/api/v1/attempts/{id}/...` for state, questions, responses, submit, result/review, private media and heartbeat.
- Practice: `/api/v1/exams/{exam}/practice/sessions` and `/api/v1/student/practice/sessions/{id}/...`; five visible modes remain independent.
- Recovery: `/api/v1/exams/{exam}/recovery/sessions` and `/api/v1/student/recovery/sessions/{id}/...`; revision uses server due queue.
- Published results/leaderboard: `attempts/{id}/result`, `attempts/{id}/review/{position}`, `attempts/{id}/leaderboard`. HTTP 423 embargo correctly presents pending state.
- Student analytics, notifications, support ticket creation/status and account management call the existing Laravel APIs.

## Non-negotiable data / UX rules

- No client-assigned score, fabricated students, fake rank, dummy submissions or fake payment success. If backend has no real data, show empty/unavailable state.
- Explicit E as Not Attempted only if option `role=decline_to_attempt`; true answer option E remains selectable answer. Untouched blank is not an explicit E selection.
- Save includes `expected_revision`, `client_sequence`, stable `idempotency_key` across transport retry. Server remains authoritative. A conflict must not be silently overwritten; an explicit Refresh from Server discards unsaved local changes.
- Server `deadline_at` and `server_now` + monotonic elapsed clock display; device clock doesn't decide scoring or submission.
- Reference only as a design source. Remove little explanatory/demo comments, preserve functional microcopy. User-approved logo overrides old references.
- Payment UI intentionally inactive pending Part 15.

## Verification boundary

Python source tests, backend route/source tests and stand-alone Kotlin session-wire-policy JVM test passed offline. These do **not** prove Android compilation, emulator rendering, 25-screen visual accuracy, backend correctness under real data, and production readiness. These gates remain explicitly OPEN.
