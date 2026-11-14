# Image/Icon Asset Inventory

## Original raw assets physically packaged (copied from user ZIP)

- `assets/branding/vertexexam-logo-512.png` (original `public/images/brand/logo-512.png`)
- `assets/branding/vertexexam-logo-192.png` (original `public/images/brand/logo-192.png`)
- `assets/branding/legacy-app-icon.png`, `legacy-adaptive-icon.png`, `legacy-splash-icon.png` (source `mobile-app/assets/*`)
- Exam logo SVGs in `assets/branding/exams/`; these can be migrated only where official/usage requirements are met.
- Android resources `android/app/src/main/res/drawable-nodpi/vertex_brand_logo.jpg` and `vertex_brand_symbol.png`, plus web `web/assets/vertexexam-logo.png`, are copied brand resources.

## All 25 original user-uploaded reference PNGs are now embedded

Each image is available as `assets/reference-screens/screenNN.png`. The per-screen checksum/dimension manifest is under `assets/reference-25-screens/`; the redundant original screenshot ZIP is intentionally excluded. Run `python3 scripts/verify_screen_reference_zip.py` to verify. These are composite UI screenshots, not individual artwork/components.

## Alternate/related generated visual variants noted in Library

- Welcome alternative: `Vertex Exam Onboarding UI: Light and Dark Modes.png`
- Registration alternative: `Vertex Exam Account Registration UI.png`
- Player alternative: `Vertex Exam Mock Test Interface.png`, `Mobile Exam Interface in Blue and White.png`, `HSSC Mock Test Question Interface.png`, `HSSC Mock Test Question Interface(1).png`, `HSSC Mock Test Question Palette.png`
- Results alternative: `Hindi Mock Test Result Dashboard(1).png`
- Practice/result alternative: `Hindi Weakness Practice Dashboard.png`, `Hindi Weakness Practice Dashboard(1).png`
- Profile alternative: `Vertex Exam Profile Dashboard.png`

## Missing independent artwork, to acquire or recreate faithfully

Student hero portrait; graduation clipboard, OTP phone; glowing blue book; test calendar/clipboard; target/dart; question diagrams; checkmarks/recovery chart; premium shield/crown; Village GSM artwork. **Part 01 does not claim their original isolated files are available.** Preserve original visual identity only after extracting/obtaining licensed/approved independent assets, and do not distribute human faces without suitable rights. Assets must have mdpi–xxxhdpi or vector/WebP variants where applicable. Avoid emoji as final icons.

## Ownership & quality gate

Asset record should contain `screen_id`, `reference_filename`, `source`, `license/approval`, `resolution`, `light/dark variants`, `contentDescription`, `hash`, `reviewer`, `approval_status`. A release-blocking CI check must fail when a required screen's approved assets or visual review are missing, when full-screen screenshots are substituted for functionality, or when reference text/data is hard-coded for production.
