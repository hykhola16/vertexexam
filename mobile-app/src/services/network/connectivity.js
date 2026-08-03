import NetInfo from '@react-native-community/netinfo';

export async function getConnectivitySnapshot() {
  try {
    const state = await NetInfo.fetch();
    const isConnected = state?.isConnected !== false;
    const isInternetReachable = state?.isInternetReachable;
    const online = isConnected && isInternetReachable !== false;

    return {
      online,
      isConnected,
      isInternetReachable,
      type: `${state?.type || 'unknown'}`.trim() || 'unknown',
    };
  } catch {
    return {
      online: null,
      isConnected: null,
      isInternetReachable: null,
      type: 'unknown',
    };
  }
}

export function isOfflineSnapshot(snapshot = null) {
  return snapshot?.online === false;
}
