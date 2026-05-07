const GOOGLE_PLAY_PACKAGE_NAME = 'in.vertexexam.app';

const GOOGLE_PLAY_PRODUCTS = {
  premium_monthly: {
    id: 'premium_monthly',
    type: 'subs',
    label: 'Premium Monthly',
    description: 'For serious exam preparation.',
  },
  ai_coin_30: {
    id: 'ai_coin_30',
    type: 'in-app',
    label: '30 AI Coins',
    description: 'Extra AI questions.',
  },
  ai_coin_100: {
    id: 'ai_coin_100',
    type: 'in-app',
    label: '100 AI Coins',
    description: 'Extra AI questions.',
  },
};

const GOOGLE_PLAY_SUBSCRIPTION_IDS = Object.values(GOOGLE_PLAY_PRODUCTS)
  .filter((item) => item.type === 'subs')
  .map((item) => item.id);

const GOOGLE_PLAY_CONSUMABLE_IDS = Object.values(GOOGLE_PLAY_PRODUCTS)
  .filter((item) => item.type === 'in-app')
  .map((item) => item.id);

const GOOGLE_PLAY_PENDING_QUEUE_KEY = 'vertexexam.googleplay.pending.queue';

function resolveGooglePlayProduct(productId = '') {
  return GOOGLE_PLAY_PRODUCTS[String(productId || '').trim()] || null;
}

export {
  GOOGLE_PLAY_PACKAGE_NAME,
  GOOGLE_PLAY_PRODUCTS,
  GOOGLE_PLAY_SUBSCRIPTION_IDS,
  GOOGLE_PLAY_CONSUMABLE_IDS,
  GOOGLE_PLAY_PENDING_QUEUE_KEY,
  resolveGooglePlayProduct,
};
