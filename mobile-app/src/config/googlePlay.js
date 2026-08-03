const GOOGLE_PLAY_PACKAGE_NAME = 'in.vertexexam.app';

const GOOGLE_PLAY_PRODUCTS = {
  premium_monthly_129: {
    id: 'premium_monthly_129',
    type: 'subs',
    purchaseType: 'subscription',
    pricingPlanSlug: 'premium-30-day-pack',
    label: 'Monthly',
    description: '30 days premium access.',
    aliases: ['premium_monthly'],
  },
  premium_half_yearly: {
    id: 'premium_half_yearly',
    type: 'subs',
    purchaseType: 'subscription',
    pricingPlanSlug: 'premium-half-yearly-pack',
    label: 'Half Yearly',
    description: '6 months premium access.',
    aliases: ['premium_half_yearly_899'],
  },
  premium_yearly: {
    id: 'premium_yearly',
    type: 'subs',
    purchaseType: 'subscription',
    pricingPlanSlug: 'premium-1-year-pack',
    label: 'Yearly',
    description: '12 months premium access.',
    aliases: ['premium_yearly_1499'],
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
