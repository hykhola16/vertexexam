# VertexExam UI-05 — Account, Billing, Bookmarks, Notifications and Settings

## Approved references

- screen21.png: Profile
- screen22.png: Edit Profile
- screen23.png: Plans & Billing
- screen24.png: Notifications
- screen25.png: Settings
- Bookmarks: no approved standalone image; uses the same native design tokens.

The complete reference PNGs are saved in `verification/reference/`. These are for manual visual QA; do not render reference screenshots as full-screen backgrounds.

## Scope and protected invariants

Source base: cumulative UI-01 through UI-04 source ZIP. New `UI05AccountPremium.kt` is composed into six existing routes. The existing `AccountScreens.kt`, `PlayBillingScreens.kt`, `UpgradedReviewScreen.kt`, `NativeState.kt`, networking, auth, player, result, practice and UI-04 files remain byte-for-byte unchanged.

Every mutation uses the existing methods: `editProfile`, `chooseExam`, `openBookmark`, `markNotification`, `setTheme`, `loadSessions`, `revokeSession`, `support`, `loadSupport`, `logout`, `deletionRequest`, BillingViewModel `buy/restore/refresh/connect`.

The UI does not expose unsupported profile photo, DOB, gender, email/phone editing or persisted notification-preference toggles, even if they appear in the approved reference. Those would require separately reviewed backend workflows. Prices come exclusively from Google Play ProductDetails. Premium state comes exclusively from backend entitlement. The original bookmark premium gate remains enforced.

## Verification

Run `python verification/test_ui05_account_wiring.py` and regression suites UI01–UI04. Build with `tools/Test_VertexExam_UI05_Debug.ps1` on a Windows machine with Java 17 and Android SDK 35. Build and connected-device tests are NOT PASS until actually executed; compare real Android screenshots against all five originals and verify billing/OTP/session/logout flows on staging.

Production deployment is a NO-GO until `:app:assembleDebug`, unit/instrumentation tests, server entitlement checks, billing sandbox and device screenshots are verified.
