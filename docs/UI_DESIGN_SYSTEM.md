# Premium UI design system — Android + website + admin

## Locked design intent

The 25 user-approved screenshot compositions are primary visual references. Aim for 100% **coverage of required visual elements** (not mathematically identical pixels on different screen proportions). Each screen must preserve intended hierarchy, logo, artwork, gradients, cards, exact text content where approved, semantic status colors, icons, chart shapes and layout. Visual screenshot regression on the baseline target viewport plus manual approval is a release gate.

**Reference assets included:** all 25 original user-uploaded PNG screenshots are physically bundled (exact original ZIP plus extracted `screen01.png`–`screen25.png`); see `manifests/screen_registry.json`. Component-level production UI and matching isolated art assets still require implementation and visual review.

## Extracted direction / starter tokens

| Token | HEX | Purpose |
|---|---|---|
| Royal Blue | `#075BE8` | Primary gradient/button/banner |
| Blue Light | `#3785FF` | Primary gradient start |
| Deep Navy | `#10225B` | Headings and strong contrasts |
| White | `#FFFFFF` | Cards / foreground |
| Canvas | `#F5F7FC` | Light backgrounds |
| Text | `#19263A` | Primary text |
| Emerald | `#0D896B` | Correct/Recovered |
| Orange | `#C2410C` | Needs attention |
| Purple | `#7047B5` | Mark for Review |
| Border | `#D8E4FF` | Card outlines |

These are initial theme tokens approximating the approved visuals, subject to baseline screenshot measurement. They are centrally defined in `VertexTheme.kt` and `web/assets/styles.css`, **not duplicated in every screen**. Do not use color alone to convey status.

### Base components (to extend)

- `VertexTheme()` light/dark; `VertexGradientButton()`; `VertexPremiumCard()`; `VertexStatusPill()` — source included.
- Screen shells (greeting/top bar/title, scroll, hero image, navigation, bottom player controls).
- Cards: hero, statistic KPI, info, weak topic, plan/billing, timeline/progress, error/retry, locked/permission, list.
- Forms: labelled input, password reveal, 6-slot OTP, tabs, accessible dropdown, date range, validation help/error.
- Special: progress rings, charts, test palette, answer card, timer badge, concept/misconception cards, offline/sync status.

### Image and icon policy

1. Bundle *real* logo from legacy ZIP (in `assets/branding/` and Android `res/drawable-nodpi/`). Do not reconstruct the logo from text as substitute.
2. Student hero, glowing book, clipboard, OTP phone, target/brain, premium crown and remaining graphic assets must be separately sourced at production quality and tracked by screen.
3. Use bundled 24-bit/WebP/PNG/vector icons as appropriate. Icons are never drawn from emoji in production. Maintain light/dark variants and pixel-density support.
4. Use content descriptions for informative images; hide purely decorative artwork from accessibility tree.
5. Do not use full-screen PNG background to simulate functional UI.

## Adaptive Android rules

Window width classes: compact `<600dp`, medium `600–839dp`, expanded `>=840dp`; actual `Window` size, including split screen/foldable. The included policy lives in `android/core/adaptive`. Avoid hard-coded 1080x2400/pixel anchoring. Main content uses scrollable layouts; chart/modal control remains accessible with enlarged fonts. Honor `WindowInsets`, `imePadding`, system bars, keyboard, gesture areas, RTL where applicable and landscape. Preserve ViewModel/SavedStateHandle + server-backed answer state when added in Part 14. Pinch zoom only for question images/graphs/formulas, not whole app.

Baseline tests: 320–360dp, 360–400dp, 400–480dp, 600dp+, 840dp+, portrait/landscape, screen rotations, large accessibility fonts, display sizes, light/dark/system, keyboard on mock/practice and billing. Screenshot snapshot tests must cover Screens 10,17,18,20,23 especially.

## Web/Admin zoom and reflow

Test widths 320,360,393,430,768,1024,1280,1440,1920 and zoom 50,75,100,125,150,200,300,400%. At 1280px viewport + 400% zoom ensure ≈320 CSS px reflow. Sidebar→drawer, grids→stack, tables→cards or contained x-scroll; **no global body horizontal scroll** or hidden actions. Touch targets and focus ring; keyboard and screen reader semantics; WCAG 2.2 text resize/reflow and reduced motion. Both public/student and admin require exact same release bar.

## 25-image acceptance protocol

- Get source PNG bytes into `assets/reference-screens/screenNN.png` and confirm selected variants.
- Inventory all required text/illustration/icon/controls in approved source.
- Compare against device screenshot at matching baseline resolution (script in Part 14). Fix missing icons, wrong asset masks, card/radius/shadow/text spacing before approval.
- Repeat against small phone and accessibility setting with **adaptive** layout rather than artificial fixed scaling.
- Reject fake hard-coded user metrics and non-clickable controls. Use mock fixtures only in isolated previews/tests.
