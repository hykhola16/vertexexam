# VertexExam — Website Content / Header / Footer / Banners Admin (Part 2)

**Date:** 2026-11-11  
**Branch:** \`feature/website-branding-admin-20261111\`  
**PR:** #1, DRAFT only; do not merge into \`main\` until full staging verification.

## Scope

Website only. No Android app changes; no OpenAI/Gemini settings or AI question generation. This extends the Website Branding work already on this branch.

The existing Laravel Admin's \`Website & Content\` entry is replaced by a seven-tab **Website Content Manager** editor:
1. Homepage: six reorderable, hideable blocks (Hero, Popular Exams, Smart Features, Why, Plans, GSM); fixed exam-card selection/order; feature-card titles/descriptions/links; 3–8 benefit points. Subscription prices and actual exam data remain controlled by their own backend systems.
2. Header: searchable defined internal destinations, visible toggle, reorder/add/remove menu rows; Home, Exams and Plans protected. Existing Login/Register system actions preserved.
3. Banners: max visible 1–8 (recommended 4), title/subtitle, separate desktop/mobile image, priority, reorder, CTA, enabled toggle, start/end IST picker. Public visibility is evaluated against UTC server time on each request, not by client JavaScript.
4. Footer: edit/reorder columns and links, add custom columns; Privacy, Terms, Refunds, Cancellation, Delivery, Grievance and Data Rights links cannot disappear.
5. Pages & FAQ: optional approved About/Features/Help headings, introduction and additional plain-text paragraphs, up to 25 FAQs, and up to 20 custom informational pages with auto-generated safe slugs at \`/pages/{slug}\`. Contact form, GSM transaction screens and legal policy text are NOT overridden.
6. Media Library: permission-scoped PNG/JPEG/WebP upload, 4 MiB cap, MIME and dimensions validation, selection from dropdowns, archive unused images only. Published, draft, scheduled or historical images cannot be archived.
7. Preview & Publish: desktop/mobile approximate editor preview; Save Draft; audited Publish Now; separately captured future scheduled snapshot; cancel schedule; immutable release history; restore old snapshot as a new published version.

**No raw HTML, CSS or JSON editing is required.** Every field includes brief Hindi help text and limits; normal editors do not need numeric database IDs.

## Architecture

- \`backend/config/website_cms.php\` — safe and backward-compatible default schema.
- \`backend/database/migrations/2026_11_11_000003_create_website_cms.php\` — singleton draft/live/scheduled state, release snapshots, media catalog.
- \`backend/app/Services/WebsiteCms.php\` — validation, approved internal destinations, mandatory links, optimistic concurrency, audited versioning, scheduled copy-on-schedule.
- \`backend/app/Services/WebsiteCmsHtml.php\` — HTML-escaped public presentation. It rewrites only publication-approved homepage/menu/footer/informational areas.
- \`backend/app/Http/Controllers/Api/V1/Admin/WebsiteCmsController.php\` — protected CMS CRUD/scheduling/media APIs.
- \`backend/app/Http/Controllers/Api/V1/PublicCmsPageController.php\` — HTML-escaped custom informational pages.
- \`backend/app/Services/WebsiteBrandingHtml.php\` — integrates existing Part 1 website-branding rendering with Part 2 CMS.
- \`backend/routes/console.php\` — \`website-cms:publish-scheduled\` every minute + manual \`website-cms:publish-due\` command.
- \`web/website-content-admin.html\` and \`web/assets/website-content-admin.*\` — responsive source UI, synced exactly into \`backend/public/\`.
- \`web/assets/website-cms-public.css\` — public CSS applied only after the first CMS Publish.
- Existing Admin \`content.read\` and \`content.manage\` permissions enforce read and write; Staff authentication is still Laravel Sanctum.

## Critical deploy instructions (staging first)

1. Back up the staging DB and uploaded media. Deploy this feature branch to a separate staging environment.
2. From \`backend/\`, run \`php artisan migrate\` to create both the Part 1 Branding table and Part 2 Website CMS tables.
3. Create or verify \`php artisan storage:link\`. Restrict script execution in the public upload directory.
4. From repo root, run \`python3 scripts/sync_part13_web.py\` and confirm frontend/public copies are byte-identical.
5. Ensure web server requests go through Laravel routes, not a CDN serving direct static \`*.html\` files. CMS updates are applied server-side to public HTML.
6. Run \`php -d zend.assertions=1 -d assert.exception=1 tests/contract_website_cms.php\`, \`php -l\` on new PHP files, JS \`node --check\`, Python portable regression tests, Part 17 source preflight.
7. Sign into \`/admin\`. Confirm content.read vs content.manage isolation; no iframe token in URL/localStorage; rate limiting; 403 responses for unauthorized changes.
8. Save a draft with reordered sections, feature cards and banners: public page MUST remain unchanged. Publish and inspect \`view-source:https://staging.../\` without JavaScript. Confirm exact published menu, footer, sections and banners.
9. Verify banner start/end boundaries using server UTC vs IST; max_visible, priorities, inactive banners, responsive image source, scheduling eligibility and invalid uploads.
10. Verify footer legal links cannot be removed even via direct API, malicious URLs and injected HTML are escaped, and a custom page only exists after publish.
11. Verify scheduled snapshot publication via \`php artisan website-cms:publish-due\`, then real \`php artisan schedule:run\` (live schedule cadence) and rollback/restore. Editing a draft after scheduling MUST NOT modify scheduled snapshot.
12. Test media archival while Draft/Published/Scheduled/Historical snapshots reference the image, and concurrent Save/Archive races.
13. Test mobile and desktop: 320px, 360px, 393px, 820px and desktop 1366px; navigations, banners, reordered Why/Plans cards, page copy, FAQ and footer.
14. Verify cache max-age 60 seconds and external CDN invalidation if applicable. Verify custom pages' canonical, meta description and social preview.
15. Review diff and CI on PR #1; keep DRAFT until staging tests, security checks, MySQL migration rollback and backup restore all pass. Merge to \`main\` only on explicit approval after final admin settings work.

## Honest release state

**Source changes committed; staging E2E not yet performed.** GitHub checks must complete, then real Laravel/MySQL/HTTPS browser QA and operator acceptance before this can be considered production-ready. The existing Part 17 production gate remains NO-GO.

The older \`/api/v1/admin/content\` editor/API still exists for compatibility; the new visual Website Content Manager is the default Admin navigation. Existing legal-page publication workflows are intentionally left separate.
