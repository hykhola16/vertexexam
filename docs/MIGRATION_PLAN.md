# Legacy-to-V2 migration strategy (Part 15)

Legacy reference ZIP: `vertexexamai-main (8).zip`. It contains Laravel, React Native/Expo app and unused features. **Do not** reuse its mobile framework or import legacy feature tables blindly.

1. Dump/backup database; record row counts, charset, indexes and user identity relationships. Preserve proof of existing active subscriptions/purchases.
2. Build mapping table `legacy_id -> v2_id` with immutable source IDs and rule revision. Resolve duplicates by normalized verified mobile, never by approximate name.
3. Account migration includes password hash compatibility, phone normalization, consent, verified email. Consider secure forced reset for hashes that cannot be validated.
4. Import exam taxonomy, questions/translations/media, quality status and source versions before mocks/results. Drop legacy jobs/community/Vini/referral/partner links entirely.
5. Mock/attempt/answer history only where question snapshots and item IDs are provably mapped; unmatched history archived with migration report rather than fabrication.
6. Subscription/entitlement migration requires provider reconciliation and audit; never grant paid access solely from a client record.
7. GSM village data seeded from approved official administrative lists with source/last verified. Activation grants scoped access on server.
8. Dry run, verify record counts/hash sample reports, support rollback (snapshots + reversible triggers), freeze writes, delta sync, cutover and sign-off.

Identity invariant: existing Android package `in.vertexexam.app` must stay consistent for an update. Upgrading from Expo to native Kotlin is allowed only with same applicationId/signing and valid Play billing/data migration, verified at Part 16.
