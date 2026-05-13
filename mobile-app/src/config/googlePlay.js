const GOOGLE_PLAY_PACKAGE_NAME = 'in.vertexexam.app';

const GOOGLE_PLAY_PRODUCTS = {
  premium_monthly: {
    id: 'premium_monthly_129',
    type: 'subs',
    purchaseType: 'subscription',
    label: 'Premium Monthly',
    description: 'For serious exam preparation.',
    aliases: ['premium_monthly'],
  },
  ai_coin_30: {
    id: 'ai_coins_30_29',
    type: 'in-app',
    purchaseType: 'consumable',
    label: '30 AI Coins',
    description: 'Extra AI questions.',
    aliases: ['ai_coin_30'],
  },
  ai_coin_100: {
    id: 'ai_coins_100_79',
    type: 'in-app',
    purchaseType: 'consumable',
    label: '100 AI Coins',
    description: 'Extra AI questions.',
    aliases: ['ai_coin_100'],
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
  const normalizedProductId = String(productId || '').trim();
  const directMatch = Object.values(GOOGLE_PLAY_PRODUCTS).find((item) => item.id === normalizedProductId);
  if (directMatch) {
    return directMatch;
  }

  return Object.values(GOOGLE_PLAY_PRODUCTS).find((item) => Array.isArray(item.aliases) && item.aliases.includes(normalizedProductId)) || null;
}

export {
  GOOGLE_PLAY_PACKAGE_NAME,
  GOOGLE_PLAY_PRODUCTS,
  GOOGLE_PLAY_SUBSCRIPTION_IDS,
  GOOGLE_PLAY_CONSUMABLE_IDS,
  GOOGLE_PLAY_PENDING_QUEUE_KEY,
  resolveGooglePlayProduct,
};
