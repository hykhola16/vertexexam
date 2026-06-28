import Constants, { ExecutionEnvironment } from 'expo-constants';
import { Platform } from 'react-native';

let resolvedOneSignal = null;
let oneSignalResolutionError = null;
let lastResolutionAttemptAt = 0;

export function isExpoGoRuntime() {
  return Constants.executionEnvironment === ExecutionEnvironment.StoreClient;
}

export function getOneSignalClient(options = {}) {
  const forceRetry = options?.forceRetry === true;

  if (Platform.OS === 'web' || isExpoGoRuntime()) {
    return null;
  }

  if (resolvedOneSignal && !forceRetry) {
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

    if (!client) {
      oneSignalResolutionError = new Error('react-native-onesignal loaded but OneSignal export was not found.');

      console.error('[OneSignal] Invalid module export', {
        exportedKeys: module ? Object.keys(module) : [],
      });

      resolvedOneSignal = null;
      return null;
    }

    resolvedOneSignal = client;
    return resolvedOneSignal;
  } catch (error) {
    oneSignalResolutionError = error;
    resolvedOneSignal = null;

    console.error('[OneSignal] Native module resolution failed', {
      name: error?.name || 'Error',
      message: error?.message || 'Unknown error',
    });
  }

  return null;
}

export function getOneSignalResolutionError() {
  return oneSignalResolutionError;
}

export function supportsNativePushPermissions() {
  return (Platform.OS === 'android' || Platform.OS === 'ios') && !isExpoGoRuntime();
}
