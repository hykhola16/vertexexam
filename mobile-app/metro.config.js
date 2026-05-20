const path = require('path');
const { getDefaultConfig } = require('expo/metro-config');
const { resolve } = require('metro-resolver');

const config = getDefaultConfig(__dirname);
const netInfoCompiledEntry = path.resolve(
  __dirname,
  'node_modules/@react-native-community/netinfo/lib/commonjs/index.js',
);

config.transformer = {
  ...config.transformer,
  async getTransformOptions() {
    return {
      transform: {
        experimentalImportSupport: false,
        inlineRequires: true,
      },
    };
  },
};

config.resolver.resolveRequest = (context, moduleName, platform) => {
  if (moduleName === '@react-native-community/netinfo') {
    return resolve(
      {
        ...context,
        resolveRequest: null,
      },
      netInfoCompiledEntry,
      platform,
    );
  }

  return resolve(context, moduleName, platform);
};

module.exports = config;
