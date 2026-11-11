# 16-section Advanced Admin — implementation and permission matrix

| Group | Subpages / actions | Domain Part | Sensitive permission |
|---|---|---:|---|
| 01 Dashboard | KPIs, activity, alerts, custom dates, drill-downs | 12 | analytics.read |
| 02 Students Management | Student 360°, masked directory/CSV, exam-wise Mock/Weakness/Coverage/Practice/Recovery, verified Billing/GSM, Support, Notes, Privacy & Audit | 03/12 | users.read/manage; per-tab learning/results/billing/GSM/support/privacy/audit permissions |
| 03 Exams & Syllabus | exams, subjects, topic/micro graph, prerequisites, versions | 04/12 | content.manage |
| 04 Question Bank | add/edit/retire, bilingual/import, answer key review, reports | 05/12 | question.review/publish |
| 05 Mock & Live | draft/preview/publish, blueprint, schedules, monitoring | 06/12 | mock.publish |
| 06 Weakness Intelligence | rule/policy versions, category evidence, simulations and audit | 09/12 | learning.policy.manage |
| 07 Smart Practice | pack mix, difficulty, freshness, diagnostic rule previews | 10/12 | learning.policy.manage |
| 08 Recovery & Revision | verification thresholds, valid evidence, schedules | 11/12 | learning.policy.manage |
| 09 Analytics | student/subject/exam/test/recovery trends, export | 08/12 | analytics.export |
| 10 Plans & Billing | plan catalog, orders, subscription grants, reconcile, refunds | 15 | billing.manage |
| 11 GSM | villages, applicants, annual fee, receipts, activation, eligible members | 15 | gsm.manage |
| 12 Communications | MSG91 sender/templates, push/email, delivery logs, consent and opt-outs | 03/12 | communications.manage |
| 12a Website Branding | approved logo/favicon, name/tagline, limited colors, SEO and OG, draft/publish/restore | 12/13 | settings.read/write |
| 13 Content/Website | logos, banners, pages, meta tags, footer, FAQs | 12/13 | web.content.manage |
| 14 Support & Security | tickets, reported questions, deletion, admin accounts/roles, audit | 12 | security.manage |
| 15 System Operations | health, queues, errors, backups/restore, secret rotation, job schedules | 02/12/16 | system.manage |

## Old panels excluded

No Jobs Admin, Partner Admin, Vini Chat/Coins, Community Moderation, Jobs Alerts, Referrals; delete their menu/routes and migration-only dead legacy references rather than hiding UI while leaving exposed endpoints.

## Admin UI acceptance

Sidebar expandable desktop; drawer tablet/mobile; full-width and stacked form fields on small screens; search/filter/pagination on large tables; controlled horizontal scroll only for irreducible matrices; all dialogs recoverable and keyboard accessible. Test zoom to 400%, viewport equivalent 320px, Hindi labels and long text. Privileged mutations require CSRF/session and role server checks, confirmation, audit and safe rollback/undo when reasonable.

## Rule change safety

Rules have draft/publish, simulator showing impact on anonymized fixtures, effective timestamp, approvals when appropriate, rollback/version history; changing weight must not silently rewrite old historical verified mastery without explicit recompute version. Expose why each model recommendation was generated.
