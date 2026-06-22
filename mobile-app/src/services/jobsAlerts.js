import AsyncStorage from '@react-native-async-storage/async-storage';
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

const asyncStorageClient = AsyncStorage?.default || AsyncStorage;
const secureStoreClient = SecureStore?.default || SecureStore;

const JOBS_ALERTS_INSTALLATION_UUID_KEY = 'vertexexam.jobs_alerts.installation_uuid';
const JOBS_ALERTS_DEVICE_PUBLIC_ID_KEY = 'vertexexam.jobs_alerts.public_id';
const JOBS_ALERTS_DEVICE_SECRET_KEY = 'vertexexam.jobs_alerts.device_secret';

export function createEmptyJobsAlertPreferences() {
  return {
    all_jobs: false,
    recruitment_ids: [],
    organizations: [],
    departments: [],
    states: [],
    districts: [],
    categories: [],
    exams: [],
    event_types: [],
  };
}

export function createEmptyJobsAlertOptions() {
  return {
    recruitments: [],
    organizations: [],
    departments: [],
    states: [],
    districts: [],
    categories: [],
    exams: [],
    event_types: [],
  };
}

export function normalizeJobsAlertPayload(payload = {}) {
  return {
    options: payload?.options || createEmptyJobsAlertOptions(),
    preferences: payload?.preferences || createEmptyJobsAlertPreferences(),
    device: payload?.device || null,
    meta: payload?.meta || {},
  };
}

export function buildJobsAlertPlatformLabel() {
  if (Platform.OS === 'ios') {
    return 'ios';
  }

  if (Platform.OS === 'android') {
    return 'android';
  }

  return 'web';
}

export function generateAnonymousInstallationUuid() {
  if (typeof globalThis?.crypto?.randomUUID === 'function') {
    return globalThis.crypto.randomUUID();
  }

  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (char) => {
    const random = Math.floor(Math.random() * 16);
    const value = char === 'x' ? random : ((random & 0x3) | 0x8);
    return value.toString(16);
  });
}

export async function getJobsAlertInstallationUuid() {
  const existing = await asyncStorageClient.getItem(JOBS_ALERTS_INSTALLATION_UUID_KEY);

  if (existing) {
    return existing;
  }

  const created = generateAnonymousInstallationUuid();
  await asyncStorageClient.setItem(JOBS_ALERTS_INSTALLATION_UUID_KEY, created);

  return created;
}

export async function loadJobsAlertIdentity() {
  const [publicId, deviceSecret] = await Promise.all([
    secureStoreClient.getItemAsync(JOBS_ALERTS_DEVICE_PUBLIC_ID_KEY).catch(() => null),
    secureStoreClient.getItemAsync(JOBS_ALERTS_DEVICE_SECRET_KEY).catch(() => null),
  ]);

  return {
    public_id: `${publicId || ''}`.trim(),
    device_secret: `${deviceSecret || ''}`.trim(),
  };
}

export async function saveJobsAlertIdentity(identity = {}) {
  const publicId = `${identity?.public_id || ''}`.trim();
  const deviceSecret = `${identity?.device_secret || ''}`.trim();

  if (!publicId || !deviceSecret) {
    return {
      public_id: publicId,
      device_secret: deviceSecret,
    };
  }

  await Promise.all([
    secureStoreClient.setItemAsync(JOBS_ALERTS_DEVICE_PUBLIC_ID_KEY, publicId).catch(() => null),
    secureStoreClient.setItemAsync(JOBS_ALERTS_DEVICE_SECRET_KEY, deviceSecret).catch(() => null),
  ]);

  return {
    public_id: publicId,
    device_secret: deviceSecret,
  };
}

export async function clearJobsAlertIdentity() {
  await Promise.all([
    secureStoreClient.deleteItemAsync(JOBS_ALERTS_DEVICE_PUBLIC_ID_KEY).catch(() => null),
    secureStoreClient.deleteItemAsync(JOBS_ALERTS_DEVICE_SECRET_KEY).catch(() => null),
  ]);
}
