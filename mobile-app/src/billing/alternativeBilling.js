const ALTERNATIVE_BILLING_PENDING_KEY = 'vertexexam.billing.alternative.pending';

const ORDER_SUCCESS_STATUSES = new Set(['paid', 'refunded', 'partially_refunded']);
const ORDER_TERMINAL_STATUSES = new Set(['paid', 'refunded', 'partially_refunded', 'failed', 'cancelled', 'expired']);
const INTENT_SUCCESS_STATUSES = new Set([
  'paid_unreported',
  'report_queued',
  'reported',
  'refund_report_pending',
  'refund_reported',
  'refunded',
]);
const INTENT_TERMINAL_STATUSES = new Set([
  'reported',
  'failed',
  'cancelled',
  'expired',
  'refund_reported',
  'refunded',
  'report_failed',
]);

function normalizeAlternativeBillingProductId(details = {}, fallbackProductId = '') {
  const products = Array.isArray(details?.products) ? details.products : [];
  const firstProduct = `${products[0] || ''}`.trim();

  if (firstProduct) {
    return firstProduct;
  }

  return `${fallbackProductId || ''}`.trim();
}

function buildAlternativeBillingIntentPayload({
  productId,
  packageName,
  externalTransactionToken,
  basePlanId = null,
  offerId = null,
}) {
  return {
    product_id: `${productId || ''}`.trim(),
    package_name: `${packageName || ''}`.trim(),
    external_transaction_token: `${externalTransactionToken || ''}`.trim(),
    ...(basePlanId ? { base_plan_id: `${basePlanId}`.trim() } : {}),
    ...(offerId ? { offer_id: `${offerId}`.trim() } : {}),
  };
}

function createAlternativeBillingPendingOrder(result = {}, fallback = {}) {
  const intent = result?.intent || {};
  const order = result?.order || {};

  return {
    public_id: `${order?.public_id || fallback?.public_id || ''}`.trim(),
    order_id: `${order?.order_id || fallback?.order_id || ''}`.trim(),
    product_id: `${intent?.product_id || fallback?.product_id || ''}`.trim(),
    payment_session_id: `${order?.payment_session_id || fallback?.payment_session_id || ''}`.trim(),
    checkout_mode: `${order?.checkout_mode || fallback?.checkout_mode || ''}`.trim() || 'sandbox',
    amount: Number(order?.amount ?? fallback?.amount ?? 0),
    currency: `${order?.currency || fallback?.currency || 'INR'}`.trim() || 'INR',
    status: `${order?.status || intent?.status || fallback?.status || 'pending'}`.trim() || 'pending',
    created_at: `${fallback?.created_at || new Date().toISOString()}`.trim(),
    updated_at: new Date().toISOString(),
  };
}

function mergePendingAlternativeBillingOrders(current = [], incoming = []) {
  const merged = new Map();

  [...(Array.isArray(current) ? current : []), ...(Array.isArray(incoming) ? incoming : [])]
    .filter(Boolean)
    .forEach((item) => {
      const publicId = `${item?.public_id || ''}`.trim();
      const orderId = `${item?.order_id || ''}`.trim();
      const key = publicId || orderId;

      if (!key) {
        return;
      }

      merged.set(key, {
        ...merged.get(key),
        ...item,
        public_id: publicId,
        order_id: orderId,
      });
    });

  return Array.from(merged.values());
}

function isAlternativeBillingSuccessResult(result = {}) {
  const orderStatus = `${result?.order?.status || ''}`.trim().toLowerCase();
  const intentStatus = `${result?.intent?.status || ''}`.trim().toLowerCase();

  if (result?.entitlement?.premium_active) {
    return true;
  }

  return ORDER_SUCCESS_STATUSES.has(orderStatus) || INTENT_SUCCESS_STATUSES.has(intentStatus);
}

function isAlternativeBillingTerminalResult(result = {}) {
  const orderStatus = `${result?.order?.status || ''}`.trim().toLowerCase();
  const intentStatus = `${result?.intent?.status || ''}`.trim().toLowerCase();

  return ORDER_TERMINAL_STATUSES.has(orderStatus) || INTENT_TERMINAL_STATUSES.has(intentStatus);
}

function resolveAlternativeBillingStatusMessage(result = {}) {
  const orderStatus = `${result?.order?.status || ''}`.trim().toLowerCase();
  const intentStatus = `${result?.intent?.status || ''}`.trim().toLowerCase();

  if (result?.entitlement?.premium_active || ORDER_SUCCESS_STATUSES.has(orderStatus)) {
    if (result?.google_report?.status === 'reported' || intentStatus === 'reported') {
      return 'Cashfree payment verified. Premium access is active.';
    }

    return 'Cashfree payment verified. Premium access is active and Google reporting is in progress.';
  }

  if (orderStatus === 'failed' || intentStatus === 'failed') {
    return 'Cashfree payment failed. No premium access was added.';
  }

  if (orderStatus === 'cancelled' || intentStatus === 'cancelled') {
    return 'Cashfree checkout was cancelled.';
  }

  if (orderStatus === 'expired' || intentStatus === 'expired') {
    return 'Cashfree checkout expired. Start the purchase again if you still want premium access.';
  }

  return 'Cashfree payment is pending. Premium access will update automatically after server verification.';
}

function isAlternativeBillingEnabled(platformBilling = {}) {
  const serverConfigured = platformBilling?.server_configured ?? platformBilling?.enabled;
  const requestedProgram = `${platformBilling?.requested_program || platformBilling?.program || ''}`.trim();

  return Boolean(
    serverConfigured
    && requestedProgram
    && `${platformBilling?.package_name || ''}`.trim()
  );
}

export {
  ALTERNATIVE_BILLING_PENDING_KEY,
  buildAlternativeBillingIntentPayload,
  createAlternativeBillingPendingOrder,
  isAlternativeBillingEnabled,
  isAlternativeBillingSuccessResult,
  isAlternativeBillingTerminalResult,
  mergePendingAlternativeBillingOrders,
  normalizeAlternativeBillingProductId,
  resolveAlternativeBillingStatusMessage,
};
