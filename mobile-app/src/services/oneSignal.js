import { Platform, TurboModuleRegistry } from 'react-native';

let resolvedOneSignal;
let didResolveOneSignal = false;

export function getOneSignalClient() {
  if (Platform.OS === 'web') {
    return null;
  }

  // Expo Go / non-native builds do not include the OneSignal TurboModule.
  // Avoid requiring the package at all unless the native module is present.
  if (!TurboModuleRegistry.get('OneSignal')) {
    return null;
  }

  if (didResolveOneSignal) {
    return resolvedOneSignal;
  }

  didResolveOneSignal = true;

  try {
    const module = require('react-native-onesignal');
    resolvedOneSignal = module?.OneSignal || module?.default || module || null;
  } catch {
    resolvedOneSignal = null;
  }

  return resolvedOneSignal;
}

export function supportsNativePushPermissions() {
  return Platform.OS === 'android' || Platform.OS === 'ios';
}
