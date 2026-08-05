const { createRunOncePlugin, withAppBuildGradle } = require('@expo/config-plugins');

const BILLING_VERSION = '9.1.0';

function upsertDependency(contents, language, artifact) {
  const dependencyLine = language === 'kotlin'
    ? `    implementation("com.android.billingclient:${artifact}:${BILLING_VERSION}")`
    : `    implementation "com.android.billingclient:${artifact}:${BILLING_VERSION}"`;
  const existingPattern = new RegExp(
    `^\\s*(?:implementation|api)\\s*\\(?\\s*["']com\\.android\\.billingclient:${artifact}:[^"']+["']\\s*\\)?\\s*$`,
    'gm'
  );

  let updated = contents.replace(existingPattern, '').replace(/\n{3,}/g, '\n\n');

  if (updated.includes(dependencyLine)) {
    return updated;
  }

  const dependenciesMatch = updated.match(/dependencies\s*{/);
  if (!dependenciesMatch || dependenciesMatch.index == null) {
    return contents;
  }

  const insertAt = dependenciesMatch.index + dependenciesMatch[0].length;
  return `${updated.slice(0, insertAt)}\n${dependencyLine}${updated.slice(insertAt)}`;
}

const withPlayBilling91 = (config) => withAppBuildGradle(config, (mod) => {
  const language = mod.modResults.language || 'groovy';
  let contents = mod.modResults.contents;

  contents = upsertDependency(contents, language, 'billing');
  contents = upsertDependency(contents, language, 'billing-ktx');

  mod.modResults.contents = contents;
  return mod;
});

module.exports = createRunOncePlugin(
  withPlayBilling91,
  'with-play-billing-91',
  '1.0.0'
);
