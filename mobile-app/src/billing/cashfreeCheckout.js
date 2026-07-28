import { CFPaymentGatewayService } from 'react-native-cashfree-pg-sdk';
import { CFEnvironment, CFSession } from 'cashfree-pg-api-contract';

function normalizeCashfreeEnvironment(checkoutMode = '') {
  return `${checkoutMode || ''}`.trim().toLowerCase() === 'production'
    ? CFEnvironment.PRODUCTION
    : CFEnvironment.SANDBOX;
}

function isCashfreeCheckoutSupported() {
  return Boolean(
    CFPaymentGatewayService
    && typeof CFPaymentGatewayService.setCallback === 'function'
    && typeof CFPaymentGatewayService.removeCallback === 'function'
    && typeof CFPaymentGatewayService.doWebPayment === 'function'
    && CFSession
  );
}

function registerCashfreePaymentCallback({ onVerify, onError }) {
  if (!isCashfreeCheckoutSupported()) {
    return () => {};
  }

  CFPaymentGatewayService.setCallback({
    onVerify(orderId) {
      onVerify?.(`${orderId || ''}`.trim());
    },
    onError(error, orderId) {
      onError?.(error || null, `${orderId || ''}`.trim());
    },
  });

  return () => {
    CFPaymentGatewayService.removeCallback();
  };
}

async function startCashfreeWebCheckout({
  paymentSessionId,
  orderId,
  checkoutMode = 'sandbox',
}) {
  if (!isCashfreeCheckoutSupported()) {
    throw new Error('Cashfree mobile checkout is not available in this build.');
  }

  const session = new CFSession(
    `${paymentSessionId || ''}`.trim(),
    `${orderId || ''}`.trim(),
    normalizeCashfreeEnvironment(checkoutMode),
  );

  return CFPaymentGatewayService.doWebPayment(session);
}

export {
  isCashfreeCheckoutSupported,
  normalizeCashfreeEnvironment,
  registerCashfreePaymentCallback,
  startCashfreeWebCheckout,
};
