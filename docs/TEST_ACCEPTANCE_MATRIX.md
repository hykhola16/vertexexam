# Acceptance tests — cumulative, release blocking

## Part 01 foundation acceptance

| Test | Mechanism | Done condition |
|---|---|---|
| Release identity | Python source/JSON asserts | `2.0.15` / code `36` in Android + release contract |
| 25-screen reference coverage | Registry validates IDs/names | Exactly IDs 01–25, unique each |
| Legacy exclusions | Contract checks | Community/jobs/vini/referral/partner/youtube_v1 disabled |
| Android adaptive policy | Kotlin/JUnit tests pending Gradle | 320/599 compact, 600 medium, 840 expanded |
| OTP domain contract | PHP smoke | 6-digit, 600s, cooldown, attempts, E164 normalization |
| Responsive web showcase | Playwright browser screenshot/assertions | No document x-overflow at target widths, view switch/drawer/theme works |
| Source PNG asset completeness | verifier | **WARN/BLOCKED** until original Library PNGs added |
| Android build | `:app:assembleDebug` | **NOT RUN**, Gradle wrapper/toolchain unavailable |
| Laravel boot | Composer install, artisan, MySQL | **NOT RUN**, dependencies unavailable |

## Part 12–13 web/admin acceptance

- Viewports CSS px: 320/360/393/430/768/1024/1280/1440/1920.
- Browser zoom 50/75/100/125/150/200/300/400%: no horizontal page overflow where reflow applicable; no cut/overlapping labels or inaccessible save actions.
- Mobile navigation, desktop sidebar, focus trap in dialogs, keyboard/tab/escape, inputs, filtering, long IDs/Hindi, screen-reader live error summary, touch targets.
- Desktop Chrome/Edge/Firefox and relevant mobile Chromium/Safari; loading/empty/error/retry states; screenshot regression for each page class.
- Auth, results, student views and admin role permission verified server-side; never depend on hidden frontend buttons for security.

## Part 14 Android acceptance

- All **25** screens compared with approved exact source images at baseline: icons, photographs, charts, card radii, visual balance, header/bottom nav, text, graphics, state colors and interactions.
- Compact 320/360/393dp; medium 600/700dp; expanded 840dp+; large fonts/display scaling; split-screen/foldables and landscape. Reflow rather than shrink entire screenshot.
- Mock/practice app death/rotation/network retry preserve selected answer, current question and server-based deadline. Pinch-zoom question images only.
- Dark/light/system themes, text rendering Hindi+English, screen readers/semantics and reduced motion.

## Part 16 product acceptance

- Fresh device + upgrade from Play install package, migration accounts, payment/entitlement restoration, MSG91 registered sender live approved template test, GSM activation/expiry, notification consent.
- Random/duplicate attempt/finalization, wrong key dispute/regrading, low confidence, recovery unrelated mock, question shortages, client tampering, replayed webhook, queue backlog, long database query and concurrency.
- Report coverage/results, reproducible staging images, production rollback, secrets/password/OTP log audit, signed AAB package/versionCode/signing verification.

**Stop condition:** high-impact P0/P1 errors, inability to prove payment or evidence integrity, unverified original UI assets, missing Android build or broken responsive controls block release. `Part01` has documented incomplete checks and must not be confused with a release.
