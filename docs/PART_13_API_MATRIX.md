# Part 13 — Browser → Laravel API Contract Matrix

| Browser surface | Existing/added endpoint | Authentication/notes |
|---|---|---|
| Public exam catalog | GET `/api/v1/exams` | Public, published only |
| Public Contact | POST `/api/v1/public/contact` | Added Part 13; throttled, stores inquiry |
| Register | POST `/api/v1/auth/register/start`, `/register/verify` | Verified WhatsApp OTP |
| Login | POST `/api/v1/auth/login/password`, `/login/otp/start`, `/login/otp/verify` | Memory-only bearer token |
| Reset password | POST `/api/v1/auth/password/forgot`, `/verify`, `/reset` | Short-lived reset token |
| Student profile | GET/PATCH `/api/v1/auth/me` | Authenticated |
| Exam preference | PUT `/api/v1/auth/exam-preferences` | Exam scope is stored server-side |
| Sessions / Logout | GET `/api/v1/auth/sessions`, DELETE `/sessions/{id}`, POST `/logout` | Owner-scoped |
| Account deletion | POST `/api/v1/auth/account/deletion-request` | Password and `confirm_deletion` required |
| Exam syllabus | GET `/api/v1/exams/{slug}/syllabus` | Published version |
| Mock list / instructions | GET `/api/v1/exams/{slug}/mocks[?... ]`, `/mocks/{id}/instructions` | Published list |
| Mock start | POST `/api/v1/exams/{slug}/mocks/{id}/attempts` | Server admission & entitlement |
| Mock attempt | GET `/api/v1/attempts/{id}`, `/questions/{pos}`, POST `/heartbeat` | Owner-scoped |
| Mock responses & submit | PUT `/api/v1/attempts/{id}/responses/{pos}`, POST `/submit` | Idempotency/revision/sequence enforced |
| Mock result & review | GET `/api/v1/attempts/{id}/result`, `/review?page=...` | Release policy enforced |
| Live leaderboard | GET `/api/v1/attempts/{id}/leaderboard` | Released participant-only |
| Practice modes & start | GET `/api/v1/exams/{slug}/practice/modes`, POST `/practice/sessions` | Five modes |
| Practice player | GET `/api/v1/student/practice/sessions/{id}`, `/questions/{pos}`; PUT `/responses/{pos}`, POST `/submit` | Owner-scoped |
| Practice result/review | GET `/api/v1/student/practice/sessions/{id}/result`, `/review/{pos}` | Per-question review; not bulk |
| Weakness | GET `/api/v1/exams/{slug}/weakness`, `/priorities`, `/concepts/{id}` | V2 weakness engine |
| Recovery & revision | GET `/api/v1/exams/{slug}/recovery`, `/active`, `/revision/due`; POST `/recovery/sessions` | Independent verification |
| Recovery player/result/review | GET/PUT/POST `/api/v1/student/recovery/sessions/{id}/...` | Positional review, server grade |
| Results & progress | GET `/api/v1/student/results`, `/analytics/progress`, `/analytics/subjects`, `/analytics/topics` | Optional `exam_id`; mock evidence |
| Notifications | GET `/api/v1/student/notifications`, POST `/notifications/{id}/read` | Added Part 13; owner-scoped |
| Support tickets | GET/POST `/api/v1/student/support/tickets` | Student-owned, receipt notification |
| Staff public inquiries | GET `/api/v1/admin/contact-inquiries`, PATCH `/contact-inquiries/{id}` | Added Part13; `support.read` / `support.manage` |
| Question/private media | GET `/api/v1/attempts/.../media/{id}` and practice/recovery equivalents | Bearer-protected binary, no public URL |

**Part 15 reserved:** pricing catalog, payment checkout, invoice, verified GSM registration/entitlements. The Part 13 website explicitly marks these unavailable.
