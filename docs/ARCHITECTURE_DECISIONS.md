# Architecture decisions (ADR summary)

| ID | Decision | Rationale / exceptions |
|---|---|---|
| ADR-001 | Laravel 12 with MySQL and versioned REST APIs | Existing skill/domain & same backend for web/native |
| ADR-002 | Kotlin + Jetpack Compose, MVVM and feature/domain/repository boundaries | Avoid monolithic JS RN stack; preserve state and responsive layouts |
| ADR-003 | Server authoritative test timer/scoring/entitlements | Prevent client clock, score, purchase tampering; local display is best-effort |
| ADR-004 | Entity graph: Exam→Subject→Master Topic→Category Topic→Micro Concept | Granular evidence and prerequisite paths; questions can map to multiple concepts |
| ADR-005 | Evidence scores separate weakness, confidence, coverage, mastery, behaviour | Small-sample uncertainty must not look like confirmed weakness |
| ADR-006 | Question metadata, explanations, versioning and dispute workflow | Wrong keys must not poison student mastery |
| ADR-007 | Rule-based explainable learning engine V1, statistical calibration later | Sparse question/bank evidence makes unvalidated ML deceptive |
| ADR-008 | GSM entitlement on server (not client plan override) | Village activation and eligibility must be verifiable and revocable |
| ADR-009 | Approved PNG reference registry, reusable UI assets/components | Screenshot is a design reference, never an actual UI layer |
| ADR-010 | Web/admin reflow at 320px CSS equivalent and 400% zoom | Functionality cannot be hidden or clipped |
| ADR-011 | One client app ID `in.vertexexam.app`, `2.0.15 (36)` | Existing Play upgrade identity subject to signing confirmation |
| ADR-012 | Open source/third-party dependency versions pinned and reviewed | Reproducible builds and security patches; only tested pairs upgraded |

## Project boundaries

- `backend/`: Laravel API/DB/queues/domain services (Part 01 scaffold only).
- `android/core/designsystem`: shared theme, gradients, cards, buttons.
- `android/core/adaptive`: responsive policy, window-size based layout.
- `android/app`: native entry/showcase; future `android/feature/**` modules by feature.
- `web/`: Part 01 static design preview; Part 13 production frontend integration is pending.
- `docs/`, `manifests/`, `assets/` source-of-truth rules and original logo files.

Security boundaries: no OTP, MSG91 key, access token, payment secret, student PII in client bundles or public preview. Append-only financial and assessment audit records; idempotent writes; purpose-scoped auth.
