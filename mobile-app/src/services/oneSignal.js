import Constants, { ExecutionEnvironment } from 'expo-constants';
import { Platform } from 'react-native';

let resolvedOneSignal = null;
let oneSignalResolutionError = null;
let oneSignalResolutionReason = null;
let lastResolutionAttemptAt = 0;

export function isExpoGoRuntime() {
  return Constants.executionEnvironment === ExecutionEnvironment.StoreClient;
}

export function getOneSignalClient(options = {}) {
  const forceRetry = options?.forceRetry === true;

  if (Platform.OS === 'web') {
    oneSignalResolutionReason = 'web_unsupported';
    return null;
  }

  if (isExpoGoRuntime()) {
    oneSignalResolutionReason = 'expo_go_unsupported';
    return null;
  }

  if (resolvedOneSignal && !forceRetry) {
    oneSignalResolutionReason = 'ready';
    return resolvedOneSignal;
  }

  const now = Date.now();

  if (
    !forceRetry
    && oneSignalResolutionError
    && now - lastResolutionAttemptAt < 2000
  ) {
    return null;
  }

  lastResolutionAttemptAt = now;
  oneSignalResolutionError = null;

  try {
    const module = require('react-native-onesignal');
    const client =
      module?.OneSignal
      ?? module?.default?.OneSignal
      ?? module?.default
      ?? null;

    const hasExpectedMethods = Boolean(
      client
      && typeof client.initialize === 'function'
      && typeof client.login === 'function'
      && typeof client.logout === 'function'
      && client.Notifications
      && typeof client.Notifications.getPermissionAsync === 'function'
      && typeof client.Notifications.canRequestPermission === 'function'
      && typeof client.Notifications.requestPermission === 'function'
      && client.User
      && client.User.pushSubscription
      && typeof client.User.pushSubscription.getIdAsync === 'function'
      && typeof client.User.pushSubscription.getTokenAsync === 'function'
      && typeof client.User.pushSubscription.getOptedInAsync === 'function'
      && typeof client.User.pushSubscription.optIn === 'function'
      && typeof client.User.pushSubscription.optOut === 'function'
    );

    if (!client || !hasExpectedMethods) {
      oneSignalResolutionReason = 'native_module_invalid_export';
      oneSignalResolutionError = new Error('react-native-onesignal loaded but OneSignal export was invalid.');

      console.error('[OneSignal] Invalid module export', {
        runtime: isExpoGoRuntime() ? 'expo_go' : Platform.OS,
        exportedKeys: module ? Object.keys(module) : [],
      });

      resolvedOneSignal = null;
      return null;
    }

    resolvedOneSignal = client;
    oneSignalResolutionReason = 'ready';
    return resolvedOneSignal;
  } catch (error) {
    oneSignalResolutionError = error;
    oneSignalResolutionReason = 'native_module_unavailable';
    resolvedOneSignal = null;

    console.error('[OneSignal] Native module resolution failed', {
      runtime: isExpoGoRuntime() ? 'expo_go' : Platform.OS,
      name: error?.name || 'Error',
      message: error?.message || 'Unknown error',
    });
  }

  return null;
}

export function getOneSignalResolutionError() {
  return oneSignalResolutionError;
}

export function getOneSignalResolutionReason() {
  return oneSignalResolutionReason;
}

export function supportsNativePushPermissions() {
  return (Platform.OS === 'android' || Platform.OS === 'ios') && !isExpoGoRuntime();
}
