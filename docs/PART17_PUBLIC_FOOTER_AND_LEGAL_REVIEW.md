# Vertex Exam — Shared Public Footer & Policy Pages (November 8, 2026)

## Delivery
Parts 01–16 cumulative source, focused public footer + legal content revision. **Not a legally certified document set, live deployment, real payment integration test, or final Part 17 release.**

## Changed or added
- One canonical HTML footer (identical source on all 16 public marketing/GSM/legal pages), with 23 functional hrefs: Platform, About & Mission, Support, Legal & Payments, public disclaimer.
- New shared style: `web/assets/unified-footer.css`; adaptive 4-column Desktop/2-column Mobile with focus states, no horizontal overflow in isolated Chromium previews at 1280, 390 and 320px.
- Expanded: `privacy.html`, `terms.html`, `refunds.html` (formerly Part 13 placeholders).
- Added: `cancellation.html`, `delivery.html`, `grievance.html`, `data-rights.html` and `assets/legal-pages.css`.
- Updated the obsolete Part 13/15 statements on `about.html`, `help.html`, `contact.html`.
- `gsm/register.html` required acknowledgement links to Privacy, Terms, Refunds, Delivery; student plan screen now links to current policies before Cashfree purchase.
- `scripts/sync_part13_web.py` syncs GSM assets as well as HTML (previously might skip web/gsm/assets/* changes).
- `web/sitemap.xml` contains public overview pages, not unapproved legal drafts; legal pages have `noindex,follow` until approved.
- `web` → `backend/public` synchronized.

## Financial/personal data details reflected
1. Cashfree handles Website Premium and GSM contributions. Google Play is the Android subscription provider. Exact fees/prices and renewal must be shown in real checkout.
2. A paid order or browser redirect alone does not establish entitlement; server/provider verification applies.
3. GSM supporters are unlimited; separate annual fee and optional additional support. Activation is subject to verified payment, administrator schedule, and user eligibility; honour artwork is digital only.
4. Address change requires Admin approval and may affect GSM entitlement; original private paid Premium records remain independent.
5. Public acknowledgement and voluntary name-display consent are separate.
6. No blanket no-refund guarantee; rights according to provider rules, facts and applicable law.

## MANDATORY production/legal release blockers — operator must supply / confirm
- [ ] Registered business/legal entity name, constitution/type, registration ID and address ownership.
- [ ] Verified official email, support phone and grievance officer name/contact (including display, role, statutory response timeline).
- [ ] Tax/GSTIN status, invoice format, actual taxes/fee settings, whether separate voluntary contributions are taxable, approved donation/service wording.
- [ ] Cashfree subscription/one-time terms; Google Play base plans and renewal disclosures; cancellation and refund criteria & timelines under Indian consumer law.
- [ ] Actual detailed retention/deletion policy for identity, performance, financial and log records; backups, subprocessors, storage locations, cross-border processing if any.
- [ ] DPDP 2023 Act/2025 Rules phased commencement compliance plan, standalone notices, children's data safeguards and parents/guardians verification if minors permitted.
- [ ] Public recognition consent withdrawal + evidence of opt-in; message vendor disclosures, cookies/analytics consent if applicable.
- [ ] Security/privacy and receipt/entitlement/grievance backend behavior independently validated in staging.
- [ ] Local legal professional reviews the public text before production; remove `noindex` and the draft publication notice only after approval.
- [ ] Review new/amended e-commerce rules taking effect 2027-01-01 and all other currently applicable legislation.

## Official policy references for legal reviewer
- Government of India MeitY: https://www.meity.gov.in/documents/act-and-policies/digital-personal-data-protection-rules-2025-gDOxUjMtQWa
- Ministry of Consumer Affairs: https://consumeraffairs.gov.in/pages/consumer-protection-acts
- Press Information Bureau on e-commerce amendment: https://www.pib.gov.in/PressReleasePage.aspx?PRID=2308759
- Google Play refunds: https://support.google.com/googleplay/answer/2479637

## How to verify in deployment
- Run `python scripts/sync_part13_web.py` and confirm copies of all page/CSS/JS files in `backend/public`.
- Serve `backend/public` from Laravel HTTPS host and verify `/`, `/gsm`, `/gsm/register`, `/terms.html`, `/privacy.html`, `/refunds.html`, `/cancellation.html`, `/delivery.html`, `/grievance.html`, `/data-rights.html`.
- Test every footer link on 320/390/768/1280/1536px layouts. Test mobile menu and legal page scroll, keyboard focus, Hindi/English readability, WAI/WCAG contrast.
- Ensure GSM registration and Student Premium checkout show policy links before payment, and server records only valid explicit consent.
- Verify real complaints are acknowledged, appropriately escalated, and refunds/charges follow published policy.
- Review and sign off on business and legal details; no assumption of legal compliance solely from source code/tests.
