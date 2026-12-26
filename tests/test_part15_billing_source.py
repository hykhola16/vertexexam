"""Part 15 integration source-contract tests. Static only: require provider sandbox/E2E for release."""
import re
import unittest
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
def source(path):return (ROOT/path).read_text(encoding='utf-8')
PLAY=source('android/app/src/main/java/in/vertexexam/app/ui/PlayBillingScreens.kt')
API=source('backend/routes/api.php')
WEB=source('web/assets/student-app.js')
GATE=source('backend/app/Services/Billing/GooglePlayGateway.php')
VERIFY=source('backend/app/Services/Billing/GoogleSubscriptions.php')
CF=source('backend/app/Services/Billing/CashfreeCheckout.php')
CF_GATE=source('backend/app/Services/Billing/CashfreeGateway.php')
ENT=source('backend/app/Services/Billing/Entitlements.php')
EVENT=source('backend/app/Services/Billing/BillingEventReceiver.php')
IMPORT=source('backend/app/Console/Commands/ImportLegacyVertexExam.php')
LINK=source('backend/app/Console/Commands/LinkLegacyVertexExamUser.php')

class BillingPart15SourceContracts(unittest.TestCase):
    def test_three_existing_play_ids_only(self):
        for item in ('premium_monthly_129','premium_half_yearly','premium_yearly'):
            self.assertIn(item,PLAY)
            self.assertIn(item,source('backend/database/seeders/BillingPlanSeeder.php'))
        self.assertNotIn('ai_coins_',PLAY)
    def test_admin_plan_crud_and_android_release_guard(self):
        routes=source('backend/routes/api.php')
        admin=source('web/assets/admin-panel.js')
        catalog=source('backend/app/Services/Billing/BillingCatalog.php')
        student=source('backend/app/Http/Controllers/Api/V1/Billing/StudentBillingController.php')
        for action in ('createPlan','updatePlan','archivePlan','deletePlan'):
            self.assertIn(action,routes)
        for label in ('Create Plan','Edit Plan: ','Delete Unused','Android Support'):
            self.assertIn(label,admin)
        self.assertIn('android_client_supported',catalog)
        self.assertIn('android_client_supported',PLAY)
        self.assertIn('plan.string("play_product_id") in approvedProducts',PLAY)
        self.assertNotIn('in:monthly,half_yearly,yearly',student)
    def test_used_plan_history_and_approved_products_are_protected(self):
        manager=source('backend/app/Services/Billing/BillingPlanManager.php')
        verify=source('backend/app/Services/Billing/GoogleSubscriptions.php')
        for action in ('billing.plan.created','billing.plan.updated','billing.plan.archived','billing.plan.deleted'):
            self.assertIn(action,manager)
        self.assertIn('Plans with orders, purchases, renewals or entitlements must be archived',manager)
        self.assertIn('Used or Android-approved plans require a new plan version',manager)
        self.assertIn('PLAY_PLAN_NOT_AVAILABLE_FOR_NEW_PURCHASES',verify)
    def test_play_billing_version_nine(self):
        self.assertIn('billing-ktx:9.1.0',source('android/app/build.gradle.kts'))
    def test_android_play_and_cashfree_user_choice(self):
        self.assertIn('onAlternative',PLAY)
        self.assertIn('billing/android/cashfree/orders',PLAY)
        self.assertIn('BillingClient',PLAY)
        self.assertIn('launchBillingFlow',PLAY)
        self.assertNotIn('WebView',PLAY)
    def test_purchase_confirmation_does_not_reenter_restore_loop(self):
        self.assertIn('fun connect(restorePurchases:Boolean=true)',PLAY)
        self.assertIn('play.connect(shouldRestore)',PLAY)
        self.assertIn('play.connect(false)',PLAY)
        self.assertIn('acknowledgement_pending',VERIFY)
        self.assertIn('billing:reconcile --limit=50',source('backend/routes/console.php'))
    def test_cashfree_pending_order_can_be_recovered(self):
        self.assertIn("billing/cashfree/pending",API)
        self.assertIn('cashfreePending',source('backend/app/Http/Controllers/Api/V1/Billing/StudentBillingController.php'))
        self.assertIn('cashfree-check',WEB)
        self.assertIn("billing/orders",API)
        self.assertIn('acknowledgement_status',source('backend/public/assets/admin-panel.js'))
    def test_web_cashfree_only(self):
        self.assertIn('billing/cashfree/orders',WEB)
        self.assertIn('sdk.cashfree.com/js/v3/cashfree.js',WEB)
        self.assertIn('cashfree.checkout(',WEB)
        self.assertNotIn('premium_monthly_129',WEB)
    def test_product_details_not_hardcoded_prices_on_android(self):
        self.assertIn('queryProductDetailsAsync',PLAY)
        self.assertIn('pricingPhaseList',PLAY)
        self.assertIn('formattedPrice',PLAY)
        self.assertNotIn('₹99',PLAY)
        self.assertIn('setOfferToken',PLAY)
    def test_play_account_binding(self):
        self.assertIn('setObfuscatedAccountId',PLAY)
        self.assertIn('obfuscatedExternalAccountId',VERIFY)
        self.assertIn('PURCHASE_ACCOUNT_PROOF_REQUIRED',VERIFY)
        self.assertIn('PURCHASE_OWNED_BY_OTHER_ACCOUNT',ENT)
    def test_play_api_v2(self):
        self.assertIn('/purchases/subscriptionsv2/tokens/',GATE)
        self.assertIn('subscriptionState',VERIFY)
        self.assertIn("'lineItems'",VERIFY)
        self.assertIn('expiryTime',VERIFY)
        self.assertIn('acknowledgementState',VERIFY)
    def test_pending_never_grants(self):
        self.assertIn('Purchase.PurchaseState.PENDING',PLAY)
        self.assertIn('SUBSCRIPTION_STATE_ACTIVE',VERIFY)
        self.assertNotIn("'SUBSCRIPTION_STATE_PENDING'",VERIFY)
    def test_play_acknowledge_server_side(self):
        self.assertIn('this->google->acknowledge',VERIFY)
        self.assertIn(':acknowledge',GATE)
        self.assertIn('ACKNOWLEDGEMENT_STATE_PENDING',VERIFY)
    def test_upgrade_linked_token_guard(self):
        self.assertIn('linkedPurchaseToken',VERIFY)
        self.assertIn('LINKED_PURCHASE_ACCOUNT_MISMATCH',VERIFY)
        self.assertIn('UNLINKED_RTDN_TOKEN_REQUIRES_RECONCILIATION',VERIFY)
    def test_web_checkout_from_server_generated_order(self):
        self.assertIn('createOrder(',CF)
        self.assertIn('order_amount',CF)
        self.assertIn('web_price_paise',CF)
        self.assertIn('payment_session_id',CF)
        self.assertIn("$verified['order_amount']",CF)
    def test_web_payment_provider_requery(self):
        self.assertIn('->order($external)',CF)
        self.assertIn('->payments($external)',CF)
        self.assertIn('->refunds($external)',CF)
        self.assertIn("'SUCCESS'",CF)
        self.assertIn('CASHFREE_ORDER_AMOUNT_MISMATCH',CF)
    def test_cashfree_signature(self):
        self.assertIn('hash_hmac',CF_GATE)
        self.assertIn('hash_equals',CF_GATE)
        self.assertIn('x-webhook-timestamp',source('backend/app/Http/Controllers/Api/V1/Billing/ProviderWebhookController.php'))
        self.assertIn('x-webhook-signature',source('backend/app/Http/Controllers/Api/V1/Billing/ProviderWebhookController.php'))
    def test_idempotent_purchases_and_webhooks(self):
        schema=source('backend/database/migrations/2026_11_05_000026_create_billing_entitlements.php')
        self.assertIn("$t->unique(['provider','provider_ref_hash'])",schema)
        self.assertIn("$t->unique(['provider','event_key_hash'])",schema)
        self.assertIn('lockForUpdate()',ENT)
        self.assertIn('insertOrIgnore',EVENT)
    def test_cashfree_expiry_anchored_not_repeated(self):
        self.assertIn("$existing->starts_at",CF)
        self.assertIn('addDays',CF)
        self.assertIn("'started_at'=>$start->toIso8601String()",CF)
        self.assertIn("$attributes['starts_at']",ENT)
    def test_rtdn_identity(self):
        self.assertIn('tokeninfo',EVENT)
        self.assertIn('pubsub_audience',EVENT)
        self.assertIn('pubsub_service_email',EVENT)
        self.assertIn('email_verified',EVENT)
        self.assertNotIn("subscriptionNotification']['subscriptionId'",EVENT)
    def test_rtdn_queue_and_retry(self):
        job=source('backend/app/Jobs/Billing/ProcessBillingEvent.php')
        self.assertIn('implements ShouldQueue',job)
        self.assertIn('public int $tries=7',job)
        self.assertIn('dead_letter',job)
        self.assertIn('onQueue(\'billing\')',EVENT)
        self.assertNotIn('afterResponse()',EVENT)
    def test_same_backend_both_platforms(self):
        for item in ('billing/entitlement','billing/google/verify','billing/cashfree/orders','billing/history'):
            self.assertIn(item,API)
        self.assertIn('billing/entitlement',PLAY)
        self.assertIn('billing/entitlement',WEB)
        self.assertIn("'tier'",ENT)
    def test_tier_gated_on_server(self):
        policy=source('backend/app/Services/Billing/FreePremiumPolicy.php')
        self.assertIn('assertMock',policy)
        self.assertIn('assertPractice',policy)
        self.assertIn('FREE_MOCK_LIMIT_REACHED',policy)
        self.assertIn('FREE_PRACTICE_DAILY_LIMIT_REACHED',policy)
        self.assertIn('->assertMock(',source('backend/app/Services/Attempts/AttemptEngine.php'))
        self.assertIn('->assertPractice(',source('backend/app/Services/Practice/PracticeSessionService.php'))
        self.assertIn("'trial'=>false",policy)
        self.assertIn("'ads'=>false",policy)
    def test_weakness_evidence_masked_at_api(self):
        a=source('backend/app/Http/Controllers/Api/V1/StudentWeaknessController.php')
        self.assertIn('PREMIUM_REQUIRED_FOR_WEAKNESS_DETAILS',a)
        self.assertIn('upgrade_required',a)
        self.assertIn('->active(',a)
    def test_legacy_archive_encrypted_password_removed(self):
        self.assertIn('Crypt::encryptString',IMPORT)
        self.assertIn('unset($data[\'password\']',IMPORT)
        self.assertIn('source_row_sha256',IMPORT)
        self.assertIn('longText',source('backend/database/migrations/2026_11_05_000027_create_legacy_encrypted_archive.php'))
    def test_legacy_manual_identity_confirmation(self):
        self.assertIn('phone_verified_at',LINK)
        self.assertIn('Manually reviewed verified phone',LINK)
        self.assertIn('awaiting_provider',LINK)
        self.assertIn('LEGACY_TOKEN_OWNERSHIP_CONFLICT',LINK)
        self.assertIn('verifyForStudent',source('backend/app/Console/Commands/VerifyLegacyPurchases.php'))
    def test_migration_dryrun_default(self):
        self.assertIn("{--commit",IMPORT)
        self.assertIn("if(!$commit)continue",IMPORT)
        self.assertIn('batch_sha256',IMPORT)
    def test_admin_permissions(self):
        self.assertIn('permission:billing.manage',API)
        self.assertIn('permission:billing.read',API)
        self.assertIn('billing.plan.updated',source('backend/app/Services/Billing/BillingPlanManager.php'))
    def test_gsm_excluded_part15(self):
        manifest=source('backend/app/Services/Admin/AdminSections.php')
        self.assertRegex(manifest,r"'id'=>'gsm'.*'kind'=>'editor'.*'status'=>'active'")
        self.assertNotIn('billing/gsm',API)
    def test_copied_web_deploy_assets_identical(self):
        for path in ('assets/student-app.js','assets/admin-panel.js','pricing.html'):
            self.assertEqual((ROOT/'web'/path).read_bytes(),(ROOT/'backend/public'/path).read_bytes())

if __name__=='__main__':unittest.main()
