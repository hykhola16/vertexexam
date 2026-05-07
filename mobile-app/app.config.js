const appJson = require('./app.json');

const isReleaseBuild =
  process.env.EAS_BUILD_PROFILE === 'production' ||
  process.env.NODE_ENV === 'production';

module.exports = () => {
  const expo = appJson.expo || {};
  const android = expo.android || {};

  return {
    ...expo,
    android: {
      ...android,
      // Keep local/dev HTTP access available for developer builds only.
      usesCleartextTraffic: !isReleaseBuild,
    },
  };
};
