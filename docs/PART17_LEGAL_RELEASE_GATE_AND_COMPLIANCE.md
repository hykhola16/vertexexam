# Vertex Exam — Legal Pages Release Readiness (8 November 2026)

**Status:** Comprehensive release-candidate policy pages plus technical consent/complaint safeguards. **Not an opinion that the entity is legally compliant or that the pages are authorized for commercial publication.** They remain `noindex,follow` and display operator-review notices until verified, signed and deliberately published.

## Pages in scope (identical public footer)

- `/privacy.html` — data categories/purposes, specific retention/backup templates, recipients, hosting/transfers, rights, minors, GSM, billing.
- `/terms.html` — account and exam practice, non-government status, price/disclosure/renewal rules, sponsored entitlement and multiple GSM contributors.
- `/refunds.html` — payment-error/duplicate/service non-delivery handling, refund assessment, cashfree vs Google Play routes, consumer rights, operator-approved processing window.
- `/cancellation.html` — recurring Play subscriptions, prepaid Website Premium, difference between cancellation and refund, GSM contributions.
- `/delivery.html` — digital-only delivery, verified paid status, scheduled sponsored activation, failure support.
- `/grievance.html` — formal complaint categories, acknowledgement tracking, consumer escalation, stricter statutory timelines where applicable, 2027 e-commerce changes.
- `/data-rights.html` — access/correction/deletion/withdrawal requests and verification; address changes need Admin approval.
- `/contact.html` — purpose field, required standalone privacy notice, tracking receipt, copy of complaint, official operator identity added on final publication.

## Production-safe source changes

1. Default legal publication remains blocked (`noindex,follow` plus visible review label). No fake contact names, GSTIN, SLA or retention number is published as confirmed.
2. All policies include structured **operator legal identity and grievance contacts** that the release process fills only from a verified configuration.
3. `config/legal-public.example.json` lists mandatory business disclosures and 9 explicit operator approvals. Example is intentionally invalid.
4. `scripts/publish_verified_legal.py` validates contacts, dates, version, content and signed operational checks. Only the explicit `--publish` flag removes review labels, switches legal pages to indexing, fills verified details and adds sitemap entries; it synchronizes Laravel copies and writes `docs/LEGAL_PUBLICATION_MANIFEST.json`.
5. `backend/database/migrations/2026_11_08_000101_add_legal_consent_evidence.php` adds consent/policy-version records to public inquiries and GSM supporters without deleting existing rows. Public Contact requires acknowledgement, categorizes complaints and returns the complainant an immediately visible copy with reference number. Optional public GSM recognition remains separate from required Terms acceptance.
6. Public Web and Laravel backend/public asset copies are byte-synchronized. No GSM or existing payments were turned on by this change.

## Required operator information and sign-off BEFORE live sales

- [ ] Verify the **legal owner / registered entity**, actual entity form and applicable registration particulars. Verify the published registered business address rather than using a copied reference address without documentation.
- [ ] Confirm an official working customer support email, phone, and designated grievance officer's name, email and phone, with operational monitoring and appropriate compliance escalation.
- [ ] Confirm the exact **GST registration status/tax disclosures**, GSTIN if registered, invoice/receipt implementation, accounting records, classification of annual GSM fee versus voluntary extra support. Do not describe a commercial fee as tax-exempt donation without confirmation.
- [ ] Verify each Cashfree website plan's offer, payment, cancellation and refund behavior against actual checkout; verify each Google Play base plan and its auto-renewal, cancellation and refund settings. Fix any checkout claims that conflict with the public policies.
- [ ] Specify actual account, learning records, location verification, logs, support cases, financial records and backup retention/deletion periods. Verify subprocessors, hosting regions and cross-border transfers against production.
- [ ] Verify treatment of users **under 18**: age detection, parental/guardian consent where required, no unsafe targeted advertising or inappropriate child-data collection; policy alone does not implement safeguards.
- [ ] Verify live standalone notices at every collection screen, policy version evidence, user privacy/data erasure process, optional public-recognition opt-out, OTP/session safety.
- [ ] Establish grievance owner, ticket routing, acknowledgement and resolution monitoring, escalation and consumer copy; the new public Contact API receipt alone is **not** proof of human handling within required SLAs.
- [ ] Review all requirements of the **Consumer Protection (E-Commerce) (Amendment) Rules, 2026, effective 1 January 2027**, as applicable, including clearer seller information and grievance copy/NCH arrangements.
- [ ] Obtain professional Indian legal review/signature for this actual business model and the site's operating states; retain a versioned approval record. Compliance scope (including the IT Intermediary Rules) must be decided based on the services actually operated.
- [ ] Verify backend migration, web contact receipt and refund/consent workflows on a **staging MySQL** server; run real **Cashfree Sandbox and Google Play license tests**. Browser mocks and PHP syntax checks are not substitutes.

## Publication commands (controlled)

Copy `config/legal-public.example.json` OUTSIDE the repository to a secure, authorized path, fill every required value with independently confirmed facts and set all approvals to true only with signed evidence. Do not commit any personal/private approval materials.

```bash
cd Vertex_Exam_Parts_01_to_16
python scripts/publish_verified_legal.py --config /secure/legal-public.json
# After review and approved change window:
python scripts/publish_verified_legal.py --config /secure/legal-public.json --publish
python scripts/sync_part13_web.py
cd backend
php artisan migrate --force
```

Then set deployment `LEGAL_POLICY_VERSION` to **exactly** the approved `policy_version` from the generated manifest. Smoke test legal pages, Contact form, GSM registration, consent storage, mobile menu, cashfree/Play billing descriptions, refunds, all footer links and verify public site status. Confirm actual support/grievance delivery, not just receipt number generation. Rebuild deployment assets and create a rollback snapshot. Production deployment is not performed by this package.

## Regulation/Provider primary references (for reviewers; verify current text)

- Government of India MeitY DPDP 2025 Rules and commencement: https://www.meity.gov.in/documents/act-and-policies/digital-personal-data-protection-rules-2025-gDOxUjMtQWa
- Government PIB, DPDP Rules notification and phased compliance: https://www.pib.gov.in/PressReleasePage.aspx?PRID=2190014
- Government PIB, e-commerce 2026 amendments effective 2027-01-01: https://www.pib.gov.in/PressReleasePage.aspx?PRID=2308759
- Government's e-commerce rules and consumer grievance guidance: https://consumeraffairs.gov.in/
- Government's IT Rules 2021 notices (relevant only if platform is an intermediary under the law): https://www.meity.gov.in/
- Google Play subscription disclosure requirements: https://support.google.com/googleplay/android-developer/answer/9900533
- Google Play subscription management and cancellation: https://support.google.com/googleplay/android-developer/answer/140504

## Evidence levels and what is NOT claimed

Source contract tests, PHP syntax, JavaScript syntax, browser preview layout and mocked API Contact receipt are locally repeatable. They **do not** establish real business identity, live privacy-law compliance, signed legal advice, functionality of payment providers, real MySQL integration, production uptime, or complaint handling performance. Those remain **BLOCKED / NOT VERIFIED** until operator-led release tests.
