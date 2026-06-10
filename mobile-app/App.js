import React, { createContext, useContext, useEffect, useMemo, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Alert,
  Animated,
  AppState,
  BackHandler,
  Dimensions,
  Easing,
  FlatList,
  Image,
  InteractionManager,
  Keyboard,
  KeyboardAvoidingView,
  LayoutAnimation,
  Linking,
  Modal,
  Platform,
  Pressable,
  ScrollView,
  Share,
  StyleSheet,
  StatusBar,
  Text,
  TextInput,
  UIManager,
  useWindowDimensions,
  Vibration,
  View,
} from 'react-native';
import { GestureHandlerRootView, Swipeable } from 'react-native-gesture-handler';
import { SafeAreaProvider, SafeAreaView, useSafeAreaInsets } from 'react-native-safe-area-context';
import Ionicons from '@expo/vector-icons/Ionicons';
import AsyncStorage from '@react-native-async-storage/async-storage';
import { Asset } from 'expo-asset';
import { BlurView } from 'expo-blur';
import { LinearGradient } from 'expo-linear-gradient';
import { requireOptionalNativeModule } from 'expo-modules-core';
import * as ImagePicker from 'expo-image-picker';
import { activateKeepAwakeAsync, deactivateKeepAwake } from 'expo-keep-awake';
import * as SecureStore from 'expo-secure-store';
import Svg, { Circle, Defs, Ellipse, G, LinearGradient as SvgLinearGradient, Path, Rect, Stop, SvgXml } from 'react-native-svg';
import mentorTargetSvg from './assets/mentor-target-svg';
import { API_BASE_URL, API_ROOT_URL, buildApiUrl } from './src/config/api';
import { getOneSignalClient, supportsNativePushPermissions } from './src/services/oneSignal';
const bundledAppConfig = require('./app.json');

const isNewArchitectureEnabled = typeof global?.nativeFabricUIManager !== 'undefined';

if (
  Platform.OS === 'android'
  && !isNewArchitectureEnabled
  && UIManager.setLayoutAnimationEnabledExperimental
) {
  UIManager.setLayoutAnimationEnabledExperimental(true);
}
import {
  GOOGLE_PLAY_CONSUMABLE_IDS,
  GOOGLE_PLAY_PACKAGE_NAME,
  GOOGLE_PLAY_PENDING_QUEUE_KEY,
  GOOGLE_PLAY_PRODUCTS,
  GOOGLE_PLAY_SUBSCRIPTION_IDS,
  resolveGooglePlayProduct,
} from './src/config/googlePlay';
import { disconnectViniRealtime, subscribeToStudentSessionUpdates, subscribeToViniRealtime } from './viniRealtime';

const SUPPORT_EMAIL = 'support@vertexexam.in';
const APP_KEEP_AWAKE_TAG = 'VertexExamAppActive';
const GOOGLE_PLAY_UNAVAILABLE_MESSAGE = 'Google Play Billing needs an Android dev or production build. Expo Go does not include the ExpoIap native module.';
const resolvedAsyncStorage = AsyncStorage?.default || AsyncStorage;
const resolvedSecureStore = SecureStore?.default || SecureStore;
const AUTH_TOKEN_STORAGE_KEY = 'vertexexam.auth.token';
const normalizedMentorTargetSvg = mentorTargetSvg
  .replace('<?xml version="1.0" encoding="UTF-8"?>\n', '')
  .replace(
    '<svg version="1.1" xmlns="http://www.w3.org/2000/svg" width="512" height="512">',
    '<svg version="1.1" xmlns="http://www.w3.org/2000/svg" width="512" height="512" viewBox="0 0 512 512" preserveAspectRatio="xMidYMid meet">',
  );
const localAppLogo = require('./assets/app-icon-20260511.png');
let keyboardControllerModule = null;

try {
  keyboardControllerModule = require('react-native-keyboard-controller');
} catch (error) {
  keyboardControllerModule = null;
}

const KeyboardProvider = keyboardControllerModule?.KeyboardProvider || null;
const KeyboardStickyView = keyboardControllerModule?.KeyboardStickyView || null;
const hasKeyboardController = Boolean(KeyboardProvider && KeyboardStickyView);
const localLandingMascot = require('./assets/ai_robot_mascot.webp');
const localReferralPoster = require('./assets/referral-poster.webp');
const MOBILE_APP_VERSION = `${bundledAppConfig?.expo?.version || ''}`.trim();
const MOBILE_APP_BUILD = `${bundledAppConfig?.expo?.android?.versionCode || ''}`.trim();
const expoIapNativeModule = (() => {
  try {
    return typeof requireOptionalNativeModule === 'function'
      ? requireOptionalNativeModule('ExpoIap')
      : null;
  } catch {
    return null;
  }
})();

let ResolvedErrorCode = { UserCancelled: 'user-cancelled' };
let resolvedUseIAP = null;

if (expoIapNativeModule) {
  try {
    const expoIap = require('expo-iap');
    ResolvedErrorCode = expoIap?.ErrorCode || ResolvedErrorCode;
    resolvedUseIAP = typeof expoIap?.useIAP === 'function' ? expoIap.useIAP : null;
  } catch {
    resolvedUseIAP = null;
  }
}

function useFallbackIAP() {
  return {
    connected: false,
    products: [],
    subscriptions: [],
    availablePurchases: [],
    fetchProducts: async () => [],
    requestPurchase: async () => {
      throw new Error(GOOGLE_PLAY_UNAVAILABLE_MESSAGE);
    },
    finishTransaction: async () => null,
    getAvailablePurchases: async () => [],
    reconnect: async () => false,
  };
}

const useSafeIAP = resolvedUseIAP || useFallbackIAP;

function getGooglePlayPurchaseToken(purchase = {}) {
  return `${purchase?.purchaseToken || purchase?.purchaseTokenAndroid || ''}`.trim();
}

function getGooglePlayOrderId(purchase = {}) {
  return `${purchase?.transactionId || purchase?.id || ''}`.trim();
}

function toGooglePlayPendingPurchase(purchase = {}) {
  const productId = `${purchase?.productId || ''}`.trim();
  const purchaseToken = getGooglePlayPurchaseToken(purchase);
  const productMeta = resolveGooglePlayProduct(productId);

  if (!productId || !purchaseToken) {
    return null;
  }

  return {
    product_id: productId,
    purchase_token: purchaseToken,
    purchase_type: productMeta?.purchaseType || null,
    transaction_id: getGooglePlayOrderId(purchase) || null,
    order_id: getGooglePlayOrderId(purchase) || null,
    package_name: `${purchase?.packageNameAndroid || GOOGLE_PLAY_PACKAGE_NAME}`.trim() || GOOGLE_PLAY_PACKAGE_NAME,
    purchase_state: `${purchase?.purchaseState || ''}`.trim() || null,
    queued_at: new Date().toISOString(),
  };
}

function mergePendingGooglePlayPurchases(current = [], incoming = []) {
  const map = new Map();

  [...(Array.isArray(current) ? current : []), ...(Array.isArray(incoming) ? incoming : [])]
    .filter(Boolean)
    .forEach((item) => {
      const purchaseToken = `${item?.purchase_token || ''}`.trim();
      if (!purchaseToken) return;
      map.set(purchaseToken, {
        ...map.get(purchaseToken),
        ...item,
      });
    });

  return Array.from(map.values());
}

function formatGooglePlayDisplayPrice(item = {}, fallbackLabel = '') {
  const displayPrice = `${item?.displayPrice || ''}`.trim();
  if (displayPrice) {
    return displayPrice;
  }

  const priceNumber = Number(item?.price ?? NaN);
  if (Number.isFinite(priceNumber) && priceNumber > 0) {
    return `₹${priceNumber}`;
  }

  return fallbackLabel;
}

function normalizeRupeeAmount(value) {
  const numeric = Number(value);
  if (Number.isFinite(numeric) && numeric >= 0) {
    return numeric;
  }

  const cleaned = `${value || ''}`.replace(/[^\d.]/g, '');
  if (!cleaned) {
    return null;
  }

  const parsed = Number(cleaned);
  return Number.isFinite(parsed) && parsed >= 0 ? parsed : null;
}

function formatRupeeAmount(value, fallbackLabel = '') {
  const amount = normalizeRupeeAmount(value);
  if (!Number.isFinite(amount)) {
    return fallbackLabel;
  }

  return `₹${Math.round(amount)}`;
}

function collectGooglePlayProductAmounts(product = {}) {
  const amounts = new Set();
  const pushAmount = (value) => {
    const parsed = normalizeRupeeAmount(value);
    if (Number.isFinite(parsed) && parsed > 0) {
      amounts.add(Math.round(parsed * 100) / 100);
    }
  };
  const pushMicros = (value) => {
    const micros = Number(value);
    if (Number.isFinite(micros) && micros > 0) {
      amounts.add(Math.round((micros / 1000000) * 100) / 100);
    }
  };

  pushAmount(product?.price);
  pushAmount(product?.displayPrice);

  const offerGroups = [
    product?.subscriptionOffers,
    product?.subscriptionOfferDetails,
    product?.offerDetails,
  ].filter(Array.isArray);

  offerGroups.forEach((offers) => {
    offers.forEach((offer) => {
      pushAmount(offer?.displayPrice);
      pushAmount(offer?.formattedPrice);
      pushMicros(offer?.priceAmountMicros);

      const pricingPhases = [
        offer?.pricingPhases?.pricingPhaseList,
        offer?.pricingPhases,
        offer?.offerPricingPhases?.pricingPhaseList,
      ].filter(Array.isArray);

      pricingPhases.forEach((phases) => {
        phases.forEach((phase) => {
          pushMicros(phase?.priceAmountMicros);
          pushAmount(phase?.formattedPrice);
          pushAmount(phase?.price);
        });
      });
    });
  });

  return Array.from(amounts.values());
}

function googlePlayProductSupportsAmount(product = {}, targetAmount) {
  const expected = normalizeRupeeAmount(targetAmount);
  if (!Number.isFinite(expected) || expected <= 0) {
    return true;
  }

  const availableAmounts = collectGooglePlayProductAmounts(product);
  if (!availableAmounts.length) {
    return false;
  }

  return availableAmounts.some((amount) => Math.abs(amount - expected) < 0.5);
}

function getReferralSourceLabel(source) {
  switch (`${source || ''}`.trim()) {
    case 'partner_referral':
      return 'Partner referral';
    case 'student_referral':
      return 'Student referral';
    default:
      return 'Referral offer';
  }
}

function isGooglePlayPremiumActive(premiumEndsAt) {
  if (!premiumEndsAt) {
    return false;
  }

  const parsed = new Date(premiumEndsAt);
  if (Number.isNaN(parsed.getTime())) {
    return false;
  }

  return parsed.getTime() > Date.now();
}

function resolveGooglePlayUserFacingMessage(error, mode = 'purchase') {
  const originalMessage = `${error?.message || ''}`.trim();
  const rawMessage = originalMessage.toLowerCase();
  const code = `${error?.code || ''}`.trim().toLowerCase();

  if (
    error?.code === ResolvedErrorCode.UserCancelled
    || code.includes('cancel')
    || rawMessage.includes('cancel')
  ) {
    return 'Purchase was cancelled.';
  }

  if (
    rawMessage.includes('expo go')
    || rawMessage.includes('native module')
    || rawMessage.includes('android dev or production build')
    || rawMessage.includes('google play billing needs')
  ) {
    return GOOGLE_PLAY_UNAVAILABLE_MESSAGE;
  }

  if (
    code === `${ResolvedErrorCode?.AlreadyOwned || ''}`.toLowerCase()
    || code === `${ResolvedErrorCode?.DuplicatePurchase || ''}`.toLowerCase()
    || rawMessage.includes('already own this item')
    || rawMessage.includes('already owned')
  ) {
    return mode === 'coin-already-owned'
      ? 'Completing your previous coin purchase. Please wait...'
      : 'You already have an active plan.';
  }

  if (
    rawMessage.includes('authentication is required')
    || rawMessage.includes('sign in to your google account')
    || rawMessage.includes('need to sign in')
  ) {
    return 'Please sign in to Google Play Store with your tester account and try again.';
  }

  if (
    code === `${ResolvedErrorCode?.Pending || ''}`.toLowerCase()
    || rawMessage.includes('pending')
  ) {
    return 'Payment is pending. Coins/plan will activate after Google confirms payment.';
  }

  if (
    code === `${ResolvedErrorCode?.NetworkError || ''}`.toLowerCase()
    || code === `${ResolvedErrorCode?.ServiceDisconnected || ''}`.toLowerCase()
    || code === `${ResolvedErrorCode?.ServiceError || ''}`.toLowerCase()
    || code === `${ResolvedErrorCode?.BillingUnavailable || ''}`.toLowerCase()
    || rawMessage.includes('network')
    || rawMessage.includes('timeout')
    || rawMessage.includes('service disconnected')
  ) {
    return mode === 'verify'
      ? 'Payment verification failed due to network issue. Your purchase will be restored automatically.'
      : 'Payment verification failed due to network issue. Your purchase will be restored automatically.';
  }

  if (mode === 'verify') {
    if (originalMessage) {
      return originalMessage;
    }

    return 'Unable to verify purchase. Please contact support.';
  }

  return 'Purchase could not be completed. Please try again.';
}

function getGooglePlayCatalogProductId(product = {}) {
  return `${product?.id || product?.productId || ''}`.trim();
}

const tabs = [
  ['home', 'Home', 'home-outline'],
  ['practice', 'Mentor', 'book-outline'],
  ['mock', 'Mock', 'clipboard-outline'],
  ['community', 'Community', 'people-outline'],
  ['profile', 'Profile', 'person-outline'],
];

const previousAttemptsData = [];
const HOME_BANNER_GAP = 12;
const fullMockData = [];

const subjectMockGroups = {};

const topicMockGroups = {};

const pyqData = [];

const homeBannerData = [];

const homeExamCategories = [];

const communityTagGroups = {
  SUBJECT: ['English', 'Physics', 'Chemistry', 'History', 'Polity', 'Geography', 'Haryana GK', 'Mathematics', 'Reasoning', 'Computer', 'Hindi', 'Biology'],
  TYPE: ['PYQ', 'Concept', 'Doubt'],
};

const communityTagOptions = [...communityTagGroups.SUBJECT, ...communityTagGroups.TYPE];
const communityFilterOptions = [
  ['all', 'All'],
  ['solved', 'Solved'],
  ['unsolved', 'Unsolved'],
  ['english', 'English'],
  ['physics', 'Physics'],
  ['chemistry', 'Chemistry'],
  ['history', 'History'],
  ['polity', 'Polity'],
  ['geography', 'Geography'],
  ['haryana gk', 'Haryana GK'],
  ['mathematics', 'Mathematics'],
  ['reasoning', 'Reasoning'],
  ['computer', 'Computer'],
  ['hindi', 'Hindi'],
  ['biology', 'Biology'],
];
const profileVersion = MOBILE_APP_VERSION || '1.0.0';
const profileStateDistricts = {
  Haryana: [
    'Ambala',
    'Bhiwani',
    'Charkhi Dadri',
    'Faridabad',
    'Fatehabad',
    'Gurugram',
    'Hisar',
    'Jhajjar',
    'Jind',
    'Kaithal',
    'Karnal',
    'Kurukshetra',
    'Mahendragarh',
    'Nuh',
    'Palwal',
    'Panchkula',
    'Panipat',
    'Rewari',
    'Rohtak',
    'Sirsa',
    'Sonipat',
    'Yamunanagar',
  ],
  Rajasthan: [
    'Ajmer',
    'Alwar',
    'Anupgarh',
    'Balotra',
    'Banswara',
    'Baran',
    'Barmer',
    'Beawar',
    'Bharatpur',
    'Bhilwara',
    'Bikaner',
    'Bundi',
    'Chittorgarh',
    'Churu',
    'Dausa',
    'Deeg',
    'Dholpur',
    'Didwana',
    'Dudu',
    'Dungarpur',
    'Gangapur City',
    'Hanumangarh',
    'Jaipur I',
    'Jaipur II',
    'Jaisalmer',
    'Jalore',
    'Jhalawar',
    'Jhunjhunu',
    'Jodhpur',
    'Jodhpur West',
    'Karauli',
    'Kekri',
    'Khairthal-Tijara',
    'Kota',
    'Kotputli-Behror',
    'Nagaur',
    'Neem Ka Thana',
    'Pali',
    'Phalodi',
    'Pratapgarh',
    'Rajsamand',
    'Salumber',
    'Sanchore',
    'Sawai Madhopur',
    'Shahpura',
    'Sikar',
    'Sirohi',
    'Sri Ganganagar',
    'Tonk',
    'Udaipur',
  ],
};
const communitySkeletonItems = Array.from({ length: 5 }, (_, index) => ({ id: `community-skeleton-${index}` }));
const mentorMiniCards = [];

const mentorSubjectCards = [];

const defaultPlatformBranding = {
  website_name: 'Vertex Exam',
  website_title: 'Vertex Exam | AI Guided Exam Prep',
  website_tagline: 'AI Guided Prep',
  website_meta_description: 'Vertex Exam helps aspirants move from diagnostic to guided practice, mocks, revision, and progress tracking across web and Android.',
  website_logo_url: null,
  app_name: 'Vertex Exam',
  app_title: 'Login or Create Account',
  app_tagline: 'Please enter correct details',
  app_logo_url: null,
  favicon_url: null,
  brand_initial: 'V',
};

const APP_PERMISSIONS_STORAGE_KEY_PREFIX = 'vertexexam.app.permissions.v1';
const APP_PERMISSIONS_MODAL_COPY = {
  title: 'Enable app permissions',
  body: 'VertexExam uses notifications for exam alerts and reminders, camera for profile/photo uploads, and gallery access for selecting images.',
  allowLabel: 'Allow Permissions',
  denyLabel: 'Not Now',
};

function createDefaultAppPermissionsState() {
  return {
    promptShown: false,
    notification: Platform.OS === 'web' ? 'granted' : 'idle',
    camera: 'idle',
    gallery: 'idle',
    updatedAt: '',
  };
}

function getAppPermissionsStorageKey(userId = '') {
  return `${APP_PERMISSIONS_STORAGE_KEY_PREFIX}:${String(userId || 'guest').trim() || 'guest'}`;
}

function normalizeStoredAppPermissionsState(snapshot = {}) {
  const base = createDefaultAppPermissionsState();

  return {
    ...base,
    ...snapshot,
    promptShown: Boolean(snapshot?.promptShown),
    notification: `${snapshot?.notification || base.notification}`.trim() || base.notification,
    camera: `${snapshot?.camera || base.camera}`.trim() || base.camera,
    gallery: `${snapshot?.gallery || base.gallery}`.trim() || base.gallery,
    updatedAt: `${snapshot?.updatedAt || ''}`.trim(),
  };
}

function resolveMediaPermissionStatus(permission) {
  if (permission?.granted) {
    return 'granted';
  }

  if (permission?.canAskAgain === false) {
    return 'denied';
  }

  return 'idle';
}

function usesAndroidSystemPhotoPicker() {
  return Platform.OS === 'android' && Number(Platform.Version || 0) >= 33;
}

function resolveNotificationPermissionStatus(granted, canAskAgain) {
  if (granted) {
    return 'granted';
  }

  return canAskAgain ? 'promptable' : 'denied';
}

function AppBootstrapLoadingState({
  branding = defaultPlatformBranding,
  errorMessage = '',
  apiRootUrl = '',
  onRetry = null,
  onLogout = null,
  retrying = false,
}) {
  const brandName = `${branding?.app_name || branding?.website_name || 'Vertex Exam'}`.trim() || 'Vertex Exam';
  const logoUri = resolveApiAssetUrl(branding?.app_logo_url || branding?.website_logo_url || '');
  const hasError = `${errorMessage || ''}`.trim().length > 0;

  return (
    <LinearGradient
      colors={['#050B14', '#0F172A', '#1E1B4B']}
      start={{ x: 0.5, y: 0 }}
      end={{ x: 0.5, y: 1 }}
      style={styles.bootstrapLoaderShell}
    >
      <View style={styles.bootstrapLoaderGlow} />
      <View style={styles.bootstrapLoaderContent}>
        <Text style={styles.bootstrapLoaderTitle}>
          {hasError ? 'We could not load your app data' : 'Your Personal AI Teacher is Loading'}
        </Text>
        {hasError ? (
          <Text style={styles.bootstrapLoaderErrorText}>{errorMessage}</Text>
        ) : (
          <ActivityIndicator size="small" color="#C4B5FD" style={styles.bootstrapLoaderSpinner} />
        )}
        <Image source={logoUri ? { uri: logoUri } : localAppLogo} style={styles.bootstrapLoaderLogo} />
        <Text style={styles.bootstrapLoaderBrand}>{brandName}</Text>
        {hasError ? (
          <>
            <Text style={styles.bootstrapLoaderHint}>
              Backend URL: {`${apiRootUrl || 'Not configured'}`.trim()}
            </Text>
            <View style={styles.bootstrapLoaderActions}>
              <Pressable style={styles.bootstrapLoaderPrimaryButton} onPress={onRetry} disabled={retrying}>
                {retrying ? (
                  <ActivityIndicator size="small" color="#0F172A" />
                ) : (
                  <Text style={styles.bootstrapLoaderPrimaryButtonText}>Retry</Text>
                )}
              </Pressable>
              <Pressable style={styles.bootstrapLoaderSecondaryButton} onPress={onLogout}>
                <Text style={styles.bootstrapLoaderSecondaryButtonText}>Logout</Text>
              </Pressable>
            </View>
          </>
        ) : null}
      </View>
    </LinearGradient>
  );
}

function openCommunityReportPrompt(targetLabel, onSelectReason) {
  const safeTargetLabel = targetLabel === 'reply' ? 'reply' : 'post';
  const handleReason = (reason) => {
    if (typeof onSelectReason === 'function') {
      onSelectReason(reason);
    }
  };

  Alert.alert('Report Content', `Why are you reporting this ${safeTargetLabel}?`, [
    { text: 'Abuse', onPress: () => handleReason('abuse') },
    { text: 'Spam', onPress: () => handleReason('spam') },
    { text: 'Hate', onPress: () => handleReason('hate') },
    { text: 'Other', onPress: () => handleReason('other') },
    { text: 'Cancel', style: 'cancel' },
  ]);
}

function looksLikePhoneLogin(identifier = '') {
  if (`${identifier || ''}`.includes('@')) {
    return false;
  }

  const digits = `${identifier || ''}`.replace(/\D+/g, '');
  return [10, 11, 12].includes(digits.length);
}

function normalizePhoneLogin(identifier = '') {
  const digits = `${identifier || ''}`.replace(/\D+/g, '');

  if (digits.length === 12 && digits.startsWith('91')) {
    return digits.slice(2);
  }

  if (digits.length === 11 && digits.startsWith('0')) {
    return digits.slice(1);
  }

  return digits;
}

function applyOptimisticMockAnswer(attempt, answerId, payload) {
  if (!attempt?.answers?.length) {
    return attempt;
  }

  const answers = attempt.answers.map((answer) => {
    if (answer.id !== answerId) {
      return answer;
    }

    const hasSelection = Object.prototype.hasOwnProperty.call(payload, 'selected_option_id');
    const hasReview = Object.prototype.hasOwnProperty.call(payload, 'mark_for_review');
    const hasBookmark = Object.prototype.hasOwnProperty.call(payload, 'bookmark');
    const hasTime = Object.prototype.hasOwnProperty.call(payload, 'time_spent_seconds');
    const hasSwitchCount = Object.prototype.hasOwnProperty.call(payload, 'option_switch_count');
    const hasAnswerChanged = Object.prototype.hasOwnProperty.call(payload, 'final_answer_changed');
    const hasRevisited = Object.prototype.hasOwnProperty.call(payload, 'was_revisited');

    return {
      ...answer,
      selected_option_id: hasSelection ? payload.selected_option_id ?? null : answer.selected_option_id,
      is_marked_for_review: hasReview ? Boolean(payload.mark_for_review) : answer.is_marked_for_review,
      is_bookmarked: hasBookmark ? Boolean(payload.bookmark) : answer.is_bookmarked,
      time_spent_seconds: hasTime ? Number(payload.time_spent_seconds || 0) : answer.time_spent_seconds,
      option_switch_count: hasSwitchCount ? Number(payload.option_switch_count || 0) : answer.option_switch_count,
      final_answer_changed: hasAnswerChanged ? Boolean(payload.final_answer_changed) : answer.final_answer_changed,
      was_revisited: hasRevisited ? Boolean(payload.was_revisited) : answer.was_revisited,
    };
  });

  return {
    ...attempt,
    answers,
    time_spent_seconds: answers.reduce((sum, answer) => sum + Number(answer.time_spent_seconds || 0), 0),
  };
}

function mergeMockAttemptSnapshot(serverAttempt, currentAttempt) {
  if (!serverAttempt?.answers?.length || !currentAttempt?.answers?.length) {
    return serverAttempt;
  }

  const localAnswers = new Map(currentAttempt.answers.map((answer) => [answer.id, answer]));

  return {
    ...serverAttempt,
    answers: serverAttempt.answers.map((answer) => {
      const local = localAnswers.get(answer.id);

      return local ? {
        ...answer,
        selected_option_id: local.selected_option_id,
        is_marked_for_review: local.is_marked_for_review,
        is_bookmarked: local.is_bookmarked,
        time_spent_seconds: local.time_spent_seconds,
        option_switch_count: local.option_switch_count,
        final_answer_changed: local.final_answer_changed,
        was_revisited: local.was_revisited,
      } : answer;
    }),
    time_spent_seconds: currentAttempt.time_spent_seconds ?? serverAttempt.time_spent_seconds,
  };
}

function getApiErrorStatus(error) {
  return Number(error?.status || 0);
}

function getApiErrorRedirect(error) {
  return `${error?.redirect || ''}`.trim();
}

function getApiErrorMessage(error, fallback = 'Request failed') {
  return `${error?.message || fallback}`.trim() || fallback;
}

function toHttpError(responseLike, payload = {}, fallback = 'Request failed') {
  const status = Number(responseLike?.status || 0);
  const responseText = `${responseLike?.responseText || ''}`.trim();
  const message = payload?.message
    || Object.values(payload?.errors || {})?.flat?.()[0]
    || (status > 0 ? `HTTP ${status} request failed` : fallback);
  const error = new Error(message);
  error.status = status;
  error.errors = payload?.errors || {};
  error.redirect = `${payload?.redirect || ''}`.trim();
  error.payload = payload;
  error.responseText = responseText;

  return error;
}

function isMockSessionRecoveryError(error) {
  return [401, 409].includes(getApiErrorStatus(error)) || getApiErrorRedirect(error) !== '';
}

function applyOptimisticPracticeAnswer(session, sessionQuestionId, payload) {
  if (!session?.session_questions?.length) {
    return session;
  }

  const sessionQuestions = session.session_questions.map((sessionQuestion) => {
    if (sessionQuestion.id !== sessionQuestionId) {
      return sessionQuestion;
    }

    const hasSelection = Object.prototype.hasOwnProperty.call(payload, 'selected_option_id');
    const hasSkip = Object.prototype.hasOwnProperty.call(payload, 'is_skipped');
    const hasBookmark = Object.prototype.hasOwnProperty.call(payload, 'bookmark');
    const hasTime = Object.prototype.hasOwnProperty.call(payload, 'time_spent_seconds');
    const selectedOptionId = hasSelection ? payload.selected_option_id ?? null : sessionQuestion.selected_option_id;
    const isSkipped = hasSkip ? Boolean(payload.is_skipped) : sessionQuestion.is_skipped;
    const matchedOption = selectedOptionId === null
      ? null
      : sessionQuestion.question?.options?.find((option) => String(option.id) === String(selectedOptionId));
    const isCorrect = isSkipped
      ? null
      : (selectedOptionId === null ? sessionQuestion.is_correct : Boolean(matchedOption?.is_correct));

    return {
      ...sessionQuestion,
      selected_option_id: selectedOptionId,
      is_skipped: isSkipped,
      is_bookmarked: hasBookmark ? Boolean(payload.bookmark) : sessionQuestion.is_bookmarked,
      time_spent_seconds: hasTime ? Number(payload.time_spent_seconds || 0) : sessionQuestion.time_spent_seconds,
      is_correct: isCorrect,
    };
  });

  const answeredCount = sessionQuestions.filter((item) => item.is_correct !== null).length;
  const correctCount = sessionQuestions.filter((item) => item.is_correct === true).length;
  const wrongCount = sessionQuestions.filter((item) => item.is_correct === false).length;
  const skippedCount = sessionQuestions.filter((item) => item.is_skipped).length;

  return {
    ...session,
    session_questions: sessionQuestions,
    answered_count: answeredCount,
    correct_count: correctCount,
    wrong_count: wrongCount,
    skipped_count: skippedCount,
    time_spent_seconds: sessionQuestions.reduce((sum, item) => sum + Number(item.time_spent_seconds || 0), 0),
  };
}

function mergePracticeSessionSnapshot(serverSession, currentSession) {
  if (!serverSession?.session_questions?.length || !currentSession?.session_questions?.length) {
    return serverSession;
  }

  const localQuestions = new Map(currentSession.session_questions.map((item) => [item.id, item]));

  return {
    ...serverSession,
    session_questions: serverSession.session_questions.map((item) => {
      const local = localQuestions.get(item.id);

      return local ? {
        ...item,
        selected_option_id: local.selected_option_id,
        is_skipped: local.is_skipped,
        is_bookmarked: local.is_bookmarked,
        time_spent_seconds: local.time_spent_seconds,
        is_correct: local.is_correct,
      } : item;
    }),
    answered_count: currentSession.answered_count ?? serverSession.answered_count,
    correct_count: currentSession.correct_count ?? serverSession.correct_count,
    wrong_count: currentSession.wrong_count ?? serverSession.wrong_count,
    skipped_count: currentSession.skipped_count ?? serverSession.skipped_count,
    time_spent_seconds: currentSession.time_spent_seconds ?? serverSession.time_spent_seconds,
  };
}

function resolveCoachPayload(bootstrap) {
  const coach = bootstrap?.coach;
  return coach && coach.enabled !== false ? coach : null;
}

function resolveCoachHeadline(bootstrap, fallback = "Let's improve your score") {
  return resolveCoachPayload(bootstrap)?.headline || fallback;
}

function resolveCoachSummary(bootstrap, fallback = 'Target your weak area with guided mentor practice.') {
  return resolveCoachPayload(bootstrap)?.summary || bootstrap?.recommendation?.reason || fallback;
}

function resolveCoachWhySummary(bootstrap, fallback = '') {
  return resolveCoachPayload(bootstrap)?.why_summary || fallback;
}

function resolveCoachWeeklyReview(bootstrap) {
  return resolveCoachPayload(bootstrap)?.weekly_review_preview || null;
}

function resolveCoachActionType(bootstrap, fallback = 'mixed_practice') {
  return resolveCoachPayload(bootstrap)?.primary_cta?.action_type || bootstrap?.recommendation?.action_type || fallback;
}

function resolveCoachPrimaryLabel(bootstrap, fallback = 'Improve Now') {
  return resolveCoachPayload(bootstrap)?.primary_cta?.label || fallback;
}

function clampPercentage(value) {
  return Math.max(0, Math.min(100, Number(value || 0)));
}

function getHomeMetricState(type, value) {
  const numeric = Number(value || 0);

  if (type === 'accuracy') {
    if (numeric >= 75) {
      return { tone: 'success', label: 'Strong', footer: "You're answering well" };
    }
    if (numeric >= 45) {
      return { tone: 'warning', label: 'Building up', footer: "Today's plan can lift it" };
    }

    return { tone: 'danger', label: 'Needs practice', footer: "Improve with today's plan" };
  }

  if (type === 'readiness') {
    if (numeric >= 75) {
      return { tone: 'success', label: 'Exam ready', footer: 'Keep the momentum steady' };
    }
    if (numeric >= 45) {
      return { tone: 'warning', label: 'Building up', footer: 'Keep practicing daily' };
    }

    return { tone: 'danger', label: 'Needs recovery', footer: 'Focus on weak areas first' };
  }

  if (numeric >= 14) {
    return { tone: 'success', label: 'On a roll', footer: 'You are showing up daily' };
  }
  if (numeric >= 5) {
    return { tone: 'warning', label: 'Keep it going', footer: 'Open the app daily to extend it' };
  }

  return { tone: 'warning', label: 'Start your streak', footer: 'Login today to begin it' };
}

function formatStreakValue(value) {
  const days = Math.max(0, Number(value || 0));
  return `${days} Day${days === 1 ? '' : 's'}`;
}

function formatStreakLabel(value) {
  const days = Math.max(0, Number(value || 0));
  return `Day${days === 1 ? '' : 's'}`;
}

function getHomeBadgeValue(primary, fallback) {
  const value = `${primary || ''}`.trim();
  return value || fallback;
}

function clampPercent(value) {
  const numeric = Number(value);
  if (!Number.isFinite(numeric)) {
    return 0;
  }
  return Math.max(0, Math.min(100, Math.round(numeric)));
}

function toFiniteNumber(value, fallback = 0) {
  if (value === null || value === undefined || value === '') {
    return fallback;
  }
  const numeric = Number(value);
  return Number.isFinite(numeric) ? numeric : fallback;
}

function clampNumber(value, min = 0, max = 999999) {
  const numeric = Number(value);
  if (!Number.isFinite(numeric)) {
    return min;
  }
  return Math.max(min, Math.min(max, Math.round(numeric)));
}

function getAttemptAccuracyPercent(attempt) {
  const correctAnswers = toFiniteNumber(attempt?.correct_count ?? attempt?.correct, null);
  const wrongAnswers = toFiniteNumber(attempt?.wrong_count ?? attempt?.wrong ?? attempt?.incorrect, null);
  const attemptedAnswers = toFiniteNumber(
    attempt?.attempted,
    correctAnswers !== null && wrongAnswers !== null ? correctAnswers + wrongAnswers : null,
  );

  if (correctAnswers !== null && attemptedAnswers && attemptedAnswers > 0) {
    return clampPercent((correctAnswers / attemptedAnswers) * 100);
  }

  const directCandidates = [
    attempt?.accuracy_percent,
    attempt?.accuracy,
    attempt?.percentage,
    attempt?.result_percentage,
  ];

  for (const candidate of directCandidates) {
    const parsed = parseFloat(`${candidate ?? ''}`.replace('%', '').trim());
    if (Number.isFinite(parsed)) {
      return clampPercent(parsed);
    }
  }

  return 0;
}

function getAccuracyRingTone(percent) {
  return clampPercent(percent) >= 60 ? 'success' : 'danger';
}

function getTopicPerformanceLabel(mockTitle, fallback = 'Topic') {
  const rawTitle = `${mockTitle || ''}`.trim();
  if (!rawTitle) {
    return fallback;
  }

  const cleanedTitle = rawTitle
    .replace(/\s*[-–|:]\s*topic\s+mock\s*\d+\s*$/i, '')
    .replace(/\s+topic\s+mock\s*\d+\s*$/i, '')
    .replace(/\s+mock\s*\d+\s*$/i, '')
    .trim();

  return cleanedTitle || rawTitle || fallback;
}

function getAttemptScore(attempt) {
  const directScoreCandidates = [
    attempt?.percentage,
    attempt?.score_percent,
    attempt?.result_percentage,
    attempt?.accuracy,
  ];

  for (const candidate of directScoreCandidates) {
    const parsed = parseFloat(`${candidate ?? ''}`.replace('%', '').trim());
    if (Number.isFinite(parsed)) {
      return clampPercent(parsed);
    }
  }

  const rawScore = Number(
    attempt?.score
    ?? attempt?.marks_obtained
    ?? 0
  );
  const totalMarks = Number(
    attempt?.total_marks
    ?? (Number(attempt?.instruction_snapshot?.mark_per_question || 0) * Number(
      attempt?.question_count
      ?? attempt?.total_questions
      ?? attempt?.mock_test?.question_count
      ?? attempt?.instruction_snapshot?.question_count
      ?? 0
    ))
    ?? 0
  );

  if (Number.isFinite(rawScore) && Number.isFinite(totalMarks) && totalMarks > 0) {
    return clampPercent((rawScore / totalMarks) * 100);
  }

  const totalQuestions = Number(
    attempt?.total_questions
    ?? attempt?.question_count
    ?? attempt?.mock_test?.question_count
    ?? attempt?.instruction_snapshot?.question_count
    ?? 0
  );
  const correctAnswers = Number(attempt?.correct_count ?? attempt?.correct ?? 0);

  if (totalQuestions > 0 && correctAnswers >= 0) {
    return clampPercent((correctAnswers / totalQuestions) * 100);
  }

  return clampPercent(rawScore);
}

function getBackendAttemptTrendNative(label, payload = null) {
  const trendPayload = payload || (label && typeof label === 'object' ? label : null);

  if (trendPayload?.label) {
    return {
      label: trendPayload.label,
      tone: trendPayload.tone || 'neutral',
      icon: trendPayload.icon || 'remove-outline',
    };
  }

  const normalized = `${label || ''}`.trim().toLowerCase();

  if (normalized === 'improving') {
    return {
      label: 'Improving',
      tone: 'success',
      icon: 'trending-up-outline',
    };
  }

  if (normalized === 'needs work' || normalized === 'needs focus') {
    return {
      label: 'Needs Work',
      tone: 'danger',
      icon: 'trending-down-outline',
    };
  }

  if (normalized === 'stable') {
    return {
      label: 'Stable',
      tone: 'warning',
      icon: 'remove-outline',
    };
  }

  if (normalized === 'building') {
    return {
      label: 'Building',
      tone: 'neutral',
      icon: 'remove-outline',
    };
  }

  return null;
}

function getAttemptKey(attempt) {
  return String(
    attempt?.test_id
    ?? attempt?.mock_test_id
    ?? attempt?.mock_id
    ?? attempt?.payload?.mock_id
    ?? attempt?.title
    ?? ''
  ).toLowerCase().trim();
}

function getAttemptTimestamp(attempt) {
  const raw = attempt?.created_at
    ?? attempt?.submitted_at
    ?? attempt?.updated_at
    ?? attempt?.date
    ?? attempt?.attempted_at
    ?? '';

  const timestamp = raw ? new Date(raw) : null;
  return timestamp && !Number.isNaN(timestamp.getTime()) ? timestamp : null;
}

function buildAttemptTrend(attempt, allAttempts = []) {
  const score = getAttemptScore(attempt);
  const backendTrend = getBackendAttemptTrendNative(attempt?.trend, attempt?.trend_payload);

  if (backendTrend) {
    return {
      score,
      delta: 0,
      label: backendTrend.label,
      tone: backendTrend.tone,
      icon: backendTrend.icon,
    };
  }

  const key = getAttemptKey(attempt);
  const targetId = String(attempt?.id ?? '');
  const sameTestAttempts = (allAttempts || [])
    .filter((item) => getAttemptKey(item) === key)
    .sort((left, right) => {
      const leftTime = getAttemptTimestamp(left)?.getTime() || 0;
      const rightTime = getAttemptTimestamp(right)?.getTime() || 0;
      return rightTime - leftTime;
    });

  const currentIndex = sameTestAttempts.findIndex((item) => String(item?.id ?? '') === targetId);
  const previous = currentIndex >= 0 ? sameTestAttempts[currentIndex + 1] : null;

  if (!previous) {
    return {
      score,
      delta: 0,
      label: 'Stable',
      tone: 'neutral',
      icon: 'remove-outline',
    };
  }

  const previousScore = getAttemptScore(previous);
  const delta = score - previousScore;

  if (delta > 2) {
    return {
      score,
      delta,
      label: 'Improving',
      tone: 'success',
      icon: 'trending-up-outline',
    };
  }

  if (delta < -2) {
    return {
      score,
      delta,
      label: 'Needs Work',
      tone: 'danger',
      icon: 'trending-down-outline',
    };
  }

  return {
    score,
    delta,
    label: 'Stable',
    tone: 'warning',
    icon: 'remove-outline',
  };
}

function getLatestAttempts(attempts = [], limit = 3) {
  const values = (attempts || [])
    .filter(Boolean)
    .sort((left, right) => {
      const leftTime = getAttemptTimestamp(left)?.getTime() || 0;
      const rightTime = getAttemptTimestamp(right)?.getTime() || 0;
      return rightTime - leftTime;
    });
  return Number.isFinite(limit) ? values.slice(0, limit) : values;
}

function formatMockAttemptDateLabel(attempt) {
  const timestamp = getAttemptTimestamp(attempt);
  if (!timestamp) {
    return 'Recent attempt';
  }

  const now = new Date();
  const isSameDay = timestamp.getFullYear() === now.getFullYear()
    && timestamp.getMonth() === now.getMonth()
    && timestamp.getDate() === now.getDate();
  const yesterday = new Date(now);
  yesterday.setDate(now.getDate() - 1);
  const isYesterday = timestamp.getFullYear() === yesterday.getFullYear()
    && timestamp.getMonth() === yesterday.getMonth()
    && timestamp.getDate() === yesterday.getDate();

  const timeLabel = timestamp.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
  if (isSameDay) {
    return `Today, ${timeLabel}`;
  }
  if (isYesterday) {
    return `Yesterday, ${timeLabel}`;
  }

  return timestamp.toLocaleDateString([], { day: '2-digit', month: 'short', year: 'numeric' });
}

function getMockAttemptTypeLabel(attempt) {
  const normalized = `${attempt?.generated_type || attempt?.category || attempt?.test_type || ''}`.toLowerCase();
  if (normalized.includes('subject')) return 'Subject Test';
  if (normalized.includes('topic')) return 'Topic Test';
  if (normalized.includes('pyq')) return 'PYQ Test';
  return 'Full Mock';
}

function getMockHeroMetaParts(item) {
  const questionCount = Number(item?.question_count || item?.payload?.question_count || 0);
  const duration = Number(item?.duration || item?.duration_minutes || item?.payload?.duration_minutes || 0);
  const difficulty = `${item?.difficulty || item?.adaptive_label || ''}`.trim();

  return [
    questionCount > 0 ? `${questionCount} Questions` : null,
    duration > 0 ? `${duration} Minutes` : null,
    difficulty || null,
  ].filter(Boolean);
}

const ThemeContext = createContext(null);

const palettes = {
  light: {
    appBg: '#F8F9FC',
    panel: '#ffffff',
    panelSoft: '#F6F7FF',
    panelAlt: '#EEF2FF',
    border: '#E8ECF5',
    borderStrong: '#E2E8F0',
    textStrong: '#1E293B',
    text: '#334155',
    textSoft: '#64748B',
    muted: '#94A3B8',
    accent: '#311A8B',
    accentSoft: '#EDE9FE',
    inverse: '#ffffff',
    overlay: '#F8F9FC',
    statusBar: 'dark',
  },
  dark: {
    appBg: '#050b14',
    panel: 'rgba(15,23,42,0.88)',
    panelSoft: 'rgba(2,6,23,0.72)',
    panelAlt: 'rgba(15,23,42,0.72)',
    border: 'rgba(148,163,184,0.14)',
    borderStrong: 'rgba(148,163,184,0.18)',
    textStrong: '#ffffff',
    text: '#e2e8f0',
    textSoft: '#cbd5e1',
    muted: '#94a3b8',
    accent: '#8B5CF6',
    accentSoft: 'rgba(139,92,246,0.18)',
    inverse: '#ffffff',
    overlay: '#050b14',
    statusBar: 'light',
  },
};

function useThemeMode() {
  return useContext(ThemeContext);
}

function getScreenStatusBarConfig(screen = 'home') {
  switch (screen) {
    case 'practice':
      return { backgroundColor: '#047857', barStyle: 'light-content', tone: 'mentor' };
    case 'mock':
      return { backgroundColor: '#1D4ED8', barStyle: 'light-content', tone: 'mock' };
    case 'profile':
      return { backgroundColor: '#C2410C', barStyle: 'light-content', tone: 'profile' };
    case 'home':
    case 'community':
    case 'auth':
    default:
      return { backgroundColor: '#5B21B6', barStyle: 'light-content', tone: 'home' };
  }
}

function getAuthStatusBarConfig(authMode = 'login', onboardingIndex = 0) {
  if (authMode === 'landing') {
    if (onboardingIndex === 1) {
      return { backgroundColor: '#FFFFFF', barStyle: 'dark-content' };
    }

    return { backgroundColor: '#12004D', barStyle: 'light-content' };
  }

  return { backgroundColor: '#6D28D9', barStyle: 'light-content' };
}

function buildLoginAlert(title, body = '') {
  return { title, body };
}

function describePasswordResetChannels(verification = {}) {
  const channels = Array.isArray(verification?.channels)
    ? verification.channels.filter((channel) => channel === 'whatsapp' || channel === 'email')
    : [];

  if (channels.length === 2) {
    return 'your WhatsApp number and email address';
  }

  if (channels[0] === 'whatsapp') {
    return 'your WhatsApp number';
  }

  if (channels[0] === 'email') {
    return 'your email address';
  }

  return 'your registered contact channel';
}

function createViniSessionId() {
  return `vini-${Date.now()}-${Math.random().toString(16).slice(2, 10)}`;
}

function delay(ms) {
  return new Promise((resolve) => setTimeout(resolve, ms));
}

function debugLog(...args) {
  if (__DEV__) {
    console.log(...args);
  }
}

async function getStoredAuthToken() {
  if (!resolvedSecureStore || typeof resolvedSecureStore.getItemAsync !== 'function') {
    return '';
  }

  try {
    return `${await resolvedSecureStore.getItemAsync(AUTH_TOKEN_STORAGE_KEY) || ''}`.trim();
  } catch {
    return '';
  }
}

async function setStoredAuthToken(token) {
  if (!resolvedSecureStore || typeof resolvedSecureStore.setItemAsync !== 'function') {
    return;
  }

  const normalizedToken = `${token || ''}`.trim();
  if (!normalizedToken) {
    await clearStoredAuthToken();
    return;
  }

  try {
    await resolvedSecureStore.setItemAsync(AUTH_TOKEN_STORAGE_KEY, normalizedToken);
  } catch {
    // Ignore storage write failures and keep runtime session alive.
  }
}

async function clearStoredAuthToken() {
  if (!resolvedSecureStore || typeof resolvedSecureStore.deleteItemAsync !== 'function') {
    return;
  }

  try {
    await resolvedSecureStore.deleteItemAsync(AUTH_TOKEN_STORAGE_KEY);
  } catch {
    // Ignore storage cleanup failures during logout/account deletion.
  }
}

async function loadStoredAppPermissionsState(userId) {
  if (!resolvedAsyncStorage || typeof resolvedAsyncStorage.getItem !== 'function') {
    return createDefaultAppPermissionsState();
  }

  try {
    const raw = await resolvedAsyncStorage.getItem(getAppPermissionsStorageKey(userId));
    if (!raw) {
      return createDefaultAppPermissionsState();
    }

    return normalizeStoredAppPermissionsState(JSON.parse(raw));
  } catch {
    return createDefaultAppPermissionsState();
  }
}

async function saveStoredAppPermissionsState(userId, snapshot) {
  if (!resolvedAsyncStorage || typeof resolvedAsyncStorage.setItem !== 'function') {
    return;
  }

  try {
    await resolvedAsyncStorage.setItem(
      getAppPermissionsStorageKey(userId),
      JSON.stringify(normalizeStoredAppPermissionsState(snapshot)),
    );
  } catch {
  }
}

async function viniStorageGetMany(keys) {
  if (!resolvedAsyncStorage || !Array.isArray(keys) || !keys.length) {
    return [];
  }

  if (typeof resolvedAsyncStorage.multiGet === 'function') {
    return resolvedAsyncStorage.multiGet(keys);
  }

  if (typeof resolvedAsyncStorage.getMany === 'function') {
    const values = await resolvedAsyncStorage.getMany(keys);
    return keys.map((key) => [key, values?.[key] ?? null]);
  }

  if (typeof resolvedAsyncStorage.getItem === 'function') {
    const values = await Promise.all(keys.map(async (key) => [key, await resolvedAsyncStorage.getItem(key)]));
    return values;
  }

  return [];
}

async function viniStorageSetMany(entries) {
  if (!resolvedAsyncStorage || !Array.isArray(entries) || !entries.length) {
    return;
  }

  if (typeof resolvedAsyncStorage.multiSet === 'function') {
    await resolvedAsyncStorage.multiSet(entries);
    return;
  }

  if (typeof resolvedAsyncStorage.setMany === 'function') {
    await resolvedAsyncStorage.setMany(Object.fromEntries(entries));
    return;
  }

  if (typeof resolvedAsyncStorage.setItem === 'function') {
    await Promise.all(entries.map(([key, value]) => resolvedAsyncStorage.setItem(key, value)));
  }
}

async function viniStorageRemoveMany(keys) {
  if (!resolvedAsyncStorage || !Array.isArray(keys) || !keys.length) {
    return;
  }

  if (typeof resolvedAsyncStorage.multiRemove === 'function') {
    await resolvedAsyncStorage.multiRemove(keys);
    return;
  }

  if (typeof resolvedAsyncStorage.removeMany === 'function') {
    await resolvedAsyncStorage.removeMany(keys);
    return;
  }

  if (typeof resolvedAsyncStorage.removeItem === 'function') {
    await Promise.all(keys.map((key) => resolvedAsyncStorage.removeItem(key)));
  }
}

function getMobileViniStorageKeys(userId) {
  const normalizedUserId = String(userId || '').trim();

  return {
    sessionKey: `vertexexam.vini.session_id.${normalizedUserId}`,
    messagesKey: `vertexexam.vini.messages.${normalizedUserId}`,
  };
}

function toViniAssistantMessage(response) {
  const requestId = response?.request_id || `assistant-${Date.now()}`;

  return {
    id: `assistant-${requestId}`,
    role: 'assistant',
    text: response?.message || 'Vini could not answer right now.',
    requestId,
  };
}

function splitViniTypingChunks(text) {
  const message = `${text || ''}`;
  const wordChunks = message.match(/\S+\s*/g);

  if (Array.isArray(wordChunks) && wordChunks.length) {
    return wordChunks;
  }

  return message ? message.split('') : [];
}

function mergeViniMessages(current, incoming) {
  const existing = new Map((current || []).map((message) => [message.id, message]));

  for (const message of incoming || []) {
    if (!message?.id) continue;
    existing.set(message.id, message);
  }

  return Array.from(existing.values());
}

function getFriendlyLoginError(error) {
  const rawMessage = `${error?.message || ''}`.trim();
  const normalized = rawMessage.toLowerCase();

  if (__DEV__) {
      debugLog('Login error:', error);
  }

  if (
    normalized.includes('your login id or password is incorrect')
    || normalized.includes('provided credentials do not match')
    || normalized.includes('these credentials do not match')
    || normalized.includes('user not found')
    || normalized.includes('invalid credentials')
    || normalized.includes('unauthor')
  ) {
    return buildLoginAlert(
      'Your login ID or password is incorrect.',
      'Please check your details and try again.',
    );
  }

  if (
    normalized.includes('the password you entered is incorrect')
    || normalized.includes('password is wrong')
  ) {
    return buildLoginAlert(
      'The password you entered is incorrect.',
      'Please try again or reset your password.',
    );
  }

  if (
    normalized.includes('incorrect')
    || normalized.includes('password')
  ) {
    return buildLoginAlert(
      'The password you entered is incorrect.',
      'Please try again or reset your password.',
    );
  }

  if (__DEV__ && getApiErrorStatus(error) >= 400) {
    return buildLoginAlert(
      `Login request failed (${getApiErrorStatus(error)}).`,
      'Check the dev API URL and backend logs.',
    );
  }

  return buildLoginAlert(
    'Unable to connect right now.',
    'Please check your internet and try again.',
  );
}

function LandingFeatureIllustration({ type, size = 34, color = '#7C3AED' }) {
  if (type === 'target') {
    return <SvgXml xml={normalizedMentorTargetSvg} width={size} height={size} />;
  }

  const iconName = {
    bot: 'hardware-chip-outline',
    mock: 'clipboard-outline',
    book: 'book-outline',
    chart: 'bar-chart-outline',
    community: 'people-outline',
    shield: 'shield-checkmark-outline',
    rocket: 'rocket-outline',
    star: 'star',
    lock: 'lock-closed-outline',
    heart: 'heart',
    globe: 'globe-outline',
    back: 'arrow-back-outline',
    sparkles: 'sparkles-outline',
    students: 'people',
    check: 'checkmark-circle',
  }[type] || 'ellipse-outline';

  return <Ionicons name={iconName} size={size} color={color} />;
}

function VertexRobotHeadIcon({ size = 34 }) {
  return (
    <Svg width={size} height={size} viewBox="0 0 64 64">
      <Defs>
        <SvgLinearGradient id="botHead" x1="0%" y1="0%" x2="100%" y2="100%">
          <Stop offset="0%" stopColor="#FFFFFF" />
          <Stop offset="100%" stopColor="#E9E7FF" />
        </SvgLinearGradient>
        <SvgLinearGradient id="botFace" x1="0%" y1="0%" x2="100%" y2="100%">
          <Stop offset="0%" stopColor="#0B1024" />
          <Stop offset="100%" stopColor="#050814" />
        </SvgLinearGradient>
        <SvgLinearGradient id="botAccent" x1="0%" y1="0%" x2="100%" y2="100%">
          <Stop offset="0%" stopColor="#8B5CF6" />
          <Stop offset="100%" stopColor="#4C1D95" />
        </SvgLinearGradient>
        <SvgLinearGradient id="botEye" x1="0%" y1="0%" x2="100%" y2="100%">
          <Stop offset="0%" stopColor="#CFFAFE" />
          <Stop offset="100%" stopColor="#22D3EE" />
        </SvgLinearGradient>
      </Defs>
      <Path d="M32 7c8.5 0 16.4 2.7 21.4 7.5C58.1 18.9 61 25 61 31.8 61 45.3 48 56 32 56S3 45.3 3 31.8c0-6.8 2.9-12.9 7.6-17.3C15.6 9.7 23.5 7 32 7Z" fill="url(#botHead)" />
      <Rect x="12" y="19" width="40" height="23" rx="11.5" fill="url(#botFace)" />
      <Circle cx="19" cy="30" r="6.5" fill="url(#botAccent)" />
      <Circle cx="45" cy="30" r="6.5" fill="url(#botAccent)" />
      <Circle cx="26" cy="30" r="4.5" fill="url(#botEye)" />
      <Circle cx="38" cy="30" r="4.5" fill="url(#botEye)" />
      <Path d="M25.5 37.1c1.7 2 4.1 3.1 6.5 3.1 2.4 0 4.8-1.1 6.5-3.1" stroke="#22D3EE" strokeWidth="2.8" strokeLinecap="round" fill="none" />
      <Rect x="30" y="3" width="4" height="8" rx="2" fill="#22D3EE" />
      <Circle cx="32" cy="3" r="3" fill="#BAE6FD" />
    </Svg>
  );
}

function VertexRobotMascot({ size = 210, floatingStyle = null }) {
  return (
    <Animated.View style={floatingStyle}>
      <Svg width={size} height={size} viewBox="0 0 240 240">
        <Defs>
          <SvgLinearGradient id="mentorHalo" x1="0%" y1="0%" x2="100%" y2="100%">
            <Stop offset="0%" stopColor="#EEE7FF" />
            <Stop offset="100%" stopColor="#D9CCFF" />
          </SvgLinearGradient>
          <SvgLinearGradient id="mentorHaloInner" x1="0%" y1="0%" x2="100%" y2="100%">
            <Stop offset="0%" stopColor="#FFFFFF" stopOpacity="0.92" />
            <Stop offset="100%" stopColor="#EDE9FE" stopOpacity="0.3" />
          </SvgLinearGradient>
          <SvgLinearGradient id="heroHead" x1="10%" y1="0%" x2="90%" y2="100%">
            <Stop offset="0%" stopColor="#FFFFFF" />
            <Stop offset="100%" stopColor="#E9E7FF" />
          </SvgLinearGradient>
          <SvgLinearGradient id="heroBody" x1="0%" y1="0%" x2="100%" y2="100%">
            <Stop offset="0%" stopColor="#FFFFFF" />
            <Stop offset="100%" stopColor="#EDE9FE" />
          </SvgLinearGradient>
          <SvgLinearGradient id="heroFace" x1="0%" y1="0%" x2="100%" y2="100%">
            <Stop offset="0%" stopColor="#070B1F" />
            <Stop offset="100%" stopColor="#030712" />
          </SvgLinearGradient>
          <SvgLinearGradient id="heroAccent" x1="0%" y1="0%" x2="100%" y2="100%">
            <Stop offset="0%" stopColor="#8B5CF6" />
            <Stop offset="100%" stopColor="#4C1D95" />
          </SvgLinearGradient>
          <SvgLinearGradient id="heroEye" x1="0%" y1="0%" x2="100%" y2="100%">
            <Stop offset="0%" stopColor="#CFFAFE" />
            <Stop offset="100%" stopColor="#22D3EE" />
          </SvgLinearGradient>
          <SvgLinearGradient id="heroTablet" x1="0%" y1="0%" x2="100%" y2="100%">
            <Stop offset="0%" stopColor="#7C3AED" />
            <Stop offset="100%" stopColor="#312EED" />
          </SvgLinearGradient>
          <SvgLinearGradient id="heroOrb" x1="0%" y1="0%" x2="100%" y2="100%">
            <Stop offset="0%" stopColor="#A78BFA" />
            <Stop offset="100%" stopColor="#6D28D9" />
          </SvgLinearGradient>
        </Defs>
        <Circle cx="121" cy="108" r="88" fill="url(#mentorHalo)" />
        <Circle cx="121" cy="108" r="82" fill="url(#mentorHaloInner)" />
        <Path d="M52 60l4 9 9 4-9 4-4 9-4-9-9-4 9-4 4-9Z" fill="#FFFFFF" opacity="0.92" />
        <Path d="M191 44l3 7 7 3-7 3-3 7-3-7-7-3 7-3 3-7Z" fill="#FFFFFF" opacity="0.95" />
        <Path d="M197 135l4 9 9 4-9 4-4 9-4-9-9-4 9-4 4-9Z" fill="#FFFFFF" opacity="0.88" />
        <Path d="M58 151l3 7 7 3-7 3-3 7-3-7-7-3 7-3 3-7Z" fill="#FFFFFF" opacity="0.72" />
        <Path d="M131 20c4 0 7 3.1 7 7.1v17.4h-14V27.1c0-4 3-7.1 7-7.1Z" fill="#22D3EE" />
        <Circle cx="131" cy="17" r="10" fill="#BAE6FD" />
        <Path d="M131 42c43 0 78 24.7 78 58.8 0 20.9-13.6 39.5-34.4 50.8-12.4 6.9-27.6 10.7-43.6 10.7s-31.2-3.8-43.6-10.7C66.6 140.3 53 121.7 53 100.8 53 66.7 88 42 131 42Z" fill="url(#heroHead)" />
        <Rect x="76" y="74" width="110" height="60" rx="27" fill="url(#heroFace)" />
        <Circle cx="60" cy="106" r="16" fill="url(#heroAccent)" />
        <Circle cx="201" cy="106" r="16" fill="url(#heroAccent)" />
        <Circle cx="108" cy="104" r="10.5" fill="url(#heroEye)" />
        <Circle cx="151" cy="104" r="10.5" fill="url(#heroEye)" />
        <Path d="M118 125c4.6 5.1 8.8 7.3 13 7.3s8.4-2.2 13-7.3" stroke="#22D3EE" strokeWidth="5.4" strokeLinecap="round" fill="none" />
        <Rect x="92" y="145" width="78" height="47" rx="22" fill="url(#heroBody)" />
        <Path d="M94 154c-12 5.6-22 16.4-27.8 31 7.1-2.2 15-1.4 22.6 2.4 3.7-11.6 9.1-20.7 15.8-27.6L94 154Z" fill="url(#heroBody)" />
        <Path d="M167 159c6.7 6.9 12.1 16 15.8 27.6 7.6-3.8 15.5-4.6 22.6-2.4-5.8-14.6-15.8-25.4-27.8-31L167 159Z" fill="url(#heroBody)" />
        <Path d="M81 151l-6 39c-1.1 7 5.5 13.1 12.4 11.5l44-10.5c4.8-1.1 7.9-5.6 7.3-10.5l-3.9-34.7c-.7-6.2-5.9-10.8-12.2-10.8H92.5c-5.7 0-10.4 4-11.5 9.8Z" fill="url(#heroTablet)" />
        <Path d="M107 161l7.6 8.7 8.4-14.7 8 14.7 8-8.7 2.1 22.3h-35.9l1.8-22.3Z" fill="#DBCCFF" opacity="0.95" />
        <Path d="M117.5 163.5l5.8-9.8 5.8 9.8-5.8 3.8-5.8-3.8Z" fill="#F3F0FF" />
        <Path d="M123.3 152l8.5 6.2-8.5 5.4-8.5-5.4 8.5-6.2Z" fill="#8B5CF6" opacity="0.46" />
        <Ellipse cx="131" cy="206" rx="27" ry="25" fill="url(#heroOrb)" opacity="0.48" />
        <Ellipse cx="131" cy="207" rx="13" ry="10" fill="#E9D5FF" opacity="0.68" />
        <Ellipse cx="131" cy="229" rx="40" ry="10" fill="#7C3AED" opacity="0.16" />
      </Svg>
    </Animated.View>
  );
}

function OnboardingDot({ active, dark = false }) {
  return (
    <View
      style={[
        styles.onboardingDot,
        active
          ? [
              styles.onboardingDotActive,
              { backgroundColor: dark ? '#FFFFFF' : '#6D28D9' },
            ]
          : { backgroundColor: dark ? 'rgba(255,255,255,0.3)' : '#E9D5FF' },
      ]}
    />
  );
}

function AndroidAuthOnboarding({
  insets,
  onOpenLogin,
  pageIndex,
  setPageIndex,
  onStartFreeTrial,
  onContinueFreePlan,
}) {
  const { width, height } = useWindowDimensions();
  const isCompactWidth = width <= 360;
  const isTallWidth = width >= 390;
  const isShortHeight = height <= 720;
  const isVeryShortHeight = height <= 680;
  const pagerRef = useRef(null);
  const entryOpacity = useRef(new Animated.Value(0)).current;
  const entryTranslateY = useRef(new Animated.Value(20)).current;
  const mascotFloat = useRef(new Animated.Value(0)).current;

  const heroTitleSize = isVeryShortHeight ? (isCompactWidth ? 33 : 35) : (isCompactWidth ? 38 : (isTallWidth ? 42 : 40));
  const heroLineHeight = heroTitleSize + (isVeryShortHeight ? 5 : 6);
  const mascotSize = isVeryShortHeight ? (isCompactWidth ? 198 : 220) : (isCompactWidth ? 240 : 265);
  const featureCardHeight = isVeryShortHeight ? (isCompactWidth ? 118 : 124) : (isCompactWidth ? 130 : 138);
  const heroFeatureMarginTop = isVeryShortHeight ? (isCompactWidth ? 56 : 68) : (isCompactWidth ? 84 : 96);
  const trustStripHeight = isVeryShortHeight ? 48 : (isShortHeight ? 52 : 58);
  const heroCtaHeight = isVeryShortHeight ? 46 : (isShortHeight ? 50 : 54);
  const screenTwoFeatureHeight = isVeryShortHeight ? (isCompactWidth ? 88 : 92) : (isShortHeight ? 88 : (isCompactWidth ? 98 : 102));
  const planPriceSize = isVeryShortHeight ? (isCompactWidth ? 38 : 42) : (isCompactWidth ? 42 : 46);
  const footerTextSize = isVeryShortHeight ? 8.1 : (isCompactWidth ? 8.5 : 8.8);
  const screenWidth = width;
  const heroHorizontalPadding = isCompactWidth ? 16 : 20;

  useEffect(() => {
    Animated.parallel([
      Animated.timing(entryOpacity, {
        toValue: 1,
        duration: 250,
        useNativeDriver: true,
      }),
      Animated.timing(entryTranslateY, {
        toValue: 0,
        duration: 250,
        easing: Easing.out(Easing.cubic),
        useNativeDriver: true,
      }),
    ]).start();
  }, [entryOpacity, entryTranslateY]);

  useEffect(() => {
    const animation = Animated.loop(
      Animated.sequence([
        Animated.timing(mascotFloat, {
          toValue: -4,
          duration: 1250,
          easing: Easing.inOut(Easing.sin),
          useNativeDriver: true,
        }),
        Animated.timing(mascotFloat, {
          toValue: 4,
          duration: 1250,
          easing: Easing.inOut(Easing.sin),
          useNativeDriver: true,
        }),
      ]),
    );
    animation.start();

    return () => animation.stop();
  }, [mascotFloat]);

  const heroCards = [
    {
      title: 'AI Mentor',
      desc: 'Instant answers and guidance',
      type: 'bot',
      iconColor: '#8B5CF6',
    },
    {
      title: 'Mock Tests',
      desc: 'Latest pattern mock tests',
      type: 'mock',
      iconColor: '#60A5FA',
    },
    {
      title: 'Weak Topics',
      desc: 'Focus on what you need',
      type: 'target',
      iconColor: '#FACC15',
    },
  ];

  const screenTwoFeatures = [
    {
      title: 'Ask Vini AI',
      desc: 'Get instant answers and smart guidance',
      type: 'bot',
      iconBg: '#F3E8FF',
      iconColor: '#7C3AED',
    },
    {
      title: 'Smart Practice',
      desc: 'Practice what matters on your weak topics',
      type: 'book',
      iconBg: '#DBEAFE',
      iconColor: '#2563EB',
    },
    {
      title: 'Mock Analysis',
      desc: 'Detailed analysis to boost your score',
      type: 'chart',
      iconBg: '#DCFCE7',
      iconColor: '#16A34A',
    },
    {
      title: 'Community Doubts',
      desc: 'Ask, discuss and learn together',
      type: 'community',
      iconBg: '#FFEDD5',
      iconColor: '#F97316',
    },
  ];

  const goToPage = (nextIndex) => {
    const target = Math.max(0, Math.min(1, nextIndex));
    pagerRef.current?.scrollTo({ x: target * screenWidth, animated: true });
    setPageIndex(target);
  };

  const heroAnimatedStyle = {
    opacity: entryOpacity,
    transform: [{ translateY: entryTranslateY }],
  };

  const heroTrustItems = [
    { type: 'students', color: '#16A34A', title: '10K+', subtitle: 'Students' },
    { type: 'star', color: '#FACC15', title: 'Trusted by', subtitle: 'Aspirants' },
    { type: 'shield', color: '#2563EB', title: 'Safe & Secure', subtitle: 'Your data is always safe' },
  ];

  const footerTrustItems = [
    {
      type: 'shield',
      color: '#16A34A',
      bg: '#DCFCE7',
      title: '2-Day Trial',
      subtitle: 'No hidden charges',
    },
    {
      type: 'lock',
      color: '#6D28D9',
      bg: '#F3E8FF',
      title: 'Safe & Secure',
      subtitle: 'Your data is protected',
    },
    {
      type: 'heart',
      color: '#E11D48',
      bg: '#FCE7F3',
      title: 'Made with ❤️',
      subtitle: 'in India for Indians',
    },
  ];

  return (
    <Animated.View style={[styles.onboardingRoot, heroAnimatedStyle]}>
      <ScrollView
        horizontal
        pagingEnabled
        ref={pagerRef}
        showsHorizontalScrollIndicator={false}
        onMomentumScrollEnd={(event) => {
          const next = Math.round(event.nativeEvent.contentOffset.x / Math.max(1, screenWidth));
          setPageIndex(next);
        }}
        scrollEventThrottle={16}
        contentContainerStyle={{ width: screenWidth * 2 }}
      >
        <LinearGradient
          colors={['#08002E', '#16005F', '#24008C']}
          start={{ x: 0, y: 0 }}
          end={{ x: 1, y: 1 }}
          style={[
            styles.onboardingPage,
            {
              width: screenWidth,
              paddingTop: insets.top + (isVeryShortHeight ? 4 : (isShortHeight ? 8 : 14)),
              paddingBottom: insets.bottom + (isVeryShortHeight ? 8 : (isShortHeight ? 12 : 18)),
              paddingHorizontal: heroHorizontalPadding,
            },
          ]}
        >
          <View style={styles.onboardingHeader}>
            <View style={styles.onboardingHeaderBrand}>
              <Image source={localAppLogo} style={styles.onboardingHeaderLogo} resizeMode="cover" />
              <View style={styles.onboardingHeaderCopy}>
                <Text style={styles.onboardingHeaderTitle}>VERTEX EXAM</Text>
                <Text style={styles.onboardingHeaderSubtitle}>AI Govt Exam Preparation</Text>
              </View>
            </View>
            <Pressable style={({ pressed }) => [styles.onboardingLoginButton, getButtonPressState(pressed)]} onPress={onOpenLogin}>
              <Text style={styles.onboardingLoginButtonText}>Login</Text>
            </Pressable>
          </View>

          <View style={[styles.onboardingHero, { marginTop: isVeryShortHeight ? 10 : (isShortHeight ? 18 : 26) }]}>
            <View style={styles.onboardingBadge}>
              <LandingFeatureIllustration type="sparkles" size={14} color="#FACC15" />
              <Text style={styles.onboardingBadgeText}>AI Guided Exam Preparation</Text>
            </View>

            <View style={[styles.onboardingHeroBody, { maxWidth: isVeryShortHeight ? 194 : (isCompactWidth ? 206 : 220) }]}>
              <Text style={[styles.onboardingHeroTitle, { fontSize: heroTitleSize, lineHeight: heroLineHeight }]}>
                Crack{'\n'}
                <Text style={styles.onboardingHeroTitleHighlight}>Govt Job</Text>{'\n'}
                Exam
              </Text>
              <Text style={styles.onboardingHeroSubtitle}>
                Smart practice, AI guidance and real exam experience to help you succeed.
              </Text>
            </View>

            <Animated.View style={[styles.onboardingMascotWrap, { right: isVeryShortHeight ? (isCompactWidth ? -10 : -6) : (isCompactWidth ? -24 : -16), top: isVeryShortHeight ? (isCompactWidth ? 118 : 98) : (isCompactWidth ? 106 : 90), transform: [{ translateY: mascotFloat }] }]}>
              <Image source={localLandingMascot} style={{ width: mascotSize, height: mascotSize }} resizeMode="contain" />
            </Animated.View>
          </View>

          <View style={[styles.onboardingHeroFeatureRow, { marginTop: heroFeatureMarginTop }]}>
            {heroCards.map((card, index) => (
              <Animated.View
                key={card.title}
                style={[
                  styles.onboardingHeroFeatureCard,
                  {
                    height: featureCardHeight,
                    opacity: entryOpacity,
                    transform: [{ translateY: Animated.add(entryTranslateY, new Animated.Value(index * 2)) }],
                  },
                ]}
              >
                <View style={styles.onboardingHeroFeatureIconCircle}>
                  {card.type === 'bot' ? <VertexRobotHeadIcon size={34} /> : <LandingFeatureIllustration type={card.type} size={34} color={card.iconColor} />}
                </View>
                <Text style={styles.onboardingHeroFeatureTitle}>{card.title}</Text>
                <Text style={styles.onboardingHeroFeatureDesc}>{card.desc}</Text>
              </Animated.View>
            ))}
          </View>

          <View style={[styles.onboardingTrustStrip, { height: trustStripHeight }]}>
            {heroTrustItems.map((item, index) => (
              <React.Fragment key={item.title}>
                <View style={styles.onboardingTrustItem}>
                  <LandingFeatureIllustration type={item.type} size={22} color={item.color} />
                  <Text style={styles.onboardingTrustText}>
                    <Text style={styles.onboardingTrustTextStrong}>{item.title}{'\n'}</Text>
                    {item.subtitle}
                  </Text>
                </View>
                {index < heroTrustItems.length - 1 ? <View style={styles.onboardingTrustDivider} /> : null}
              </React.Fragment>
            ))}
          </View>

          <Pressable
            style={({ pressed }) => [styles.onboardingPrimaryLightCta, { height: heroCtaHeight }, getButtonPressState(pressed)]}
            onPress={onStartFreeTrial}
          >
            <LandingFeatureIllustration type="rocket" size={22} color="#6D28D9" />
            <Text style={styles.onboardingPrimaryLightCtaText}>Start 2-Day Free Trial</Text>
          </Pressable>

          <Text style={styles.onboardingLoginHint}>
            Already have an account?{' '}
            <Text style={styles.onboardingLoginHintLink} onPress={onOpenLogin}>Login</Text>
          </Text>

          <View style={styles.onboardingDots}>
            <OnboardingDot active={pageIndex === 0} dark />
            <OnboardingDot active={pageIndex === 1} dark />
          </View>
        </LinearGradient>

        <View
          style={[
            styles.onboardingPage,
            styles.onboardingLightPage,
            {
              width: screenWidth,
              paddingTop: isVeryShortHeight ? 4 : 7,
              paddingBottom: Math.max(insets.bottom, isVeryShortHeight ? 2 : (isShortHeight ? 4 : 8)),
              paddingHorizontal: isCompactWidth ? 14 : 16,
            },
          ]}
        >
          <View style={styles.onboardingScreenTwoHeader}>
            <Pressable style={({ pressed }) => [styles.onboardingBackButton, getButtonPressState(pressed)]} onPress={() => goToPage(0)}>
              <LandingFeatureIllustration type="back" size={20} color="#4C1D95" />
            </Pressable>
            <Text style={styles.onboardingScreenTwoTitle}>Why Vertex Exam?</Text>
            <Text style={styles.onboardingScreenTwoSkip} onPress={onContinueFreePlan}>Skip</Text>
          </View>

          <ScrollView
            style={styles.onboardingScreenTwoScroll}
            showsVerticalScrollIndicator={false}
            bounces={false}
            contentContainerStyle={styles.onboardingScreenTwoScrollContent}
          >
            <View style={styles.onboardingScreenTwoMain}>
              <View style={styles.onboardingFeatureGrid}>
                {screenTwoFeatures.map((item) => (
                  <View key={item.title} style={[styles.onboardingFeatureGridCard, { height: screenTwoFeatureHeight }]}>
                    <View style={[styles.onboardingFeatureGridIconCircle, { backgroundColor: item.iconBg }]}>
                      {item.type === 'bot' ? <VertexRobotHeadIcon size={26} /> : <LandingFeatureIllustration type={item.type} size={26} color={item.iconColor} />}
                    </View>
                    <View style={styles.onboardingFeatureGridCopy}>
                      <Text numberOfLines={1} style={styles.onboardingFeatureGridTitle}>{item.title}</Text>
                      <Text numberOfLines={3} style={styles.onboardingFeatureGridDesc}>{item.desc}</Text>
                    </View>
                  </View>
                ))}
              </View>

              <View style={[styles.onboardingTrialCard, { padding: isShortHeight ? 14 : 16 }]}>
                <View style={styles.onboardingTrialBadge}>
                  <Text style={styles.onboardingTrialBadgeText}>BEST START</Text>
                </View>
                <View style={styles.onboardingTrialTopRow}>
                  <View style={styles.onboardingTrialLeft}>
                    <Text style={styles.onboardingTrialTitle}>2-Day Trial</Text>
                    <Text style={[styles.onboardingTrialPrice, { fontSize: planPriceSize, lineHeight: planPriceSize + 8 }]}>₹0</Text>
                    <Text style={styles.onboardingTrialSubtitle}>All premium features{'\n'}unlocked</Text>
                  </View>
                  <View style={styles.onboardingTrialDivider} />
                  <View style={styles.onboardingTrialBenefits}>
                    {['AI Mentor Access', 'Full Mock Tests', 'Smart Practice', 'Detailed Analysis', 'Priority Doubt Support'].map((benefit) => (
                      <View key={benefit} style={styles.onboardingBenefitRow}>
                        <LandingFeatureIllustration type="check" size={16} color="#16A34A" />
                        <Text style={styles.onboardingBenefitText}>{benefit}</Text>
                      </View>
                    ))}
                  </View>
                </View>

                <View style={styles.onboardingTrialNote}>
                  <LandingFeatureIllustration type="globe" size={24} color="#6D28D9" />
                  <View style={styles.onboardingTrialNoteCopy}>
                    <Text style={styles.onboardingTrialNoteTitle}>After trial, manage your plan from our website</Text>
                    <Text style={styles.onboardingTrialNoteSubtitle}>Flexible plans available</Text>
                  </View>
                </View>
              </View>

              <LinearGradient colors={['#6D28D9', '#2563EB']} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={styles.onboardingPrimaryGradientCta}>
                <Pressable style={({ pressed }) => [styles.onboardingPrimaryGradientCtaPressable, getButtonPressState(pressed)]} onPress={onStartFreeTrial}>
                  <LandingFeatureIllustration type="rocket" size={20} color="#FFFFFF" />
                  <Text style={styles.onboardingPrimaryGradientCtaText}>Start 2-Day Free Trial</Text>
                </Pressable>
              </LinearGradient>

              <Pressable style={({ pressed }) => [styles.onboardingSecondaryCta, getButtonPressState(pressed)]} onPress={onContinueFreePlan}>
                <Text style={styles.onboardingSecondaryCtaText}>Continue with Free Plan</Text>
              </Pressable>
            </View>

            <View style={[styles.onboardingDots, { marginTop: 14 }]}>
              <OnboardingDot active={pageIndex === 0} />
              <OnboardingDot active={pageIndex === 1} />
            </View>

            <View style={styles.onboardingFooterTrust}>
              {footerTrustItems.map((item) => (
                <View key={item.title} style={styles.onboardingFooterTrustItem}>
                  <View style={[styles.onboardingFooterTrustIconCircle, { backgroundColor: item.bg }]}>
                    <LandingFeatureIllustration type={item.type} size={18} color={item.color} />
                  </View>
                  <View style={styles.onboardingFooterTrustCopy}>
                    <Text style={styles.onboardingFooterTrustTitle}>{item.title}</Text>
                    <Text style={[styles.onboardingFooterTrustSubtitle, { fontSize: footerTextSize }]}>{item.subtitle}</Text>
                  </View>
                </View>
              ))}
            </View>
          </ScrollView>
        </View>
      </ScrollView>
    </Animated.View>
  );
}

function getBannerToneColors(tone = 'home') {
  switch (tone) {
    case 'mentor':
      return { start: '#047857', end: '#10B981' };
    case 'mock':
      return { start: '#1D4ED8', end: '#3B82F6' };
    case 'profile':
      return { start: '#C2410C', end: '#F97316' };
    case 'home':
    case 'soft':
    default:
      return { start: '#5B21B6', end: '#7C3AED' };
  }
}

function deriveNotificationMockView(actionUrl = '') {
  const match = String(actionUrl || '').toLowerCase().match(/[?&]view=(overview|full|subject|topic|pyq)/);
  return match?.[1] || 'full';
}

function normalizeNotificationItem(item = {}) {
  return {
    id: item?.id,
    title: `${item?.title || 'Notification'}`.trim() || 'Notification',
    body: `${item?.body || ''}`.trim(),
    type: `${item?.type || 'info'}`.trim() || 'info',
    action_url: `${item?.action_url || ''}`.trim(),
    is_read: Boolean(item?.is_read),
    published_at: item?.published_at || null,
  };
}

function normalizeNotificationFeed(items = []) {
  return (Array.isArray(items) ? items : [])
    .map((item) => normalizeNotificationItem(item))
    .filter((item) => item.id !== undefined && item.id !== null);
}

function mergeNotificationFeed(current = [], incoming = []) {
  const merged = new Map();

  [...normalizeNotificationFeed(incoming), ...normalizeNotificationFeed(current)].forEach((item) => {
    const key = String(item.id);
    const existing = merged.get(key);
    merged.set(key, existing ? {
      ...existing,
      ...item,
      is_read: Boolean(existing.is_read && item.is_read),
    } : item);
  });

  return Array.from(merged.values()).sort((left, right) => {
    const leftTime = left?.published_at ? new Date(left.published_at).getTime() : 0;
    const rightTime = right?.published_at ? new Date(right.published_at).getTime() : 0;

    if (rightTime !== leftTime) {
      return rightTime - leftTime;
    }

    return Number(right.id || 0) - Number(left.id || 0);
  });
}

function countUnreadNotifications(items = []) {
  return normalizeNotificationFeed(items).filter((item) => !item.is_read).length;
}

function getNotificationToneMeta(type = 'info') {
  switch (`${type || ''}`.toLowerCase()) {
    case 'success':
      return { icon: 'checkmark-circle-outline', accent: '#16A34A', background: 'rgba(22,163,74,0.12)' };
    case 'warning':
      return { icon: 'alert-circle-outline', accent: '#F59E0B', background: 'rgba(245,158,11,0.14)' };
    case 'error':
      return { icon: 'close-circle-outline', accent: '#EF4444', background: 'rgba(239,68,68,0.12)' };
    case 'info':
    default:
      return { icon: 'notifications-outline', accent: '#3B82F6', background: 'rgba(59,130,246,0.12)' };
  }
}

function isMeaningfulCommunityPost(item) {
  const title = String(item?.title || '').trim();
  const description = String(item?.description || item?.body || '').trim();
  const combined = `${title} ${description}`.trim();

  if (combined.length < 12) {
    return false;
  }

  const lower = combined.toLowerCase();
  const gibberishPatterns = [
    /^(h|s|j|x|z){4,}$/i,
    /hshshs/i,
    /jssushvd/i,
    /test\s*test/i,
    /dummy/i,
  ];

  return !gibberishPatterns.some((pattern) => pattern.test(lower));
}

function getCommunityPrimaryMetaTag(doubt) {
  const tags = Array.isArray(doubt?.tags) ? doubt.tags.filter(Boolean) : [];
  return tags[0] || 'Community';
}

function getCommunityItemTimestamp(item) {
  const raw = item?.createdAt || item?.created_at || item?.date || item?.updatedAt || item?.updated_at || null;
  const stamp = raw ? new Date(raw).getTime() : 0;
  return Number.isFinite(stamp) ? stamp : 0;
}

function getCommunityFeedFilterOptions(items = []) {
  const subjectLookup = new Map(communityTagGroups.SUBJECT.map((subject) => [subject.toLowerCase(), subject]));
  const dynamicSubjects = new Set();

  items.forEach((item) => {
    const candidates = [
      ...(Array.isArray(item?.tags) ? item.tags : []),
      getCommunityPrimaryMetaTag(item),
    ];

    candidates.forEach((candidate) => {
      const normalized = String(candidate || '').trim().toLowerCase();
      if (subjectLookup.has(normalized)) {
        dynamicSubjects.add(subjectLookup.get(normalized));
      }
    });
  });

  return [
    ['all', 'All'],
    ['solved', 'Solved'],
    ['unsolved', 'Unsolved'],
    ...Array.from(dynamicSubjects).map((subject) => [subject.toLowerCase(), subject]),
  ];
}

export default function App() {
  const supportsAndroidAuthLanding = Platform.OS === 'android';
  const [token, setToken] = useState('');
  const tokenRef = useRef('');
  const authStorageHydratedRef = useRef(false);
  const bootstrapRequestRef = useRef(null);
  const [bootstrap, setBootstrap] = useState(null);
  const [bootstrapError, setBootstrapError] = useState('');
  const [publicBranding, setPublicBranding] = useState(defaultPlatformBranding);
  const [screen, setScreen] = useState('home');
  const screenRef = useRef('home');
  const bootstrapRef = useRef(null);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const [loginAlert, setLoginAlert] = useState(null);
  const [practiceSession, setPracticeSession] = useState(null);
  const [practiceSessionVisible, setPracticeSessionVisible] = useState(false);
  const [practiceSessionLoading, setPracticeSessionLoading] = useState(false);
  const [practiceSessionError, setPracticeSessionError] = useState('');
  const [practicePendingPayload, setPracticePendingPayload] = useState(null);
  const [mockAttempt, setMockAttempt] = useState(null);
  const [mockModalVisible, setMockModalVisible] = useState(false);
  const [mockAttemptLoading, setMockAttemptLoading] = useState(false);
  const [mockAttemptError, setMockAttemptError] = useState('');
  const [mockModalMode, setMockModalMode] = useState('live');
  const [mockPendingAction, setMockPendingAction] = useState(null);
  const [mockSubmittedView, setMockSubmittedView] = useState('result');
  const practiceSessionRef = useRef(null);
  const mockAttemptRef = useRef(null);
  const practiceOpenRequestRef = useRef(0);
  const practiceOpenInFlightRef = useRef(false);
  const mockShellRequestRef = useRef(0);
  const mockLaunchInFlightRef = useRef(false);
  const submittedAttemptOpenInFlightRef = useRef('');
  const mockSaveQueueRef = useRef(Promise.resolve());
  const [theme, setTheme] = useState('light');
  const [form, setForm] = useState({
    email: '',
    password: '',
  });
  const [authMode, setAuthMode] = useState(supportsAndroidAuthLanding ? 'landing' : 'login');
  const [authLandingPage, setAuthLandingPage] = useState(0);
  const [registerForm, setRegisterForm] = useState({
    name: '',
    selected_exam_id: '',
    country_code: '+91',
    phone: '',
    email: '',
    referral_code: '',
    password: '',
    password_confirmation: '',
    accepted_legal: false,
  });
  const [verificationForm, setVerificationForm] = useState({
    otp: '',
  });
  const [passwordResetForm, setPasswordResetForm] = useState({
    email: '',
    otp: '',
    password: '',
    password_confirmation: '',
  });
  const [registrationVerification, setRegistrationVerification] = useState(null);
  const [passwordResetVerification, setPasswordResetVerification] = useState(null);
  const [showLoginPassword, setShowLoginPassword] = useState(false);
  const [showRegisterPassword, setShowRegisterPassword] = useState(false);
  const [showRegisterPasswordConfirmation, setShowRegisterPasswordConfirmation] = useState(false);
  const [registerExamPickerVisible, setRegisterExamPickerVisible] = useState(false);
  const [publicRegisterConfig, setPublicRegisterConfig] = useState({
    exams: [],
    default_country_code: '+91',
    default_country_label: 'India (+91)',
    terms_url: '',
    privacy_url: '',
    resend_cooldown_seconds: 30,
  });
  const [communityItems, setCommunityItems] = useState([]);
  const [communityPagination, setCommunityPagination] = useState({ currentPage: 1, nextPage: 1, hasMore: true, limit: 10 });
  const [communityLoading, setCommunityLoading] = useState(false);
  const [communityLoadingMore, setCommunityLoadingMore] = useState(false);
  const [communityError, setCommunityError] = useState('');
  const [communityQuery, setCommunityQuery] = useState('');
  const [communityDebouncedQuery, setCommunityDebouncedQuery] = useState('');
  const [communityFilter, setCommunityFilter] = useState('all');
  const [communityShowSearch, setCommunityShowSearch] = useState(false);
  const [communityShowFilters, setCommunityShowFilters] = useState(false);
  const [communityComposerVisible, setCommunityComposerVisible] = useState(false);
  const [communityComposerBusy, setCommunityComposerBusy] = useState(false);
  const [communityGuidelinesVisible, setCommunityGuidelinesVisible] = useState(false);
  const [communityBlockedUsers, setCommunityBlockedUsers] = useState([]);
  const emptyCommunityComposer = {
    title: '',
    description: '',
    tags: [],
    image: null,
    imagePreview: '',
    existingImageUrl: '',
    removeImage: false,
    tagSearch: '',
  };
  const [communityComposer, setCommunityComposer] = useState(emptyCommunityComposer);
  const [communityThread, setCommunityThread] = useState(null);
  const [communityThreadLoading, setCommunityThreadLoading] = useState(false);
  const [communityThreadSort, setCommunityThreadSort] = useState('top');
  const emptyCommunityReplyDraft = {
    text: '',
    image: null,
    imagePreview: '',
    existingImageUrl: '',
    removeImage: false,
  };
  const [communityReplyDraft, setCommunityReplyDraft] = useState(emptyCommunityReplyDraft);
  const [communityReplyBusy, setCommunityReplyBusy] = useState(false);
  const [communityEditingDoubtId, setCommunityEditingDoubtId] = useState(null);
  const [communityEditingReplyId, setCommunityEditingReplyId] = useState(null);
  const [viniVisible, setViniVisible] = useState(false);
  const [viniDraft, setViniDraft] = useState('');
  const [viniSending, setViniSending] = useState(false);
  const [viniMessages, setViniMessages] = useState([]);
  const [viniSessionId, setViniSessionId] = useState(() => createViniSessionId());
  const [notificationsVisible, setNotificationsVisible] = useState(false);
  const [notificationFeed, setNotificationFeed] = useState([]);
  const [notificationUnreadCount, setNotificationUnreadCount] = useState(0);
  const [notificationPermissionStatus, setNotificationPermissionStatus] = useState(Platform.OS === 'web' ? 'granted' : 'idle');
  const [appPermissionsState, setAppPermissionsState] = useState(() => createDefaultAppPermissionsState());
  const [appPermissionsModalVisible, setAppPermissionsModalVisible] = useState(false);
  const [appPermissionsBusy, setAppPermissionsBusy] = useState(false);
  const [permissionPromptBusy, setPermissionPromptBusy] = useState(false);
  const [permissionPrompt, setPermissionPrompt] = useState(null);
  const viniRealtimeBufferRef = useRef(new Map());
  const viniRealtimeWaitersRef = useRef(new Map());
  const viniTypingRunRef = useRef(0);
  const viniPersistenceReadyRef = useRef(false);
  const viniStorageKeysRef = useRef(null);
  const viniPulse = useRef(new Animated.Value(0)).current;
  const notificationPollTimerRef = useRef(null);
  const appStateRef = useRef(AppState.currentState);
  const permissionPromptActionRef = useRef(null);
  const appPermissionsStateRef = useRef(createDefaultAppPermissionsState());
  const appPermissionsHydratedUserRef = useRef('');
  const oneSignalStateRef = useRef({
    appId: '',
    initialized: false,
    permissionListener: null,
    clickListener: null,
  });
  const notificationActionHandlerRef = useRef(null);
  const pendingNotificationActionRef = useRef(null);
  const recentRuntimeReportsRef = useRef(new Map());
  const reportMobileRuntimeIssueRef = useRef(async () => {});

  const palette = palettes[theme];
  const themeStyles = useMemo(() => createThemeStyles(palette, theme), [palette, theme]);
  const currentBranding = bootstrap?.platform?.branding || publicBranding;
  const viniUserId = bootstrap?.user?.id ? String(bootstrap.user.id) : '';
  const notificationFeatureEnabled = Platform.OS === 'web' || notificationPermissionStatus === 'granted';
  const normalizeRuntimeIssueValue = (value, fallback = '') => {
    const normalized = `${value || ''}`.trim();
    return normalized || fallback;
  };
  const pruneRecentRuntimeReports = () => {
    while (recentRuntimeReportsRef.current.size > 50) {
      const oldestKey = recentRuntimeReportsRef.current.keys().next().value;
      if (!oldestKey) {
        break;
      }
      recentRuntimeReportsRef.current.delete(oldestKey);
    }
  };
  reportMobileRuntimeIssueRef.current = async (payload = {}) => {
    if (Platform.OS === 'web') {
      return;
    }

    const category = normalizeRuntimeIssueValue(payload.category, 'runtime_error');
    const message = normalizeRuntimeIssueValue(payload.message, 'Unknown mobile app error');
    const issueKey = [
      category,
      message,
      normalizeRuntimeIssueValue(payload.screen, screenRef.current),
      normalizeRuntimeIssueValue(payload.action),
      normalizeRuntimeIssueValue(payload.error_class),
    ].join('|');
    const now = Date.now();
    const lastReportedAt = recentRuntimeReportsRef.current.get(issueKey);

    if (lastReportedAt && (now - lastReportedAt) < 30000) {
      return;
    }

    recentRuntimeReportsRef.current.set(issueKey, now);
    pruneRecentRuntimeReports();

    const bearerToken = `${tokenRef.current || ''}`.trim();
    const stackTrace = normalizeRuntimeIssueValue(payload.stack_trace);

    try {
      await fetch(buildApiUrl('/api/mobile/runtime-errors'), {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          ...(bearerToken ? { Authorization: `Bearer ${bearerToken}` } : {}),
          'X-Client-Platform': 'app',
        },
        body: JSON.stringify({
          platform: Platform.OS,
          severity: normalizeRuntimeIssueValue(payload.severity, 'error'),
          category,
          screen: normalizeRuntimeIssueValue(payload.screen, screenRef.current || 'home'),
          action: normalizeRuntimeIssueValue(payload.action),
          app_version: MOBILE_APP_VERSION || null,
          app_build: MOBILE_APP_BUILD || null,
          release_channel: __DEV__ ? 'development' : 'production',
          error_class: normalizeRuntimeIssueValue(payload.error_class),
          message,
          stack_trace: stackTrace || null,
          context: {
            ...(payload.context && typeof payload.context === 'object' ? payload.context : {}),
            auth_state: bearerToken ? 'authenticated' : 'guest',
            current_screen: screenRef.current || 'home',
            has_bootstrap: !!bootstrapRef.current,
            user_id: bootstrapRef.current?.user?.id || null,
          },
          device: {
            os: Platform.OS,
            os_version: `${Platform.Version ?? ''}`.trim() || null,
            is_dev: !!__DEV__,
          },
        }),
      });
    } catch {}
  };
  const themeValue = useMemo(() => ({
    theme,
    palette,
    themeStyles,
    toggleTheme: () => setTheme((current) => current === 'light' ? 'dark' : 'light'),
  }), [theme, palette, themeStyles]);

  useEffect(() => {
    practiceSessionRef.current = practiceSession;
  }, [practiceSession]);

  useEffect(() => {
    if (practiceSession) {
      setPracticeSessionVisible(true);
      setPracticeSessionLoading(false);
      setPracticeSessionError('');
    }
  }, [practiceSession]);

  useEffect(() => {
    mockAttemptRef.current = mockAttempt;
  }, [mockAttempt]);

  useEffect(() => {
    if (mockAttempt) {
      setMockModalVisible(true);
      setMockAttemptLoading(false);
      setMockAttemptError('');
      setMockModalMode(mockAttempt?.status === 'submitted' ? 'submitted' : 'live');
    }
  }, [mockAttempt]);

  useEffect(() => {
    tokenRef.current = token;
  }, [token]);

  useEffect(() => {
    screenRef.current = screen;
  }, [screen]);

  useEffect(() => {
    bootstrapRef.current = bootstrap;
  }, [bootstrap]);

  useEffect(() => {
    appPermissionsStateRef.current = appPermissionsState;
  }, [appPermissionsState]);

  function flushPendingNotificationAction() {
    const handler = notificationActionHandlerRef.current;
    const pendingAction = pendingNotificationActionRef.current;

    if (typeof handler !== 'function' || !pendingAction) {
      return;
    }

    pendingNotificationActionRef.current = null;
    Promise.resolve(handler(pendingAction.actionUrl, pendingAction.fallbackBody)).catch((error) => {
      reportMobileRuntimeIssueRef.current({
        severity: 'error',
        category: 'notification_action_error',
        action: 'flush_pending_notification_action',
        error_class: error?.name || 'Error',
        message: error?.message || 'Notification action could not be completed.',
        stack_trace: error?.stack || '',
        context: {
          action_url: pendingAction.actionUrl,
        },
      });
    });
  }

  function registerNotificationActionHandler(handler) {
    notificationActionHandlerRef.current = typeof handler === 'function' ? handler : null;

    if (notificationActionHandlerRef.current) {
      flushPendingNotificationAction();
    }
  }

  function dispatchNotificationAction(actionUrl, fallbackBody = '') {
    const normalizedActionUrl = `${actionUrl || ''}`.trim();

    if (!normalizedActionUrl) {
      return;
    }

    const handler = notificationActionHandlerRef.current;

    if (typeof handler === 'function') {
      Promise.resolve(handler(normalizedActionUrl, fallbackBody)).catch((error) => {
        reportMobileRuntimeIssueRef.current({
          severity: 'error',
          category: 'notification_action_error',
          action: 'dispatch_notification_action',
          error_class: error?.name || 'Error',
          message: error?.message || 'Notification action could not be opened.',
          stack_trace: error?.stack || '',
          context: {
            action_url: normalizedActionUrl,
          },
        });
      });
      return;
    }

    pendingNotificationActionRef.current = {
      actionUrl: normalizedActionUrl,
      fallbackBody,
    };
  }

  useEffect(() => {
    if (Platform.OS === 'web') {
      return undefined;
    }

    const errorUtils = global?.ErrorUtils;
    if (!errorUtils?.getGlobalHandler || !errorUtils?.setGlobalHandler) {
      return undefined;
    }

    const previousHandler = errorUtils.getGlobalHandler();

    errorUtils.setGlobalHandler((error, isFatal) => {
      reportMobileRuntimeIssueRef.current({
        severity: isFatal ? 'fatal' : 'error',
        category: isFatal ? 'js_fatal_error' : 'js_unhandled_error',
        action: 'global_error_handler',
        error_class: normalizeRuntimeIssueValue(error?.name, 'Error'),
        message: normalizeRuntimeIssueValue(error?.message || error, 'Unhandled mobile runtime error'),
        stack_trace: normalizeRuntimeIssueValue(error?.stack),
      });

      if (typeof previousHandler === 'function') {
        previousHandler(error, isFatal);
      }
    });

    return () => {
      if (typeof previousHandler === 'function') {
        errorUtils.setGlobalHandler(previousHandler);
      }
    };
  }, []);

  useEffect(() => {
    let active = true;

    async function hydrateStoredAuthToken() {
      const storedToken = await getStoredAuthToken();
      if (!active) {
        return;
      }

      authStorageHydratedRef.current = true;

      if (!storedToken) {
        return;
      }

      setToken(storedToken);

      try {
        await refreshBootstrap(storedToken, { force: true });
      } catch (error) {
        if (!active) {
          return;
        }

        if (Number(error?.status || 0) === 401) {
          await clearStoredAuthToken();
          setNotificationPermissionStatus(Platform.OS === 'web' ? 'granted' : 'idle');
          setToken('');
        }
      }
    }

    hydrateStoredAuthToken();

    return () => {
      active = false;
    };
  }, []);

  useEffect(() => {
    if (!authStorageHydratedRef.current) {
      return;
    }

    if (token) {
      setStoredAuthToken(token);
      return;
    }

    clearStoredAuthToken();
  }, [token]);

  useEffect(() => () => {
    viniRealtimeWaitersRef.current.forEach((waiter) => {
      clearTimeout(waiter.timeoutId);
      waiter.reject(new Error('Vini realtime listener closed.'));
    });
    viniRealtimeWaitersRef.current.clear();
    viniRealtimeBufferRef.current.clear();
    viniTypingRunRef.current += 1;
    disconnectViniRealtime();
  }, []);

  useEffect(() => () => {
    const oneSignal = getOneSignalClient();

    if (!oneSignal || !oneSignalStateRef.current.initialized) {
      return;
    }

    if (oneSignalStateRef.current.permissionListener) {
      oneSignal.Notifications.removeEventListener('permissionChange', oneSignalStateRef.current.permissionListener);
    }

    if (oneSignalStateRef.current.clickListener) {
      oneSignal.Notifications.removeEventListener('click', oneSignalStateRef.current.clickListener);
    }

    oneSignalStateRef.current = {
      appId: '',
      initialized: false,
      permissionListener: null,
      clickListener: null,
    };
  }, []);

  useEffect(() => {
    viniStorageKeysRef.current = viniUserId ? getMobileViniStorageKeys(viniUserId) : null;
  }, [viniUserId]);

  useEffect(() => {
    let active = true;

    async function hydrateViniState() {
      if (!viniUserId) {
        viniPersistenceReadyRef.current = false;
        setViniMessages([]);
        setViniSessionId(createViniSessionId());
        return;
      }

      viniPersistenceReadyRef.current = false;

      try {
        const keys = getMobileViniStorageKeys(viniUserId);
        const entries = await viniStorageGetMany([keys.sessionKey, keys.messagesKey]);
        if (!active) {
          return;
        }

        const stored = Object.fromEntries(entries);
        const nextSessionId = `${stored[keys.sessionKey] || ''}`.trim() || createViniSessionId();
        const nextMessages = (() => {
          try {
            const parsed = JSON.parse(stored[keys.messagesKey] || '[]');
            return Array.isArray(parsed) ? parsed.filter((item) => item?.id && item?.role && item?.text).slice(-20) : [];
          } catch {
            return [];
          }
        })();

        setViniSessionId(nextSessionId);
        setViniMessages(nextMessages);
      } catch {
        if (active) {
          setViniSessionId(createViniSessionId());
          setViniMessages([]);
        }
      } finally {
        if (active) {
          viniPersistenceReadyRef.current = true;
        }
      }
    }

    hydrateViniState();

    return () => {
      active = false;
    };
  }, [viniUserId]);

  useEffect(() => {
    if (!viniUserId || !viniPersistenceReadyRef.current) {
      return;
    }

    const keys = getMobileViniStorageKeys(viniUserId);
    viniStorageSetMany([
      [keys.sessionKey, viniSessionId || createViniSessionId()],
      [keys.messagesKey, JSON.stringify((viniMessages || []).slice(-20))],
    ]).catch(() => {});
  }, [viniMessages, viniSessionId, viniUserId]);

  useEffect(() => {
    if (Platform.OS !== 'android') {
      return undefined;
    }

    const syncKeepAwake = async (nextState) => {
      try {
        if (nextState === 'active') {
          await activateKeepAwakeAsync(APP_KEEP_AWAKE_TAG);
        } else {
          await deactivateKeepAwake(APP_KEEP_AWAKE_TAG);
        }
      } catch (error) {
        if (__DEV__) {
        debugLog('Keep awake error:', error);
        }
      }
    };

    syncKeepAwake(AppState.currentState);

    const subscription = AppState.addEventListener('change', syncKeepAwake);
    return () => {
      subscription.remove?.();
      deactivateKeepAwake(APP_KEEP_AWAKE_TAG).catch(() => {});
    };
  }, []);

  useEffect(() => {
    const animation = Animated.sequence([
      Animated.timing(viniPulse, {
        toValue: 1,
        duration: 550,
        easing: Easing.out(Easing.quad),
        useNativeDriver: true,
      }),
      Animated.timing(viniPulse, {
        toValue: 0,
        duration: 650,
        easing: Easing.in(Easing.quad),
        useNativeDriver: true,
      }),
    ]);

    animation.start();

    return () => animation.stop();
  }, [viniPulse]);

  function waitForViniRealtimeResponse({ requestId, timeoutMs = 12000 }) {
    if (!requestId) {
      return Promise.reject(new Error('Missing Vini realtime request id.'));
    }

    const buffered = viniRealtimeBufferRef.current.get(requestId);
    if (buffered) {
      viniRealtimeBufferRef.current.delete(requestId);
      return Promise.resolve(buffered);
    }

    return new Promise((resolve, reject) => {
      const timeoutId = setTimeout(() => {
        viniRealtimeWaitersRef.current.delete(requestId);
        reject(new Error('Vini realtime response timed out.'));
      }, timeoutMs);

      viniRealtimeWaitersRef.current.set(requestId, {
        timeoutId,
        reject,
        resolve: (response) => {
          clearTimeout(timeoutId);
          viniRealtimeWaitersRef.current.delete(requestId);
          resolve(response);
        },
      });
    });
  }

  function handleViniRealtimeResponse(response) {
    if (!response?.request_id) {
      return;
    }

    setViniMessages((current) => mergeViniMessages(current, [toViniAssistantMessage(response)]));

    const waiter = viniRealtimeWaitersRef.current.get(response.request_id);
    if (waiter) {
      waiter.resolve(response);
      return;
    }

    viniRealtimeBufferRef.current.set(response.request_id, response);
    if (viniRealtimeBufferRef.current.size > 20) {
      const oldestKey = viniRealtimeBufferRef.current.keys().next().value;
      if (oldestKey) {
        viniRealtimeBufferRef.current.delete(oldestKey);
      }
    }
  }

  async function fetchJson(path, options = {}, authToken = token) {
    const {
      timeoutMs = 15000,
      ...requestOptions
    } = options || {};
    const isFormData = typeof FormData !== 'undefined' && requestOptions?.body instanceof FormData;
    const targetUrl = buildApiUrl(path);
    const requestMethod = `${requestOptions?.method || 'GET'}`.toUpperCase();
    let response;
    const abortController = typeof AbortController !== 'undefined' ? new AbortController() : null;
    const timeoutId = abortController
      ? setTimeout(() => abortController.abort(), Math.max(1000, Number(timeoutMs) || 15000))
      : null;

    try {
      response = await fetch(targetUrl, {
        headers: {
          Accept: 'application/json',
          ...(isFormData ? {} : { 'Content-Type': 'application/json' }),
          ...(authToken ? { Authorization: `Bearer ${authToken}` } : {}),
          'X-Client-Platform': 'app',
        },
        ...(abortController ? { signal: abortController.signal } : {}),
        ...requestOptions,
      });
    } catch (error) {
      if (timeoutId) {
        clearTimeout(timeoutId);
      }

      if (error?.name === 'AbortError') {
        reportMobileRuntimeIssueRef.current({
          severity: 'error',
          category: 'api_timeout_error',
          action: `${requestMethod} ${path}`,
          error_class: 'AbortError',
          message: `API request timed out for ${path}`,
          context: {
            target_url: targetUrl,
            timeout_ms: timeoutMs,
          },
        });
        throw new Error(`Request timed out. Verify backend is reachable at ${API_ROOT_URL}`);
      }

      reportMobileRuntimeIssueRef.current({
        severity: 'error',
        category: 'api_connection_error',
        action: `${requestMethod} ${path}`,
        error_class: normalizeRuntimeIssueValue(error?.name, 'NetworkError'),
        message: `API connection failed for ${path}`,
        stack_trace: normalizeRuntimeIssueValue(error?.stack),
        context: {
          target_url: targetUrl,
        },
      });
      throw new Error(`API connection failed. Verify backend is reachable at ${API_ROOT_URL}`);
    }

    if (timeoutId) {
      clearTimeout(timeoutId);
    }

    const responseText = await response.text().catch(() => '');
    let data = {};

    if (responseText) {
      try {
        data = JSON.parse(responseText);
      } catch {
        data = {};
      }
    }

    if (!response.ok) {
      if (response.status >= 500) {
        reportMobileRuntimeIssueRef.current({
          severity: response.status >= 500 ? 'error' : 'warning',
          category: 'api_server_error',
          action: `${requestMethod} ${path}`,
          error_class: 'HttpError',
          message: normalizeRuntimeIssueValue(data?.message, `Server error ${response.status} for ${path}`),
          context: {
            status: response.status,
            target_url: targetUrl,
            response_preview: `${responseText || ''}`.slice(0, 1000),
          },
        });
      }

      if (response.status === 401 && authToken) {
        await clearAuthenticatedLocalState({
          nextMessage: data?.message || 'Your account was signed in on another device. Please log in again.',
        });
      }

      throw toHttpError({
        status: response.status,
        responseText,
      }, data, 'Request failed');
    }

    return data;
  }

  async function pollViniJob(jobId, authToken = token, options = {}) {
    const {
      pollIntervalMs = 1000,
      timeoutMs = 30000,
    } = options;

    const startedAt = Date.now();

    while ((Date.now() - startedAt) < timeoutMs) {
      await delay(pollIntervalMs);
      const job = await fetchJson(`/api/vini/chat/status/${jobId}`, {}, authToken);

      if (job?.status === 'completed') {
        return job.data || {};
      }

      if (job?.status === 'failed') {
        throw new Error(job?.error || 'Vini is unavailable right now. Please try again.');
      }
    }

    throw new Error('Vini response is taking longer than expected. Please try again.');
  }

  async function sendUnifiedViniMessage(text, authToken = token) {
    const data = await fetchJson('/api/vini/chat', {
      method: 'POST',
      body: JSON.stringify({
        message: text,
        session_id: viniSessionId,
        delivery: 'auto',
      }),
    }, authToken);

    if (data?.session_id) {
      setViniSessionId(data.session_id);
    }

    if (data?.job_id) {
      try {
        return await waitForViniRealtimeResponse({
          requestId: data.request_id,
        });
      } catch {
        // Fall back to polling when websocket delivery is unavailable.
      }

      return pollViniJob(data.job_id, authToken);
    }

    return data;
  }

  async function loadViniSync(authToken = token) {
    if (!viniSessionId) {
      return [];
    }

    const data = await fetchJson(`/api/vini/chat/sync?session_id=${encodeURIComponent(viniSessionId)}`, {}, authToken);
    return Array.isArray(data?.responses) ? data.responses : [];
  }

  useEffect(() => {
    const timeout = setTimeout(() => setCommunityDebouncedQuery(communityQuery.trim()), 300);
    return () => clearTimeout(timeout);
  }, [communityQuery]);

  useEffect(() => {
    let active = true;

    async function syncViniHistory() {
      if (!viniVisible || !tokenRef.current) {
        return;
      }

      try {
        const responses = await loadViniSync(tokenRef.current);
        if (!active || !responses.length) {
          return;
        }

        setViniMessages((current) => mergeViniMessages(current, responses.map(toViniAssistantMessage)));
      } catch {
        // Silent reconnect recovery.
      }
    }

    syncViniHistory();

    return () => {
      active = false;
    };
  }, [viniVisible, viniSessionId]);

  useEffect(() => {
    if (!viniVisible || !viniUserId || !viniSessionId || !tokenRef.current) {
      return undefined;
    }

    return subscribeToViniRealtime({
      realtimeConfig: bootstrap?.platform?.realtime?.vini,
      userId: viniUserId,
      sessionId: viniSessionId,
      authToken: tokenRef.current,
      onResponse: handleViniRealtimeResponse,
    });
  }, [bootstrap, viniSessionId, viniUserId, viniVisible, token]);

  useEffect(() => {
    const currentSessionUuid = String(bootstrap?.auth?.session_uuid || '').trim();
    if (!bootstrap?.user?.id || !tokenRef.current || !currentSessionUuid) {
      return undefined;
    }

    return subscribeToStudentSessionUpdates({
      realtimeConfig: bootstrap?.platform?.realtime?.vini,
      userId: bootstrap.user.id,
      authToken: tokenRef.current,
      onSessionUpdate: (payload = {}) => {
        const activeLoginUuid = String(payload?.active_login_uuid || '').trim();
        if (!activeLoginUuid || activeLoginUuid === currentSessionUuid) {
          return;
        }

        clearAuthenticatedLocalState({
          nextMessage: 'Your account was signed in on another device. Please log in again.',
        }).catch(() => null);
      },
    });
  }, [bootstrap?.auth?.session_uuid, bootstrap?.platform?.realtime?.vini, bootstrap?.user?.id, token]);

  useEffect(() => {
    let active = true;

    async function loadPublicBranding() {
      try {
        const data = await fetchJson('/api/public/platform-config', {}, '');
        if (active && data?.branding) {
          setPublicBranding((current) => ({
            ...current,
            ...data.branding,
          }));
        }
        if (active && data?.register) {
          setPublicRegisterConfig({
            exams: data.register.exams || [],
            default_country_code: data.register.default_country_code || '+91',
            default_country_label: data.register.default_country_label || 'India (+91)',
            terms_url: data.register.terms_url || '',
            privacy_url: data.register.privacy_url || '',
            resend_cooldown_seconds: data.register.resend_cooldown_seconds || 30,
          });
          setRegisterForm((current) => ({
            ...current,
            country_code: current.country_code || data.register.default_country_code || '+91',
            selected_exam_id: current.selected_exam_id || String(data.register.exams?.[0]?.id || ''),
          }));
        }
      } catch {
        // Keep the local fallback branding when the public config endpoint is unavailable.
      }
    }

    loadPublicBranding();

    return () => {
      active = false;
    };
  }, []);

  async function refreshBootstrap(authToken = token, options = {}) {
    const { force = false } = options;

    if (!force && bootstrapRequestRef.current) {
      return bootstrapRequestRef.current;
    }

    setBusy(true);
    setBootstrapError('');
    const request = (async () => {
      try {
        const data = await fetchJson('/api/student/bootstrap', {}, authToken);
        setBootstrap(data);
        setBootstrapError('');
        if (data?.platform?.branding) {
          setPublicBranding((current) => ({
            ...current,
            ...data.platform.branding,
          }));
        }
        return data;
      } catch (error) {
        setMessage(error.message);
        setBootstrapError(error.message || 'Unable to load your app data.');
        throw error;
      } finally {
        bootstrapRequestRef.current = null;
        setBusy(false);
      }
    })();

    bootstrapRequestRef.current = request;

    return request;
  }

  function closePracticeSessionShell() {
    practiceOpenRequestRef.current += 1;
    practiceOpenInFlightRef.current = false;
    setPracticeSessionVisible(false);
    setPracticeSessionLoading(false);
    setPracticeSessionError('');
    setPracticePendingPayload(null);
    setPracticeSession(null);
  }

  function retryStartPractice() {
    if (!practicePendingPayload) {
      return;
    }

    startPractice(practicePendingPayload);
  }

  function closeMockAttemptShell(options = {}) {
    const { clearAttempt = true, clearPendingAction = true } = options;

    mockShellRequestRef.current += 1;
    mockLaunchInFlightRef.current = false;
    submittedAttemptOpenInFlightRef.current = '';
    setMockModalVisible(false);
    setMockAttemptLoading(false);
    setMockAttemptError('');
    setMockModalMode('live');
    if (clearPendingAction) {
      setMockPendingAction(null);
    }
    if (clearAttempt) {
      setMockAttempt(null);
    }
    setMockSubmittedView('result');
  }

  function retryMockAttemptOpen() {
    if (!mockPendingAction) {
      return;
    }

    if (mockPendingAction.type === 'submitted') {
      openSubmittedMockAttempt(mockPendingAction.view, mockPendingAction.attemptId);
      return;
    }

    if (mockPendingAction.type === 'resume') {
      resumeMockAttempt(mockPendingAction.attemptId);
      return;
    }

    if (mockPendingAction.type === 'start') {
      startMock(mockPendingAction.mockId);
    }
  }

  function closePermissionPrompt() {
    permissionPromptActionRef.current = null;
    setPermissionPrompt(null);
    setPermissionPromptBusy(false);
  }

  function openPermissionPrompt(config, actions = {}) {
    permissionPromptActionRef.current = actions;
    setPermissionPrompt({
      icon: config?.icon || 'shield-checkmark-outline',
      title: config?.title || 'Permission needed',
      body: config?.body || 'Please allow this permission to continue.',
      allowLabel: config?.allowLabel || 'Continue',
      denyLabel: config?.denyLabel || 'Not now',
    });
  }

  async function handlePermissionPromptAllow() {
    const allow = permissionPromptActionRef.current?.onAllow;

    if (typeof allow !== 'function') {
      closePermissionPrompt();
      return;
    }

    try {
      setPermissionPromptBusy(true);
      await allow();
    } finally {
      closePermissionPrompt();
    }
  }

  function handlePermissionPromptDeny() {
    const deny = permissionPromptActionRef.current?.onDeny;

    try {
      deny?.();
    } finally {
      closePermissionPrompt();
    }
  }

  function resolveImagePermissionPrompt(target, source) {
    const isCamera = source === 'camera';
    const subject = target === 'composer' ? 'community post image' : 'community reply image';

    return {
      icon: isCamera ? 'camera-outline' : 'images-outline',
      title: isCamera ? 'Allow camera access' : 'Allow photo access',
      body: isCamera
        ? `Camera access allow karein taaki aap ${subject} capture kar saken.`
        : `Photo access allow karein taaki aap ${subject} select aur upload kar saken.`,
      allowLabel: isCamera ? 'Allow camera' : 'Allow photos',
      denyLabel: 'Not now',
    };
  }

  function applyPickedImageAsset(target, asset) {
    if (!asset) {
      return;
    }

    if (target === 'composer') {
      setCommunityComposer((current) => ({
        ...current,
        image: asset,
        imagePreview: asset.uri,
        removeImage: false,
      }));
      return;
    }

    setCommunityReplyDraft((current) => ({
      ...current,
      image: asset,
      imagePreview: asset.uri,
      removeImage: false,
    }));
  }

  function resolveImagePickerOptions(target, source) {
    return {
      mediaTypes: ['images'],
      quality: 0.8,
      allowsEditing: false,
    };
  }

  async function openImagePickerForTarget(target, source) {
    const pickerOptions = resolveImagePickerOptions(target, source);
    const result = source === 'camera'
      ? await ImagePicker.launchCameraAsync(pickerOptions)
      : await ImagePicker.launchImageLibraryAsync(pickerOptions);

    if (result.canceled || !result.assets?.[0]) {
      return false;
    }

    applyPickedImageAsset(target, result.assets[0]);
    return true;
  }

  async function requestImagePermissionAndOpen(target, source) {
    if (Platform.OS === 'web') {
      return openImagePickerForTarget(target, source);
    }

    const isCamera = source === 'camera';
    const usesSystemPhotoPicker = !isCamera && usesAndroidSystemPhotoPicker();
    const getPermission = isCamera
      ? ImagePicker.getCameraPermissionsAsync
      : ImagePicker.getMediaLibraryPermissionsAsync;
    const requestPermission = isCamera
      ? ImagePicker.requestCameraPermissionsAsync
      : ImagePicker.requestMediaLibraryPermissionsAsync;

    const currentPermission = usesSystemPhotoPicker ? { granted: true, canAskAgain: false } : await getPermission();
    let granted = Boolean(currentPermission?.granted);
    let finalPermission = currentPermission;

    if (!granted && currentPermission?.canAskAgain !== false) {
      const requestedPermission = await requestPermission();
      finalPermission = requestedPermission;
      granted = Boolean(requestedPermission?.granted);
    }

    await persistAppPermissionsState({
      [isCamera ? 'camera' : 'gallery']: granted ? 'granted' : resolveMediaPermissionStatus(finalPermission),
    });

    if (!granted) {
      setMessage(isCamera ? 'Camera access was denied.' : 'Photo access was denied.');
      return false;
    }

    return openImagePickerForTarget(target, source);
  }

  function openImageSourcePicker(target) {
    Alert.alert('Add photo', 'Choose how you want to add your image.', [
      {
        text: 'Take photo',
        onPress: () => openPermissionPrompt(
          resolveImagePermissionPrompt(target, 'camera'),
          { onAllow: () => requestImagePermissionAndOpen(target, 'camera') },
        ),
      },
      {
        text: 'Choose from gallery',
        onPress: () => openPermissionPrompt(
          resolveImagePermissionPrompt(target, 'gallery'),
          { onAllow: () => requestImagePermissionAndOpen(target, 'gallery') },
        ),
      },
      { text: 'Cancel', style: 'cancel' },
    ]);
  }

  async function ensureOneSignalReady(config = bootstrap?.platform?.onesignal) {
    if (Platform.OS === 'web' || !supportsNativePushPermissions()) {
      return { supported: false, reason: 'unsupported' };
    }

    if (!config?.enabled || !`${config?.app_id || ''}`.trim()) {
      return { supported: false, reason: 'unavailable' };
    }

    const oneSignal = getOneSignalClient();

    if (!oneSignal) {
      return { supported: false, reason: 'unsupported' };
    }

    const appId = `${config.app_id || ''}`.trim();

    if (!oneSignalStateRef.current.initialized || oneSignalStateRef.current.appId !== appId) {
      if (oneSignalStateRef.current.permissionListener) {
        oneSignal.Notifications.removeEventListener('permissionChange', oneSignalStateRef.current.permissionListener);
      }

      if (oneSignalStateRef.current.clickListener) {
        oneSignal.Notifications.removeEventListener('click', oneSignalStateRef.current.clickListener);
      }

      oneSignal.setConsentRequired(true);
      oneSignal.initialize(appId);

      const permissionListener = (granted) => {
        applyNotificationPermissionStatus(granted ? 'granted' : 'denied').catch(() => {
          setNotificationPermissionStatus(granted ? 'granted' : 'denied');
        });
      };
      const clickListener = (event) => {
        const notification = event?.notification;
        const launchUrl = `${notification?.launchURL || notification?.additionalData?.action_url || notification?.additionalData?.url || ''}`.trim();
        if (!launchUrl) {
          return;
        }
        dispatchNotificationAction(launchUrl, notification?.body || '');
      };

      oneSignal.Notifications.addEventListener('permissionChange', permissionListener);
      oneSignal.Notifications.addEventListener('click', clickListener);

      oneSignalStateRef.current = {
        appId,
        initialized: true,
        permissionListener,
        clickListener,
      };
    }

    return { supported: true, client: oneSignal };
  }

  function enableNativeNotificationDelivery(oneSignal, externalId) {
    if (!oneSignal) {
      return;
    }

    oneSignal.setConsentGiven(true);
    if (externalId) {
      oneSignal.login(externalId);
    }
    oneSignal.User.pushSubscription.optIn();
  }

  function disableNativeNotificationDelivery(oneSignal) {
    if (!oneSignal) {
      return;
    }

    oneSignal.User.pushSubscription.optOut();
    oneSignal.logout();
    oneSignal.setConsentGiven(false);
  }

  async function applyNotificationPermissionStatus(status, options = {}) {
    const normalizedStatus = `${status || 'idle'}`.trim().toLowerCase() || 'idle';

    setNotificationPermissionStatus(normalizedStatus);

    if (options.persist === false) {
      return normalizedStatus;
    }

    await persistAppPermissionsState(
      { notification: normalizedStatus },
      { skipStorage: options.skipStorage === true },
    );

    return normalizedStatus;
  }

  async function syncNotificationPermissionState(options = {}) {
    const {
      applyUserSubscription = true,
      persist = false,
      skipStorage = false,
    } = options;

    if (Platform.OS === 'web') {
      await applyNotificationPermissionStatus('granted', { persist, skipStorage });
      return { supported: true, status: 'granted', granted: true, canAskAgain: true };
    }

    const prepared = await ensureOneSignalReady();

    if (!prepared.supported) {
      const fallbackStatus = prepared.reason === 'unavailable' ? 'unavailable' : 'unsupported';
      await applyNotificationPermissionStatus(fallbackStatus, { persist, skipStorage });
      return { supported: false, status: fallbackStatus, granted: false, canAskAgain: false };
    }

    const granted = await prepared.client.Notifications.getPermissionAsync();
    const canAskAgain = await prepared.client.Notifications.canRequestPermission();
    const status = resolveNotificationPermissionStatus(granted, canAskAgain);

    if (applyUserSubscription) {
      if (granted) {
        enableNativeNotificationDelivery(prepared.client, `${bootstrap?.user?.id || ''}`.trim());
      } else {
        disableNativeNotificationDelivery(prepared.client);
      }
    }

    await applyNotificationPermissionStatus(status, { persist, skipStorage });

    return {
      supported: true,
      status,
      granted,
      canAskAgain,
      client: prepared.client,
    };
  }

  async function requestNotificationPermission(options = {}) {
    const {
      managedByPermissionPrompt = true,
      showFailureMessage = true,
    } = options;

    if (managedByPermissionPrompt) {
      setPermissionPromptBusy(true);
    }

    try {
      const prepared = await ensureOneSignalReady();

      if (!prepared.supported) {
        await applyNotificationPermissionStatus(
          prepared.reason === 'unavailable' ? 'unavailable' : 'unsupported',
          { persist: true },
        );
        if (showFailureMessage) {
          setMessage('Notifications are not available on this device right now.');
        }
        return false;
      }

      const currentState = await syncNotificationPermissionState({
        applyUserSubscription: true,
        persist: true,
      });

      if (currentState.granted) {
        return true;
      }

      if (currentState.canAskAgain === false) {
        if (showFailureMessage) {
          setMessage('Notifications are blocked in system settings. Tap Open Settings to enable them.');
        }
        return false;
      }

      enableNativeNotificationDelivery(prepared.client, `${bootstrap?.user?.id || ''}`.trim());

      const granted = await prepared.client.Notifications.requestPermission(false);

      if (!granted) {
        disableNativeNotificationDelivery(prepared.client);
      }

      const nextState = await syncNotificationPermissionState({
        applyUserSubscription: granted,
        persist: true,
      });

      if (!nextState.granted && showFailureMessage) {
        setMessage(
          nextState.canAskAgain === false
            ? 'Notifications are blocked in system settings. Tap Open Settings to enable them.'
            : 'Notifications were not enabled.',
        );
      }

      return Boolean(nextState.granted);
    } catch (error) {
      if (showFailureMessage) {
        setMessage(error.message || 'Notifications could not be enabled.');
      }
      await applyNotificationPermissionStatus('denied', { persist: true });
      return false;
    } finally {
      if (managedByPermissionPrompt) {
        setPermissionPromptBusy(false);
      }
    }
  }

  async function persistAppPermissionsState(patch = {}, options = {}) {
    const userId = `${bootstrap?.user?.id || ''}`.trim();
    const nextState = normalizeStoredAppPermissionsState({
      ...appPermissionsStateRef.current,
      ...patch,
      updatedAt: new Date().toISOString(),
    });

    appPermissionsStateRef.current = nextState;
    setAppPermissionsState(nextState);

    if (userId && !options.skipStorage) {
      await saveStoredAppPermissionsState(userId, nextState);
    }

    return nextState;
  }

  async function syncCameraPermissionStatus() {
    if (Platform.OS === 'web' || typeof ImagePicker?.getCameraPermissionsAsync !== 'function') {
      return Platform.OS === 'web' ? 'granted' : 'unsupported';
    }

    try {
      return resolveMediaPermissionStatus(await ImagePicker.getCameraPermissionsAsync());
    } catch {
      return 'unsupported';
    }
  }

  async function syncGalleryPermissionStatus() {
    if (usesAndroidSystemPhotoPicker()) {
      return 'granted';
    }

    if (Platform.OS === 'web' || typeof ImagePicker?.getMediaLibraryPermissionsAsync !== 'function') {
      return Platform.OS === 'web' ? 'granted' : 'unsupported';
    }

    try {
      return resolveMediaPermissionStatus(await ImagePicker.getMediaLibraryPermissionsAsync());
    } catch {
      return 'unsupported';
    }
  }

  async function syncAppPermissionStatuses(options = {}) {
    const notification = await syncNotificationPermissionState({
      applyUserSubscription: options.applyUserSubscription !== false,
    }).catch(() => ({ status: 'denied' }));
    const camera = await syncCameraPermissionStatus();
    const gallery = await syncGalleryPermissionStatus();

    return persistAppPermissionsState({
      ...(typeof options.promptShown === 'boolean' ? { promptShown: options.promptShown } : {}),
      notification: notification.status || 'idle',
      camera,
      gallery,
    }, { skipStorage: options.skipStorage === true });
  }

  async function requestCameraPermissionForApp() {
    if (Platform.OS === 'web' || typeof ImagePicker?.requestCameraPermissionsAsync !== 'function') {
      const status = Platform.OS === 'web' ? 'granted' : 'unsupported';
      await persistAppPermissionsState({ camera: status });
      return status;
    }

    try {
      const permission = await ImagePicker.getCameraPermissionsAsync();
      const granted = permission?.granted
        ? permission
        : (permission?.canAskAgain === false ? permission : await ImagePicker.requestCameraPermissionsAsync());
      const status = resolveMediaPermissionStatus(granted);
      await persistAppPermissionsState({ camera: status });
      return status;
    } catch {
      await persistAppPermissionsState({ camera: 'unsupported' });
      return 'unsupported';
    }
  }

  async function requestGalleryPermissionForApp() {
    if (usesAndroidSystemPhotoPicker()) {
      await persistAppPermissionsState({ gallery: 'granted' });
      return 'granted';
    }

    if (Platform.OS === 'web' || typeof ImagePicker?.requestMediaLibraryPermissionsAsync !== 'function') {
      const status = Platform.OS === 'web' ? 'granted' : 'unsupported';
      await persistAppPermissionsState({ gallery: status });
      return status;
    }

    try {
      const permission = await ImagePicker.getMediaLibraryPermissionsAsync();
      const granted = permission?.granted
        ? permission
        : (permission?.canAskAgain === false ? permission : await ImagePicker.requestMediaLibraryPermissionsAsync());
      const status = resolveMediaPermissionStatus(granted);
      await persistAppPermissionsState({ gallery: status });
      return status;
    } catch {
      await persistAppPermissionsState({ gallery: 'unsupported' });
      return 'unsupported';
    }
  }

  async function openDeviceSettings() {
    try {
      await Linking.openSettings();
    } catch (error) {
      setMessage(error?.message || 'System settings could not be opened.');
    }
  }

  async function handleAppPermissionsAllow() {
    setAppPermissionsBusy(true);

    try {
      await persistAppPermissionsState({ promptShown: true });
      await requestNotificationPermission({
        managedByPermissionPrompt: false,
        showFailureMessage: false,
      });
      await requestCameraPermissionForApp();
      await requestGalleryPermissionForApp();
      await syncAppPermissionStatuses({ promptShown: true });
    } finally {
      setAppPermissionsBusy(false);
      setAppPermissionsModalVisible(false);
    }
  }

  async function handleAppPermissionsNotNow() {
    await persistAppPermissionsState({ promptShown: true });
    setAppPermissionsModalVisible(false);
  }

  async function openAppPermissionsManager(options = {}) {
    const userId = `${bootstrap?.user?.id || ''}`.trim();

    if (!userId) {
      setMessage('Permissions will be available after login.');
      return;
    }

    const storedState = await loadStoredAppPermissionsState(userId);
    appPermissionsStateRef.current = storedState;
    setAppPermissionsState(storedState);
    await syncAppPermissionStatuses({
      promptShown: storedState.promptShown,
      skipStorage: false,
      applyUserSubscription: true,
    });
    if (options.forcePromptShown === true) {
      await persistAppPermissionsState({ promptShown: true });
    }
    setAppPermissionsModalVisible(true);
  }

  useEffect(() => {
    setNotificationFeed(normalizeNotificationFeed(bootstrap?.notifications || []));
    setNotificationUnreadCount(Number(bootstrap?.notifications_meta?.unread_count || countUnreadNotifications(bootstrap?.notifications || [])));
  }, [bootstrap?.notifications, bootstrap?.notifications_meta?.unread_count]);

  const applyNotificationSnapshot = (payload = {}) => {
    const notifications = normalizeNotificationFeed(payload?.notifications || []);
    setNotificationFeed(notifications);
    setNotificationUnreadCount(Number(payload?.meta?.unread_count ?? countUnreadNotifications(notifications)));
  };

  async function loadNotificationsFeed(authToken = tokenRef.current || token) {
    const data = await fetchJson('/api/student/notifications', {}, authToken);
    applyNotificationSnapshot(data || {});
    return data;
  }

  async function markAllNotificationsAsRead(authToken = tokenRef.current || token) {
    const data = await fetchJson('/api/student/notifications/read-all', {
      method: 'POST',
    }, authToken);

    setNotificationFeed((current) => current.map((item) => ({ ...item, is_read: true })));
    setNotificationUnreadCount(0);
    return data;
  }

  async function deleteNotificationItem(notificationId, authToken = tokenRef.current || token) {
    return fetchJson(`/api/student/notifications/${notificationId}`, {
      method: 'DELETE',
    }, authToken);
  }

  async function clearNotificationFeed(authToken = tokenRef.current || token) {
    return fetchJson('/api/student/notifications', {
      method: 'DELETE',
    }, authToken);
  }

  const communityWriteLocked = `${bootstrap?.user?.plan_type || ''}`.trim().toLowerCase() !== 'premium';

  async function openCommunityPlanManager(notice = 'Manage your plan status and support details from the app.') {
    openUpgrade(notice);
  }

  function requestCommunityWriteAccess() {
    const notice = 'Manage your Plan to use this feature.';
    Alert.alert('Manage Plan', notice, [
      { text: 'Not now', style: 'cancel' },
      {
        text: 'Manage Plan',
        onPress: () => {
          openCommunityPlanManager(notice).catch(() => {});
        },
      },
    ]);
  }

  async function uploadFormDataJson(path, formData, authToken = token, options = {}) {
    const { onUploadProgress } = options;

    return new Promise((resolve, reject) => {
      const xhr = new XMLHttpRequest();
      xhr.open('POST', buildApiUrl(path));
      xhr.setRequestHeader('Accept', 'application/json');
      xhr.setRequestHeader('X-Client-Platform', 'app');
      if (authToken) {
        xhr.setRequestHeader('Authorization', `Bearer ${authToken}`);
      }

      if (xhr.upload && typeof onUploadProgress === 'function') {
        xhr.upload.onprogress = (event) => {
          if (event.lengthComputable) {
            onUploadProgress({
              loaded: event.loaded,
              total: event.total,
            });
          }
        };
      }

      xhr.onerror = () => {
        reject(new Error('Network request failed'));
      };

      xhr.onload = () => {
        let data = {};
        const responseText = `${xhr.responseText || ''}`.trim();

        try {
          data = responseText ? JSON.parse(responseText) : {};
        } catch {
          data = {};
        }

        if (xhr.status >= 200 && xhr.status < 300) {
          resolve(data);
          return;
        }

        reject(toHttpError({
          status: xhr.status,
          responseText,
        }, data, 'Request failed'));
      };

      xhr.send(formData);
    });
  }

  async function login() {
    const normalizedIdentifier = `${form.email || ''}`.trim();
    const password = `${form.password || ''}`;

    if (!normalizedIdentifier) {
      setLoginAlert(buildLoginAlert('Please enter your email or 10-digit mobile number.'));
      return;
    }

    if (looksLikePhoneLogin(normalizedIdentifier)) {
      if (normalizePhoneLogin(normalizedIdentifier).length !== 10) {
        setLoginAlert(buildLoginAlert('Please enter a valid 10-digit mobile number.'));
        return;
      }
    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(normalizedIdentifier)) {
      setLoginAlert(buildLoginAlert('Please enter a valid email address or 10-digit mobile number.'));
      return;
    }

    if (!password) {
      setLoginAlert(buildLoginAlert('Please enter your password.'));
      return;
    }

    setBusy(true);
    let loginToken = '';
    try {
      const data = await fetchJson('/api/mobile/login', {
        method: 'POST',
        body: JSON.stringify({
          ...form,
          email: looksLikePhoneLogin(normalizedIdentifier)
            ? normalizePhoneLogin(normalizedIdentifier)
            : normalizedIdentifier,
          password,
        }),
      }, '');
      loginToken = `${data?.token || ''}`.trim();
      setNotificationPermissionStatus(Platform.OS === 'web' ? 'granted' : 'idle');
      setToken(loginToken);
      setLoginAlert(null);
      setMessage('');
    } catch (error) {
      setLoginAlert(getFriendlyLoginError(error));
      setBusy(false);
      return;
    }

    try {
      await refreshBootstrap(loginToken || tokenRef.current || token, { force: true });
    } catch {
      // Keep the authenticated token alive so the bootstrap error state can show retry/logout actions.
    } finally {
      setBusy(false);
    }
  }

  async function startRegistration() {
    if (!registerForm.accepted_legal) {
      setMessage('Please accept the Terms & Conditions and Privacy Policy to continue.');
      return;
    }

    setBusy(true);
    try {
      const payload = {
        ...registerForm,
        verification_token: registrationVerification?.verification_token || undefined,
      };
      const data = await fetchJson('/api/mobile/register', {
        method: 'POST',
        body: JSON.stringify(payload),
      }, '');
      setRegisterForm((current) => ({
        ...current,
        name: data.verification?.registration?.name || current.name,
        selected_exam_id: String(data.verification?.registration?.selected_exam_id || current.selected_exam_id || ''),
        country_code: data.verification?.registration?.country_code || current.country_code || '+91',
        phone: data.verification?.registration?.phone || current.phone,
        email: data.verification?.registration?.email || current.email,
        referral_code: data.verification?.registration?.referral_code || current.referral_code || '',
        accepted_legal: true,
      }));
      setRegistrationVerification(data.verification);
      setVerificationForm({ otp: '' });
      setAuthMode('verify');
      setMessage(`OTP sent to your ${data.verification.channel === 'whatsapp' ? 'WhatsApp number' : 'email'}: ${data.verification.destination}`);
    } catch (error) {
      setMessage(error.message);
    } finally {
      setBusy(false);
    }
  }

  async function verifyRegistrationOtp() {
    if (!registrationVerification?.verification_token) {
      setMessage('Registration session not found. Please start again.');
      return;
    }

    setBusy(true);
    try {
      const data = await fetchJson('/api/mobile/register/verify', {
        method: 'POST',
        body: JSON.stringify({
          verification_token: registrationVerification.verification_token,
          otp: verificationForm.otp,
        }),
      }, '');
      setNotificationPermissionStatus(Platform.OS === 'web' ? 'granted' : 'idle');
      setToken(data.token);
      setRegistrationVerification(null);
      setMessage('');
      await refreshBootstrap(data.token);
    } catch (error) {
      setMessage(error.message);
    } finally {
      setBusy(false);
    }
  }

  async function resendRegistrationOtp() {
    if (!registrationVerification?.verification_token) {
      setMessage('Registration session not found. Please start again.');
      return;
    }

    setBusy(true);
    try {
      const data = await fetchJson('/api/mobile/register/resend', {
        method: 'POST',
        body: JSON.stringify({
          verification_token: registrationVerification.verification_token,
        }),
      }, '');
      setRegistrationVerification(data.verification);
      setRegisterForm((current) => ({
        ...current,
        name: data.verification?.registration?.name || current.name,
        selected_exam_id: String(data.verification?.registration?.selected_exam_id || current.selected_exam_id || ''),
        country_code: data.verification?.registration?.country_code || current.country_code || '+91',
        phone: data.verification?.registration?.phone || current.phone,
        email: data.verification?.registration?.email || current.email,
        referral_code: data.verification?.registration?.referral_code || current.referral_code || '',
      }));
      setMessage(`OTP resent to your ${data.verification.channel === 'whatsapp' ? 'WhatsApp number' : 'email'}: ${data.verification.destination}`);
    } catch (error) {
      setMessage(error.message);
    } finally {
      setBusy(false);
    }
  }

  useEffect(() => {
    if (authMode !== 'verify' || !registrationVerification?.resend_available_in_seconds) {
      return undefined;
    }

    const interval = setInterval(() => {
      setRegistrationVerification((current) => {
        if (!current) return current;
        const next = Math.max(0, Number(current.resend_available_in_seconds || 0) - 1);
        if (next === Number(current.resend_available_in_seconds || 0)) return current;
        return {
          ...current,
          resend_available_in_seconds: next,
        };
      });
    }, 1000);

    return () => clearInterval(interval);
  }, [authMode, registrationVerification?.verification_token]);

  useEffect(() => {
    if (authMode !== 'forgot-verify' || !passwordResetVerification?.resend_available_in_seconds) {
      return undefined;
    }

    const interval = setInterval(() => {
      setPasswordResetVerification((current) => {
        if (!current) return current;
        const next = Math.max(0, Number(current.resend_available_in_seconds || 0) - 1);
        if (next === Number(current.resend_available_in_seconds || 0)) return current;
        return {
          ...current,
          resend_available_in_seconds: next,
        };
      });
    }, 1000);

    return () => clearInterval(interval);
  }, [authMode, passwordResetVerification?.verification_token]);

  function switchToRegisterMode(verification = registrationVerification) {
    if (verification?.registration) {
      setRegisterForm((current) => ({
        ...current,
        name: verification.registration.name || current.name,
        selected_exam_id: String(verification.registration.selected_exam_id || current.selected_exam_id || ''),
        country_code: verification.registration.country_code || current.country_code || '+91',
        phone: verification.registration.phone || current.phone,
        email: verification.registration.email || current.email,
        referral_code: verification.registration.referral_code || current.referral_code || '',
        accepted_legal: true,
      }));
    }

    setAuthMode('register');
    setRegisterExamPickerVisible(false);
    setVerificationForm({ otp: '' });
    setMessage('');
  }

  function openRegisterFromLanding() {
    setAuthLandingPage(0);
    setRegistrationVerification(null);
    setVerificationForm({ otp: '' });
    setLoginAlert(null);
    setAuthMode('register');
    setRegisterExamPickerVisible(false);
    setMessage('');
  }

  function openLoginFromLanding() {
    setAuthLandingPage(0);
    setRegistrationVerification(null);
    setVerificationForm({ otp: '' });
    setLoginAlert(null);
    setAuthMode('login');
    setRegisterExamPickerVisible(false);
    setMessage('');
  }

  function returnToAuthEntry() {
    setAuthLandingPage(0);
    setRegistrationVerification(null);
    setPasswordResetVerification(null);
    setVerificationForm({ otp: '' });
    setPasswordResetForm({
      email: '',
      otp: '',
      password: '',
      password_confirmation: '',
    });
    setRegisterExamPickerVisible(false);
    setLoginAlert(null);
    setAuthMode(supportsAndroidAuthLanding ? 'landing' : 'login');
    setMessage('');
  }

  function openForgotPassword() {
    const currentIdentifier = `${form.email || ''}`.trim();

    setLoginAlert(null);
    setRegistrationVerification(null);
    setPasswordResetVerification(null);
    setVerificationForm({ otp: '' });
    setPasswordResetForm({
      email: currentIdentifier.includes('@') ? currentIdentifier : '',
      otp: '',
      password: '',
      password_confirmation: '',
    });
    setAuthMode('forgot-request');
    setMessage('');
  }

  async function requestPasswordResetOtp() {
    const normalizedIdentifier = `${passwordResetForm.email || ''}`.trim();

    if (!normalizedIdentifier) {
      setLoginAlert(buildLoginAlert('Please enter your registered email or mobile number.'));
      return;
    }

    setBusy(true);
    try {
      const data = await fetchJson('/api/mobile/password/forgot', {
        method: 'POST',
        body: JSON.stringify({ identifier: normalizedIdentifier }),
      }, '');
      setPasswordResetVerification(data.verification);
      setPasswordResetForm((current) => ({
        ...current,
        email: normalizedIdentifier,
        otp: '',
        password: '',
        password_confirmation: '',
      }));
      setAuthMode('forgot-verify');
      setLoginAlert(null);
      setMessage(`OTP sent to ${describePasswordResetChannels(data.verification)}.`);
    } catch (error) {
      if (__DEV__) {
        debugLog('Password reset request error:', error);
      }
      setLoginAlert(buildLoginAlert(error?.message || 'Unable to start password reset right now.'));
    } finally {
      setBusy(false);
    }
  }

  async function resendPasswordResetOtp() {
    if (!passwordResetVerification?.verification_token) {
      setLoginAlert(buildLoginAlert('Password reset session not found. Please start again.'));
      return;
    }

    setBusy(true);
    try {
      const data = await fetchJson('/api/mobile/password/resend', {
        method: 'POST',
        body: JSON.stringify({
          verification_token: passwordResetVerification.verification_token,
        }),
      }, '');
      setPasswordResetVerification(data.verification);
      setLoginAlert(null);
      setMessage(`OTP sent again to ${describePasswordResetChannels(data.verification)}.`);
    } catch (error) {
      if (__DEV__) {
        debugLog('Password reset resend error:', error);
      }
      setLoginAlert(buildLoginAlert(error?.message || 'Unable to resend reset OTP right now.'));
    } finally {
      setBusy(false);
    }
  }

  async function verifyPasswordResetOtp() {
    if (!passwordResetVerification?.verification_token) {
      setLoginAlert(buildLoginAlert('Password reset session not found. Please start again.'));
      return;
    }

    if (!`${passwordResetForm.otp || ''}`.trim()) {
      setLoginAlert(buildLoginAlert('Please enter the 6-digit OTP.'));
      return;
    }

    setBusy(true);
    try {
      const data = await fetchJson('/api/mobile/password/verify', {
        method: 'POST',
        body: JSON.stringify({
          verification_token: passwordResetVerification.verification_token,
          otp: `${passwordResetForm.otp || ''}`.trim(),
        }),
      }, '');
      setPasswordResetVerification(data.verification);
      setLoginAlert(null);
      setAuthMode('forgot-change');
      setMessage('OTP verified. Please choose your new password.');
    } catch (error) {
      if (__DEV__) {
        debugLog('Password reset OTP verify error:', error);
      }
      setLoginAlert(buildLoginAlert(error?.message || 'Unable to verify OTP right now.'));
    } finally {
      setBusy(false);
    }
  }

  async function resetPasswordWithOtp() {
    if (!passwordResetVerification?.verification_token) {
      setLoginAlert(buildLoginAlert('Password reset session not found. Please start again.'));
      return;
    }

    if (!`${passwordResetForm.password || ''}`) {
      setLoginAlert(buildLoginAlert('Please enter your new password.'));
      return;
    }

    if (`${passwordResetForm.password || ''}` !== `${passwordResetForm.password_confirmation || ''}`) {
      setLoginAlert(buildLoginAlert('Passwords do not match. Please re-enter them.'));
      return;
    }

    setBusy(true);
    try {
      await fetchJson('/api/mobile/password/reset', {
        method: 'POST',
        body: JSON.stringify({
          verification_token: passwordResetVerification.verification_token,
          password: passwordResetForm.password,
          password_confirmation: passwordResetForm.password_confirmation,
        }),
      }, '');
      setForm((current) => ({
        ...current,
        email: passwordResetForm.email,
        password: '',
      }));
      setPasswordResetVerification(null);
      setPasswordResetForm({
        email: passwordResetForm.email,
        otp: '',
        password: '',
        password_confirmation: '',
      });
      setLoginAlert(null);
      setAuthMode('login');
      setMessage('Password updated successfully. You can log in now.');
    } catch (error) {
      if (__DEV__) {
        debugLog('Password reset confirm error:', error);
      }
      setLoginAlert(buildLoginAlert(error?.message || 'Unable to reset password right now.'));
    } finally {
      setBusy(false);
    }
  }

  async function startPractice(payload) {
    if (!payload || practiceOpenInFlightRef.current) {
      return;
    }

    practiceOpenInFlightRef.current = true;
    const requestId = practiceOpenRequestRef.current + 1;
    practiceOpenRequestRef.current = requestId;
    setPracticePendingPayload(payload);
    setPracticeSessionVisible(true);
    setPracticeSessionLoading(true);
    setPracticeSessionError('');
    setPracticeSession(null);

    try {
      const data = await fetchJson('/api/practice-sessions', {
        method: 'POST',
        body: JSON.stringify(payload),
      });
      if (requestId !== practiceOpenRequestRef.current) {
        return;
      }
      setPracticeSession(data);
      setPracticeSessionLoading(false);
    } catch (error) {
      if (requestId !== practiceOpenRequestRef.current) {
        return;
      }
      setPracticeSession(null);
      setPracticeSessionLoading(false);
      setPracticeSessionError(error?.message || 'Practice session could not be started.');
    } finally {
      if (requestId === practiceOpenRequestRef.current) {
        practiceOpenInFlightRef.current = false;
      }
    }
  }

  async function answerPractice(sessionQuestionId, extra = {}) {
    const previousSession = practiceSessionRef.current;
    const sessionId = previousSession?.id;
    if (!sessionId) return;
    setBusy(true);
    const payload = { session_question_id: sessionQuestionId, time_spent_seconds: 35, ...extra };
    setPracticeSession((current) => current?.id === sessionId ? applyOptimisticPracticeAnswer(current, sessionQuestionId, payload) : current);
    try {
      const data = await fetchJson(`/api/practice-sessions/${sessionId}/answer`, {
        method: 'POST',
        body: JSON.stringify(payload),
      });
      setPracticeSession((current) => current?.id === sessionId ? mergePracticeSessionSnapshot(data, current) : data);
    } catch (error) {
      setPracticeSession((current) => current?.id === sessionId ? previousSession : current);
      setMessage(error.message);
    } finally {
      setBusy(false);
    }
  }

  async function finishPractice() {
    if (!practiceSession || busy) return;
    setBusy(true);
    try {
      const data = await fetchJson(`/api/practice-sessions/${practiceSession.id}/complete`, { method: 'POST' });
      const impact = data?.meta?.practice_impact || null;
      const nextActionLabel = `${impact?.next_action?.label || ''}`.trim();
      closePracticeSessionShell();
      await refreshBootstrap();
      if (impact?.summary_text) {
        setMessage(impact.summary_text);
        Alert.alert(
          'Practice Complete',
          nextActionLabel
            ? `${impact.summary_text}\n\nNext: ${nextActionLabel}`
            : impact.summary_text,
        );
      }
    } catch (error) {
      setMessage(error.message);
    } finally {
      setBusy(false);
    }
  }

  async function startMock(mockId) {
    if (!mockId || mockLaunchInFlightRef.current) {
      return;
    }

    mockLaunchInFlightRef.current = true;
    const requestId = mockShellRequestRef.current + 1;
    mockShellRequestRef.current = requestId;
    setMockModalMode('live');
    setMockPendingAction({ type: 'start', mockId });
    setMockSubmittedView('result');
    setMockModalVisible(true);
    setMockAttemptLoading(true);
    setMockAttemptError('');
    setMockAttempt(null);

    try {
      const data = await fetchJson(`/api/mock-tests/${mockId}/start`, { method: 'POST' });
      if (requestId !== mockShellRequestRef.current) {
        return;
      }
      setMockAttempt(data);
      setMockAttemptLoading(false);
    } catch (error) {
      if (requestId !== mockShellRequestRef.current) {
        return;
      }
      setMockAttempt(null);
      setMockAttemptLoading(false);
      setMockAttemptError(error?.message || 'Mock could not be started.');
    } finally {
      if (requestId === mockShellRequestRef.current) {
        mockLaunchInFlightRef.current = false;
      }
    }
  }

  async function generateAiMock() {
    setBusy(true);
    try {
      const data = await fetchJson('/api/student/ai-mocks/generate', { method: 'POST' });
      await refreshBootstrap(tokenRef.current || token, { force: true });
      setMessage(data?.message || 'AI mock generated successfully.');
    } catch (error) {
      setMessage(error.message || 'AI mock could not be generated right now.');
    } finally {
      setBusy(false);
    }
  }

  async function resumeMockAttempt(attemptId) {
    if (!attemptId || mockLaunchInFlightRef.current) {
      return;
    }

    mockLaunchInFlightRef.current = true;
    const requestId = mockShellRequestRef.current + 1;
    mockShellRequestRef.current = requestId;
    setMockModalMode('live');
    setMockPendingAction({ type: 'resume', attemptId });
    setMockSubmittedView('result');
    setMockModalVisible(true);
    setMockAttemptLoading(true);
    setMockAttemptError('');
    setMockAttempt(null);

    try {
      const data = await fetchJson(`/api/mock-attempts/${attemptId}/resume`, { method: 'POST' });
      if (requestId !== mockShellRequestRef.current) {
        return;
      }
      setMockAttempt(data);
      setMockAttemptLoading(false);
    } catch (error) {
      if (requestId !== mockShellRequestRef.current) {
        return;
      }
      setMockAttempt(null);
      setMockAttemptLoading(false);
      setMockAttemptError(error?.message || 'Mock could not be resumed.');
    } finally {
      if (requestId === mockShellRequestRef.current) {
        mockLaunchInFlightRef.current = false;
      }
    }
  }

  async function pauseMockAttempt(attemptId) {
    setBusy(true);
    try {
      await fetchJson(`/api/mock-attempts/${attemptId}/pause`, { method: 'POST' });
      closeMockAttemptShell();
      await refreshBootstrap();
      setMessage('Mock paused. You can resume it from the mock page.');
    } catch (error) {
      setMessage(error.message);
    } finally {
      setBusy(false);
    }
  }

  async function registerMockViolation(attemptId) {
    try {
      const data = await fetchJson(`/api/mock-attempts/${attemptId}/violation`, { method: 'POST' });
      setMockAttempt(data);
      return data;
    } catch (error) {
      setMessage(error.message);
      throw error;
    }
  }

  function queueMockSave(runner) {
    mockSaveQueueRef.current = mockSaveQueueRef.current
      .catch(() => null)
      .then(runner);

    return mockSaveQueueRef.current;
  }

  async function answerMock(answerId, extra = {}) {
    const attemptId = mockAttemptRef.current?.id;
    const previousAttempt = mockAttemptRef.current;
    if (!attemptId) return previousAttempt;

    const payload = { answer_id: answerId, time_spent_seconds: 42, ...extra };
    setMockAttempt((current) => current?.id === attemptId ? applyOptimisticMockAnswer(current, answerId, payload) : current);

    return queueMockSave(async () => {
      try {
        const data = await fetchJson(`/api/mock-attempts/${attemptId}/answer`, {
          method: 'POST',
          body: JSON.stringify(payload),
        });
        setMockAttempt((current) => current?.id === attemptId ? mergeMockAttemptSnapshot(data, current) : current);
        if (data?.status === 'submitted') {
          refreshBootstrap().catch(() => null);
        }
        return data;
      } catch (error) {
        setMessage(getApiErrorMessage(error, 'Mock answer could not be saved. Resyncing the test.'));

        if (isMockSessionRecoveryError(error)) {
          await clearAuthenticatedLocalState({
            nextMessage: getApiErrorMessage(error, 'Your session changed before this answer could be saved. Please log in again.'),
          });
          return previousAttempt;
        }

        try {
          const restored = await fetchJson(`/api/mock-attempts/${attemptId}`);
          setMockAttempt((current) => current?.id === attemptId ? restored : current);
          return restored;
        } catch (restoreError) {
          if (isMockSessionRecoveryError(restoreError)) {
            await clearAuthenticatedLocalState({
              nextMessage: getApiErrorMessage(restoreError, 'Your session changed before this answer could be saved. Please log in again.'),
            });
            return previousAttempt;
          }

          setMockAttempt((current) => current?.id === attemptId ? previousAttempt : current);
          return previousAttempt;
        }
      }
    });
  }

  async function submitCurrentMock(options = {}) {
    if (!mockAttempt) return;
    setBusy(true);
    try {
      setMockSubmittedView('result');
      const data = await fetchJson(`/api/mock-attempts/${mockAttempt.id}/submit`, {
        method: 'POST',
        body: JSON.stringify(options || {}),
      });
      setMockAttempt(data);
      await refreshBootstrap();
    } catch (error) {
      setMessage(error.message);
    } finally {
      setBusy(false);
    }
  }

  async function openSubmittedMockAttempt(view, attemptId) {
    if (!attemptId) return;
    const nextView = view === 'explanation' ? 'explanation' : 'result';
    const duplicateKey = `${attemptId}:${nextView}`;

    if (submittedAttemptOpenInFlightRef.current === duplicateKey) {
      return;
    }

    submittedAttemptOpenInFlightRef.current = duplicateKey;
    const requestId = mockShellRequestRef.current + 1;
    mockShellRequestRef.current = requestId;
    setMockModalMode('submitted');
    setMockPendingAction({ type: 'submitted', attemptId, view: nextView });
    setMockSubmittedView(nextView);
    setMockModalVisible(true);
    setMockAttemptLoading(true);
    setMockAttemptError('');
    setMockAttempt(null);

    try {
      const data = await fetchJson(`/api/mock-attempts/${attemptId}`);
      if (requestId !== mockShellRequestRef.current) {
        return;
      }
      setMockAttempt(data);
      setMockAttemptLoading(false);
    } catch (error) {
      if (requestId !== mockShellRequestRef.current) {
        return;
      }
      setMockAttempt(null);
      setMockAttemptLoading(false);
      setMockAttemptError(error?.message || 'Completed mock could not be opened.');
    } finally {
      if (requestId === mockShellRequestRef.current) {
        submittedAttemptOpenInFlightRef.current = '';
      }
    }
  }

  async function saveStudentProfile(payload, options = {}) {
    if (!bootstrap) return;
    setBusy(true);
    try {
      if (payload instanceof FormData && !payload.get('_method')) {
        payload.append('_method', 'PUT');
      }

      const data = payload instanceof FormData
        ? await uploadFormDataJson('/api/student/profile', payload, tokenRef.current || token, {
            onUploadProgress: options.onUploadProgress,
          })
        : await fetchJson('/api/student/profile', {
            method: 'PUT',
            body: JSON.stringify(payload),
          });

      if (data?.status === 'saved') {
        const refreshed = await refreshBootstrap(tokenRef.current || token, { force: true });
        setMessage(data?.message || 'Profile updated successfully.');

        return {
          ...data,
          bootstrap: refreshed,
        };
      }

      setMessage(data?.message || 'OTP sent to your WhatsApp number. Verify it to save phone number changes.');

      return data;
    } catch (error) {
      throw error;
    } finally {
      setBusy(false);
    }
  }

  async function verifyStudentProfileUpdate(payload) {
    setBusy(true);
    try {
      const data = await fetchJson('/api/student/profile/verify', {
        method: 'POST',
        body: JSON.stringify(payload),
      }, tokenRef.current || token);

      const refreshed = await refreshBootstrap(tokenRef.current || token, { force: true });
      setMessage(data?.message || 'Profile updated successfully.');

      return {
        ...data,
        bootstrap: refreshed,
      };
    } catch (error) {
      setMessage(error.message);
      throw error;
    } finally {
      setBusy(false);
    }
  }

  async function resendStudentProfileUpdateOtp(payload) {
    setBusy(true);
    try {
      const data = await fetchJson('/api/student/profile/resend', {
        method: 'POST',
        body: JSON.stringify(payload),
      }, tokenRef.current || token);

      setMessage(data?.message || 'A fresh OTP has been sent to your WhatsApp number.');
      return data;
    } catch (error) {
      setMessage(error.message);
      throw error;
    } finally {
      setBusy(false);
    }
  }

  async function updateStudentPassword(payload) {
    setBusy(true);
    try {
      const data = await fetchJson('/api/student/password', {
        method: 'PUT',
        body: JSON.stringify(payload),
      });
      return data;
    } catch (error) {
      throw error;
    } finally {
      setBusy(false);
    }
  }

  async function clearAuthenticatedLocalState({ nextMessage = '' } = {}) {
    const storageKeys = viniStorageKeysRef.current;
    if (storageKeys) {
      await viniStorageRemoveMany([storageKeys.sessionKey, storageKeys.messagesKey]).catch(() => {});
    }

    await clearStoredAuthToken();
    disableNativeNotificationDelivery(getOneSignalClient());
    appPermissionsHydratedUserRef.current = '';
    appPermissionsStateRef.current = createDefaultAppPermissionsState();
    setAppPermissionsState(createDefaultAppPermissionsState());
    setAppPermissionsModalVisible(false);
    disconnectViniRealtime();
    viniPersistenceReadyRef.current = false;
    setViniMessages([]);
    setViniSessionId(createViniSessionId());
    setNotificationPermissionStatus(Platform.OS === 'web' ? 'granted' : 'idle');
    closePracticeSessionShell();
    closeMockAttemptShell();
    setToken('');
    setBootstrap(null);
    setBootstrapError('');
    setScreen('home');
    setMessage(nextMessage);
  }

  async function logoutStudent() {
    setBusy(true);
    try {
      await fetchJson('/api/mobile/logout', { method: 'POST' });
      await clearAuthenticatedLocalState({ nextMessage: 'Logged out successfully.' });
    } catch (error) {
      setMessage(error.message);
      throw error;
    } finally {
      setBusy(false);
    }
  }

  async function deleteStudentAccount(payload) {
    setBusy(true);
    try {
      const data = await fetchJson('/api/student/profile', {
        method: 'DELETE',
        body: JSON.stringify(payload),
      }, tokenRef.current || token);

      await refreshBootstrap(tokenRef.current || token, { force: true });
      setMessage(data?.message || 'Your account deletion has been scheduled.');
      return data;
    } catch (error) {
      setMessage(error.message);
      throw error;
    } finally {
      setBusy(false);
    }
  }

  async function withdrawStudentAccountDeletion() {
    setBusy(true);
    try {
      const data = await fetchJson('/api/student/profile/delete-request/withdraw', {
        method: 'POST',
      }, tokenRef.current || token);

      await refreshBootstrap(tokenRef.current || token, { force: true });
      setMessage(data?.message || 'Your account deletion request has been withdrawn.');
      return data;
    } catch (error) {
      setMessage(error.message);
      throw error;
    } finally {
      setBusy(false);
    }
  }

  async function sendViniMessage() {
    const text = viniDraft.trim();
    if (!text || viniSending) return;

    const userMessage = {
      id: `user-${Date.now()}`,
      role: 'user',
      text,
    };

    setViniMessages((current) => [...current, userMessage]);
    setViniDraft('');
    setViniSending(true);

    try {
      const data = await sendUnifiedViniMessage(text, tokenRef.current || token);
      if (data?.session_id) {
        setViniSessionId(data.session_id);
      }

      const assistantMessage = toViniAssistantMessage(data);
      const typingRunId = Date.now();
      viniTypingRunRef.current = typingRunId;

      setViniMessages((current) => mergeViniMessages(current, [{
        ...assistantMessage,
        text: '',
      }]));
      setViniSending(false);

      let typedText = '';
      const chunks = splitViniTypingChunks(assistantMessage.text);

      for (const chunk of chunks) {
        if (viniTypingRunRef.current !== typingRunId) {
          return;
        }

        typedText += chunk;

        setViniMessages((current) => current.map((message) => (
          message.id === assistantMessage.id
            ? { ...message, text: typedText }
            : message
        )));

        const nextDelay = chunk.trim().length <= 2 ? 26 : chunk.trim().length <= 6 ? 34 : 42;
        await delay(nextDelay);
      }
    } catch (error) {
      reportMobileRuntimeIssueRef.current({
        severity: 'error',
        category: 'vini_chat_error',
        action: 'send_vini_message',
        error_class: normalizeRuntimeIssueValue(error?.name, 'Error'),
        message: normalizeRuntimeIssueValue(error?.message, 'Vini is unavailable right now. Please try again.'),
        stack_trace: normalizeRuntimeIssueValue(error?.stack),
        context: {
          session_id: viniSessionId || null,
          draft_length: text.length,
          message_count: Array.isArray(viniMessages) ? viniMessages.length : 0,
        },
      });
      setViniMessages((current) => [
        ...current,
        {
          id: `assistant-error-${Date.now()}`,
          role: 'assistant',
          text: error.message || 'Vini is unavailable right now. Please try again.',
          source: 'error',
        },
      ]);
    } finally {
      setViniSending(false);
    }
  }

  function updateCommunityItem(doubtId, mutator) {
    setCommunityItems((current) => current.map((item) => item.id === String(doubtId) ? mutator(item) : item));
  }

  function normalizeImageExtension(extension) {
    const normalized = String(extension || '').trim().toLowerCase().replace(/^\./, '');
    if (normalized === 'jpg' || normalized === 'jpeg') return 'jpg';
    if (normalized === 'png') return 'png';
    if (normalized === 'gif') return 'gif';
    if (normalized === 'webp') return 'webp';
    return 'jpg';
  }

  function normalizeImageMimeType(mimeType, extension) {
    const normalizedMimeType = String(mimeType || '').trim().toLowerCase();
    if (normalizedMimeType === 'image/jpeg' || normalizedMimeType === 'image/jpg' || normalizedMimeType === 'image/pjpeg') {
      return 'image/jpeg';
    }
    if (normalizedMimeType === 'image/png' || normalizedMimeType === 'image/x-png') {
      return 'image/png';
    }
    if (normalizedMimeType === 'image/gif') {
      return 'image/gif';
    }
    if (normalizedMimeType === 'image/webp') {
      return 'image/webp';
    }

    return {
      jpg: 'image/jpeg',
      png: 'image/png',
      gif: 'image/gif',
      webp: 'image/webp',
    }[normalizeImageExtension(extension)] || 'image/jpeg';
  }

  function buildNativeImageUploadPayload(asset, fallbackName) {
    if (!asset?.uri) return null;

    const uri = String(asset.uri);
    const fileNameFromUri = uri.split('?')[0].split('/').pop();
    const rawFileName = asset.fileName || fileNameFromUri || fallbackName;
    const rawExtension = rawFileName.split('.').pop();
    const normalizedExtension = normalizeImageExtension(rawExtension);
    const hasSupportedExtension = /\.(jpe?g|png|gif|webp)$/i.test(rawFileName);
    const fileName = hasSupportedExtension ? rawFileName : `${fallbackName.replace(/\.[^.]+$/, '')}.${normalizedExtension}`;

    return {
      uri,
      name: fileName,
      type: normalizeImageMimeType(asset.mimeType, normalizedExtension),
    };
  }

  function buildCommunityImagePayload(asset, fallbackName) {
    return buildNativeImageUploadPayload(asset, fallbackName);
  }

  async function fetchCommunityFeed({ page = 1, append = false } = {}) {
    const loader = append ? setCommunityLoadingMore : setCommunityLoading;
    loader(true);
    setCommunityError('');

    try {
      const params = new URLSearchParams({
        page: String(page),
        limit: '10',
        filter: communityFilter,
      });

      if (communityDebouncedQuery) {
        params.set('q', communityDebouncedQuery);
      }

      const data = await fetchJson(`/api/doubts?${params.toString()}`);
      setCommunityItems((current) => append ? [...current, ...data.data] : data.data);
      setCommunityPagination(data.pagination);
    } catch (error) {
      setCommunityError(error.message);
    } finally {
      loader(false);
    }
  }

  useEffect(() => {
    if (!token || screen !== 'community') return;
    fetchCommunityFeed({ page: 1, append: false });
  }, [token, screen, communityDebouncedQuery, communityFilter]);

  useEffect(() => {
    if (!token || screen !== 'community') return;
    fetchCommunityBlockedUsers().catch(() => {});
  }, [token, screen]);

  async function loadMoreCommunity() {
    if (communityLoading || communityLoadingMore || !communityPagination.hasMore || !communityPagination.nextPage) {
      return;
    }

    await fetchCommunityFeed({ page: communityPagination.nextPage, append: true });
  }

  async function openCommunityThread(doubtId, sort = communityThreadSort) {
    setCommunityThreadLoading(true);
    try {
      const data = await fetchJson(`/api/doubt/${doubtId}?sort=${sort}`);
      setCommunityThread({ doubt: data.doubt, replies: data.replies });
      setCommunityThreadSort(data.sort || sort);
    } catch (error) {
      setMessage(error.message);
    } finally {
      setCommunityThreadLoading(false);
    }
  }

  async function fetchCommunityBlockedUsers() {
    try {
      const data = await fetchJson('/api/community/blocks');
      setCommunityBlockedUsers(Array.isArray(data?.data) ? data.data : []);
    } catch {
      // Keep the screen usable even if muted users list fails to load.
    }
  }

  function resetCommunityComposer() {
    setCommunityComposer(emptyCommunityComposer);
    setCommunityEditingDoubtId(null);
  }

  function closeCommunityComposer() {
    setCommunityComposerVisible(false);
    resetCommunityComposer();
  }

  function resetCommunityReplyDraft() {
    setCommunityReplyDraft(emptyCommunityReplyDraft);
    setCommunityEditingReplyId(null);
  }

  function startCommunityDoubtEdit(doubt) {
    if (communityWriteLocked) {
      requestCommunityWriteAccess();
      return;
    }
    setCommunityEditingDoubtId(String(doubt.id));
    setCommunityComposer({
      title: doubt.title || '',
      description: doubt.description || '',
      tags: Array.isArray(doubt.tags) ? doubt.tags : [],
      image: null,
      imagePreview: doubt.imageUrl || '',
      existingImageUrl: doubt.imageUrl || '',
      removeImage: false,
      tagSearch: '',
    });
    setCommunityComposerVisible(true);
  }

  function startCommunityReplyEdit(reply) {
    if (communityWriteLocked) {
      requestCommunityWriteAccess();
      return;
    }
    setCommunityEditingReplyId(String(reply.id));
    setCommunityReplyDraft({
      text: reply.text || '',
      image: null,
      imagePreview: reply.imageUrl || '',
      existingImageUrl: reply.imageUrl || '',
      removeImage: false,
    });
  }

  function confirmDeleteCommunityDoubt(doubtId) {
    if (communityWriteLocked) {
      requestCommunityWriteAccess();
      return;
    }
    Alert.alert('Delete Post', 'Delete this post permanently?', [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Delete',
        style: 'destructive',
        onPress: () => deleteCommunityDoubt(doubtId),
      },
    ]);
  }

  function confirmDeleteCommunityReply(replyId) {
    if (communityWriteLocked) {
      requestCommunityWriteAccess();
      return;
    }
    Alert.alert('Delete Reply', 'Delete this reply permanently?', [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Delete',
        style: 'destructive',
        onPress: () => deleteCommunityReply(replyId),
      },
    ]);
  }

  function handleReportCommunityDoubt(doubtId) {
    openCommunityReportPrompt('post', (reason) => {
      submitCommunityReport({ doubtId, reason });
    });
  }

  function handleReportCommunityReply(replyId) {
    openCommunityReportPrompt('reply', (reason) => {
      submitCommunityReport({ replyId, reason });
    });
  }

  async function submitCommunityReport({ doubtId = null, replyId = null, reason = 'other' } = {}) {
    try {
      const data = await fetchJson('/api/report', {
        method: 'POST',
        body: JSON.stringify({
          doubt_id: doubtId || null,
          reply_id: replyId || null,
          reason,
          details: '',
        }),
      });

      setMessage(data?.reported ? 'Thanks. Your report has been submitted for review.' : 'Report submitted.');
    } catch (error) {
      setMessage(error.message || 'Unable to submit the report right now.');
    }
  }

  function confirmBlockCommunityUser(userId, userName = 'this learner') {
    if (!userId) {
      return;
    }

    Alert.alert(
      'Block User',
      `Block ${userName}? Their community posts and replies will stay hidden for you.`,
      [
        { text: 'Cancel', style: 'cancel' },
        {
          text: 'Block',
          style: 'destructive',
          onPress: () => blockCommunityUser(userId, userName),
        },
      ],
    );
  }

  async function blockCommunityUser(userId, userName = 'this learner') {
    try {
      const data = await fetchJson(`/api/community/users/${userId}/block`, {
        method: 'POST',
      });

      const blockedEntry = {
        id: String(data?.result?.user_id || userId),
        name: data?.result?.name || userName,
      };

      setCommunityBlockedUsers((current) => {
        if (current.some((item) => item.id === blockedEntry.id)) {
          return current;
        }

        return [blockedEntry, ...current];
      });
      setCommunityThread(null);
      resetCommunityReplyDraft();
      await fetchCommunityFeed({ page: 1, append: false });
      setMessage(data?.result?.message || 'User blocked.');
    } catch (error) {
      setMessage(error.message || 'Unable to block this user right now.');
    }
  }

  async function unblockCommunityUser(userId, userName = 'this learner') {
    try {
      const data = await fetchJson(`/api/community/users/${userId}/block`, {
        method: 'DELETE',
      });

      setCommunityBlockedUsers((current) => current.filter((item) => item.id !== String(userId)));
      await fetchCommunityFeed({ page: 1, append: false });
      if (communityThread?.doubt?.id) {
        await openCommunityThread(communityThread.doubt.id, communityThreadSort);
      }
      setMessage(data?.result?.message || `${userName} unblocked.`);
    } catch (error) {
      setMessage(error.message || 'Unable to unblock this user right now.');
    }
  }

  async function pickCommunityImage(target) {
    if (communityWriteLocked) {
      requestCommunityWriteAccess();
      return;
    }
    openImageSourcePicker(target);
  }

  async function submitCommunityDoubt() {
    if (communityWriteLocked) {
      requestCommunityWriteAccess();
      return;
    }
    if (communityEditingDoubtId) {
      setCommunityComposerBusy(true);

      try {
        const body = new FormData();
        body.append('_method', 'PUT');
        body.append('title', communityComposer.title.trim());
        body.append('description', communityComposer.description.trim());
        communityComposer.tags.forEach((tag, index) => body.append(`tags[${index}]`, tag));
        const imagePayload = buildCommunityImagePayload(communityComposer.image, `community-doubt-${Date.now()}.jpg`);
        if (imagePayload) {
          body.append('image', imagePayload);
        } else if (communityComposer.removeImage) {
          body.append('remove_image', '1');
        }

        const data = await fetchJson(`/api/doubt/${communityEditingDoubtId}`, { method: 'POST', body });
        if (data.doubt) {
          updateCommunityItem(communityEditingDoubtId, () => data.doubt);
        }
        setCommunityThread((current) => current?.doubt?.id === String(communityEditingDoubtId) ? {
          ...current,
          doubt: data.doubt,
        } : current);
        closeCommunityComposer();
        setMessage(data.message || 'Post updated.');
      } catch (error) {
        setMessage(error.message);
      } finally {
        setCommunityComposerBusy(false);
      }

      return;
    }

    setCommunityComposerBusy(true);

    try {
      const body = new FormData();
      body.append('title', communityComposer.title.trim());
      body.append('description', communityComposer.description.trim());
      communityComposer.tags.forEach((tag, index) => body.append(`tags[${index}]`, tag));
      const imagePayload = buildCommunityImagePayload(communityComposer.image, `community-doubt-${Date.now()}.jpg`);
      if (imagePayload) {
        body.append('image', imagePayload);
      }

      const data = await fetchJson('/api/doubt', { method: 'POST', body });
      closeCommunityComposer();
      if (data.published) {
        await fetchCommunityFeed({ page: 1, append: false });
      }
      setMessage(data.message || 'Post published');
    } catch (error) {
      setMessage(error.message);
    } finally {
      setCommunityComposerBusy(false);
    }
  }

  async function toggleCommunityVote({ doubtId = null, replyId = null, voteType = 'upvote' }) {
    let previousDoubt = null;
    let previousReply = null;
    const isUpvote = voteType === 'upvote';

    if (doubtId) {
      updateCommunityItem(doubtId, (item) => {
        previousDoubt = item;
        const nextHasUpvoted = isUpvote ? !item.hasUpvoted : false;
        const nextHasDownvoted = isUpvote ? false : !item.hasDownvoted;
        return {
          ...item,
          hasUpvoted: nextHasUpvoted,
          hasDownvoted: nextHasDownvoted,
          upvotesCount: Math.max(0, item.upvotesCount + (item.hasUpvoted ? -1 : 0) + (nextHasUpvoted ? 1 : 0)),
          downvotesCount: Math.max(0, (item.downvotesCount || 0) + (item.hasDownvoted ? -1 : 0) + (nextHasDownvoted ? 1 : 0)),
        };
      });

      setCommunityThread((current) => {
        if (!current || current.doubt.id !== String(doubtId)) return current;
        previousDoubt = previousDoubt || current.doubt;
        const nextHasUpvoted = isUpvote ? !current.doubt.hasUpvoted : false;
        const nextHasDownvoted = isUpvote ? false : !current.doubt.hasDownvoted;
        return {
          ...current,
          doubt: {
            ...current.doubt,
            hasUpvoted: nextHasUpvoted,
            hasDownvoted: nextHasDownvoted,
            upvotesCount: Math.max(0, current.doubt.upvotesCount + (current.doubt.hasUpvoted ? -1 : 0) + (nextHasUpvoted ? 1 : 0)),
            downvotesCount: Math.max(0, (current.doubt.downvotesCount || 0) + (current.doubt.hasDownvoted ? -1 : 0) + (nextHasDownvoted ? 1 : 0)),
          },
        };
      });
    }

    if (replyId) {
      setCommunityThread((current) => {
        if (!current) return current;
        return {
          ...current,
          replies: current.replies.map((reply) => {
            if (reply.id !== String(replyId)) return reply;
            previousReply = reply;
            const nextHasUpvoted = isUpvote ? !reply.hasUpvoted : false;
            const nextHasDownvoted = isUpvote ? false : !reply.hasDownvoted;
            return {
              ...reply,
              hasUpvoted: nextHasUpvoted,
              hasDownvoted: nextHasDownvoted,
              upvotesCount: Math.max(0, reply.upvotesCount + (reply.hasUpvoted ? -1 : 0) + (nextHasUpvoted ? 1 : 0)),
              downvotesCount: Math.max(0, (reply.downvotesCount || 0) + (reply.hasDownvoted ? -1 : 0) + (nextHasDownvoted ? 1 : 0)),
            };
          }),
        };
      });
    }

    try {
      const data = await fetchJson(isUpvote ? '/api/upvote' : '/api/downvote', {
        method: 'POST',
        body: JSON.stringify({
          doubt_id: doubtId || null,
          reply_id: replyId || null,
        }),
      });

      if (data.targetType === 'doubt') {
        updateCommunityItem(data.targetId, (item) => ({ ...item, hasUpvoted: data.hasUpvoted, hasDownvoted: data.hasDownvoted, upvotesCount: data.upvotesCount, downvotesCount: data.downvotesCount }));
        setCommunityThread((current) => current?.doubt?.id === data.targetId ? {
          ...current,
          doubt: {
            ...current.doubt,
            hasUpvoted: data.hasUpvoted,
            hasDownvoted: data.hasDownvoted,
            upvotesCount: data.upvotesCount,
            downvotesCount: data.downvotesCount,
          },
        } : current);
      }

      if (data.targetType === 'reply') {
        setCommunityThread((current) => current ? {
          ...current,
          replies: current.replies.map((reply) => reply.id === data.targetId ? {
            ...reply,
            hasUpvoted: data.hasUpvoted,
            hasDownvoted: data.hasDownvoted,
            upvotesCount: data.upvotesCount,
            downvotesCount: data.downvotesCount,
          } : reply),
        } : current);
      }
    } catch (error) {
      if (previousDoubt) {
        updateCommunityItem(previousDoubt.id, () => previousDoubt);
        setCommunityThread((current) => current?.doubt?.id === previousDoubt.id ? { ...current, doubt: previousDoubt } : current);
      }
      if (previousReply) {
        setCommunityThread((current) => current ? {
          ...current,
          replies: current.replies.map((reply) => reply.id === previousReply.id ? previousReply : reply),
        } : current);
      }
      setMessage(error.message);
    }
  }

  async function toggleCommunitySolved(doubtId) {
    if (communityWriteLocked) {
      requestCommunityWriteAccess();
      return;
    }
    let previous = null;

    updateCommunityItem(doubtId, (item) => {
      previous = item;
      return { ...item, isSolved: !item.isSolved };
    });

    setCommunityThread((current) => {
      if (!current || current.doubt.id !== String(doubtId)) return current;
      previous = previous || current.doubt;
      return {
        ...current,
        doubt: {
          ...current.doubt,
          isSolved: !current.doubt.isSolved,
        },
      };
    });

    try {
      const data = await fetchJson('/api/mark-solved', {
        method: 'POST',
        body: JSON.stringify({ doubt_id: doubtId }),
      });
      updateCommunityItem(doubtId, () => data.doubt);
      setCommunityThread((current) => current?.doubt?.id === String(doubtId) ? { ...current, doubt: data.doubt } : current);
    } catch (error) {
      if (previous) {
        updateCommunityItem(previous.id, () => previous);
        setCommunityThread((current) => current?.doubt?.id === previous.id ? { ...current, doubt: previous } : current);
      }
      setMessage(error.message);
    }
  }

  async function submitCommunityReply() {
    if (communityWriteLocked) {
      requestCommunityWriteAccess();
      return;
    }
    if (!communityThread) return;

    if (communityEditingReplyId) {
      setCommunityReplyBusy(true);

      try {
        const body = new FormData();
        body.append('_method', 'PUT');
        body.append('text', communityReplyDraft.text.trim());
        const imagePayload = buildCommunityImagePayload(communityReplyDraft.image, `community-reply-${Date.now()}.jpg`);
        if (imagePayload) {
          body.append('image', imagePayload);
        } else if (communityReplyDraft.removeImage) {
          body.append('remove_image', '1');
        }

        const data = await fetchJson(`/api/reply/${communityEditingReplyId}`, { method: 'POST', body });
        setCommunityThread((current) => current ? {
          ...current,
          replies: current.replies.map((reply) => reply.id === String(communityEditingReplyId) ? data.reply : reply),
        } : current);
        resetCommunityReplyDraft();
        setMessage(data.message || 'Reply updated.');
      } catch (error) {
        setMessage(error.message);
      } finally {
        setCommunityReplyBusy(false);
      }

      return;
    }

    setCommunityReplyBusy(true);

    try {
      const body = new FormData();
      body.append('doubt_id', communityThread.doubt.id);
      body.append('text', communityReplyDraft.text.trim());
      const imagePayload = buildCommunityImagePayload(communityReplyDraft.image, `community-reply-${Date.now()}.jpg`);
      if (imagePayload) {
        body.append('image', imagePayload);
      }

      const data = await fetchJson('/api/reply', { method: 'POST', body });
      if (data.published && data.reply) {
        setCommunityThread((current) => current ? {
          ...current,
          replies: [data.reply, ...current.replies],
        } : current);
        updateCommunityItem(communityThread.doubt.id, (item) => ({ ...item, repliesCount: item.repliesCount + 1 }));
      }
      resetCommunityReplyDraft();
      setMessage(data.message || 'Reply published');
    } catch (error) {
      setMessage(error.message);
    } finally {
      setCommunityReplyBusy(false);
    }
  }

  async function deleteCommunityDoubt(doubtId) {
    if (communityWriteLocked) {
      requestCommunityWriteAccess();
      return;
    }
    try {
      await fetchJson(`/api/doubt/${doubtId}`, { method: 'DELETE' });
      setCommunityItems((current) => current.filter((item) => item.id !== String(doubtId)));
      setCommunityThread((current) => current?.doubt?.id === String(doubtId) ? null : current);
      resetCommunityReplyDraft();
      setMessage('Post deleted.');
    } catch (error) {
      setMessage(error.message);
    }
  }

  async function deleteCommunityReply(replyId) {
    if (communityWriteLocked) {
      requestCommunityWriteAccess();
      return;
    }
    const parentDoubtId = communityThread?.doubt?.id || null;

    try {
      await fetchJson(`/api/reply/${replyId}`, { method: 'DELETE' });
      setCommunityThread((current) => current ? {
        ...current,
        replies: current.replies.filter((reply) => reply.id !== String(replyId)),
      } : current);
      if (parentDoubtId) {
        updateCommunityItem(parentDoubtId, (item) => ({
          ...item,
          repliesCount: Math.max(0, Number(item.repliesCount || 0) - 1),
        }));
      }
      if (communityEditingReplyId === String(replyId)) {
        resetCommunityReplyDraft();
      }
      setMessage('Reply deleted.');
    } catch (error) {
      setMessage(error.message);
    }
  }

  const value = {
    token,
    bootstrap,
    bootstrapError,
    screen,
    setScreen,
    busy,
    setBusy,
    message,
    setMessage,
    loginAlert,
    setLoginAlert,
    practiceSession,
    setPracticeSession,
    practiceSessionVisible,
    practiceSessionLoading,
    practiceSessionError,
    mockAttempt,
    setMockAttempt,
    mockModalVisible,
    mockAttemptLoading,
    mockAttemptError,
    mockModalMode,
    mockSubmittedView,
    setMockSubmittedView,
    login,
    fetchJson,
    refreshBootstrap,
    startPractice,
    retryStartPractice,
    closePracticeSessionShell,
    answerPractice,
    finishPractice,
    startMock,
    generateAiMock,
    resumeMockAttempt,
    openSubmittedMockAttempt,
    retryMockAttemptOpen,
    closeMockAttemptShell,
    pauseMockAttempt,
    registerMockViolation,
    answerMock,
    submitCurrentMock,
    saveStudentProfile,
    verifyStudentProfileUpdate,
    resendStudentProfileUpdateOtp,
    updateStudentPassword,
    deleteStudentAccount,
    withdrawStudentAccountDeletion,
    logoutStudent,
    form,
    setForm,
    authMode,
    setAuthMode,
    authLandingPage,
    setAuthLandingPage,
    registerForm,
    setRegisterForm,
    verificationForm,
    setVerificationForm,
    passwordResetForm,
    setPasswordResetForm,
    registrationVerification,
    setRegistrationVerification,
    passwordResetVerification,
    setPasswordResetVerification,
    showLoginPassword,
    setShowLoginPassword,
    showRegisterPassword,
    setShowRegisterPassword,
    showRegisterPasswordConfirmation,
    setShowRegisterPasswordConfirmation,
    registerExamPickerVisible,
    setRegisterExamPickerVisible,
    publicRegisterConfig,
    currentBranding,
    startRegistration,
    verifyRegistrationOtp,
    resendRegistrationOtp,
    requestPasswordResetOtp,
    resendPasswordResetOtp,
    verifyPasswordResetOtp,
    resetPasswordWithOtp,
    switchToRegisterMode,
    openRegisterFromLanding,
    openLoginFromLanding,
    openForgotPassword,
    returnToAuthEntry,
    communityItems,
    communityPagination,
    communityLoading,
    communityLoadingMore,
    communityError,
    communityQuery,
    setCommunityQuery,
    communityFilter,
    setCommunityFilter,
    communityShowSearch,
    setCommunityShowSearch,
    communityShowFilters,
    setCommunityShowFilters,
    communityComposerVisible,
    setCommunityComposerVisible,
    communityComposer,
    setCommunityComposer,
    communityComposerBusy,
    communityGuidelinesVisible,
    setCommunityGuidelinesVisible,
    communityBlockedUsers,
    communityThread,
    setCommunityThread,
    communityThreadLoading,
    communityThreadSort,
    setCommunityThreadSort,
    communityReplyDraft,
    setCommunityReplyDraft,
    communityReplyBusy,
    viniVisible,
    setViniVisible,
    viniDraft,
    setViniDraft,
    viniSending,
    viniMessages,
    viniPulse,
    permissionPrompt,
    permissionPromptBusy,
    handlePermissionPromptAllow,
    handlePermissionPromptDeny,
    openPermissionPrompt,
    registerNotificationActionHandler,
    appPermissionsModalVisible,
    appPermissionsState,
    appPermissionsBusy,
    setAppPermissionsState,
    setAppPermissionsModalVisible,
    handleAppPermissionsAllow,
    handleAppPermissionsNotNow,
    openAppPermissionsManager,
    syncAppPermissionStatuses,
    openDeviceSettings,
    requestNotificationPermission,
    syncNotificationPermissionState,
    setNotificationPermissionStatus,
    disableNativeNotificationDelivery,
    notificationsVisible,
    setNotificationsVisible,
    notificationFeed,
    setNotificationFeed,
    notificationUnreadCount,
    notificationFeatureEnabled,
    setNotificationUnreadCount,
    loadNotificationsFeed,
    markAllNotificationsAsRead,
    deleteNotificationItem,
    clearNotificationFeed,
    sendViniMessage,
    fetchCommunityFeed,
    loadMoreCommunity,
    openCommunityThread,
    pickCommunityImage,
    closeCommunityComposer,
    resetCommunityReplyDraft,
    startCommunityDoubtEdit,
    startCommunityReplyEdit,
    confirmBlockCommunityUser,
    unblockCommunityUser,
    confirmDeleteCommunityDoubt,
    confirmDeleteCommunityReply,
    submitCommunityDoubt,
    toggleCommunityVote,
    toggleCommunitySolved,
    submitCommunityReply,
    communityEditingDoubtId,
    communityEditingReplyId,
    communityWriteLocked,
    requestCommunityWriteAccess,
  };

  return (
    <GestureHandlerRootView style={{ flex: 1 }}>
      <SafeAreaProvider>
        {hasKeyboardController ? (
          <KeyboardProvider>
            <ThemeContext.Provider value={themeValue}>
              <AppBody {...value} />
            </ThemeContext.Provider>
          </KeyboardProvider>
        ) : (
          <ThemeContext.Provider value={themeValue}>
            <AppBody {...value} />
          </ThemeContext.Provider>
        )}
      </SafeAreaProvider>
    </GestureHandlerRootView>
  );
}

function AppBody({
  token,
  bootstrap,
  bootstrapError,
  busy,
  setBusy,
  message,
  setMessage,
  loginAlert,
  setLoginAlert,
  practiceSession,
  setPracticeSession,
  practiceSessionVisible,
  practiceSessionLoading,
  practiceSessionError,
  mockAttempt,
  setMockAttempt,
  mockModalVisible,
  mockAttemptLoading,
  mockAttemptError,
  mockModalMode,
  mockSubmittedView,
  setMockSubmittedView,
  login,
  fetchJson,
  refreshBootstrap,
  startPractice,
  retryStartPractice,
  closePracticeSessionShell,
  answerPractice,
  finishPractice,
  startMock,
  generateAiMock,
  resumeMockAttempt,
  openSubmittedMockAttempt,
  retryMockAttemptOpen,
  closeMockAttemptShell,
  pauseMockAttempt,
  registerMockViolation,
  answerMock,
  submitCurrentMock,
  saveStudentProfile,
  verifyStudentProfileUpdate,
  resendStudentProfileUpdateOtp,
  updateStudentPassword,
  deleteStudentAccount,
  withdrawStudentAccountDeletion,
  logoutStudent,
  form,
  setForm,
  authMode,
  setAuthMode,
  authLandingPage,
  setAuthLandingPage,
  registerForm,
  setRegisterForm,
  verificationForm,
  setVerificationForm,
  passwordResetForm,
  setPasswordResetForm,
  registrationVerification,
  setRegistrationVerification,
  passwordResetVerification,
  setPasswordResetVerification,
  showLoginPassword,
  setShowLoginPassword,
  showRegisterPassword,
  setShowRegisterPassword,
  showRegisterPasswordConfirmation,
  setShowRegisterPasswordConfirmation,
  registerExamPickerVisible,
  setRegisterExamPickerVisible,
  publicRegisterConfig,
  currentBranding,
  startRegistration,
  verifyRegistrationOtp,
  resendRegistrationOtp,
  requestPasswordResetOtp,
  resendPasswordResetOtp,
  verifyPasswordResetOtp,
  resetPasswordWithOtp,
  switchToRegisterMode,
  openRegisterFromLanding,
  openLoginFromLanding,
  openForgotPassword,
  returnToAuthEntry,
  screen,
  setScreen,
  communityItems,
  communityPagination,
  communityLoading,
  communityLoadingMore,
  communityError,
  communityQuery,
  setCommunityQuery,
  communityFilter,
  setCommunityFilter,
  communityShowSearch,
  setCommunityShowSearch,
  communityShowFilters,
  setCommunityShowFilters,
  communityComposerVisible,
  setCommunityComposerVisible,
  communityComposer,
  setCommunityComposer,
  communityComposerBusy,
  communityGuidelinesVisible,
  setCommunityGuidelinesVisible,
  communityBlockedUsers,
  communityThread,
  setCommunityThread,
  communityThreadLoading,
  communityThreadSort,
  setCommunityThreadSort,
  communityReplyDraft,
  setCommunityReplyDraft,
  communityReplyBusy,
  viniVisible,
  setViniVisible,
  viniDraft,
  setViniDraft,
  viniSending,
  viniMessages,
  viniPulse,
  permissionPrompt,
  permissionPromptBusy,
  handlePermissionPromptAllow,
  handlePermissionPromptDeny,
  openPermissionPrompt,
  registerNotificationActionHandler,
  appPermissionsModalVisible,
  appPermissionsState,
  appPermissionsBusy,
  setAppPermissionsState,
  setAppPermissionsModalVisible,
  handleAppPermissionsAllow,
  handleAppPermissionsNotNow,
  openAppPermissionsManager,
  syncAppPermissionStatuses,
  openDeviceSettings,
  requestNotificationPermission,
  syncNotificationPermissionState,
  setNotificationPermissionStatus,
  disableNativeNotificationDelivery,
  notificationsVisible,
  setNotificationsVisible,
  notificationFeed,
  setNotificationFeed,
  notificationUnreadCount,
  notificationFeatureEnabled,
  setNotificationUnreadCount,
  loadNotificationsFeed,
  markAllNotificationsAsRead,
  deleteNotificationItem,
  clearNotificationFeed,
  sendViniMessage,
  fetchCommunityFeed,
  loadMoreCommunity,
  openCommunityThread,
  pickCommunityImage,
  closeCommunityComposer,
  resetCommunityReplyDraft,
  startCommunityDoubtEdit,
  startCommunityReplyEdit,
  confirmBlockCommunityUser,
  unblockCommunityUser,
  confirmDeleteCommunityDoubt,
  confirmDeleteCommunityReply,
  submitCommunityDoubt,
  toggleCommunityVote,
  toggleCommunitySolved,
  submitCommunityReply,
  communityEditingDoubtId,
  communityEditingReplyId,
  communityWriteLocked,
  requestCommunityWriteAccess,
}) {
  const insets = useSafeAreaInsets();
  const supportsAndroidAuthLanding = Platform.OS === 'android';
  const [authFocusedField, setAuthFocusedField] = useState('');
  const { width: screenWidth } = useWindowDimensions();
  const isTinyPhone = screenWidth < 360;
  const isNormalPhone = screenWidth >= 360 && screenWidth < 430;
  const HEADER_H = 46;
  const AI_CARD_H = 210;
  const DOTS_H = 4;
  const STATS_H = 118;
  const MOCK_H = 128;
  const SECTION_HEADER_H = 24;
  const EXAM_CARD_H = 68;
  const REFER_H = 62;
  const BOTTOM_NAV_H = 66;
  const ASK_VINI_H = 42;
  const homeHorizontalPadding = 16;
  const homeCardRadius = 24;
  const homeContentWidth = screenWidth - homeHorizontalPadding * 2;
  const isSmallPhone = screenWidth < 360;
  const isTablet = screenWidth >= 768;
  const pageHorizontalPadding = isTablet ? 24 : (isSmallPhone ? 12 : 16);
  const pageSectionGap = isTablet ? 24 : 20;
  const contentMaxWidth = isTablet ? 860 : screenWidth - (pageHorizontalPadding * 2);
  const contentWidth = Math.min(screenWidth - (pageHorizontalPadding * 2), contentMaxWidth);
  const compactTabBar = screenWidth < 380;
  const homeShellMaxWidth = Platform.OS === 'web' ? 430 : undefined;
  const resolvedHomeContentWidth = Platform.OS === 'web'
    ? Math.min(homeContentWidth, 430 - (homeHorizontalPadding * 2))
    : homeContentWidth;
  const bottomTabHeight = BOTTOM_NAV_H;
  const viniBottomOffset = 82 + insets.bottom;
  const homeBottomPadding = 92 + insets.bottom;
  const { palette, theme, themeStyles } = useThemeMode();
  const tokenRef = useRef(token);
  const notificationPollTimerRef = useRef(null);
  const appStateRef = useRef(AppState.currentState);
  const appPermissionsStateRef = useRef(appPermissionsState);
  const appPermissionsHydratedUserRef = useRef('');
  const notificationActionUrlHandlerRef = useRef(null);
  const statusBarConfig = getScreenStatusBarConfig(screen);
  const authStatusBarConfig = getAuthStatusBarConfig(authMode, authLandingPage);
  const showAndroidAuthLanding = supportsAndroidAuthLanding && authMode === 'landing';
  const [mockView, setMockView] = useState('overview');
  const [mockSearchQuery, setMockSearchQuery] = useState('');
  const [subjectFilter, setSubjectFilter] = useState('All');
  const [topicFilter, setTopicFilter] = useState('All');
  const [toastMessage, setToastMessage] = useState('');
  const [practiceDetail, setPracticeDetail] = useState(null);
  const [mockIntro, setMockIntro] = useState(null);
  const [practiceScrollY, setPracticeScrollY] = useState(0);
  const [practiceQuestionId, setPracticeQuestionId] = useState(null);
  const [practiceAiThinking, setPracticeAiThinking] = useState(false);
  const [practiceAiTypedText, setPracticeAiTypedText] = useState('');
  const [deferredHomeReady, setDeferredHomeReady] = useState(false);
  const [homeBannerIndex, setHomeBannerIndex] = useState(0);
  const [homeBannerPaused, setHomeBannerPaused] = useState(false);
  const scrollRef = useRef(null);
  const homeBannerRef = useRef(null);
  const practiceStripRef = useRef(null);
  const practiceStripViewportWidthRef = useRef(0);
  const practiceStripContentWidthRef = useRef(0);
  const practiceAiTypingTimerRef = useRef(null);
  const pendingGooglePlayQueueRef = useRef([]);
  const processingGooglePlayTokensRef = useRef(new Set());
  const googlePlayBootstrapSyncRef = useRef(false);
  const billingProcessingProductIdRef = useRef('');
  const [billingModalVisible, setBillingModalVisible] = useState(false);
  const [billingProcessingProductId, setBillingProcessingProductId] = useState('');
  const [billingSyncing, setBillingSyncing] = useState(false);
  const [billingRestoreLoading, setBillingRestoreLoading] = useState(false);

  useEffect(() => {
    tokenRef.current = token;
  }, [token]);

  useEffect(() => {
    if (!token || !bootstrap) {
      setDeferredHomeReady(false);
      return undefined;
    }

    let active = true;
    const task = InteractionManager.runAfterInteractions(() => {
      if (active) {
        setDeferredHomeReady(true);
      }
    });

    return () => {
      active = false;
      task.cancel?.();
    };
  }, [bootstrap, token]);

  useEffect(() => {
    appPermissionsStateRef.current = appPermissionsState;
  }, [appPermissionsState]);

  useEffect(() => {
    billingProcessingProductIdRef.current = billingProcessingProductId;
  }, [billingProcessingProductId]);

  const {
    connected: billingConnected,
    products: googlePlayProducts,
    subscriptions: googlePlaySubscriptions,
    availablePurchases: googlePlayAvailablePurchases,
    fetchProducts: fetchGooglePlayProducts,
    requestPurchase: requestGooglePlayPurchase,
    finishTransaction: finishGooglePlayTransaction,
    getAvailablePurchases: getGooglePlayAvailablePurchases,
    reconnect: reconnectGooglePlay,
  } = useSafeIAP({
    onPurchaseSuccess(purchase) {
      handleGooglePlayPurchaseSuccess(purchase);
    },
    onPurchaseError(error) {
      handleGooglePlayPurchaseError(error);
    },
    onError(error) {
      setMessage(resolveGooglePlayUserFacingMessage(error));
    },
  });
  const user = bootstrap?.user || {};
  const overview = bootstrap?.overview || {};
  const readiness = bootstrap?.readiness || {};
  const recommendation = bootstrap?.recommendation || {};
  const coach = resolveCoachPayload(bootstrap);
  const coachHeadline = resolveCoachHeadline(bootstrap, "Let's improve your score");
  const coachSummary = resolveCoachSummary(bootstrap, 'Target your weak area with guided mentor practice.');
  const coachWhySummary = resolveCoachWhySummary(bootstrap);
  const coachWeeklyReview = resolveCoachWeeklyReview(bootstrap);
  const coachActionType = resolveCoachActionType(bootstrap, recommendation.action_type || 'mixed_practice');
  const coachPrimaryLabel = resolveCoachPrimaryLabel(bootstrap, 'Improve Now');
  const referral = bootstrap?.referral || {};
  const coinsBalance = Math.max(0, Number(bootstrap?.wallet?.coins_balance ?? referral?.coins ?? 0));
  const referralInvite = buildReferralInvitePayloadNative(user, currentBranding);
  const catalog = bootstrap?.catalog || {};
  const revisionQueue = bootstrap?.revision_queue || [];
  const subjectSummaries = bootstrap?.subjects || [];
  const milestones = bootstrap?.milestones || [];
  const homeUi = bootstrap?.ui?.home || {};
  const mentorUi = bootstrap?.ui?.mentor || {};
  const mockCenterUi = bootstrap?.ui?.mock_center || {};
  const aiMockCard = mockCenterUi?.ai_mock || null;
  const trialExperience = bootstrap?.ui?.trial_experience || {};
  const freeModeExperience = bootstrap?.ui?.free_mode_experience || {};
  const freeModeEnabled = Boolean(freeModeExperience?.enabled);
  const freeHome = freeModeExperience?.home || {};
  const freeMentor = freeModeExperience?.mentor || {};
  const freeMockExperience = freeModeExperience?.mock || {};
  const freeHomeBanner = freeModeExperience?.home_banner || null;
  const billingPricingPlans = Array.isArray(bootstrap?.pricing) ? bootstrap.pricing : [];
  const halfYearlyPlayProduct = googlePlaySubscriptions.find((item) => getGooglePlayCatalogProductId(item) === GOOGLE_PLAY_PRODUCTS.premium_half_yearly.id) || null;
  const yearlyPlayProduct = googlePlaySubscriptions.find((item) => getGooglePlayCatalogProductId(item) === GOOGLE_PLAY_PRODUCTS.premium_yearly.id) || null;
  const resolvedHomeBanners = Array.isArray(homeUi.banners) && homeUi.banners.length
    ? homeUi.banners
    : (freeModeEnabled && freeHomeBanner ? [freeHomeBanner] : homeBannerData);
  const resolvedExamCategories = Array.isArray(homeUi.exam_categories) && homeUi.exam_categories.length ? homeUi.exam_categories : homeExamCategories;
  const resolvedMentorHero = mentorUi.hero || {};
  const resolvedMentorMiniCards = Array.isArray(mentorUi.mini_cards) && mentorUi.mini_cards.length ? mentorUi.mini_cards : mentorMiniCards;
  const resolvedMentorSubjectCards = Array.isArray(mentorUi.subject_cards) && mentorUi.subject_cards.length ? mentorUi.subject_cards : mentorSubjectCards;
  const mentorDiscoveryCard = resolvedMentorMiniCards.find((card) => `${card?.title || ''}`.toLowerCase().includes('new coverage')) || {};
  const mentorCoverageCard = resolvedMentorMiniCards.find((card) => isRevisionGapLabel(card?.title)) || {};
  const mentorSmartCard = resolvedMentorMiniCards.find((card) => `${card?.title || ''}`.toLowerCase().includes('smart')) || {};
  const mentorSmartMeta = mentorSmartCard?.payload?.smart_practice || {};
  const mentorHeroQuestionCount = getMentorQuestionCount(resolvedMentorHero.payload, resolvedMentorHero.meta, 0);
  const mentorDiscoveryTopics = getMentorTopicPreview(mentorDiscoveryCard.payload, 'discovery').slice(0, 4);
  const mentorCoverageTopics = getMentorTopicPreview(mentorCoverageCard.payload, 'coverage_gap').slice(0, 4);
  const mentorSmartCoverageCount = Number(mentorSmartMeta?.coverage_topic_count || mentorSmartCard?.payload?.mentor?.coverage_topics?.length || mentorDiscoveryCard?.payload?.topic_ids?.length || 0);
  const mentorSmartWeakCount = Number(mentorSmartMeta?.weak_topic_count || mentorSmartCard?.payload?.mentor?.weak_topics?.length || resolvedMentorHero?.payload?.topic_ids?.length || 0);
  const mentorSmartQuestionCount = getMentorQuestionCount(mentorSmartCard.payload, mentorSmartCard.meta, 0);
  const mentorSmartDisplayMeta = `${mentorSmartCard?.meta || mentorSmartMeta?.display_meta || 'How it works'}`.trim() || 'How it works';
  const mentorSmartDescription = formatTopicDisplayText(`${mentorSmartCard?.description || mentorSmartMeta?.description || 'Focused practice on what matters most right now.'}`.trim());
  const mentorSmartCta = `${mentorSmartCard?.cta || mentorSmartMeta?.cta || 'Start Practice'}`.trim() || 'Start Practice';
  const mentorCoverageQuestionCount = getMentorQuestionCount(mentorCoverageCard.payload, mentorCoverageCard.meta, 0);
  const mentorShowCoverageGapSuccess = mentorCoverageTopics.length === 0 && mentorCoverageQuestionCount === 0;
  const mentorSubjectSource = resolvedMentorSubjectCards.length
    ? resolvedMentorSubjectCards
    : (subjectSummaries || []).map((subject) => ({
        subject_id: subject.id || subject.subject_id || subject.name,
        title: subject.name || subject.title || '',
        payload: subject.payload || null,
        meta: subject.mastery || '',
      })).filter((subject) => subject.title);
  const orderedMentorSubjectCards = buildMentorDisplaySubjectCards(mentorSubjectSource);
  const mentorHeroDisplayTitle = resolvedMentorHero.subject || resolvedMentorHero.title || recommendation.subject || recommendation.title || 'Recommended Practice';
  const mentorHeroDisplayTopic = resolvedMentorHero.topic || resolvedMentorHero.subtopic || resolvedMentorHero.name || recommendation.topic || recommendation.action_label || 'Focus Area';
  const mentorHeroDisplayTag = resolvedMentorHero?.payload?.mentor?.master_topic_name
    || resolvedMentorHero.topic
    || resolvedMentorHero.subtopic
    || resolvedMentorHero.name
    || resolvedMentorHero.tag
    || recommendation.topic
    || recommendation.action_label
    || 'Next Weak Area';
  const mentorHeroFocusText = formatTopicDisplayText(resolvedMentorHero.focus_text || resolvedMentorHero.reason || coachWhySummary || coachSummary || 'Target your weak area with guided practice.');
  const mentorHeroProgress = resolvedMentorHero.progress === null || resolvedMentorHero.progress === undefined || resolvedMentorHero.progress === ''
    ? null
    : Math.max(0, Math.min(100, Number(resolvedMentorHero.progress)));
  const mentorHeroProgressDisplay = resolvedMentorHero.progress_display || (mentorHeroProgress === null ? '--' : `${Math.round(mentorHeroProgress)}%`);
  const mentorHeroProgressCaption = resolvedMentorHero.progress_caption || 'Start your recovery';
  const resolvedMentorHeroCards = Array.isArray(mentorUi.hero_cards) && mentorUi.hero_cards.length
    ? mentorUi.hero_cards
    : [{
        id: 'mentor-hero-primary',
        eyebrow: 'AI Recommended',
        subject: mentorHeroDisplayTitle,
        topic: mentorHeroDisplayTopic,
        tag: mentorHeroDisplayTag,
        meta: resolvedMentorHero.meta || '',
        progress: mentorHeroProgress,
        progress_display: mentorHeroProgressDisplay,
        progress_caption: mentorHeroProgressCaption,
        reason: mentorHeroFocusText,
        payload: resolvedMentorHero.payload || mentorSmartCard.payload || mentorDiscoveryCard.payload || null,
      }];
  const mentorResumeHeroIndex = findResumeHeroCardIndexNative(resolvedMentorHeroCards);
  const mentorDiscoveryQuestionCount = getMentorQuestionCount(mentorDiscoveryCard.payload, mentorDiscoveryCard.meta, 0);
  const mentorDiscoveryUnlockedCount = Number(
    mentorDiscoveryCard?.payload?.discovery?.topics?.length
    || mentorDiscoveryCard?.payload?.topic_ids?.length
    || mentorDiscoveryTopics.length
    || 0
  );
  const resolvedPreviousAttempts = Array.isArray(mockCenterUi.previous_attempts) && mockCenterUi.previous_attempts.length ? mockCenterUi.previous_attempts : previousAttemptsData;
  const resolvedFullMocks = Array.isArray(mockCenterUi.full_mocks) && mockCenterUi.full_mocks.length ? mockCenterUi.full_mocks : fullMockData;
  const resolvedSubjectGroups = mockCenterUi.subject_groups && typeof mockCenterUi.subject_groups === 'object' && Object.keys(mockCenterUi.subject_groups).length ? mockCenterUi.subject_groups : subjectMockGroups;
  const resolvedTopicGroups = mockCenterUi.topic_groups && typeof mockCenterUi.topic_groups === 'object' && Object.keys(mockCenterUi.topic_groups).length ? mockCenterUi.topic_groups : topicMockGroups;
  const resolvedPyqMocks = Array.isArray(mockCenterUi.pyq_mocks) && mockCenterUi.pyq_mocks.length ? mockCenterUi.pyq_mocks : pyqData;
  const diagnosticCard = trialExperience?.diagnostic_card || null;
  const mentorLocked = Boolean(trialExperience?.mentor_locked && diagnosticCard);
  const mentorLock = trialExperience?.mentor_lock || {};
  const lockedMockViews = freeMockExperience?.locked_views || [];
  const isLockedFreeMockView = freeModeEnabled && lockedMockViews.includes(mockView);
  const revisionIds = revisionQueue.map((item) => item.question_id);
  const currentQuestion = practiceSession?.session_questions?.find((item) => item.id === practiceQuestionId)
    || practiceSession?.session_questions?.find((item) => item.selected_option_id === null && !item.is_skipped)
    || practiceSession?.session_questions?.[0];
  const practiceAiExplainTone = getAiExplainToneNative(palette);
  const currentMockQuestion = mockAttempt?.answers?.find((item) => item.selected_option_id === null && !item.is_marked_for_review) || mockAttempt?.answers?.[0];
  const showSoonMessage = () => setToastMessage('Test attempt will be available soon');
  const isMockSubscreen = mockView !== 'overview';
  const mockViewLabel = getMockViewLabel(mockView);
  const homeBannerWidth = resolvedHomeContentWidth;
  const homeBannerSnapInterval = homeBannerWidth + HOME_BANNER_GAP;
  const mockGridGap = 12;
  const mockTypeColumns = isTablet ? 4 : 2;
  const mockTypeCardWidth = Math.floor((contentWidth - (mockGridGap * (mockTypeColumns - 1))) / mockTypeColumns);
  const homeBannerCount = resolvedHomeBanners.length;
  const homeAccuracy = Math.round(Number(overview.accuracy || 0));
  const recentMockAverage = Math.round(Number(overview.recent_mock_average || 0));
  const performanceTrend = overview.performance_trend || {};
  const trendLabel = performanceTrend?.label || performanceTrend?.status || performanceTrend?.direction || readiness.band || 'Building';
  const focusLabel = recommendation.topic || recommendation.action_label || coachHeadline || 'Next Weak Area';
  const readinessScore = Number(readiness.score || 0);
  const streakDays = Math.max(0, Number(overview.streak || 0));
  const latestMockAttempts = getLatestAttempts(resolvedPreviousAttempts, 3);
  const allMockAttempts = getLatestAttempts(resolvedPreviousAttempts, Number.POSITIVE_INFINITY);
  const pausedMockHero = resolvedFullMocks.find((item) => item?.action_type === 'resume_mock')
    || null;
  const latestSubmittedMock = resolvedFullMocks.find((item) => item?.action_type === 'submitted_mock') || null;
  const mockHeroItem = pausedMockHero
    || latestSubmittedMock
    || resolvedFullMocks[0]
    || null;
  const homePrimaryMock = resolvedFullMocks[0] || null;
  const homePrimaryMockActionType = `${homePrimaryMock?.action_type || ''}`;
  const homePrimaryMockCtaLabel = freeModeEnabled
    ? 'Open Mock Center'
    : (homePrimaryMockActionType === 'resume_mock'
      ? 'Resume Test'
      : (homePrimaryMockActionType === 'submitted_mock' ? 'Analyse Result' : 'Start Mock Test'));
  const normalizedExamCategories = resolvedExamCategories.map((category) => {
    const categoryExamId = Number(category?.id || category?.payload?.exam_id || 0);
    const selectedExamId = Number(catalog?.exam_id || 0);
    const isCurrent = Boolean(
      category?.is_current
      || `${category?.status || ''}`.trim().toLowerCase() === 'current exam'
      || (selectedExamId > 0 && categoryExamId === selectedExamId)
    );

    return {
      ...category,
      is_current: isCurrent,
    };
  });
  const homePrimaryExamCategory = normalizedExamCategories.find((category) => category?.is_current) || normalizedExamCategories[0] || null;
  const homeMockQuestionCount = Number(homePrimaryMock?.question_count || homePrimaryMock?.payload?.question_count || 0);
  const homeMockDurationMinutes = Number(homePrimaryMock?.duration || homePrimaryMock?.duration_minutes || homePrimaryMock?.payload?.duration_minutes || 0);
  const homePrimaryMockMeta = homePrimaryMock?.meta
    || (homeMockQuestionCount > 0 || homeMockDurationMinutes > 0
      ? [
          homeMockQuestionCount > 0 ? `${homeMockQuestionCount} Questions` : null,
          homeMockDurationMinutes > 0 ? `${homeMockDurationMinutes} mins` : null,
        ].filter(Boolean).join(' | ')
      : '');
  const accuracyState = getHomeMetricState('accuracy', homeAccuracy);
  const readinessState = getHomeMetricState('readiness', readinessScore);
  const streakState = getHomeMetricState('streak', streakDays);
  const homeStatsCardWidth = Math.floor((resolvedHomeContentWidth - 16) / 3);
  const homeStatCardPadding = isTinyPhone ? 7 : 8;
  const homeStatLabelFontSize = isTinyPhone ? 11 : 11.5;
  const homeStatStatusFontSize = isTinyPhone ? 9.1 : 9.5;
  const homeStatFooterFontSize = isTinyPhone ? 9.1 : 9.5;
  const homeStatFooterLineHeight = isTinyPhone ? 10.5 : 11;
  const homeStatStatusHeight = isTinyPhone ? 18 : 19;
  const homeStatStatusPaddingHorizontal = isTinyPhone ? 7 : 8;
  const homeRingSize = isTinyPhone ? 51 : 53;
  const homeRingFontSize = isTinyPhone ? 12.5 : 13;
  const homeBannerBadgeFontSize = 10;

  async function submitCommunityReportFromAppBody({ doubtId = null, replyId = null, reason = 'other' } = {}) {
    try {
      const data = await fetchJson('/api/report', {
        method: 'POST',
        body: JSON.stringify({
          doubt_id: doubtId || null,
          reply_id: replyId || null,
          reason,
          details: '',
        }),
      });

      setMessage(data?.reported ? 'Thanks. Your report has been submitted for review.' : 'Report submitted.');
    } catch (error) {
      setMessage(error.message || 'Unable to submit the report right now.');
    }
  }

  function reportCommunityDoubtFromAppBody(doubtId) {
    openCommunityReportPrompt('post', (reason) => {
      submitCommunityReportFromAppBody({ doubtId, reason });
    });
  }

  function reportCommunityReplyFromAppBody(replyId) {
    openCommunityReportPrompt('reply', (reason) => {
      submitCommunityReportFromAppBody({ replyId, reason });
    });
  }

  const homeStatsCards = [
    {
      key: 'accuracy',
      icon: 'locate-outline',
      metricLabel: 'Accuracy',
      value: `${homeAccuracy}%`,
      progress: clampPercentage(homeAccuracy),
      tone: getAccuracyRingTone(homeAccuracy),
      statusLabel: accuracyState.label,
      footer: accuracyState.footer,
    },
    {
      key: 'readiness',
      icon: 'trending-up-outline',
      metricLabel: 'Readiness',
      value: `${Math.round(readinessScore)}%`,
      progress: clampPercentage(readinessScore),
      tone: readinessState.tone,
      statusLabel: readinessState.label,
      footer: readinessState.footer,
    },
    {
      key: 'streak',
      icon: 'flame-outline',
      metricLabel: 'Daily Streak',
      value: formatStreakValue(streakDays),
      progress: clampPercentage((streakDays / 30) * 100),
      tone: streakState.tone,
      statusLabel: streakState.label,
      footer: streakState.footer,
    },
  ];
  const studentFirstName = `${user?.name || 'Student'}`.trim().split(/\s+/)[0] || 'Student';
  const homeBannerCardThemeStyle = {
    backgroundColor: palette.panel,
    borderColor: palette.borderStrong,
    shadowColor: palette.textStrong,
  };
  const homeSurfaceCardThemeStyle = {
    backgroundColor: palette.panel,
    borderColor: palette.borderStrong,
    shadowColor: palette.textStrong,
  };
  const homeMutedTextColor = { color: palette.textSoft };
  const homeStrongTextColor = { color: palette.textStrong };
  const appHeaderAvatarUrl = resolveApiAssetUrl(bootstrap?.user?.avatar_url || '');
  const appHeaderRightContent = (
    <View style={styles.appPageBannerActionRow}>
      <HeaderThemeToggleButton />
      <Pressable
        style={({ pressed }) => [
          styles.appPageBannerActionButtonSoft,
          { width: 38, height: 38, borderRadius: 12 },
          !notificationFeatureEnabled ? styles.appPageBannerActionButtonDisabled : null,
          getButtonPressState(pressed),
        ]}
        onPress={openNotifications}
        disabled={!notificationFeatureEnabled}
      >
        <Ionicons name="notifications-outline" size={20} color="#FFFFFF" />
        {notificationFeatureEnabled && notificationUnreadCount > 0 ? <View style={styles.homeHeaderNotifyDot} /> : null}
      </Pressable>
      <Pressable style={({ pressed }) => [styles.appPageBannerActionButtonSoft, { width: 38, height: 38, borderRadius: 12, overflow: 'hidden' }, getButtonPressState(pressed)]} onPress={() => setScreen('profile')}>
        {appHeaderAvatarUrl ? (
          <Image source={{ uri: appHeaderAvatarUrl }} style={styles.appHeaderAvatarImage} />
        ) : (
          <View style={styles.appHeaderAvatarFallback}>
            <Text style={styles.appHeaderAvatarFallbackText}>{getInitials(bootstrap?.user?.name || 'Student').slice(0, 1)}</Text>
          </View>
        )}
      </Pressable>
    </View>
  );
  const homeHeaderLeftContent = (
    <View style={styles.homeHeaderLeftRow}>
      <View style={[styles.homeHeaderLogoWrap, { width: 34, height: 34, borderRadius: 11 }]}>
        {currentBranding?.app_logo_url || currentBranding?.website_logo_url ? (
          <Image source={{ uri: currentBranding?.app_logo_url || currentBranding?.website_logo_url }} style={[styles.homeHeaderLogo, { width: 34, height: 34 }]} />
        ) : (
          <Text style={[styles.homeHeaderLogoText, { fontSize: 17 }]}>{(currentBranding?.brand_initial || 'V').slice(0, 1)}</Text>
        )}
      </View>
      <View style={styles.homeHeaderGreetingWrap}>
        <Text style={styles.homeHeaderGreeting}>Hi,</Text>
        <Text numberOfLines={1} style={styles.homeHeaderStudentName}>{studentFirstName}</Text>
      </View>
    </View>
  );
  const mentorHeaderLeftContent = (
    <View style={styles.homeHeaderLeftRow}>
      <View style={[styles.homeHeaderLogoWrap, { width: 34, height: 34, borderRadius: 11 }]}>
        {currentBranding?.app_logo_url || currentBranding?.website_logo_url ? (
          <Image source={{ uri: currentBranding?.app_logo_url || currentBranding?.website_logo_url }} style={[styles.homeHeaderLogo, { width: 34, height: 34 }]} />
        ) : (
          <Text style={[styles.homeHeaderLogoText, { fontSize: 17 }]}>{(currentBranding?.brand_initial || 'V').slice(0, 1)}</Text>
        )}
      </View>
    </View>
  );
  const mentorHeaderCenterContent = (
    <View style={styles.appPageBannerCenterInline}>
      <View style={styles.appPageBannerCenterIconBadge}>
        <Ionicons name="hardware-chip-outline" size={14} color="#FFFFFF" />
      </View>
      <Text style={styles.appPageBannerCenterInlineTitle}>Mentor</Text>
    </View>
  );
  const homeHeaderRightContent = appHeaderRightContent;
  const mentorHeaderRightContent = (
    <View style={styles.appPageBannerActionRow}>
      <HeaderThemeToggleButton />
    </View>
  );
  const mockHeaderLeftContent = mentorHeaderLeftContent;
  const mockHeaderRightContent = (
    <View style={styles.appPageBannerActionRow}>
      <HeaderThemeToggleButton />
    </View>
  );
  const homeFabBottomOffset = 76 + insets.bottom;
  const mentorPageBottomPadding = 110 + insets.bottom;
  const mentorFabBottomOffset = 81 + insets.bottom;
  const mockPageBottomPadding = 120 + insets.bottom;
  const mockFabBottomOffset = 88 + insets.bottom;
  const handleHomeReferralInvite = async () => {
    if (!referralInvite.referralCode) {
      setToastMessage('Referral code is not available right now.');
      return;
    }

    try {
      const referralPosterAsset = Asset.fromModule(localReferralPoster);
      if (!referralPosterAsset.localUri) {
        await referralPosterAsset.downloadAsync();
      }

      if (referralPosterAsset.localUri) {
        await Share.share({
          title: `${referralInvite.brandName} Referral`,
          message: referralInvite.inviteMessage,
          url: referralPosterAsset.localUri,
        });
        setToastMessage('Referral poster is ready to share.');
        return;
      }

      await Share.share({
        title: `${referralInvite.brandName} Referral`,
        message: referralInvite.inviteMessage,
        url: referralInvite.inviteUrl || undefined,
      });
      setToastMessage('Referral invite opened.');
      return;
    } catch (error) {
      if (referralInvite.inviteUrl) {
        try {
          await Linking.openURL(referralInvite.inviteUrl);
          setToastMessage('Referral invite link opened.');
          return;
        } catch {
        }
      }

      setToastMessage(error?.message || 'Referral invite could not be opened right now.');
    }
  };
  const mentorTabBarCompact = screen === 'practice';
  const mockTabBarCompact = screen === 'mock';
  const homeLikeTabBar = screen === 'home' || mentorTabBarCompact || mockTabBarCompact;
  const appSubjects = catalog.subjects || [];
  const heroPracticePayload = resolvedMentorHero.payload || mentorSmartCard.payload || mentorDiscoveryCard.payload || null;
  const isDarkTheme = theme === 'dark';
  const getMentorMiniToneStyle = (tone) => (!isDarkTheme ? styles[`mentorMiniCard${capitalize(tone)}`] : null);
  const getMentorMiniButtonToneStyle = (tone) => styles[`mentorButton${capitalize(tone)}`];
  const getMentorMiniIconToneStyle = (tone) => styles[`mentorMiniIcon${capitalize(tone)}`];
  const getMentorSubjectToneStyle = (tone) => (!isDarkTheme ? styles[`mentorSubjectCard${capitalize(tone)}`] : null);
  const getMentorSubjectButtonToneStyle = (tone) => styles[`mentorButton${capitalize(tone)}`];
  const getMentorSubjectDotToneStyle = (tone) => styles[`mentorSubjectDot${capitalize(tone)}`];
  async function loadPendingGooglePlayQueue() {
    try {
      const raw = await resolvedAsyncStorage.getItem(GOOGLE_PLAY_PENDING_QUEUE_KEY);
      const parsed = raw ? JSON.parse(raw) : [];
      return Array.isArray(parsed) ? parsed.filter(Boolean) : [];
    } catch {
      return [];
    }
  }

  async function persistPendingGooglePlayQueue(queue = []) {
    pendingGooglePlayQueueRef.current = Array.isArray(queue) ? queue : [];

    try {
      if (!pendingGooglePlayQueueRef.current.length) {
        await resolvedAsyncStorage.removeItem(GOOGLE_PLAY_PENDING_QUEUE_KEY);
        return;
      }

      await resolvedAsyncStorage.setItem(
        GOOGLE_PLAY_PENDING_QUEUE_KEY,
        JSON.stringify(pendingGooglePlayQueueRef.current),
      );
    } catch {
    }
  }

  async function enqueuePendingGooglePlayPurchases(entries = []) {
    const merged = mergePendingGooglePlayPurchases(pendingGooglePlayQueueRef.current, entries);
    await persistPendingGooglePlayQueue(merged);
    return merged;
  }

  async function removePendingGooglePlayPurchase(purchaseToken) {
    const normalizedToken = `${purchaseToken || ''}`.trim();
    if (!normalizedToken) {
      return pendingGooglePlayQueueRef.current;
    }

    const nextQueue = pendingGooglePlayQueueRef.current.filter(
      (item) => `${item?.purchase_token || ''}`.trim() !== normalizedToken,
    );

    await persistPendingGooglePlayQueue(nextQueue);
    return nextQueue;
  }

  async function reportGooglePlayFinalize(entry, productMeta, options = {}) {
    if (!entry?.purchase_token || !productMeta) {
      return null;
    }

    return fetchJson('/api/mobile/google-play/finalize', {
      method: 'POST',
      body: JSON.stringify({
        product_id: entry.product_id,
        purchase_token: entry.purchase_token,
        purchase_type: productMeta.purchaseType,
        package_name: entry.package_name || GOOGLE_PLAY_PACKAGE_NAME,
        acknowledged: options.acknowledged !== false,
        consumed: productMeta.type === 'in-app' ? options.consumed !== false : false,
      }),
    }, token);
  }

  async function processPendingGooglePlayQueue(queue = pendingGooglePlayQueueRef.current) {
    if (!token || !Array.isArray(queue) || !queue.length) {
      return;
    }

    let shouldRefreshBootstrap = false;
    setBillingSyncing(true);

    try {
      for (const entry of queue) {
        const purchaseToken = `${entry?.purchase_token || ''}`.trim();
        if (!purchaseToken || processingGooglePlayTokensRef.current.has(purchaseToken)) {
          continue;
        }

        processingGooglePlayTokensRef.current.add(purchaseToken);

        try {
          const productMeta = resolveGooglePlayProduct(entry?.product_id);
          const response = await fetchJson('/api/mobile/google-play/verify', {
            method: 'POST',
            body: JSON.stringify({
              product_id: entry.product_id,
              purchase_token: purchaseToken,
              purchase_type: entry.purchase_type || productMeta?.purchaseType || null,
              transaction_id: entry.transaction_id || entry.order_id || null,
              package_name: entry.package_name || GOOGLE_PLAY_PACKAGE_NAME,
            }),
          }, token);

          const result = response?.result || {};
          if (`${result?.status || ''}`.trim().toLowerCase() === 'pending') {
            setToastMessage('Payment is pending. Coins/plan will activate after Google confirms payment.');
            continue;
          }

          const purchase = googlePlayAvailablePurchases.find((item) => (
            getGooglePlayPurchaseToken(item) === purchaseToken
              || (`${item?.productId || ''}`.trim() === `${entry?.product_id || ''}`.trim()
                && getGooglePlayOrderId(item) === `${entry?.order_id || ''}`.trim())
          ));
          const shouldConsume = Boolean(result?.should_consume && productMeta?.type === 'in-app');
          const shouldFinishTransaction = Boolean(
            purchase && (
              shouldConsume
              || productMeta?.type === 'subs'
              || result?.acknowledged === false
            )
          );

          if (shouldFinishTransaction) {
            await finishGooglePlayTransaction({
              purchase,
              isConsumable: productMeta?.type === 'in-app',
            });
            await reportGooglePlayFinalize(entry, productMeta, {
              acknowledged: true,
              consumed: productMeta?.type === 'in-app',
            }).catch(() => null);
          }

          await removePendingGooglePlayPurchase(purchaseToken);
          shouldRefreshBootstrap = true;
        } catch (error) {
          setToastMessage(resolveGooglePlayUserFacingMessage(error, 'verify'));
        } finally {
          processingGooglePlayTokensRef.current.delete(purchaseToken);
        }
      }
    } finally {
      setBillingSyncing(false);
    }

    if (shouldRefreshBootstrap) {
      await refreshBootstrap(token, { force: true }).catch(() => {});
    }
  }

  async function handleGooglePlayPurchaseSuccess(purchase) {
    const entry = toGooglePlayPendingPurchase(purchase);

    setBillingProcessingProductId('');
    billingProcessingProductIdRef.current = '';

    if (!entry) {
      setToastMessage('Unable to verify purchase. Please contact support.');
      return;
    }

    const queue = await enqueuePendingGooglePlayPurchases([entry]);
    await processPendingGooglePlayQueue(queue);
  }

  function handleGooglePlayPurchaseError(error) {
    const productMeta = resolveGooglePlayProduct(billingProcessingProductIdRef.current);
    setBillingProcessingProductId('');
    billingProcessingProductIdRef.current = '';

    if (error?.code === ResolvedErrorCode.UserCancelled) {
      setToastMessage('Purchase was cancelled.');
      return;
    }

    const rawMessage = `${error?.message || ''}`.toLowerCase();
    const code = `${error?.code || ''}`.toLowerCase();
    const isAlreadyOwned = code === `${ResolvedErrorCode?.AlreadyOwned || ''}`.toLowerCase()
      || code === `${ResolvedErrorCode?.DuplicatePurchase || ''}`.toLowerCase()
      || rawMessage.includes('already own this item')
      || rawMessage.includes('already owned');

    if (isAlreadyOwned && productMeta?.type === 'in-app') {
      setToastMessage('Completing your previous coin purchase. Please wait...');
      restoreGooglePlayPurchases({ silent: true }).catch(() => null);
      return;
    }

    if (isAlreadyOwned && productMeta?.type === 'subs') {
      setToastMessage('You already have an active plan.');
      refreshBootstrap(tokenRef.current || token, { force: true }).catch(() => null);
      return;
    }

    setToastMessage(resolveGooglePlayUserFacingMessage(error));
  }

  async function requestGooglePlayProductPurchase(productId) {
    const productMeta = resolveGooglePlayProduct(productId);

    if (!productMeta) {
      setToastMessage('Purchase could not be completed. Please try again.');
      return;
    }

    if (Platform.OS !== 'android') {
      setToastMessage('Purchase could not be completed. Please try again.');
      return;
    }

    if (!expoIapNativeModule) {
      setToastMessage(GOOGLE_PLAY_UNAVAILABLE_MESSAGE);
      return;
    }

    if (!billingConnected) {
      const reconnected = await reconnectGooglePlay().catch(() => false);
      if (!reconnected) {
        setToastMessage(GOOGLE_PLAY_UNAVAILABLE_MESSAGE);
        return;
      }
    }

    setBillingProcessingProductId(productId);
    billingProcessingProductIdRef.current = productId;

    try {
      if (productMeta.type === 'subs') {
        const targetSubscription = googlePlaySubscriptions.find((item) => getGooglePlayCatalogProductId(item) === productId) || null;
        const firstOffer = targetSubscription?.subscriptionOffers?.[0] || null;
        await requestGooglePlayPurchase({
          request: {
            google: {
              skus: [productId],
              ...(firstOffer?.offerTokenAndroid ? {
                subscriptionOffers: [{
                  sku: productId,
                  offerToken: firstOffer.offerTokenAndroid,
                }],
              } : {}),
            },
          },
          type: 'subs',
        });
        return;
      }

      await requestGooglePlayPurchase({
        request: {
          google: {
            skus: [productId],
          },
        },
        type: 'in-app',
      });
    } catch (error) {
      setBillingProcessingProductId('');
      billingProcessingProductIdRef.current = '';
      setToastMessage(resolveGooglePlayUserFacingMessage(error));
    }
  }

  async function restoreGooglePlayPurchases(options = {}) {
    if (billingRestoreLoading) {
      return;
    }

    if (Platform.OS !== 'android') {
      setToastMessage('Purchase could not be completed. Please try again.');
      return;
    }

    if (!expoIapNativeModule) {
      setToastMessage(GOOGLE_PLAY_UNAVAILABLE_MESSAGE);
      return;
    }

    setBillingRestoreLoading(true);

    try {
      if (!billingConnected) {
        const reconnected = await reconnectGooglePlay().catch(() => false);
        if (!reconnected) {
          throw new Error(GOOGLE_PLAY_UNAVAILABLE_MESSAGE);
        }
      }

      const purchases = await getGooglePlayAvailablePurchases({
        includeSuspendedAndroid: true,
      });
      const pendingEntries = (Array.isArray(purchases) ? purchases : [])
        .map((purchase) => toGooglePlayPendingPurchase(purchase))
        .filter(Boolean);

      if (pendingEntries.length) {
        const queue = await enqueuePendingGooglePlayPurchases(pendingEntries);
        await processPendingGooglePlayQueue(queue);
      } else if (token) {
        await refreshBootstrap(token, { force: true }).catch(() => {});
      }
    } catch (error) {
      if (!options.silent) {
        setToastMessage(resolveGooglePlayUserFacingMessage(error, 'verify'));
      }
    } finally {
      setBillingRestoreLoading(false);
    }
  }

  const openUpgrade = async (_notice = '') => {
    setBillingModalVisible(true);
  };

  useEffect(() => {
    let active = true;

    async function hydratePendingQueue() {
      const storedQueue = await loadPendingGooglePlayQueue();
      if (!active) {
        return;
      }

      pendingGooglePlayQueueRef.current = storedQueue;
    }

    hydratePendingQueue();

    return () => {
      active = false;
    };
  }, []);

  useEffect(() => {
    googlePlayBootstrapSyncRef.current = false;
  }, [token]);

  useEffect(() => {
    if (!billingConnected) {
      return;
    }

    fetchGooglePlayProducts({
      skus: GOOGLE_PLAY_SUBSCRIPTION_IDS,
      type: 'subs',
    }).catch(() => {});

    if (GOOGLE_PLAY_CONSUMABLE_IDS.length) {
      fetchGooglePlayProducts({
        skus: GOOGLE_PLAY_CONSUMABLE_IDS,
        type: 'in-app',
      }).catch(() => {});
    }

    if (!token || googlePlayBootstrapSyncRef.current) {
      return;
    }

    googlePlayBootstrapSyncRef.current = true;
    getGooglePlayAvailablePurchases({
      includeSuspendedAndroid: true,
    }).catch(() => {});
    processPendingGooglePlayQueue().catch(() => {});
  }, [billingConnected, fetchGooglePlayProducts, getGooglePlayAvailablePurchases, token, refreshBootstrap]);

  useEffect(() => {
    if (!token || !googlePlayAvailablePurchases.length) {
      return;
    }

    const pendingEntries = googlePlayAvailablePurchases
      .map((purchase) => toGooglePlayPendingPurchase(purchase))
      .filter(Boolean);

    if (!pendingEntries.length) {
      return;
    }

    enqueuePendingGooglePlayPurchases(pendingEntries)
      .then((queue) => processPendingGooglePlayQueue(queue))
      .catch(() => {});
  }, [googlePlayAvailablePurchases, token]);

  async function openNotifications() {
    if (!notificationFeatureEnabled) {
      setMessage('Notifications are disabled for this login because permission was not allowed.');
      return;
    }

    setNotificationsVisible(true);

    try {
      await loadNotificationsFeed();
    } catch (error) {
      setMessage(error.message || 'Notifications could not be loaded.');
    }
  }

  function closeNotifications() {
    setNotificationsVisible(false);
  }

  async function handleDeleteNotification(notification) {
    if (!notification?.id) {
      return;
    }

    const wasUnread = !notification.is_read;
    const previousFeed = notificationFeed;
    const previousUnreadCount = notificationUnreadCount;

    setNotificationFeed((current) => current.filter((item) => String(item.id) !== String(notification.id)));
    setNotificationUnreadCount((current) => Math.max(0, current - (wasUnread ? 1 : 0)));

    try {
      const response = await deleteNotificationItem(notification.id);
      if (response?.meta?.unread_count !== undefined) {
        setNotificationUnreadCount(Number(response.meta.unread_count || 0));
      }
    } catch (error) {
      setNotificationFeed(previousFeed);
      setNotificationUnreadCount(previousUnreadCount);
      setMessage(error.message || 'Notification could not be removed.');
    }
  }

  async function handleClearNotifications() {
    const previousFeed = notificationFeed;
    const previousUnreadCount = notificationUnreadCount;

    setNotificationFeed([]);
    setNotificationUnreadCount(0);

    try {
      await clearNotificationFeed();
    } catch (error) {
      setNotificationFeed(previousFeed);
      setNotificationUnreadCount(previousUnreadCount);
      setMessage(error.message || 'Notifications could not be cleared.');
    }
  }

  async function handleNotificationActionUrl(actionUrl, fallbackBody = '') {
    const normalizedActionUrl = `${actionUrl || ''}`.trim();

    if (!normalizedActionUrl) {
      return;
    }

    const routeNotificationPath = (rawPath = '') => {
      const normalized = `${rawPath || ''}`.toLowerCase();

      if (normalized.includes('/mock')) {
        setScreen('mock');
        setMockView(deriveNotificationMockView(normalizedActionUrl));
        return true;
      }

      if (normalized.includes('/practice') || normalized.includes('/mentor')) {
        setScreen('practice');
        return true;
      }

      if (normalized.includes('/community')) {
        setScreen('community');
        return true;
      }

      if (normalized.includes('/profile')) {
        setScreen('profile');
        return true;
      }

      if (normalized.includes('/revision')) {
        setScreen('revision');
        return true;
      }

      if (normalized.includes('/billing') || normalized.includes('/upgrade') || normalized.includes('/plans')) {
        openUpgrade(fallbackBody || freeModeExperience?.upgrade_notice);
        return true;
      }

      return false;
    };

    try {
      if (/^[a-z][a-z0-9+.\-]*:\/\//i.test(normalizedActionUrl)) {
        const parsed = new URL(normalizedActionUrl);
        if (routeNotificationPath(parsed.pathname || '')) {
          return;
        }
        await Linking.openURL(normalizedActionUrl);
        return;
      }

      if (routeNotificationPath(normalizedActionUrl)) {
        return;
      }

      setMessage('This notification destination is not available in the app yet.');
    } catch (error) {
      setMessage(error.message || 'Notification action could not be opened.');
    }
  }

  notificationActionUrlHandlerRef.current = handleNotificationActionUrl;

  useEffect(() => {
    registerNotificationActionHandler((actionUrl, fallbackBody = '') => (
      notificationActionUrlHandlerRef.current?.(actionUrl, fallbackBody)
    ));

    return () => {
      registerNotificationActionHandler(null);
    };
  }, [registerNotificationActionHandler]);

  async function handleNotificationPress(notification) {
    closeNotifications();
    await handleNotificationActionUrl(notification?.action_url || '', notification?.body || '');
  }
  const runFreeModeAction = (action = {}) => {
    if (action?.action_type === 'practice' && action?.payload) {
      startPractice(action.payload);
      return;
    }

    if (action?.action_type === 'mock_center') {
      openHomeMock();
      return;
    }

    openUpgrade(action?.payload?.notice);
  };
  const openPracticeDetail = (card) => {
    setPracticeDetail(card);
    requestAnimationFrame(() => scrollRef.current?.scrollTo({ y: 0, animated: false }));
  };
  const closeCommunityThread = () => {
    setCommunityThread(null);
    setCommunityReplyDraft({ text: '', image: null, imagePreview: '' });
  };
  const closePracticeDetail = () => {
    setPracticeDetail(null);
    requestAnimationFrame(() => scrollRef.current?.scrollTo({ y: practiceScrollY, animated: false }));
  };
  const openHomeMentor = () => {
    if (String(coachActionType).includes('mock')) {
      openHomeMock();
      return;
    }

    if (String(coachActionType).includes('profile')) {
      setScreen('profile');
      return;
    }

    setScreen('practice');
  };
  const runCoachAction = (actionType, payload = {}) => {
    const normalized = String(actionType || '');

    if (normalized.includes('practice_resume') && payload?.session_id) {
      fetchJson(`/api/practice-sessions/${payload.session_id}`)
        .then((data) => {
          setPracticeSession(data);
          setScreen('practice');
        })
        .catch((error) => setMessage(error.message || 'Practice session could not be resumed.'));
      return;
    }

    if (normalized.includes('revision')) {
      setScreen('practice');
      return;
    }

    if (normalized.includes('mock')) {
      openHomeMock();
      return;
    }

    if (normalized.includes('profile')) {
      setScreen('profile');
      return;
    }

    setScreen('practice');
  };
  const openHomeMock = () => {
    setScreen('mock');
    setMockView('full');
  };
  const handleHomeCategoryPress = (category) => {
    if (category.active && category.action_type !== 'none') {
      openHomeMock();
      return;
    }
    setToastMessage('Coming Soon');
  };
  const handleBannerPress = (banner) => {
    if (banner.action_type === 'notifications') {
      openNotifications();
      return;
    }
    if (banner.action_type === 'practice_resume' && banner.payload?.session_id) {
      runCoachAction(banner.action_type, banner.payload);
      return;
    }
    if (String(banner.action_type || '').includes('revision')) {
      runCoachAction(banner.action_type, banner.payload);
      return;
    }
    if (['mock', 'resume_mock', 'submitted_mock'].includes(banner.action_type || '')) {
      handleMockItemAction({
        action_type: banner.action_type,
        payload: banner.payload || {},
        cta_label: banner.cta,
        title: banner.title,
        meta: banner.subtitle,
      });
      return;
    }
    if (banner.action_type === 'mock' && banner.payload?.mock_id) {
      startMock(banner.payload.mock_id);
      return;
    }
    if (banner.action_type === 'practice' && banner.payload) {
      startPractice(banner.payload);
      return;
    }
    if (banner.action_type === 'profile') {
      setScreen('profile');
      return;
    }
    if (banner.action_type === 'mock_center') {
      openHomeMock();
      return;
    }
    runCoachAction(banner.action_type, banner.payload || {});
  };
  const buildMockIntroItemFromAttempt = (attempt) => {
    if (!attempt) return null;

    const mockId = attempt?.mock_test?.id || attempt?.mock_test_id || attempt?.payload?.mock_id || null;
    if (!mockId) return null;

    return {
      action_type: 'mock',
      payload: { mock_id: mockId },
      title: attempt?.mock_test?.name || attempt?.title || 'Mock Test',
      exam: attempt?.mock_test?.exam?.name || attempt?.instruction_snapshot?.exam || '',
      question_count: attempt?.instruction_snapshot?.question_count || attempt?.question_count || attempt?.mock_test?.question_count || 0,
      duration: attempt?.instruction_snapshot?.duration_minutes || attempt?.duration || attempt?.mock_test?.duration_minutes || 0,
      instruction_snapshot: attempt?.instruction_snapshot || {},
      submit_lock: attempt?.submit_lock || null,
    };
  };
  const handleMockItemAction = (item, action = null) => {
    if (item?.action_type === 'resume_mock' && item.payload?.attempt_id) {
      resumeMockAttempt(item.payload.attempt_id);
      return;
    }
    if (item?.action_type === 'mock' && item.payload?.mock_id) {
      setMockIntro(item);
      return;
    }
    if (item?.action_type === 'submitted_mock' && item.payload?.submitted_attempt_id) {
      if (action === 'reattempt') {
        if (item?.can_reattempt === false) {
          setToastMessage('This mock already has 2 submitted attempts.');
          return;
        }
        if (item.payload?.mock_id) {
          setMockSubmittedView('result');
          closeMockAttemptShell();
          setMockIntro({
            ...item,
            action_type: 'mock',
          });
        }
        return;
      }
      openSubmittedMockAttempt(action === 'explanation' ? 'explanation' : 'result', item.payload.submitted_attempt_id);
      return;
    }
    if (item?.action_type === 'practice' && item.payload) {
      startPractice(item.payload);
      return;
    }
    setToastMessage('No live item is available for this section yet');
  };

  useEffect(() => {
    if (!toastMessage) return undefined;

    const timeout = setTimeout(() => setToastMessage(''), 2000);
    return () => clearTimeout(timeout);
  }, [toastMessage]);

  useEffect(() => {
    if (!message) return undefined;

    const timeout = setTimeout(() => setMessage(''), 2400);
    return () => clearTimeout(timeout);
  }, [message, setMessage]);

  useEffect(() => {
    if (!deferredHomeReady || !token || !bootstrap?.user?.id) {
      return;
    }

    let active = true;

    const userId = `${bootstrap?.user?.id || ''}`.trim();

    loadStoredAppPermissionsState(userId)
      .then(async (storedState) => {
        if (!active) {
          return;
        }

        appPermissionsHydratedUserRef.current = userId;
        appPermissionsStateRef.current = storedState;
        setAppPermissionsState(storedState);

        const nextState = await syncAppPermissionStatuses({
          promptShown: storedState.promptShown,
          applyUserSubscription: true,
        });

        if (!active) {
          return;
        }

        if (!nextState.promptShown) {
          setAppPermissionsModalVisible(true);
        }
      })
      .catch(() => {
        syncNotificationPermissionState().catch(() => null);
      });

    return () => {
      active = false;
    };
  }, [deferredHomeReady, token, bootstrap?.user?.id, bootstrap?.platform?.onesignal?.app_id]);

  useEffect(() => {
    if (!notificationFeatureEnabled || !notificationsVisible || notificationUnreadCount <= 0) {
      return;
    }

    markAllNotificationsAsRead().catch(() => {
      loadNotificationsFeed().catch(() => null);
    });
  }, [notificationFeatureEnabled, notificationsVisible, notificationUnreadCount]);

  useEffect(() => {
    if (!deferredHomeReady) {
      if (notificationPollTimerRef.current) {
        clearInterval(notificationPollTimerRef.current);
        notificationPollTimerRef.current = null;
      }

      return undefined;
    }

    const refreshForegroundNotifications = (options = {}) => {
      if (!tokenRef.current || appStateRef.current !== 'active') {
        return;
      }

      if (notificationFeatureEnabled) {
        loadNotificationsFeed(tokenRef.current).catch(() => null);
      }

      if (options.fullPermissionRefresh) {
        syncAppPermissionStatuses({
          promptShown: appPermissionsStateRef.current.promptShown,
          applyUserSubscription: true,
        }).catch(() => null);
        return;
      }

      syncNotificationPermissionState().catch(() => null);
    };

    if (notificationPollTimerRef.current) {
      clearInterval(notificationPollTimerRef.current);
      notificationPollTimerRef.current = null;
    }

    const handleAppStateChange = (nextState) => {
      appStateRef.current = nextState;

      if (nextState === 'active') {
        refreshForegroundNotifications({ fullPermissionRefresh: true });
      }
    };

    if (tokenRef.current && notificationFeatureEnabled) {
      notificationPollTimerRef.current = setInterval(refreshForegroundNotifications, 60000);
    }

    const subscription = AppState.addEventListener('change', handleAppStateChange);

    return () => {
      subscription.remove?.();
      if (notificationPollTimerRef.current) {
        clearInterval(notificationPollTimerRef.current);
        notificationPollTimerRef.current = null;
      }
    };
  }, [deferredHomeReady, notificationFeatureEnabled, token]);

  useEffect(() => {
    if (screen !== 'practice') {
      setPracticeDetail(null);
    }
  }, [screen]);

  useEffect(() => {
    if (Platform.OS !== 'android') {
      return undefined;
    }

    const subscription = BackHandler.addEventListener('hardwareBackPress', () => {
      if (!bootstrap) {
        if (supportsAndroidAuthLanding && authMode === 'landing') {
          return false;
        }

        if (authMode === 'verify') {
          switchToRegisterMode();
          return true;
        }

        if (authMode === 'forgot-change') {
          setLoginAlert(null);
          setPasswordResetForm((current) => ({
            ...current,
            password: '',
            password_confirmation: '',
          }));
          setAuthMode('forgot-verify');
          setMessage('');
          return true;
        }

        if (authMode === 'forgot-verify') {
          setPasswordResetVerification(null);
          setPasswordResetForm((current) => ({
            ...current,
            otp: '',
            password: '',
            password_confirmation: '',
          }));
          setLoginAlert(null);
          setAuthMode('forgot-request');
          setMessage('');
          return true;
        }

        if (authMode === 'forgot-request') {
          setPasswordResetVerification(null);
          setLoginAlert(null);
          setAuthMode('login');
          setMessage('');
          return true;
        }

        if (authMode === 'register') {
          returnToAuthEntry();
          return true;
        }

        if (authMode === 'login') {
          returnToAuthEntry();
          return true;
        }

        return false;
      }

      if (communityThread) {
        closeCommunityThread();
        return true;
      }

      if (screen === 'practice' && practiceDetail) {
        closePracticeDetail();
        return true;
      }

      if (screen === 'mock' && isMockSubscreen) {
        setMockView('overview');
        return true;
      }

      if (screen === 'community' && (communityShowFilters || communityShowSearch)) {
        setCommunityShowFilters(false);
        setCommunityShowSearch(false);
        return true;
      }

      if (screen !== 'home') {
        setScreen('home');
        if (screen === 'mock') {
          setMockView('overview');
        }
        return true;
      }

      return false;
    });

    return () => subscription.remove();
  }, [
    authMode,
    bootstrap,
    closeCommunityThread,
    closePracticeDetail,
    communityShowFilters,
    communityShowSearch,
    communityThread,
    isMockSubscreen,
    practiceDetail,
    screen,
    setAuthMode,
    setCommunityReplyDraft,
    setMessage,
    setRegistrationVerification,
    setVerificationForm,
    switchToRegisterMode,
  ]);

  useEffect(() => {
    if (!practiceSession?.session_questions?.length) {
      setPracticeQuestionId(null);
      return;
    }

    setPracticeQuestionId((current) => {
      if (current && practiceSession.session_questions.some((item) => item.id === current)) {
        return current;
      }

      const firstPending = practiceSession.session_questions.find((item) => item.selected_option_id === null && !item.is_skipped);
      return firstPending?.id || practiceSession.session_questions[0]?.id || null;
    });
  }, [practiceSession]);

  useEffect(() => {
    if (practiceAiTypingTimerRef.current) {
      clearInterval(practiceAiTypingTimerRef.current);
      practiceAiTypingTimerRef.current = null;
    }
    setPracticeAiThinking(false);
    setPracticeAiTypedText('');
  }, [practiceSession?.id, currentQuestion?.id]);

  useEffect(() => {
    if (!practiceSession?.session_questions?.length || !currentQuestion?.id) return;
    const index = practiceSession.session_questions.findIndex((item) => item.id === currentQuestion.id);
    if (index < 0) return;

    const totalQuestions = practiceSession.session_questions.length;
    const viewportWidth = practiceStripViewportWidthRef.current;
    const contentWidth = practiceStripContentWidthRef.current;
    const maxOffset = Math.max(0, contentWidth - viewportWidth);

    let targetOffset = 0;

    if (index <= 2) {
      targetOffset = 0;
    } else if (index >= totalQuestions - 4) {
      targetOffset = maxOffset;
    } else {
      const itemSpan = 48;
      const estimatedCenterOffset = (index * itemSpan) - Math.max(0, (viewportWidth / 2) - 20);
      targetOffset = Math.min(Math.max(0, estimatedCenterOffset), maxOffset);
    }

    practiceStripRef.current?.scrollTo({ x: targetOffset, animated: true });
  }, [practiceSession, currentQuestion]);

  useEffect(() => () => {
    if (practiceAiTypingTimerRef.current) {
      clearInterval(practiceAiTypingTimerRef.current);
      practiceAiTypingTimerRef.current = null;
    }
  }, []);

  useEffect(() => {
    if (screen !== 'home') return undefined;
    if (homeBannerPaused) return undefined;
    if (!homeBannerCount) return undefined;

    const interval = setInterval(() => {
      setHomeBannerIndex((current) => (current + 1) % homeBannerCount);
    }, 6000);

    return () => clearInterval(interval);
  }, [screen, homeBannerPaused, homeBannerCount]);

  useEffect(() => {
    if (screen !== 'home') return;
    homeBannerRef.current?.scrollTo({ x: homeBannerIndex * homeBannerSnapInterval, animated: true });
  }, [homeBannerIndex, homeBannerSnapInterval, screen]);

  if (!bootstrap) {
    return (
      <View style={styles.appRoot}>
        <StatusBar
          barStyle={authStatusBarConfig.barStyle}
          backgroundColor={Platform.OS === 'android' ? authStatusBarConfig.backgroundColor : undefined}
          translucent={false}
        />
        {Platform.OS === 'android' && insets.top > 0 ? (
          <View style={{ height: insets.top, backgroundColor: authStatusBarConfig.backgroundColor }} />
        ) : null}
        <SafeAreaView edges={['left', 'right', 'bottom']} style={[styles.safeArea, themeStyles.safeArea]}>
          {!token ? (
            showAndroidAuthLanding ? (
              <AndroidAuthOnboarding
                insets={insets}
                onOpenLogin={openLoginFromLanding}
                pageIndex={authLandingPage}
                setPageIndex={setAuthLandingPage}
                onStartFreeTrial={openRegisterFromLanding}
                onContinueFreePlan={openRegisterFromLanding}
              />
            ) : (
              <ScrollView contentContainerStyle={{ flexGrow: 1 }}>
              <View style={[styles.authShell, themeStyles.authShell, authMode === 'login' ? styles.authShellLogin : null]}>
                <View style={styles.authBrandLockup}>
                  <Image source={localAppLogo} style={[styles.authBrandImage, authMode === 'login' ? styles.authBrandImageLogin : null]} />
                  <View style={styles.authBrandCopy}>
                    <Text style={[styles.kicker, themeStyles.kicker, authMode === 'login' ? styles.authKickerLogin : null]}>{authMode === 'login' ? 'VERTEX EXAM' : (currentBranding?.app_name || defaultPlatformBranding.app_name)}</Text>
                    <Text style={[styles.title, themeStyles.title, authMode === 'login' ? styles.authTitleLogin : null]}>
                      {authMode === 'login'
                        ? (currentBranding?.app_title || defaultPlatformBranding.app_title)
                        : authMode === 'register'
                          ? 'Create your account'
                        : authMode === 'verify'
                          ? 'Verify your account'
                          : authMode === 'forgot-request'
                            ? 'Reset your password'
                            : authMode === 'forgot-verify'
                              ? 'Enter reset OTP'
                              : 'Create new password'}
                    </Text>
                  </View>
                </View>
                <Text style={[styles.copy, themeStyles.copy, authMode === 'login' ? styles.authCopyLogin : null]}>
                  {authMode === 'login'
                    ? (currentBranding?.app_tagline || defaultPlatformBranding.app_tagline)
                    : authMode === 'register'
                      ? 'Enter your details, accept the legal terms, and verify the OTP sent to WhatsApp or email fallback.'
                      : authMode === 'verify'
                        ? `Enter the OTP sent to your ${registrationVerification?.channel === 'whatsapp' ? 'WhatsApp number' : 'email'}: ${registrationVerification?.destination || ''}`
                        : authMode === 'forgot-request'
                          ? 'Enter your registered email or mobile number. We will send an OTP to your WhatsApp number and email address.'
                          : authMode === 'forgot-verify'
                            ? 'Enter the same OTP sent to your WhatsApp number and email address.'
                            : 'Enter your new password twice to continue.'}
                </Text>

                {authMode === 'login' && (
                  <>
                    <TextInput
                      style={[
                        styles.input,
                        themeStyles.input,
                        styles.authInputLogin,
                        authFocusedField === 'email' ? styles.authInputLoginFocused : null,
                      ]}
                      autoCapitalize="none"
                      autoCorrect={false}
                      autoComplete="username"
                      textContentType="username"
                      keyboardType="default"
                      underlineColorAndroid="transparent"
                      selectionColor="#6D28D9"
                      cursorColor="#6D28D9"
                      placeholder="Email or 10-digit mobile number"
                      placeholderTextColor="#94A3B8"
                      value={form.email}
                      onFocus={() => setAuthFocusedField('email')}
                      onBlur={() => setAuthFocusedField((current) => (current === 'email' ? '' : current))}
                      onChangeText={(email) => {
                        if (loginAlert) {
                          setLoginAlert(null);
                        }
                        setForm((current) => ({ ...current, email }));
                      }}
                    />
                    <View style={styles.authPasswordWrap}>
                      <TextInput
                        style={[
                          styles.input,
                          themeStyles.input,
                          styles.authPasswordInput,
                          styles.authInputLogin,
                          authFocusedField === 'password' ? styles.authInputLoginFocused : null,
                        ]}
                        secureTextEntry={!showLoginPassword}
                        autoCorrect={false}
                        autoComplete="password"
                        textContentType="password"
                        underlineColorAndroid="transparent"
                        selectionColor="#6D28D9"
                        cursorColor="#6D28D9"
                        placeholder="Password"
                        placeholderTextColor="#94A3B8"
                        value={form.password}
                        onFocus={() => setAuthFocusedField('password')}
                        onBlur={() => setAuthFocusedField((current) => (current === 'password' ? '' : current))}
                        onChangeText={(password) => {
                          if (loginAlert) {
                            setLoginAlert(null);
                          }
                          setForm((current) => ({ ...current, password }));
                        }}
                      />
                      <Pressable style={styles.authPasswordToggle} onPress={() => setShowLoginPassword((current) => !current)}>
                        <Text style={styles.authPasswordToggleText}>{showLoginPassword ? 'Hide' : 'Show'}</Text>
                      </Pressable>
                    </View>
                    <Pressable onPress={openForgotPassword} style={styles.authForgotButton}>
                      <Text style={styles.authForgotButtonText}>Forgot password?</Text>
                    </Pressable>
                    <Pressable
                      style={[styles.primaryButton, styles.authPrimaryButtonLogin, busy ? styles.authPrimaryButtonDisabled : null]}
                      onPress={login}
                      disabled={busy}
                    >
                      {busy ? <Text style={[styles.primaryButtonText, styles.authPrimaryButtonTextLogin]}>Logging in...</Text> : <Text style={[styles.primaryButtonText, styles.authPrimaryButtonTextLogin]}>Login</Text>}
                    </Pressable>
                    {loginAlert ? (
                      <View style={styles.authErrorCard}>
                        <Ionicons name="alert-circle" size={18} color="#DC2626" />
                        <View style={styles.authErrorCopy}>
                          <Text style={styles.authErrorTitle}>{loginAlert.title}</Text>
                          {loginAlert.body ? <Text style={styles.authErrorBody}>{loginAlert.body}</Text> : null}
                        </View>
                      </View>
                    ) : null}
                    <Pressable
                      style={[styles.secondaryButton, themeStyles.secondaryButton, styles.authSecondaryButtonLogin]}
                      onPress={() => {
                        openRegisterFromLanding();
                      }}
                    >
                      <Text style={[styles.secondaryButtonText, themeStyles.secondaryButtonText, styles.authSecondaryButtonTextLogin]}>Create New Account</Text>
                    </Pressable>
                    <Text style={[styles.infoText, themeStyles.infoText, styles.authHelperTextLogin]}>Use your registered email or 10-digit mobile number with password to continue.</Text>
                  </>
                )}

                {authMode === 'register' && (
                  <>
                    <TextInput
                      style={[styles.input, themeStyles.input]}
                      placeholder="Full Name"
                      placeholderTextColor={palette.muted}
                      value={registerForm.name}
                      onChangeText={(name) => setRegisterForm((current) => ({ ...current, name }))}
                    />
                    <View style={styles.authExamWrap}>
                      <Text style={[styles.infoText, themeStyles.infoText, { marginBottom: 8 }]}>Choose Exam</Text>
                      <Pressable
                        onPress={() => setRegisterExamPickerVisible(true)}
                        style={[styles.authExamSelector, { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }]}
                      >
                        <Text
                          numberOfLines={1}
                          style={[styles.authExamSelectorText, { color: palette.textStrong }]}
                        >
                          {publicRegisterConfig.exams.find((exam) => String(exam.id) === String(registerForm.selected_exam_id))?.name || 'Select Exam'}
                        </Text>
                        <Ionicons name="chevron-down" size={18} color={palette.textSoft} />
                      </Pressable>
                      <Text style={[styles.authExamHint, { color: palette.textSoft }]}>
                        {publicRegisterConfig.exams.length > 1 ? 'Tap to view and scroll all available exams.' : 'Tap to view the selected exam. More exams will appear here in future.'}
                      </Text>
                    </View>
                    <View style={styles.authPhoneRow}>
                      <View style={[styles.authCountryCodeChip, { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }]}>
                        <Text style={{ color: palette.textStrong, fontSize: 12, fontWeight: '800' }}>
                          {publicRegisterConfig.default_country_label || `India (${registerForm.country_code || '+91'})`}
                        </Text>
                      </View>
                      <TextInput
                        style={[styles.input, themeStyles.input, styles.authPhoneInput]}
                        keyboardType="phone-pad"
                        placeholder="WhatsApp Number"
                        placeholderTextColor={palette.muted}
                        value={registerForm.phone}
                        onChangeText={(phone) => setRegisterForm((current) => ({ ...current, phone }))}
                      />
                    </View>
                    <TextInput
                      style={[styles.input, themeStyles.input]}
                      autoCapitalize="none"
                      keyboardType="email-address"
                      placeholder="Email ID"
                      placeholderTextColor={palette.muted}
                      value={registerForm.email}
                      onChangeText={(email) => setRegisterForm((current) => ({ ...current, email }))}
                    />
                    <TextInput
                      style={[styles.input, themeStyles.input]}
                      autoCapitalize="characters"
                      placeholder="Referral Code (Optional)"
                      placeholderTextColor={palette.muted}
                      value={registerForm.referral_code || ''}
                      onChangeText={(referral_code) => setRegisterForm((current) => ({ ...current, referral_code }))}
                    />
                    <View style={styles.authPasswordWrap}>
                      <TextInput
                        style={[styles.input, themeStyles.input, styles.authPasswordInput]}
                        secureTextEntry={!showRegisterPassword}
                        placeholder="Password"
                        placeholderTextColor={palette.muted}
                        value={registerForm.password}
                        onChangeText={(password) => setRegisterForm((current) => ({ ...current, password }))}
                      />
                      <Pressable style={styles.authPasswordToggle} onPress={() => setShowRegisterPassword((current) => !current)}>
                        <Text style={{ color: palette.accent, fontSize: 12, fontWeight: '700' }}>{showRegisterPassword ? 'Hide' : 'Show'}</Text>
                      </Pressable>
                    </View>
                    <View style={styles.authPasswordWrap}>
                      <TextInput
                        style={[styles.input, themeStyles.input, styles.authPasswordInput]}
                        secureTextEntry={!showRegisterPasswordConfirmation}
                        placeholder="Re-enter Password"
                        placeholderTextColor={palette.muted}
                        value={registerForm.password_confirmation}
                        onChangeText={(password_confirmation) => setRegisterForm((current) => ({ ...current, password_confirmation }))}
                      />
                      <Pressable style={styles.authPasswordToggle} onPress={() => setShowRegisterPasswordConfirmation((current) => !current)}>
                        <Text style={{ color: palette.accent, fontSize: 12, fontWeight: '700' }}>{showRegisterPasswordConfirmation ? 'Hide' : 'Show'}</Text>
                      </Pressable>
                    </View>
                    <Pressable
                      style={[styles.authLegalCard, { borderColor: palette.borderStrong, backgroundColor: palette.panelSoft }]}
                      onPress={() => setRegisterForm((current) => ({ ...current, accepted_legal: !current.accepted_legal }))}
                    >
                      <Ionicons
                        name={registerForm.accepted_legal ? 'checkbox' : 'square-outline'}
                        size={20}
                        color={registerForm.accepted_legal ? palette.accent : palette.textSoft}
                      />
                      <Text style={[styles.authLegalText, { color: palette.textSoft }]}>
                        I agree to the
                        {' '}
                        <Text style={{ color: palette.accent }} onPress={() => publicRegisterConfig.terms_url && Linking.openURL(publicRegisterConfig.terms_url)}>Terms & Conditions</Text>
                        {' '}
                        and
                        {' '}
                        <Text style={{ color: palette.accent }} onPress={() => publicRegisterConfig.privacy_url && Linking.openURL(publicRegisterConfig.privacy_url)}>Privacy Policy</Text>.
                      </Text>
                    </Pressable>
                    <Pressable
                      style={[
                        styles.primaryButton,
                        { backgroundColor: palette.accent, opacity: registerForm.accepted_legal ? 1 : 0.5 },
                      ]}
                      disabled={!registerForm.accepted_legal || busy}
                      onPress={startRegistration}
                    >
                      {busy ? <ActivityIndicator color="#fff" /> : <Text style={styles.primaryButtonText}>Send OTP</Text>}
                    </Pressable>
                    <Pressable
                      style={[styles.secondaryButton, themeStyles.secondaryButton]}
                      onPress={returnToAuthEntry}
                    >
                      <Text style={[styles.secondaryButtonText, themeStyles.secondaryButtonText]}>Back</Text>
                    </Pressable>
                    <Modal
                      visible={registerExamPickerVisible}
                      transparent
                      animationType="fade"
                      onRequestClose={() => setRegisterExamPickerVisible(false)}
                    >
                      <View style={styles.authExamModalOverlay}>
                        <Pressable style={styles.authExamModalBackdrop} onPress={() => setRegisterExamPickerVisible(false)} />
                        <View style={[styles.authExamModalCard, { backgroundColor: palette.panel, borderColor: palette.borderStrong, shadowColor: palette.textStrong }]}>
                          <View style={styles.authExamModalHeader}>
                            <View style={{ flex: 1 }}>
                              <Text style={[styles.authExamModalTitle, { color: palette.textStrong }]}>Choose Exam</Text>
                              <Text style={[styles.authExamModalSubtitle, { color: palette.textSoft }]}>All available exams are listed here. Scroll if more are added.</Text>
                            </View>
                            <Pressable style={[styles.authExamModalClose, { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }]} onPress={() => setRegisterExamPickerVisible(false)}>
                              <Ionicons name="close" size={18} color={palette.textStrong} />
                            </Pressable>
                          </View>
                          <ScrollView
                            style={styles.authExamModalScroll}
                            contentContainerStyle={styles.authExamModalList}
                            showsVerticalScrollIndicator
                            persistentScrollbar
                          >
                            {publicRegisterConfig.exams.map((exam) => {
                              const active = String(registerForm.selected_exam_id) === String(exam.id);
                              return (
                                <Pressable
                                  key={exam.id}
                                  onPress={() => {
                                    setRegisterForm((current) => ({ ...current, selected_exam_id: String(exam.id) }));
                                    setRegisterExamPickerVisible(false);
                                  }}
                                  style={[
                                    styles.authExamModalItem,
                                    {
                                      backgroundColor: active ? palette.accentSoft : palette.panelSoft,
                                      borderColor: active ? palette.accent : palette.borderStrong,
                                    },
                                  ]}
                                >
                                  <Text style={[styles.authExamModalItemText, { color: active ? palette.textStrong : palette.textSoft }]}>{exam.name}</Text>
                                  {active ? <Ionicons name="checkmark-circle" size={18} color={palette.accent} /> : null}
                                </Pressable>
                              );
                            })}
                          </ScrollView>
                        </View>
                      </View>
                    </Modal>
                  </>
                )}

                {authMode === 'forgot-request' && (
                  <>
                    <TextInput
                      style={[
                        styles.input,
                        themeStyles.input,
                        styles.authInputLogin,
                        authFocusedField === 'forgot-email' ? styles.authInputLoginFocused : null,
                      ]}
                      autoCapitalize="none"
                      autoCorrect={false}
                      autoComplete="off"
                      textContentType="username"
                      keyboardType="default"
                      underlineColorAndroid="transparent"
                      selectionColor="#6D28D9"
                      cursorColor="#6D28D9"
                      placeholder="Registered Email or Mobile Number"
                      placeholderTextColor="#94A3B8"
                      value={passwordResetForm.email}
                      onFocus={() => setAuthFocusedField('forgot-email')}
                      onBlur={() => setAuthFocusedField((current) => (current === 'forgot-email' ? '' : current))}
                      onChangeText={(email) => {
                        if (loginAlert) {
                          setLoginAlert(null);
                        }
                        setPasswordResetForm((current) => ({ ...current, email }));
                      }}
                    />
                    <Pressable
                      style={[styles.primaryButton, styles.authPrimaryButtonLogin, busy ? styles.authPrimaryButtonDisabled : null]}
                      onPress={requestPasswordResetOtp}
                      disabled={busy}
                    >
                      <Text style={[styles.primaryButtonText, styles.authPrimaryButtonTextLogin]}>{busy ? 'Sending OTP...' : 'Send Reset OTP'}</Text>
                    </Pressable>
                    {loginAlert ? (
                      <View style={styles.authErrorCard}>
                        <Ionicons name="alert-circle" size={18} color="#DC2626" />
                        <View style={styles.authErrorCopy}>
                          <Text style={styles.authErrorTitle}>{loginAlert.title}</Text>
                          {loginAlert.body ? <Text style={styles.authErrorBody}>{loginAlert.body}</Text> : null}
                        </View>
                      </View>
                    ) : null}
                    <Pressable style={[styles.secondaryButton, themeStyles.secondaryButton, styles.authSecondaryButtonLogin]} onPress={() => setAuthMode('login')}>
                      <Text style={[styles.secondaryButtonText, themeStyles.secondaryButtonText, styles.authSecondaryButtonTextLogin]}>Back to Login</Text>
                    </Pressable>
                  </>
                )}

                {authMode === 'forgot-verify' && (
                  <>
                    <View style={[styles.authDeliveryCard, { borderColor: palette.borderStrong, backgroundColor: palette.panelSoft }]}>
                      <Text style={[styles.infoText, themeStyles.infoText, { marginBottom: 6 }]}>
                        {`OTP sent to ${describePasswordResetChannels(passwordResetVerification)}`}
                      </Text>
                      {passwordResetVerification?.destinations?.whatsapp ? (
                        <Text style={{ color: palette.textStrong, fontSize: 14, fontWeight: '800' }}>
                          {passwordResetVerification.destinations.whatsapp}
                        </Text>
                      ) : null}
                      <Text style={{ color: palette.textSoft, fontSize: 13, marginTop: 4 }}>
                        {passwordResetVerification?.destinations?.email || passwordResetForm.email}
                      </Text>
                    </View>
                    <TextInput
                      style={[styles.input, themeStyles.input, styles.authOtpInput]}
                      keyboardType="number-pad"
                      maxLength={6}
                      placeholder="Enter 6-digit OTP"
                      placeholderTextColor={palette.muted}
                      value={passwordResetForm.otp}
                      onChangeText={(otp) => {
                        if (loginAlert) {
                          setLoginAlert(null);
                        }
                        setPasswordResetForm((current) => ({ ...current, otp }));
                      }}
                    />
                    <Pressable
                      style={[styles.primaryButton, styles.authPrimaryButtonLogin, busy ? styles.authPrimaryButtonDisabled : null]}
                      onPress={verifyPasswordResetOtp}
                      disabled={busy}
                    >
                      <Text style={[styles.primaryButtonText, styles.authPrimaryButtonTextLogin]}>{busy ? 'Verifying...' : 'Verify OTP'}</Text>
                    </Pressable>
                    {loginAlert ? (
                      <View style={styles.authErrorCard}>
                        <Ionicons name="alert-circle" size={18} color="#DC2626" />
                        <View style={styles.authErrorCopy}>
                          <Text style={styles.authErrorTitle}>{loginAlert.title}</Text>
                          {loginAlert.body ? <Text style={styles.authErrorBody}>{loginAlert.body}</Text> : null}
                        </View>
                      </View>
                    ) : null}
                    <Pressable
                      style={[styles.secondaryButton, themeStyles.secondaryButton, passwordResetVerification?.resend_available_in_seconds > 0 ? { opacity: 0.5 } : null]}
                      disabled={passwordResetVerification?.resend_available_in_seconds > 0 || busy}
                      onPress={resendPasswordResetOtp}
                    >
                      <Text style={[styles.secondaryButtonText, themeStyles.secondaryButtonText]}>
                        {passwordResetVerification?.resend_available_in_seconds > 0
                          ? `Resend in ${passwordResetVerification.resend_available_in_seconds}s`
                          : 'Resend OTP'}
                      </Text>
                    </Pressable>
                    <Pressable
                      style={[styles.secondaryButton, themeStyles.secondaryButton]}
                      onPress={() => {
                        setPasswordResetVerification(null);
                        setPasswordResetForm((current) => ({
                          ...current,
                          otp: '',
                          password: '',
                          password_confirmation: '',
                        }));
                        setAuthMode('forgot-request');
                      }}
                    >
                      <Text style={[styles.secondaryButtonText, themeStyles.secondaryButtonText]}>Change Email</Text>
                    </Pressable>
                  </>
                )}

                {authMode === 'forgot-change' && (
                  <>
                    <View style={styles.authPasswordWrap}>
                      <TextInput
                        style={[styles.input, themeStyles.input, styles.authPasswordInput, styles.authInputLogin]}
                        secureTextEntry={!showRegisterPassword}
                        placeholder="New Password"
                        placeholderTextColor="#94A3B8"
                        value={passwordResetForm.password}
                        onChangeText={(password) => {
                          if (loginAlert) {
                            setLoginAlert(null);
                          }
                          setPasswordResetForm((current) => ({ ...current, password }));
                        }}
                      />
                      <Pressable style={styles.authPasswordToggle} onPress={() => setShowRegisterPassword((current) => !current)}>
                        <Text style={styles.authPasswordToggleText}>{showRegisterPassword ? 'Hide' : 'Show'}</Text>
                      </Pressable>
                    </View>
                    <View style={styles.authPasswordWrap}>
                      <TextInput
                        style={[styles.input, themeStyles.input, styles.authPasswordInput, styles.authInputLogin]}
                        secureTextEntry={!showRegisterPasswordConfirmation}
                        placeholder="Confirm New Password"
                        placeholderTextColor="#94A3B8"
                        value={passwordResetForm.password_confirmation}
                        onChangeText={(password_confirmation) => {
                          if (loginAlert) {
                            setLoginAlert(null);
                          }
                          setPasswordResetForm((current) => ({ ...current, password_confirmation }));
                        }}
                      />
                      <Pressable style={styles.authPasswordToggle} onPress={() => setShowRegisterPasswordConfirmation((current) => !current)}>
                        <Text style={styles.authPasswordToggleText}>{showRegisterPasswordConfirmation ? 'Hide' : 'Show'}</Text>
                      </Pressable>
                    </View>
                    <Pressable
                      style={[styles.primaryButton, styles.authPrimaryButtonLogin, busy ? styles.authPrimaryButtonDisabled : null]}
                      onPress={resetPasswordWithOtp}
                      disabled={busy}
                    >
                      <Text style={[styles.primaryButtonText, styles.authPrimaryButtonTextLogin]}>{busy ? 'Resetting...' : 'Reset Password'}</Text>
                    </Pressable>
                    {loginAlert ? (
                      <View style={styles.authErrorCard}>
                        <Ionicons name="alert-circle" size={18} color="#DC2626" />
                        <View style={styles.authErrorCopy}>
                          <Text style={styles.authErrorTitle}>{loginAlert.title}</Text>
                          {loginAlert.body ? <Text style={styles.authErrorBody}>{loginAlert.body}</Text> : null}
                        </View>
                      </View>
                    ) : null}
                    <Pressable
                      style={[styles.secondaryButton, themeStyles.secondaryButton]}
                      onPress={() => {
                        setPasswordResetForm((current) => ({
                          ...current,
                          password: '',
                          password_confirmation: '',
                        }));
                        setAuthMode('forgot-verify');
                      }}
                    >
                      <Text style={[styles.secondaryButtonText, themeStyles.secondaryButtonText]}>Back to OTP</Text>
                    </Pressable>
                  </>
                )}

                {authMode === 'verify' && (
                  <>
                    <View style={[styles.authDeliveryCard, { borderColor: palette.borderStrong, backgroundColor: palette.panelSoft }]}>
                      <Text style={[styles.infoText, themeStyles.infoText, { marginBottom: 6 }]}>
                        OTP sent to your {registrationVerification?.channel === 'whatsapp' ? 'WhatsApp number' : 'email address'}
                      </Text>
                      <Text style={{ color: palette.textStrong, fontSize: 15, fontWeight: '800' }}>
                        {registrationVerification?.destination || 'Destination unavailable'}
                      </Text>
                    </View>
                    <TextInput
                      style={[styles.input, themeStyles.input, styles.authOtpInput]}
                      keyboardType="number-pad"
                      maxLength={6}
                      placeholder="Enter 6-digit OTP"
                      placeholderTextColor={palette.muted}
                      value={verificationForm.otp}
                      onChangeText={(otp) => setVerificationForm({ otp })}
                    />
                    <Pressable style={[styles.primaryButton, { backgroundColor: palette.accent }]} onPress={verifyRegistrationOtp}>
                      {busy ? <ActivityIndicator color="#fff" /> : <Text style={styles.primaryButtonText}>Verify & Create Account</Text>}
                    </Pressable>
                    <Pressable
                      style={[styles.secondaryButton, themeStyles.secondaryButton, registrationVerification?.resend_available_in_seconds > 0 ? { opacity: 0.5 } : null]}
                      disabled={registrationVerification?.resend_available_in_seconds > 0}
                      onPress={resendRegistrationOtp}
                    >
                      <Text style={[styles.secondaryButtonText, themeStyles.secondaryButtonText]}>
                        {registrationVerification?.resend_available_in_seconds > 0
                          ? `Resend in ${registrationVerification.resend_available_in_seconds}s`
                          : 'Resend OTP'}
                      </Text>
                    </Pressable>
                    <Pressable style={[styles.secondaryButton, themeStyles.secondaryButton]} onPress={() => switchToRegisterMode()}>
                      <Text style={[styles.secondaryButtonText, themeStyles.secondaryButtonText]}>Edit Details</Text>
                    </Pressable>
                  </>
                )}

                {!!message && <Text style={[styles.notice, themeStyles.notice]}>{message}</Text>}
              </View>
              </ScrollView>
            )
          ) : (
            <AppBootstrapLoadingState
              branding={currentBranding}
              errorMessage={bootstrapError}
              apiRootUrl={API_ROOT_URL}
              retrying={busy}
              onRetry={() => refreshBootstrap(tokenRef.current || token, { force: true }).catch(() => null)}
              onLogout={() => clearAuthenticatedLocalState({ nextMessage: 'Logged out successfully.' })}
            />
          )}
        </SafeAreaView>
      </View>
    );
  }
  return (
    <View style={styles.appRoot}>
      <StatusBar
        barStyle={statusBarConfig.barStyle}
        backgroundColor={Platform.OS === 'android' ? statusBarConfig.backgroundColor : undefined}
        translucent={false}
      />
      {Platform.OS === 'android' && insets.top > 0 ? (
        <View style={{ height: insets.top, backgroundColor: statusBarConfig.backgroundColor }} />
      ) : null}
      <SafeAreaView edges={['left', 'right', 'bottom']} style={[styles.safeArea, themeStyles.safeArea]}>

        {screen === 'home' && (
          <AppPageBannerNative
            title="Home"
            subtitle=""
            branding={currentBranding}
            tone="home"
            centeredTitle
            hideTitle
            leftContent={homeHeaderLeftContent}
            rightContent={homeHeaderRightContent}
            heightOverride={HEADER_H}
            titleFontSize={20}
            titleFontWeight="800"
            sideWidth={148}
            innerPaddingVertical={4}
            innerPaddingHorizontal={16}
            centerVerticalInset={4}
            marginBottomOverride={0}
          />
        )}

        {screen === 'community' && (
          <CommunityScreen
            branding={currentBranding}
            palette={palette}
            themeStyles={themeStyles}
            items={communityItems}
            pagination={communityPagination}
            loading={communityLoading}
            loadingMore={communityLoadingMore}
            error={communityError}
            query={communityQuery}
            setQuery={setCommunityQuery}
            filter={communityFilter}
            setFilter={setCommunityFilter}
            showSearch={communityShowSearch}
            setShowSearch={setCommunityShowSearch}
            showFilters={communityShowFilters}
            setShowFilters={setCommunityShowFilters}
            composerVisible={communityComposerVisible}
            setComposerVisible={setCommunityComposerVisible}
            onCloseComposer={closeCommunityComposer}
            composer={communityComposer}
            setComposer={setCommunityComposer}
            composerBusy={communityComposerBusy}
            editingDoubtId={communityEditingDoubtId}
            thread={communityThread}
            setThread={setCommunityThread}
            threadLoading={communityThreadLoading}
            threadSort={communityThreadSort}
            setThreadSort={setCommunityThreadSort}
            replyDraft={communityReplyDraft}
            setReplyDraft={setCommunityReplyDraft}
            replyBusy={communityReplyBusy}
            editingReplyId={communityEditingReplyId}
            onCancelReplyEdit={resetCommunityReplyDraft}
            onRetry={() => fetchCommunityFeed({ page: 1, append: false })}
            onLoadMore={loadMoreCommunity}
            onOpenThread={openCommunityThread}
            onPickComposerImage={() => pickCommunityImage('composer')}
            onPickReplyImage={() => pickCommunityImage('reply')}
            onSubmitDoubt={submitCommunityDoubt}
            onToggleUpvote={toggleCommunityVote}
            onToggleDownvote={(payload) => toggleCommunityVote({ ...payload, voteType: 'downvote' })}
            onToggleSolved={toggleCommunitySolved}
            onEditDoubt={startCommunityDoubtEdit}
            onDeleteDoubt={confirmDeleteCommunityDoubt}
            onReportDoubt={reportCommunityDoubtFromAppBody}
            onEditReply={startCommunityReplyEdit}
            onDeleteReply={confirmDeleteCommunityReply}
            onReportReply={reportCommunityReplyFromAppBody}
            viewerUserId={String(bootstrap?.user?.id || '')}
            blockedUsers={communityBlockedUsers}
            guidelinesVisible={communityGuidelinesVisible}
            setGuidelinesVisible={setCommunityGuidelinesVisible}
            onBlockUser={confirmBlockCommunityUser}
            onUnblockUser={unblockCommunityUser}
            onSubmitReply={submitCommunityReply}
            writeLocked={communityWriteLocked}
            onRequestWriteAccess={requestCommunityWriteAccess}
            bottomDockOffset={BOTTOM_NAV_H + 4 + insets.bottom}
          />
        )}

      {screen !== 'community' && (
      <ScrollView
        ref={scrollRef}
        contentContainerStyle={[
          styles.scrollContent,
          {
            paddingHorizontal: screen === 'home' ? homeHorizontalPadding : pageHorizontalPadding,
            paddingTop: screen === 'home' ? 0 : 0,
            paddingBottom: screen === 'home' ? homeBottomPadding : (screen === 'practice' ? mentorPageBottomPadding : (screen === 'mock' ? mockPageBottomPadding : (screen === 'profile' ? (125 + insets.bottom) : 136))),
            gap: screen === 'home' ? 10 : (screen === 'practice' ? 8 : (screen === 'mock' ? 10 : pageSectionGap)),
            width: '100%',
            maxWidth: screen === 'home'
              ? (homeShellMaxWidth || (isTablet ? 860 : undefined))
              : (isTablet ? 860 : undefined),
            alignSelf: 'center',
          },
        ]}
        showsVerticalScrollIndicator={false}
        scrollEventThrottle={16}
        onScroll={(event) => {
          if (screen === 'practice' && !practiceDetail) {
            setPracticeScrollY(event.nativeEvent.contentOffset.y);
          }
        }}
      >
        {screen === 'home' && (
          <View style={[styles.homeScreen, { gap: 10 }]}>
            <View>
              <ScrollView
                ref={homeBannerRef}
                horizontal
                pagingEnabled
                showsHorizontalScrollIndicator={false}
                snapToInterval={homeBannerSnapInterval}
                decelerationRate="fast"
                onTouchStart={() => setHomeBannerPaused(true)}
                onTouchEnd={() => setHomeBannerPaused(false)}
                onMomentumScrollEnd={(event) => {
                  const nextIndex = Math.round(event.nativeEvent.contentOffset.x / homeBannerSnapInterval);
                  setHomeBannerIndex(nextIndex);
                  setHomeBannerPaused(false);
                }}
                contentContainerStyle={styles.homeBannerTrack}
              >
                {resolvedHomeBanners.map((banner) => {
                  const bannerImageUrl = resolveApiAssetUrl(banner.image_url || '');
                  const isImageOnlyBanner = Boolean(banner?.image_only && bannerImageUrl);

                  return (
                    <Pressable
                      key={banner.id || banner.title}
                      style={({ pressed }) => [
                        styles.homePremiumAiCard,
                        homeBannerCardThemeStyle,
                        {
                          width: homeBannerWidth,
                          minHeight: AI_CARD_H,
                          height: AI_CARD_H,
                          maxHeight: AI_CARD_H,
                          borderRadius: 22,
                          paddingTop: isImageOnlyBanner ? 0 : 0.8,
                          paddingHorizontal: isImageOnlyBanner ? 0 : 14,
                          paddingBottom: isImageOnlyBanner ? 0 : 0.8,
                          overflow: 'hidden',
                        },
                        getCardPressState(pressed),
                      ]}
                      onPress={() => handleBannerPress(banner)}
                    >
                      {isImageOnlyBanner ? (
                        <Image
                          source={{ uri: bannerImageUrl }}
                          style={styles.homeBannerImageOnly}
                          resizeMode="cover"
                        />
                      ) : (
                        <>
                          {bannerImageUrl ? (
                            <>
                              <Image
                                source={{ uri: bannerImageUrl }}
                                style={styles.homeBannerImage}
                                resizeMode="cover"
                              />
                              <LinearGradient
                                colors={['rgba(15,23,42,0.76)', 'rgba(76,29,149,0.62)']}
                                start={{ x: 0, y: 0 }}
                                end={{ x: 1, y: 1 }}
                                style={styles.homeBannerImageOverlay}
                              />
                            </>
                          ) : null}
                          {(() => {
                            const heroFocusValue = banner.focus_value || banner.focus || focusLabel;
                            const heroTrendValue = banner.trend_value || banner.trend || trendLabel;

                            return (
                              <>
                                <View style={{ alignSelf: 'flex-start', marginBottom: 6 }}>
                                  <View style={styles.mentorCompactHeroBadge}>
                                    <Ionicons name="sparkles" size={11} color="#FFFFFF" />
                                    <Text style={styles.mentorCompactHeroBadgeText}>{banner.eyebrow || freeHome.eyebrow || 'AI Recommended'}</Text>
                                  </View>
                                </View>
                                <View style={[styles.homePremiumAiTop, { alignItems: 'flex-start', gap: 6 }]}>
                                  <View style={styles.homePremiumAiCopy}>
                                    <Text numberOfLines={2} style={[styles.homePremiumAiTitle, homeStrongTextColor, { fontSize: 18, lineHeight: 23 }]}>{banner.title || coachHeadline}</Text>
                                    <Text numberOfLines={2} style={[styles.homePremiumAiSubtitle, homeMutedTextColor, { fontSize: 11, lineHeight: 16, marginTop: 4 }]}>{banner.subtitle || coachSummary}</Text>
                                  </View>
                                  <View style={[styles.homePremiumTargetBox, { width: 70, height: 70, marginTop: 0 }]}>
                                    <MentorHeroArtNative size={70} containerStyle={styles.homePremiumTargetArtContainer} />
                                  </View>
                                </View>

                                <View style={[styles.homePremiumBadgeRow, { height: 30, minHeight: 30, marginTop: 'auto' }]}>
                                  <View style={[styles.homePremiumBadge, { backgroundColor: palette.panelSoft, height: 30, minHeight: 30, borderRadius: 10, paddingVertical: 0, paddingHorizontal: 6 }]}>
                                    <Text style={[styles.homePremiumBadgeText, homeStrongTextColor, { fontSize: homeBannerBadgeFontSize }]}>
                                      Focus:{' '}
                                      <Text style={[styles.homePremiumDanger, { fontSize: homeBannerBadgeFontSize }]}>{getHomeBadgeValue(heroFocusValue, 'Priority')}</Text>
                                    </Text>
                                  </View>
                                  <View style={[styles.homePremiumBadge, { backgroundColor: palette.panelSoft, height: 30, minHeight: 30, borderRadius: 10, paddingVertical: 0, paddingHorizontal: 6, marginLeft: 'auto' }]}>
                                    <Text style={[styles.homePremiumBadgeText, homeStrongTextColor, { fontSize: homeBannerBadgeFontSize, textAlign: 'right' }]}>
                                      Trend:{' '}
                                      <Text style={[styles.homePremiumSuccess, { fontSize: homeBannerBadgeFontSize }]}>{getHomeBadgeValue(heroTrendValue, 'Building')}</Text>
                                    </Text>
                                  </View>
                                </View>

                                <Pressable
                                  style={({ pressed }) => [styles.homePremiumPrimaryButtonWrap, getButtonPressState(pressed)]}
                                  onPress={() => handleBannerPress(banner)}
                                >
                                  <LinearGradient
                                    colors={['#7C3AED', '#9333EA', '#6D28D9']}
                                    start={{ x: 0, y: 0.5 }}
                                    end={{ x: 1, y: 0.5 }}
                                    style={[styles.homePremiumPrimaryCta, { height: 40, marginTop: 0, borderRadius: 12 }]}
                                  >
                                    <Text style={[styles.homePremiumPrimaryCtaText, { fontSize: 14 }]}>{banner.cta || coachPrimaryLabel || 'Improve Now'}</Text>
                                    <Ionicons name="arrow-forward-outline" size={16} color="#FFFFFF" />
                                  </LinearGradient>
                                </Pressable>
                              </>
                            );
                          })()}
                        </>
                      )}
                    </Pressable>
                  );
                })}
              </ScrollView>

              <View style={[styles.homePremiumDots, { height: DOTS_H, marginTop: 1, marginBottom: 0 }]}>
                {resolvedHomeBanners.map((banner, index) => (
                  <Pressable
                    key={banner.id || banner.title}
                    style={[
                      styles.homePremiumDot,
                      { backgroundColor: palette.borderStrong },
                      { width: 4, height: 4, borderRadius: 4 },
                      index === homeBannerIndex && styles.homePremiumDotActive,
                      index === homeBannerIndex && { width: 10, height: 4, borderRadius: 4, backgroundColor: palette.accent },
                    ]}
                    onPress={() => setHomeBannerIndex(index)}
                  />
                ))}
              </View>
            </View>

            <View style={[styles.homePremiumStatsRow, { gap: 8, height: STATS_H, maxHeight: STATS_H, marginTop: -7 }]}>
              {homeStatsCards.map((card) => (
                <View
                  key={card.key}
                  style={[
                    styles.homePremiumStatCard,
                    homeSurfaceCardThemeStyle,
                    {
                      width: homeStatsCardWidth,
                      height: STATS_H,
                      minHeight: STATS_H,
                      maxHeight: STATS_H,
                      padding: homeStatCardPadding,
                      borderRadius: 18,
                      position: 'relative',
                      overflow: 'hidden',
                    },
                  ]}
                >
                  <View style={styles.homePremiumStatCardContent}>
                    <View>
                      <View style={styles.homePremiumStatTopRow}>
                        <View style={[styles.homePremiumStatIcon, { width: 26, height: 26, borderRadius: 8, backgroundColor: palette.accentSoft }]}>
                          <Ionicons name={card.icon} size={14} color={palette.accent} />
                        </View>
                        <View style={[styles.homePremiumRingWrap, { width: homeRingSize, height: homeRingSize }]}>
                          <HomePremiumProgressRing
                            progress={card.progress}
                            tone={card.tone}
                            valueText={card.key === 'streak' ? `${streakDays}` : card.value}
                            valueSubtext={card.key === 'streak' ? formatStreakLabel(streakDays) : ''}
                            size={homeRingSize}
                            valueFontSize={card.key === 'streak' ? Math.max(homeRingFontSize - 1, 10) : homeRingFontSize}
                            valueSecondaryFontSize={card.key === 'streak' ? Math.max(homeRingFontSize - 2, 9) : null}
                            strokeWidth={4}
                          />
                        </View>
                      </View>
                      <View style={styles.homePremiumStatLabelWrap}>
                        <Text
                          numberOfLines={1}
                          adjustsFontSizeToFit
                          minimumFontScale={0.8}
                          style={[styles.homePremiumStatLabel, homeMutedTextColor, { fontSize: homeStatLabelFontSize, marginTop: 0, paddingRight: 0, width: '100%', textAlign: 'left', lineHeight: 14 }]}
                        >
                          {card.metricLabel}
                        </Text>
                      </View>
                    </View>
                    <View style={styles.homePremiumStatMetaBlock}>
                      <View
                        style={[
                          styles.homePremiumStatusPill,
                          {
                            height: homeStatStatusHeight,
                            paddingHorizontal: homeStatStatusPaddingHorizontal,
                            paddingVertical: 0,
                            marginTop: 0,
                            alignSelf: 'flex-start',
                            maxWidth: '100%',
                          },
                          card.tone === 'danger'
                            ? styles.homePremiumStatusDanger
                            : card.tone === 'success'
                              ? styles.homePremiumStatusSuccess
                              : styles.homePremiumStatusWarning,
                        ]}
                      >
                        <Text
                          numberOfLines={1}
                          adjustsFontSizeToFit
                          minimumFontScale={0.78}
                          style={[
                            styles.homePremiumStatusText,
                            { fontSize: homeStatStatusFontSize },
                            card.tone === 'danger'
                              ? styles.homePremiumStatusDangerText
                              : card.tone === 'success'
                                ? styles.homePremiumStatusSuccessText
                                : styles.homePremiumStatusWarningText,
                          ]}
                        >
                          {card.statusLabel}
                        </Text>
                      </View>
                        <Text
                          numberOfLines={1}
                          adjustsFontSizeToFit
                          minimumFontScale={0.88}
                          style={[styles.homePremiumStatFooter, homeMutedTextColor, { fontSize: homeStatFooterFontSize, lineHeight: homeStatFooterLineHeight, marginTop: 3, textAlign: 'left', width: '100%' }]}
                        >
                          {card.footer}
                        </Text>
                    </View>
                  </View>
                </View>
              ))}
            </View>

            <View style={[styles.homePremiumMockCard, homeSurfaceCardThemeStyle, { height: MOCK_H, maxHeight: MOCK_H, padding: 12, borderRadius: 20, marginTop: 0, justifyContent: 'space-between' }]}>
              <View style={[styles.homePremiumMockTop, { gap: 10 }]}>
                <View style={[styles.homePremiumMockIcon, { width: 44, height: 44, borderRadius: 14 }]}>
                  <Ionicons name="clipboard-outline" size={22} color="#FFFFFF" />
                </View>
                <View style={{ flex: 1 }}>
                  <Text numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.9} style={[styles.homePremiumSectionTitle, homeStrongTextColor, { fontSize: 16, lineHeight: 19 }]}>
                    {freeModeEnabled ? 'Weekly Full Mock' : (homePrimaryMock?.title || 'Full Mock Test')}
                  </Text>
                  <Text numberOfLines={1} style={[styles.homePremiumMuted, homeMutedTextColor, { fontSize: 11, lineHeight: 14 }]}>
                    {homePrimaryMockMeta || (freeModeEnabled ? (freeMockExperience.limit_note || '1 weekly full mock available') : '100 Questions | 90 mins')}
                  </Text>
                  <Text numberOfLines={2} style={[styles.homePremiumMockSubtitle, homeMutedTextColor, { fontSize: 11, lineHeight: 14, marginTop: 4 }]}>
                    {recentMockAverage > 0
                      ? `Recent mock average: ${recentMockAverage}%`
                      : (freeModeEnabled
                        ? (freeMockExperience.subtitle || 'Use your weekly full mock carefully.')
                        : 'Simulate the real exam environment and track your performance.')}
                  </Text>
                </View>
                <View style={[styles.homePremiumMockIllustration, { width: 38, height: 38 }]}>
                  <Ionicons name="document-text-outline" size={28} color="#2563EB" />
                </View>
              </View>
              <Pressable
                style={({ pressed }) => [styles.homePremiumPrimaryButtonWrap, getButtonPressState(pressed)]}
                onPress={() => homePrimaryMock ? handleMockItemAction(homePrimaryMock) : openHomeMock()}
              >
                <LinearGradient
                  colors={['#3B82F6', '#2563EB']}
                  start={{ x: 0, y: 0.5 }}
                  end={{ x: 1, y: 0.5 }}
                  style={[styles.homePremiumMockCta, { height: 38, marginTop: 8, borderRadius: 10 }]}
                >
                  <Text style={[styles.homePremiumMockCtaText, { fontSize: 13 }]}>{homePrimaryMockCtaLabel}</Text>
                  <Ionicons name="play-outline" size={14} color="#FFFFFF" />
                </LinearGradient>
              </Pressable>
            </View>

            <View style={[styles.homePremiumSectionHeader, { marginTop: 0, marginBottom: 0, height: SECTION_HEADER_H }]}>
              <Text style={[styles.homePremiumSectionTitle, homeStrongTextColor, { fontSize: 18, lineHeight: 22 }]}>Exam Categories</Text>
              {normalizedExamCategories.length > 1 ? (
                <Pressable onPress={openHomeMock}>
                  <Text style={[styles.homePremiumViewAll, { color: palette.accent, fontSize: 13 }]}>View All</Text>
                </Pressable>
              ) : null}
            </View>

            {homePrimaryExamCategory ? (
              <Pressable
                style={({ pressed }) => [styles.homePremiumExamCard, homeSurfaceCardThemeStyle, { height: EXAM_CARD_H, minHeight: EXAM_CARD_H, paddingHorizontal: 12, paddingVertical: 0, borderRadius: 18 }, getCardPressState(pressed)]}
                onPress={() => handleHomeCategoryPress(homePrimaryExamCategory)}
              >
                <View style={[styles.homePremiumExamIcon, { width: 42, height: 42, borderRadius: 13, backgroundColor: palette.accentSoft }]}>
                  <Ionicons name={homePrimaryExamCategory.icon || 'briefcase-outline'} size={21} color={palette.accent} />
                </View>
                <View style={{ flex: 1 }}>
                  <Text numberOfLines={1} style={[styles.homePremiumExamTitle, homeStrongTextColor, { fontSize: 15 }]}>{homePrimaryExamCategory.title}</Text>
                  <Text numberOfLines={1} style={[styles.homePremiumMuted, homeMutedTextColor, { fontSize: 11, lineHeight: 13, marginTop: 1 }]}>{homePrimaryExamCategory.status || 'Exam category available'}</Text>
                  {homePrimaryExamCategory.is_current ? (
                    <View style={[styles.homePremiumCurrentBadge, { backgroundColor: palette.accentSoft, marginTop: 4, height: 18, paddingHorizontal: 7, paddingVertical: 0, justifyContent: 'center' }]}>
                      <Text style={[styles.homePremiumCurrentBadgeText, { color: palette.accent, fontSize: 9 }]}>Current Exam</Text>
                    </View>
                  ) : null}
                </View>
                <View style={[styles.homePremiumArrowCircle, { width: 32, height: 32, backgroundColor: palette.panelSoft }]}>
                  <Ionicons name="chevron-forward-outline" size={16} color={palette.textSoft} />
                </View>
              </Pressable>
            ) : (
              <View style={[styles.homePremiumEmptyCard, { backgroundColor: palette.panel, borderColor: palette.borderStrong }]}>
                <Text style={[styles.homePremiumEmptyTitle, homeStrongTextColor]}>Exam categories will appear here</Text>
              </View>
            )}

            <Pressable
              style={({ pressed }) => [styles.homePremiumReferBanner, homeSurfaceCardThemeStyle, { height: REFER_H, maxHeight: REFER_H, padding: 10, borderRadius: 18, marginTop: 0, marginBottom: 22 }, getCardPressState(pressed)]}
              onPress={handleHomeReferralInvite}
            >
              <Text style={[styles.homePremiumReferEmoji, { fontSize: 30 }]}>🎁</Text>
              <View style={{ flex: 1 }}>
                <Text style={[styles.homePremiumReferTitle, homeStrongTextColor, { fontSize: 14 }]}>Refer &amp; Earn</Text>
                <Text numberOfLines={2} style={[styles.homePremiumMuted, homeMutedTextColor, { fontSize: 10.5, lineHeight: 13, marginTop: 1 }]}>Invite friends and earn AI coins + premium rewards.</Text>
              </View>
              <View style={[styles.homePremiumInviteBtn, { backgroundColor: palette.accent, minHeight: 34, height: 34, width: 122, paddingHorizontal: 12 }]}>
                <Text style={[styles.homePremiumInviteText, { fontSize: 11.5 }]}>Invite Friends</Text>
                <Ionicons name="chevron-forward-outline" size={13} color="#FFFFFF" />
              </View>
            </Pressable>
          </View>
        )}

        {screen === 'practice' && (
          <>
            {practiceDetail ? (
              <MentorSubjectScreen
                detail={practiceDetail}
                busy={busy}
                onBack={closePracticeDetail}
                onStart={(payload) => payload && startPractice(payload)}
                branding={currentBranding}
              />
            ) : freeModeEnabled ? (
              <View style={{ position: 'relative' }}>
                <AppPageBannerNative
                  title="Mentor"
                  subtitle="Premium AI guidance is locked in Free Mode"
                  branding={currentBranding}
                  tone="mentor"
                  rightContent={<HeaderThemeToggleButton />}
                  bleed
                  bleedInset={pageHorizontalPadding}
                  subtitleLines={1}
                  icon="lock-closed-outline"
                />
                <View style={{
                  borderRadius: 24,
                  padding: 20,
                  backgroundColor: palette.panel,
                  borderWidth: 1,
                  borderColor: palette.borderStrong,
                  shadowColor: palette.textStrong,
                  shadowOpacity: 0.08,
                  shadowRadius: 18,
                  shadowOffset: { width: 0, height: 10 },
                  elevation: 3,
                }}>
                  <View style={{ alignItems: 'center' }}>
                    <View style={{ width: 60, height: 60, borderRadius: 30, alignItems: 'center', justifyContent: 'center', backgroundColor: '#ede9fe' }}>
                      <Ionicons name="lock-closed-outline" size={24} color="#311A8B" />
                    </View>
                    <Text style={{ marginTop: 16, fontSize: 24, fontWeight: '800', textAlign: 'center', color: palette.textStrong }}>
                      {freeMentor.title || 'AI Mentor is available in Premium'}
                    </Text>
                    <Text style={{ marginTop: 10, fontSize: 14, lineHeight: 22, textAlign: 'center', color: palette.textSoft }}>
                      {freeMentor.subtitle || 'Manage your plan to access weak-topic guidance, smart practice sets, coverage-gap recovery, and personalized AI recommendations.'}
                    </Text>
                  </View>
                  <View style={{ marginTop: 18, gap: 10 }}>
                    {(freeMentor.benefits || []).map((item) => (
                      <View key={item} style={{ flexDirection: 'row', gap: 12, alignItems: 'flex-start', padding: 14, borderRadius: 18, backgroundColor: palette.panelSoft, borderWidth: 1, borderColor: palette.border }}>
                        <View style={{ width: 26, height: 26, borderRadius: 13, alignItems: 'center', justifyContent: 'center', backgroundColor: palette.accentSoft }}>
                          <Ionicons name="sparkles-outline" size={14} color={palette.accent} />
                        </View>
                        <Text style={{ flex: 1, color: palette.textStrong, fontSize: 14, lineHeight: 22 }}>{item}</Text>
                      </View>
                    ))}
                  </View>
                  <View style={{ marginTop: 18, gap: 10 }}>
                    <Pressable style={({ pressed }) => [styles.primaryButton, getButtonPressState(pressed)]} onPress={() => openUpgrade(freeModeExperience?.upgrade_notice)}>
                      <Text style={styles.primaryButtonText}>{freeMentor.primary_cta?.label || 'Manage Plan'}</Text>
                    </Pressable>
                    <Pressable
                      style={({ pressed }) => [
                        styles.secondaryButton,
                        themeStyles.secondaryButton,
                        getButtonPressState(pressed),
                      ]}
                      onPress={() => {
                        if (freeMentor.secondary_cta?.action_type === 'practice' && freeMentor.secondary_cta?.payload) {
                          startPractice(freeMentor.secondary_cta.payload);
                          return;
                        }
                        openUpgrade(freeModeExperience?.upgrade_notice);
                      }}
                    >
                      <Text style={[styles.secondaryButtonText, themeStyles.secondaryButtonText]}>
                        {freeMentor.secondary_cta?.label || 'Go to Free Practice'}
                      </Text>
                    </Pressable>
                  </View>
                </View>
              </View>
            ) : (
              <View style={{ position: 'relative' }}>
                <View style={mentorLocked ? { opacity: 0.38 } : null} pointerEvents={mentorLocked ? 'none' : 'auto'}>
                  <MentorScreenNative
                    branding={currentBranding}
                    busy={busy}
                    headerLeftContent={mentorHeaderLeftContent}
                    headerCenterContent={mentorHeaderCenterContent}
                    headerRightContent={mentorHeaderRightContent}
                    heroCards={resolvedMentorHeroCards}
                    heroTitle={mentorHeroDisplayTitle}
                    heroTopic={mentorHeroDisplayTopic}
                    heroTag={mentorHeroDisplayTag}
                    heroQuestionCount={mentorHeroQuestionCount}
                    heroFocusText={mentorHeroFocusText}
                    heroProgress={mentorHeroProgress}
                    heroProgressDisplay={mentorHeroProgressDisplay}
                    heroProgressCaption={mentorHeroProgressCaption}
                    heroPayload={heroPracticePayload}
                    smartCoverageCount={mentorSmartCoverageCount}
                    smartWeakCount={mentorSmartWeakCount}
                    smartQuestionCount={mentorSmartQuestionCount}
                    smartDisplayMeta={mentorSmartDisplayMeta}
                    smartDescription={mentorSmartDescription}
                    smartCta={mentorSmartCta}
                    smartPayload={mentorSmartCard.payload}
                    discoveryTopics={mentorDiscoveryTopics}
                    discoveryQuestionCount={mentorDiscoveryQuestionCount}
                    discoveryUnlockedCount={mentorDiscoveryUnlockedCount}
                    discoveryPayload={mentorDiscoveryCard.payload}
                    coverageTopics={mentorCoverageTopics}
                    coverageQuestionCount={mentorCoverageQuestionCount}
                    showCoverageGapSuccess={mentorShowCoverageGapSuccess}
                    coveragePayload={mentorCoverageCard.payload}
                    subjectCards={orderedMentorSubjectCards}
                    onStart={(payload) => payload && startPractice(payload)}
                    onOpenSubject={openPracticeDetail}
                  />
                </View>
                {mentorLocked && diagnosticCard ? (
                  <View pointerEvents="box-none" style={{ position: 'absolute', inset: 0, justifyContent: 'flex-start', alignItems: 'center', paddingTop: 24, paddingHorizontal: 16, paddingBottom: 16 }}>
                    <BlurView intensity={32} tint={theme === 'dark' ? 'dark' : 'light'} style={StyleSheet.absoluteFillObject} />
                    <View pointerEvents="none" style={{ position: 'absolute', inset: 0, backgroundColor: theme === 'dark' ? 'rgba(15,23,42,0.22)' : 'rgba(248,250,252,0.28)' }} />
                    <View style={{ width: '100%', maxWidth: 420, borderRadius: 24, padding: 18, backgroundColor: 'rgba(255,255,255,0.92)', borderWidth: 1, borderColor: '#dbe4f0', shadowColor: '#0f172a', shadowOpacity: 0.14, shadowRadius: 24, shadowOffset: { width: 0, height: 10 }, elevation: 5 }}>
                      <View style={{ alignItems: 'center' }}>
                        <View style={{ width: 56, height: 56, borderRadius: 28, alignItems: 'center', justifyContent: 'center', backgroundColor: '#ede9fe' }}>
                          <Ionicons name="lock-closed-outline" size={24} color="#311A8B" />
                        </View>
                        <Text style={{ marginTop: 14, fontSize: 22, fontWeight: '800', color: '#1e293b' }}>{mentorLock.title || 'Take Diagnostic Mock'}</Text>
                        <Text style={{ marginTop: 8, fontSize: 14, lineHeight: 22, textAlign: 'center', color: '#64748b' }}>
                          {mentorLock.subtitle || 'Mentor unlocks after your diagnostic baseline. Finish all 40 questions to activate weak-topic guidance.'}
                        </Text>
                      </View>
                      <View style={{ marginTop: 16, borderRadius: 18, padding: 14, borderWidth: 1, borderColor: '#dbe4f0', backgroundColor: '#f8fafc' }}>
                        <Text style={{ fontSize: 16, fontWeight: '700', color: '#1e293b' }}>{diagnosticCard.title}</Text>
                        <Text style={{ marginTop: 4, fontSize: 13, color: '#64748b' }}>{diagnosticCard.meta}</Text>
                      </View>
                      <Pressable style={({ pressed }) => [{ marginTop: 16, height: 48, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: '#311A8B' }, getButtonPressState(pressed)]} onPress={() => handleMockItemAction(diagnosticCard)}>
                        <Text style={{ color: '#ffffff', fontSize: 15, fontWeight: '800' }}>{mentorLock.cta || diagnosticCard.cta_label || 'Start Diagnostic'}</Text>
                      </Pressable>
                    </View>
                  </View>
                ) : null}
              </View>
            )}
          </>
        )}

        {screen === 'mock' && (
          <>
            <AppPageBannerNative
              title="Mock Test"
              subtitle=""
              branding={currentBranding}
              tone="mock"
              centeredTitle
              leftContent={mockHeaderLeftContent}
              rightContent={mockHeaderRightContent}
              heightOverride={46}
              titleFontSize={20}
              titleFontWeight="800"
              sideWidth={148}
              innerPaddingVertical={4}
              innerPaddingHorizontal={16}
              centerVerticalInset={4}
              marginBottomOverride={0}
              bleed
              bleedInset={pageHorizontalPadding}
            />

            {!isMockSubscreen && (
              <MockCenterCompactOverview
                heroItem={mockHeroItem}
                fullMocks={resolvedFullMocks}
                previousAttempts={resolvedPreviousAttempts}
                freeModeEnabled={freeModeEnabled}
                freeMockExperience={freeMockExperience}
                mockSearchQuery={mockSearchQuery}
                setMockSearchQuery={setMockSearchQuery}
                onTypeSelect={(viewKey) => {
                  if (freeModeEnabled && viewKey !== (freeMockExperience.allowed_view || 'full')) {
                    setToastMessage(freeMockExperience.locked_message || 'This test type is locked in free mode.');
                    return;
                  }
                  setMockView(viewKey);
                }}
                onHeroPress={(item) => handleMockItemAction(item, item?.action_type === 'submitted_mock' ? 'result' : null)}
                onAiAnalysis={() => setToastMessage('Test attempt will be available soon')}
                onAttemptPress={(item) => handleMockItemAction(item, item?.action_type === 'submitted_mock' ? 'result' : null)}
                onViewAllAttempts={() => setMockView('attempts')}
              />
            )}

            {isMockSubscreen ? (
              <>
                <View style={styles.searchRow}>
                  <Pressable style={({ pressed }) => [styles.mockListBackButton, themeStyles.backButton, getButtonPressState(pressed)]} onPress={() => setMockView('overview')}>
                    <Ionicons name="chevron-back-outline" size={18} color={palette.textStrong} />
                    <Text style={[styles.mockListBackButtonText, themeStyles.backButtonText]}>Back</Text>
                  </Pressable>
                  <View style={styles.mockListSearchWrap}>
                    <Ionicons name="search-outline" size={18} color={palette.muted} style={styles.mockListSearchLeadingIcon} />
                    <TextInput
                      style={[styles.mockListSearchInput, themeStyles.searchInput]}
                      placeholder="Search Tests..."
                      placeholderTextColor={palette.muted}
                      value={mockSearchQuery}
                      onChangeText={setMockSearchQuery}
                    />
                  </View>
                </View>
                {isLockedFreeMockView ? (
              <View style={{
                borderRadius: 24,
                padding: 20,
                backgroundColor: palette.panel,
                borderWidth: 1,
                borderColor: palette.borderStrong,
                alignItems: 'center',
              }}>
                <View style={{ width: 58, height: 58, borderRadius: 29, alignItems: 'center', justifyContent: 'center', backgroundColor: '#ede9fe' }}>
                  <Ionicons name="lock-closed-outline" size={24} color="#311A8B" />
                </View>
                <Text style={{ marginTop: 16, color: palette.textStrong, fontSize: 22, fontWeight: '800', textAlign: 'center' }}>
                  This test lane is locked in Free Mode
                </Text>
                <Text style={{ marginTop: 8, color: palette.textSoft, fontSize: 14, lineHeight: 22, textAlign: 'center' }}>
                  {freeMockExperience.locked_message || 'Subject, topic, and PYQ tests are locked in free mode. Manage your plan to access them.'}
                </Text>
                <View style={{ width: '100%', marginTop: 18, gap: 10 }}>
                  <Pressable style={({ pressed }) => [styles.primaryButton, getButtonPressState(pressed)]} onPress={() => openUpgrade(freeModeExperience?.upgrade_notice)}>
                    <Text style={styles.primaryButtonText}>{freeMockExperience.upgrade_cta?.label || 'Manage Plan'}</Text>
                  </Pressable>
                  <Pressable style={({ pressed }) => [styles.secondaryButton, themeStyles.secondaryButton, getButtonPressState(pressed)]} onPress={() => setMockView('full')}>
                    <Text style={[styles.secondaryButtonText, themeStyles.secondaryButtonText]}>Open Full Mock</Text>
                  </Pressable>
                </View>
              </View>
                ) : (
              <MockCenterContent
                branding={currentBranding}
                mockView={mockView}
                setMockView={setMockView}
                mockSearchQuery={mockSearchQuery}
                subjectFilter={subjectFilter}
                setSubjectFilter={setSubjectFilter}
                topicFilter={topicFilter}
                setTopicFilter={setTopicFilter}
                previousAttempts={resolvedPreviousAttempts}
                fullMocks={resolvedFullMocks}
                aiMockCard={aiMockCard}
                subjectGroups={resolvedSubjectGroups}
                topicGroups={resolvedTopicGroups}
                pyqMocks={resolvedPyqMocks}
                onStartTest={handleMockItemAction}
                onGenerateAiMock={generateAiMock}
                onOpenUpgrade={openUpgrade}
                onAiAnalysis={() => setToastMessage('Test attempt will be available soon')}
              />
                )}
              </>
            ) : null}
          </>
        )}

        {screen === 'revision' && (
          <Card title="Revision Queue">
            <Text style={[styles.copy, themeStyles.copy]}>{revisionQueue.length} items are ready right now.</Text>
            {revisionQueue.map((item) => (
              <View key={item.id} style={[styles.queueItem, themeStyles.queueItem]}>
                <Text style={[styles.queueTitle, themeStyles.queueTitle]}>{item.subject} • {item.topic}</Text>
                <Text style={[styles.queueMeta, themeStyles.queueMeta]}>{item.source} • {item.estimated_time}</Text>
              </View>
            ))}
            {!!revisionIds.length && (
              <Pressable
                style={styles.primaryButton}
                onPress={() => startPractice({
                  exam_id: catalog.exam_id,
                  mode: 'revision',
                  question_ids: revisionIds,
                  question_count: revisionIds.length,
                })}
              >
                <Text style={styles.primaryButtonText}>Start Revision Sprint</Text>
              </Pressable>
            )}
          </Card>
        )}

        {screen === 'community' && (
          <>
            <Card title="Community Pulse">
              <Text style={[styles.copy, themeStyles.copy]}>Readiness band: {readiness.band || 'Building'}</Text>
              <View style={styles.grid}>
                <Metric label="Circles" value="4" />
                <Metric label="Daily Streak" value={`${overview.streak || 0}d`} />
                <Metric label="AI Coins" value={`${referral.coins || 0}`} />
                <Metric label="Rank Band" value={readiness.band || 'Building'} />
              </View>
            </Card>

            <Card title="Study Circles">
              {subjectSummaries.slice(0, 4).map((subject, index) => (
                <View key={subject.id} style={[styles.progressRow, themeStyles.progressRow]}>
                  <View style={{ flex: 1 }}>
                    <Text style={[styles.queueTitle, themeStyles.queueTitle]}>{subject.name} Circle</Text>
                    <Text style={[styles.queueMeta, themeStyles.queueMeta]}>{subject.attempts} attempts • {subject.mastery}</Text>
                  </View>
                  <Text style={[styles.metricValue, themeStyles.metricValue]}>{180 + (index * 37)}</Text>
                </View>
              ))}
            </Card>

            <Card title="Shareable Milestones">
              {milestones.map((milestone) => (
                <View key={milestone.title} style={[styles.progressRow, themeStyles.progressRow]}>
                  <View style={{ flex: 1 }}>
                    <Text style={[styles.queueTitle, themeStyles.queueTitle]}>{milestone.title}</Text>
                    <Text style={[styles.queueMeta, themeStyles.queueMeta]}>{milestone.done ? 'Ready to share with your batch' : 'Keep pushing to unlock this badge'}</Text>
                  </View>
                  <Text style={[styles.metricValue, themeStyles.metricValue]}>{milestone.done ? 'Live' : 'Soon'}</Text>
                </View>
              ))}
            </Card>
          </>
        )}

        {screen === 'profile' && (
          <ProfileScreen
            bootstrap={bootstrap}
            busy={busy}
            onSaveProfile={saveStudentProfile}
            onVerifyProfileUpdate={verifyStudentProfileUpdate}
            onResendProfileUpdateOtp={resendStudentProfileUpdateOtp}
            onChangePassword={updateStudentPassword}
            onDeleteAccount={deleteStudentAccount}
            onWithdrawDeleteAccount={withdrawStudentAccountDeletion}
            onLogout={logoutStudent}
            onOpenUpgrade={openUpgrade}
            onToast={setToastMessage}
            onShowPermissionPrompt={openPermissionPrompt}
            onOpenAppPermissions={openAppPermissionsManager}
            onSyncAppPermissions={syncAppPermissionStatuses}
            branding={currentBranding}
          />
        )}
      </ScrollView>
      )}

      <View
        style={[
          styles.tabBar,
          themeStyles.tabBar,
          {
            left: 14,
            right: 14,
            bottom: 8 + insets.bottom,
            height: BOTTOM_NAV_H,
            minHeight: BOTTOM_NAV_H,
            borderRadius: 24,
            paddingVertical: 10,
            paddingHorizontal: 6,
            zIndex: 40,
          },
        ]}
      >
        {tabs.map(([key, label, icon]) => {
          const active = screen === key;
          return (
            <Pressable
              key={key}
              style={[
                styles.tabButton,
                active && styles.tabButtonActive,
                { minHeight: 50, height: 50, paddingVertical: 4, borderRadius: 18, width: active ? 52 : undefined },
              ]}
              onPress={() => {
                setScreen(key);
                if (key === 'mock') {
                  setMockView('overview');
                }
              }}
            >
              <Ionicons name={icon} size={19} color={active ? '#311A8B' : palette.muted} />
              <Text
                numberOfLines={1}
                style={[
                  styles.tabLabel,
                  themeStyles.tabLabel,
                  active && styles.tabLabelActive,
                  { fontSize: 10.5, lineHeight: 12 },
                ]}
              >
                {label}
              </Text>
              {active ? (
                <View style={{ marginTop: 2, width: 18, height: 2, borderRadius: 999, backgroundColor: '#311A8B' }} />
              ) : null}
            </Pressable>
          );
        })}
      </View>

      {!practiceSession && screen !== 'community' && (
        <Animated.View
          pointerEvents="box-none"
          style={[
            styles.viniFabPulseWrap,
            {
              bottom: homeFabBottomOffset,
              right: 16,
              zIndex: 30,
              transform: [{
                translateY: -2,
              }, {
                scale: viniPulse.interpolate({
                  inputRange: [0, 1],
                  outputRange: [1, 1.04],
                }),
              }],
            },
          ]}
        >
          <Pressable
            style={({ pressed }) => [
              styles.viniFab,
              { minHeight: 0, height: 'auto', minWidth: 0, width: 'auto', paddingHorizontal: 4, paddingVertical: 4 },
              getButtonPressState(pressed),
            ]}
            onPress={() => setViniVisible(true)}
          >
            <LinearGradient
              colors={['#7C3AED', '#3B82F6', '#06B6D4']}
              start={{ x: 0, y: 0 }}
              end={{ x: 1, y: 1 }}
              style={styles.viniFabGradient}
            />
            <View pointerEvents="none" style={styles.viniFabHighlight} />
            <View style={styles.viniFabContent}>
              <Ionicons name="sparkles" size={15} color="#ffffff" />
              <Text style={[styles.viniFabText, { fontSize: 13 }]}>Ask Vini</Text>
            </View>
          </Pressable>
        </Animated.View>
      )}

      <Modal visible={practiceSessionVisible} animationType="slide" onRequestClose={closePracticeSessionShell}>
        <SafeAreaView style={[styles.modalShell, themeStyles.modalShell]}>
          <View style={{ flex: 1, paddingHorizontal: 16, paddingTop: 0, paddingBottom: 0, justifyContent: 'flex-start' }}>
            <View style={[styles.questionCard, themeStyles.questionCard, { paddingTop: 12, paddingBottom: 12, paddingHorizontal: 16, borderRadius: 20 }]}>
              {practiceSessionLoading ? (
                <>
                  <Text style={[styles.title, themeStyles.title, { marginBottom: 0, fontSize: 20, lineHeight: 26 }]}>Practice Session</Text>
                  <Text style={[styles.copy, themeStyles.copy, { marginTop: 6 }]}>Your practice set is opening.</Text>
                </>
              ) : practiceSessionError ? (
                <>
                  <Text style={[styles.title, themeStyles.title, { marginBottom: 0, fontSize: 20, lineHeight: 26 }]}>Practice Session</Text>
                  <Text style={[styles.copy, themeStyles.copy, { marginTop: 6 }]}>Practice session could not be opened.</Text>
                </>
              ) : currentQuestion ? (
                <>
                  <View style={{ flexDirection: 'row', alignItems: 'flex-start', justifyContent: 'space-between', gap: 12 }}>
                    <Text style={[styles.title, themeStyles.title, { flex: 1, marginBottom: 0, fontSize: 20, lineHeight: 26 }]}>Practice Session</Text>
                    <Text style={[styles.queueMeta, themeStyles.queueMeta, { marginTop: 2, fontSize: 11.5, textAlign: 'right' }]}>
                      Question {(practiceSession?.session_questions || []).findIndex((item) => item.id === currentQuestion.id) + 1} of {(practiceSession?.session_questions || []).length}
                    </Text>
                  </View>
                  <Text style={[styles.queueMeta, themeStyles.queueMeta, { marginTop: 2, fontSize: 11.5 }]}>
                    {currentQuestion.question.subject?.name} • {currentQuestion.question.topic?.name}
                  </Text>
                </>
              ) : (
                <>
                  <Text style={[styles.title, themeStyles.title, { marginBottom: 0, fontSize: 20, lineHeight: 26 }]}>Practice Session</Text>
                  <Text style={[styles.copy, themeStyles.copy, { marginTop: 6 }]}>All questions in this session are already processed.</Text>
                </>
              )}
            </View>

            {practiceSessionLoading ? (
              <View style={{ flex: 1, marginTop: 0, borderRadius: 24, paddingHorizontal: 20, paddingVertical: 24, backgroundColor: palette.panel, borderWidth: 1, borderColor: palette.borderStrong, justifyContent: 'center', alignItems: 'center', gap: 12 }}>
                <ActivityIndicator size="large" color={palette.accent} />
                <Text style={{ color: palette.textStrong, fontSize: 18, fontWeight: '800', textAlign: 'center' }}>Preparing Practice Session</Text>
                <Text style={{ color: palette.textSoft, fontSize: 13.5, lineHeight: 20, textAlign: 'center' }}>Questions load ho rahe hain. Aap is screen ko band bhi kar sakte hain.</Text>
                <Pressable
                  style={({ pressed }) => [{ marginTop: 8, minWidth: 120, height: 42, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: palette.panelAlt, borderWidth: 1, borderColor: palette.borderStrong }, getButtonPressState(pressed)]}
                  onPress={closePracticeSessionShell}
                >
                  <Text style={{ color: palette.textStrong, fontSize: 13, fontWeight: '700' }}>Cancel</Text>
                </Pressable>
              </View>
            ) : practiceSessionError ? (
              <View style={{ flex: 1, marginTop: 0, borderRadius: 24, paddingHorizontal: 20, paddingVertical: 24, backgroundColor: palette.panel, borderWidth: 1, borderColor: palette.borderStrong, justifyContent: 'center', alignItems: 'center', gap: 12 }}>
                <Ionicons name="alert-circle-outline" size={34} color="#ef4444" />
                <Text style={{ color: palette.textStrong, fontSize: 18, fontWeight: '800', textAlign: 'center' }}>Practice Session could not open</Text>
                <Text style={{ color: palette.textSoft, fontSize: 13.5, lineHeight: 20, textAlign: 'center' }}>{practiceSessionError}</Text>
                <View style={{ flexDirection: 'row', gap: 10, marginTop: 8 }}>
                  <Pressable
                    style={({ pressed }) => [{ minWidth: 104, height: 42, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: palette.panelAlt, borderWidth: 1, borderColor: palette.borderStrong }, getButtonPressState(pressed)]}
                    onPress={closePracticeSessionShell}
                  >
                    <Text style={{ color: palette.textStrong, fontSize: 13, fontWeight: '700' }}>Close</Text>
                  </Pressable>
                  <Pressable
                    style={({ pressed }) => [{ minWidth: 104, height: 42, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: palette.accent }, getButtonPressState(pressed)]}
                    onPress={retryStartPractice}
                  >
                    <Text style={{ color: palette.inverse, fontSize: 13, fontWeight: '700' }}>Retry</Text>
                  </Pressable>
                </View>
              </View>
            ) : currentQuestion ? (
              <>
                <View style={{ flex: 1, marginTop: 0, borderRadius: 24, paddingHorizontal: 16, paddingTop: 13, paddingBottom: 16, backgroundColor: palette.panel, borderWidth: 1, borderColor: palette.borderStrong }}>
                  <ScrollView style={{ flex: 1 }} contentContainerStyle={{ paddingBottom: 12 }} showsVerticalScrollIndicator={false}>
                    <View style={{ gap: 0 }}>
                    {getBilingualTextLines(
                      currentQuestion.question.question_text,
                      currentQuestion.question.question_text_en,
                      currentQuestion.question.question_text_hi,
                    ).map((line, lineIndex) => (
                      <Text key={`practice-question-line-${lineIndex}`} style={[styles.questionText, themeStyles.questionText, lineIndex > 0 ? { fontSize: 16, lineHeight: 24, color: palette.textSoft, marginTop: 0 } : { marginTop: 0 }]}>{line}</Text>
                    ))}
                  </View>
                  {renderQuestionDiagramNative(currentQuestion.question.diagram, palette, 'practice-question-diagram')}
                  <View style={{ marginTop: 16, gap: 12 }}>
                    {(currentQuestion.question.options || []).map((option) => {
                        const tone = getPracticeOptionToneNative(currentQuestion, option, palette);
                        return (
                          <Pressable
                            key={option.id}
                            style={({ pressed }) => [{
                              flexDirection: 'row',
                              alignItems: 'center',
                              gap: 10,
                              paddingHorizontal: 14,
                              paddingVertical: 10,
                              borderRadius: 16,
                              backgroundColor: tone.backgroundColor,
                              borderWidth: 1,
                              borderColor: tone.borderColor,
                            }, getCardPressState(pressed)]}
                            disabled={busy || currentQuestion.selected_option_id !== null}
                            onPress={() => answerPractice(currentQuestion.id, { selected_option_id: option.id })}
                          >
                            <View style={{ width: 24, height: 24, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: tone.badgeColor }}>
                              <Text style={{ color: tone.textColor, fontSize: 11, fontWeight: '800', includeFontPadding: false }}>{option.option_key}</Text>
                            </View>
                            <View style={{ flex: 1, gap: 2 }}>
                              {getBilingualTextLines(option.option_text, option.option_text_en, option.option_text_hi).map((line, lineIndex) => (
                                <Text key={`${option.id}-line-${lineIndex}`} style={{ color: lineIndex === 0 ? tone.textColor : palette.textSoft, fontSize: lineIndex === 0 ? 14 : 12.5, lineHeight: lineIndex === 0 ? 18 : 16 }}>{line}</Text>
                              ))}
                            </View>
                          </Pressable>
                        );
                      })}
                    </View>
                    {currentQuestion.selected_option_id !== null ? (
                      <>
                        <Pressable
                          style={({ pressed }) => [{
                            alignSelf: 'flex-start',
                            marginTop: 14,
                            paddingHorizontal: 14,
                            paddingVertical: 10,
                            borderRadius: 999,
                            backgroundColor: practiceAiExplainTone.backgroundColor,
                            borderWidth: 1,
                            borderColor: practiceAiExplainTone.borderColor,
                          }, getButtonPressState(pressed)]}
                          onPress={() => {
                            const explanation = buildBilingualExplanationText(
                              currentQuestion?.question?.explanation,
                              currentQuestion?.question?.explanation_en,
                              currentQuestion?.question?.explanation_hi,
                              'AI explanation is not available for this question yet.',
                            );

                            if (practiceAiTypingTimerRef.current) {
                              clearInterval(practiceAiTypingTimerRef.current);
                              practiceAiTypingTimerRef.current = null;
                            }

                            setPracticeAiThinking(true);
                            setPracticeAiTypedText('');

                            setTimeout(() => {
                              setPracticeAiThinking(false);
                              let cursor = 0;

                              practiceAiTypingTimerRef.current = setInterval(() => {
                                cursor += 2;
                                setPracticeAiTypedText(explanation.slice(0, cursor));

                                if (cursor >= explanation.length) {
                                  clearInterval(practiceAiTypingTimerRef.current);
                                  practiceAiTypingTimerRef.current = null;
                                }
                              }, 30);
                            }, 700);
                          }}
                        >
                          <Text style={{ color: practiceAiExplainTone.textColor, fontSize: 12, fontWeight: '700' }}>Explain with AI</Text>
                        </Pressable>
                        {practiceAiThinking ? (
                          <View style={{ marginTop: 14, flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                            <ActivityIndicator color={palette.accent} size="small" />
                            <Text style={{ color: palette.textSoft, fontSize: 13, fontWeight: '600' }}>AI is Thinking...</Text>
                          </View>
                        ) : null}
                        {practiceAiTypedText ? (
                          <View style={{ marginTop: 14, borderRadius: 18, padding: 14, backgroundColor: palette.panelSoft, borderWidth: 1, borderColor: palette.border }}>
                            <Text style={{ color: palette.text, fontSize: 14, lineHeight: 22 }}>{practiceAiTypedText}</Text>
                          </View>
                        ) : null}
                      </>
                    ) : null}
                  </ScrollView>
                </View>

                <View style={{ marginTop: 0, paddingTop: 12, paddingBottom: 0, borderTopWidth: 1, borderTopColor: palette.borderStrong, backgroundColor: palette.overlay }}>
                  <View style={{ flexDirection: 'row', gap: 8 }}>
                    <Pressable
                      style={({ pressed }) => [{ flex: 1, height: 46, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: palette.panelAlt, borderWidth: 1, borderColor: palette.borderStrong, opacity: ((practiceSession?.session_questions || []).findIndex((item) => item.id === currentQuestion.id) <= 0) ? 0.45 : 1 }, getButtonPressState(pressed)]}
                      disabled={(practiceSession?.session_questions || []).findIndex((item) => item.id === currentQuestion.id) <= 0}
                      onPress={() => {
                        const currentIndex = (practiceSession?.session_questions || []).findIndex((item) => item.id === currentQuestion.id);
                        setPracticeQuestionId(practiceSession?.session_questions?.[Math.max(0, currentIndex - 1)]?.id || currentQuestion.id);
                      }}
                    >
                      <Text style={{ color: palette.textStrong, fontSize: 14, fontWeight: '700' }}>Previous</Text>
                    </Pressable>
                    <Pressable
                      style={({ pressed }) => {
                        const currentIndex = (practiceSession?.session_questions || []).findIndex((item) => item.id === currentQuestion.id);
                        const isLastQuestion = currentIndex >= (practiceSession?.session_questions || []).length - 1;
                        const canFinishPractice = isLastQuestion && currentQuestion.selected_option_id !== null;
                        return [{
                          flex: 1,
                          height: 46,
                          borderRadius: 14,
                          alignItems: 'center',
                          justifyContent: 'center',
                          backgroundColor: palette.accent,
                          opacity: canFinishPractice
                            ? (busy ? 0.55 : 1)
                            : (isLastQuestion ? 0.45 : 1),
                        }, getButtonPressState(pressed)];
                      }}
                      disabled={(() => {
                        const currentIndex = (practiceSession?.session_questions || []).findIndex((item) => item.id === currentQuestion.id);
                        const isLastQuestion = currentIndex >= (practiceSession?.session_questions || []).length - 1;
                        if (isLastQuestion) {
                          return currentQuestion.selected_option_id === null || busy;
                        }

                        return false;
                      })()}
                      onPress={() => {
                        const currentIndex = (practiceSession?.session_questions || []).findIndex((item) => item.id === currentQuestion.id);
                        const isLastQuestion = currentIndex >= (practiceSession?.session_questions || []).length - 1;
                        if (isLastQuestion) {
                          finishPractice();
                          return;
                        }

                        setPracticeQuestionId(practiceSession?.session_questions?.[Math.min((practiceSession?.session_questions || []).length - 1, currentIndex + 1)]?.id || currentQuestion.id);
                      }}
                    >
                      <Text style={{ color: palette.inverse, fontSize: 14, fontWeight: '700' }}>
                        {((practiceSession?.session_questions || []).findIndex((item) => item.id === currentQuestion.id) >= (practiceSession?.session_questions || []).length - 1) ? (busy ? 'Finishing...' : 'Finish Practice') : 'Next Question'}
                      </Text>
                    </Pressable>
                  </View>

                  <ScrollView
                    ref={practiceStripRef}
                    horizontal
                    showsHorizontalScrollIndicator={false}
                    onLayout={(event) => {
                      practiceStripViewportWidthRef.current = event.nativeEvent.layout.width;
                    }}
                    onContentSizeChange={(width) => {
                      practiceStripContentWidthRef.current = width;
                    }}
                    contentContainerStyle={{ gap: 8, paddingTop: 14, paddingBottom: 0 }}
                  >
                    {(practiceSession?.session_questions || []).map((item, questionIndex) => {
                      const state = getPracticeQuestionStateNative(item);
                      const isCurrent = item.id === currentQuestion.id;
                      const backgroundColor = getPaletteBackgroundColorNative(state, palette);
                      return (
                        <Pressable
                          key={item.id}
                          style={({ pressed }) => [{
                            width: isCurrent ? 46 : 40,
                            height: isCurrent ? 46 : 40,
                            borderRadius: isCurrent ? 23 : 20,
                            alignItems: 'center',
                            justifyContent: 'center',
                            borderWidth: 1,
                            borderColor: state === 'unattempted' ? palette.borderStrong : backgroundColor,
                            backgroundColor,
                            opacity: state === 'unattempted' ? 0.6 : 1,
                            transform: [{ scale: isCurrent ? 1.08 : 1 }],
                          }, getButtonPressState(pressed)]}
                          onPress={() => setPracticeQuestionId(item.id)}
                        >
                          <Text style={{ color: getRunnerIndexTextColorNative(state, palette), fontSize: isCurrent ? 14 : 13, fontWeight: '800' }}>{questionIndex + 1}</Text>
                        </Pressable>
                      );
                    })}
                  </ScrollView>
                </View>
              </>
            ) : null}
          </View>
        </SafeAreaView>
      </Modal>

      <MockIntroModalNative
        visible={!!mockIntro}
        mock={mockIntro}
        palette={palette}
        currentBranding={currentBranding}
        themeStyles={themeStyles}
        onClose={() => setMockIntro(null)}
        onStart={() => {
          if (!mockIntro?.payload?.mock_id) return;
          startMock(mockIntro.payload.mock_id);
          setMockIntro(null);
        }}
      />

      <MockExamModalNative
        visible={mockModalVisible}
        attempt={mockAttempt}
        loading={mockAttemptLoading}
        errorMessage={mockAttemptError}
        mode={mockModalMode}
        busy={busy}
        submittedView={mockSubmittedView}
        palette={palette}
        themeStyles={themeStyles}
        onRetry={retryMockAttemptOpen}
        onClose={closeMockAttemptShell}
        onAnswer={(answerId, payload) => answerMock(answerId, payload)}
        onSubmit={submitCurrentMock}
        onReattempt={() => {
          if (mockAttempt?.can_reattempt === false) {
            setMessage('This mock already has 2 submitted attempts. Review Attempt 1 and Attempt 2 from the result screen.');
            return;
          }
          setMockSubmittedView('result');
          const introItem = buildMockIntroItemFromAttempt(mockAttempt);
          if (!introItem) {
            return;
          }
          closeMockAttemptShell();
          setMockIntro(introItem);
        }}
        onPause={() => {
          setMockSubmittedView('result');
          return mockAttempt?.id && pauseMockAttempt(mockAttempt.id);
        }}
        onRegisterViolation={() => mockAttempt?.id && registerMockViolation(mockAttempt.id)}
        onSwitchSubmittedAttempt={openSubmittedMockAttempt}
        onOpenMentor={() => {
          closeMockAttemptShell();
          setScreen('practice');
        }}
      />

      <GooglePlayBillingModal
        visible={billingModalVisible}
        pricingPlans={billingPricingPlans}
        halfYearlyProduct={halfYearlyPlayProduct}
        yearlyProduct={yearlyPlayProduct}
        premiumEndsAt={bootstrap?.user?.premium_ends_at}
        coinsBalance={coinsBalance}
        busy={busy || billingSyncing}
        restoreLoading={billingRestoreLoading}
        processingProductId={billingProcessingProductId}
        connected={billingConnected}
        onClose={() => setBillingModalVisible(false)}
        onBuy={requestGooglePlayProductPurchase}
        onRestore={restoreGooglePlayPurchases}
      />

      {!!(toastMessage || message) && (
        <View pointerEvents="none" style={styles.toastWrap}>
          <View style={[styles.toastCard, themeStyles.toastCard]}>
            <Text style={[styles.toastText, themeStyles.toastText]}>{toastMessage || message}</Text>
          </View>
        </View>
      )}

      <PermissionPromptModalNative
        visible={Boolean(permissionPrompt)}
        palette={palette}
        prompt={permissionPrompt}
        busy={permissionPromptBusy}
        onAllow={handlePermissionPromptAllow}
        onDeny={handlePermissionPromptDeny}
      />

      <AppPermissionsModalNative
        visible={appPermissionsModalVisible}
        palette={palette}
        permissionsState={appPermissionsState}
        busy={appPermissionsBusy}
        onAllow={handleAppPermissionsAllow}
        onDeny={handleAppPermissionsNotNow}
        onOpenSettings={openDeviceSettings}
      />

      <NotificationsModalNative
        visible={Boolean(notificationsVisible)}
        palette={palette}
        themeStyles={themeStyles}
        notifications={notificationFeed}
        unreadCount={notificationUnreadCount}
        onClose={closeNotifications}
        onOpenItem={handleNotificationPress}
        onDeleteItem={handleDeleteNotification}
        onClearAll={handleClearNotifications}
      />

      </SafeAreaView>

      <ViniChatModalNative
        visible={viniVisible}
        palette={palette}
        themeStyles={themeStyles}
        coachPrompt={bootstrap?.coach?.listen_prompt}
        coinsBalance={coinsBalance}
        messages={viniMessages}
        draft={viniDraft}
        onDraftChange={setViniDraft}
        onClose={() => setViniVisible(false)}
        onSend={sendViniMessage}
        sending={viniSending}
      />
    </View>
  );
}

function GooglePlayBillingModal({
  visible,
  pricingPlans,
  halfYearlyProduct,
  yearlyProduct,
  premiumEndsAt,
  coinsBalance,
  busy,
  restoreLoading,
  processingProductId,
  connected,
  onClose,
  onBuy,
  onRestore,
}) {
  const insets = useSafeAreaInsets();
  const { width, height } = useWindowDimensions();
  const sheetMaxHeight = Math.max(420, Math.min(height * 0.86, 760));
  const compactLayout = width < 382;
  const halfYearlyPricing = Array.isArray(pricingPlans)
    ? pricingPlans.find((item) => `${item?.slug || ''}` === 'premium-half-yearly-pack') || null
    : null;
  const yearlyPricing = Array.isArray(pricingPlans)
    ? pricingPlans.find((item) => `${item?.slug || ''}` === 'premium-1-year-pack') || null
    : null;
  const planCards = [
    {
      key: 'half_yearly',
      productId: GOOGLE_PLAY_PRODUCTS.premium_half_yearly.id,
      title: 'Half Yearly',
      subtitle: '6 months premium access',
      badge: 'LIMITED TIME',
      ribbon: 'LAUNCH OFFER',
      product: halfYearlyProduct,
      pricing: halfYearlyPricing,
      fallbackPrice: '₹699',
      period: '/6 months',
      gradient: ['#A855F7', '#4F46E5'],
      borderColor: '#7C3AED',
      badgeBackground: '#F5F3FF',
      badgeBorder: '#C4B5FD',
      badgeColor: '#5B21B6',
      ribbonBackground: ['#7C3AED', '#8B5CF6'],
      saveBackground: '#FEF3C7',
      saveColor: '#F97316',
      footnote: 'Limited-time premium offer with monthly AI coin refill.',
    },
    {
      key: 'yearly',
      productId: GOOGLE_PLAY_PRODUCTS.premium_yearly.id,
      title: 'Yearly',
      subtitle: '12 months premium access',
      badge: 'MOST POPULAR',
      ribbon: 'BEST VALUE',
      product: yearlyProduct,
      pricing: yearlyPricing,
      fallbackPrice: '₹1249',
      period: '/year',
      gradient: ['#FB923C', '#A855F7'],
      borderColor: '#F97316',
      badgeBackground: '#FFF7ED',
      badgeBorder: '#FDBA74',
      badgeColor: '#EA580C',
      ribbonBackground: ['#FB923C', '#F97316'],
      saveBackground: '#FEF3C7',
      saveColor: '#F97316',
      footnote: 'Longest premium validity with monthly AI coin refill.',
    },
  ];
  const premiumExpiryLabel = formatProfileDateLabel(premiumEndsAt);
  const premiumActive = isGooglePlayPremiumActive(premiumEndsAt);
  const premiumSubtext = premiumActive && premiumExpiryLabel !== '--'
    ? `Valid till ${premiumExpiryLabel}`
    : 'Upgrade anytime';
  const featureChips = [
    'AI Mentor',
    'Mock Analysis',
    'Smart Practice',
    'Weak Topic Recovery',
    '50 AI coins every month',
  ];
  const disableRestore = restoreLoading || busy || !connected;

  return (
    <Modal visible={visible} animationType="slide" transparent onRequestClose={onClose}>
      <SafeAreaView style={[styles.viniOverlay, { backgroundColor: 'rgba(15,23,42,0.62)' }]}>
        <View style={[styles.billingSheet, { maxHeight: sheetMaxHeight, minHeight: Math.min(sheetMaxHeight, 420), paddingBottom: insets.bottom + 18 }]}>
          <ScrollView contentContainerStyle={styles.billingScrollContent} showsVerticalScrollIndicator={false}>
            <View style={styles.billingHeader}>
              <View style={{ flex: 1 }}>
                <Text style={styles.billingEyebrow}>PREMIUM ACCESS</Text>
                <Text style={styles.billingTitle}>Manage Premium</Text>
                <Text style={styles.billingSubtitle}>
                  Choose your final premium plan. Separate AI coin purchase is disabled, and premium includes monthly AI coin refills.
                </Text>
              </View>
              <Pressable style={({ pressed }) => [styles.billingCloseButton, getButtonPressState(pressed)]} onPress={onClose}>
                <Ionicons name="close" size={24} color="#111827" />
              </Pressable>
            </View>

            <View style={styles.billingStatusSummary}>
              <View style={styles.billingStatusSummaryCell}>
                <View style={[styles.billingStatusSummaryIcon, styles.billingStatusSummaryIconPurple]}>
                  <Ionicons name="sparkles" size={20} color="#6D28D9" />
                </View>
                <View style={styles.billingStatusSummaryBody}>
                  <Text style={styles.billingStatusSummaryLabel}>Premium Plan</Text>
                  <Text style={styles.billingStatusSummaryValue}>Premium Access</Text>
                  <Text style={styles.billingStatusSummarySubtext}>{premiumSubtext}</Text>
                </View>
              </View>
              <View style={styles.billingStatusSummaryDivider} />
              <View style={styles.billingStatusSummaryCell}>
                <View style={[styles.billingStatusSummaryIcon, styles.billingStatusSummaryIconViolet]}>
                  <Ionicons name="wallet-outline" size={20} color="#7C3AED" />
                </View>
                <View style={styles.billingStatusSummaryBody}>
                  <Text style={styles.billingStatusSummaryLabel}>AI Coins</Text>
                  <Text style={styles.billingStatusSummaryValue}>50 every month</Text>
                  <Text style={styles.billingStatusSummarySubtext}>Auto-refilled • Current {coinsBalance} coins</Text>
                </View>
              </View>
            </View>

            {!connected ? (
              <View style={styles.billingConnectionCard}>
                <Text style={styles.billingConnectionText}>
                  {expoIapNativeModule
                    ? 'Google Play Billing is connecting. If this takes too long, reopen the sheet and try again.'
                    : GOOGLE_PLAY_UNAVAILABLE_MESSAGE}
                </Text>
              </View>
            ) : null}

            <View style={styles.billingSection}>
              <Text style={styles.billingSectionTitle}>Final Premium Plans</Text>
              <Text style={styles.billingSectionSubtitle}>Half Yearly and Yearly are the only active premium plans.</Text>

              {planCards.map((card) => {
                const pricingSource = `${card.pricing?.pricing_source || card.pricing?.source || ''}`.trim();
                const hasReferral = pricingSource === 'student_referral' || pricingSource === 'partner_referral';
                const mrpAmount = normalizeRupeeAmount(card.pricing?.mrp_price);
                const standardAmount = normalizeRupeeAmount(card.pricing?.standard_price);
                const referralAmount = normalizeRupeeAmount(card.pricing?.referral_price);
                const activeAmount = normalizeRupeeAmount(card.pricing?.current_price)
                  || standardAmount
                  || normalizeRupeeAmount(card.product?.price)
                  || normalizeRupeeAmount(card.fallbackPrice);
                const currentPrice = formatRupeeAmount(activeAmount, formatGooglePlayDisplayPrice(card.product, card.fallbackPrice));
                const mrpLabel = formatRupeeAmount(mrpAmount, '');
                const referralPriceLabel = formatRupeeAmount(referralAmount, '');
                const saveAmount = Number.isFinite(mrpAmount) && Number.isFinite(activeAmount)
                  ? Math.max(0, Math.round(mrpAmount - activeAmount))
                  : 0;
                const referralSaveAmount = Number.isFinite(mrpAmount) && Number.isFinite(referralAmount)
                  ? Math.max(0, Math.round(mrpAmount - referralAmount))
                  : 0;
                const discountPercent = Number.isFinite(mrpAmount) && mrpAmount > 0 && Number.isFinite(activeAmount)
                  ? Math.max(0, Math.round(((mrpAmount - activeAmount) / mrpAmount) * 100))
                  : 0;
                const referralDiscountPercent = Number.isFinite(mrpAmount) && mrpAmount > 0 && Number.isFinite(referralAmount)
                  ? Math.max(0, Math.round(((mrpAmount - referralAmount) / mrpAmount) * 100))
                  : 0;
                const cardProcessing = processingProductId === card.productId;
                const requiresMatchingOffer = hasReferral && Number.isFinite(standardAmount) && Number.isFinite(activeAmount) && activeAmount < standardAmount;
                const supportsDisplayedPrice = !requiresMatchingOffer || googlePlayProductSupportsAmount(card.product, activeAmount);
                const disablePurchase = busy || cardProcessing || !connected || premiumActive || !supportsDisplayedPrice;
                const ribbonSaveAmount = hasReferral ? referralSaveAmount : saveAmount;
                const referralSourceLabel = hasReferral ? getReferralSourceLabel(pricingSource) : null;
                const ctaLabel = cardProcessing
                  ? 'Opening Google Play...'
                  : premiumActive
                    ? 'Premium Active'
                    : !supportsDisplayedPrice
                      ? 'Use Website For Referral Price'
                      : `Continue ${card.title}`;

                return (
                  <View key={card.key} style={[styles.billingPremiumCard, { marginBottom: 18, borderColor: card.borderColor, shadowColor: card.borderColor }]}>
                    <View style={styles.billingOfferRibbonWrap}>
                      <LinearGradient colors={card.ribbonBackground} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={styles.billingOfferRibbonPrimary}>
                        <Text style={styles.billingOfferRibbonPrimaryText}>{card.ribbon}</Text>
                      </LinearGradient>
                      <View style={[styles.billingOfferRibbonSecondary, { backgroundColor: card.saveBackground }]}>
                        <Text style={[styles.billingOfferRibbonSecondaryText, { color: card.saveColor }]}>
                          {`SAVE ${formatRupeeAmount(ribbonSaveAmount, '')}`}
                        </Text>
                      </View>
                    </View>

                    <View style={[styles.billingPremiumBadge, { backgroundColor: card.badgeBackground, borderColor: card.badgeBorder }]}>
                      <Text style={[styles.billingPremiumBadgeText, { color: card.badgeColor }]}>{card.badge}</Text>
                    </View>

                    <View style={[styles.billingOfferBodyRow, compactLayout && styles.billingOfferBodyRowStacked]}>
                      <View style={styles.billingOfferPrimaryPane}>
                        <Text style={styles.billingPremiumCardTitle}>{card.title}</Text>
                        <Text style={styles.billingPremiumCardSubtitle}>{card.subtitle}</Text>

                        {mrpLabel ? (
                          <Text style={styles.billingOfferMrpText}>{mrpLabel}</Text>
                        ) : null}

                        <View style={styles.billingPremiumPriceRow}>
                          <Text style={styles.billingPremiumPrice}>{currentPrice}</Text>
                          <Text style={styles.billingPremiumPeriod}>{card.period}</Text>
                        </View>

                        <View style={styles.billingOfferReferralStrip}>
                          <View style={styles.billingOfferReferralIconWrap}>
                            <Ionicons name={hasReferral ? 'pricetag' : 'pricetag-outline'} size={15} color={card.borderColor} />
                          </View>
                          <View style={styles.billingOfferReferralCopy}>
                            <Text style={[styles.billingOfferReferralTitle, { color: hasReferral ? card.borderColor : '#0F172A' }]}>
                              {hasReferral
                                ? `Referral offer unlocked: ${currentPrice}`
                                : `With referral code: ${referralPriceLabel || currentPrice}`}
                            </Text>
                            <Text style={styles.billingOfferReferralMeta}>
                              {hasReferral
                                ? `${referralSourceLabel} • Save up to ${discountPercent}%`
                                : `Use a referral code to unlock best price • Save up to ${referralDiscountPercent || discountPercent}%`}
                            </Text>
                          </View>
                        </View>
                      </View>

                      <View style={styles.billingOfferFeaturePane}>
                        {featureChips.map((feature) => (
                          <View key={`${card.key}-${feature}`} style={styles.billingFeatureChip}>
                            <Ionicons name="checkmark-circle" size={16} color="#16A34A" />
                            <Text style={styles.billingFeatureChipText}>{feature}</Text>
                          </View>
                        ))}
                      </View>
                    </View>

                    <Pressable
                      disabled={disablePurchase}
                      style={({ pressed }) => [
                        styles.billingPrimaryActionButton,
                        disablePurchase ? styles.billingButtonDisabled : null,
                        getButtonPressState(pressed),
                      ]}
                      onPress={() => onBuy?.(card.productId)}
                    >
                      <LinearGradient
                        colors={card.gradient}
                        start={{ x: 0, y: 0 }}
                        end={{ x: 1, y: 1 }}
                        style={styles.billingPrimaryActionGradient}
                      >
                        <Text style={styles.billingActionButtonText}>{ctaLabel}</Text>
                        <View style={styles.billingActionArrowBubble}>
                          <Ionicons name="chevron-forward" size={18} color={card.borderColor} />
                        </View>
                      </LinearGradient>
                    </Pressable>

                    <View style={styles.billingOfferFootnoteRow}>
                      <Ionicons name="shield-checkmark-outline" size={15} color="#64748B" />
                      <Text style={styles.billingPremiumFootnote}>{card.footnote}</Text>
                    </View>

                    {!supportsDisplayedPrice ? (
                      <Text style={styles.billingOfferNoticeText}>
                        Referral price preview is shown here. Complete this purchase on the website until the matching Google Play offer is configured.
                      </Text>
                    ) : null}
                  </View>
                );
              })}
            </View>

            <View style={styles.billingInfoCard}>
              <Ionicons name="shield-checkmark" size={18} color="#2563EB" />
              <Text style={styles.billingInfoText}>
                Payments are handled securely by Google Play. AI coin packs are no longer sold separately, and premium access updates after successful verification.
              </Text>
            </View>

            <Pressable
              disabled={disableRestore}
              style={({ pressed }) => [
                styles.billingRestoreButton,
                disableRestore ? styles.billingRestoreButtonDisabled : null,
                getButtonPressState(pressed),
              ]}
              onPress={() => onRestore?.()}
            >
              <Text style={styles.billingRestoreButtonText}>
                {restoreLoading ? 'Checking purchases...' : 'Restore Purchases'}
              </Text>
            </Pressable>

            <View style={styles.billingSupportHintRow}>
              <Ionicons name="headset-outline" size={16} color="#64748B" />
              <Text style={styles.billingSupportHint}>Need help? Contact support</Text>
            </View>
          </ScrollView>
        </View>
      </SafeAreaView>
    </Modal>
  );
}

function SwipeableNotificationRow({ children, onDelete, enabled = true }) {
  const handleDelete = () => {
    if (!enabled) {
      return;
    }
    onDelete?.();
  };

  const renderAction = (dragX, side = 'right') => {
    const translateX = dragX.interpolate({
      inputRange: side === 'right' ? [-120, -20, 0] : [0, 20, 120],
      outputRange: side === 'right' ? [0, 0, 24] : [-24, 0, 0],
      extrapolate: 'clamp',
    });

    return (
      <Animated.View
        style={{
          flex: 1,
          marginVertical: 2,
          borderRadius: 20,
          backgroundColor: '#FEE2E2',
          alignItems: side === 'right' ? 'flex-end' : 'flex-start',
          justifyContent: 'center',
          paddingHorizontal: 18,
          transform: [{ translateX }],
        }}
      >
        <Ionicons name="trash-outline" size={18} color="#DC2626" />
      </Animated.View>
    );
  };

  return (
    <Swipeable
      enabled={enabled}
      friction={2}
      overshootLeft={false}
      overshootRight={false}
      leftThreshold={72}
      rightThreshold={72}
      renderLeftActions={(_, dragX) => renderAction(dragX, 'left')}
      renderRightActions={(_, dragX) => renderAction(dragX, 'right')}
      onSwipeableOpen={handleDelete}
    >
      {children}
    </Swipeable>
  );
}

function PermissionPromptModalNative({ visible, palette, prompt, busy = false, onAllow, onDeny }) {
  return (
    <Modal visible={visible} transparent animationType="fade" onRequestClose={onDeny}>
      <View style={styles.permissionPromptOverlay}>
        <Pressable style={styles.permissionPromptBackdrop} onPress={busy ? undefined : onDeny} />
        <SafeAreaView style={styles.permissionPromptSafe}>
          <View style={[styles.permissionPromptCard, { backgroundColor: palette.panel, borderColor: palette.borderStrong, shadowColor: palette.textStrong }]}>
            <View style={[styles.permissionPromptIconWrap, { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }]}>
              <Ionicons name={prompt?.icon || 'shield-checkmark-outline'} size={24} color={palette.textStrong} />
            </View>
            <Text style={[styles.permissionPromptTitle, { color: palette.textStrong }]}>{prompt?.title || 'Permission needed'}</Text>
            <Text style={[styles.permissionPromptBody, { color: palette.textSoft }]}>{prompt?.body || ''}</Text>
            <View style={styles.permissionPromptActions}>
              <Pressable
                style={({ pressed }) => [
                  styles.permissionPromptSecondaryButton,
                  { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong },
                  getButtonPressState(pressed),
                ]}
                onPress={onDeny}
                disabled={busy}
              >
                <Text style={[styles.permissionPromptSecondaryText, { color: palette.textStrong }]}>{prompt?.denyLabel || 'Not now'}</Text>
              </Pressable>
              <Pressable
                style={({ pressed }) => [
                  styles.permissionPromptPrimaryButton,
                  { backgroundColor: palette.accent },
                  busy ? styles.permissionPromptPrimaryButtonDisabled : null,
                  getButtonPressState(pressed),
                ]}
                onPress={onAllow}
                disabled={busy}
              >
                <Text style={styles.permissionPromptPrimaryText}>{busy ? 'Please wait...' : (prompt?.allowLabel || 'Continue')}</Text>
              </Pressable>
            </View>
          </View>
        </SafeAreaView>
      </View>
    </Modal>
  );
}

function AppPermissionsModalNative({
  visible,
  palette,
  permissionsState,
  busy = false,
  onAllow,
  onDeny,
  onOpenSettings,
}) {
  const rows = [
    ['notifications-outline', 'Notifications', permissionsState?.notification || 'idle'],
    ['camera-outline', 'Camera', permissionsState?.camera || 'idle'],
    ['images-outline', 'Gallery / Photos', permissionsState?.gallery || 'idle'],
  ];

  const formatStatus = (status) => {
    switch (`${status || ''}`.toLowerCase()) {
      case 'granted':
        return 'Granted';
      case 'promptable':
        return 'Can enable';
      case 'idle':
        return 'Not asked yet';
      case 'denied':
        return 'Denied';
      case 'unsupported':
      case 'unavailable':
        return 'Unavailable';
      default:
        return 'Not enabled';
    }
  };

  return (
    <Modal visible={visible} transparent animationType="fade" onRequestClose={busy ? undefined : onDeny}>
      <View style={styles.permissionPromptOverlay}>
        <Pressable style={styles.permissionPromptBackdrop} onPress={busy ? undefined : onDeny} />
        <SafeAreaView style={styles.permissionPromptSafe}>
          <View style={[styles.appPermissionsCard, { backgroundColor: palette.panel, borderColor: palette.borderStrong, shadowColor: palette.textStrong }]}>
            <View style={[styles.appPermissionsIconWrap, { backgroundColor: palette.accentSoft, borderColor: palette.borderStrong }]}>
              <Ionicons name="shield-checkmark-outline" size={28} color={palette.accent} />
            </View>
            <Text style={[styles.permissionPromptTitle, { color: palette.textStrong }]}>{APP_PERMISSIONS_MODAL_COPY.title}</Text>
            <Text style={[styles.permissionPromptBody, { color: palette.textSoft }]}>{APP_PERMISSIONS_MODAL_COPY.body}</Text>

            <View style={styles.appPermissionsStatusList}>
              {rows.map(([icon, label, status]) => (
                <View key={label} style={[styles.appPermissionsStatusRow, { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }]}>
                  <View style={styles.appPermissionsStatusMain}>
                    <View style={[styles.appPermissionsStatusIcon, { backgroundColor: palette.overlay }]}>
                      <Ionicons name={icon} size={18} color={palette.textStrong} />
                    </View>
                    <Text style={[styles.appPermissionsStatusLabel, { color: palette.textStrong }]}>{label}</Text>
                  </View>
                  <Text style={[styles.appPermissionsStatusValue, { color: status === 'granted' ? palette.accent : palette.textSoft }]}>
                    {formatStatus(status)}
                  </Text>
                </View>
              ))}
            </View>

            <View style={styles.appPermissionsFooterActions}>
              <Pressable
                style={({ pressed }) => [
                  styles.permissionPromptSecondaryButton,
                  { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong, flex: 1 },
                  getButtonPressState(pressed),
                ]}
                onPress={onOpenSettings}
                disabled={busy}
              >
                <Text style={[styles.permissionPromptSecondaryText, { color: palette.textStrong }]}>Open Settings</Text>
              </Pressable>
            </View>

            <View style={styles.permissionPromptActions}>
              <Pressable
                style={({ pressed }) => [
                  styles.permissionPromptSecondaryButton,
                  { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong },
                  getButtonPressState(pressed),
                ]}
                onPress={onDeny}
                disabled={busy}
              >
                <Text style={[styles.permissionPromptSecondaryText, { color: palette.textStrong }]}>{APP_PERMISSIONS_MODAL_COPY.denyLabel}</Text>
              </Pressable>
              <Pressable
                style={({ pressed }) => [
                  styles.permissionPromptPrimaryButton,
                  { backgroundColor: palette.accent },
                  busy ? styles.permissionPromptPrimaryButtonDisabled : null,
                  getButtonPressState(pressed),
                ]}
                onPress={onAllow}
                disabled={busy}
              >
                <Text style={styles.permissionPromptPrimaryText}>{busy ? 'Please wait...' : APP_PERMISSIONS_MODAL_COPY.allowLabel}</Text>
              </Pressable>
            </View>
          </View>
        </SafeAreaView>
      </View>
    </Modal>
  );
}

function NotificationsModalNative({ visible, palette, themeStyles, notifications, unreadCount, onClose, onOpenItem, onDeleteItem, onClearAll }) {
  return (
    <Modal visible={visible} animationType="slide" transparent onRequestClose={onClose}>
      <GestureHandlerRootView style={{ flex: 1 }}>
        <SafeAreaView style={[styles.viniOverlay, { backgroundColor: 'rgba(2,6,23,0.72)', justifyContent: 'flex-start' }]}>
          <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={[styles.viniSheetWrap, { width: '100%', maxHeight: '82%', paddingTop: 6 }]}>
            <View style={[styles.viniSheet, { backgroundColor: palette.panel, borderColor: palette.borderStrong, borderTopLeftRadius: 0, borderTopRightRadius: 0, borderBottomLeftRadius: 28, borderBottomRightRadius: 28 }]}>
            <View style={[styles.viniHeader, { borderBottomColor: palette.borderStrong }]}>
              <View style={{ flex: 1 }}>
                <Text style={[styles.viniEyebrow, { color: palette.accent }]}>Notification Center</Text>
                <Text style={[styles.viniTitle, { color: palette.textStrong }]}>Notifications</Text>
                <Text style={[styles.viniIntroSubtext, { color: palette.textSoft, marginTop: 4 }]}>
                  {unreadCount > 0 ? `${unreadCount} new update${unreadCount === 1 ? '' : 's'}` : 'You are all caught up.'}
                </Text>
              </View>
              <View style={{ alignItems: 'flex-end', gap: 8 }}>
                {notifications.length ? (
                  <Pressable
                    style={({ pressed }) => [
                      styles.notificationClearButton,
                      { borderColor: palette.borderStrong, backgroundColor: palette.panelSoft },
                      getButtonPressState(pressed),
                    ]}
                    onPress={onClearAll}
                  >
                    <Text style={{ color: palette.textStrong, fontSize: 11, fontWeight: '800' }}>Clear Notifications</Text>
                  </Pressable>
                ) : null}
                <Pressable style={[styles.iconButton, themeStyles.iconButton]} onPress={onClose}>
                  <Ionicons name="close-outline" size={20} color={palette.textStrong} />
                </Pressable>
              </View>
            </View>

            <ScrollView
              style={styles.viniMessages}
              contentContainerStyle={[styles.viniMessagesContent, { gap: 12 }]}
              showsVerticalScrollIndicator={false}
              keyboardShouldPersistTaps="handled"
              disableScrollViewPanResponder
            >
              {!notifications.length ? (
                <View style={[styles.viniIntroCard, { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }]}>
                  <Text style={[styles.viniIntroText, { color: palette.textStrong }]}>No notifications yet.</Text>
                  <Text style={[styles.viniIntroSubtext, { color: palette.textSoft }]}>Admin announcements and in-app updates will appear here.</Text>
                </View>
              ) : notifications.map((item) => {
                const tone = getNotificationToneMeta(item?.type);
                const hasAction = Boolean(`${item?.action_url || ''}`.trim());

                return (
                  <SwipeableNotificationRow
                    key={String(item?.id || `${item?.title || 'notification'}-${item?.type || 'info'}`)}
                    enabled
                    onDelete={() => onDeleteItem?.(item)}
                  >
                    <Pressable
                      style={({ pressed }) => [
                        {
                          borderRadius: 20,
                          padding: 14,
                          borderWidth: 1,
                          borderColor: item?.is_read ? palette.borderStrong : '#93C5FD',
                          backgroundColor: palette.panelSoft,
                        },
                        getCardPressState(pressed),
                      ]}
                      disabled={!hasAction}
                      onPress={() => onOpenItem(item)}
                    >
                      <View style={{ flexDirection: 'row', gap: 12, alignItems: 'flex-start' }}>
                        <View style={{
                          width: 40,
                          height: 40,
                          borderRadius: 14,
                          alignItems: 'center',
                          justifyContent: 'center',
                          backgroundColor: tone.background,
                        }}>
                          <Ionicons name={tone.icon} size={20} color={tone.accent} />
                        </View>
                        <View style={{ flex: 1, gap: 8 }}>
                          <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 12, alignItems: 'flex-start' }}>
                            <View style={{ flex: 1 }}>
                              <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                                <Text style={{ flex: 1, color: palette.textStrong, fontSize: 15, lineHeight: 20, fontWeight: '800' }}>
                                  {item?.title || 'Notification'}
                                </Text>
                                {!item?.is_read ? <View style={styles.notificationUnreadDot} /> : null}
                              </View>
                              <Text style={{ color: palette.textSoft, fontSize: 13, lineHeight: 19, marginTop: 4 }}>
                                {item?.body || 'No details available for this update.'}
                              </Text>
                            </View>
                            <View style={{
                              paddingHorizontal: 8,
                              paddingVertical: 5,
                              borderRadius: 999,
                              backgroundColor: tone.background,
                            }}>
                              <Text style={{ color: tone.accent, fontSize: 10, fontWeight: '800' }}>{labelize(item?.type || 'info')}</Text>
                            </View>
                          </View>
                          <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 10 }}>
                            <Text style={{ color: palette.muted, fontSize: 12, fontWeight: '600' }}>
                              {item?.published_at ? formatRelativeTime(item.published_at) : (hasAction ? 'Tap to open' : 'In-app update')}
                            </Text>
                            {hasAction ? <Ionicons name="chevron-forward-outline" size={16} color={palette.textSoft} /> : null}
                          </View>
                        </View>
                      </View>
                    </Pressable>
                  </SwipeableNotificationRow>
                );
              })}
            </ScrollView>
            </View>
          </KeyboardAvoidingView>
        </SafeAreaView>
      </GestureHandlerRootView>
    </Modal>
  );
}

function CommunityScreen({
  palette,
  themeStyles,
  branding = null,
  items,
  pagination,
  loading,
  loadingMore,
  error,
  query,
  setQuery,
  filter,
  setFilter,
  showSearch,
  setShowSearch,
  showFilters,
  setShowFilters,
  composerVisible,
  setComposerVisible,
  onCloseComposer,
  composer,
  setComposer,
  composerBusy,
  editingDoubtId,
  thread,
  setThread,
  threadLoading,
  threadSort,
  setThreadSort,
  replyDraft,
  setReplyDraft,
  replyBusy,
  editingReplyId,
  onCancelReplyEdit,
  onRetry,
  onLoadMore,
  onOpenThread,
  onPickComposerImage,
  onPickReplyImage,
  onSubmitDoubt,
  onToggleUpvote,
  onToggleDownvote,
  onToggleSolved,
  onEditDoubt,
  onDeleteDoubt,
  onReportDoubt,
  onEditReply,
  onDeleteReply,
  onReportReply,
  viewerUserId = '',
  blockedUsers = [],
  guidelinesVisible = false,
  setGuidelinesVisible,
  onBlockUser,
  onUnblockUser,
  onSubmitReply,
  writeLocked = false,
  onRequestWriteAccess,
  bottomDockOffset = 76,
}) {
  const { width: screenWidth, height: windowHeight } = useWindowDimensions();
  const insets = useSafeAreaInsets();
  const isSmallPhone = screenWidth < 360;
  const isTablet = screenWidth >= 768;
  const contentPadding = isTablet ? 24 : (isSmallPhone ? 12 : 16);
  const filteredTags = useMemo(() => communityTagOptions.filter((tag) => tag.toLowerCase().includes((composer.tagSearch || '').trim().toLowerCase())), [composer.tagSearch]);
  const visibleCommunityItems = useMemo(() => items
    .filter(isMeaningfulCommunityPost)
    .slice()
    .sort((a, b) => getCommunityItemTimestamp(b) - getCommunityItemTimestamp(a)), [items]);
  const communityFeedFilterOptions = useMemo(() => getCommunityFeedFilterOptions(visibleCommunityItems), [visibleCommunityItems]);
  const communityBottomSpace = 125 + insets.bottom;
  const replyInputMinHeight = 44;
  const replyInputMaxHeight = 136;
  const feedListRef = useRef(null);
  const previousTopItemRef = useRef(null);
  const baselineWindowHeightRef = useRef(windowHeight);
  const replyStableViewportHeightRef = useRef(0);
  const [isReplyKeyboardVisible, setIsReplyKeyboardVisible] = useState(false);
  const [replyKeyboardHeight, setReplyKeyboardHeight] = useState(0);
  const [replyViewportHeight, setReplyViewportHeight] = useState(0);
  const [replyInputHeight, setReplyInputHeight] = useState(replyInputMinHeight);
  const [communityImageViewerUri, setCommunityImageViewerUri] = useState('');
  const resizedWindowKeyboardHeight = Math.max(0, baselineWindowHeightRef.current - windowHeight);
  const layoutKeyboardHeight = replyStableViewportHeightRef.current > 0 && replyViewportHeight > 0
    ? Math.max(0, replyStableViewportHeightRef.current - replyViewportHeight)
    : 0;
  const communityUsesViewportResize = Platform.OS === 'android' && layoutKeyboardHeight > 40;
  const effectiveKeyboardHeight = communityUsesViewportResize
    ? layoutKeyboardHeight
    : Math.max(replyKeyboardHeight, resizedWindowKeyboardHeight);
  const keyboardInsetOffset = Math.max(0, effectiveKeyboardHeight - insets.bottom);
  const keyboardVisible = isReplyKeyboardVisible || effectiveKeyboardHeight > 40;
  const keyboardDockOffset = communityUsesViewportResize
    ? 8
    : resizedWindowKeyboardHeight > 40
      ? 8
      : Math.max(8, keyboardInsetOffset + 8);
  const communityReplyDockBottom = keyboardVisible ? keyboardDockOffset : bottomDockOffset;
  const communityReplyBarHeight = writeLocked ? 58 : Math.max(56, replyInputHeight + 16);
  const communityThreadBottomPadding = 20;
  const communityReplySideBleed = Math.max(0, contentPadding - 6);
  const closeCommunityThread = () => {
    setThread(null);
    onCancelReplyEdit?.();
  };
  const openCommunityImageViewer = (uri) => {
    if (!uri) return;
    setCommunityImageViewerUri(uri);
  };
  const closeCommunityImageViewer = () => setCommunityImageViewerUri('');
  const blockedCount = blockedUsers.length;
  const openCommunityGuidelines = () => setGuidelinesVisible?.(true);
  const closeCommunityGuidelines = () => setGuidelinesVisible?.(false);

  useEffect(() => {
    const showEvent = Platform.OS === 'ios' ? 'keyboardWillShow' : 'keyboardDidShow';
    const hideEvent = Platform.OS === 'ios' ? 'keyboardWillHide' : 'keyboardDidHide';

    const showSubscription = Keyboard.addListener(showEvent, (event) => {
      setIsReplyKeyboardVisible(true);
      setReplyKeyboardHeight(Math.max(0, Number(event?.endCoordinates?.height || 0)));
    });
    const hideSubscription = Keyboard.addListener(hideEvent, () => {
      setIsReplyKeyboardVisible(false);
      setReplyKeyboardHeight(0);
    });

    return () => {
      showSubscription.remove();
      hideSubscription.remove();
    };
  }, []);

  useEffect(() => {
    if (!keyboardVisible) {
      baselineWindowHeightRef.current = windowHeight;
      if (replyViewportHeight > 0) {
        replyStableViewportHeightRef.current = replyViewportHeight;
      }
    }
  }, [keyboardVisible, replyViewportHeight, windowHeight]);

  useEffect(() => {
    if (thread) {
      return;
    }

    setReplyViewportHeight(0);
    replyStableViewportHeightRef.current = 0;
  }, [thread]);

  useEffect(() => {
    if (thread || !visibleCommunityItems.length) return;

    const topItemId = String(visibleCommunityItems[0]?.id || '');
    if (!topItemId || previousTopItemRef.current === topItemId) return;
    previousTopItemRef.current = topItemId;

    requestAnimationFrame(() => {
      if (typeof feedListRef.current?.scrollToOffset === 'function') {
        feedListRef.current.scrollToOffset({ offset: 0, animated: true });
        return;
      }
      if (typeof feedListRef.current?.scrollTo === 'function') {
        feedListRef.current.scrollTo({ y: 0, animated: true });
      }
    });
  }, [thread, visibleCommunityItems]);

  useEffect(() => {
    if (thread?.doubt?.id) {
      onOpenThread(thread.doubt.id, threadSort);
    }
  }, [threadSort]);

  useEffect(() => {
    if (!replyDraft.text.trim()) {
      setReplyInputHeight(replyInputMinHeight);
    }
  }, [replyDraft.text]);

  const renderFeedCard = ({ item }) => (
    <CommunityDoubtCard
      doubt={item}
      palette={palette}
      onOpen={() => onOpenThread(item.id, threadSort)}
      onUpvote={() => onToggleUpvote({ doubtId: item.id })}
      onDownvote={() => onToggleDownvote({ doubtId: item.id })}
      onEdit={item.canEdit ? () => onEditDoubt?.(item) : null}
      onDelete={item.canDelete ? () => onDeleteDoubt?.(item.id) : null}
      onReport={() => onReportDoubt?.(item.id)}
      onBlock={item.user?.id && String(item.user.id) !== viewerUserId && !item.isBlockedByViewer ? () => onBlockUser?.(item.user.id, item.user?.name || 'this learner') : null}
      onToggleSolved={item.canMarkSolved ? () => onToggleSolved(item.id) : null}
      onOpenImage={openCommunityImageViewer}
    />
  );

  const renderReplyCard = ({ item }) => (
    <CommunityReplyCard
      reply={item}
      palette={palette}
      onUpvote={() => onToggleUpvote({ replyId: item.id })}
      onDownvote={() => onToggleDownvote({ replyId: item.id })}
      onEdit={item.canEdit ? () => onEditReply?.(item) : null}
      onDelete={item.canDelete ? () => onDeleteReply?.(item.id) : null}
      onReport={() => onReportReply?.(item.id)}
      onBlock={item.user?.id && String(item.user.id) !== viewerUserId && !item.isBlockedByViewer ? () => onBlockUser?.(item.user.id, item.user?.name || 'this learner') : null}
      onOpenImage={openCommunityImageViewer}
    />
  );

  return (
    <View style={[styles.communityScreen, { backgroundColor: palette.appBg, paddingHorizontal: contentPadding, paddingTop: 0, width: '100%', maxWidth: isTablet ? 860 : undefined, alignSelf: 'center' }]}>
        <View style={styles.communityHeading}>
          <AppPageBannerNative
            title="Community"
            subtitle=""
            branding={branding}
            tone="home"
            rightContent={<HeaderThemeToggleButton />}
            bleed
            bleedInset={contentPadding}
            subtitleLines={1}
            icon="people-outline"
            heightOverride={46}
            titleFontSize={20}
            titleFontWeight="800"
            innerPaddingVertical={4}
            marginBottomOverride={0}
          />
        </View>

      {thread ? (
        <KeyboardAvoidingView
          behavior={Platform.OS === 'ios' ? 'padding' : undefined}
          keyboardVerticalOffset={Platform.OS === 'ios' ? Math.max(insets.top, 8) : 0}
          style={styles.communityThreadContainer}
          onLayout={(event) => {
            const nextHeight = Math.max(0, Math.ceil(Number(event?.nativeEvent?.layout?.height || 0)));
            setReplyViewportHeight((current) => current === nextHeight ? current : nextHeight);
          }}
        >
          {threadLoading ? (
            <View style={styles.communityLoadingWrap}>
              <ActivityIndicator color={palette.accent} />
            </View>
          ) : (
            <View style={styles.communityThreadShell}>
              <FlatList
                style={styles.communityThreadListView}
                data={thread.replies}
                keyExtractor={(item) => item.id}
                renderItem={renderReplyCard}
                keyboardDismissMode={Platform.OS === 'ios' ? 'interactive' : 'on-drag'}
                keyboardShouldPersistTaps="handled"
                contentContainerStyle={[styles.communityThreadList, { paddingBottom: communityThreadBottomPadding }]}
                ListHeaderComponent={(
                  <View>
                    <CommunityDoubtCard
                      doubt={thread.doubt}
                      palette={palette}
                      themeStyles={themeStyles}
                      expanded
                      onOpen={null}
                      onUpvote={() => onToggleUpvote({ doubtId: thread.doubt.id })}
                      onDownvote={() => onToggleDownvote({ doubtId: thread.doubt.id })}
                      onEdit={thread.doubt.canEdit ? () => onEditDoubt?.(thread.doubt) : null}
                      onDelete={thread.doubt.canDelete ? () => onDeleteDoubt?.(thread.doubt.id) : null}
                      onReport={() => onReportDoubt?.(thread.doubt.id)}
                      onBlock={thread.doubt.user?.id && String(thread.doubt.user.id) !== viewerUserId && !thread.doubt.isBlockedByViewer ? () => onBlockUser?.(thread.doubt.user.id, thread.doubt.user?.name || 'this learner') : null}
                      onToggleSolved={thread.doubt.canMarkSolved ? () => onToggleSolved(thread.doubt.id) : null}
                      onOpenImage={openCommunityImageViewer}
                    />
                    <View style={styles.communitySortRow}>
                      {['top', 'latest'].map((value) => (
                        <Pressable
                          key={value}
                          style={[
                            styles.communitySortChip,
                            {
                              backgroundColor: threadSort === value ? palette.accentSoft : palette.panel,
                              borderColor: palette.borderStrong,
                            },
                          ]}
                          onPress={() => setThreadSort(value)}
                        >
                          <Text style={[styles.communitySortChipText, { color: threadSort === value ? palette.textStrong : palette.textSoft }]}>{value === 'top' ? 'Top' : 'Latest'}</Text>
                        </Pressable>
                      ))}
                    </View>
                  </View>
                )}
                ListEmptyComponent={!threadLoading ? (
                  <View style={styles.communityEmptyState}>
                    <Text style={[styles.communityEmptyTitle, { color: palette.textStrong }]}>No replies yet</Text>
                    <Text style={[styles.communityEmptyCopy, { color: palette.textSoft }]}>Be the first learner to help on this doubt.</Text>
                  </View>
                ) : null}
              />

              <View style={[styles.communityReplyFooter, { marginHorizontal: -communityReplySideBleed, paddingBottom: communityReplyDockBottom }]}>
                {!writeLocked && replyDraft.imagePreview ? (
                  <View style={[styles.communityReplyPreviewInline, { backgroundColor: palette.panel, borderColor: palette.borderStrong }]}>
                    <Image source={{ uri: replyDraft.imagePreview }} style={styles.communityPreviewImage} />
                    <Pressable style={[styles.communityPreviewRemove, { backgroundColor: palette.overlay }]} onPress={() => setReplyDraft((current) => ({ ...current, image: null, imagePreview: '', existingImageUrl: '', removeImage: true }))}>
                      <Ionicons name="close" size={14} color={palette.textStrong} />
                    </Pressable>
                  </View>
                ) : null}

                <View style={styles.communityReplyDock}>
                  {writeLocked ? (
                    <View style={[styles.communityReplyBar, styles.communityReplyLockBar, { backgroundColor: palette.panel, borderColor: palette.borderStrong, shadowColor: palette.textStrong }]}>
                      <Pressable style={[styles.communityReplyLockButton, { backgroundColor: palette.accent }]} onPress={onRequestWriteAccess}>
                        <Text style={[styles.communityReplyLockButtonText, { color: palette.inverse }]}>Answer</Text>
                      </Pressable>
                    </View>
                  ) : (
                    <View style={[styles.communityReplyBar, { backgroundColor: palette.panel, borderColor: palette.borderStrong, shadowColor: palette.textStrong }]}>
                      <TextInput
                        style={[styles.communityReplyInput, { height: replyInputHeight, color: palette.textStrong, borderColor: palette.borderStrong, backgroundColor: palette.panelSoft }]}
                        placeholder={editingReplyId ? 'Edit your reply' : 'Write a reply'}
                        placeholderTextColor={palette.muted}
                        multiline
                        blurOnSubmit={false}
                        textAlignVertical="top"
                        scrollEnabled={replyInputHeight >= replyInputMaxHeight}
                        value={replyDraft.text}
                        onFocus={() => setIsReplyKeyboardVisible(true)}
                        onChangeText={(text) => setReplyDraft((current) => ({ ...current, text }))}
                        onContentSizeChange={(event) => {
                          const measured = Number(event?.nativeEvent?.contentSize?.height || replyInputMinHeight);
                          const nextHeight = Math.max(replyInputMinHeight, Math.min(replyInputMaxHeight, Math.ceil(measured)));
                          setReplyInputHeight((current) => current === nextHeight ? current : nextHeight);
                        }}
                      />
                      <Pressable style={[styles.communityReplyIconButton, { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }]} onPress={onPickReplyImage}>
                        <Ionicons name="image-outline" size={20} color={palette.textStrong} />
                      </Pressable>
                      <Pressable style={[styles.communityReplySend, { backgroundColor: palette.accent, opacity: replyBusy || !replyDraft.text.trim() ? 0.45 : 1 }]} disabled={replyBusy || !replyDraft.text.trim()} onPress={onSubmitReply}>
                        <Ionicons name="send" size={16} color={palette.inverse} />
                      </Pressable>
                      {editingReplyId ? (
                        <Pressable style={[styles.communityReplyCancel, { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }]} onPress={onCancelReplyEdit}>
                          <Text style={[styles.communityReplyCancelText, { color: palette.textStrong }]}>Cancel</Text>
                        </Pressable>
                      ) : null}
                    </View>
                  )}
                </View>
              </View>
            </View>
          )}
        </KeyboardAvoidingView>
      ) : (
        <>
          <ScrollView
            ref={feedListRef}
            contentContainerStyle={[styles.communityBodyContent, { paddingBottom: communityBottomSpace }]}
            showsVerticalScrollIndicator={false}
            style={styles.communityFeedFlatList}
            keyboardDismissMode={Platform.OS === 'ios' ? 'interactive' : 'on-drag'}
            keyboardShouldPersistTaps="handled"
            scrollEventThrottle={16}
            onScroll={(event) => {
              const { contentOffset, contentSize, layoutMeasurement } = event.nativeEvent;
              const threshold = 120;
              if ((contentOffset.y + layoutMeasurement.height + threshold) >= contentSize.height) {
                onLoadMore?.();
              }
            }}
          >
            <View style={styles.communityTopRow}>
              <Pressable
                style={[styles.communityGuidelinesButton, { backgroundColor: palette.panel, borderColor: palette.borderStrong }]}
                onPress={openCommunityGuidelines}
              >
                <Ionicons name="shield-checkmark-outline" size={16} color={palette.accent} />
                <Text style={[styles.communityGuidelinesButtonText, { color: palette.textStrong }]}>Community Guidelines</Text>
              </Pressable>
              <Pressable
                style={[styles.communityMutedButton, { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }]}
                onPress={openCommunityGuidelines}
              >
                <Text style={[styles.communityMutedButtonText, { color: palette.textSoft }]}>
                  {blockedCount > 0 ? `${blockedCount} muted` : 'No muted users'}
                </Text>
              </Pressable>
            </View>
            <ScrollView horizontal showsHorizontalScrollIndicator={false} style={styles.communityFilterScroller} contentContainerStyle={styles.communityFilterRow}>
              {communityFeedFilterOptions.map(([value, label]) => (
                <Pressable
                  key={value}
                  style={[
                    styles.communityFilterChip,
                    {
                      backgroundColor: filter === value ? '#6D28D9' : '#FFFFFF',
                      borderColor: filter === value ? '#6D28D9' : '#E5E7EB',
                    },
                  ]}
                  onPress={() => setFilter(value)}
                >
                  <Text style={[styles.communityFilterChipText, { color: filter === value ? '#FFFFFF' : '#64748B' }]}>{label}</Text>
                </Pressable>
              ))}
            </ScrollView>

            {loading ? (
              communitySkeletonItems.map((item) => (
                <View key={item.id} style={[styles.communitySkeletonCard, { backgroundColor: palette.panel, borderColor: palette.borderStrong }]} />
              ))
            ) : error ? (
              <View style={styles.communityEmptyState}>
                <Text style={[styles.communityEmptyTitle, { color: palette.textStrong }]}>Could not load doubts</Text>
                <Text style={[styles.communityEmptyCopy, { color: palette.textSoft }]}>{error}</Text>
                <Pressable style={[styles.communityRetryButton, { backgroundColor: palette.accent }]} onPress={onRetry}>
                  <Text style={styles.communityRetryButtonText}>Retry</Text>
                </Pressable>
              </View>
            ) : !visibleCommunityItems.length ? (
              <View style={styles.communityEmptyState}>
                <Ionicons name="people-outline" size={48} color={palette.muted} />
                <Text style={[styles.communityEmptyTitle, { color: palette.textStrong }]}>No doubts yet</Text>
                <Text style={[styles.communityEmptyCopy, { color: palette.textSoft }]}>Ask the community and get help.</Text>
                <Pressable style={[styles.communityRetryButton, { backgroundColor: palette.accent }]} onPress={writeLocked ? onRequestWriteAccess : () => setComposerVisible(true)}>
                  <Text style={styles.communityRetryButtonText}>Ask Doubt</Text>
                </Pressable>
              </View>
            ) : (
              visibleCommunityItems.map((item) => (
                <CommunityDoubtCard
                  key={item.id}
                  doubt={item}
                  palette={palette}
                  onOpen={() => onOpenThread(item.id, threadSort)}
                  onUpvote={() => onToggleUpvote({ doubtId: item.id })}
                  onDownvote={() => onToggleDownvote({ doubtId: item.id })}
                  onEdit={item.canEdit ? () => onEditDoubt?.(item) : null}
                  onDelete={item.canDelete ? () => onDeleteDoubt?.(item.id) : null}
                  onReport={() => onReportDoubt?.(item.id)}
                  onBlock={item.user?.id && String(item.user.id) !== viewerUserId && !item.isBlockedByViewer ? () => onBlockUser?.(item.user.id, item.user?.name || 'this learner') : null}
                  onToggleSolved={item.canMarkSolved ? () => onToggleSolved(item.id) : null}
                  onOpenImage={openCommunityImageViewer}
                />
              ))
            )}
            {loadingMore ? <Text style={[styles.communityLoadingMoreText, { color: palette.muted }]}>Loading more...</Text> : <View style={styles.communityListSpacer} />}
          </ScrollView>

          <Pressable style={[styles.communityFab, { backgroundColor: palette.accent, borderColor: palette.borderStrong }]} onPress={writeLocked ? onRequestWriteAccess : () => setComposerVisible(true)}>
            <Ionicons name="add" size={24} color={palette.inverse} />
          </Pressable>
        </>
      )}

      <Modal visible={composerVisible && !writeLocked} transparent animationType="slide" onRequestClose={onCloseComposer}>
        <KeyboardAvoidingView
          behavior={Platform.OS === 'ios' ? 'padding' : 'height'}
          keyboardVerticalOffset={Platform.OS === 'ios' ? Math.max(insets.top, 8) : 0}
          style={styles.communityComposerOverlay}
        >
          <Pressable style={styles.communityComposerBackdrop} onPress={onCloseComposer} />
          <View style={[styles.communityComposerSheet, { backgroundColor: palette.panel, borderColor: palette.borderStrong }]}>
            <View style={[styles.communityComposerHeader, { borderBottomColor: palette.border }]}>
              <View style={styles.communityHeaderPlaceholder} />
              <Text style={[styles.communityComposerTitle, { color: palette.textStrong }]}>{editingDoubtId ? 'Edit Post' : 'Ask a Doubt'}</Text>
              <Pressable style={[styles.communityIconButton, { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }]} onPress={onCloseComposer}>
                <Ionicons name="close" size={20} color={palette.textStrong} />
              </Pressable>
            </View>

            <ScrollView
              contentContainerStyle={[styles.communityComposerContent, { paddingBottom: Math.max(32, insets.bottom + 18) }]}
              keyboardDismissMode={Platform.OS === 'ios' ? 'interactive' : 'on-drag'}
              keyboardShouldPersistTaps="handled"
            >
              <Pressable style={[styles.communityUploadBox, { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }]} onPress={onPickComposerImage}>
                {!composer.imagePreview ? (
                  <View style={styles.communityUploadPlaceholder}>
                    <Ionicons name="image-outline" size={22} color={palette.textSoft} />
                    <Text style={[styles.communityUploadPlaceholderText, { color: palette.textSoft }]}>Add image</Text>
                  </View>
                ) : (
                  <View style={styles.communityUploadPreview}>
                    <Image source={{ uri: composer.imagePreview }} style={styles.communityPreviewImage} />
                    <Pressable style={[styles.communityPreviewRemove, { backgroundColor: palette.overlay }]} onPress={() => setComposer((current) => ({ ...current, image: null, imagePreview: '', existingImageUrl: '', removeImage: true }))}>
                      <Ionicons name="close" size={14} color={palette.textStrong} />
                    </Pressable>
                  </View>
                )}
              </Pressable>

              <TextInput
                style={[styles.communityComposerInput, { color: palette.textStrong, borderColor: palette.borderStrong, backgroundColor: palette.panelSoft }]}
                placeholder="Enter title"
                placeholderTextColor={palette.muted}
                maxLength={100}
                value={composer.title}
                onChangeText={(title) => setComposer((current) => ({ ...current, title }))}
              />

              <TextInput
                style={[styles.communityComposerTextarea, { color: palette.textStrong, borderColor: palette.borderStrong, backgroundColor: palette.panelSoft }]}
                placeholder="Describe your doubt"
                placeholderTextColor={palette.muted}
                multiline
                textAlignVertical="top"
                value={composer.description}
                onChangeText={(description) => setComposer((current) => ({ ...current, description }))}
              />

              <TextInput
                style={[styles.communityComposerInput, { color: palette.textStrong, borderColor: palette.borderStrong, backgroundColor: palette.panelSoft }]}
                placeholder="Search tags"
                placeholderTextColor={palette.muted}
                value={composer.tagSearch}
                onChangeText={(tagSearch) => setComposer((current) => ({ ...current, tagSearch }))}
              />

              {Object.entries(communityTagGroups).map(([group, tags]) => (
                <View key={group} style={styles.communityTagGroup}>
                  <Text style={[styles.communityTagHeading, { color: palette.muted }]}>{group}</Text>
                  <View style={styles.communityTagWrap}>
                    {tags.filter((tag) => filteredTags.includes(tag)).map((tag) => {
                      const selected = composer.tags.includes(tag);
                      return (
                        <Pressable
                          key={tag}
                          style={[
                            styles.communityTagChip,
                            {
                              backgroundColor: selected ? palette.accentSoft : palette.panelSoft,
                              borderColor: palette.borderStrong,
                            },
                          ]}
                          onPress={() => setComposer((current) => ({
                            ...current,
                            tags: selected ? current.tags.filter((item) => item !== tag) : [...current.tags, tag],
                          }))}
                        >
                          {selected && <Ionicons name="checkmark" size={14} color={palette.textStrong} />}
                          <Text style={[styles.communityTagChipText, { color: palette.textSoft }]}>{tag}</Text>
                        </Pressable>
                      );
                    })}
                  </View>
                </View>
              ))}

              <Pressable
                style={[styles.communitySubmitButton, { backgroundColor: palette.accent, opacity: composerBusy || !composer.title.trim() || !composer.description.trim() ? 0.45 : 1 }]}
                disabled={composerBusy || !composer.title.trim() || !composer.description.trim()}
                onPress={onSubmitDoubt}
              >
                <Text style={styles.communitySubmitButtonText}>{composerBusy ? (editingDoubtId ? 'Saving...' : 'Posting...') : (editingDoubtId ? 'Save Changes' : 'Post Doubt')}</Text>
              </Pressable>
            </ScrollView>
          </View>
        </KeyboardAvoidingView>
      </Modal>

      <Modal visible={guidelinesVisible} transparent animationType="fade" onRequestClose={closeCommunityGuidelines}>
        <View style={styles.communityGuidelinesOverlay}>
          <Pressable style={styles.communityGuidelinesBackdrop} onPress={closeCommunityGuidelines} />
          <SafeAreaView style={styles.communityGuidelinesSafe}>
            <View style={[styles.communityGuidelinesSheet, { backgroundColor: palette.panel, borderColor: palette.borderStrong }]}>
              <View style={[styles.communityGuidelinesHeader, { borderBottomColor: palette.border }]}>
                <View style={styles.communityGuidelinesHeaderCopy}>
                  <Text style={[styles.communityGuidelinesTitle, { color: palette.textStrong }]}>Community Guidelines</Text>
                  <Text style={[styles.communityGuidelinesSubtitle, { color: palette.textSoft }]}>Helpful, respectful, and exam-focused discussion only.</Text>
                </View>
                <Pressable style={[styles.communityIconButton, { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }]} onPress={closeCommunityGuidelines}>
                  <Ionicons name="close" size={20} color={palette.textStrong} />
                </Pressable>
              </View>

              <ScrollView contentContainerStyle={styles.communityGuidelinesContent}>
                {[
                  'Ask and answer only exam-related doubts, mock mistakes, or concept questions.',
                  'Do not post abuse, hate, spam, harassment, or unsafe content.',
                  'Do not share phone numbers, payment details, or other private personal information.',
                  'Use Report if a post or reply looks unsafe, misleading, or unrelated.',
                  'Use Block/Mute if you do not want to see a learner in your community feed.',
                ].map((rule, index) => (
                  <View key={`community-guideline-${index}`} style={styles.communityGuidelinesRuleRow}>
                    <View style={[styles.communityGuidelinesBullet, { backgroundColor: palette.accentSoft }]}>
                      <Text style={[styles.communityGuidelinesBulletText, { color: palette.accent }]}>{index + 1}</Text>
                    </View>
                    <Text style={[styles.communityGuidelinesRuleText, { color: palette.textSoft }]}>{rule}</Text>
                  </View>
                ))}

                <View style={[styles.communityMutedSection, { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }]}>
                  <Text style={[styles.communityMutedSectionTitle, { color: palette.textStrong }]}>Muted users</Text>
                  <Text style={[styles.communityMutedSectionCopy, { color: palette.textSoft }]}>Blocked users' posts and replies stay hidden until you unblock them.</Text>

                  {blockedUsers.length ? blockedUsers.map((blockedUser, index) => (
                    <View
                      key={`blocked-user-${blockedUser.id}`}
                      style={[
                        styles.communityMutedUserRow,
                        index > 0 ? { borderTopWidth: 1, borderTopColor: palette.border } : null,
                      ]}
                    >
                      <Text style={[styles.communityMutedUserName, { color: palette.textStrong }]}>{blockedUser.name}</Text>
                      <Pressable
                        style={[styles.communityMutedActionButton, { backgroundColor: palette.accentSoft, borderColor: palette.borderStrong }]}
                        onPress={() => onUnblockUser?.(blockedUser.id, blockedUser.name)}
                      >
                        <Text style={[styles.communityMutedActionButtonText, { color: palette.accent }]}>Unblock</Text>
                      </Pressable>
                    </View>
                  )) : (
                    <Text style={[styles.communityMutedEmpty, { color: palette.textSoft }]}>No muted users yet.</Text>
                  )}
                </View>
              </ScrollView>
            </View>
          </SafeAreaView>
        </View>
      </Modal>

      <Modal visible={!!communityImageViewerUri} transparent animationType="fade" onRequestClose={closeCommunityImageViewer}>
        <View style={styles.communityImageViewerOverlay}>
          <Pressable style={styles.communityImageViewerBackdrop} onPress={closeCommunityImageViewer} />
          <SafeAreaView style={styles.communityImageViewerSafe}>
            <View style={styles.communityImageViewerHeader}>
              <Pressable style={styles.communityImageViewerClose} onPress={closeCommunityImageViewer}>
                <Ionicons name="close" size={20} color="#FFFFFF" />
              </Pressable>
            </View>
            {communityImageViewerUri ? (
              <Image source={{ uri: communityImageViewerUri }} style={styles.communityImageViewerImage} resizeMode="contain" />
            ) : null}
          </SafeAreaView>
        </View>
      </Modal>
    </View>
  );
}

function ViniChatModalNative({ visible, palette, themeStyles, coachPrompt, coinsBalance = 0, messages, draft, onDraftChange, onClose, onSend, sending }) {
  const insets = useSafeAreaInsets();
  const [inputHeight, setInputHeight] = useState(48);
  const [composerHeight, setComposerHeight] = useState(88);
  const [listKeyboardHeight, setListKeyboardHeight] = useState(0);
  const scrollRef = useRef(null);
  const scrollMetricsRef = useRef({
    contentHeight: 0,
    viewportHeight: 0,
    offsetY: 0,
  });
  const nearBottomRef = useRef(true);
  const normalizedCoinsBalance = Math.max(0, Number(coinsBalance || 0));
  const signalPulse = useRef(new Animated.Value(0)).current;
  const isViniKeyboardVisible = listKeyboardHeight > 0;
  const composerBottomInset = isViniKeyboardVisible ? 0 : Math.max(insets.bottom, 10);
  const messageListGap = 10;
  const ComposerDockComponent = hasKeyboardController ? KeyboardStickyView : KeyboardAvoidingView;
  const composerDockProps = hasKeyboardController
    ? { offset: { closed: 0, opened: 0 }, style: styles.viniComposerSticky }
    : {
      behavior: Platform.OS === 'ios' ? 'padding' : 'height',
      keyboardVerticalOffset: 0,
      style: styles.viniComposerSticky,
    };

  useEffect(() => {
    if (!visible) {
      setInputHeight(48);
      setComposerHeight(88);
      setListKeyboardHeight(0);
      scrollMetricsRef.current = {
        contentHeight: 0,
        viewportHeight: 0,
        offsetY: 0,
      };
      nearBottomRef.current = true;
    }
  }, [visible]);

  const syncNearBottomState = (patch = {}) => {
    const nextMetrics = {
      ...scrollMetricsRef.current,
      ...patch,
    };
    scrollMetricsRef.current = nextMetrics;

    const distanceFromBottom = Math.max(
      0,
      Number(nextMetrics.contentHeight || 0) - (Number(nextMetrics.offsetY || 0) + Number(nextMetrics.viewportHeight || 0)),
    );

    nearBottomRef.current = distanceFromBottom <= 72;
  };

  const scrollToViniEnd = (animated = true) => {
    requestAnimationFrame(() => {
      const contentHeight = Number(scrollMetricsRef.current.contentHeight || 0);
      const viewportHeight = Number(scrollMetricsRef.current.viewportHeight || 0);
      const nextOffset = Math.max(0, contentHeight - viewportHeight);
      scrollRef.current?.scrollTo({ y: nextOffset, animated });
    });
  };

  useEffect(() => {
    if (!visible) {
      return undefined;
    }

    const timeout = setTimeout(() => {
      scrollToViniEnd(true);
    }, 30);

    return () => clearTimeout(timeout);
  }, [messages, visible]);

  useEffect(() => {
    if (!visible) {
      return undefined;
    }

    if (!nearBottomRef.current) {
      return undefined;
    }

    const timeout = setTimeout(() => {
      scrollToViniEnd(false);
    }, Platform.OS === 'ios' ? 70 : 110);

    return () => clearTimeout(timeout);
  }, [composerHeight, inputHeight, listKeyboardHeight, visible, messages.length]);

  useEffect(() => {
    if (!visible) {
      return undefined;
    }

    const timeout = setTimeout(() => {
      if (nearBottomRef.current) {
        scrollToViniEnd(true);
      }
    }, 40);

    return () => clearTimeout(timeout);
  }, [inputHeight, visible]);

  useEffect(() => {
    if (Platform.OS !== 'android' || !visible) {
      return undefined;
    }

    const subscription = BackHandler.addEventListener('hardwareBackPress', () => {
      onClose?.();
      return true;
    });

    return () => subscription.remove();
  }, [onClose, visible]);

  useEffect(() => {
    if (!visible) {
      return undefined;
    }

    const handleKeyboardShow = (event) => {
      const nextHeight = Math.max(0, Number(event?.endCoordinates?.height || 0));
      setListKeyboardHeight(nextHeight);

      if (nearBottomRef.current) {
        const delay = Platform.OS === 'ios' ? 40 : 20;
        setTimeout(() => {
          scrollToViniEnd(true);
        }, delay);
      }
    };

    const handleKeyboardHide = () => {
      setListKeyboardHeight(0);
    };

    const showEvent = Platform.OS === 'ios' ? 'keyboardWillShow' : 'keyboardDidShow';
    const hideEvent = Platform.OS === 'ios' ? 'keyboardWillHide' : 'keyboardDidHide';
    const showSubscription = Keyboard.addListener(showEvent, handleKeyboardShow);
    const hideSubscription = Keyboard.addListener(hideEvent, handleKeyboardHide);
    const frameSubscription = Platform.OS === 'ios'
      ? Keyboard.addListener('keyboardWillChangeFrame', handleKeyboardShow)
      : null;

    return () => {
      showSubscription.remove();
      hideSubscription.remove();
      frameSubscription?.remove();
    };
  }, [visible]);

  useEffect(() => {
    if (!visible) {
      signalPulse.stopAnimation();
      signalPulse.setValue(0);
      return undefined;
    }

    const pulseLoop = Animated.loop(
      Animated.timing(signalPulse, {
        toValue: 1,
        duration: 1800,
        easing: Easing.out(Easing.ease),
        useNativeDriver: true,
      }),
    );

    signalPulse.setValue(0);
    pulseLoop.start();

    return () => {
      pulseLoop.stop();
      signalPulse.stopAnimation();
      signalPulse.setValue(0);
    };
  }, [signalPulse, visible]);

  const signalWavePrimaryStyle = {
    opacity: signalPulse.interpolate({
      inputRange: [0, 0.55, 1],
      outputRange: [0.32, 0.18, 0],
    }),
    transform: [
      {
        scale: signalPulse.interpolate({
          inputRange: [0, 1],
          outputRange: [0.72, 1.9],
        }),
      },
    ],
  };

  const signalWaveSecondaryStyle = {
    opacity: signalPulse.interpolate({
      inputRange: [0, 0.25, 0.8, 1],
      outputRange: [0, 0.18, 0.14, 0],
    }),
    transform: [
      {
        scale: signalPulse.interpolate({
          inputRange: [0, 0.2, 1],
          outputRange: [0.45, 0.58, 1.55],
        }),
      },
    ],
  };

  if (!visible) {
    return null;
  }

  const messageListBottomSpacerHeight = Math.max(
    composerHeight + listKeyboardHeight + messageListGap,
    composerHeight + composerBottomInset + messageListGap,
  );

  return (
    <View pointerEvents="box-none" style={styles.viniSheetPortal}>
      <View pointerEvents="none" style={styles.viniSheetBackdrop} />
      <View pointerEvents="box-none" style={styles.viniSheetLayer}>
        <SafeAreaView
          edges={['top']}
          style={[
            styles.viniSheetSurface,
            {
              backgroundColor: palette.panel,
              borderColor: palette.borderStrong,
            },
          ]}
        >
          <View style={[styles.viniHeader, { borderBottomColor: palette.borderStrong }]}>
            <LinearGradient
              colors={['#4c1d95', '#6d28d9', '#8b5cf6']}
              start={{ x: 0, y: 0 }}
              end={{ x: 1, y: 1 }}
              style={styles.viniBrandPill}
            >
              <View style={styles.viniBrandIconWrap}>
                <Ionicons name="sparkles" size={16} color="#F7FFFB" />
              </View>
              <LinearGradient
                colors={['rgba(255,255,255,0.06)', 'rgba(255,255,255,0.0)']}
                start={{ x: 0, y: 0 }}
                end={{ x: 1, y: 1 }}
                style={styles.viniBrandSheen}
              />
              <View style={styles.viniBrandTextWrap}>
                <Text style={styles.viniBrandEyebrow}>VINI AI</Text>
                <Text style={styles.viniBrandTitle}>Exam Mentor</Text>
              </View>
            </LinearGradient>

            <View style={styles.viniSignalWrap}>
              <Animated.View style={[styles.viniSignalWave, styles.viniSignalWavePrimary, signalWavePrimaryStyle]} />
              <Animated.View style={[styles.viniSignalWave, styles.viniSignalWaveSecondary, signalWaveSecondaryStyle]} />
              <View style={styles.viniSignalCore}>
                <View style={styles.viniSignalDot} />
              </View>
            </View>

            <View style={styles.viniHeaderActions}>
              <View style={[styles.viniCoinPill, { backgroundColor: palette.accentSoft, borderColor: palette.borderStrong }]}>
                <View style={styles.viniCoinIcon}>
                  <View style={styles.viniCoinIconInner} />
                </View>
                <Text style={[styles.viniCoinText, { color: palette.textStrong }]}>{normalizedCoinsBalance}</Text>
              </View>
              <Pressable style={[styles.iconButton, themeStyles.iconButton, styles.viniHeaderClose]} onPress={onClose}>
                <Ionicons name="close-outline" size={20} color={palette.textStrong} />
              </Pressable>
            </View>
          </View>

          <View style={{ paddingHorizontal: 18, paddingTop: 8, paddingBottom: 2 }}>
            <Text style={{ color: palette.textSoft, fontSize: 11.5, lineHeight: 16 }}>
              AI-generated guidance. Verify important facts. Exam results are not guaranteed.
            </Text>
          </View>

          <View style={styles.viniSheetBody}>
            <ScrollView
              ref={scrollRef}
              style={styles.viniMessages}
              contentContainerStyle={styles.viniMessagesContent}
              showsVerticalScrollIndicator={false}
              scrollEventThrottle={16}
              keyboardDismissMode={Platform.OS === 'ios' ? 'interactive' : 'on-drag'}
              keyboardShouldPersistTaps="handled"
              onLayout={(event) => {
                syncNearBottomState({
                  viewportHeight: Number(event?.nativeEvent?.layout?.height || 0),
                });
              }}
              onScroll={(event) => {
                syncNearBottomState({
                  offsetY: Number(event?.nativeEvent?.contentOffset?.y || 0),
                  viewportHeight: Number(event?.nativeEvent?.layoutMeasurement?.height || 0),
                });
              }}
              onContentSizeChange={(_width, height) => {
                syncNearBottomState({
                  contentHeight: Number(height || 0),
                });

                if (nearBottomRef.current) {
                  scrollToViniEnd(true);
                }
              }}
            >
              {!messages.length ? (
                <View style={[styles.viniIntroCard, { backgroundColor: palette.accentSoft, borderColor: palette.borderStrong }]}>
                  <Text style={[styles.viniIntroText, { color: palette.textStrong }]}>Poocho jo bhi exam, topic, mock mistake, formula, ya current affairs se related ho.</Text>
                  {!!coachPrompt && <Text style={[styles.viniIntroSubtext, { color: palette.textSoft }]}>{coachPrompt}</Text>}
                </View>
              ) : null}

              {messages.map((item) => (
                <View key={item.id} style={[styles.viniBubbleRow, item.role === 'user' ? styles.viniBubbleRowUser : styles.viniBubbleRowAssistant]}>
                  <View style={[
                    styles.viniBubble,
                    item.role === 'user'
                      ? [styles.viniBubbleUser, { backgroundColor: palette.accent }]
                      : [styles.viniBubbleAssistant, { backgroundColor: palette.accentSoft, borderColor: palette.borderStrong }],
                  ]}>
                    <Text style={[styles.viniBubbleText, { color: item.role === 'user' ? '#ffffff' : palette.textStrong }]}>{item.text}</Text>
                  </View>
                </View>
              ))}

              {sending ? (
                <View style={[styles.viniBubbleRow, styles.viniBubbleRowAssistant]}>
                  <View style={[styles.viniBubble, styles.viniThinkingBubble, { backgroundColor: palette.accentSoft, borderColor: palette.borderStrong }]}>
                    <ActivityIndicator color={palette.accent} size="small" />
                    <Text style={[styles.viniThinkingText, { color: palette.textSoft }]}>Vini is Thinking...</Text>
                  </View>
                </View>
              ) : null}

              <View style={{ height: messageListBottomSpacerHeight, flexShrink: 0 }} />
            </ScrollView>

            <ComposerDockComponent {...composerDockProps}>
              <View
                onLayout={(event) => {
                  const nextHeight = Math.max(72, Math.ceil(Number(event?.nativeEvent?.layout?.height || 0)));
                  setComposerHeight((current) => current === nextHeight ? current : nextHeight);
                }}
                style={[
                  styles.viniComposer,
                  {
                    backgroundColor: palette.panel,
                    borderTopColor: palette.borderStrong,
                    paddingBottom: composerBottomInset,
                  },
                ]}
              >
                <TextInput
                  style={[
                    styles.viniInput,
                    {
                      height: inputHeight,
                      color: palette.textStrong,
                      backgroundColor: palette.accentSoft,
                      borderColor: palette.borderStrong,
                    },
                  ]}
                  placeholder="Ask Vini about a topic, current affairs, ya mock mistake..."
                  placeholderTextColor={palette.muted}
                  multiline
                  blurOnSubmit={false}
                  scrollEnabled={inputHeight >= 120}
                  textAlignVertical="top"
                  value={draft}
                  onChangeText={onDraftChange}
                  onFocus={() => {
                    scrollToViniEnd(true);
                  }}
                  onContentSizeChange={(event) => {
                    const measured = Number(event?.nativeEvent?.contentSize?.height || 48);
                    const nextHeight = Math.max(48, Math.min(120, Math.ceil(measured) + 12));
                    setInputHeight((current) => current === nextHeight ? current : nextHeight);
                  }}
                />
                <Pressable
                  style={({ pressed }) => [styles.viniSendButton, { backgroundColor: palette.accent, opacity: sending || !draft.trim() ? 0.55 : 1 }, getButtonPressState(pressed)]}
                  disabled={sending || !draft.trim()}
                  onPress={onSend}
                >
                  <Ionicons name="send-outline" size={18} color="#ffffff" />
                </Pressable>
              </View>
            </ComposerDockComponent>
          </View>
        </SafeAreaView>
      </View>
    </View>
  );
}

function formatProfilePlanLabel(planType) {
  const normalized = String(planType || '').toLowerCase();

  if (normalized === 'premium') return 'Premium';
  if (normalized === 'free') return 'Free';
  if (normalized === 'trial') return 'Trial';

  return normalized ? capitalize(normalized) : '--';
}

function formatProfileDateLabel(value) {
  if (!value) {
    return '--';
  }

  const parsed = new Date(value);
  if (Number.isNaN(parsed.getTime())) {
    return '--';
  }

  return parsed.toLocaleDateString([], { day: '2-digit', month: 'short', year: 'numeric' });
}

function getProfileDailyLimitLabel(planRule = {}) {
  const subjectLimit = Number(planRule?.daily_subject_practice_limit || 0);
  const randomLimit = Number(planRule?.daily_random_practice_limit || 0);
  const mockLimit = Number(planRule?.daily_mock_limit || 0);
  const weeklyMockLimit = Number(planRule?.weekly_mock_limit || 0);

  if (subjectLimit > 0) return `${subjectLimit} Q/Day`;
  if (randomLimit > 0) return `${randomLimit} Q/Day`;
  if (mockLimit > 0) return `${mockLimit} Mock/Day`;
  if (weeklyMockLimit > 0) return `${weeklyMockLimit} Mock/Week`;

  return '--';
}

function buildProfileWebUrl(path) {
  const trimmed = String(API_ROOT_URL || '').trim();

  if (!trimmed || !/^https?:\/\//i.test(trimmed)) {
    return null;
  }

  try {
    return new URL(path, trimmed).toString();
  } catch {
    return null;
  }
}

function buildReferralInvitePayloadNative(user = {}, branding = null) {
  const referralCode = `${user?.referral_code || ''}`.trim();
  const brandName = `${branding?.website_name || branding?.app_name || 'Vertex Exam'}`.trim() || 'Vertex Exam';
  const inviteUrl = referralCode ? buildProfileWebUrl(`/refer/${encodeURIComponent(referralCode)}`) : null;
  const inviteMessage = referralCode
    ? `Join ${brandName} with my referral code ${referralCode}. Open my invite here: ${inviteUrl || buildProfileWebUrl('/') || ''}`
    : '';

  return {
    referralCode,
    brandName,
    inviteUrl,
    inviteMessage,
  };
}

function resolveApiAssetUrl(path) {
  const value = `${path || ''}`.trim();
  if (!value) {
    return '';
  }

  const trimmed = String(API_ROOT_URL || '').trim();
  const hasHttpApiRoot = trimmed && /^https?:\/\//i.test(trimmed);

  if (/^https?:/i.test(value)) {
    if (!hasHttpApiRoot) {
      return value;
    }

    try {
      const incomingUrl = new URL(value);
      const apiRootUrl = new URL(trimmed);

      if (
        incomingUrl.origin !== apiRootUrl.origin
        && (
          incomingUrl.pathname.startsWith('/vertexexamai/')
          || incomingUrl.pathname.startsWith('/storage/')
        )
      ) {
        return `${apiRootUrl.origin}${incomingUrl.pathname}${incomingUrl.search}${incomingUrl.hash}`;
      }
    } catch {
      return value;
    }

    return value;
  }

  if (/^(file:|content:|data:)/i.test(value)) {
    return value;
  }

  if (!hasHttpApiRoot) {
    return value;
  }

  try {
    return new URL(value, trimmed.endsWith('/') ? trimmed : `${trimmed}/`).toString();
  } catch {
    return value;
  }
}

function renderQuestionDiagramNative(diagram, palette, keyPrefix = 'question-diagram') {
  const uri = resolveApiAssetUrl(diagram?.url || '');
  if (!uri) {
    return null;
  }
  const width = Number(diagram?.width || 0);
  const height = Number(diagram?.height || 0);
  const displayHeight = height > width * 1.05 ? 280 : width > height * 1.1 ? 220 : 244;

  const meta = [];
  if (diagram?.width && diagram?.height) {
    meta.push(`${diagram.width} x ${diagram.height}px`);
  }
  if (diagram?.size_bytes) {
    meta.push(`${(Number(diagram.size_bytes) / 1024).toFixed(1)} KB`);
  }

  return (
    <View key={keyPrefix} style={{ marginTop: 14, borderRadius: 18, padding: 12, backgroundColor: palette.panelSoft, borderWidth: 1, borderColor: palette.border }}>
      <View style={{ marginBottom: 10, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
        <Text style={{ color: palette.textSoft, fontSize: 11, letterSpacing: 1.6, textTransform: 'uppercase' }}>Diagram</Text>
        {meta.length > 0 ? (
          <Text style={{ marginLeft: 12, flexShrink: 1, color: palette.textSoft, fontSize: 11, lineHeight: 15, textAlign: 'right' }}>{meta.join(' | ')}</Text>
        ) : null}
      </View>
      <Image
        source={{ uri }}
        style={{ width: '100%', height: displayHeight, borderRadius: 14, backgroundColor: '#ffffff' }}
        resizeMode="contain"
      />
    </View>
  );
}

function appendClientAssetVersion(url, version = Date.now()) {
  if (!url) {
    return '';
  }

  const separator = url.includes('?') ? '&' : '?';
  return `${url}${separator}refresh=${version}`;
}

function normalizeImageExtension(extension) {
  const normalized = String(extension || '').trim().toLowerCase().replace(/^\./, '');
  if (normalized === 'jpg' || normalized === 'jpeg') return 'jpg';
  if (normalized === 'png') return 'png';
  if (normalized === 'gif') return 'gif';
  if (normalized === 'webp') return 'webp';
  return 'jpg';
}

function normalizeImageMimeType(mimeType, extension) {
  const normalizedMimeType = String(mimeType || '').trim().toLowerCase();
  if (normalizedMimeType === 'image/jpeg' || normalizedMimeType === 'image/jpg' || normalizedMimeType === 'image/pjpeg') {
    return 'image/jpeg';
  }
  if (normalizedMimeType === 'image/png' || normalizedMimeType === 'image/x-png') {
    return 'image/png';
  }
  if (normalizedMimeType === 'image/gif') {
    return 'image/gif';
  }
  if (normalizedMimeType === 'image/webp') {
    return 'image/webp';
  }

  return {
    jpg: 'image/jpeg',
    png: 'image/png',
    gif: 'image/gif',
    webp: 'image/webp',
  }[normalizeImageExtension(extension)] || 'image/jpeg';
}

function buildNativeImageUploadPayload(asset, fallbackName) {
  if (!asset?.uri) return null;

  const uri = String(asset.uri);
  const fileNameFromUri = uri.split('?')[0].split('/').pop();
  const rawFileName = asset.fileName || fileNameFromUri || fallbackName;
  const rawExtension = rawFileName.split('.').pop();
  const normalizedExtension = normalizeImageExtension(rawExtension);
  const hasSupportedExtension = /\.(jpe?g|png|gif|webp)$/i.test(rawFileName);
  const fileName = hasSupportedExtension ? rawFileName : `${fallbackName.replace(/\.[^.]+$/, '')}.${normalizedExtension}`;

  return {
    uri,
    name: fileName,
    type: normalizeImageMimeType(asset.mimeType, normalizedExtension),
  };
}

function ProfileScreen({
  bootstrap,
  busy,
  onSaveProfile,
  onVerifyProfileUpdate,
  onResendProfileUpdateOtp,
  onChangePassword,
  onDeleteAccount,
  onWithdrawDeleteAccount,
  onLogout,
  onOpenUpgrade,
  onToast,
  onShowPermissionPrompt,
  onOpenAppPermissions,
  onSyncAppPermissions,
  branding = null,
}) {
  const { width: screenWidth } = useWindowDimensions();
  const insets = useSafeAreaInsets();
  const { palette, themeStyles, theme } = useThemeMode();
  const isSmallPhone = screenWidth < 360;
  const isTablet = screenWidth >= 768;
  const contentPadding = isTablet ? 24 : (isSmallPhone ? 12 : 16);
  const initialState = profileStateDistricts[bootstrap.user.state] ? bootstrap.user.state : '';
  const initialDistrict = initialState && profileStateDistricts[initialState]?.includes(bootstrap.user.district || '')
    ? bootstrap.user.district
    : '';
  const [subScreen, setSubScreen] = useState('main');
  const [openAccordion, setOpenAccordion] = useState(null);
  const [openDropdown, setOpenDropdown] = useState(null);
  const [muteVoiceAssistant, setMuteVoiceAssistant] = useState(false);
  const [playbackSpeed, setPlaybackSpeed] = useState('1x');
  const [avatarAsset, setAvatarAsset] = useState(null);
  const [avatarPreview, setAvatarPreview] = useState(resolveApiAssetUrl(bootstrap.user.avatar_url || ''));
  const [avatarUploadProgress, setAvatarUploadProgress] = useState(null);
  const [profileForm, setProfileForm] = useState({
    name: bootstrap.user.name || '',
    phone: bootstrap.user.phone || '',
    state: initialState,
    district: initialDistrict,
    selected_exam_id: String(bootstrap.catalog.exam_id || bootstrap.catalog.exams?.[0]?.id || ''),
  });
  const [passwordForm, setPasswordForm] = useState({
    old_password: '',
    new_password: '',
    confirm_password: '',
  });
  const [passwordErrors, setPasswordErrors] = useState({});
  const [logoutConfirmVisible, setLogoutConfirmVisible] = useState(false);
  const [deleteAccountVisible, setDeleteAccountVisible] = useState(false);
  const [deleteAccountForm, setDeleteAccountForm] = useState({
    current_password: '',
    confirmation: '',
  });
  const [accountDeletionRequest, setAccountDeletionRequest] = useState(bootstrap.user.account_deletion_request || null);
  const [profileUpdateVerification, setProfileUpdateVerification] = useState(bootstrap.user.profile_update_verification || null);
  const [profileOtp, setProfileOtp] = useState('');
  const profilePhoneChanged = `${profileForm.phone || ''}`.trim() !== `${bootstrap.user.phone || ''}`.trim();
  const profilePrimaryActionLabel = profileUpdateVerification
    ? 'Submit Changes'
    : (profilePhoneChanged ? 'Send OTP' : 'Submit Changes');
  const profilePrimaryActionBusyLabel = profileUpdateVerification
    ? 'Submitting...'
    : (profilePhoneChanged ? 'Sending OTP...' : 'Submitting...');

  const isPremium = bootstrap.user.plan_type === 'premium';
  const examOptions = getMobileProfileExamOptions(bootstrap);
  const districtOptions = useMemo(() => profileStateDistricts[profileForm.state] || [], [profileForm.state]);
  const resolvedContentPadding = 16;
  const isDarkTheme = theme === 'dark';
  const planLabel = formatProfilePlanLabel(bootstrap.user.plan_type);
  const planEndsAt = formatProfileDateLabel(bootstrap.user.premium_ends_at || bootstrap.user.trial_ends_at || null);
  const deletionScheduledLabel = formatProfileDateLabel(accountDeletionRequest?.scheduled_for || null);
  const coinsBalance = Math.max(0, Number(bootstrap.wallet?.coins_balance ?? bootstrap.referral?.coins ?? 0));
  const coinsLine = `${coinsBalance} coin${coinsBalance === 1 ? '' : 's'} left`;
  const dailyLimitLabel = getProfileDailyLimitLabel(bootstrap.plan_rule);
  const termsUrl = buildProfileWebUrl('/terms-and-conditions');
  const privacyUrl = buildProfileWebUrl('/privacy-policy');
  const contactUsUrl = buildProfileWebUrl('/contact-us');
  const faqPageUrl = buildProfileWebUrl('/faq');
  const refundCancellationUrl = buildProfileWebUrl('/refund-and-cancellation');
  const supportEmail = `${branding?.support_email || bootstrap?.platform?.branding?.support_email || 'support@vertexexam.in'}`.trim();
  const supportWhatsapp = `${branding?.support_whatsapp || bootstrap?.platform?.branding?.support_whatsapp || ''}`.trim();
  const faqUrl = `${faqPageUrl || branding?.faq_url || bootstrap?.platform?.branding?.faq_url || ''}`.trim();
  const supportWhatsappUrl = supportWhatsapp
    ? `https://wa.me/${supportWhatsapp.replace(/\D+/g, '')}`
    : '';
  const neutralCardStyle = {
    backgroundColor: palette.panel,
    borderColor: palette.borderStrong,
    shadowColor: palette.textStrong,
  };
  const heroCardStyle = {
    backgroundColor: palette.panel,
    borderColor: palette.borderStrong,
    shadowColor: palette.textStrong,
  };
  const heroMetaCardStyle = {
    backgroundColor: palette.panelSoft,
    borderColor: palette.borderStrong,
  };
  const heroBadgeStyle = {
    backgroundColor: isDarkTheme ? 'rgba(245,158,11,0.18)' : '#FEF3C7',
  };
  const heroBadgeTextColor = isDarkTheme ? '#FCD34D' : '#B45309';
  const heroActionButtonStyle = {
    backgroundColor: isDarkTheme ? 'rgba(255,255,255,0.04)' : '#FFFFFF',
    borderColor: isDarkTheme ? 'rgba(216,180,254,0.32)' : '#D8B4FE',
  };
  const heroActionTextColor = isDarkTheme ? '#C4B5FD' : '#7C3AED';
  const summaryCardStyle = {
    backgroundColor: isDarkTheme ? 'rgba(249,115,22,0.12)' : '#FFF7ED',
    borderColor: isDarkTheme ? 'rgba(249,115,22,0.24)' : '#FED7AA',
    shadowColor: isDarkTheme ? '#000000' : '#FDBA74',
  };
  const summaryBlockStyle = {
    backgroundColor: isDarkTheme ? 'rgba(255,255,255,0.04)' : 'rgba(255,255,255,0.72)',
    borderColor: isDarkTheme ? 'rgba(249,115,22,0.18)' : '#FED7AA',
  };
  const summaryLabelColor = isDarkTheme ? '#FDBA74' : '#9A3412';
  const destructiveButtonStyle = {
    backgroundColor: palette.panel,
    borderColor: '#EF4444',
  };
  const modalSurfaceStyle = {
    backgroundColor: palette.panel,
    borderColor: palette.borderStrong,
  };
  const modalCancelButtonStyle = {
    backgroundColor: palette.panelSoft,
    borderColor: palette.borderStrong,
  };

  const openExternalUrl = async (url, fallbackMessage) => {
    if (!url) {
      onToast(fallbackMessage);
      return;
    }

    try {
      await Linking.openURL(url);
    } catch (error) {
      onToast(error.message || fallbackMessage);
    }
  };

  const handleContactSupport = () => {
    if (contactUsUrl) {
      openExternalUrl(contactUsUrl, 'Contact support page is not available right now.');
      return;
    }

    if (supportWhatsappUrl) {
      openExternalUrl(supportWhatsappUrl, 'Support contact is not configured yet.');
      return;
    }

    if (supportEmail) {
      openExternalUrl(`mailto:${supportEmail}`, 'Support contact is not configured yet.');
      return;
    }

    onToast('Support contact is not configured yet.');
  };

  const handleReportIssue = () => {
    if (supportEmail) {
      openExternalUrl(`mailto:${supportEmail}?subject=${encodeURIComponent('Vertex Exam App Issue')}`, 'Issue reporting is not configured yet.');
      return;
    }

    onToast('Issue reporting is not configured yet.');
  };

  const handleBillingHelp = () => {
    if (refundCancellationUrl) {
      openExternalUrl(refundCancellationUrl, 'Refund and cancellation page is not available right now.');
      return;
    }

    openExternalUrl(`mailto:${supportEmail}?subject=${encodeURIComponent('Refund / Cancellation / Billing Help')}`, 'Billing help contact is not configured yet.');
  };

  const handleLogoutConfirm = async () => {
    try {
      await onLogout();
      setLogoutConfirmVisible(false);
    } catch {
      setLogoutConfirmVisible(false);
    }
  };

  const handleDeleteAccount = async () => {
    if (accountDeletionRequest) {
      try {
        await onWithdrawDeleteAccount?.();
        setAccountDeletionRequest(null);
        setDeleteAccountVisible(false);
        setDeleteAccountForm({ current_password: '', confirmation: '' });
        onToast('Your account deletion request has been withdrawn.');
      } catch (error) {
        onToast(error.message || 'Unable to withdraw the delete request right now.');
      }

      return;
    }

    const confirmation = `${deleteAccountForm.confirmation || ''}`.trim().toUpperCase();
    if (confirmation !== 'DELETE') {
      onToast('Type DELETE to confirm account deletion.');
      return;
    }

    if (!deleteAccountForm.current_password.trim()) {
      onToast('Enter your current password to delete the account.');
      return;
    }

    try {
      const response = await onDeleteAccount?.({
        current_password: deleteAccountForm.current_password,
        confirmation: 'DELETE',
      });
      setAccountDeletionRequest(response?.deletion_request || null);
      setDeleteAccountForm({ current_password: '', confirmation: '' });
      onToast(response?.message || 'Your account deletion has been scheduled.');
    } catch (error) {
      onToast(error.message || 'Unable to delete account right now.');
    }
  };

  useEffect(() => {
    setOpenDropdown(null);
  }, [subScreen]);

  useEffect(() => {
    if (profileForm.district && !districtOptions.includes(profileForm.district)) {
      setProfileForm((current) => current.district ? {
        ...current,
        district: '',
      } : current);
    }
  }, [districtOptions, profileForm.district]);

  useEffect(() => {
    if (avatarAsset?.uri) {
      return;
    }

    setAvatarPreview(resolveApiAssetUrl(bootstrap.user.avatar_url || ''));
  }, [avatarAsset, bootstrap.user.avatar_url]);

  useEffect(() => {
    setAccountDeletionRequest(bootstrap.user.account_deletion_request || null);
  }, [bootstrap.user.account_deletion_request]);

  useEffect(() => {
    setProfileUpdateVerification(bootstrap.user.profile_update_verification || null);
  }, [bootstrap.user.profile_update_verification]);

  useEffect(() => {
    if (Platform.OS !== 'android' || subScreen === 'main') {
      return undefined;
    }

    const subscription = BackHandler.addEventListener('hardwareBackPress', () => {
      setSubScreen('main');
      return true;
    });

    return () => subscription.remove();
  }, [subScreen]);

  const toggleAccordion = (value) => {
    setOpenAccordion((current) => current === value ? null : value);
  };

  const createAvatarUploadPayload = (asset, fallbackName) => {
    if (!asset?.uri) {
      return null;
    }

    const uri = String(asset.uri);
    const fileNameFromUri = uri.split('?')[0].split('/').pop();
    const rawFileName = asset.fileName || fileNameFromUri || fallbackName;
    const rawExtension = String(rawFileName.split('.').pop() || '').trim().toLowerCase().replace(/^\./, '');
    const normalizedExtension = rawExtension === 'jpeg' ? 'jpg' : (
      rawExtension === 'png' || rawExtension === 'gif' || rawExtension === 'webp' || rawExtension === 'jpg'
        ? rawExtension
        : 'jpg'
    );
    const hasSupportedExtension = /\.(jpe?g|png|gif|webp)$/i.test(rawFileName);
    const fileName = hasSupportedExtension ? rawFileName : `${fallbackName.replace(/\.[^.]+$/, '')}.${normalizedExtension}`;
    const normalizedMimeType = String(asset.mimeType || '').trim().toLowerCase();
    const type = normalizedMimeType === 'image/png' || normalizedMimeType === 'image/x-png'
      ? 'image/png'
      : normalizedMimeType === 'image/gif'
        ? 'image/gif'
        : normalizedMimeType === 'image/webp'
          ? 'image/webp'
          : 'image/jpeg';

    return {
      uri,
      name: fileName,
      type,
    };
  };

  const applyProfileAvatarAsset = (asset) => {
    if (!asset) return;

    setAvatarAsset(asset);
    setAvatarPreview(asset.uri);
    setAvatarUploadProgress(null);
  };

  const requestProfileImageFromSource = async (source) => {
    if (Platform.OS === 'web') {
      const result = source === 'camera'
        ? await ImagePicker.launchCameraAsync({
          mediaTypes: ['images'],
          quality: 0.8,
          allowsEditing: true,
          aspect: [1, 1],
        })
        : await ImagePicker.launchImageLibraryAsync({
          mediaTypes: ['images'],
          quality: 0.8,
          allowsEditing: true,
          aspect: [1, 1],
        });

      if (result.canceled || !result.assets?.[0]) return false;

      applyProfileAvatarAsset(result.assets[0]);
      return true;
    }

    const isCamera = source === 'camera';
    const usesSystemPhotoPicker = !isCamera && usesAndroidSystemPhotoPicker();
    const currentPermission = usesSystemPhotoPicker
      ? { granted: true, canAskAgain: false }
      : (isCamera
        ? await ImagePicker.getCameraPermissionsAsync()
        : await ImagePicker.getMediaLibraryPermissionsAsync());

    let granted = Boolean(currentPermission?.granted);

    if (!granted && currentPermission?.canAskAgain !== false) {
      const requestedPermission = isCamera
        ? await ImagePicker.requestCameraPermissionsAsync()
        : await ImagePicker.requestMediaLibraryPermissionsAsync();
      granted = Boolean(requestedPermission?.granted);
    }

    await onSyncAppPermissions?.();

    if (!granted) {
      onToast(isCamera ? 'Camera access was denied.' : 'Photo access was denied.');
      return false;
    }

    const result = isCamera
      ? await ImagePicker.launchCameraAsync({
        mediaTypes: ['images'],
        quality: 0.8,
        allowsEditing: true,
        aspect: [1, 1],
      })
      : await ImagePicker.launchImageLibraryAsync({
        mediaTypes: ['images'],
        quality: 0.8,
        allowsEditing: true,
        aspect: [1, 1],
      });

    if (result.canceled || !result.assets?.[0]) return false;

    applyProfileAvatarAsset(result.assets[0]);
    return true;
  };

  const pickProfileImage = () => {
    Alert.alert('Profile photo', 'Choose how you want to update your profile photo.', [
      {
        text: 'Take photo',
        onPress: () => onShowPermissionPrompt?.({
          icon: 'camera-outline',
          title: 'Allow camera access',
          body: 'Camera access allow karein taaki aap profile photo capture kar saken.',
          allowLabel: 'Allow camera',
          denyLabel: 'Not now',
        }, {
          onAllow: () => requestProfileImageFromSource('camera'),
        }),
      },
      {
        text: 'Choose from gallery',
        onPress: () => onShowPermissionPrompt?.({
          icon: 'images-outline',
          title: 'Allow photo access',
          body: 'Photo access allow karein taaki aap profile photo select aur upload kar saken.',
          allowLabel: 'Allow photos',
          denyLabel: 'Not now',
        }, {
          onAllow: () => requestProfileImageFromSource('gallery'),
        }),
      },
      { text: 'Cancel', style: 'cancel' },
    ]);
  };

  const submitProfile = async () => {
    const body = new FormData();
    body.append('name', profileForm.name);
    body.append('phone', profileForm.phone);
    body.append('state', profileForm.state);
    body.append('district', profileForm.district);
    body.append('selected_exam_id', profileForm.selected_exam_id);
    body.append('preferred_language', bootstrap.user.preferred_language || 'english');
    if (bootstrap.user.target_exam_date) {
      body.append('target_exam_date', bootstrap.user.target_exam_date);
    }
    if (avatarAsset?.uri) {
      const avatarPayload = createAvatarUploadPayload(avatarAsset, `profile-avatar-${Date.now()}.jpg`);
      if (avatarPayload) {
        body.append('avatar', avatarPayload);
      }
    }

    try {
      if (avatarAsset?.uri) {
        setAvatarUploadProgress(0);
      } else {
        setAvatarUploadProgress(null);
      }

      const response = await onSaveProfile(body, {
        onUploadProgress: (event) => {
          const total = Number(event?.total || 0);
          const loaded = Number(event?.loaded || 0);
          if (total > 0) {
            setAvatarUploadProgress(Math.max(0, Math.min(100, Math.round((loaded / total) * 100))));
          }
        },
      });
      if (avatarAsset?.uri) {
        setAvatarUploadProgress(100);
        await new Promise((resolve) => setTimeout(resolve, 320));
      }
      setAvatarUploadProgress(null);
      setAvatarAsset(null);
      const refreshedBootstrap = response?.bootstrap || null;
      const refreshedUser = refreshedBootstrap?.user || null;
      const refreshedCatalog = refreshedBootstrap?.catalog || null;
      const refreshedState = profileStateDistricts[refreshedUser?.state] ? refreshedUser.state : '';
      const refreshedDistrict = refreshedState && profileStateDistricts[refreshedState]?.includes(refreshedUser?.district || '')
        ? refreshedUser.district
        : '';

      if (refreshedUser) {
        setProfileForm({
          name: refreshedUser.name || '',
          phone: refreshedUser.phone || '',
          state: refreshedState,
          district: refreshedDistrict,
          selected_exam_id: String(refreshedCatalog?.exam_id || profileForm.selected_exam_id || ''),
        });
        setAvatarPreview(resolveApiAssetUrl(refreshedUser?.avatar_url || ''));
      }

      setProfileUpdateVerification(response?.verification || null);
      setProfileOtp('');

      if (response?.status === 'saved') {
        setSubScreen('main');
        onToast(response?.message || 'Profile updated successfully.');
        return;
      }

      onToast(response?.message || 'OTP sent to your WhatsApp number. Verify it to save phone number changes.');
    } catch (error) {
      setAvatarUploadProgress(null);
      onToast(error.message || 'Unable to update profile.');
    }
  };

  const submitProfileOtp = async () => {
    if (!profileUpdateVerification?.verification_token) {
      onToast('No active profile update verification was found.');
      return;
    }

    if (!`${profileOtp || ''}`.trim()) {
      onToast('Enter the OTP sent to your WhatsApp number.');
      return;
    }

    try {
      const response = await onVerifyProfileUpdate?.({
        verification_token: profileUpdateVerification.verification_token,
        otp: `${profileOtp || ''}`.trim(),
      });
      const refreshedUser = response?.bootstrap?.user || null;
      const refreshedCatalog = response?.bootstrap?.catalog || null;
      const refreshedState = profileStateDistricts[refreshedUser?.state] ? refreshedUser.state : '';
      const refreshedDistrict = refreshedState && profileStateDistricts[refreshedState]?.includes(refreshedUser?.district || '')
        ? refreshedUser.district
        : '';
      const latestAvatarUrl = resolveApiAssetUrl(refreshedUser?.avatar_url || '');
      if (latestAvatarUrl) {
        setAvatarPreview(latestAvatarUrl);
      }
      if (refreshedUser) {
        setProfileForm({
          name: refreshedUser.name || '',
          phone: refreshedUser.phone || '',
          state: refreshedState,
          district: refreshedDistrict,
          selected_exam_id: String(refreshedCatalog?.exam_id || profileForm.selected_exam_id || ''),
        });
      }
      setProfileUpdateVerification(null);
      setProfileOtp('');
      setSubScreen('main');
      onToast(response?.message || 'Profile updated successfully.');
    } catch (error) {
      onToast(error.message || 'Unable to verify profile OTP.');
    }
  };

  const resendProfileOtp = async () => {
    if (!profileUpdateVerification?.verification_token) {
      onToast('No active profile update verification was found.');
      return;
    }

    try {
      const response = await onResendProfileUpdateOtp?.({
        verification_token: profileUpdateVerification.verification_token,
      });
      setProfileUpdateVerification(response?.verification || profileUpdateVerification);
      onToast(response?.message || 'A fresh OTP has been sent to your WhatsApp number.');
    } catch (error) {
      onToast(error.message || 'Unable to resend OTP right now.');
    }
  };

  const submitPassword = async () => {
    const errors = validateMobileProfilePassword(passwordForm);
    setPasswordErrors(errors);
    if (Object.keys(errors).length > 0) return;

    try {
      await onChangePassword({
        old_password: passwordForm.old_password,
        new_password: passwordForm.new_password,
        new_password_confirmation: passwordForm.confirm_password,
      });
      setPasswordForm({ old_password: '', new_password: '', confirm_password: '' });
      setPasswordErrors({});
      setSubScreen('main');
      onToast('Password updated successfully.');
    } catch (error) {
      onToast(error.message || 'Unable to update password.');
      setPasswordErrors((current) => ({
        ...current,
        old_password: error.message || 'Unable to update password.',
      }));
    }
  };

  if (subScreen === 'edit') {
    return (
      <View style={styles.profileScreen}>
        <AppPageBannerNative
          title="Profile"
          subtitle="Manage your account."
          branding={branding}
          tone="profile"
          rightContent={<HeaderThemeToggleButton />}
          bleed
          bleedInset={resolvedContentPadding}
          subtitleLines={1}
          icon="person-outline"
          heightOverride={46}
          titleFontSize={20}
          titleFontWeight="800"
          innerPaddingVertical={4}
          marginBottomOverride={0}
        />
        <View style={styles.profileSubHeader}>
          <Pressable style={({ pressed }) => [styles.backButton, themeStyles.backButton, getButtonPressState(pressed)]} onPress={() => setSubScreen('main')}>
            <Ionicons name="chevron-back-outline" size={18} color={palette.textStrong} />
            <Text style={[styles.backButtonText, themeStyles.backButtonText]}>Back</Text>
          </Pressable>
          <Text style={[styles.profileSubTitle, { color: palette.textStrong }]}>Edit Profile</Text>
        </View>

        <View style={[styles.profileCard, { backgroundColor: palette.panel, borderColor: palette.borderStrong, shadowColor: palette.textStrong }]}>
          <View style={styles.profileEditHero}>
            <ProfileAvatarNative avatarUrl={avatarPreview} name={profileForm.name} onPress={pickProfileImage} palette={palette} uploadProgress={avatarUploadProgress} />
            <View style={{ flex: 1 }}>
              <Text style={[styles.profileHeaderName, { color: palette.textStrong }]}>{profileForm.name}</Text>
              <Text style={[styles.profileSecondaryText, { color: palette.textSoft }]}>Upload or change your profile image</Text>
            </View>
          </View>

          <View style={styles.profileFormStack}>
            <ProfileField label="Name" value={profileForm.name} onChangeText={(name) => setProfileForm((current) => ({ ...current, name }))} palette={palette} />
            <ProfileField label="WhatsApp Number" value={profileForm.phone} onChangeText={(phone) => setProfileForm((current) => ({ ...current, phone }))} keyboardType="number-pad" palette={palette} />
            <ProfileField label="Email ID" value={bootstrap.user.email || ''} editable={false} palette={palette} />
            <View style={[styles.profileRulesCard, { borderColor: '#FCD34D', backgroundColor: '#FFFBEB' }]}>
              <Text style={[styles.profileRulesTitle, { color: '#9A3412' }]}>Email is locked</Text>
              <Text style={[styles.profileRulesText, { color: '#B45309' }]}>Contact support to edit the email id.</Text>
            </View>
            <ProfileSelectField
              label="State"
              value={profileForm.state}
              onChange={(state) => setProfileForm((current) => ({ ...current, state, district: '' }))}
              options={Object.keys(profileStateDistricts)}
              palette={palette}
              placeholder="Select State"
              open={openDropdown === 'state'}
              onOpenChange={(isOpen) => setOpenDropdown(isOpen ? 'state' : null)}
            />
            <ProfileSelectField
              label="District"
              value={profileForm.district}
              onChange={(district) => setProfileForm((current) => ({ ...current, district }))}
              options={districtOptions}
              palette={palette}
              placeholder={profileForm.state ? 'Select District' : 'Select State First'}
              disabled={!profileForm.state}
              open={openDropdown === 'district'}
              onOpenChange={(isOpen) => setOpenDropdown(isOpen ? 'district' : null)}
            />
            <ProfileSelectField
              label="Target Exam"
              value={profileForm.selected_exam_id}
              onChange={(selected_exam_id) => setProfileForm((current) => ({ ...current, selected_exam_id }))}
              options={examOptions.map((item) => item.value)}
              labels={Object.fromEntries(examOptions.map((item) => [item.value, item.label]))}
              palette={palette}
              placeholder="Select Target Exam"
              open={openDropdown === 'exam'}
              onOpenChange={(isOpen) => setOpenDropdown(isOpen ? 'exam' : null)}
            />
            <View style={[styles.profileRulesCard, { borderColor: '#FDBA74', backgroundColor: '#FFF7ED' }]}>
              <Text style={[styles.profileRulesTitle, { color: '#9A3412' }]}>Mobile number verification</Text>
              <Text style={[styles.profileRulesText, { color: '#C2410C' }]}>Name, avatar, exam, and location save directly. WhatsApp OTP is required only when you change your mobile number.</Text>
            </View>
            {profileUpdateVerification ? (
              <View style={[styles.profileRulesCard, { borderColor: '#FDBA74', backgroundColor: '#FFF7ED' }]}>
                <Text style={[styles.profileRulesTitle, { color: '#9A3412' }]}>Verify Profile Changes</Text>
                <Text style={[styles.profileRulesText, { color: '#C2410C' }]}>
                  OTP sent to {profileUpdateVerification.destination || 'your WhatsApp number'}. Enter it below, then press Submit Changes to finish saving your mobile number update.
                </Text>
                <ProfileField label="OTP" value={profileOtp} onChangeText={setProfileOtp} keyboardType="number-pad" palette={palette} />
                <View style={{ flexDirection: 'row', gap: 10, marginTop: 4 }}>
                  <Pressable style={({ pressed }) => [styles.profilePrimaryButton, { backgroundColor: palette.panelSoft, flex: 1, marginTop: 0 }, getButtonPressState(pressed)]} disabled={busy} onPress={resendProfileOtp}>
                    <Text style={[styles.profilePrimaryButtonText, { color: palette.textStrong }]}>Resend OTP</Text>
                  </Pressable>
                </View>
              </View>
            ) : null}
          </View>
        </View>

        <Pressable
          style={({ pressed }) => [styles.profilePrimaryButton, { backgroundColor: palette.accent }, getButtonPressState(pressed)]}
          disabled={busy}
          onPress={profileUpdateVerification ? submitProfileOtp : submitProfile}
        >
          <Text style={styles.profilePrimaryButtonText}>{busy ? profilePrimaryActionBusyLabel : profilePrimaryActionLabel}</Text>
        </Pressable>
      </View>
    );
  }

  if (subScreen === 'password') {
    return (
      <View style={styles.profileScreen}>
        <AppPageBannerNative
          title="Security"
          subtitle="Manage your account."
          branding={branding}
          tone="profile"
          rightContent={<HeaderThemeToggleButton />}
          bleed
          bleedInset={resolvedContentPadding}
          subtitleLines={1}
          icon="shield-checkmark-outline"
          heightOverride={46}
          titleFontSize={20}
          titleFontWeight="800"
          innerPaddingVertical={4}
          marginBottomOverride={0}
        />
        <View style={styles.profileSubHeader}>
          <Pressable style={({ pressed }) => [styles.backButton, themeStyles.backButton, getButtonPressState(pressed)]} onPress={() => setSubScreen('main')}>
            <Ionicons name="chevron-back-outline" size={18} color={palette.textStrong} />
            <Text style={[styles.backButtonText, themeStyles.backButtonText]}>Back</Text>
          </Pressable>
          <Text style={[styles.profileSubTitle, { color: palette.textStrong }]}>Change Password</Text>
        </View>

        <View style={[styles.profileCard, { backgroundColor: palette.panel, borderColor: palette.borderStrong, shadowColor: palette.textStrong }]}>
          <View style={styles.profileFormStack}>
            <ProfileField label="Old Password" value={passwordForm.old_password} onChangeText={(old_password) => setPasswordForm((current) => ({ ...current, old_password }))} secureTextEntry palette={palette} error={passwordErrors.old_password} />
            <ProfileField label="New Password" value={passwordForm.new_password} onChangeText={(new_password) => setPasswordForm((current) => ({ ...current, new_password }))} secureTextEntry palette={palette} error={passwordErrors.new_password} />
            <ProfileField label="Confirm Password" value={passwordForm.confirm_password} onChangeText={(confirm_password) => setPasswordForm((current) => ({ ...current, confirm_password }))} secureTextEntry palette={palette} error={passwordErrors.confirm_password} />
            <View style={[styles.profileRulesCard, { borderColor: palette.borderStrong, backgroundColor: palette.panelSoft }]}>
              <Text style={[styles.profileRulesTitle, { color: palette.textStrong }]}>Password rules</Text>
              <Text style={[styles.profileRulesText, { color: palette.textSoft }]}>Minimum 8 characters</Text>
              <Text style={[styles.profileRulesText, { color: palette.textSoft }]}>Include at least 1 number</Text>
              <Text style={[styles.profileRulesText, { color: palette.textSoft }]}>Include at least 1 special character</Text>
            </View>
          </View>
        </View>

        <Pressable style={({ pressed }) => [styles.profilePrimaryButton, { backgroundColor: palette.accent }, getButtonPressState(pressed)]} disabled={busy} onPress={submitPassword}>
          <Text style={styles.profilePrimaryButtonText}>{busy ? 'Saving...' : 'Save Changes'}</Text>
        </Pressable>
      </View>
    );
  }

  return (
    <View style={[styles.profileScreen, { gap: 10, paddingBottom: 0 }]}>
      <AppPageBannerNative
        title="Profile"
        subtitle="Manage your account."
        branding={branding}
        tone="profile"
        rightContent={<HeaderThemeToggleButton />}
        bleed
        bleedInset={resolvedContentPadding}
        subtitleLines={1}
        icon="person-outline"
        heightOverride={46}
        titleFontSize={20}
        titleFontWeight="800"
        innerPaddingVertical={4}
        marginBottomOverride={0}
      />
      <View
        style={[
          styles.profileCard,
          {
            minHeight: 112,
            borderRadius: 22,
            padding: 14,
            ...heroCardStyle,
          },
        ]}
      >
        <View style={[styles.profileHeaderRow, { alignItems: 'center', gap: 12 }]}>
          <ProfileAvatarNative avatarUrl={avatarPreview} name={bootstrap.user.name} onPress={() => setSubScreen('edit')} palette={palette} />
          <View style={{ flex: 1, minWidth: 0 }}>
            <Text numberOfLines={1} style={[styles.profileHeaderName, { color: palette.textStrong, fontSize: 20, fontWeight: '900', lineHeight: 24 }]}>
              {bootstrap.user.name}
            </Text>
            <Text numberOfLines={1} style={[styles.profileSecondaryText, { color: palette.textSoft, fontSize: 12.5, lineHeight: 16, marginTop: 2 }]}>
              {(bootstrap.user.selected_exam || 'Competitive Exam')} Aspirant
            </Text>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, marginTop: 10, flexWrap: 'wrap' }}>
              <View style={[styles.profilePremiumBadge, heroBadgeStyle, { minHeight: 24, paddingHorizontal: 10, paddingVertical: 0, justifyContent: 'center' }]}>
                <Text style={[styles.profilePremiumBadgeText, { color: heroBadgeTextColor, fontSize: 11, fontWeight: '800' }]}>
                  {isPremium ? 'Premium User' : `${planLabel} Plan`}
                </Text>
              </View>
              <View style={[styles.profileCoinsRow, { marginTop: 0, gap: 5 }]}>
                <Ionicons name="cash-outline" size={13} color="#F59E0B" />
                <Text style={[styles.profileCoinsText, { color: palette.textSoft, fontSize: 12, lineHeight: 16 }]}>
                  {coinsLine}
                </Text>
              </View>
            </View>
          </View>
          <View
            style={{
              width: 108,
              minHeight: 84,
              borderRadius: 18,
              borderWidth: 1,
              paddingHorizontal: 10,
              paddingVertical: 10,
              justifyContent: 'space-between',
              alignItems: 'center',
              ...heroMetaCardStyle,
            }}
          >
            <Ionicons name={isPremium ? 'sparkles' : 'shield-half-outline'} size={20} color="#7C3AED" />
            <View style={{ alignItems: 'center', gap: 2 }}>
              <Text style={{ color: palette.textSoft, fontSize: 10, fontWeight: '700', textTransform: 'uppercase', letterSpacing: 0.4 }}>
                Valid Till
              </Text>
              <Text style={{ color: palette.textStrong, fontSize: 12.5, fontWeight: '800', textAlign: 'center' }}>
                {planEndsAt}
              </Text>
            </View>
            <Pressable
              style={({ pressed }) => [
                styles.profileUpgradeButton,
                {
                  width: '100%',
                  minHeight: 30,
                  borderRadius: 12,
                  paddingHorizontal: 10,
                  paddingVertical: 0,
                  alignItems: 'center',
                  justifyContent: 'center',
                  ...heroActionButtonStyle,
                },
                getButtonPressState(pressed),
              ]}
              onPress={() => onOpenUpgrade?.()}
            >
              <Text style={[styles.profileUpgradeText, { color: heroActionTextColor, fontSize: 11.5, fontWeight: '800' }]}>
                Manage Plan
              </Text>
            </Pressable>
          </View>
        </View>
      </View>

      <View
        style={[
          styles.profileCard,
          {
            minHeight: 78,
            borderRadius: 20,
            paddingHorizontal: 12,
            paddingVertical: 12,
            ...summaryCardStyle,
          },
        ]}
      >
        <View style={{ flexDirection: 'row', gap: 10 }}>
          {[
            ['wallet-outline', 'Coins Left', `${coinsBalance}`],
            ['shield-checkmark-outline', 'Plan Status', planLabel],
            ['speedometer-outline', 'Daily Limit', dailyLimitLabel],
          ].map(([icon, label, value]) => (
            <View
              key={label}
              style={{
                flex: 1,
                minHeight: 54,
                borderRadius: 16,
                borderWidth: 1,
                paddingHorizontal: 10,
                paddingVertical: 8,
                justifyContent: 'space-between',
                ...summaryBlockStyle,
              }}
            >
              <View style={{ width: 24, height: 24, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: 'rgba(249,115,22,0.12)' }}>
                <Ionicons name={icon} size={14} color="#EA580C" />
              </View>
              <Text numberOfLines={1} style={{ color: summaryLabelColor, fontSize: 10, fontWeight: '700', marginTop: 6 }}>
                {label}
              </Text>
              <Text numberOfLines={1} style={{ color: palette.textStrong, fontSize: 13.5, fontWeight: '800', marginTop: 2 }}>
                {value || '--'}
              </Text>
            </View>
          ))}
        </View>
      </View>

      {accountDeletionRequest ? (
        <ProfileSectionNative
          title="Deletion Request"
          palette={palette}
          style={{
            minHeight: 96,
            borderRadius: 20,
            paddingHorizontal: 14,
            paddingVertical: 12,
            ...neutralCardStyle,
            backgroundColor: isDarkTheme ? 'rgba(245,158,11,0.14)' : '#FFF7ED',
            borderColor: isDarkTheme ? 'rgba(251,191,36,0.3)' : '#FCD34D',
          }}
        >
          <Text style={{ color: palette.textStrong, fontSize: 13.5, fontWeight: '800' }}>
            Your account will be deleted on {deletionScheduledLabel}.
          </Text>
          <Text style={{ color: palette.textSoft, fontSize: 12.5, lineHeight: 18, marginTop: 6 }}>
            Till then, your account will keep working normally and you can still withdraw this delete request.
          </Text>
          <Pressable
            style={({ pressed }) => [
              {
                marginTop: 12,
                minHeight: 40,
                borderRadius: 14,
                borderWidth: 1,
                alignItems: 'center',
                justifyContent: 'center',
                backgroundColor: isDarkTheme ? 'rgba(255,255,255,0.04)' : '#FFFFFF',
                borderColor: isDarkTheme ? 'rgba(251,191,36,0.32)' : '#F59E0B',
              },
              getButtonPressState(pressed),
            ]}
            onPress={() => setDeleteAccountVisible(true)}
          >
            <Text style={{ color: isDarkTheme ? '#FCD34D' : '#B45309', fontSize: 13, fontWeight: '800' }}>
              Withdraw Delete Request
            </Text>
          </Pressable>
        </ProfileSectionNative>
      ) : null}

      <ProfileSectionNative
        title="Account"
        palette={palette}
        style={{ minHeight: 142, borderRadius: 20, paddingHorizontal: 14, paddingVertical: 12, ...neutralCardStyle }}
      >
        <ProfileListRowNative icon="create-outline" label="Edit Profile" palette={palette} onPress={() => setSubScreen('edit')} iconColor="#7C3AED" textColor={palette.textStrong} minHeight={38} fontSize={13.5} />
        <ProfileListRowNative icon="key-outline" label="Change Password" palette={palette} onPress={() => setSubScreen('password')} border iconColor="#7C3AED" textColor={palette.textStrong} minHeight={38} fontSize={13.5} />
        <ProfileListRowNative icon="shield-checkmark-outline" label="App Permissions" palette={palette} onPress={() => onOpenAppPermissions?.()} border iconColor="#2563EB" textColor={palette.textStrong} minHeight={38} fontSize={13.5} />
      </ProfileSectionNative>

      <ProfileSectionNative
        title="Support"
        palette={palette}
        style={{ minHeight: 122, borderRadius: 20, paddingHorizontal: 14, paddingVertical: 12, ...neutralCardStyle }}
      >
        <ProfileListRowNative icon="mail-outline" label={supportEmail} palette={palette} onPress={() => openExternalUrl(`mailto:${supportEmail}`, 'Support contact is not configured yet.')} iconColor="#0F766E" textColor={palette.textStrong} minHeight={34} fontSize={12.5} />
        <ProfileListRowNative icon="chatbubble-ellipses-outline" label="Contact Support" palette={palette} onPress={handleContactSupport} iconColor="#2563EB" textColor={palette.textStrong} minHeight={34} fontSize={13} />
        <ProfileListRowNative icon="alert-circle-outline" label="Report an Issue" palette={palette} onPress={handleReportIssue} border iconColor="#EA580C" textColor={palette.textStrong} minHeight={34} fontSize={13} />
        <ProfileListRowNative icon="receipt-outline" label="Refund / Cancellation Help" palette={palette} onPress={handleBillingHelp} border iconColor="#7C3AED" textColor={palette.textStrong} minHeight={34} fontSize={13} />
        <ProfileListRowNative icon="help-circle-outline" label="FAQ" palette={palette} onPress={() => openExternalUrl(faqUrl, 'FAQ is not configured yet.')} border iconColor="#7C3AED" textColor={palette.textStrong} minHeight={34} fontSize={13} />
      </ProfileSectionNative>

      <ProfileSectionNative
        title="About"
        palette={palette}
        style={{ minHeight: 104, borderRadius: 20, paddingHorizontal: 14, paddingVertical: 12, ...neutralCardStyle }}
      >
        <ProfileListRowNative icon="information-circle-outline" label={`Version ${profileVersion}`} palette={palette} onPress={() => onToast(`App version ${profileVersion}`)} iconColor={palette.textSoft} textColor={palette.text} minHeight={30} fontSize={12.5} chevronSize={17} />
        <ProfileListRowNative icon="document-text-outline" label="Terms & Conditions" palette={palette} onPress={() => openExternalUrl(termsUrl, 'Terms page is not available.')} border iconColor="#7C3AED" textColor={palette.text} minHeight={30} fontSize={12.5} chevronSize={17} />
        {privacyUrl ? (
          <ProfileListRowNative icon="shield-checkmark-outline" label="Privacy Policy" palette={palette} onPress={() => openExternalUrl(privacyUrl, 'Privacy policy is not available.')} border iconColor={palette.textSoft} textColor={palette.text} minHeight={30} fontSize={12.5} chevronSize={17} />
        ) : null}
      </ProfileSectionNative>

      <ProfileSectionNative
        title="Danger Zone"
        palette={palette}
        style={{ minHeight: 86, borderRadius: 20, paddingHorizontal: 14, paddingVertical: 12, ...neutralCardStyle }}
      >
        <ProfileListRowNative
          icon="trash-outline"
          label={accountDeletionRequest ? `Withdraw Delete Request (${deletionScheduledLabel})` : 'Delete Account'}
          palette={palette}
          onPress={() => setDeleteAccountVisible(true)}
          iconColor="#DC2626"
          textColor="#DC2626"
          minHeight={34}
          fontSize={13}
        />
      </ProfileSectionNative>

      <Pressable
        style={({ pressed }) => [
          {
            minHeight: 42,
            borderRadius: 14,
            borderWidth: 1,
            flexDirection: 'row',
            alignItems: 'center',
            justifyContent: 'center',
            gap: 8,
            marginTop: 0,
            marginBottom: 10,
            ...destructiveButtonStyle,
          },
          getButtonPressState(pressed),
        ]}
        onPress={() => setLogoutConfirmVisible(true)}
      >
        <Ionicons name="log-out-outline" size={18} color="#DC2626" />
        <Text style={{ color: '#DC2626', fontSize: 14, fontWeight: '700' }}>Logout</Text>
      </Pressable>

      <Modal visible={logoutConfirmVisible} transparent animationType="fade" onRequestClose={() => setLogoutConfirmVisible(false)}>
        <View style={{ flex: 1, backgroundColor: 'rgba(15,23,42,0.44)', justifyContent: 'center', paddingHorizontal: 24 }}>
          <View style={{ borderRadius: 22, padding: 18, borderWidth: 1, ...modalSurfaceStyle }}>
            <Text style={{ color: palette.textStrong, fontSize: 18, fontWeight: '800' }}>Logout?</Text>
            <Text style={{ color: palette.textSoft, fontSize: 13.5, lineHeight: 20, marginTop: 8 }}>
              Are you sure you want to logout?
            </Text>
            <View style={{ flexDirection: 'row', gap: 10, marginTop: 18 }}>
              <Pressable
                style={({ pressed }) => [
                  {
                    flex: 1,
                    height: 42,
                    borderRadius: 14,
                    borderWidth: 1,
                    alignItems: 'center',
                    justifyContent: 'center',
                    ...modalCancelButtonStyle,
                  },
                  getButtonPressState(pressed),
                ]}
                onPress={() => setLogoutConfirmVisible(false)}
              >
                <Text style={{ color: palette.text, fontSize: 13.5, fontWeight: '700' }}>Cancel</Text>
              </Pressable>
              <Pressable
                style={({ pressed }) => [
                  {
                    flex: 1,
                    height: 42,
                    borderRadius: 14,
                    backgroundColor: '#DC2626',
                    alignItems: 'center',
                    justifyContent: 'center',
                    opacity: busy ? 0.6 : 1,
                  },
                  getButtonPressState(pressed),
                ]}
                disabled={busy}
                onPress={handleLogoutConfirm}
              >
                <Text style={{ color: '#FFFFFF', fontSize: 13.5, fontWeight: '700' }}>
                  {busy ? 'Logging out...' : 'Logout'}
                </Text>
              </Pressable>
            </View>
          </View>
        </View>
      </Modal>

      <Modal visible={deleteAccountVisible} transparent animationType="fade" onRequestClose={() => setDeleteAccountVisible(false)}>
        <View style={{ flex: 1, backgroundColor: 'rgba(15,23,42,0.44)', justifyContent: 'center', paddingHorizontal: 24 }}>
          <View style={{ borderRadius: 22, padding: 18, borderWidth: 1, ...modalSurfaceStyle }}>
            <Text style={{ color: palette.textStrong, fontSize: 18, fontWeight: '800' }}>
              {accountDeletionRequest ? 'Deletion Scheduled' : 'Delete Account?'}
            </Text>
            <Text style={{ color: palette.textSoft, fontSize: 13.5, lineHeight: 20, marginTop: 8 }}>
              {accountDeletionRequest
                ? `Your account will be deleted on ${deletionScheduledLabel}. Till then, everything stays normal and you can still withdraw this delete request.`
                : 'Your account will not be deleted immediately. Enter your current password and type DELETE to schedule deletion after 7 days.'}
            </Text>
            {!accountDeletionRequest ? (
              <>
                <TextInput
                  style={[styles.profileFieldInput, { color: palette.textStrong, borderColor: palette.borderStrong, backgroundColor: palette.panelSoft, marginTop: 14 }]}
                  placeholder="Current password"
                  placeholderTextColor={palette.muted}
                  secureTextEntry
                  value={deleteAccountForm.current_password}
                  onChangeText={(current_password) => setDeleteAccountForm((current) => ({ ...current, current_password }))}
                />
                <TextInput
                  style={[styles.profileFieldInput, { color: palette.textStrong, borderColor: palette.borderStrong, backgroundColor: palette.panelSoft, marginTop: 10 }]}
                  placeholder="Type DELETE"
                  placeholderTextColor={palette.muted}
                  autoCapitalize="characters"
                  value={deleteAccountForm.confirmation}
                  onChangeText={(confirmation) => setDeleteAccountForm((current) => ({ ...current, confirmation }))}
                />
              </>
            ) : null}
            <View style={{ flexDirection: 'row', gap: 10, marginTop: 18 }}>
              <Pressable
                style={({ pressed }) => [
                  {
                    flex: 1,
                    height: 42,
                    borderRadius: 14,
                    borderWidth: 1,
                    alignItems: 'center',
                    justifyContent: 'center',
                    ...modalCancelButtonStyle,
                  },
                  getButtonPressState(pressed),
                ]}
                onPress={() => {
                  setDeleteAccountVisible(false);
                  setDeleteAccountForm({ current_password: '', confirmation: '' });
                }}
              >
                <Text style={{ color: palette.text, fontSize: 13.5, fontWeight: '700' }}>Cancel</Text>
              </Pressable>
              <Pressable
                style={({ pressed }) => [
                  {
                    flex: 1,
                    height: 42,
                    borderRadius: 14,
                    backgroundColor: '#DC2626',
                    alignItems: 'center',
                    justifyContent: 'center',
                    opacity: busy ? 0.6 : 1,
                  },
                  getButtonPressState(pressed),
                ]}
                disabled={busy}
                onPress={handleDeleteAccount}
              >
                <Text style={{ color: '#FFFFFF', fontSize: 13.5, fontWeight: '800' }}>
                  {busy
                    ? (accountDeletionRequest ? 'Withdrawing...' : 'Scheduling...')
                    : (accountDeletionRequest ? 'Withdraw Delete Request' : 'Schedule Deletion')}
                </Text>
              </Pressable>
            </View>
          </View>
        </View>
      </Modal>
    </View>
  );
}

function ProfileSectionNative({ title, palette, children, style = null }) {
  return (
    <View style={[styles.profileCard, { backgroundColor: palette.panel, borderColor: palette.borderStrong, shadowColor: palette.textStrong }, style]}>
      <Text style={[styles.profileSectionTitle, { color: palette.textStrong }]}>{title}</Text>
      {children}
    </View>
  );
}

function ProfileAccordionNative({ title, open, onToggle, palette, children }) {
  const handleToggle = () => {
    LayoutAnimation.configureNext({
      duration: 260,
      create: {
        type: LayoutAnimation.Types.easeInEaseOut,
        property: LayoutAnimation.Properties.opacity,
      },
      update: {
        type: LayoutAnimation.Types.easeInEaseOut,
      },
      delete: {
        type: LayoutAnimation.Types.easeInEaseOut,
        property: LayoutAnimation.Properties.opacity,
      },
    });
    onToggle();
  };

  return (
    <View style={[styles.profileCard, { backgroundColor: palette.panel, borderColor: palette.borderStrong, shadowColor: palette.textStrong }]}>
      <Pressable style={({ pressed }) => [styles.profileAccordionHeader, getButtonPressState(pressed)]} onPress={handleToggle}>
        <Text style={[styles.profileSectionTitle, { color: palette.textStrong }]}>{title}</Text>
        <Ionicons name="chevron-down" size={18} color={palette.textSoft} style={{ transform: [{ rotate: open ? '180deg' : '0deg' }] }} />
      </Pressable>
      {open ? (
        <View style={styles.profileAccordionBody}>
          {children}
        </View>
      ) : null}
    </View>
  );
}

function ProfileListRowNative({
  icon,
  label,
  onPress,
  palette,
  border = false,
  iconColor = null,
  textColor = null,
  minHeight = 52,
  fontSize = 14,
  chevronSize = 18,
}) {
  return (
    <Pressable
      style={({ pressed }) => [
        styles.profileListRow,
        border && { borderTopWidth: 1, borderTopColor: palette.border },
        { minHeight, paddingVertical: 0 },
        getButtonPressState(pressed),
      ]}
      onPress={onPress}
    >
      <View style={styles.profileListRowLeft}>
        <View style={{ width: 26, height: 26, alignItems: 'center', justifyContent: 'center' }}>
          <Ionicons name={icon} size={18} color={iconColor || palette.textSoft} />
        </View>
        <Text style={[styles.profileRowLabel, { color: textColor || palette.textStrong, fontSize, lineHeight: fontSize + 4, fontWeight: '600' }]}>{label}</Text>
      </View>
      <Ionicons name="chevron-forward-outline" size={chevronSize} color="#94A3B8" />
    </Pressable>
  );
}

function ProfileAvatarNative({ avatarUrl, name, onPress, palette, uploadProgress = null }) {
  const resolvedAvatarUrl = resolveApiAssetUrl(avatarUrl);
  const hasAvatar = Boolean(resolvedAvatarUrl);
  const showUploadProgress = uploadProgress !== null;
  const ringProgress = Math.max(0, Math.min(100, Number(uploadProgress || 0)));
  const size = 64;
  const strokeWidth = 4;
  const radius = (size - strokeWidth) / 2;
  const circumference = 2 * Math.PI * radius;
  const dashOffset = circumference - ((ringProgress / 100) * circumference);

  return (
    <Pressable style={({ pressed }) => [styles.profileAvatarWrap, getButtonPressState(pressed)]} onPress={onPress}>
      {hasAvatar ? (
        <Image source={{ uri: resolvedAvatarUrl }} style={styles.profileAvatarImage} />
      ) : (
        <View style={[styles.profileAvatarImage, { backgroundColor: palette.accentSoft }]}>
          <Text style={[styles.profileAvatarText, { color: palette.accent, fontSize: 22, fontWeight: '800' }]}>{getInitials(name)}</Text>
        </View>
      )}
      {showUploadProgress ? (
        <View style={styles.profileAvatarProgressOverlay}>
          <Svg width={size} height={size} style={styles.profileAvatarProgressSvg}>
            <Circle
              cx={size / 2}
              cy={size / 2}
              r={radius}
              stroke="rgba(15, 23, 42, 0.18)"
              strokeWidth={strokeWidth}
              fill="none"
            />
            <Circle
              cx={size / 2}
              cy={size / 2}
              r={radius}
              stroke={palette.accent}
              strokeWidth={strokeWidth}
              strokeLinecap="round"
              fill="none"
              strokeDasharray={circumference}
              strokeDashoffset={dashOffset}
              transform={`rotate(-90 ${size / 2} ${size / 2})`}
            />
          </Svg>
          <View style={styles.profileAvatarProgressCore}>
            <Text style={styles.profileAvatarProgressText}>{ringProgress}%</Text>
          </View>
        </View>
      ) : null}
      <View style={[styles.profileAvatarOverlay, { backgroundColor: palette.panel, borderColor: palette.borderStrong }]}>
        <Ionicons name={hasAvatar ? 'create-outline' : 'add'} size={12} color={palette.accent} />
      </View>
    </Pressable>
  );
}

function ProfileField({ label, value, onChangeText, palette, error, ...props }) {
  return (
    <View style={styles.profileFieldWrap}>
      <Text style={[styles.profileFieldLabel, { color: palette.textSoft }]}>{label}</Text>
      <TextInput
        {...props}
        value={value}
        onChangeText={onChangeText}
        style={[styles.profileFieldInput, { color: palette.textStrong, borderColor: palette.borderStrong, backgroundColor: palette.panelSoft }]}
        placeholderTextColor={palette.muted}
      />
      {error ? <Text style={styles.profileFieldError}>{error}</Text> : null}
    </View>
  );
}

function ProfileSelectField({ label, value, onChange, options, labels, palette, placeholder = 'Select option', disabled = false, open = false, onOpenChange }) {
  const labelMap = labels || Object.fromEntries(options.map((item) => [item, item]));
  const selectedLabel = value ? (labelMap[value] || value) : placeholder;

  return (
    <View style={styles.profileFieldWrap}>
      <Text style={[styles.profileFieldLabel, { color: palette.textSoft }]}>{label}</Text>
      <Pressable
        style={({ pressed }) => [
          styles.profileSelectTrigger,
          {
            borderColor: palette.borderStrong,
            backgroundColor: palette.panelSoft,
            opacity: disabled ? 0.72 : 1,
          },
          getButtonPressState(pressed),
        ]}
        disabled={disabled}
        onPress={() => onOpenChange?.(!open)}
      >
        <Text style={[styles.profileSelectValue, { color: value ? palette.textStrong : palette.muted }]}>{selectedLabel}</Text>
        <Ionicons name={open ? 'chevron-up-outline' : 'chevron-down-outline'} size={18} color={palette.textSoft} />
      </Pressable>
      {open ? (
        <View style={[styles.profileSelectMenu, { borderColor: palette.borderStrong, backgroundColor: palette.panel }]}>
          <ScrollView nestedScrollEnabled style={styles.profileSelectMenuScroll}>
            {options.map((item, index) => (
              <Pressable
                key={item}
                style={({ pressed }) => [
                  styles.profileSelectOption,
                  index > 0 && { borderTopWidth: 1, borderTopColor: palette.border },
                  value === item && { backgroundColor: palette.accentSoft },
                  getButtonPressState(pressed),
                ]}
                onPress={() => {
                  onChange(item);
                  onOpenChange?.(false);
                }}
              >
                <Text style={[styles.profileSelectOptionText, { color: palette.textStrong }]}>{labelMap[item] || item}</Text>
              </Pressable>
            ))}
          </ScrollView>
        </View>
      ) : null}
    </View>
  );
}

function HeaderThemeToggleButton() {
  const { theme, toggleTheme } = useThemeMode();

  return (
    <Pressable style={({ pressed }) => [styles.appPageBannerActionButtonSoft, { width: 38, height: 38, borderRadius: 12 }, getButtonPressState(pressed)]} onPress={toggleTheme}>
      <Ionicons name={theme === 'dark' ? 'sunny-outline' : 'moon-outline'} size={20} color="#FFFFFF" />
    </Pressable>
  );
}

function HomePremiumProgressRing({
  progress,
  tone = 'warning',
  valueText,
  valueSubtext = '',
  size = 74,
  valueFontSize = 18,
  valueSecondaryFontSize = null,
  strokeWidth = 7,
}) {
  const { palette } = useThemeMode();
  const normalized = clampPercentage(progress);
  const radius = (size - (strokeWidth * 2) - 6) / 2;
  const circumference = 2 * Math.PI * radius;
  const dashOffset = circumference - ((normalized / 100) * circumference);
  const accent = tone === 'danger' ? '#EF4444' : tone === 'success' ? '#16A34A' : '#F59E0B';
  const center = size / 2;
  const hasSecondaryValue = `${valueSubtext || ''}`.trim().length > 0;
  const resolvedSecondaryFontSize = valueSecondaryFontSize ?? Math.max(valueFontSize - 1, 9);

  return (
    <View style={[styles.homePremiumRingInner, { width: size, height: size }]}>
      <Svg width={size} height={size} style={styles.homePremiumRingSvg} viewBox={`0 0 ${size} ${size}`}>
        <Circle
          cx={center}
          cy={center}
          r={radius}
          stroke={palette.borderStrong}
          strokeWidth={strokeWidth}
          fill="none"
        />
        <Circle
          cx={center}
          cy={center}
          r={radius}
          stroke={accent}
          strokeWidth={strokeWidth}
          fill="none"
          strokeLinecap="round"
          strokeDasharray={`${circumference} ${circumference}`}
          strokeDashoffset={dashOffset}
          transform={`rotate(-90 ${center} ${center})`}
        />
      </Svg>
      {hasSecondaryValue ? (
        <View style={styles.homePremiumRingValueStack}>
          <Text
            numberOfLines={1}
            adjustsFontSizeToFit
            minimumFontScale={0.72}
            style={[styles.homePremiumRingValue, styles.homePremiumRingValuePrimary, { color: palette.textStrong, fontSize: valueFontSize, lineHeight: valueFontSize + 1 }]}
          >
            {valueText}
          </Text>
          <Text
            numberOfLines={1}
            adjustsFontSizeToFit
            minimumFontScale={0.72}
            style={[styles.homePremiumRingValue, styles.homePremiumRingValueSecondary, { color: palette.textSoft, fontSize: resolvedSecondaryFontSize, lineHeight: resolvedSecondaryFontSize + 1 }]}
          >
            {valueSubtext}
          </Text>
        </View>
      ) : (
        <Text
          numberOfLines={1}
          adjustsFontSizeToFit
          minimumFontScale={0.72}
          style={[styles.homePremiumRingValue, { color: palette.textStrong, fontSize: valueFontSize }]}
        >
          {valueText}
        </Text>
      )}
    </View>
  );
}

function getMobileProfileExamOptions(bootstrap) {
  const exams = bootstrap.catalog.exams || [];
  if (exams.length > 0) {
    return exams.map((exam) => ({
      value: String(exam.id),
      label: exam.name,
    }));
  }

  return [{
    value: String(bootstrap.catalog.exam_id || ''),
    label: bootstrap.user.selected_exam || 'Target Exam',
  }];
}

function validateMobileProfilePassword(passwordForm) {
  const errors = {};
  const password = passwordForm.new_password || '';

  if (!passwordForm.old_password.trim()) {
    errors.old_password = 'Enter your old password.';
  }

  if (password.length < 8 || !/\d/.test(password) || !/[!@#$%^&*(),.?":{}|<>_\-\\/\[\];'`~+=]/.test(password)) {
    errors.new_password = 'Use at least 8 characters with 1 number and 1 special character.';
  }

  if (passwordForm.confirm_password !== password) {
    errors.confirm_password = 'Passwords do not match.';
  }

  return errors;
}

function CommunityDoubtCard({ doubt, palette, onOpen, onUpvote, onDownvote, onToggleSolved, onOpenImage, onEdit, onDelete, onReport, onBlock, expanded = false }) {
  const metaTags = Array.from(new Set([
    ...(doubt.isAdminPost ? ['Admin'] : []),
    ...(doubt.postType === 'announcement' ? ['Announcement'] : []),
    ...(doubt.pinSlot === 'admin' ? ['Pinned Update'] : []),
    ...(doubt.pinSlot === 'doubt' ? ['Pinned Doubt'] : []),
    ...(doubt.tags || []),
  ]));
  const visibleTags = metaTags.slice(0, 3);
  const hasImage = Boolean(doubt.imageUrl);
  const statusTone = doubt.isSolved
    ? { backgroundColor: '#DCFCE7', color: '#16A34A', label: 'Solved' }
    : { backgroundColor: palette.panelSoft, color: palette.textSoft, label: 'Unsolved' };
  const metaLabel = `${formatRelativeTime(doubt.createdAt)} • ${getCommunityPrimaryMetaTag(doubt)}`;
  const hasMenuActions = Boolean(onEdit || onDelete || onReport || onBlock || onToggleSolved);
  const openActionMenu = () => {
    if (!hasMenuActions) return;

    const actions = [];
    if (onEdit) {
      actions.push({ text: 'Edit', onPress: onEdit });
    }
    if (onToggleSolved) {
      actions.push({ text: doubt.isSolved ? 'Mark Unsolved' : 'Mark Solved', onPress: onToggleSolved });
    }
    if (onDelete) {
      actions.push({ text: 'Delete', style: 'destructive', onPress: onDelete });
    }
    if (onReport) {
      actions.push({ text: 'Report', onPress: onReport });
    }
    if (onBlock) {
      actions.push({ text: 'Block User', style: 'destructive', onPress: onBlock });
    }
    actions.push({ text: 'Cancel', style: 'cancel' });
    Alert.alert('Post Actions', 'Choose what you want to do.', actions);
  };
  const cardContent = (
    <>
      <View style={styles.communityCardHeader}>
        <View style={styles.communityCardUserRow}>
          <View style={[styles.communityAvatar, { backgroundColor: palette.accentSoft, borderColor: palette.borderStrong }]}>
            <Text style={[styles.communityAvatarText, { color: palette.accent }]}>{getInitials(doubt.user?.name)}</Text>
          </View>
          <View style={styles.communityCardIdentity}>
            <Text numberOfLines={1} style={[styles.communityUserName, { color: palette.textStrong }]}>{doubt.user?.name}</Text>
            <Text numberOfLines={1} style={[styles.communityTimeText, { color: palette.textSoft }]}>{metaLabel}</Text>
          </View>
        </View>
        <View style={styles.communityCardHeaderRight}>
          <View style={[styles.communityStatusPill, { backgroundColor: statusTone.backgroundColor }]}>
            <Text style={[styles.communityStatusPillText, { color: statusTone.color }]}>{statusTone.label}</Text>
          </View>
          {hasMenuActions ? (
            <Pressable onPress={(event) => {
              event.stopPropagation?.();
              openActionMenu();
            }}>
              <Ionicons name="ellipsis-horizontal" size={18} color={palette.muted} />
            </Pressable>
          ) : null}
        </View>
      </View>

      <View style={[styles.communityCardContentRow, hasImage && !expanded ? styles.communityCardContentRowWithImage : null]}>
        <View style={styles.communityCardCopy}>
          <Text style={[styles.communityCardTitle, { color: palette.textStrong }]} numberOfLines={expanded ? 0 : 2}>{doubt.title}</Text>
          <Text style={[styles.communityCardDescription, { color: palette.textSoft }]} numberOfLines={expanded ? 0 : (hasImage ? 1 : 2)}>{doubt.description}</Text>
        </View>
        {!!doubt.imageUrl && !expanded ? <CommunityMedia uri={doubt.imageUrl} compact onOpenImage={onOpenImage} /> : null}
      </View>

      {!!doubt.imageUrl && expanded ? <CommunityMedia uri={doubt.imageUrl} expanded onOpenImage={onOpenImage} /> : null}

      {!!visibleTags.length && (
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.communityTagRow}>
          {visibleTags.map((tag, index) => (
            <View key={`${tag}-${index}`} style={[styles.communityListTag, { backgroundColor: palette.accentSoft }]}>
              <Text numberOfLines={1} style={[styles.communityListTagText, { color: palette.accent }]}>{tag}</Text>
            </View>
          ))}
        </ScrollView>
      )}

      <View style={styles.communityCardFooter}>
        <Pressable style={styles.communityFooterAction} onPress={(event) => {
          event.stopPropagation?.();
          onUpvote();
        }}>
          <Ionicons name="arrow-up-outline" size={17} color={doubt.hasUpvoted ? palette.accent : palette.textSoft} />
          <Text style={[styles.communityFooterText, { color: doubt.hasUpvoted ? palette.accent : palette.textSoft }]}>{doubt.upvotesCount}</Text>
        </Pressable>
        <Pressable style={styles.communityFooterAction} onPress={(event) => {
          event.stopPropagation?.();
          onDownvote?.();
        }}>
          <Ionicons name="arrow-down-outline" size={17} color={doubt.hasDownvoted ? palette.accent : palette.textSoft} />
        </Pressable>
        <Pressable style={styles.communityFooterAction} onPress={onOpen} disabled={!onOpen}>
          <Ionicons name="chatbubble-outline" size={17} color={palette.textSoft} />
          <Text style={[styles.communityFooterText, { color: palette.textSoft }]}>{doubt.repliesCount} Answers</Text>
        </Pressable>
        {doubt.isSolved ? (
          <View style={[styles.communitySolvedBadge, { backgroundColor: '#FEF3C7', borderColor: '#FDE68A' }]}>
            <Ionicons name="star" size={14} color="#D97706" />
            <Text style={[styles.communitySolvedText, { color: '#B45309' }]}>Top Answer</Text>
          </View>
        ) : onToggleSolved ? (
          <Pressable style={[styles.communitySolveButton, { backgroundColor: palette.accentSoft }]} onPress={(event) => {
            event.stopPropagation?.();
            onToggleSolved();
          }}>
            <Text style={[styles.communitySolveButtonText, { color: palette.accent }]}>{doubt.isSolved ? 'Mark unsolved' : 'Mark solved'}</Text>
          </Pressable>
        ) : (
          <View style={[styles.communitySolvedBadge, { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }]}>
            <Text style={[styles.communitySolvedText, { color: palette.textSoft }]}>Open</Text>
          </View>
        )}
      </View>
    </>
  );

  return (
    onOpen ? (
      <Pressable
        style={[styles.communityCard, expanded ? styles.communityCardExpanded : null, { backgroundColor: palette.panel, borderColor: palette.borderStrong, shadowColor: palette.textStrong }]}
        onPress={onOpen}
      >
        {cardContent}
      </Pressable>
    ) : (
      <View style={[styles.communityCard, expanded ? styles.communityCardExpanded : null, { backgroundColor: palette.panel, borderColor: palette.borderStrong, shadowColor: palette.textStrong }]}>
        {cardContent}
      </View>
    )
  );
}

function CommunityReplyCard({ reply, palette, onUpvote, onDownvote, onOpenImage, onEdit, onDelete, onReport, onBlock }) {
  const hasMenuActions = Boolean(onEdit || onDelete || onReport || onBlock);
  const openActionMenu = () => {
    if (!hasMenuActions) return;

    const actions = [];
    if (onEdit) {
      actions.push({ text: 'Edit', onPress: onEdit });
    }
    if (onDelete) {
      actions.push({ text: 'Delete', style: 'destructive', onPress: onDelete });
    }
    if (onReport) {
      actions.push({ text: 'Report', onPress: onReport });
    }
    if (onBlock) {
      actions.push({ text: 'Block User', style: 'destructive', onPress: onBlock });
    }
    actions.push({ text: 'Cancel', style: 'cancel' });
    Alert.alert('Reply Actions', 'Choose what you want to do.', actions);
  };

  return (
    <View style={[styles.communityReplyCard, { backgroundColor: palette.panel, borderColor: palette.borderStrong, shadowColor: palette.textStrong }]}>
      <View style={styles.communityReplyHeader}>
        <View style={styles.communityReplyHeaderMain}>
          <View style={[styles.communityReplyAvatar, { backgroundColor: palette.accentSoft, borderColor: palette.borderStrong }]}>
            <Text style={[styles.communityReplyAvatarText, { color: palette.textStrong }]}>{getInitials(reply.user?.name)}</Text>
          </View>
          <View style={styles.communityReplyMeta}>
            <Text style={[styles.communityUserName, { color: palette.textStrong }]}>{reply.user?.name}</Text>
            <Text style={[styles.communityTimeText, { color: palette.muted }]}>{formatRelativeTime(reply.createdAt)}</Text>
          </View>
        </View>
        {hasMenuActions ? (
          <Pressable onPress={openActionMenu}>
            <Ionicons name="ellipsis-horizontal" size={18} color={palette.muted} />
          </Pressable>
        ) : null}
      </View>
      <Text style={[styles.communityReplyText, { color: palette.textSoft }]}>{reply.text}</Text>
      {!!reply.imageUrl && <CommunityMedia uri={reply.imageUrl} expanded onOpenImage={onOpenImage} />}
      <View style={[styles.communityReplyVoteRow, styles.communityReplyVote]}>
        <Pressable style={styles.communityFooterAction} onPress={onUpvote}>
          <Ionicons name="arrow-up-outline" size={17} color={reply.hasUpvoted ? palette.accent : palette.textSoft} />
          <Text style={[styles.communityFooterText, { color: reply.hasUpvoted ? palette.accent : palette.textSoft }]}>{reply.upvotesCount}</Text>
        </Pressable>
        <Pressable style={styles.communityFooterAction} onPress={onDownvote}>
          <Ionicons name="arrow-down-outline" size={17} color={reply.hasDownvoted ? palette.accent : palette.textSoft} />
        </Pressable>
      </View>
    </View>
  );
}

function CommunityMedia({ uri, compact = false, expanded = false, onOpenImage }) {
  const isSvg = /\.svg(\?|$)/i.test(uri);
  const mediaNode = isSvg ? (
    <View style={[styles.communityCardImage, compact ? styles.communityCardImageCompact : null, expanded ? styles.communityCardImageExpanded : null, styles.communitySvgFallback]}>
      <Ionicons name="image-outline" size={22} color="#94a3b8" />
      <Text style={styles.communitySvgFallbackText}>Diagram preview available on web</Text>
    </View>
  ) : (
    <Image
      source={{ uri }}
      style={[styles.communityCardImage, compact ? styles.communityCardImageCompact : null, expanded ? styles.communityCardImageExpanded : null]}
      resizeMode="cover"
    />
  );

  if (!onOpenImage || isSvg) {
    return mediaNode;
  }

  return (
    <Pressable onPress={() => onOpenImage(uri)}>
      {mediaNode}
    </Pressable>
  );
}

function formatRelativeTime(timestamp) {
  const date = timestamp ? new Date(timestamp) : null;
  if (!date || Number.isNaN(date.getTime())) {
    return 'Just now';
  }

  const diffSeconds = Math.max(1, Math.floor((Date.now() - date.getTime()) / 1000));
  if (diffSeconds < 60) return `${diffSeconds}s ago`;
  if (diffSeconds < 3600) return `${Math.floor(diffSeconds / 60)}m ago`;
  if (diffSeconds < 86400) return `${Math.floor(diffSeconds / 3600)}h ago`;
  return `${Math.floor(diffSeconds / 86400)}d ago`;
}

function getInitials(name = '') {
  return name
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase() || '')
    .join('') || 'VE';
}

function Card({ title, children }) {
  const { themeStyles } = useThemeMode();
  return (
    <View style={[styles.card, themeStyles.card]}>
      <Text style={[styles.cardTitle, themeStyles.cardTitle]}>{title}</Text>
      <View style={{ marginTop: 12, gap: 12 }}>{children}</View>
    </View>
  );
}

function Metric({ label, value }) {
  const { themeStyles } = useThemeMode();
  return (
    <View style={[styles.metricCard, themeStyles.metricCard]}>
      <Text style={[styles.metricLabel, themeStyles.metricLabel]}>{label}</Text>
      <Text style={[styles.metricValue, themeStyles.metricValue]}>{value}</Text>
    </View>
  );
}

function ActionRow({ label, icon, onPress }) {
  const { palette, themeStyles } = useThemeMode();
  return (
    <Pressable style={[styles.actionRow, themeStyles.actionRow]} onPress={onPress}>
      <View style={[styles.actionIcon, themeStyles.actionIcon]}>
        <Ionicons name={icon} size={18} color={palette.accent} />
      </View>
      <Text style={[styles.actionLabel, themeStyles.actionLabel]}>{label}</Text>
      <Ionicons name="chevron-forward-outline" size={18} color={palette.muted} />
    </Pressable>
  );
}

function MentorSubjectScreen({ detail, busy, onBack, onStart, branding = null }) {
  const { width: screenWidth } = useWindowDimensions();
  const { palette, themeStyles } = useThemeMode();
  const [subjectHeroIndex, setSubjectHeroIndex] = useState(0);
  const [subjectHeroPaused, setSubjectHeroPaused] = useState(false);
  const subjectHeroRef = useRef(null);
  const isSmallPhone = screenWidth < 360;
  const isTablet = screenWidth >= 768;
  const contentPadding = isTablet ? 24 : (isSmallPhone ? 12 : 16);
  const readiness = Math.max(0, Math.min(detail.readiness || 0, 100));
  const trendIconName = detail.trendDirection === 'down'
    ? 'trending-down-outline'
    : detail.trendDirection === 'flat'
      ? 'remove-outline'
      : 'trending-up-outline';
  const improvementMeta = detail?.improvement_payload?.smart_practice || {};
  const improvementTitle = improvementMeta?.variant ? 'Smart Practice Set' : 'Full Improvement';
  const improvementDesc = formatTopicDisplayText(detail.fullMeta || improvementMeta?.display_meta || 'Focused practice on what matters most right now.');
  const improvementMetaLine = improvementMeta?.lane_breakdown_label || 'Why this?';
  const improvementNote = formatTopicDisplayText(improvementMeta?.description || 'Mix of weak and forgotten topics');
  const improvementCta = improvementMeta?.cta || 'Start Practice';
  const subjectHeroCards = buildSubjectMentorHeroCardsNative(detail);
  const subjectResumeHeroIndex = findResumeHeroCardIndexNative(subjectHeroCards);
  const subjectHeroWidth = screenWidth - (contentPadding * 2);
  const subjectHeroSnapInterval = subjectHeroWidth + 8;
  const primaryRotation = `${22 + ((Math.min(readiness, 50) / 50) * 180)}deg`;
  const secondaryRotation = `${202 + ((Math.max(readiness - 50, 0) / 50) * 180)}deg`;

  useEffect(() => {
    setSubjectHeroIndex(subjectResumeHeroIndex >= 0 ? subjectResumeHeroIndex : 0);
    setSubjectHeroPaused(false);
  }, [subjectHeroCards.length, detail?.title, subjectResumeHeroIndex]);

  useEffect(() => {
    if (subjectHeroCards.length <= 1 || subjectHeroPaused || subjectResumeHeroIndex >= 0) {
      return undefined;
    }

    const timer = setInterval(() => {
      setSubjectHeroIndex((current) => ((current + 1) % subjectHeroCards.length));
    }, 3400);

    return () => clearInterval(timer);
  }, [subjectHeroCards.length, subjectHeroPaused, subjectResumeHeroIndex]);

  useEffect(() => {
    subjectHeroRef.current?.scrollTo({ x: subjectHeroIndex * subjectHeroSnapInterval, animated: true });
  }, [subjectHeroIndex, subjectHeroSnapInterval]);

  return (
    <View style={styles.mentorDetailScreen}>
      <AppPageBannerNative
        title={detail.title}
        subtitle="Improve this subject with AI guidance"
        branding={branding}
        tone="mentor"
        bleed
        bleedInset={contentPadding}
        icon="book-outline"
        heightOverride={75}
        innerPaddingVertical={14}
        innerPaddingHorizontal={16}
        marginBottomOverride={8}
      />
      <Pressable style={({ pressed }) => [styles.mentorDetailBack, themeStyles.mentorDetailBack, getButtonPressState(pressed)]} onPress={onBack}>
        <Ionicons name="arrow-back-outline" size={16} color={palette.textStrong} />
        <Text style={[styles.mentorDetailBackText, themeStyles.mentorDetailBackText]}>Back</Text>
      </Pressable>

      <View style={styles.mentorInsightGrid}>
        <View style={[styles.mentorInsightCard, themeStyles.mentorInsightCard]}>
          <Text style={[styles.mentorInsightTitle, themeStyles.mentorInsightTitle]}>Exam Readiness</Text>
          <View style={styles.mentorInsightBody}>
            <View style={styles.mentorRingWrap}>
              <View style={[styles.mentorRingTrack, themeStyles.mentorRingTrack]} />
              <View style={[styles.mentorRingArcPrimary, themeStyles.mentorRingArcPrimary, { transform: [{ rotate: primaryRotation }] }]} />
              <View style={[styles.mentorRingArcSecondary, themeStyles.mentorRingArcSecondary, { opacity: readiness > 50 ? 1 : 0, transform: [{ rotate: secondaryRotation }] }]} />
              <Text style={[styles.mentorRingValue, themeStyles.mentorRingValue]}>{detail.readiness}%</Text>
            </View>
            <View style={styles.mentorInsightCopy}>
              <Text style={[styles.mentorInsightSubject, themeStyles.mentorInsightSubject]}>{detail.title}</Text>
              <Text style={[styles.mentorInsightText, themeStyles.mentorInsightText]}>Built from submitted mocks, subject coverage, revision and recent study</Text>
            </View>
          </View>
        </View>

        <View style={[styles.mentorInsightCard, themeStyles.mentorInsightCard]}>
          <Text style={[styles.mentorInsightTitle, themeStyles.mentorInsightTitle]}>Subject Insights</Text>
          <View style={styles.mentorInsightStack}>
            <View style={[styles.mentorMicroCard, themeStyles.mentorMicroCard]}>
              <View>
                <Text style={[styles.mentorInsightText, themeStyles.mentorInsightText]}>Performance Trend</Text>
                <View style={[styles.mentorTrendPill, themeStyles.mentorTrendPill]}>
                  <Text style={[styles.mentorTrendPillText, themeStyles.mentorTrendPillText]}>{detail.trendLabel}</Text>
                  <Ionicons name={trendIconName} size={11} color={palette.accent} />
                </View>
              </View>
            </View>

            <View style={[styles.mentorMicroCard, themeStyles.mentorMicroCard]}>
              <View>
                <Text style={[styles.mentorInsightText, themeStyles.mentorInsightText]}>Total Study Time</Text>
                <Text style={[styles.mentorMicroValue, themeStyles.mentorMicroValue]}>{detail.studyTime}</Text>
              </View>
              <View style={[styles.mentorWatchIcon, themeStyles.mentorWatchIcon]}>
                <Ionicons name="time-outline" size={16} color={palette.accent} />
              </View>
            </View>
          </View>
        </View>
      </View>

      <View style={styles.mentorCompactHeroShell}>
        <ScrollView
          ref={subjectHeroRef}
          horizontal
          pagingEnabled
          showsHorizontalScrollIndicator={false}
          snapToInterval={subjectHeroSnapInterval}
          decelerationRate="fast"
          onTouchStart={() => setSubjectHeroPaused(true)}
          onTouchEnd={() => setSubjectHeroPaused(false)}
          onMomentumScrollEnd={(event) => {
            const nextIndex = Math.round(event.nativeEvent.contentOffset.x / subjectHeroSnapInterval);
            setSubjectHeroIndex(nextIndex);
            setSubjectHeroPaused(false);
          }}
          contentContainerStyle={styles.mentorCompactHeroTrack}
        >
          {subjectHeroCards.map((subjectHero) => (
            <View
              key={subjectHero.id}
              style={[
                styles.mentorCompactHeroCard,
                styles.mentorDetailScopedHero,
                {
                  width: subjectHeroWidth,
                  backgroundColor: palette.panel,
                  borderColor: '#BBF7D0',
                  shadowColor: palette.textStrong,
                },
              ]}
            >
              <View style={styles.mentorCompactHeroBody}>
                <View style={styles.mentorCompactHeroBadgeRow}>
                  <View style={styles.mentorCompactHeroBadge}>
                    <Ionicons name="sparkles" size={11} color="#FFFFFF" />
                    <Text numberOfLines={1} style={styles.mentorCompactHeroBadgeText}>{subjectHero.eyebrow}</Text>
                  </View>
                </View>

                <View style={styles.mentorCompactHeroTopRow}>
                  <View style={styles.mentorCompactHeroLeft}>
                    <View style={[styles.mentorCompactHeroIconBox, { backgroundColor: '#F3E8FF' }]}>
                      <Ionicons name="book-outline" size={18} color="#7C3AED" />
                    </View>
                    <View style={styles.mentorCompactHeroCopy}>
                      <Text numberOfLines={1} style={[styles.mentorCompactHeroTitle, { color: palette.textStrong }]}>{subjectHero.title}</Text>
                      <Text numberOfLines={1} style={[styles.mentorCompactHeroSubtitle, { color: palette.textSoft }]}>{subjectHero.subtitle || subjectHero.title}</Text>
                      <View style={styles.mentorCompactHeroChipRow}>
                        <View style={[styles.mentorCompactHeroChip, styles.mentorCompactHeroWeakChip, { backgroundColor: '#FFE4E6', borderColor: 'transparent' }]}>
                          <Text numberOfLines={1} style={styles.mentorCompactHeroWeakChipText}>{subjectHero.tag}</Text>
                        </View>
                        {subjectHero.questionLabel ? (
                          <View style={[styles.mentorCompactHeroChip, styles.mentorCompactHeroCountChip, { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }]}>
                            <Text numberOfLines={1} style={[styles.mentorCompactHeroChipText, { color: palette.textSoft }]}>{subjectHero.questionLabel}</Text>
                          </View>
                        ) : null}
                      </View>
                    </View>
                  </View>
                </View>

              </View>

              <View style={styles.mentorCompactHeroFooter}>
                <View style={styles.mentorCompactHeroProgressRow}>
                  <Text numberOfLines={1} style={[styles.mentorCompactHeroProgressLabel, { color: palette.textSoft }]}>Current Progress</Text>
                  <View style={[styles.mentorCompactHeroProgressTrack, { backgroundColor: palette.borderStrong }]}>
                    <View style={[styles.mentorCompactHeroProgressFill, { width: `${subjectHero.progressValue}%` }]} />
                  </View>
                  <Text numberOfLines={1} style={styles.mentorCompactHeroProgressValue}>{subjectHero.progressDisplay}</Text>
                </View>

                <Pressable
                  disabled={busy || !subjectHero.payload}
                  style={({ pressed }) => [styles.mentorCompactHeroButton, (busy || !subjectHero.payload) && styles.mentorLiveDisabledButton, getButtonPressState(pressed)]}
                  onPress={() => subjectHero.payload && onStart(subjectHero.payload)}
                >
                  <Text numberOfLines={1} style={styles.mentorCompactHeroButtonText}>{subjectHero.cta}</Text>
                </Pressable>
              </View>
            </View>
          ))}
        </ScrollView>
        {subjectHeroCards.length > 1 ? (
          <View style={styles.mentorCompactHeroDots}>
            {subjectHeroCards.map((subjectHero, index) => (
              <Pressable
                key={subjectHero.id || `subject-hero-dot-${index}`}
                style={[
                  styles.mentorCompactHeroDot,
                  { backgroundColor: palette.borderStrong },
                  index === subjectHeroIndex && styles.mentorCompactHeroDotActive,
                ]}
                onPress={() => setSubjectHeroIndex(index)}
              />
            ))}
          </View>
        ) : null}
      </View>

      <View style={[styles.mentorDetailActionCard, themeStyles.mentorDetailActionCard, styles.mentorDetailActionCardCoverage]}>
        <View style={styles.mentorDetailActionHeader}>
          <View>
            <Text style={[styles.mentorDetailActionTitle, themeStyles.mentorDetailActionTitle]}>New Coverage</Text>
          </View>
          <View style={[styles.mentorDetailActionIcon, themeStyles.mentorDetailActionIcon]}>
            <Ionicons name="sparkles-outline" size={18} color={palette.accent} />
          </View>
        </View>
        <View style={styles.mentorDetailActionMeta}>
          <Text style={[styles.mentorDetailActionMetaText, themeStyles.mentorDetailActionMetaText]}>Suggested by AI</Text>
          <Text style={[styles.mentorDetailActionMetaText, themeStyles.mentorDetailActionMetaText]}>{detail.discovery_meta || 'Start new or lightly covered topics'}</Text>
        </View>
        <Pressable
          disabled={busy || !detail.discovery_payload}
          style={({ pressed }) => [styles.mentorDetailActionButton, styles.mentorDetailActionButtonCoverage, themeStyles.mentorDetailActionButtonCoverage, (!detail.discovery_payload || busy) && { opacity: 0.45 }, getButtonPressState(pressed)]}
          onPress={() => detail.discovery_payload && onStart(detail.discovery_payload)}
        >
          <Text style={styles.mentorDetailActionButtonText}>Start New Topics</Text>
        </Pressable>
      </View>

      <View style={[styles.mentorDetailActionCard, themeStyles.mentorDetailActionCard, styles.mentorDetailActionCardCoverage]}>
        <View style={styles.mentorDetailActionHeader}>
          <View>
            <Text style={[styles.mentorDetailActionTitle, themeStyles.mentorDetailActionTitle]}>Revision Gaps</Text>
          </View>
          <View style={[styles.mentorDetailActionIcon, themeStyles.mentorDetailActionIcon]}>
            <Ionicons name="alert-circle-outline" size={18} color={palette.accent} />
          </View>
        </View>
        <View style={styles.mentorDetailActionMeta}>
          <Text style={[styles.mentorDetailActionMetaText, themeStyles.mentorDetailActionMetaText]}>Suggested by AI</Text>
          <Text style={[styles.mentorDetailActionMetaText, themeStyles.mentorDetailActionMetaText]}>{detail.coverage_meta || 'Why this?'}</Text>
        </View>
        <Pressable
          disabled={busy || !detail.coverage_payload}
          style={({ pressed }) => [styles.mentorDetailActionButton, styles.mentorDetailActionButtonCoverage, themeStyles.mentorDetailActionButtonCoverage, (!detail.coverage_payload || busy) && { opacity: 0.45 }, getButtonPressState(pressed)]}
          onPress={() => detail.coverage_payload && onStart(detail.coverage_payload)}
        >
          <Text style={styles.mentorDetailActionButtonText}>Revision Gaps</Text>
        </Pressable>
      </View>

      <View style={[styles.mentorDetailActionCard, themeStyles.mentorDetailActionCard, styles.mentorDetailActionCardImprovement]}>
        <View style={styles.mentorDetailActionHeader}>
          <View>
            <Text style={[styles.mentorDetailActionTitle, themeStyles.mentorDetailActionTitle]}>{improvementTitle}</Text>
          </View>
          <View style={[styles.mentorDetailActionIcon, themeStyles.mentorDetailActionIcon]}>
            <Ionicons name="trending-up-outline" size={18} color={palette.accent} />
          </View>
        </View>
        <View style={styles.mentorDetailActionMeta}>
          <Text style={[styles.mentorDetailActionMetaText, themeStyles.mentorDetailActionMetaText]}>Suggested by AI</Text>
          <Text style={[styles.mentorDetailActionMetaText, themeStyles.mentorDetailActionMetaText]}>{improvementMetaLine}</Text>
        </View>
        <Pressable
          disabled={busy}
          style={({ pressed }) => [styles.mentorDetailActionButton, styles.mentorDetailActionButtonImprovement, themeStyles.mentorDetailActionButtonImprovement, getButtonPressState(pressed)]}
          onPress={() => detail.improvement_payload && onStart(detail.improvement_payload)}
        >
          <Text style={styles.mentorDetailActionButtonText}>{improvementCta}</Text>
        </Pressable>
      </View>
    </View>
  );
}

function MockResultScreen({ branding = null }) {
  const { palette } = useThemeMode();
  const { width: screenWidth } = useWindowDimensions();
  const isSmallPhone = screenWidth < 360;
  const isTablet = screenWidth >= 768;
  const contentPadding = isTablet ? 24 : (isSmallPhone ? 12 : 16);
  const contentWidth = Math.min(screenWidth - (contentPadding * 2), isTablet ? 860 : screenWidth - (contentPadding * 2));
  const resultStatGap = 12;
  const resultSummaryColumns = 2;
  const resultSummaryWidth = Math.floor((contentWidth - (resultStatGap * (resultSummaryColumns - 1))) / resultSummaryColumns);
  const sectionScoreColumns = isTablet ? 3 : 2;
  const sectionScoreWidth = Math.floor((contentWidth - (resultStatGap * (sectionScoreColumns - 1))) / sectionScoreColumns);
  const totalQuestions = 100;
  const correctAnswers = 71;
  const incorrectAnswers = 29;
  const attemptedQuestions = correctAnswers + incorrectAnswers;
  const unattemptedQuestions = Math.max(0, totalQuestions - attemptedQuestions);
  const overviewMetrics = [
    { label: 'Score', value: `${correctAnswers} / ${totalQuestions}` },
    { label: 'Rank', value: '02' },
    { label: 'Percentile', value: '92%' },
    { label: 'Accuracy', value: '71%' },
  ];
  const questionMetrics = [
    { label: 'Attempted', value: `${attemptedQuestions}` },
    { label: 'Correct', value: `${correctAnswers}` },
    { label: 'Incorrect', value: `${incorrectAnswers}` },
    { label: 'Unattempted', value: `${unattemptedQuestions}` },
  ];
  const sectionScores = [
    { title: 'Mathematics', score: '18 / 25', trend: '+3' },
    { title: 'Physics', score: '14 / 25', trend: '-2' },
    { title: 'Chemistry', score: '19 / 25', trend: '+1' },
    { title: 'English', score: '20 / 25', trend: '+4' },
  ];
  const insights = [
    { label: 'Accuracy is strong in English.', detail: 'Keep this pace for verbal reasoning.' },
    { label: 'Physics needs faster revision.', detail: 'Solve 8 more problems from Electrostatics.' },
    { label: 'Chemistry gap is narrowing.', detail: 'Focus on reaction mechanisms next.' },
  ];

  return (
    <View style={styles.mockResultScreen}>
      <AppPageBannerNative
        title="Full Mock 01"
        subtitle="Your score breakdown and next focus areas."
        branding={branding}
        tone="soft"
        bleed
        bleedInset={contentPadding}
        rightContent={(
          <View style={styles.appPageBannerRankPillSoft}>
            <Text style={styles.appPageBannerRankTextSoft}>Rank 02</Text>
          </View>
        )}
      />

      <View style={[styles.resultCard, { backgroundColor: palette.panel, borderColor: palette.borderStrong }]}>
        <Text style={[styles.resultSummaryTitle, { color: palette.textStrong }]}>Performance summary</Text>
        <View style={styles.resultSummaryGrid}>
          {overviewMetrics.map((item) => (
            <View key={item.label} style={[styles.resultSummaryTile, { width: resultSummaryWidth, backgroundColor: palette.panelAlt, borderColor: palette.border }]}>
              <Text style={[styles.resultSummaryLabel, { color: palette.textSoft }]}>{item.label}</Text>
              <Text style={[styles.resultSummaryValue, { color: palette.textStrong }]}>{item.value}</Text>
            </View>
          ))}
        </View>
      </View>

      <View style={[styles.resultCard, { backgroundColor: palette.panel, borderColor: palette.borderStrong }]}>
        <Text style={[styles.resultSummaryTitle, { color: palette.textStrong }]}>Question summary</Text>
        <View style={styles.resultSummaryGrid}>
          {questionMetrics.map((item) => (
            <View key={item.label} style={[styles.resultSummaryTile, { width: resultSummaryWidth, backgroundColor: palette.panelAlt, borderColor: palette.border }]}>
              <Text style={[styles.resultSummaryLabel, { color: palette.textSoft }]}>{item.label}</Text>
              <Text style={[styles.resultSummaryValue, { color: palette.textStrong }]}>{item.value}</Text>
            </View>
          ))}
        </View>
      </View>

      <View style={[styles.cutoffCard, { backgroundColor: palette.panel, borderColor: palette.borderStrong }]}> 
        <View style={styles.cutoffHeader}>
          <Text style={styles.cutoffTitle}>Cutoff tracker</Text>
          <View style={[styles.cutoffPill, { backgroundColor: palette.panelAlt, borderColor: palette.border }]}> 
            <Text style={[styles.cutoffPillText, { color: palette.textStrong }]}>Target 85%</Text>
          </View>
        </View>
        <Text style={[styles.cutoffText, { color: palette.textSoft }]}>You are 14 points below the target cutoff. Focus on high-value questions to close the gap.</Text>
        <View style={[styles.cutoffBarTrack, { backgroundColor: palette.panelAlt }]}> 
          <View style={[styles.cutoffBarFill, { width: '71%', backgroundColor: palette.accent }]} />
        </View>
        <View style={styles.cutoffSummaryRow}>
          <Text style={[styles.cutoffSummaryLabel, { color: palette.textSoft }]}>Your score</Text>
          <Text style={[styles.cutoffSummaryValue, { color: palette.textStrong }]}>71%</Text>
        </View>
      </View>

      <View style={styles.sectionScoreGrid}>
        {sectionScores.map((section) => (
          <View key={section.title} style={[styles.sectionScoreCard, { width: sectionScoreWidth, backgroundColor: palette.panel, borderColor: palette.borderStrong }]}> 
            <View style={styles.sectionScoreMeta}>
              <Text style={[styles.sectionScoreTitle, { color: palette.textStrong }]}>{section.title}</Text>
              <Text style={[styles.sectionScoreTrend, { color: section.trend.startsWith('+') ? '#16a34a' : '#dc2626' }]}>{section.trend}</Text>
            </View>
            <Text style={[styles.sectionScoreValue, { color: palette.textStrong }]}>{section.score}</Text>
          </View>
        ))}
      </View>

      <View style={[styles.insightsCard, { backgroundColor: palette.panel, borderColor: palette.borderStrong }]}> 
        <Text style={[styles.insightsTitle, { color: palette.textStrong }]}>Key insights</Text>
        {insights.map((insight) => (
          <View key={insight.label} style={styles.insightRow}>
            <View style={[styles.insightBullet, { backgroundColor: palette.accentSoft }]} />
            <View style={styles.insightTextWrap}>
              <Text style={[styles.insightLabel, { color: palette.textStrong }]}>{insight.label}</Text>
              <Text style={[styles.insightDetail, { color: palette.textSoft }]}>{insight.detail}</Text>
            </View>
          </View>
        ))}
      </View>

      <Pressable style={[styles.resultPrimaryButton, { backgroundColor: palette.accent }]}> 
        <Text style={styles.resultPrimaryButtonText}>Review Answers</Text>
      </Pressable>
    </View>
  );
}

function MockCenterContent({
  branding = null,
  mockView,
  setMockView,
  mockSearchQuery,
  subjectFilter,
  setSubjectFilter,
  topicFilter,
  setTopicFilter,
  previousAttempts,
  fullMocks,
  aiMockCard,
  subjectGroups,
  topicGroups,
  pyqMocks,
  onStartTest,
  onGenerateAiMock,
  onOpenUpgrade,
  onAiAnalysis,
}) {
  const { palette, themeStyles } = useThemeMode();
  const subjectTabsResolved = ['All', ...Object.keys(subjectGroups || {})];
  const topicTabsResolved = ['All', ...Object.keys(topicGroups || {})];
  const orderedAttempts = getLatestAttempts(previousAttempts, Number.POSITIVE_INFINITY);

  if (mockView === 'result') {
    return <MockResultScreen branding={branding} />;
  }

  if (mockView === 'attempts') {
    return (
      <View style={styles.previousAttemptsSection}>
        <View style={styles.headerRow}>
          <Text style={[styles.sectionHeaderTitle, themeStyles.sectionHeaderTitle]}>All Attempts</Text>
          <Pressable style={({ pressed }) => [styles.aiAnalysisButton, themeStyles.aiAnalysisButton, getButtonPressState(pressed)]} onPress={onAiAnalysis}>
            <Text style={[styles.aiAnalysisButtonText, themeStyles.aiAnalysisButtonText]}>AI Analysis</Text>
          </Pressable>
        </View>
        <View style={styles.listContainer}>
          {orderedAttempts.map((item) => (
            <MockCompactAttemptRowNative
              key={item?.id || getAttemptKey(item) || getMockAttemptTitle(item)}
              attempt={item}
              allAttempts={previousAttempts}
              onPress={() => onStartTest(item, item?.action_type === 'submitted_mock' ? 'result' : null)}
            />
          ))}
        </View>
      </View>
    );
  }

  if (mockView === 'full') {
    return (
      <MockListSubscreenNative
        mockView={mockView}
        setMockView={setMockView}
        mockSearchQuery={mockSearchQuery}
        fullMocks={fullMocks}
        aiMockCard={aiMockCard}
        subjectGroups={subjectGroups}
        topicGroups={topicGroups}
        pyqMocks={pyqMocks}
        onPressItem={onStartTest}
        onGenerateAiMock={onGenerateAiMock}
        onOpenUpgrade={onOpenUpgrade}
      />
    );
  }

  if (mockView === 'subject') {
    return (
      <MockListSubscreenNative
        mockView={mockView}
        setMockView={setMockView}
        mockSearchQuery={mockSearchQuery}
        fullMocks={fullMocks}
        aiMockCard={aiMockCard}
        subjectGroups={subjectGroups}
        topicGroups={topicGroups}
        pyqMocks={pyqMocks}
        onPressItem={onStartTest}
        onGenerateAiMock={onGenerateAiMock}
        onOpenUpgrade={onOpenUpgrade}
      />
    );
  }

  if (mockView === 'topic') {
    return (
      <MockListSubscreenNative
        mockView={mockView}
        setMockView={setMockView}
        mockSearchQuery={mockSearchQuery}
        fullMocks={fullMocks}
        aiMockCard={aiMockCard}
        subjectGroups={subjectGroups}
        topicGroups={topicGroups}
        pyqMocks={pyqMocks}
        onPressItem={onStartTest}
        onGenerateAiMock={onGenerateAiMock}
        onOpenUpgrade={onOpenUpgrade}
      />
    );
  }

  if (mockView === 'pyq') {
    return (
      <MockListSubscreenNative
        mockView={mockView}
        setMockView={setMockView}
        mockSearchQuery={mockSearchQuery}
        fullMocks={fullMocks}
        aiMockCard={aiMockCard}
        subjectGroups={subjectGroups}
        topicGroups={topicGroups}
        pyqMocks={pyqMocks}
        onPressItem={onStartTest}
        onGenerateAiMock={onGenerateAiMock}
        onOpenUpgrade={onOpenUpgrade}
      />
    );
  }

  return (
    <View style={styles.previousAttemptsSection}>
      <View style={styles.headerRow}>
        <Text style={[styles.sectionHeaderTitle, themeStyles.sectionHeaderTitle]}>Previous Attempts</Text>
        <Pressable style={({ pressed }) => [styles.aiAnalysisButton, themeStyles.aiAnalysisButton, getButtonPressState(pressed)]} onPress={onAiAnalysis}>
          <Text style={[styles.aiAnalysisButtonText, themeStyles.aiAnalysisButtonText]}>AI Analysis</Text>
        </Pressable>
      </View>
      <View style={styles.listContainer}>
        {previousAttempts.map((item) => {
          const trend = buildAttemptTrend(item, previousAttempts);
          const score = getAttemptScore(item);
          return (
          <Pressable key={item.id || item.title} style={({ pressed }) => [styles.previousAttemptCard, themeStyles.previousAttemptCard, getCardPressState(pressed)]} onPress={() => onStartTest(item)}>
            <View style={styles.leftSection}>
              <View style={[styles.iconBox, themeStyles.iconBox]}>
                <Ionicons name="clipboard-outline" size={18} color={palette.textStrong} />
              </View>
              <View style={styles.textBlock}>
                <Text style={[styles.previousAttemptTitle, themeStyles.previousAttemptTitle]}>
                  {item.title}
                  {item?.attempt_label ? <Text style={{ fontSize: 10.5, fontWeight: '800', color: palette.textSoft }}>  {item.attempt_label}</Text> : null}
                </Text>
                <Text style={[styles.previousAttemptDate, themeStyles.previousAttemptDate]}>{item.date}</Text>
              </View>
            </View>
            <View style={styles.rightSection}>
              <Text style={[styles.previousAttemptScore, themeStyles.previousAttemptScore]}>{score}%</Text>
              <Text style={[styles.previousAttemptTrend, themeStyles.previousAttemptTrend]}>{trend.label}</Text>
            </View>
          </Pressable>
        )})}
      </View>
    </View>
  );
}

function FilterSection({ containerStyle, selected, onSelect, groups, tabs, cardType, onStartTest }) {
  const { themeStyles } = useThemeMode();
  const renderedGroups = selected === 'All'
    ? Object.entries(groups)
    : Object.entries(groups).filter(([group]) => group === selected);

  return (
    <View style={containerStyle}>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.subjectScrollBar}>
        {tabs.map((item) => (
          <Pressable
            key={item}
            style={({ pressed }) => [styles.filterChip, themeStyles.filterChip, selected === item && styles.filterChipActive, selected === item && themeStyles.filterChipActive, getButtonPressState(pressed)]}
            onPress={() => onSelect(item)}
          >
            <Text style={[styles.filterChipText, themeStyles.filterChipText, selected === item && styles.filterChipTextActive, selected === item && themeStyles.filterChipTextActive]}>{item}</Text>
          </Pressable>
        ))}
      </ScrollView>

      <View style={styles.subjectContent}>
        {renderedGroups.map(([group, items]) => (
          <View key={group} style={styles.groupBlock}>
            <Text style={[styles.groupTitle, themeStyles.groupTitle]}>{group}</Text>
            <View style={styles.listContainer}>
              {items.map((item) => (
                <UnifiedTestCard key={`${group}-${item.title}`} item={item} onPress={onStartTest} />
              ))}
            </View>
          </View>
        ))}
      </View>
    </View>
  );
}

function UnifiedTestCard({ item, onPress }) {
  const { themeStyles } = useThemeMode();
  const isPaused = item?.action_type === 'resume_mock' || item?.attempt_status === 'paused';
  const isCompleted = item?.action_type === 'submitted_mock' || item?.attempt_status === 'submitted';
  const reattemptDisabled = Boolean(isCompleted && item?.can_reattempt === false);

  const handleButtonPress = (event, action = null) => {
    event?.stopPropagation?.();
    onPress(item, action);
  };

  return (
    <Pressable style={({ pressed }) => [styles.unifiedTestCard, themeStyles.unifiedTestCard, getCardPressState(pressed)]} onPress={() => onPress(item, isCompleted ? 'result' : null)}>
      <Text style={[styles.unifiedCardTitle, themeStyles.unifiedCardTitle]}>{item.title}</Text>
      <Text style={[styles.unifiedCardMeta, themeStyles.unifiedCardMeta]}>{item.meta}</Text>
      {!!item.difficulty && <Text style={[styles.unifiedCardDifficulty, themeStyles.unifiedCardDifficulty]}>{item.difficulty}</Text>}
      {isPaused ? (
        <View style={{ alignSelf: 'flex-start', marginTop: 8, paddingHorizontal: 12, paddingVertical: 6, borderRadius: 999, backgroundColor: 'rgba(56,189,248,0.12)', borderWidth: 1, borderColor: 'rgba(56,189,248,0.28)' }}>
          <Text style={{ color: '#38bdf8', fontSize: 11, fontWeight: '700', textTransform: 'uppercase', letterSpacing: 1 }}>Paused • Resume Test</Text>
        </View>
      ) : null}
      {isCompleted ? (
        <View style={{ marginTop: 10, gap: 8 }}>
          <Pressable style={({ pressed }) => [styles.primaryButton, styles.startTestButton, { opacity: reattemptDisabled ? 0.5 : 1 }, getButtonPressState(pressed)]} disabled={reattemptDisabled} onPress={(event) => handleButtonPress(event, 'reattempt')}>
            <Text style={[styles.primaryButtonText, styles.startTestButtonText]}>{reattemptDisabled ? 'Max Attempts Used' : 'Reattempt'}</Text>
          </Pressable>
          <View style={{ flexDirection: 'row', gap: 8 }}>
            <Pressable style={({ pressed }) => [{ flex: 1, height: 40, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: 'rgba(255,255,255,0.06)', borderWidth: 1, borderColor: 'rgba(148,163,184,0.18)' }, getButtonPressState(pressed)]} onPress={(event) => handleButtonPress(event, 'result')}>
              <Text style={{ color: '#fff', fontSize: 12, fontWeight: '700' }}>Analyse Result</Text>
            </Pressable>
            <Pressable style={({ pressed }) => [{ flex: 1, height: 40, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: 'rgba(217,70,239,0.14)', borderWidth: 1, borderColor: 'rgba(217,70,239,0.28)' }, getButtonPressState(pressed)]} onPress={(event) => handleButtonPress(event, 'explanation')}>
              <Text style={{ color: '#f5d0fe', fontSize: 12, fontWeight: '700' }}>Explanation</Text>
            </Pressable>
          </View>
        </View>
      ) : (
        <View style={styles.cardButtonRow}>
          <Pressable style={({ pressed }) => [styles.primaryButton, styles.startTestButton, getButtonPressState(pressed)]} onPress={handleButtonPress}>
            <Text style={[styles.primaryButtonText, styles.startTestButtonText]}>{item.cta_label || (isPaused ? 'Resume Test' : 'Start Test')}</Text>
          </Pressable>
        </View>
      )}
    </Pressable>
  );
}

function flattenMockGroupItems(groups = {}) {
  return Object.entries(groups || {}).flatMap(([groupName, items]) => (
    (items || []).map((item) => ({
      ...item,
      group_name: groupName,
    }))
  ));
}

function getMockItemsByType(fullMocks = [], subjectGroups = {}, topicGroups = {}, pyqMocks = []) {
  return {
    full: Array.isArray(fullMocks) ? fullMocks : [],
    subject: flattenMockGroupItems(subjectGroups),
    topic: flattenMockGroupItems(topicGroups),
    pyq: Array.isArray(pyqMocks) ? pyqMocks : [],
  };
}

function itemsByTypeFallback(fullMocks = [], subjectGroups = {}, topicGroups = {}, pyqMocks = []) {
  return getMockItemsByType(fullMocks, subjectGroups, topicGroups, pyqMocks);
}

function getDefaultExpandedMockItemIds(fullItems = []) {
  const attempted = (fullItems || [])
    .filter((item) => Array.isArray(item?.attempt_cards) && item.attempt_cards.length > 0)
    .map((item) => `${item?.id || item?.title || ''}`);

  if (attempted.length) {
    return attempted;
  }

  const firstCompleted = (fullItems || []).find((item) => getMockStatusKey(item) === 'completed');
  return firstCompleted ? [`${firstCompleted?.id || firstCompleted?.title || ''}`] : [];
}

function getMockStatusKey(item) {
  if (item?.action_type === 'submitted_mock' || item?.attempt_status === 'submitted') {
    return 'completed';
  }

  if (item?.action_type === 'resume_mock' && item?.attempt_status === 'in_progress') {
    return 'in_progress';
  }

  if (item?.action_type === 'resume_mock' || item?.attempt_status === 'paused') {
    return 'paused';
  }

  return 'ready';
}

function getMockStatusPresentation(item) {
  const key = getMockStatusKey(item);

  if (key === 'completed') {
    return {
      key,
      label: 'Completed',
      bg: '#DBEAFE',
      text: '#2563EB',
    };
  }

  if (key === 'paused') {
    return {
      key,
      label: 'Paused',
      bg: '#FEF3C7',
      text: '#D97706',
    };
  }

  if (key === 'in_progress') {
    return {
      key,
      label: 'In Progress',
      bg: '#DBEAFE',
      text: '#2563EB',
    };
  }

  return {
    key,
    label: 'Ready',
    bg: '#DCFCE7',
    text: '#16A34A',
  };
}

function getMockTypeLabel(item, fallbackView = 'full') {
  const rawType = `${item?.generated_type || item?.type || fallbackView || 'full'}`.toLowerCase();
  if (rawType.includes('pyq')) return 'PYQ';
  if (rawType.includes('subject')) return 'Subject';
  if (rawType.includes('topic')) return 'Topic';
  return 'Adaptive';
}

function getMockRowMeta(item, fallbackView = 'full') {
  const questionCount = Number(item?.question_count || item?.total_questions || item?.instruction_snapshot?.question_count || 0);
  const duration = Number(item?.duration || item?.duration_minutes || item?.instruction_snapshot?.duration_minutes || 0);
  const typeLabel = getMockTypeLabel(item, fallbackView);

  return [
    questionCount > 0 ? `${questionCount} Qs` : null,
    duration > 0 ? `${duration} mins` : null,
    typeLabel,
  ].filter(Boolean).join(' | ');
}

function getMockTypeIconSpec(item, fallbackView = 'full') {
  const rawType = `${item?.generated_type || item?.type || fallbackView || 'full'}`.toLowerCase();

  if (item?.is_ai_generated) {
    return { icon: 'sparkles-outline', bg: '#F3E8FF', tint: '#7C3AED' };
  }

  if (rawType.includes('subject')) {
    return { icon: 'book-outline', bg: '#FFF7ED', tint: '#F97316' };
  }

  if (rawType.includes('topic')) {
    return { icon: 'time-outline', bg: '#FEF2F2', tint: '#EF4444' };
  }

  if (rawType.includes('pyq')) {
    return { icon: 'school-outline', bg: '#FFF7ED', tint: '#EA580C' };
  }

  return { icon: 'document-text-outline', bg: '#EEF2FF', tint: '#2563EB' };
}

function getAiMockTheme(theme = 'light') {
  if (theme === 'dark') {
    return {
      cardBackground: 'rgba(43, 21, 84, 0.96)',
      cardBorder: 'rgba(196, 181, 253, 0.32)',
      cardShadow: '#C4B5FD',
      softBackground: 'rgba(91, 33, 182, 0.18)',
      softBorder: 'rgba(167, 139, 250, 0.24)',
      title: '#F5F3FF',
      meta: '#DDD6FE',
      badgeBackground: 'rgba(124, 58, 237, 0.28)',
      badgeText: '#E9D5FF',
      accent: '#A78BFA',
      accentStrong: '#8B5CF6',
      buttonGradient: ['#7C3AED', '#A855F7'],
    };
  }

  return {
    cardBackground: '#FAF5FF',
    cardBorder: '#D8B4FE',
    cardShadow: '#C084FC',
    softBackground: '#F3E8FF',
    softBorder: '#E9D5FF',
    title: '#4C1D95',
    meta: '#6D28D9',
    badgeBackground: '#EDE9FE',
    badgeText: '#6D28D9',
    accent: '#7C3AED',
    accentStrong: '#6D28D9',
    buttonGradient: ['#7C3AED', '#A855F7'],
  };
}

function getMockActiveItemProgress(item) {
  const progressPercent = Math.max(0, Math.min(100, Number(item?.progress_percent || 0)));
  const lastQuestionIndex = Number(item?.last_question_index || 0);

  return {
    percent: progressPercent,
    label: lastQuestionIndex > 0
      ? `You left off at Question ${lastQuestionIndex}`
      : 'Continue from your latest saved progress',
  };
}

function getMockCompletedStats(item) {
  const totalMarks = Number(
    item?.total_marks
    || (Number(item?.instruction_snapshot?.mark_per_question || 0) * Number(item?.question_count || item?.total_questions || item?.instruction_snapshot?.question_count || 0))
    || 0
  );
  const score = Number(item?.score ?? item?.marks_obtained ?? 0);
  const percentage = totalMarks > 0
    ? (score / totalMarks) * 100
    : Number(item?.accuracy || 0);
  const rank = item?.rank;
  const totalCandidates = item?.total_candidates;

  return {
    score,
    totalMarks,
    percentage: Math.max(0, Math.min(100, percentage)),
    rank,
    totalCandidates,
  };
}

function getMockPerformanceBadge(percentage) {
  if (percentage >= 80) {
    return { label: 'Excellent', bg: '#DCFCE7', text: '#16A34A' };
  }
  if (percentage >= 60) {
    return { label: 'Good', bg: '#DBEAFE', text: '#2563EB' };
  }
  if (percentage >= 40) {
    return { label: 'Average', bg: '#FEF3C7', text: '#D97706' };
  }
  return { label: 'Poor', bg: '#FEE2E2', text: '#DC2626' };
}

function formatCompactNumber(value) {
  if (value === null || typeof value === 'undefined' || value === '') return '--';
  const numeric = Number(value);
  if (!Number.isFinite(numeric)) return '--';
  return numeric.toLocaleString('en-IN');
}

function getMockLibrarySearchText(item, fallbackView = 'full') {
  return [
    item?.title,
    item?.subject_name,
    item?.group_name,
    getMockRowMeta(item, fallbackView),
    getMockStatusPresentation(item).label,
  ].filter(Boolean).join(' ').toLowerCase();
}

function getMockSequenceComparableType(item) {
  const rawCategory = `${item?.category || item?.generated_type || ''}`.trim().toLowerCase();

  if (rawCategory === 'full') return 'full';
  if (rawCategory === 'pyq' || item?.is_pyq) return 'pyq';
  if (`${item?.title || ''}`.toLowerCase().includes('pyq')) return 'pyq';

  return null;
}

function getMockDisplaySequenceNumber(item) {
  const title = `${item?.title || ''}`.trim();
  const match = title.match(/(\d+)(?!.*\d)/);

  if (!match) {
    return null;
  }

  return Math.max(0, Number(match[1] || 0));
}

function mockListSortTuple(item) {
  const comparableType = getMockSequenceComparableType(item);
  const sequence = comparableType ? getMockSortableDisplaySequence(item) : null;

  if (comparableType) {
    return [
      comparableType === 'full' ? getMockDisplayLaneNative(item) : 3,
      sequence === null ? 1 : 0,
      sequence ?? Number.MAX_SAFE_INTEGER,
      Number(item?.library_order || item?.id || Number.MAX_SAFE_INTEGER),
      0,
    ];
  }

  const status = getMockStatusKey(item);
  return [
    2,
    status === 'in_progress' ? 0 : (status === 'paused' ? 1 : (status === 'ready' ? 2 : 3)),
    -Number(item?.progress_percent || 0),
    -Number(item?.submitted_attempt_ts || 0),
    Number(item?.library_order || item?.id || 0),
  ];
}

function getMockDisplayLaneNative(item = {}) {
  if (!item?.is_ai_generated) {
    return 1;
  }

  return getMockStatusKey(item) === 'completed' ? 2 : 0;
}

function getMockSortableDisplaySequence(item = {}) {
  if (item?.is_ai_generated && Number.isFinite(Number(item?.ai_mock_sequence))) {
    return Number(item.ai_mock_sequence);
  }

  return getMockDisplaySequenceNumber(item);
}

function MockListSubscreenNative({
  mockView,
  setMockView,
  mockSearchQuery,
  fullMocks,
  aiMockCard,
  subjectGroups,
  topicGroups,
  pyqMocks,
  onPressItem,
  onGenerateAiMock,
  onOpenUpgrade,
}) {
  const { palette, theme } = useThemeMode();
  const [statusFilter, setStatusFilter] = useState('All');
  const [subjectLaneFilter, setSubjectLaneFilter] = useState('All');
  const [topicLaneFilter, setTopicLaneFilter] = useState('All');
  const [expandedItemIds, setExpandedItemIds] = useState([]);

  const itemsByType = useMemo(
    () => getMockItemsByType(fullMocks, subjectGroups, topicGroups, pyqMocks),
    [fullMocks, subjectGroups, topicGroups, pyqMocks]
  );

  const laneItems = itemsByType[mockView] || [];

  useEffect(() => {
    setStatusFilter('All');
    setSubjectLaneFilter('All');
    setTopicLaneFilter('All');
    setExpandedItemIds([]);
  }, [mockView]);

  useEffect(() => {
    setExpandedItemIds((current) => {
      const visibleIds = new Set(laneItems.map((item) => `${item?.id || item?.title || ''}`));
      return current.filter((id) => visibleIds.has(id));
    });
  }, [laneItems]);

  const currentItems = useMemo(() => {
    const query = `${mockSearchQuery || ''}`.trim().toLowerCase();
    const activeLaneFilter = mockView === 'subject'
      ? subjectLaneFilter
      : (mockView === 'topic' ? topicLaneFilter : 'All');
    const baseItems = (itemsByType[mockView] || [])
      .filter((item) => activeLaneFilter === 'All' || `${item?.group_name || item?.subject_name || ''}` === activeLaneFilter)
      .slice()
      .sort((a, b) => {
      const left = mockListSortTuple(a);
      const right = mockListSortTuple(b);
      for (let index = 0; index < left.length; index += 1) {
        if (left[index] < right[index]) return -1;
        if (left[index] > right[index]) return 1;
      }
      return 0;
    });

    return query
      ? baseItems.filter((item) => getMockLibrarySearchText(item, mockView).includes(query))
      : baseItems;
  }, [itemsByType, mockView, mockSearchQuery, subjectLaneFilter, topicLaneFilter]);

  const activeCardItem = useMemo(() => {
    if (!['All', 'In Progress', 'Paused'].includes(statusFilter)) {
      return null;
    }

    return currentItems.find((item) => {
      const status = getMockStatusKey(item);
      return status === 'in_progress' || status === 'paused';
    }) || null;
  }, [currentItems, statusFilter]);

  const filteredItems = useMemo(() => {
    const byStatus = currentItems.filter((item) => {
      if (statusFilter === 'All') return true;
      if (statusFilter === 'Ready') return getMockStatusKey(item) === 'ready';
      if (statusFilter === 'In Progress') return getMockStatusKey(item) === 'in_progress';
      if (statusFilter === 'Paused') return getMockStatusKey(item) === 'paused';
      if (statusFilter === 'Completed') return getMockStatusKey(item) === 'completed';
      return true;
    });

    if (!activeCardItem) {
      return byStatus;
    }

    return byStatus;
  }, [currentItems, statusFilter, activeCardItem]);

  const statusTabs = ['All', 'Ready', 'In Progress', 'Paused', 'Completed'];
  const typeTabs = [
    ['full', 'Full Mock'],
    ['subject', 'Subject'],
    ['topic', 'Topic'],
    ['pyq', 'PYQ'],
  ];
  const laneTabs = mockView === 'subject'
    ? ['All', ...Object.keys(subjectGroups || {})]
    : (mockView === 'topic' ? ['All', ...Object.keys(topicGroups || {})] : []);
  const activeLaneFilter = mockView === 'subject' ? subjectLaneFilter : topicLaneFilter;
  const handleLaneFilterPress = (tab) => {
    if (mockView === 'subject') {
      setSubjectLaneFilter(tab);
      return;
    }

    if (mockView === 'topic') {
      setTopicLaneFilter(tab);
    }
  };

  return (
    <View style={styles.mockListScreen}>
      {activeCardItem ? (
        <MockListActiveCardNative
          item={activeCardItem}
          fallbackView={mockView}
          theme={theme}
          onPrimaryPress={() => onPressItem(activeCardItem)}
          onSecondaryPress={() => onPressItem(activeCardItem)}
        />
      ) : null}

      <ScrollView
        horizontal
        showsHorizontalScrollIndicator={false}
        contentContainerStyle={styles.mockListFilterRow}
      >
        {statusTabs.map((tab) => {
          const active = statusFilter === tab;
          return (
            <Pressable
              key={tab}
              style={({ pressed }) => [
                styles.mockListFilterChip,
                active && styles.mockListFilterChipActive,
                getButtonPressState(pressed),
              ]}
              onPress={() => setStatusFilter(tab)}
            >
              <Text style={[styles.mockListFilterChipText, active && styles.mockListFilterChipTextActive]}>{tab}</Text>
            </Pressable>
          );
        })}
        <View style={styles.mockListFilterDivider} />
        {typeTabs.map(([viewKey, label]) => {
          const active = mockView === viewKey;
          return (
            <Pressable
              key={viewKey}
              style={({ pressed }) => [
                styles.mockListFilterChip,
                active && styles.mockListFilterChipActive,
                getButtonPressState(pressed),
              ]}
              onPress={() => setMockView(viewKey)}
            >
              <Text style={[styles.mockListFilterChipText, active && styles.mockListFilterChipTextActive]}>{label}</Text>
            </Pressable>
          );
        })}
      </ScrollView>

      {laneTabs.length > 0 ? (
        <ScrollView
          horizontal
          showsHorizontalScrollIndicator={false}
          contentContainerStyle={styles.mockListFilterRow}
          style={styles.mockListSecondaryFilterScroller}
        >
          {laneTabs.map((tab) => {
            const active = activeLaneFilter === tab;
            return (
              <Pressable
                key={`${mockView}-${tab}`}
                style={({ pressed }) => [
                  styles.mockListFilterChip,
                  active && styles.mockListFilterChipActive,
                  getButtonPressState(pressed),
                ]}
                onPress={() => handleLaneFilterPress(tab)}
              >
                <Text style={[styles.mockListFilterChipText, active && styles.mockListFilterChipTextActive]}>{tab}</Text>
              </Pressable>
            );
          })}
        </ScrollView>
      ) : null}

      <View style={styles.mockListSectionHeader}>
        <Text style={[styles.mockListSectionTitle, { color: palette.textStrong }]}>Available Tests</Text>
        <Text style={styles.mockListSectionCount}>{`${filteredItems.length} tests`}</Text>
      </View>

      {mockView === 'full' && aiMockCard?.visible ? (
        <LinearGradient
          colors={theme === 'dark' ? ['#3B1D77', '#241046'] : ['#FAF5FF', '#F3E8FF']}
          start={{ x: 0, y: 0 }}
          end={{ x: 1, y: 1 }}
          style={[styles.mockListGeneratorCard, styles.mockListGeneratorCardAi, { borderColor: theme === 'dark' ? 'rgba(196, 181, 253, 0.34)' : '#D8B4FE', shadowColor: '#A855F7' }]}
        >
          <View style={styles.mockListGeneratorTopRow}>
            <View style={styles.mockListGeneratorBadge}>
              <Ionicons name="sparkles-outline" size={12} color="#6D28D9" />
              <Text style={styles.mockListGeneratorBadgeText}>AI Mock</Text>
            </View>
          </View>
          <Text style={[styles.mockListGeneratorTitle, { color: theme === 'dark' ? '#F5F3FF' : '#4C1D95' }]}>{aiMockCard?.title || 'Generate AI Mock'}</Text>
          <Text style={[styles.mockListGeneratorDescription, { color: theme === 'dark' ? '#DDD6FE' : '#6D28D9' }]}>
            {aiMockCard?.description || 'Create a fresh full-length HSSC CET Group D mock from the live subject pool.'}
          </Text>
          {aiMockCard?.disabled_reason ? (
            <Text style={[styles.mockListGeneratorHint, { color: theme === 'dark' ? '#C4B5FD' : '#7C3AED' }]}>{aiMockCard.disabled_reason}</Text>
          ) : null}
          <Pressable
            disabled={!aiMockCard?.locked && !aiMockCard?.can_generate}
            style={({ pressed }) => [
              styles.mockListGeneratorButtonShell,
              (!aiMockCard?.locked && !aiMockCard?.can_generate) && styles.mockListGeneratorButtonDisabled,
              getButtonPressState(pressed),
            ]}
            onPress={() => {
              if (aiMockCard?.locked) {
                onOpenUpgrade?.(aiMockCard?.upgrade_notice);
                return;
              }

              onGenerateAiMock?.();
            }}
          >
            <LinearGradient
              colors={(!aiMockCard?.locked && !aiMockCard?.can_generate) ? ['#E2E8F0', '#CBD5E1'] : ['#7C3AED', '#A855F7']}
              start={{ x: 0, y: 0.5 }}
              end={{ x: 1, y: 0.5 }}
              style={styles.mockListGeneratorButton}
            >
              <Ionicons
                name={aiMockCard?.locked ? 'lock-closed-outline' : 'sparkles-outline'}
                size={15}
                color={(!aiMockCard?.locked && !aiMockCard?.can_generate) ? '#64748B' : '#FFFFFF'}
              />
              <Text
                style={[
                  styles.mockListGeneratorButtonText,
                  (!aiMockCard?.locked && !aiMockCard?.can_generate) && styles.mockListGeneratorButtonTextDisabled,
                ]}
              >
                {aiMockCard?.cta_label || 'Generate AI Mock'}
              </Text>
            </LinearGradient>
          </Pressable>
        </LinearGradient>
      ) : null}

      <View style={styles.mockListItemsWrap}>
        {filteredItems.length ? filteredItems.map((item) => (
          <MockLibraryListItemNative
            key={`${item?.id || item?.title}-${getMockStatusKey(item)}`}
            item={item}
            fallbackView={mockView}
            isExpanded={expandedItemIds.includes(`${item?.id || item?.title || ''}`)}
            onToggleExpand={() => {
              LayoutAnimation.configureNext(LayoutAnimation.Presets.easeInEaseOut);
              setExpandedItemIds((current) => {
                const key = `${item?.id || item?.title || ''}`;
                return current.includes(key) ? current.filter((value) => value !== key) : [...current, key];
              });
            }}
            onPressItem={(target, action = null) => onPressItem(target, action)}
          />
        )) : (
          <View style={[styles.mockListEmptyCard, { backgroundColor: palette.panel, borderColor: palette.borderStrong }]}>
            <Text style={[styles.mockListEmptyTitle, { color: palette.textStrong }]}>No tests match this filter</Text>
            <Text style={[styles.mockListEmptyText, { color: palette.textSoft }]}>Try a different status tab or search term to find live tests.</Text>
          </View>
        )}
      </View>
    </View>
  );
}

const MockListActiveCardNative = React.memo(function MockListActiveCardNative({
  item,
  fallbackView,
  theme,
  onPrimaryPress,
  onSecondaryPress,
}) {
  const progress = getMockActiveItemProgress(item);
  const status = getMockStatusPresentation(item);
  const metaText = getMockRowMeta(item, fallbackView);
  const isAiGenerated = Boolean(item?.is_ai_generated);
  const aiTheme = getAiMockTheme(theme);
  const gradientColors = isAiGenerated
    ? (theme === 'dark'
      ? ['rgba(55, 27, 109, 0.98)', 'rgba(29, 12, 56, 0.98)']
      : ['#FAF5FF', '#F3E8FF'])
    : (theme === 'dark'
      ? ['rgba(30,41,59,0.98)', 'rgba(15,23,42,0.96)']
      : ['#EEF2FF', '#FFFFFF']);
  const illustrationTint = isAiGenerated ? aiTheme.accentStrong : '#2563EB';
  const statusBadgeBackground = isAiGenerated ? aiTheme.badgeBackground : '#DBEAFE';
  const statusTextColor = isAiGenerated ? aiTheme.badgeText : '#2563EB';
  const primaryButtonGradient = isAiGenerated ? aiTheme.buttonGradient : ['#2563EB', '#3B82F6'];

  return (
    <LinearGradient colors={gradientColors} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={styles.mockListActiveCard}>
      <View style={styles.mockListActiveTopRow}>
        <View style={styles.mockListActiveIllustration}>
          <View style={styles.mockListActiveIllustrationSheet}>
            <Ionicons name={isAiGenerated ? 'sparkles-outline' : 'document-text-outline'} size={30} color={illustrationTint} />
          </View>
          <View style={styles.mockListActiveIllustrationClock}>
            <Ionicons name={isAiGenerated ? 'color-wand-outline' : 'time-outline'} size={16} color={illustrationTint} />
          </View>
        </View>
        <View style={styles.mockListActiveContent}>
          <View style={styles.mockListActiveBadgeRow}>
            <View style={[styles.mockListActiveStatusBadge, { backgroundColor: statusBadgeBackground }]}>
              <Text style={[styles.mockListActiveStatusText, { color: statusTextColor }]}>{status.label}</Text>
            </View>
            {isAiGenerated ? (
              <View style={[styles.mockListActiveAiBadge, { backgroundColor: aiTheme.badgeBackground, borderColor: aiTheme.softBorder }]}>
                <Ionicons name="sparkles" size={11} color={aiTheme.badgeText} />
                <Text style={[styles.mockListActiveAiBadgeText, { color: aiTheme.badgeText }]}>AI Generated</Text>
              </View>
            ) : null}
          </View>
          <Text numberOfLines={2} style={styles.mockListActiveTitle}>{item?.title || 'Active Mock'}</Text>
          <Text numberOfLines={1} style={styles.mockListActiveMeta}>{metaText}</Text>
          <Text numberOfLines={1} style={styles.mockListActiveProgressText}>{progress.label}</Text>
          <View style={styles.mockListActiveProgressRow}>
            <View style={styles.mockListActiveProgressTrack}>
              <View style={[styles.mockListActiveProgressFill, { width: `${progress.percent}%` }]} />
            </View>
            <View style={styles.mockListActiveProgressPill}>
              <Text style={styles.mockListActiveProgressValue}>{`${progress.percent}%`}</Text>
            </View>
          </View>
          <View style={styles.mockListActiveButtonsRow}>
            <Pressable style={({ pressed }) => [styles.mockListActivePrimaryButton, getButtonPressState(pressed)]} onPress={onPrimaryPress}>
              <LinearGradient colors={primaryButtonGradient} start={{ x: 0, y: 0.5 }} end={{ x: 1, y: 0.5 }} style={styles.mockListActivePrimaryButtonFill}>
                <Ionicons name="play" size={14} color="#FFFFFF" />
                <Text style={styles.mockListActivePrimaryButtonText}>Resume Test</Text>
              </LinearGradient>
            </Pressable>
            <Pressable style={({ pressed }) => [styles.mockListActiveSecondaryButton, getButtonPressState(pressed)]} onPress={onSecondaryPress}>
              <Text style={styles.mockListActiveSecondaryButtonText}>Open Test</Text>
            </Pressable>
          </View>
        </View>
      </View>
    </LinearGradient>
  );
});

const MockLibraryListItemNative = React.memo(function MockLibraryListItemNative({
  item,
  fallbackView,
  isExpanded,
  onToggleExpand,
  onPressItem,
}) {
  const { palette, theme } = useThemeMode();
  const status = getMockStatusPresentation(item);
  const iconSpec = getMockTypeIconSpec(item, fallbackView);
  const metaText = getMockRowMeta(item, fallbackView);
  const isCompleted = status.key === 'completed';
  const isAiGenerated = Boolean(item?.is_ai_generated);
  const aiTheme = getAiMockTheme(theme);
  const showAttemptCards = Array.isArray(item?.attempt_cards) && item.attempt_cards.length > 0;
  const completedStats = getMockCompletedStats(item);
  const performance = getMockPerformanceBadge(completedStats.percentage);
  const arrowRotate = useRef(new Animated.Value(isExpanded ? 1 : 0)).current;

  useEffect(() => {
    Animated.timing(arrowRotate, {
      toValue: isExpanded ? 1 : 0,
      duration: 220,
      easing: Easing.out(Easing.cubic),
      useNativeDriver: true,
    }).start();
  }, [arrowRotate, isExpanded]);

  const arrowRotation = arrowRotate.interpolate({
    inputRange: [0, 1],
    outputRange: ['0deg', '90deg'],
  });

  return (
    <View style={[styles.mockListItemCard, { backgroundColor: isAiGenerated ? aiTheme.cardBackground : palette.panel, borderColor: isAiGenerated ? aiTheme.cardBorder : palette.borderStrong, shadowColor: isAiGenerated ? aiTheme.cardShadow : palette.textStrong }]}>
      <Pressable
        style={({ pressed }) => [styles.mockListItemTopRow, getCardPressState(pressed)]}
        onPress={() => {
          if (showAttemptCards || isCompleted) {
            onToggleExpand();
            return;
          }

          onPressItem(item, isCompleted ? 'result' : null);
        }}
      >
        <View style={styles.mockListItemLeft}>
          <View style={[styles.mockListItemIconWrap, { backgroundColor: isAiGenerated ? aiTheme.softBackground : iconSpec.bg, borderColor: isAiGenerated ? aiTheme.softBorder : 'transparent', borderWidth: isAiGenerated ? 1 : 0 }]}>
            <Ionicons name={iconSpec.icon} size={20} color={iconSpec.tint} />
          </View>
          <View style={styles.mockListItemCopy}>
            <Text numberOfLines={1} style={[styles.mockListItemTitle, { color: isAiGenerated ? aiTheme.title : palette.textStrong }]}>{item?.title || 'Mock Test'}</Text>
            <Text numberOfLines={1} style={[styles.mockListItemMeta, { color: isAiGenerated ? aiTheme.meta : palette.textSoft }]}>{metaText}</Text>
            {isAiGenerated ? (
              <View style={[styles.mockListItemAiBadge, { backgroundColor: aiTheme.badgeBackground, borderColor: aiTheme.softBorder }]}>
                <Ionicons name="sparkles" size={10} color={aiTheme.badgeText} />
                <Text style={[styles.mockListItemAiBadgeText, { color: aiTheme.badgeText }]}>
                  {Number.isFinite(Number(item?.ai_mock_sequence)) ? `AI Mock ${String(item.ai_mock_sequence).padStart(2, '0')}` : 'AI Generated'}
                </Text>
              </View>
            ) : null}
          </View>
        </View>
        <View style={styles.mockListItemRight}>
          <View style={[styles.mockListItemStatusBadge, { backgroundColor: isAiGenerated ? aiTheme.badgeBackground : status.bg }]}>
            <Text style={[styles.mockListItemStatusText, { color: isAiGenerated ? aiTheme.badgeText : status.text }]}>{status.label}</Text>
          </View>
          {showAttemptCards || isCompleted ? (
            <Pressable
              hitSlop={10}
              style={({ pressed }) => [styles.mockListItemArrowButton, getButtonPressState(pressed)]}
              onPress={(event) => {
                event?.stopPropagation?.();
                onToggleExpand();
              }}
            >
              <Animated.View style={{ transform: [{ rotate: arrowRotation }] }}>
                <Ionicons name="chevron-forward-outline" size={16} color={isAiGenerated ? aiTheme.accentStrong : '#64748B'} />
              </Animated.View>
            </Pressable>
          ) : <Ionicons name="chevron-forward-outline" size={16} color={isAiGenerated ? aiTheme.accentStrong : '#9CA3AF'} />}
        </View>
      </Pressable>

      {showAttemptCards && isExpanded ? (
        <FullMockAttemptCardsNative attempts={item.attempt_cards} onPressItem={onPressItem} />
      ) : isCompleted && isExpanded ? (
        <View style={styles.mockListCompletedStatsCard}>
          <MockCompletedStatColumn icon="trophy-outline" iconColor="#F59E0B" label="Rank" value={completedStats.rank ? `${formatCompactNumber(completedStats.rank)}/${formatCompactNumber(completedStats.totalCandidates || completedStats.rank)}` : '--'} subvalue="Attempt rank" />
          <MockCompletedStatColumn icon="stats-chart-outline" iconColor="#2563EB" label="Score" value={completedStats.totalMarks > 0 ? `${formatCompactNumber(completedStats.score)} / ${formatCompactNumber(completedStats.totalMarks)}` : formatCompactNumber(completedStats.score)} subvalue={`${Math.round(completedStats.percentage)}%`} />
          <View style={styles.mockListCompletedStatColumn}>
            <Text style={styles.mockListCompletedStatLabel}>Performance</Text>
            <View style={[styles.mockListPerformanceBadge, { backgroundColor: performance.bg }]}>
              <Text style={[styles.mockListPerformanceBadgeText, { color: performance.text }]}>{performance.label}</Text>
            </View>
          </View>
        </View>
      ) : null}
    </View>
  );
});

const FullMockAttemptCardsNative = React.memo(function FullMockAttemptCardsNative({
  attempts,
  onPressItem,
}) {
  return (
    <View style={{ paddingHorizontal: 14, paddingBottom: 14, paddingTop: 4, gap: 8 }}>
      {(attempts || []).map((attempt) => (
        <FullMockAttemptCardNative key={`${attempt?.id || attempt?.attempt_number}`} attempt={attempt} onPressItem={onPressItem} />
      ))}
    </View>
  );
});

const FullMockAttemptCardNative = React.memo(function FullMockAttemptCardNative({
  attempt,
  onPressItem,
}) {
  const { palette } = useThemeMode();
  const isResume = attempt?.status === 'resume' || attempt?.action_type === 'resume_mock';
  const progress = getMockActiveItemProgress(attempt);
  const completedStats = getMockCompletedStats(attempt);
  const performance = getMockPerformanceBadge(completedStats.percentage);

  return (
    <Pressable
      style={({ pressed }) => [
        {
          marginTop: 0,
          minHeight: 76,
          borderRadius: 14,
          borderWidth: 1,
          borderColor: palette.borderStrong,
          backgroundColor: palette.panel,
          overflow: 'hidden',
        },
        getCardPressState(pressed),
      ]}
      onPress={() => onPressItem(attempt, isResume ? null : 'result')}
    >
      <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 10, paddingTop: 7 }}>
        <Text style={{ fontSize: 10, lineHeight: 12, fontWeight: '700', color: '#64748B', textTransform: 'uppercase', letterSpacing: 0.8 }}>
          {attempt?.attempt_label || 'Attempt'}
        </Text>
        <View style={[styles.mockListPerformanceBadge, { minHeight: 18, paddingHorizontal: 8, marginTop: 0, backgroundColor: isResume ? '#DBEAFE' : '#DCFCE7' }]}>
          <Text style={[styles.mockListPerformanceBadgeText, { fontSize: 9, color: isResume ? '#2563EB' : '#16A34A' }]}>
            {isResume ? 'Resume' : 'Completed'}
          </Text>
        </View>
      </View>
      <View style={{ marginTop: 4, flexDirection: 'row', alignItems: 'stretch', borderTopWidth: 0, paddingBottom: 4 }}>
        <View style={styles.mockListCompletedStatColumn}>
          <Text style={styles.mockListCompletedStatValue}>
            {isResume
              ? (attempt?.last_question_index ? `Q ${attempt.last_question_index}` : '--')
              : (completedStats.rank ? `${formatCompactNumber(completedStats.rank)}/${formatCompactNumber(completedStats.totalCandidates || completedStats.rank)}` : '--')}
          </Text>
          <Text style={styles.mockListCompletedStatSubvalue}>{isResume ? 'Continue' : 'Rank'}</Text>
        </View>
        <View style={[styles.mockListCompletedStatColumn, { borderLeftWidth: 1, borderLeftColor: '#E5E7EB' }]}>
          <Text style={styles.mockListCompletedStatValue}>
            {isResume
              ? `${progress.percent}%`
              : (completedStats.totalMarks > 0 ? `${formatCompactNumber(completedStats.score)} / ${formatCompactNumber(completedStats.totalMarks)}` : formatCompactNumber(completedStats.score))}
          </Text>
          <Text style={styles.mockListCompletedStatSubvalue}>{isResume ? 'Progress' : 'Score'}</Text>
        </View>
        <View style={[styles.mockListCompletedStatColumn, { borderLeftWidth: 1, borderLeftColor: '#E5E7EB' }]}>
          {isResume ? (
            <View style={[styles.mockListPerformanceBadge, { backgroundColor: 'transparent', paddingHorizontal: 0 }]}>
              <Text style={[styles.mockListPerformanceBadgeText, { color: '#2563EB' }]}>Resume</Text>
            </View>
          ) : (
            <View style={[styles.mockListPerformanceBadge, { backgroundColor: 'transparent', paddingHorizontal: 0 }]}>
              <Text style={[styles.mockListPerformanceBadgeText, { color: performance.text }]}>{performance.label}</Text>
            </View>
          )}
          <Text style={styles.mockListCompletedStatSubvalue}>{isResume ? 'Action' : 'Performance'}</Text>
        </View>
      </View>
    </Pressable>
  );
});

const MockCompletedStatColumn = React.memo(function MockCompletedStatColumn({
  icon,
  iconColor,
  label,
  value,
  subvalue,
}) {
  return (
    <View style={styles.mockListCompletedStatColumn}>
      <View style={styles.mockListCompletedStatHead}>
        <Ionicons name={icon} size={16} color={iconColor} />
        <Text numberOfLines={1} style={styles.mockListCompletedStatLabel}>{label}</Text>
      </View>
      <Text numberOfLines={1} style={styles.mockListCompletedStatValue}>{value}</Text>
      <Text numberOfLines={1} style={styles.mockListCompletedStatSubvalue}>{subvalue}</Text>
    </View>
  );
});

function getMockViewLabel(mockView) {
  if (mockView === 'full') return 'Full Mock';
  if (mockView === 'subject') return 'Subject';
  if (mockView === 'topic') return 'Topic';
  if (mockView === 'pyq') return 'PYQ';
  if (mockView === 'attempts') return 'Attempts';
  if (mockView === 'result') return 'Result Analysis';
  return '';
}

function getSubjectIconName(title = '') {
  const normalized = `${title}`.toLowerCase();

  if (normalized.includes('math')) return 'radio-button-on-outline';
  if (normalized.includes('reason')) return 'bulb-outline';
  if (normalized.includes('history')) return 'ribbon-outline';
  if (normalized.includes('polity')) return 'document-text-outline';
  if (normalized.includes('geography')) return 'location-outline';
  if (normalized.includes('computer')) return 'hardware-chip-outline';
  if (normalized.includes('economics')) return 'wallet-outline';
  if (normalized.includes('haryana')) return 'gift-outline';

  return 'book-outline';
}

function getMentorQuestionCount(payload, meta, fallback = 0) {
  const direct = Number(payload?.question_count || payload?.question_ids?.length || 0);
  if (direct > 0) return direct;

  const matched = `${meta || ''}`.match(/(\d+)/);
  return matched ? Number(matched[1]) : fallback;
}

function getMentorTopicPreview(payload, mode) {
  if (!payload) return [];

  if (mode === 'discovery') {
    return payload?.discovery?.topic_preview || payload?.discovery?.topics?.map((item) => item.topic_name).filter(Boolean) || [];
  }

  if (mode === 'coverage_gap') {
    return payload?.coverage_gap?.topic_preview || payload?.coverage_gap?.topics?.map((item) => item.topic_name).filter(Boolean) || [];
  }

  return [];
}

function orderMentorSubjectCards(cards = []) {
  const order = ['haryana gk', 'general awareness', 'general science', 'mathematics', 'reasoning', 'english', 'hindi'];
  const lookup = new Map((cards || []).map((card) => [`${card?.title || ''}`.toLowerCase(), card]));

  return order.map((title) => lookup.get(title)).filter(Boolean);
}

function buildMentorDisplaySubjectCards(cards = []) {
  const deduped = [];
  const seen = new Set();

  (cards || []).forEach((card) => {
    const title = `${card?.title || ''}`.trim();
    if (!title) {
      return;
    }

    const key = card?.subject_id
      ? `id:${card.subject_id}`
      : `title:${title.toLowerCase()}`;

    if (seen.has(key)) {
      return;
    }

    seen.add(key);
    deduped.push(card);
  });

  const ordered = orderMentorSubjectCards(deduped);
  const used = new Set(ordered.map((card) => card?.subject_id ? `id:${card.subject_id}` : `title:${`${card?.title || ''}`.trim().toLowerCase()}`));
  const remaining = deduped.filter((card) => !used.has(card?.subject_id ? `id:${card.subject_id}` : `title:${`${card?.title || ''}`.trim().toLowerCase()}`));
  return [...ordered, ...remaining];
}

function isRevisionGapLabel(text = '') {
  const normalized = `${text || ''}`.trim().toLowerCase();
  return normalized.includes('coverage gap') || normalized.includes('review gaps') || normalized.includes('revision gaps');
}

function formatRevisionGapLabel(text = '', fallback = 'Revision Gaps') {
  const raw = `${text || ''}`.trim();

  if (!raw) {
    return fallback;
  }

  return raw
    .replace(/coverage gap/gi, 'Revision Gaps')
    .replace(/review gaps/gi, 'Revision Gaps');
}

function formatTopicDisplayText(text = '') {
  return `${text || ''}`
    .replace(/Master Topics/g, 'Topics')
    .replace(/master topics/g, 'topics')
    .replace(/Master Topic/g, 'Topic')
    .replace(/master topic/g, 'topic')
    .replace(/master-topic/g, 'topic');
}

function buildSubjectMentorHeroConfigNative(detail = {}) {
  const improvementMeta = detail?.improvement_payload?.smart_practice || {};
  const subjectName = `${detail?.title || 'Recommended Practice'}`.trim() || 'Recommended Practice';
  const focusTopic = formatTopicDisplayText(`${detail?.hero_payload?.mentor?.master_topic_name || detail?.topic_name || ''}`.trim());
  const readiness = Math.max(0, Math.min(Number(detail?.readiness || 0), 100));
  const heroQuestionCount = getMentorQuestionCount(detail?.hero_payload, detail?.heroMeta, 0);
  const improvementQuestionCount = getMentorQuestionCount(detail?.improvement_payload, detail?.fullMeta || improvementMeta?.display_meta, 0);
  const discoveryQuestionCount = getMentorQuestionCount(detail?.discovery_payload, detail?.discovery_meta, 0);
  const coverageQuestionCount = getMentorQuestionCount(detail?.coverage_payload, detail?.coverage_meta, 0);

  const candidates = [
    detail?.hero_payload ? {
      key: 'weak_focus',
      payload: detail.hero_payload,
      title: subjectName,
      subtitle: focusTopic || 'Weak topic focus',
      tag: 'Weak topic focus',
      questionLabel: heroQuestionCount > 0 ? `${heroQuestionCount} Questions` : formatTopicDisplayText(`${detail?.heroMeta || ''}`.trim()),
      description: `This is the strongest next practice step inside ${subjectName} right now.`,
      cta: 'Start Practice',
    } : null,
    detail?.improvement_payload ? {
      key: 'improvement_mix',
      payload: detail.improvement_payload,
      title: subjectName,
      subtitle: improvementMeta?.variant ? 'Smart Practice Set' : 'Improvement mix',
      tag: 'Improvement mix',
      questionLabel: improvementQuestionCount > 0 ? `${improvementQuestionCount} Questions` : formatTopicDisplayText(`${detail?.fullMeta || improvementMeta?.display_meta || ''}`.trim()),
      description: formatTopicDisplayText(`${improvementMeta?.description || detail?.fullMeta || 'Focused practice on what matters most right now.'}`.trim()),
      cta: `${improvementMeta?.cta || 'Start Practice'}`.trim() || 'Start Practice',
    } : null,
    detail?.discovery_payload ? {
      key: 'new_coverage',
      payload: detail.discovery_payload,
      title: subjectName,
      subtitle: formatTopicDisplayText(`${detail?.discovery_label || 'New coverage'}`.trim()),
      tag: 'New coverage',
      questionLabel: discoveryQuestionCount > 0 ? `${discoveryQuestionCount} Questions` : formatTopicDisplayText(`${detail?.discovery_meta || ''}`.trim()),
      description: formatTopicDisplayText(`${detail?.discoverySystem || 'Start with the topics you have not covered enough yet.'}`.trim()),
      cta: 'Start New Topics',
    } : null,
    detail?.coverage_payload ? {
      key: 'coverage_gap',
      payload: detail.coverage_payload,
      title: subjectName,
      subtitle: formatRevisionGapLabel(detail?.coverage_label, 'Revision Gaps'),
      tag: 'Revision Gaps',
      questionLabel: coverageQuestionCount > 0 ? `${coverageQuestionCount} Questions` : formatTopicDisplayText(`${detail?.coverage_meta || ''}`.trim()),
      description: formatTopicDisplayText(`${detail?.coverageSystem || 'Review the topics where your coverage is still incomplete.'}`.trim()),
      cta: 'Revision Gaps',
    } : null,
  ].filter(Boolean);

  const selected = candidates[0] || {
    key: 'subject_recovery',
    payload: null,
    title: subjectName,
    subtitle: focusTopic || 'Focused practice',
    tag: 'Next best step',
    questionLabel: '',
    description: `Keep building ${subjectName} with the next guided practice set.`,
    cta: 'Start Practice',
  };

  return {
    eyebrow: 'AI Recommended',
    title: selected.title,
    subtitle: selected.subtitle,
    tag: selected.tag,
    questionLabel: formatTopicDisplayText(`${selected.questionLabel || ''}`.trim()),
    description: formatTopicDisplayText(selected.description),
    progressValue: readiness,
    progressDisplay: `${readiness}%`,
    progressCaption: [detail?.trendLabel, detail?.studyTime].filter(Boolean).join(' • ') || 'Keep improving in this subject',
    trendLabel: `${detail?.trendLabel || 'Building'}`.trim() || 'Building',
    studyTime: `${detail?.studyTime || '0 hrs'}`.trim() || '0 hrs',
    cta: selected.cta,
    payload: selected.payload,
  };
}

function buildSubjectMentorHeroCardsNative(detail = {}) {
  const resolvedSubjectName = `${detail?.title || 'Recommended Practice'}`.trim() || 'Recommended Practice';
  const rawCards = Array.isArray(detail?.hero_cards) && detail.hero_cards.length
    ? detail.hero_cards
    : [{
      id: 'subject-hero-fallback',
      eyebrow: 'AI Recommended',
      subject: resolvedSubjectName,
      subject_name: resolvedSubjectName,
      topic: formatTopicDisplayText(`${detail?.topic_name || 'Focused practice'}`.trim()),
      topic_name: formatTopicDisplayText(`${detail?.topic_name || 'Focused practice'}`.trim()),
      tag: 'Next Best Step',
      meta: formatTopicDisplayText(`${detail?.heroMeta || 'Not enough data yet'}`.trim()),
      progress: detail?.hero_progress ?? detail?.readiness ?? 0,
      progress_display: `${detail?.hero_progress_display || `${Math.max(0, Math.min(100, Number(detail?.hero_progress ?? detail?.readiness ?? 0)))}%`}`.trim(),
      progress_caption: `${detail?.hero_progress_caption || 'Not enough data'}`.trim(),
      reason: 'Take a guided practice burst to build your first mentor signal.',
      payload: detail?.hero_payload || null,
    }];

  return rawCards.map((card, index) => {
    const cardTopic = formatTopicDisplayText(`${card?.payload?.mentor?.master_topic_name || card?.topic || card?.topic_name || detail?.topic_name || 'Focused practice'}`.trim());
    const cardSubject = `${card?.subject || card?.subject_name || card?.title || resolvedSubjectName}`.trim() || resolvedSubjectName;
    const cardQuestionCount = getMentorQuestionCount(card?.payload, card?.meta, 0);
    const cardProgress = Math.max(0, Math.min(100, Number(card?.progress ?? detail?.hero_progress ?? detail?.readiness ?? 0)));

    return {
      id: card?.id || `subject-hero-${index}`,
      eyebrow: `${card?.eyebrow || (index === 0 ? 'AI Recommended' : 'Next Weak Area')}`.trim(),
      title: cardSubject,
      subtitle: cardTopic,
      tag: formatTopicDisplayText(`${card?.payload?.mentor?.master_topic_name || cardTopic || card?.tag || 'Next Weak Area'}`.trim()),
      questionLabel: cardQuestionCount > 0 ? `${cardQuestionCount} Questions` : '',
      description: formatTopicDisplayText(`${card?.reason || 'Target your weak area with guided practice.'}`.trim()),
      progressValue: cardProgress,
      progressDisplay: `${card?.progress_display || `${cardProgress}%`}`.trim(),
      progressCaption: formatTopicDisplayText(`${card?.progress_caption || 'Start your recovery'}`.trim()),
      progressState: `${card?.progress_state || card?.state || 'identified'}`.trim(),
      cta: `${card?.progress_state || card?.state || ''}`.trim() === 'in_progress_session' ? 'Resume Practice' : 'Start Practice',
      payload: card?.payload || null,
    };
  });

  const primary = buildSubjectMentorHeroConfigNative(detail);
  const improvementMeta = detail?.improvement_payload?.smart_practice || {};
  const subjectName = `${detail?.title || 'Recommended Practice'}`.trim() || 'Recommended Practice';
  const discoveryQuestionCount = getMentorQuestionCount(detail?.discovery_payload, detail?.discovery_meta, 0);
  const coverageQuestionCount = getMentorQuestionCount(detail?.coverage_payload, detail?.coverage_meta, 0);
  const improvementQuestionCount = getMentorQuestionCount(detail?.improvement_payload, detail?.fullMeta || improvementMeta?.display_meta, 0);

  const cards = [
    {
      id: 'weak_focus',
      eyebrow: 'AI Recommended',
      ...primary,
    },
    detail?.improvement_payload ? {
      id: 'improvement_mix',
      eyebrow: 'Recovery Mix',
      title: subjectName,
      subtitle: improvementMeta?.variant ? 'Smart Practice Set' : 'Improvement mix',
      tag: 'Improvement mix',
      questionLabel: improvementQuestionCount > 0 ? `${improvementQuestionCount} Questions` : `${detail?.fullMeta || improvementMeta?.display_meta || ''}`.trim(),
      description: `${improvementMeta?.description || detail?.fullMeta || 'Focused practice on what matters most right now.'}`.trim(),
      progressValue: primary.progressValue,
      progressDisplay: primary.progressDisplay,
      progressCaption: primary.progressCaption,
      trendLabel: `${detail?.trendLabel || 'Building'}`.trim() || 'Building',
      studyTime: `${detail?.studyTime || '0 hrs'}`.trim() || '0 hrs',
      cta: `${improvementMeta?.cta || 'Start Practice'}`.trim() || 'Start Practice',
      payload: detail.improvement_payload,
    } : null,
    detail?.discovery_payload ? {
      id: 'new_coverage',
      eyebrow: 'Coverage Boost',
      title: subjectName,
      subtitle: `${detail?.discovery_label || 'New coverage'}`.trim(),
      tag: 'New coverage',
      questionLabel: discoveryQuestionCount > 0 ? `${discoveryQuestionCount} Questions` : `${detail?.discovery_meta || ''}`.trim(),
      description: `${detail?.discoverySystem || 'Start with the topics you have not covered enough yet.'}`.trim(),
      progressValue: primary.progressValue,
      progressDisplay: primary.progressDisplay,
      progressCaption: primary.progressCaption,
      trendLabel: `${detail?.trendLabel || 'Building'}`.trim() || 'Building',
      studyTime: `${detail?.studyTime || '0 hrs'}`.trim() || '0 hrs',
      cta: 'Start New Topics',
      payload: detail.discovery_payload,
    } : null,
    detail?.coverage_payload ? {
      id: 'coverage_gap',
      eyebrow: 'Gap Review',
      title: subjectName,
      subtitle: formatRevisionGapLabel(detail?.coverage_label, 'Revision Gaps'),
      tag: 'Revision Gaps',
      questionLabel: coverageQuestionCount > 0 ? `${coverageQuestionCount} Questions` : `${detail?.coverage_meta || ''}`.trim(),
      description: `${detail?.coverageSystem || 'Review the topics where your coverage is still incomplete.'}`.trim(),
      progressValue: primary.progressValue,
      progressDisplay: primary.progressDisplay,
      progressCaption: primary.progressCaption,
      trendLabel: `${detail?.trendLabel || 'Building'}`.trim() || 'Building',
      studyTime: `${detail?.studyTime || '0 hrs'}`.trim() || '0 hrs',
      cta: 'Revision Gaps',
      payload: detail.coverage_payload,
    } : null,
  ].filter(Boolean);

  return cards.length ? cards : [{ id: 'fallback', eyebrow: 'AI Recommended', ...primary }];
}

function findResumeHeroCardIndexNative(cards = []) {
  return (cards || []).findIndex((card) => `${card?.progressState || card?.progress_state || card?.state || ''}` === 'in_progress_session');
}

function getMentorSubjectVisual(title = '') {
  const normalized = `${title}`.toLowerCase();

  if (normalized.includes('haryana')) {
    return {
      iconName: 'map-outline',
      iconBg: '#E7F8EE',
      iconColor: '#0D9F45',
      buttonBorder: '#44B86F',
      buttonText: '#15954A',
    };
  }
  if (normalized.includes('awareness')) {
    return {
      iconName: 'globe-outline',
      iconBg: '#E9F1FF',
      iconColor: '#1368FF',
      buttonBorder: '#5B8FFF',
      buttonText: '#245CFF',
    };
  }
  if (normalized.includes('math')) {
    return {
      iconName: 'calculator-outline',
      iconBg: '#F1EAFF',
      iconColor: '#7A43FF',
      buttonBorder: '#9C7DFF',
      buttonText: '#6D3CFF',
    };
  }
  if (normalized.includes('reason')) {
    return {
      iconName: 'bulb-outline',
      iconBg: '#FFF0DB',
      iconColor: '#FF9800',
      buttonBorder: '#FFB24C',
      buttonText: '#EF8800',
    };
  }
  if (normalized.includes('english')) {
    return {
      iconName: 'book-outline',
      iconBg: '#E9F1FF',
      iconColor: '#1368FF',
      buttonBorder: '#5B8FFF',
      buttonText: '#245CFF',
    };
  }
  if (normalized.includes('hindi')) {
    return {
      iconName: 'text-outline',
      iconBg: '#FFE8E8',
      iconColor: '#E53935',
      buttonBorder: '#FF9A9A',
      buttonText: '#DD3535',
    };
  }

  return {
    iconName: 'book-outline',
    iconBg: '#E9F1FF',
    iconColor: '#1368FF',
    buttonBorder: '#5B8FFF',
    buttonText: '#245CFF',
  };
}

function MentorScreenNative({
  branding = null,
  busy,
  headerLeftContent = null,
  headerCenterContent = null,
  headerRightContent = null,
  heroCards = null,
  heroTitle,
  heroTopic,
  heroTag,
  heroQuestionCount,
  heroFocusText,
  heroProgress,
  heroProgressDisplay,
  heroProgressCaption,
  heroPayload,
  smartCoverageCount,
  smartWeakCount,
  smartQuestionCount,
  smartDisplayMeta,
  smartDescription,
  smartCta,
  smartPayload,
  discoveryTopics,
  discoveryQuestionCount,
  discoveryUnlockedCount,
  discoveryPayload,
  coverageTopics,
  coverageQuestionCount,
  showCoverageGapSuccess,
  coveragePayload,
  subjectCards,
  onStart,
  onOpenSubject,
}) {
  const { width: screenWidth } = useWindowDimensions();
  const { theme, palette } = useThemeMode();
  const [mentorHeroIndex, setMentorHeroIndex] = useState(0);
  const [mentorHeroPaused, setMentorHeroPaused] = useState(false);
  const mentorHeroRef = useRef(null);
  const isSmallPhone = screenWidth < 360;
  const isTablet = screenWidth >= 768;
  const contentPadding = isTablet ? 24 : (isSmallPhone ? 12 : 16);
  const MENTOR_HERO_H = 210;
  const SMART_CARD_H = 138;
  const COVERAGE_ROW_H = 122;
  const SUBJECT_HEADER_H = 24;
  const SUBJECT_CARD_H = 89.5;
  const SUBJECT_GRID_GAP = 4;
  const subjectGridWidth = screenWidth - (contentPadding * 2);
  const SUBJECT_CARD_W = Math.floor((subjectGridWidth - (SUBJECT_GRID_GAP * 2)) / 3);
  const isDark = theme === 'dark';
  const mentorCardSurface = isDark ? 'rgba(15,23,42,0.94)' : '#FFFFFF';
  const mentorCardBorder = isDark ? 'rgba(148,163,184,0.18)' : '#E2E8F0';
  const mentorMutedText = isDark ? '#CBD5E1' : '#64748B';
  const mentorSoftText = isDark ? '#94A3B8' : '#64748B';
  const mentorBookBg = isDark ? 'rgba(124,58,237,0.22)' : '#EDE9FE';
  const mentorWeakBg = isDark ? 'rgba(190,24,93,0.18)' : '#FCE7F3';
  const mentorProgressTrack = isDark ? 'rgba(148,163,184,0.22)' : '#E2E8F0';
  const mentorSmartSurface = isDark ? 'rgba(17,24,39,0.96)' : '#F8FBFF';
  const mentorMetricSurface = isDark ? 'rgba(30,41,59,0.94)' : '#FFFFFF';
  const mentorMetricBorder = isDark ? 'rgba(148,163,184,0.16)' : '#E2E8F0';
  const mentorMetricIconBg = isDark ? 'rgba(59,130,246,0.14)' : '#EFF6FF';
  const mentorBoostBg = isDark ? '#2563EB' : '#3B82F6';
  const mentorRecommendationPalette = {
    surface: mentorCardSurface,
    border: mentorCardBorder,
    textStrong: palette.textStrong,
    textMuted: mentorMutedText,
  };
  const allSubjectCards = subjectCards || [];
  const mentorHeroCards = Array.isArray(heroCards) && heroCards.length
    ? heroCards
    : [{
        id: 'mentor-hero-primary',
        eyebrow: 'AI Recommended',
        subject: heroTitle || 'Recommended Practice',
        topic: heroTopic || 'Focus Area',
        tag: heroTag || 'Next Weak Area',
        meta: heroQuestionCount > 0 ? `${heroQuestionCount} Questions` : '',
        progress: heroProgress,
        progress_display: heroProgressDisplay,
        progress_caption: heroProgressCaption,
        reason: heroFocusText || 'Weakest topic focus',
        payload: heroPayload,
      }];
  const mentorResumeHeroIndex = findResumeHeroCardIndexNative(mentorHeroCards);
  const mentorHeroWidth = screenWidth - (contentPadding * 2);
  const mentorHeroSnapInterval = mentorHeroWidth + 8;

  useEffect(() => {
    setMentorHeroIndex(mentorResumeHeroIndex >= 0 ? mentorResumeHeroIndex : 0);
    setMentorHeroPaused(false);
  }, [mentorHeroCards.length, mentorResumeHeroIndex]);

  useEffect(() => {
    if (mentorHeroCards.length <= 1 || mentorHeroPaused || mentorResumeHeroIndex >= 0) {
      return undefined;
    }

    const timer = setInterval(() => {
      setMentorHeroIndex((current) => ((current + 1) % mentorHeroCards.length));
    }, 3400);

    return () => clearInterval(timer);
  }, [mentorHeroCards.length, mentorHeroPaused, mentorResumeHeroIndex]);

  useEffect(() => {
    mentorHeroRef.current?.scrollTo({ x: mentorHeroIndex * mentorHeroSnapInterval, animated: true });
  }, [mentorHeroIndex, mentorHeroSnapInterval]);

  return (
    <View style={styles.mentorCompactScreen}>
      <AppPageBannerNative
        title="Mentor"
        subtitle=""
        branding={branding}
        tone="mentor"
        centeredTitle
        leftContent={headerLeftContent}
        centerContent={headerCenterContent}
        rightContent={headerRightContent}
        heightOverride={46}
        titleFontSize={20}
        titleFontWeight="800"
        sideWidth={148}
        innerPaddingVertical={4}
        innerPaddingHorizontal={16}
        centerVerticalInset={4}
        marginBottomOverride={0}
        bleed
        bleedInset={contentPadding}
      />

      <View style={styles.mentorCompactContent}>
        <View style={styles.mentorCompactHeroShell}>
          <ScrollView
            ref={mentorHeroRef}
            horizontal
            pagingEnabled
            showsHorizontalScrollIndicator={false}
            snapToInterval={mentorHeroSnapInterval}
            decelerationRate="fast"
            onTouchStart={() => setMentorHeroPaused(true)}
            onTouchEnd={() => setMentorHeroPaused(false)}
            onMomentumScrollEnd={(event) => {
              const nextIndex = Math.round(event.nativeEvent.contentOffset.x / mentorHeroSnapInterval);
              setMentorHeroIndex(nextIndex);
              setMentorHeroPaused(false);
            }}
            contentContainerStyle={styles.mentorCompactHeroTrack}
          >
            {mentorHeroCards.map((card) => {
              const cardTopic = card?.payload?.mentor?.master_topic_name || card?.topic || card?.subtopic || card?.name || '';
              const cardSubject = card?.subject || card?.title || heroTitle || 'Recommended Practice';
              const cardTag = card?.payload?.mentor?.master_topic_name || cardTopic || card?.tag || 'Next Weak Area';
              const cardQuestionCount = getMentorQuestionCount(card?.payload, card?.meta, heroQuestionCount || 0);
              const cardQuestionLabel = cardQuestionCount > 0 ? `${cardQuestionCount} Questions` : '-- Questions';
              const cardFocusText = formatTopicDisplayText(card?.reason || heroFocusText || 'Target your weak area with guided practice.');
              const cardProgressValue = card?.progress === null || card?.progress === undefined || card?.progress === ''
                ? 0
                : Math.max(0, Math.min(100, Number(card.progress)));
              const cardProgressDisplay = card?.progress_display || `${Math.round(cardProgressValue)}%`;
              const cardPayload = card?.payload || null;
              const cardCta = `${card?.progress_state || card?.state || ''}` === 'in_progress_session' ? 'Resume Practice' : 'Start Practice';

              return (
                <View key={card?.id || `${cardSubject}-${cardTopic}`} style={{ width: mentorHeroWidth }}>
                  <View style={[styles.mentorCompactHeroCard, { height: MENTOR_HERO_H, backgroundColor: mentorCardSurface, borderColor: '#BBF7D0', shadowColor: palette.textStrong }]}>
                    <View style={styles.mentorCompactHeroBody}>
                      <View style={styles.mentorCompactHeroBadgeRow}>
                        <View style={styles.mentorCompactHeroBadge}>
                          <Ionicons name="sparkles" size={11} color="#FFFFFF" />
                          <Text numberOfLines={1} style={styles.mentorCompactHeroBadgeText}>{card?.eyebrow || 'AI Recommended'}</Text>
                        </View>
                      </View>

                      <View style={styles.mentorCompactHeroTopRow}>
                        <View style={styles.mentorCompactHeroLeft}>
                          <View style={[styles.mentorCompactHeroIconBox, { backgroundColor: mentorBookBg }]}>
                            <Ionicons name="book-outline" size={18} color="#7C3AED" />
                          </View>
                          <View style={styles.mentorCompactHeroCopy}>
                            <Text numberOfLines={1} style={[styles.mentorCompactHeroTitle, { color: palette.textStrong }]}>{cardSubject}</Text>
                            {cardTopic && cardTopic !== cardSubject ? (
                              <Text numberOfLines={1} style={[styles.mentorCompactHeroSubtitle, { color: mentorMutedText }]}>{cardTopic}</Text>
                            ) : null}
                            <View style={styles.mentorCompactHeroChipRow}>
                              <View style={[styles.mentorCompactHeroChip, styles.mentorCompactHeroWeakChip, { backgroundColor: mentorWeakBg }]}>
                                <Text numberOfLines={1} style={styles.mentorCompactHeroWeakChipText}>{cardTag}</Text>
                              </View>
                              <View style={[styles.mentorCompactHeroChip, styles.mentorCompactHeroCountChip, { backgroundColor: palette.panelSoft, borderColor: mentorCardBorder }]}>
                                <Text numberOfLines={1} style={[styles.mentorCompactHeroChipText, { color: mentorMutedText }]}>{cardQuestionLabel}</Text>
                              </View>
                            </View>
                          </View>
                        </View>
                      </View>

                      <Text numberOfLines={2} style={[styles.mentorCompactHeroDescription, { color: mentorMutedText }]}>{cardFocusText}</Text>
                    </View>

                    <View style={styles.mentorCompactHeroFooter}>
                      <View style={styles.mentorCompactHeroProgressRow}>
                        <Text numberOfLines={1} style={[styles.mentorCompactHeroProgressLabel, { color: mentorMutedText }]}>Current Progress</Text>
                        <View style={[styles.mentorCompactHeroProgressTrack, { backgroundColor: mentorProgressTrack }]}>
                          <View style={[styles.mentorCompactHeroProgressFill, { width: `${cardProgressValue}%` }]} />
                        </View>
                        <Text numberOfLines={1} style={styles.mentorCompactHeroProgressValue}>{cardProgressDisplay}</Text>
                      </View>
                      <Pressable
                        disabled={busy || !cardPayload}
                        style={({ pressed }) => [styles.mentorCompactHeroButton, (busy || !cardPayload) && styles.mentorLiveDisabledButton, getButtonPressState(pressed)]}
                        onPress={() => onStart(cardPayload)}
                      >
                        <Text numberOfLines={1} style={styles.mentorCompactHeroButtonText}>{cardCta}</Text>
                      </Pressable>
                    </View>
                  </View>
                </View>
              );
            })}
          </ScrollView>

          {mentorHeroCards.length > 1 ? (
            <View style={styles.mentorCompactHeroDots}>
              {mentorHeroCards.map((card, index) => (
                <Pressable
                  key={card?.id || `mentor-hero-dot-${index}`}
                  style={[
                    styles.mentorCompactHeroDot,
                    { backgroundColor: palette.borderStrong },
                    index === mentorHeroIndex && styles.mentorCompactHeroDotActive,
                  ]}
                  onPress={() => setMentorHeroIndex(index)}
                />
              ))}
            </View>
          ) : null}
        </View>

        <View style={[styles.mentorCompactSmartCard, { minHeight: SMART_CARD_H, backgroundColor: mentorSmartSurface, borderColor: mentorCardBorder, shadowColor: palette.textStrong }]}>
          <View style={styles.mentorCompactSmartHeader}>
            <Text numberOfLines={1} style={[styles.mentorCompactSmartTitle, { color: palette.textStrong }]}>Smart Practice Set</Text>
            <View style={[styles.mentorCompactSmartChip, { backgroundColor: palette.panelSoft, borderColor: mentorCardBorder }]}>
              <Text numberOfLines={1} style={[styles.mentorCompactSmartChipText, { color: mentorMutedText }]}>{smartDisplayMeta}</Text>
            </View>
          </View>
          <Text numberOfLines={2} style={[styles.mentorCompactSmartSubtitle, { color: mentorMutedText }]}>{smartDescription}</Text>

          <View style={styles.mentorCompactMetricsRow}>
            <MentorMetricCardNative icon="clipboard-outline" label="Coverage Topics" value={smartCoverageCount || 0} subtext="covered" compact palette={{ surface: mentorMetricSurface, border: mentorMetricBorder, iconBg: mentorMetricIconBg, textStrong: palette.textStrong, textSoft: mentorMutedText }} />
            <MentorMetricCardNative icon="locate-outline" label="Weak Topics" value={smartWeakCount || 0} subtext="focus" compact palette={{ surface: mentorMetricSurface, border: mentorMetricBorder, iconBg: mentorMetricIconBg, textStrong: palette.textStrong, textSoft: mentorMutedText }} />
            <MentorMetricCardNative icon="help-circle-outline" label="Total Questions" value={smartQuestionCount || 0} subtext="ready" compact palette={{ surface: mentorMetricSurface, border: mentorMetricBorder, iconBg: mentorMetricIconBg, textStrong: palette.textStrong, textSoft: mentorMutedText }} />
            <Pressable
              disabled={busy || !smartPayload}
              style={({ pressed }) => [styles.mentorCompactBoostCard, { backgroundColor: mentorBoostBg }, (busy || !smartPayload) && styles.mentorLiveDisabledButton, getButtonPressState(pressed)]}
              onPress={() => onStart(smartPayload)}
            >
              <Text numberOfLines={2} style={styles.mentorCompactBoostText}>{smartCta}</Text>
            </Pressable>
          </View>
        </View>

        <View style={[styles.mentorCompactCoverageRow, { height: COVERAGE_ROW_H }]}>
          <MentorRecommendationCardNative
            tone="green"
            eyebrow="Suggested by AI"
            title="New Coverage"
            topics={discoveryTopics}
            questionCount={discoveryQuestionCount}
            secondaryCount={discoveryUnlockedCount}
            secondaryLabel="Topics"
            cta="Start New Topics"
            onPress={() => onStart(discoveryPayload)}
            disabled={busy || !discoveryPayload}
            palette={mentorRecommendationPalette}
            emptyTitle={!discoveryTopics.length ? 'No new topics yet' : null}
            emptyText={!discoveryTopics.length ? 'You are already covering fresh topics well.' : null}
          />
          <MentorRecommendationCardNative
            tone="orange"
            eyebrow="Suggested by AI"
            title="Revision Gaps"
            topics={coverageTopics}
            questionCount={coverageQuestionCount}
            secondaryCount={coverageTopics.length}
            secondaryLabel="Gaps"
            cta={showCoverageGapSuccess ? 'All Clear' : 'Revision Gaps'}
            onPress={() => onStart(coveragePayload)}
            disabled={busy || !coveragePayload || showCoverageGapSuccess}
            emptyTitle={showCoverageGapSuccess ? 'No gaps found 🎉' : null}
            emptyText={showCoverageGapSuccess ? "You're fully covered right now." : null}
            palette={mentorRecommendationPalette}
          />
        </View>

        {!!allSubjectCards.length && (
          <View style={styles.mentorCompactSubjectSection}>
            <View style={[styles.mentorCompactSubjectHeader, { height: SUBJECT_HEADER_H }]}>
              <Text numberOfLines={1} style={[styles.mentorCompactSubjectHeaderTitle, { color: palette.textStrong }]}>Improve by Subject</Text>
            </View>
            <View style={[styles.mentorCompactSubjectGrid, { gap: SUBJECT_GRID_GAP }]}>
              {allSubjectCards.map((card) => (
                <MentorSubjectCardNative
                  key={card.subject_id || card.title}
                  card={card}
                  cardWidth={SUBJECT_CARD_W}
                  cardHeight={SUBJECT_CARD_H}
                  onPress={() => onOpenSubject(card)}
                  palette={{ surface: mentorCardSurface, border: mentorCardBorder, textStrong: palette.textStrong, textSoft: palette.textSoft }}
                />
              ))}
            </View>
          </View>
        )}
      </View>
    </View>
  );
}

function capitalize(value) {
  return `${value}`.charAt(0).toUpperCase() + `${value}`.slice(1);
}

function labelize(value) {
  return `${value || ''}`.replace(/_/g, ' ').replace(/\b\w/g, (char) => char.toUpperCase());
}

function getHomeBannerToneStyles(theme, tone = 'blue') {
  if (theme !== 'dark') {
    return {
      card: null,
      cta: null,
      ctaText: null,
      orbLarge: null,
      orbSmall: null,
    };
  }

  const tones = {
    blue: {
      card: { backgroundColor: 'rgba(30,41,59,0.96)', borderColor: 'rgba(96,165,250,0.22)' },
      cta: { backgroundColor: 'rgba(59,130,246,0.18)' },
      ctaText: { color: '#BFDBFE' },
      orbLarge: { backgroundColor: 'rgba(59,130,246,0.14)' },
      orbSmall: { backgroundColor: 'rgba(147,197,253,0.12)' },
    },
    orange: {
      card: { backgroundColor: 'rgba(49,26,139,0.9)', borderColor: 'rgba(196,181,253,0.22)' },
      cta: { backgroundColor: 'rgba(168,85,247,0.18)' },
      ctaText: { color: '#E9D5FF' },
      orbLarge: { backgroundColor: 'rgba(168,85,247,0.14)' },
      orbSmall: { backgroundColor: 'rgba(196,181,253,0.12)' },
    },
    violet: {
      card: { backgroundColor: 'rgba(36,19,68,0.96)', borderColor: 'rgba(167,139,250,0.22)' },
      cta: { backgroundColor: 'rgba(124,58,237,0.2)' },
      ctaText: { color: '#DDD6FE' },
      orbLarge: { backgroundColor: 'rgba(139,92,246,0.16)' },
      orbSmall: { backgroundColor: 'rgba(196,181,253,0.12)' },
    },
    green: {
      card: { backgroundColor: 'rgba(12,30,32,0.96)', borderColor: 'rgba(45,212,191,0.2)' },
      cta: { backgroundColor: 'rgba(20,184,166,0.18)' },
      ctaText: { color: '#99F6E4' },
      orbLarge: { backgroundColor: 'rgba(20,184,166,0.14)' },
      orbSmall: { backgroundColor: 'rgba(153,246,228,0.12)' },
    },
  };

  return tones[tone] || tones.blue;
}

function MentorRobotBadgeNative() {
  return (
    <View style={styles.mentorRevampRobotGlyph}>
      <View style={styles.mentorRevampRobotAntennaStem} />
      <View style={styles.mentorRevampRobotAntennaDot} />
      <View style={styles.mentorRevampRobotHead}>
        <View style={styles.mentorRevampRobotEarLeft} />
        <View style={styles.mentorRevampRobotEarRight} />
        <View style={styles.mentorRevampRobotEyeRow}>
          <View style={styles.mentorRevampRobotEye} />
          <View style={styles.mentorRevampRobotEye} />
        </View>
        <View style={styles.mentorRevampRobotSmile} />
      </View>
    </View>
  );
}

function MentorGoalBadgeNative() {
  return (
    <View style={styles.mentorRevampGoalGlyph}>
      <View style={styles.mentorRevampGoalOuter} />
      <View style={styles.mentorRevampGoalInner} />
      <View style={styles.mentorRevampGoalCenter} />
      <View style={styles.mentorRevampGoalArrowShaft} />
      <View style={styles.mentorRevampGoalArrowHead} />
    </View>
  );
}

function AppPageBannerNative({
  title,
  subtitle,
  icon = 'sparkles-outline',
  rightContent = null,
  leftContent = null,
  centerContent = null,
  centeredTitle = false,
  hideTitle = false,
  tone = 'soft',
  bleed = false,
  bleedInset = 0,
  subtitleLines = 2,
  branding = null,
  heightOverride = null,
  titleFontSize = null,
  titleFontWeight = null,
  sideWidth = null,
  innerPaddingVertical = null,
  innerPaddingHorizontal = null,
  centerVerticalInset = null,
  marginBottomOverride = null,
}) {
  const gradientId = 'appPageBannerGradientMentor';
  const toneColors = getBannerToneColors(tone);
  const titleColor = '#FFFFFF';
  const subtitleColor = 'rgba(255,255,255,0.9)';
  const iconWrapStyle = styles.appPageBannerIconWrapBold;
  const iconColor = '#FFFFFF';
  const resolvedBranding = branding || defaultPlatformBranding;
  const logoUri = resolvedBranding?.app_logo_url || resolvedBranding?.website_logo_url || null;
  const brandInitial = resolvedBranding?.brand_initial || 'V';
  const isHomeBanner = centeredTitle && title === 'Home';
  const resolvedHeight = heightOverride || (isHomeBanner ? 96 : null);
  const resolvedSideWidth = sideWidth || (isHomeBanner ? 108 : null);
  const resolvedVerticalPadding = innerPaddingVertical ?? (isHomeBanner ? 18 : null);
  const resolvedCenterInset = centerVerticalInset ?? (isHomeBanner ? 18 : null);

  return (
    <View style={[
      styles.appPageBanner,
      isHomeBanner && styles.appPageBannerHome,
      resolvedHeight ? { minHeight: resolvedHeight, height: resolvedHeight } : null,
      typeof marginBottomOverride === 'number' ? { marginBottom: marginBottomOverride } : null,
      bleed && { marginHorizontal: -bleedInset },
    ]}>
      <Svg style={styles.appPageBannerGradient} width="100%" height="100%" viewBox="0 0 100 100" preserveAspectRatio="none">
        <Defs>
          <SvgLinearGradient id={gradientId} x1="0%" y1="0%" x2="100%" y2="100%">
            <Stop offset="0%" stopColor={toneColors.start} />
            <Stop offset="100%" stopColor={toneColors.end} />
          </SvgLinearGradient>
        </Defs>
        <Rect x="0" y="0" width="100" height="100" fill={`url(#${gradientId})`} />
      </Svg>
      <View style={[
        styles.appPageBannerInner,
        isHomeBanner && styles.appPageBannerInnerHome,
        resolvedHeight ? { minHeight: resolvedHeight, height: resolvedHeight } : null,
        innerPaddingHorizontal !== null ? { paddingHorizontal: innerPaddingHorizontal } : null,
        resolvedVerticalPadding !== null ? { paddingTop: resolvedVerticalPadding, paddingBottom: resolvedVerticalPadding } : null,
      ]}>
        {centeredTitle ? (
          <>
            <View style={[styles.appPageBannerSide, isHomeBanner && styles.appPageBannerSideHome, resolvedSideWidth ? { minWidth: resolvedSideWidth } : null]}>{leftContent || (
              <View style={styles.appPageBannerBrandRow}>
                <View style={styles.appPageBannerBrandMark}>
                  {logoUri ? (
                    <Image source={{ uri: logoUri }} style={styles.appPageBannerBrandImage} />
                  ) : (
                    <Text style={styles.appPageBannerBrandInitial}>{brandInitial}</Text>
                  )}
                </View>
              </View>
            )}</View>
            <View
              pointerEvents="none"
              style={[
                styles.appPageBannerCenterContent,
                isHomeBanner && styles.appPageBannerCenterContentHome,
                resolvedSideWidth ? { left: resolvedSideWidth, right: resolvedSideWidth } : null,
                resolvedCenterInset !== null ? { top: resolvedCenterInset, bottom: resolvedCenterInset } : null,
              ]}
            >
              {centerContent ? centerContent : (
                <>
                  {!hideTitle ? (
                    <Text style={[styles.appPageBannerTitle, styles.appPageBannerTitleCentered, isHomeBanner && styles.appPageBannerTitleHome, titleFontSize ? { fontSize: titleFontSize, lineHeight: titleFontSize + 4 } : null, titleFontWeight ? { fontWeight: titleFontWeight } : null, { color: titleColor }]}>{title}</Text>
                  ) : null}
                  {!!subtitle ? (
                    <Text numberOfLines={subtitleLines} ellipsizeMode="tail" style={[styles.appPageBannerSubtitle, styles.appPageBannerSubtitleCentered, { color: subtitleColor }]}>{subtitle}</Text>
                  ) : null}
                </>
              )}
            </View>
            <View style={[styles.appPageBannerSide, styles.appPageBannerSideRight, isHomeBanner && styles.appPageBannerSideHome, resolvedSideWidth ? { minWidth: resolvedSideWidth } : null]}>
              {rightContent || (
                <View style={iconWrapStyle}>
                  <Ionicons name={icon} size={24} color={iconColor} />
                </View>
              )}
            </View>
          </>
        ) : (
          <>
            <View style={styles.appPageBannerBrandRow}>
              {leftContent || (
                <>
                  <View style={styles.appPageBannerBrandMark}>
                    {logoUri ? (
                      <Image source={{ uri: logoUri }} style={styles.appPageBannerBrandImage} />
                    ) : (
                      <Text style={styles.appPageBannerBrandInitial}>{brandInitial}</Text>
                    )}
                  </View>
                  <View style={styles.appPageBannerCopy}>
                    <Text style={[styles.appPageBannerTitle, { color: titleColor }]}>{title}</Text>
                    {!!subtitle ? (
                      <Text numberOfLines={subtitleLines} ellipsizeMode="tail" style={[styles.appPageBannerSubtitle, { color: subtitleColor }]}>{subtitle}</Text>
                    ) : null}
                  </View>
                </>
              )}
            </View>
            {rightContent || (
              <View style={iconWrapStyle}>
                <Ionicons name={icon} size={24} color={iconColor} />
              </View>
            )}
          </>
        )}
      </View>
    </View>
  );
}

function MentorHeroArtNative({ size = 96, containerStyle = null }) {
  return (
    <View style={[styles.mentorHeroArtWrap, containerStyle]}>
      {normalizedMentorTargetSvg ? (
        <SvgXml xml={normalizedMentorTargetSvg} width={size} height={size} />
      ) : (
        <View style={styles.mentorHeroArtFallback}>
          <View style={styles.mentorHeroShadow} />
          <View style={styles.mentorHeroTargetOuter}>
            <View style={styles.mentorHeroTargetMiddle}>
              <View style={styles.mentorHeroTargetInner}>
                <View style={styles.mentorHeroTargetCenter} />
              </View>
            </View>
          </View>
          <View style={styles.mentorHeroArrowShaft} />
          <View style={styles.mentorHeroArrowHead} />
          <View style={styles.mentorHeroArrowFeatherOne} />
          <View style={styles.mentorHeroArrowFeatherTwo} />
          <View style={styles.mentorHeroClipboard}>
            <View style={styles.mentorHeroClipboardClip} />
            <View style={styles.mentorHeroClipboardRow}>
              <View style={styles.mentorHeroClipboardDotStrong} />
              <View style={styles.mentorHeroClipboardLine} />
            </View>
            <View style={styles.mentorHeroClipboardRow}>
              <View style={styles.mentorHeroClipboardDotSoft} />
              <View style={styles.mentorHeroClipboardLineSoft} />
            </View>
            <View style={styles.mentorHeroClipboardRow}>
              <View style={styles.mentorHeroClipboardDotSoft} />
              <View style={styles.mentorHeroClipboardLineSoftShort} />
            </View>
          </View>
        </View>
      )}
    </View>
  );
}

function MentorTargetArtNative() {
  return (
    <View style={styles.mentorRevampTargetArt}>
      <View style={styles.mentorRevampTargetShadow} />
      <View style={styles.mentorRevampTargetRingOuter} />
      <View style={styles.mentorRevampTargetRingMid} />
      <View style={styles.mentorRevampTargetRingInner} />
      <View style={styles.mentorRevampTargetCenter} />
      <View style={styles.mentorRevampTargetClipboard}>
        <View style={styles.mentorRevampTargetClipTop} />
        <View style={styles.mentorRevampTargetClipLineStrong} />
        <View style={styles.mentorRevampTargetClipRow}>
          <View style={styles.mentorRevampTargetClipDotStrong} />
          <View style={styles.mentorRevampTargetClipLineStrong} />
        </View>
        <View style={styles.mentorRevampTargetClipRow}>
          <View style={styles.mentorRevampTargetClipDotSoft} />
          <View style={styles.mentorRevampTargetClipLineSoft} />
        </View>
        <View style={styles.mentorRevampTargetClipRow}>
          <View style={styles.mentorRevampTargetClipDotSoft} />
          <View style={styles.mentorRevampTargetClipLineSoftShort} />
        </View>
      </View>
      <View style={styles.mentorRevampTargetArrowShaft} />
      <View style={styles.mentorRevampTargetArrowHead} />
      <View style={styles.mentorRevampTargetArrowFeatherTop} />
      <View style={styles.mentorRevampTargetArrowFeatherBottom} />
    </View>
  );
}

function MentorMetricCardNative({ icon, label, value, subtext = '', compact = false, palette = null }) {
  return (
    <View style={[compact ? styles.mentorCompactMetricCard : styles.mentorRevampMetricCard, palette && compact ? { backgroundColor: palette.surface, borderColor: palette.border } : null]}>
      <View style={[compact ? styles.mentorCompactMetricIconCircle : styles.mentorRevampMetricIconCircle, palette && compact ? { backgroundColor: palette.iconBg } : null]}>
        <Ionicons name={icon} size={14} color="#1666FF" />
      </View>
      <Text numberOfLines={2} style={[compact ? styles.mentorCompactMetricLabel : styles.mentorRevampMetricLabel, palette && compact ? { color: palette.textSoft } : null]}>{label}</Text>
      <Text numberOfLines={1} style={[compact ? styles.mentorCompactMetricValue : styles.mentorRevampMetricValue, palette && compact ? { color: palette.textStrong } : null]}>{value}</Text>
      {compact && subtext ? (
        <Text numberOfLines={1} style={[styles.mentorCompactMetricSubtext, { color: palette?.textSoft || '#64748B' }]}>{subtext}</Text>
      ) : null}
    </View>
  );
}

function MentorRecommendationCardNative({ tone, eyebrow, title, topics, questionCount, secondaryCount, secondaryLabel, cta, onPress, disabled, emptyTitle, emptyText, palette }) {
  const isGreen = tone === 'green';
  const isEmptyState = Boolean(emptyTitle);
  const accentColor = isGreen ? '#0D9F45' : '#FF9800';
  const badgeBg = isGreen ? '#EFFCF4' : '#FFF6E8';
  const iconBg = isGreen ? '#E7F8EE' : '#FFF0DB';
  const buttonBg = disabled ? '#E2E3EA' : (isGreen ? '#0A9B41' : '#0F63F6');
  const buttonText = disabled ? '#7C8294' : '#FFFFFF';
  const previewTopics = (topics || []).filter(Boolean).slice(0, 2);
  const metaText = isEmptyState ? '' : `${questionCount || 0} Qs • ${secondaryCount || 0} ${secondaryLabel}`;

  return (
    <View style={[styles.mentorCompactRecommendationCard, isEmptyState && styles.mentorCompactRecommendationCardEmpty, { backgroundColor: palette.surface, borderColor: palette.border }]}>
      <View style={styles.mentorCompactRecommendationTopRow}>
        <View style={[styles.mentorCompactRecommendationBadge, { backgroundColor: badgeBg }]}>
          <Text numberOfLines={1} style={[styles.mentorCompactRecommendationBadgeText, { color: accentColor }]}>{eyebrow}</Text>
        </View>
        <View style={[styles.mentorCompactRecommendationIconCircle, { backgroundColor: iconBg }]}>
          <Ionicons name={isGreen ? 'sparkles-outline' : 'stats-chart-outline'} size={18} color={accentColor} />
        </View>
      </View>

      <Text numberOfLines={1} style={[styles.mentorCompactRecommendationTitle, { color: palette.textStrong }]}>{emptyTitle || title}</Text>

      {previewTopics.length && !isEmptyState ? (
        <View style={styles.mentorCompactRecommendationTopicList}>
          {previewTopics.map((topic) => (
            <View key={topic} style={styles.mentorCompactRecommendationTopicRow}>
              <View style={[styles.mentorCompactRecommendationTopicBullet, { backgroundColor: accentColor }]} />
              <Text numberOfLines={1} style={[styles.mentorCompactRecommendationTopicText, { color: palette.textStrong }]}>{topic}</Text>
            </View>
          ))}
        </View>
      ) : (
        <Text numberOfLines={2} style={[styles.mentorCompactRecommendationEmptyText, { color: palette.textMuted }]}>{emptyText || 'No updates available right now.'}</Text>
      )}

      {metaText ? (
        <Text numberOfLines={1} style={[styles.mentorCompactRecommendationMeta, { color: palette.textMuted }]}>{metaText}</Text>
      ) : null}

      {!isEmptyState ? (
        <Pressable disabled={disabled} style={({ pressed }) => [styles.mentorCompactRecommendationButton, { backgroundColor: buttonBg }, getButtonPressState(pressed)]} onPress={onPress}>
          <Text numberOfLines={1} style={[styles.mentorCompactRecommendationButtonText, { color: buttonText }]}>{cta}</Text>
        </Pressable>
      ) : null}
    </View>
  );
}

function MentorSubjectCardNative({ card, onPress, palette, cardWidth = 120, cardHeight = 88 }) {
  const visual = getMentorSubjectVisual(card.title);
  const readiness = Math.max(0, Math.min(100, Number(card?.readiness || 0)));

  return (
    <Pressable style={({ pressed }) => [styles.mentorCompactSubjectCard, { width: cardWidth, height: cardHeight, backgroundColor: palette.surface, borderColor: palette.border }, getCardPressState(pressed)]} onPress={onPress}>
      <View style={styles.mentorCompactSubjectTopRow}>
        <View style={[styles.mentorCompactSubjectIconCircle, { backgroundColor: visual.iconBg }]}>
          {visual.letter ? (
            <Text style={[styles.mentorCompactSubjectLetter, visual.letter.length > 2 && styles.mentorCompactSubjectLetterWide, { color: visual.iconColor }]}>{visual.letter}</Text>
          ) : (
            <Ionicons name={visual.iconName} size={16} color={visual.iconColor} />
          )}
        </View>
        <View style={[styles.mentorCompactSubjectReadyBadge, { backgroundColor: palette.surface, borderColor: palette.border }]}>
          <Text numberOfLines={1} style={[styles.mentorCompactSubjectReadyText, { color: palette.textStrong }]}>{readiness}%</Text>
        </View>
      </View>
      <Text numberOfLines={2} style={[styles.mentorCompactSubjectTitle, { color: palette.textStrong }]}>
        {card.title}
      </Text>
      <View style={[styles.mentorCompactSubjectButton, { borderColor: visual.buttonBorder }]}>
        <Text numberOfLines={1} style={[styles.mentorCompactSubjectButtonText, { color: visual.buttonText }]}>Practice</Text>
      </View>
    </Pressable>
  );
}

function getMockHeroStatusLabel(item) {
  if (item?.action_type === 'resume_mock' || item?.attempt_status === 'paused') {
    return 'PAUSED';
  }

  return item ? 'READY' : 'BUILDING';
}

function getMockHeroCtaLabel(item) {
  if (!item) return 'Open Library';
  if (item?.action_type === 'resume_mock' || item?.attempt_status === 'paused') return 'Resume Test';
  if (item?.action_type === 'submitted_mock') return 'Analyse Result';
  return 'Start Test';
}

function getMockHeroDescription(item) {
  if (!item) {
    return 'Mock library items will appear here as soon as they are available.';
  }

  if (item?.action_type === 'resume_mock' || item?.attempt_status === 'paused') {
    return 'Resume your saved mock attempt from where you paused and continue in the real exam flow.';
  }

  if (item?.action_type === 'submitted_mock') {
    return 'Open your latest submitted attempt to review score, trend, and detailed explanations.';
  }

  return 'Start a real mock attempt from the live library and experience the real exam environment.';
}

function getMockAttemptTrendToneMeta(tone = 'neutral') {
  if (tone === 'success') {
    return {
      tint: '#16A34A',
      chipBg: 'rgba(22,163,74,0.12)',
      icon: 'trending-up-outline',
    };
  }

  if (tone === 'danger') {
    return {
      tint: '#EF4444',
      chipBg: 'rgba(239,68,68,0.12)',
      icon: 'trending-down-outline',
    };
  }

  if (tone === 'neutral') {
    return {
      tint: '#64748B',
      chipBg: 'rgba(100,116,139,0.12)',
      icon: 'remove-outline',
    };
  }

  return {
    tint: '#D97706',
    chipBg: 'rgba(217,119,6,0.12)',
    icon: 'remove-outline',
  };
}

function getMockAttemptTitle(attempt) {
  return `${attempt?.title || attempt?.mock_test?.title || 'Mock Attempt'}`.trim() || 'Mock Attempt';
}

function MockCenterCompactOverview({
  heroItem,
  fullMocks,
  previousAttempts,
  freeModeEnabled,
  freeMockExperience,
  mockSearchQuery,
  setMockSearchQuery,
  onTypeSelect,
  onHeroPress,
  onAiAnalysis,
  onAttemptPress,
  onViewAllAttempts,
}) {
  const { palette } = useThemeMode();
  const SEARCH_H = 44;
  const HERO_CARD_H = 180;
  const TEST_TYPE_ROW_H = 100;
  const PREVIOUS_HEADER_H = 24;
  const ATTEMPTS_LIST_H = 210;
  const query = `${mockSearchQuery || ''}`.trim().toLowerCase();
  const heroCandidates = [heroItem, ...(fullMocks || []), ...(previousAttempts || [])].filter(Boolean);
  const resolvedHero = query
    ? heroCandidates.find((item) => `${item?.title || ''} ${item?.meta || ''}`.toLowerCase().includes(query)) || heroItem
    : heroItem;
  const latestAttempts = getLatestAttempts(previousAttempts, 3).filter((attempt) => {
    if (!query) return true;
    const haystack = `${getMockAttemptTitle(attempt)} ${getMockAttemptTypeLabel(attempt)} ${formatMockAttemptDateLabel(attempt)}`.toLowerCase();
    return haystack.includes(query);
  });
  const allAttempts = getLatestAttempts(previousAttempts, Number.POSITIVE_INFINITY);
  const typeCards = [
    ['full', 'clipboard-outline', '#4F46E5', 'Full Mock', '100 Q | 90 mins'],
    ['subject', 'book-outline', '#2563EB', 'Subject Test', '30 Q | 25 mins'],
    ['topic', 'layers-outline', '#16A34A', 'Topic Test', '10 Q | 8 mins'],
    ['pyq', 'time-outline', '#EA580C', 'PYQ Test', 'Previous year questions'],
  ];
  const heroMetaParts = getMockHeroMetaParts(resolvedHero);
  const heroStatus = getMockHeroStatusLabel(resolvedHero);
  const heroIsPaused = heroStatus === 'PAUSED';

  return (
    <View style={styles.mockCompactScreen}>
      <View style={[styles.mockCompactSearchWrap, { height: SEARCH_H, backgroundColor: palette.panel, borderColor: palette.borderStrong, shadowColor: palette.textStrong }]}>
        <Ionicons name="search-outline" size={18} color={palette.textSoft} />
        <TextInput
          value={mockSearchQuery}
          onChangeText={setMockSearchQuery}
          placeholder="Search tests by name, subject or topic..."
          placeholderTextColor={palette.muted}
          style={[styles.mockCompactSearchInput, { color: palette.textStrong }]}
        />
        <View style={[styles.mockCompactFilterButton, { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }]}>
          <Ionicons name="options-outline" size={18} color={palette.textSoft} />
        </View>
      </View>

      <Pressable
        disabled={!resolvedHero}
        style={({ pressed }) => [
          styles.mockCompactHeroCard,
          { height: HERO_CARD_H, minHeight: HERO_CARD_H, maxHeight: HERO_CARD_H },
          getCardPressState(pressed),
        ]}
        onPress={() => resolvedHero && onHeroPress(resolvedHero)}
      >
        <LinearGradient colors={['#1D4ED8', '#312E81']} start={{ x: 0, y: 0.1 }} end={{ x: 1, y: 1 }} style={StyleSheet.absoluteFillObject} />
        <View style={styles.mockCompactHeroTopRow}>
          <View style={styles.mockCompactHeroArt}>
            <View style={styles.mockCompactHeroClipboard}>
              <Ionicons name="document-text-outline" size={26} color="#FFFFFF" />
            </View>
            <View style={styles.mockCompactHeroClock}>
              <Ionicons name="time-outline" size={16} color="#4F46E5" />
            </View>
          </View>
          <View style={styles.mockCompactHeroContent}>
            <View style={styles.mockCompactHeroHead}>
              <Text numberOfLines={1} style={styles.mockCompactHeroTitle}>{resolvedHero?.title || 'Mock Library'}</Text>
              <View style={[styles.mockCompactHeroBadge, heroIsPaused ? styles.mockCompactHeroBadgePaused : styles.mockCompactHeroBadgeReady]}>
                <Text numberOfLines={1} style={styles.mockCompactHeroBadgeText}>{heroStatus}</Text>
              </View>
            </View>
            <View style={styles.mockCompactHeroMetaRow}>
              {heroMetaParts.slice(0, 3).map((part, index) => (
                <View key={`${part}-${index}`} style={styles.mockCompactHeroMetaChip}>
                  <Ionicons name={index === 0 ? 'document-text-outline' : index === 1 ? 'time-outline' : 'layers-outline'} size={12} color={index === 1 ? '#F59E0B' : '#93C5FD'} />
                  <Text numberOfLines={1} style={styles.mockCompactHeroMetaText}>{part}</Text>
                </View>
              ))}
            </View>
            <Text numberOfLines={2} style={styles.mockCompactHeroDescription}>{getMockHeroDescription(resolvedHero)}</Text>
          </View>
        </View>
        <View style={styles.mockCompactHeroFooter}>
          <View style={styles.mockCompactHeroCta}>
            <Text numberOfLines={1} style={styles.mockCompactHeroCtaText}>{getMockHeroCtaLabel(resolvedHero)}</Text>
            <Ionicons name={heroIsPaused ? 'play-outline' : 'arrow-forward-outline'} size={16} color="#312E81" />
          </View>
        </View>
      </Pressable>

      <ScrollView
        horizontal
        showsHorizontalScrollIndicator={false}
        style={{ height: TEST_TYPE_ROW_H }}
        contentContainerStyle={styles.mockCompactTypeScroller}
      >
        {typeCards.map(([viewKey, icon, tint, title, subtitle]) => {
          const locked = freeModeEnabled && viewKey !== (freeMockExperience?.allowed_view || 'full');
          return (
            <Pressable
              key={viewKey}
              style={({ pressed }) => [
                styles.mockCompactTypeCard,
                (viewKey === 'full' || viewKey === 'topic') ? styles.mockCompactTypeCardNarrow : null,
                (viewKey === 'subject' || viewKey === 'topic') ? styles.mockCompactTypeCardTightSides : null,
                {
                  opacity: locked ? 0.7 : 1,
                  backgroundColor: palette.panel,
                  borderColor: palette.borderStrong,
                  shadowColor: palette.textStrong,
                },
                getCardPressState(pressed),
              ]}
              onPress={() => onTypeSelect(viewKey)}
            >
              <View style={[styles.mockCompactTypeIconBox, { backgroundColor: `${tint}14` }]}>
                <Ionicons name={icon} size={17} color={tint} />
              </View>
              <Text numberOfLines={1} style={[styles.mockCompactTypeTitle, { color: palette.textStrong }]}>{title}</Text>
              <Text numberOfLines={2} style={[styles.mockCompactTypeMeta, { color: palette.textSoft }]}>
                {locked ? 'Premium only in Free Mode' : subtitle}
              </Text>
            </Pressable>
          );
        })}
      </ScrollView>

      <View style={[styles.mockCompactAttemptsHeader, { height: PREVIOUS_HEADER_H }]}>
        <Text numberOfLines={1} style={[styles.mockCompactAttemptsTitle, { color: palette.textStrong }]}>Previous Attempts</Text>
        <Pressable style={({ pressed }) => [styles.mockCompactAiButton, { backgroundColor: palette.accentSoft }, getButtonPressState(pressed)]} onPress={onAiAnalysis}>
          <Ionicons name="stats-chart-outline" size={14} color={palette.accent} />
          <Text numberOfLines={1} style={[styles.mockCompactAiButtonText, { color: palette.accent }]}>AI Analysis</Text>
        </Pressable>
      </View>

      <View style={[styles.mockCompactAttemptsList, { minHeight: ATTEMPTS_LIST_H, maxHeight: ATTEMPTS_LIST_H }]}>
        {latestAttempts.map((attempt) => (
          <MockCompactAttemptRowNative
            key={attempt?.id || getAttemptKey(attempt) || getMockAttemptTitle(attempt)}
            attempt={attempt}
            allAttempts={previousAttempts}
            onPress={() => onAttemptPress(attempt)}
          />
        ))}
      </View>
      {allAttempts.length > 3 ? (
        <Pressable style={({ pressed }) => [styles.mockCompactViewAll, getButtonPressState(pressed)]} onPress={onViewAllAttempts}>
          <Text numberOfLines={1} style={[styles.mockCompactViewAllText, { color: palette.accent }]}>View All Attempts</Text>
          <Ionicons name="chevron-forward-outline" size={14} color={palette.accent} />
        </Pressable>
      ) : null}
    </View>
  );
}

function MockCompactAttemptRowNative({ attempt, allAttempts, onPress }) {
  const { palette } = useThemeMode();
  const trend = buildAttemptTrend(attempt, allAttempts);
  const trendMeta = getMockAttemptTrendToneMeta(trend.tone);
  const title = getMockAttemptTitle(attempt);
  const attemptLabel = `${attempt?.attempt_label || ''}`.trim();
  const meta = [attemptLabel || null, `${formatMockAttemptDateLabel(attempt)} • ${getMockAttemptTypeLabel(attempt)}`].filter(Boolean).join(' • ');

  return (
    <Pressable
      style={({ pressed }) => [
        styles.mockCompactAttemptRow,
        { backgroundColor: palette.panel, borderColor: palette.borderStrong, shadowColor: palette.textStrong },
        getCardPressState(pressed),
      ]}
      onPress={onPress}
    >
      <View style={styles.mockCompactAttemptLeft}>
        <View style={[styles.mockCompactAttemptIconBox, { backgroundColor: palette.accentSoft, borderColor: palette.borderStrong }]}>
          <Ionicons name="clipboard-outline" size={17} color={palette.accent} />
        </View>
        <View style={styles.mockCompactAttemptCopy}>
          <Text numberOfLines={1} style={[styles.mockCompactAttemptTitle, { color: palette.textStrong }]}>{title}</Text>
          <Text numberOfLines={1} style={[styles.mockCompactAttemptMeta, { color: palette.textSoft }]}>{meta}</Text>
        </View>
      </View>
      <View style={styles.mockCompactAttemptRight}>
        <View style={styles.mockCompactAttemptScoreRow}>
          <Text numberOfLines={1} style={[styles.mockCompactAttemptScore, { color: trendMeta.tint }]}>{trend.score}%</Text>
          <Ionicons name={trendMeta.icon} size={14} color={trendMeta.tint} />
        </View>
        <View style={[styles.mockCompactAttemptTrendChip, { backgroundColor: trendMeta.chipBg }]}>
          <Text numberOfLines={1} style={[styles.mockCompactAttemptTrendText, { color: trendMeta.tint }]}>{trend.label}</Text>
        </View>
      </View>
    </Pressable>
  );
}

function getCardPressState(pressed) {
  return pressed ? {
    transform: [{ scale: 0.97 }],
    opacity: 0.94,
  } : null;
}

function getButtonPressState(pressed) {
  return pressed ? {
    transform: [{ scale: 0.97 }],
    opacity: 0.88,
  } : null;
}

function getBilingualTextLines(primaryText, englishText, hindiText) {
  const primary = `${primaryText || ''}`.trim();
  const english = `${englishText || ''}`.trim();
  const hindi = `${hindiText || ''}`.trim();
  const lines = [];

  if (english) {
    lines.push(english);
  } else if (primary) {
    lines.push(primary);
  }

  if (hindi && hindi !== lines[0]) {
    lines.push(hindi);
  } else if (!english && primary && primary !== lines[0]) {
    lines.push(primary);
  }

  return lines.filter(Boolean);
}

function buildBilingualExplanationText(primaryText, englishText, hindiText, fallbackText = 'Stored explanation is not available for this question yet.') {
  const lines = getBilingualTextLines(primaryText, englishText, hindiText);
  return lines.length ? lines.join('\n\n') : fallbackText;
}

function getPracticeOptionToneNative(sessionQuestion, option, palette) {
  const selected = String(sessionQuestion?.selected_option_id ?? '') === String(option?.id ?? '');
  const isAnswered = sessionQuestion?.selected_option_id !== null && typeof sessionQuestion?.selected_option_id !== 'undefined';
  const isCorrect = Boolean(option?.is_correct);
  const isWrongSelected = isAnswered && selected && !isCorrect;

  if (isCorrect && isAnswered) {
    return {
      backgroundColor: 'rgba(34,197,94,0.14)',
      borderColor: 'rgba(34,197,94,0.35)',
      textColor: palette.statusBar === 'dark' ? '#166534' : '#dcfce7',
      badgeColor: 'rgba(34,197,94,0.2)',
    };
  }

  if (isWrongSelected) {
    return {
      backgroundColor: 'rgba(239,68,68,0.14)',
      borderColor: 'rgba(239,68,68,0.32)',
      textColor: palette.statusBar === 'dark' ? '#b91c1c' : '#fecaca',
      badgeColor: 'rgba(239,68,68,0.2)',
    };
  }

  if (selected) {
    return {
      backgroundColor: 'rgba(56,189,248,0.12)',
      borderColor: 'rgba(56,189,248,0.48)',
      textColor: palette.textStrong,
      badgeColor: 'rgba(56,189,248,0.16)',
    };
  }

  return {
    backgroundColor: palette.panelSoft,
    borderColor: 'transparent',
    textColor: palette.textStrong,
    badgeColor: palette.panelAlt,
  };
}

function formatMockClockNative(totalSeconds) {
  const safe = Math.max(0, Number(totalSeconds || 0));
  const hours = Math.floor(safe / 3600);
  const minutes = Math.floor((safe % 3600) / 60);
  const seconds = safe % 60;
  return [hours, minutes, seconds].map((part) => String(part).padStart(2, '0')).join(':');
}

function findMockAnswerOptionNative(answer, optionId) {
  if (optionId === null || typeof optionId === 'undefined') {
    return null;
  }

  return (answer.question?.options || []).find((option) => String(option.id) === String(optionId)) || null;
}

function isSkipSelectionNative(answer, optionId) {
  return findMockAnswerOptionNative(answer, optionId)?.option_key === 'E';
}

function hasMockSelectionNative(optionId) {
  return optionId !== null && typeof optionId !== 'undefined' && `${optionId}` !== '';
}

function isMockOptionSelectedNative(selectedOptionId, optionId) {
  if (!hasMockSelectionNative(selectedOptionId) || !hasMockSelectionNative(optionId)) {
    return false;
  }

  return String(selectedOptionId) === String(optionId);
}

function getMockAttemptStateNative(answer, draftSelections) {
  const selected = draftSelections[answer.id] ?? answer.selected_option_id ?? null;
  if (answer.is_marked_for_review) return 'review';
  if (hasMockSelectionNative(selected) && !isSkipSelectionNative(answer, selected)) return 'attempted';
  return 'unattempted';
}

function getCompletedReviewStateNative(answer) {
  const selected = answer?.selected_option_id ?? null;

  if (!selected) return 'skipped';

  const selectedOption = (answer?.question?.options || []).find((option) => String(option.id) === String(selected));
  if (selectedOption?.option_key === 'E') return 'fifth_option';

  const correctOption = (answer?.question?.options || []).find((option) => option.is_correct);
  if (!correctOption) return 'attempted';

  return String(correctOption.id) === String(selected) ? 'correct' : 'wrong';
}

function getPracticeQuestionStateNative(sessionQuestion) {
  if (sessionQuestion?.selected_option_id) return 'attempted';
  if (sessionQuestion?.is_skipped) return 'review';
  return 'unattempted';
}

function getPaletteBackgroundColorNative(state, palette) {
  if (state === 'attempted') return '#38bdf8';
  if (state === 'review') return '#fb923c';
  return '#64748b';
}

function getRunnerIndexTextColorNative(state, palette) {
  if (state === 'unattempted' || state === 'fifth_option') {
    return palette.textStrong;
  }

  return '#0f172a';
}

function buildMockSummaryNative(attempt, draftSelections) {
  const answers = attempt?.answers || [];
  const attempted = answers.filter((answer) => {
    const selected = draftSelections[answer.id] ?? answer.selected_option_id ?? null;
    return hasMockSelectionNative(selected) && !isSkipSelectionNative(answer, selected);
  }).length;
  const marked = answers.filter((answer) => answer.is_marked_for_review).length;
  return {
    attempted,
    marked,
    unattempted: Math.max(0, answers.length - attempted),
    totalTimeTaken: attempt?.elapsed_seconds || attempt?.time_spent_seconds || 0,
  };
}

function getReviewOptionToneNative(option, answer, palette) {
  const isLightTheme = palette.statusBar === 'dark';

  if (option.is_correct) {
    return {
      backgroundColor: 'rgba(34,197,94,0.14)',
      textColor: isLightTheme ? '#166534' : '#dcfce7',
      badgeColor: 'rgba(34,197,94,0.2)',
    };
  }

  if (answer.selected_option_id === option.id && !option.is_correct) {
    return {
      backgroundColor: 'rgba(239,68,68,0.14)',
      textColor: isLightTheme ? '#b91c1c' : '#fecaca',
      badgeColor: 'rgba(239,68,68,0.2)',
    };
  }

  return {
    backgroundColor: palette.panelSoft,
    textColor: palette.textStrong,
    badgeColor: palette.panelAlt,
  };
}

function getAiExplainToneNative(palette) {
  const isLightTheme = palette.statusBar === 'dark';

  return {
    backgroundColor: isLightTheme ? 'rgba(217,70,239,0.08)' : 'rgba(217,70,239,0.14)',
    borderColor: isLightTheme ? 'rgba(162,28,175,0.24)' : 'rgba(217,70,239,0.28)',
    textColor: isLightTheme ? '#86198f' : '#f5d0fe',
  };
}

function buildMockResultSummaryNative(attempt) {
  const safeScore = Number(attempt?.score ?? 0);
  const safeAccuracy = getAttemptAccuracyPercent(attempt);
  const correct = Number(attempt?.correct_count ?? 0);
  const incorrect = Number(attempt?.wrong_count ?? 0);
  const unattempted = Number(attempt?.skipped_count ?? 0);
  const attempted = correct + incorrect;
  const questionCount = Number(attempt?.answers?.length || attempt?.mock_test?.question_count || attempt?.instruction_snapshot?.question_count || 0);
  const marksPerQuestion = Number(attempt?.instruction_snapshot?.mark_per_question || attempt?.mock_test?.meta?.mark_per_question || 1);
  const totalMarks = Math.max(questionCount * marksPerQuestion, questionCount || safeScore || 1);
  const analysisUi = attempt?.analysis?.ui || {};
  const mockType = `${attempt?.mock_test?.mock_type || ''}`.trim().toLowerCase();
  const cutoff = analysisUi.cutoff || {};
  const weakTopics = (analysisUi.weak_topics || []).map((topic, index) => ({
    topic_id: topic.topic_id ?? topic.master_topic_id ?? index + 1,
    topic_name: topic.topic_name ?? topic.name ?? 'Weak topic',
    subject_name: topic.subject_name ?? '',
    weakness: topic.weakness ?? null,
  }));
  const strongTopics = (analysisUi.strong_topics || []).map((topic, index) => ({
    topic_id: topic.topic_id ?? topic.master_topic_id ?? index + 1,
    topic_name: topic.topic_name ?? topic.name ?? 'Strong topic',
    subject_name: topic.subject_name ?? '',
    strongIndex: topic.strong_index ?? null,
    accuracy: topic.accuracy ?? null,
  }));
  const nextSteps = (analysisUi.next_steps || []).map((step, index) => ({
    id: step.id ?? step.topic_id ?? index + 1,
    title: step.title ?? '',
    text: step.text ?? step.subtitle ?? step.title ?? 'Recommended next step',
  }));
  const askAiLines = analysisUi.ask_ai_lines || [];
  const rawSections = (analysisUi.subject_sections || []).map((section) => ({
    name: section.subject_name,
    score: Number(section.score ?? section.correct ?? 0),
    correct: Number(section.correct || 0),
    wrong: Number(section.wrong || 0),
    unattempted: Number(section.unattempted || 0),
    total: Math.max(1, Number(section.total || 0)),
  }));
  const sections = mockType === 'topic'
    ? [{
      name: getTopicPerformanceLabel(attempt?.mock_test?.title || attempt?.mock_test?.name, rawSections[0]?.name || 'Topic'),
      score: Number(correct || 0),
      correct: Number(correct || 0),
      wrong: Number(incorrect || 0),
      unattempted: Number(unattempted || 0),
      total: Math.max(1, Number((attempted || 0) + (unattempted || 0))),
    }]
    : rawSections;
  const insightIcons = {
    easy_mistake: 'warning-outline',
    time_issue: 'time-outline',
    guessing: 'flash-outline',
    skipping: 'flash-outline',
  };
  const insights = (analysisUi.insights || []).map((insight) => ({
    icon: insightIcons[insight.type] || 'ellipse-outline',
    text: insight.text,
  }));
  const smartInsights = (analysisUi.smart_insights || []).map((section, sectionIndex) => ({
    key: section.key ?? `smart-${sectionIndex + 1}`,
    title: section.title ?? 'Smart Insight',
    variant: section.variant ?? null,
    subtitle: section.subtitle ?? '',
    badge_text: section.badge_text ?? '',
    summary: section.summary && typeof section.summary === 'object' ? section.summary : {},
    total_duration_seconds: Number(section.total_duration_seconds || 0),
    items: Array.isArray(section.items) ? section.items : [],
    lines: (section.lines || []).filter((line) => `${line || ''}`.trim().length > 0),
  })).filter((section) => {
    if (section.key === 'pace_timeline' && section.variant === 'single_summary') {
      return section.items.length > 0;
    }

    return section.lines.length > 0;
  });
  const cutoffAvailable = Boolean(cutoff.available);
  const cutoffMin = cutoff.range_min ?? cutoff.cutoff ?? null;
  const cutoffMax = cutoff.range_max ?? cutoff.cutoff ?? null;
  const cutoffRangeText = cutoffAvailable && cutoffMin !== null && cutoffMax !== null
    ? `Expected Cutoff: ${cutoffMin} - ${cutoffMax}`
    : 'Cutoff data is not available yet';
  const scorePercent = Math.max(0, Math.min(100, (safeScore / totalMarks) * 100));
  const cutoffReference = Number(cutoff.cutoff ?? cutoffMin ?? 0);
  const cutoffStartPercent = cutoffAvailable && cutoffMin !== null ? Math.max(0, Math.min(100, (Number(cutoffMin) / totalMarks) * 100)) : null;
  const cutoffEndPercent = cutoffAvailable && cutoffMax !== null ? Math.max(0, Math.min(100, (Number(cutoffMax) / totalMarks) * 100)) : null;
  const scoreGap = Math.max(0, Number(cutoff.gap || (cutoffReference ? cutoffReference - safeScore : 0)));
  const belowText = cutoffAvailable
    ? (safeScore >= cutoffReference ? 'Aap cutoff line ke upar ho.' : `Aap ${scoreGap} marks cutoff se neeche ho.`)
    : 'Result analysis weakness system ke hisaab se dikhaya gaya hai.';
  const clearText = cutoffAvailable
    ? (safeScore >= cutoffReference ? 'Aap clear karne ki strong position me ho.' : (scoreGap <= 10 ? 'Bas thoda aur push chahiye.' : 'Ab weak topics par kaam karna hoga.'))
    : `Overall weakness: ${Number(attempt?.analysis?.overall_mock_weakness ?? 0).toFixed(2)}`;
  const performanceLabel = scorePercent >= 80
    ? 'Excellent'
    : scorePercent >= 60
      ? 'Good'
      : scorePercent >= 40
        ? 'Average'
        : 'Poor';

  const publishedRank = toFiniteNumber(attempt?.rank, null);
  const publishedPercentile = toFiniteNumber(attempt?.percentile, null);
  const totalCandidates = toFiniteNumber(attempt?.total_candidates ?? attempt?.analysis?.ui?.total_candidates, null);

  return {
    headline: analysisUi.headline || 'Paper overall theek raha',
    scoreText: `${safeScore} / ${totalMarks}`,
    rankText: publishedRank !== null ? `${clampNumber(publishedRank)}/${totalCandidates !== null ? clampNumber(totalCandidates, 1) : '--'}` : 'Not published',
    percentileText: publishedPercentile !== null ? `${clampPercent(publishedPercentile)}%` : 'Not published',
    accuracyText: `${safeAccuracy}%`,
    accuracyPercent: safeAccuracy,
    attempted,
    correct,
    incorrect,
    unattempted,
    mockType,
    performanceTitle: mockType === 'topic' ? 'Topic Performance' : 'Subject Performance',
    cutoffRangeText,
    belowText,
    clearText,
    scorePercent,
    cutoffAvailable,
    cutoffStartPercent,
    cutoffEndPercent,
    sections,
    weakTopics,
    strongTopics,
    insights: insights.length > 0
      ? insights
      : askAiLines.slice(0, 3).map((line, index) => ({
        icon: ['warning-outline', 'time-outline', 'flash-outline'][index] || 'ellipse-outline',
        text: line,
      })),
    smartInsights,
    smartInsightsEligible: ['full', 'pyq'].includes(mockType),
    nextSteps,
    askAiLines,
    performanceLabel,
  };
}

function formatSmartInsightDuration(seconds) {
  const safeSeconds = Math.max(0, clampNumber(seconds || 0, 0));
  const hours = Math.floor(safeSeconds / 3600);
  const minutes = Math.floor((safeSeconds % 3600) / 60);
  const remainderSeconds = safeSeconds % 60;

  if (hours > 0) {
    return minutes > 0 ? `${hours}h ${minutes}m` : `${hours}h`;
  }

  if (minutes > 0) {
    return remainderSeconds > 0 && minutes < 5 ? `${minutes}m ${remainderSeconds}s` : `${minutes}m`;
  }

  return `${remainderSeconds}s`;
}

function getSmartInsightStatusTone(status) {
  const normalized = `${status || ''}`.trim().toLowerCase();
  if (normalized === 'super fast' || normalized === 'fast') {
    return 'fast';
  }

  if (normalized === 'late' || normalized === 'very late') {
    return 'late';
  }

  return 'balanced';
}

function formatOrdinalRankLabel(rank) {
  const safeRank = clampNumber(rank || 0, 0);
  if (safeRank <= 0) {
    return '--';
  }

  const mod100 = safeRank % 100;
  if (mod100 >= 11 && mod100 <= 13) {
    return `${safeRank}th`;
  }

  switch (safeRank % 10) {
    case 1:
      return `${safeRank}st`;
    case 2:
      return `${safeRank}nd`;
    case 3:
      return `${safeRank}rd`;
    default:
      return `${safeRank}th`;
  }
}

function getPaceTimelineAnchor(positionPercent) {
  if (positionPercent <= 10) {
    return 'start';
  }

  if (positionPercent >= 90) {
    return 'end';
  }

  return 'center';
}

function buildPaceTimelineAxisLabel(seconds) {
  const safeSeconds = Math.max(0, Number(seconds) || 0);
  const minutes = safeSeconds > 0 ? Math.ceil(safeSeconds / 60) : 0;

  return `${minutes} min`;
}

function formatSubjectStandingMinutes(seconds) {
  const safeSeconds = Math.max(0, Number(seconds) || 0);
  const minutes = safeSeconds > 0 ? Math.ceil(safeSeconds / 60) : 0;

  return `${minutes} min`;
}

function getSubjectStandingBadge(subjectName) {
  const normalized = `${subjectName || ''}`.trim().toLowerCase();
  const presets = {
    english: { label: 'ABC', backgroundColor: '#F3E8FF', color: '#7C3AED' },
    'general awareness': { label: 'GA', backgroundColor: '#DBEAFE', color: '#2563EB' },
    'general science': { label: 'GS', backgroundColor: '#CFFAFE', color: '#0891B2' },
    'haryana gk': { label: 'HG', backgroundColor: '#FFEDD5', color: '#EA580C' },
    hindi: { label: 'अ', backgroundColor: '#FCE7F3', color: '#DB2777' },
    'logical reasoning': { label: 'LR', backgroundColor: '#F3E8FF', color: '#9333EA' },
    mathematics: { label: 'M', backgroundColor: '#DCFCE7', color: '#16A34A' },
  };

  if (presets[normalized]) {
    return presets[normalized];
  }

  const words = `${subjectName || 'Subject'}`.split(/\s+/).filter(Boolean);
  const label = words.slice(0, 2).map((word) => word[0]).join('').toUpperCase() || 'S';

  return { label, backgroundColor: '#E2E8F0', color: '#334155' };
}

function formatSmartInsightSections(smartInsights) {
  return (Array.isArray(smartInsights) ? smartInsights : []).map((section) => {
    const items = Array.isArray(section?.items) ? section.items : [];
    const lines = Array.isArray(section?.lines) ? section.lines.filter((line) => `${line || ''}`.trim().length > 0) : [];
    let entries = [];

    switch (section?.key) {
      case 'pace_timeline':
        if (section?.variant === 'single_summary') {
          const totalDurationSeconds = Math.max(1, Number(section?.total_duration_seconds || 105 * 60));
          const checkpoints = items.map((item, index) => {
            const checkpointSeconds = Math.max(0, Number(item?.checkpoint_seconds || 0));
            const positionPercent = Math.max(0, Math.min(100, (checkpointSeconds / totalDurationSeconds) * 100));

            return {
              key: `${section.key}-${item?.checkpoint || index}`,
              label: item?.label || `Checkpoint ${index + 1}`,
              checkpointSeconds,
              completedLabel: `${clampNumber(item?.actual_questions ?? 0, 0)}Q completed`,
              positionPercent,
              anchor: getPaceTimelineAnchor(positionPercent),
            };
          });
          const finalCheckpointSeconds = checkpoints.length > 0
            ? checkpoints[checkpoints.length - 1].checkpointSeconds
            : 0;
                    entries = [{
                        key: `${section.key}-summary`,
                        type: 'pace_summary',
                        checkpoints,
                        progressPercent: Math.max(0, Math.min(100, (finalCheckpointSeconds / totalDurationSeconds) * 100)),
                        axisLabels: [
                            {
                                key: `${section.key}-axis-start`,
                                label: '0 min',
                                positionPercent: 0,
                                anchor: 'start',
                            },
                            {
                                key: `${section.key}-axis-end`,
                                label: buildPaceTimelineAxisLabel(totalDurationSeconds),
                                positionPercent: 100,
                                anchor: 'end',
                            },
                        ],
                    }];
                } else {
          entries = items.map((item, index) => ({
            key: `${section.key}-${item?.checkpoint || index}`,
            type: 'pace',
            label: item?.label || `Checkpoint ${index + 1}`,
            status: `${item?.status || 'on time'}`,
            statusTone: getSmartInsightStatusTone(item?.status),
            primaryLabel: item?.checkpoint === 'last_10_min_remaining' ? 'Pending' : 'Covered',
            primaryValue: `${clampNumber(item?.actual_pending_questions ?? item?.actual_questions ?? 0, 0)}`,
            primaryMeta: `Ideal ${clampNumber(item?.expected_pending_questions ?? item?.expected_questions ?? 0, 0)}`,
            secondaryLabel: item?.checkpoint === 'last_10_min_remaining' ? 'Time left' : 'Time used',
            secondaryValue: formatSmartInsightDuration(item?.actual_time_seconds || 0),
            secondaryMeta: `Expected ${formatSmartInsightDuration(item?.expected_time_seconds || 0)}`,
          }));
        }
        break;
      case 'subject_percentiles':
        if (section?.variant === 'trial_showcase') {
          const rows = items.map((item, index) => ({
            key: `${section.key}-${item?.subject_id || index}`,
            subjectName: item?.subject_name || 'Subject',
            correctMarks: Number(item?.correct_marks || 0),
            totalMarks: Number(item?.total_marks || 0),
            marksTone: Number(item?.total_marks || 0) > 0 && (Number(item?.correct_marks || 0) / Number(item?.total_marks || 0)) >= 0.5 ? 'success' : 'danger',
            timeLabel: formatSubjectStandingMinutes(item?.time_spent_seconds || 0),
            standingLabel: item?.display_mode === 'percentile'
              ? `Top ${clampNumber(item?.top_percent || 0, 1)}%`
              : formatOrdinalRankLabel(item?.rank || 0),
            standingSubLabel: item?.display_mode === 'percentile'
              ? `${clampNumber(item?.cohort_size || 0, 0)} attempts`
              : `${clampNumber(item?.rank || 0, 0)} / ${clampNumber(item?.cohort_size || 0, 0)}`,
            badge: getSubjectStandingBadge(item?.subject_name || 'Subject'),
          }));
          entries = [{
            key: `${section.key}-summary`,
            type: 'subject_standing_summary',
            rows,
          }];
        } else {
          entries = items.map((item, index) => ({
            key: `${section.key}-${item?.subject_id || index}`,
            type: 'subject',
            subjectName: item?.subject_name || 'Subject',
            displayText: item?.display_mode === 'percentile'
              ? `Top ${clampNumber(item?.top_percent || 0, 1)}%`
              : `Currently ${formatOrdinalRankLabel(item?.rank || 0)}`,
            supportText: `${clampNumber(item?.cohort_size || 0, 0)} attempts in same mock`,
          }));
        }
        break;
      case 'marked_questions':
        entries = items.map((item, index) => ({
          key: `${section.key}-${index}`,
          type: 'marked',
          markedCount: clampNumber(item?.marked_count || 0, 0),
          correctCount: clampNumber(item?.correct_count || 0, 0),
          wrongCount: clampNumber(item?.wrong_count || 0, 0),
          followUp: item?.follow_up || '',
        }));
        break;
      case 'hard_question_time':
        entries = items.map((item, index) => ({
          key: `${section.key}-${index}`,
          type: 'hard',
          questionLabels: Array.isArray(item?.question_labels) ? item.question_labels : [],
          correctCount: clampNumber(item?.correct_count || 0, 0),
          wrongCount: clampNumber(item?.wrong_count || 0, 0),
        }));
        break;
      case 'easy_question_loss':
        entries = items.map((item, index) => ({
          key: `${section.key}-${index}`,
          type: 'easy',
          questionLabels: Array.isArray(item?.question_labels) ? item.question_labels : [],
          topics: Array.isArray(item?.topics) ? item.topics : [],
        }));
        break;
      default:
        entries = lines.map((line, index) => ({
          key: `${section?.key || 'smart'}-line-${index}`,
          type: 'line',
          text: line,
        }));
        break;
    }

    return {
      key: section?.key || 'smart',
      title: section?.title || 'Smart Insight',
      variant: section?.variant || null,
      badgeText: section?.badge_text || '',
      entries: entries.filter((entry) => {
        if (entry.type === 'hard') {
          return entry.questionLabels.length > 0;
        }

        if (entry.type === 'easy') {
          return entry.questionLabels.length > 0 || entry.topics.length > 0;
        }

        return true;
      }),
    };
  }).filter((section) => section.entries.length > 0);
}

function getMockResultPerformanceMeta(scorePercent, isLightTheme = true) {
  const safePercent = Number.isFinite(Number(scorePercent)) ? Number(scorePercent) : 0;

  if (safePercent >= 80) {
    return {
      label: 'Excellent',
      textColor: isLightTheme ? '#166534' : '#DCFCE7',
      badgeText: isLightTheme ? '#16A34A' : '#DCFCE7',
      badgeBg: isLightTheme ? '#DCFCE7' : 'rgba(34,197,94,0.16)',
      badgeBorder: isLightTheme ? '#BBF7D0' : 'rgba(34,197,94,0.3)',
      heroGradient: isLightTheme ? ['#ECFDF5', '#DCFCE7'] : ['#052e2b', '#14532d'],
      heroBorder: isLightTheme ? '#BBF7D0' : 'rgba(34,197,94,0.3)',
      ringTone: 'success',
      icon: 'sparkles-outline',
      iconColor: isLightTheme ? '#16A34A' : '#86EFAC',
    };
  }

  if (safePercent >= 60) {
    return {
      label: 'Good',
      textColor: isLightTheme ? '#1D4ED8' : '#DBEAFE',
      badgeText: isLightTheme ? '#2563EB' : '#DBEAFE',
      badgeBg: isLightTheme ? '#DBEAFE' : 'rgba(37,99,235,0.16)',
      badgeBorder: isLightTheme ? '#BFDBFE' : 'rgba(59,130,246,0.3)',
      heroGradient: isLightTheme ? ['#EFF6FF', '#DBEAFE'] : ['#172554', '#1d4ed8'],
      heroBorder: isLightTheme ? '#BFDBFE' : 'rgba(59,130,246,0.3)',
      ringTone: 'warning',
      icon: 'thumbs-up-outline',
      iconColor: isLightTheme ? '#2563EB' : '#BFDBFE',
    };
  }

  if (safePercent >= 40) {
    return {
      label: 'Average',
      textColor: isLightTheme ? '#B45309' : '#FDE68A',
      badgeText: isLightTheme ? '#D97706' : '#FDE68A',
      badgeBg: isLightTheme ? '#FEF3C7' : 'rgba(245,158,11,0.16)',
      badgeBorder: isLightTheme ? '#FDE68A' : 'rgba(245,158,11,0.3)',
      heroGradient: isLightTheme ? ['#FFFBEB', '#FEF3C7'] : ['#451a03', '#78350f'],
      heroBorder: isLightTheme ? '#FDE68A' : 'rgba(245,158,11,0.3)',
      ringTone: 'warning',
      icon: 'analytics-outline',
      iconColor: isLightTheme ? '#D97706' : '#FCD34D',
    };
  }

  return {
    label: 'Poor',
    textColor: isLightTheme ? '#B91C1C' : '#FECACA',
    badgeText: isLightTheme ? '#DC2626' : '#FECACA',
    badgeBg: isLightTheme ? '#FEE2E2' : 'rgba(239,68,68,0.16)',
    badgeBorder: isLightTheme ? '#FECACA' : 'rgba(239,68,68,0.3)',
    heroGradient: isLightTheme ? ['#FFF7ED', '#FEE2E2'] : ['#450a0a', '#7f1d1d'],
    heroBorder: isLightTheme ? '#FED7AA' : 'rgba(239,68,68,0.3)',
    ringTone: 'danger',
    icon: 'warning-outline',
    iconColor: isLightTheme ? '#EA580C' : '#FCA5A5',
  };
}

function getMockResultActionCards(summary) {
  const weakTopicCount = summary.weakTopics.length;
  const actionHints = summary.nextSteps.slice(0, 3);

  return [
    {
      key: 'practice',
      title: 'Weak Areas Practice',
      subtitle: actionHints[0]?.text || (weakTopicCount > 0 ? `${weakTopicCount} weak topic${weakTopicCount === 1 ? '' : 's'} tracked` : 'Weak topics not available'),
      icon: 'flash-outline',
      iconBg: '#DBEAFE',
      iconColor: '#2563EB',
      cta: 'practice',
    },
    {
      key: 'solutions',
      title: 'Review Solutions',
      subtitle: actionHints[1]?.text || `${summary.incorrect} incorrect answer${summary.incorrect === 1 ? '' : 's'}`,
      icon: 'document-text-outline',
      iconBg: '#DCFCE7',
      iconColor: '#16A34A',
      cta: 'solutions',
    },
    {
      key: 'retry',
      title: 'Retry Mock',
      subtitle: actionHints[2]?.text || `${summary.accuracyText} accuracy right now`,
      icon: 'refresh-outline',
      iconBg: '#F3E8FF',
      iconColor: '#7C3AED',
      cta: 'retry',
    },
  ];
}

function collectWeakTopicIdsNative(weakTopics) {
  return Array.from(new Set((Array.isArray(weakTopics) ? weakTopics : [])
    .map((topic) => Number(topic?.topic_id || topic?.master_topic_id || 0))
    .filter((id) => Number.isInteger(id) && id > 0)));
}

function buildMockResultPracticePayloadNative(attempt, summary) {
  if (attempt?.result_practice_payload) {
    return attempt.result_practice_payload;
  }

  const weakTopicIds = collectWeakTopicIdsNative(summary?.weakTopics);
  if (!weakTopicIds.length) {
    return null;
  }

  return {
    exam_id: attempt?.mock_test?.taxonomy_exam_id ?? attempt?.mock_test?.exam_id ?? null,
    mode: 'mock_result_weak_topics',
    question_count: 10,
    taxonomy_master_topic_ids: weakTopicIds,
    topic_id: weakTopicIds[0] || null,
  };
}

function MockIntroModalNative({ visible, mock, palette, currentBranding, onClose, onStart }) {
  const [agreed, setAgreed] = useState(false);
  const [agreementInvalid, setAgreementInvalid] = useState(false);
  const agreementShakeValue = useRef(new Animated.Value(0)).current;
  const agreementInvalidTimerRef = useRef(null);
  const startButtonBackground = agreed ? palette.accent : palette.panelAlt;
  const startButtonBorderColor = agreed ? palette.accent : palette.borderStrong;
  const startButtonTextColor = agreed
    ? (palette.statusBar === 'dark' ? '#FFFFFF' : '#FFFFFF')
    : palette.textStrong;

  useEffect(() => {
    if (!visible) {
      setAgreed(false);
      setAgreementInvalid(false);
      agreementShakeValue.setValue(0);
      if (agreementInvalidTimerRef.current) {
        clearTimeout(agreementInvalidTimerRef.current);
        agreementInvalidTimerRef.current = null;
      }
    }
  }, [visible]);

  useEffect(() => () => {
    if (agreementInvalidTimerRef.current) {
      clearTimeout(agreementInvalidTimerRef.current);
    }
  }, []);

  const clearAgreementFeedback = () => {
    if (agreementInvalidTimerRef.current) {
      clearTimeout(agreementInvalidTimerRef.current);
      agreementInvalidTimerRef.current = null;
    }
    setAgreementInvalid(false);
    agreementShakeValue.setValue(0);
  };

  const triggerAgreementFeedback = () => {
    if (agreementInvalidTimerRef.current) {
      clearTimeout(agreementInvalidTimerRef.current);
    }
    setAgreementInvalid(true);
    Vibration.vibrate(20);
    agreementShakeValue.stopAnimation();
    agreementShakeValue.setValue(0);
    Animated.sequence([
      Animated.timing(agreementShakeValue, { toValue: -8, duration: 35, useNativeDriver: true }),
      Animated.timing(agreementShakeValue, { toValue: 8, duration: 50, useNativeDriver: true }),
      Animated.timing(agreementShakeValue, { toValue: -6, duration: 45, useNativeDriver: true }),
      Animated.timing(agreementShakeValue, { toValue: 6, duration: 40, useNativeDriver: true }),
      Animated.timing(agreementShakeValue, { toValue: 0, duration: 35, useNativeDriver: true }),
    ]).start();
    agreementInvalidTimerRef.current = setTimeout(() => {
      setAgreementInvalid(false);
      agreementInvalidTimerRef.current = null;
    }, 520);
  };

  const handleAgreementToggle = () => {
    setAgreed((current) => {
      const nextValue = !current;
      if (nextValue) {
        clearAgreementFeedback();
      }
      return nextValue;
    });
  };

  const handleStart = () => {
    if (!agreed) {
      triggerAgreementFeedback();
      return;
    }
    clearAgreementFeedback();
    onStart();
  };

  const instructions = mock?.instruction_snapshot || {};
  const instructionLines = [
    `This test contains ${instructions.question_count || mock?.question_count || 0} questions.`,
    `Each question has ${instructions.options_per_question || 5} options. The last option is Not Attempted.`,
    `You have ${instructions.duration_minutes || mock?.duration || 0} minutes to complete this test.`,
    `Each correct answer carries ${instructions.mark_per_question || 1} mark.`,
    'Selecting a wrong option or selecting Not Attempted gives 0 marks.',
    `Leaving a question completely blank deducts ${instructions.unselected_penalty || 1} mark.`,
    ...(mock?.submit_lock?.required ? [mock.submit_lock.rule_text] : []),
  ];

  return (
    <Modal visible={visible} animationType="slide" transparent onRequestClose={onClose}>
      <SafeAreaView style={{ flex: 1, backgroundColor: 'rgba(2,6,23,0.92)' }}>
        <View style={{ flex: 1, paddingHorizontal: 16, paddingVertical: 16, justifyContent: 'center' }}>
          <ScrollView contentContainerStyle={{ paddingBottom: 16 }}>
            <View style={{
              borderRadius: 28,
              padding: 20,
              backgroundColor: palette.panel,
              borderWidth: 1,
              borderColor: palette.borderStrong,
              gap: 16,
            }}>
              <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 12 }}>
                <View style={{ flex: 1 }}>
                  <Text style={{ color: palette.accent, fontSize: 11, fontWeight: '700', textTransform: 'uppercase', letterSpacing: 1.8 }}>Exam Instructions</Text>
                  <Text style={{ color: palette.textStrong, fontSize: 24, fontWeight: '700', marginTop: 8 }}>{mock?.title || 'Mock Test'}</Text>
                  <Text style={{ color: palette.textSoft, fontSize: 13, lineHeight: 20, marginTop: 8 }}>{mock?.exam || `${currentBranding?.website_name || defaultPlatformBranding.website_name} mock test`} will begin after you confirm the rules below.</Text>
                </View>
                <Pressable style={({ pressed }) => [{ width: 42, height: 42, borderRadius: 21, alignItems: 'center', justifyContent: 'center', backgroundColor: palette.panelSoft, borderWidth: 1, borderColor: palette.borderStrong }, getButtonPressState(pressed)]} onPress={onClose}>
                  <Ionicons name="close-outline" size={20} color={palette.textStrong} />
                </Pressable>
              </View>

              {instructionLines.map((line) => (
                <View key={line} style={{ flexDirection: 'row', gap: 12, padding: 14, borderRadius: 18, backgroundColor: palette.panelSoft, borderWidth: 1, borderColor: palette.border }}>
                  <View style={{ width: 24, height: 24, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: palette.panelAlt }}>
                    <Text style={{ color: palette.textStrong, fontSize: 12, fontWeight: '700' }}>i</Text>
                  </View>
                  <Text style={{ flex: 1, color: palette.text, fontSize: 14, lineHeight: 22 }}>{line}</Text>
                </View>
              ))}

              <Animated.View style={{ transform: [{ translateX: agreementShakeValue }] }}>
                <Pressable
                  style={({ pressed }) => [{
                    flexDirection: 'row',
                    gap: 12,
                    padding: 14,
                    borderRadius: 18,
                    backgroundColor: palette.panelSoft,
                    borderWidth: 1,
                    borderColor: agreementInvalid ? '#EF4444' : palette.borderStrong,
                  }, getCardPressState(pressed)]}
                  onPress={handleAgreementToggle}
                >
                  <View style={{ width: 22, height: 22, borderRadius: 11, borderWidth: 1.5, borderColor: agreementInvalid ? '#EF4444' : agreed ? palette.accent : palette.borderStrong, alignItems: 'center', justifyContent: 'center', marginTop: 2, backgroundColor: agreed ? palette.accentSoft : 'transparent' }}>
                    {agreed ? <Ionicons name="checkmark" size={14} color={palette.accent} /> : null}
                  </View>
                  <Text style={{ flex: 1, color: palette.text, fontSize: 14, lineHeight: 22 }}>
                    I have carefully read the instructions and have understood them. I agree not to cheat or use unfair means in this exam.
                  </Text>
                </Pressable>
              </Animated.View>

              <View style={{ flexDirection: 'row', gap: 12 }}>
                <Pressable style={({ pressed }) => [{ flex: 1, height: 48, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: palette.panelAlt, borderWidth: 1, borderColor: palette.borderStrong }, getButtonPressState(pressed)]} onPress={onClose}>
                  <Text style={{ color: palette.textStrong, fontSize: 15, fontWeight: '700' }}>Cancel</Text>
                </Pressable>
                <Pressable
                  style={({ pressed }) => [{
                    flex: 1,
                    height: 48,
                    borderRadius: 14,
                    alignItems: 'center',
                    justifyContent: 'center',
                    backgroundColor: startButtonBackground,
                    borderWidth: 1,
                    borderColor: startButtonBorderColor,
                    opacity: agreed ? 1 : 1,
                  }, getButtonPressState(pressed)]}
                  onPress={handleStart}
                >
                  <Text style={{ color: startButtonTextColor, fontSize: 15, fontWeight: '700' }}>Agree & Start</Text>
                </Pressable>
              </View>
            </View>
          </ScrollView>
        </View>
      </SafeAreaView>
    </Modal>
  );
}

function MockExamModalNative({ visible, attempt, loading = false, errorMessage = '', mode = 'live', busy, submittedView = 'result', palette, onClose, onRetry, onAnswer, onSubmit, onPause, onRegisterViolation, onReattempt, onSwitchSubmittedAttempt, onOpenMentor }) {
  const { width: screenWidth } = useWindowDimensions();
  const insets = useSafeAreaInsets();
  const isTablet = screenWidth >= 768;
  const modalHorizontalPadding = isTablet ? 24 : 16;
  const summaryGridGap = 12;
  const summaryColumns = isTablet ? 4 : 2;
  const summaryContentWidth = screenWidth - (modalHorizontalPadding * 2);
  const summaryCardWidth = Math.floor((summaryContentWidth - (summaryGridGap * (summaryColumns - 1))) / summaryColumns);
  const [currentAnswerId, setCurrentAnswerId] = useState(null);
  const [draftSelections, setDraftSelections] = useState({});
  const [draftSwitchCounts, setDraftSwitchCounts] = useState({});
  const [draftAnswerChanged, setDraftAnswerChanged] = useState({});
  const [draftRevisited, setDraftRevisited] = useState({});
  const [summaryOpen, setSummaryOpen] = useState(false);
  const [summaryReason, setSummaryReason] = useState('');
  const [remainingSeconds, setRemainingSeconds] = useState(0);
  const [warningText, setWarningText] = useState('');
  const [, setQuestionTick] = useState(0);
  const questionEnteredAtRef = useRef(Date.now());
  const appStateRef = useRef(AppState.currentState);
  const hiddenAtRef = useRef(null);
  const violationCountRef = useRef(Number(attempt?.violation_count || 0));
  const stripRef = useRef(null);
  const stripViewportWidthRef = useRef(0);
  const stripContentWidthRef = useRef(0);
  const [submittedTab, setSubmittedTab] = useState(submittedView);
  const [reviewAnswerId, setReviewAnswerId] = useState(null);
  const [aiThinking, setAiThinking] = useState(false);
  const [aiTypedText, setAiTypedText] = useState('');
  const [resultAiOpen, setResultAiOpen] = useState(false);
  const [resultAiThinking, setResultAiThinking] = useState(false);
  const [resultAiTypedText, setResultAiTypedText] = useState('');
  const [smartInsightsOpen, setSmartInsightsOpen] = useState(false);
  const [smartInsightsVisibleCount, setSmartInsightsVisibleCount] = useState(0);
  const [smartInsightsAnimating, setSmartInsightsAnimating] = useState(false);
  const [showAllResultSections, setShowAllResultSections] = useState(false);
  const aiTypingTimerRef = useRef(null);
  const resultAiTimerRef = useRef(null);
  const smartInsightsTimerRef = useRef(null);
  const reviewScrollRef = useRef(null);
  const reviewStripRef = useRef(null);
  const reviewStripViewportWidthRef = useRef(0);
  const reviewStripContentWidthRef = useRef(0);
  const visitedAnswerIdsRef = useRef(new Set());
  const aiExplainTone = getAiExplainToneNative(palette);

  useEffect(() => {
    if (!visible || !attempt) return;
    const answers = attempt.answers || [];
    const firstPending = answers.find((item) => item.selected_option_id === null && !item.is_marked_for_review);

    setCurrentAnswerId((current) => current && answers.some((item) => item.id === current) ? current : (firstPending?.id || answers?.[0]?.id || null));
    setDraftSelections(Object.fromEntries(answers.map((item) => [item.id, item.selected_option_id ?? null])));
    setDraftSwitchCounts(Object.fromEntries(answers.map((item) => [item.id, Number(item.option_switch_count || 0)])));
    setDraftAnswerChanged(Object.fromEntries(answers.map((item) => [item.id, Boolean(item.final_answer_changed)])));
    setDraftRevisited(Object.fromEntries(answers.map((item) => [item.id, Boolean(item.was_revisited)])));
    setRemainingSeconds(Math.max(0, attempt.time_remaining_seconds || 0));
    violationCountRef.current = Number(attempt.violation_count || 0);
    setSummaryOpen(false);
    setSummaryReason('');
    setWarningText('');
    setSubmittedTab(submittedView || 'result');
    setReviewAnswerId((current) => current && answers.some((item) => item.id === current) ? current : (answers?.[0]?.id || null));
    setAiThinking(false);
    setAiTypedText('');
    setResultAiOpen(false);
    setResultAiThinking(false);
    setResultAiTypedText('');
    if (smartInsightsTimerRef.current) {
      clearInterval(smartInsightsTimerRef.current);
      smartInsightsTimerRef.current = null;
    }
    setSmartInsightsOpen(false);
    setSmartInsightsVisibleCount(0);
    setSmartInsightsAnimating(false);
    setShowAllResultSections(false);
    visitedAnswerIdsRef.current = new Set();
  }, [attempt?.id, visible, submittedView]);

  useEffect(() => {
    if (!visible || !attempt) return;
    setRemainingSeconds(Math.max(0, attempt.time_remaining_seconds || 0));
    violationCountRef.current = Number(attempt.violation_count || 0);
  }, [attempt?.id, attempt?.time_remaining_seconds, attempt?.violation_count, visible]);

  useEffect(() => {
    if (!visible || !currentAnswerId) return;
    questionEnteredAtRef.current = Date.now();
    setQuestionTick(0);
    const timer = setInterval(() => setQuestionTick((current) => current + 1), 1000);
    return () => clearInterval(timer);
  }, [currentAnswerId, visible]);

  useEffect(() => {
    if (!currentAnswerId) return;

    if (visitedAnswerIdsRef.current.has(currentAnswerId)) {
      setDraftRevisited((previous) => ({ ...previous, [currentAnswerId]: true }));
      return;
    }

    visitedAnswerIdsRef.current.add(currentAnswerId);
  }, [currentAnswerId]);

  useEffect(() => {
    if (!visible || !attempt || attempt.status === 'submitted' || summaryOpen) return undefined;
    const timer = setInterval(() => {
      setRemainingSeconds((current) => {
        if (current <= 1) {
          clearInterval(timer);
          const remainingUnattempted = getProjectedUnattemptedCount();
          if (requiresAllAnswers && remainingUnattempted > 0) {
            setWarningText(`Diagnostic mock needs all questions answered. ${remainingUnattempted} question${remainingUnattempted === 1 ? '' : 's'} left.`);
            return 0;
          }
          setSummaryReason('Time is over. Review the summary and submit your test.');
          setSummaryOpen(true);
          return 0;
        }
        return current - 1;
      });
    }, 1000);
    return () => clearInterval(timer);
  }, [attempt, requiresAllAnswers, summaryOpen, visible]);

  useEffect(() => {
    if (!visible || !attempt || attempt.status === 'submitted') return undefined;
    const subscription = AppState.addEventListener('change', async (nextState) => {
      const previousState = appStateRef.current;
      appStateRef.current = nextState;

      if ((previousState === 'active') && (nextState === 'inactive' || nextState === 'background')) {
        if (violationCountRef.current >= 1) {
          setSummaryReason('Repeated app switching detected. Your test has been submitted automatically.');
          await onSubmit({ force: true });
          return;
        }
        hiddenAtRef.current = Date.now();
        return;
      }

      if ((previousState === 'inactive' || previousState === 'background') && nextState === 'active' && hiddenAtRef.current) {
        const secondsAway = Math.floor((Date.now() - hiddenAtRef.current) / 1000);
        hiddenAtRef.current = null;

        if (secondsAway >= 60) {
          setSummaryReason('You were away for more than one minute. Your test has been submitted automatically.');
          await onSubmit({ force: true });
          return;
        }

        violationCountRef.current += 1;
        setWarningText('Switching tabs is not allowed. Your test will be submitted automatically next time.');
        await onRegisterViolation();
      }
    });

    return () => subscription.remove();
  }, [attempt, visible, onRegisterViolation, onSubmit]);

  useEffect(() => {
    if (!warningText) return undefined;
    const timeout = setTimeout(() => setWarningText(''), 2800);
    return () => clearTimeout(timeout);
  }, [warningText]);

  useEffect(() => () => {
    if (aiTypingTimerRef.current) {
      clearInterval(aiTypingTimerRef.current);
    }
    if (resultAiTimerRef.current) {
      clearInterval(resultAiTimerRef.current);
    }
  }, []);

  useEffect(() => {
    if (!attempt?.answers?.length || !currentAnswerId) return;
    const index = attempt.answers.findIndex((item) => item.id === currentAnswerId);
    if (index >= 0) {
      const totalQuestions = attempt.answers.length;
      const viewportWidth = stripViewportWidthRef.current;
      const contentWidth = stripContentWidthRef.current;
      const maxOffset = Math.max(0, contentWidth - viewportWidth);

      let targetOffset = 0;

      if (index <= 2) {
        targetOffset = 0;
      } else if (index >= totalQuestions - 4) {
        targetOffset = maxOffset;
      } else {
        const itemSpan = 48;
        const estimatedCenterOffset = (index * itemSpan) - Math.max(0, (viewportWidth / 2) - 20);
        targetOffset = Math.min(Math.max(0, estimatedCenterOffset), maxOffset);
      }

      stripRef.current?.scrollTo({ x: targetOffset, animated: true });
    }
  }, [attempt, currentAnswerId]);

  useEffect(() => {
    if (!attempt?.answers?.length || !reviewAnswerId) return;
    const index = attempt.answers.findIndex((item) => item.id === reviewAnswerId);
    if (index < 0) return;

    const totalQuestions = attempt.answers.length;
    const viewportWidth = reviewStripViewportWidthRef.current;
    const contentWidth = reviewStripContentWidthRef.current;
    const maxOffset = Math.max(0, contentWidth - viewportWidth);

    let targetOffset = 0;

    if (index <= 2) {
      targetOffset = 0;
    } else if (index >= totalQuestions - 4) {
      targetOffset = maxOffset;
    } else {
      const itemSpan = 48;
      const estimatedCenterOffset = (index * itemSpan) - Math.max(0, (viewportWidth / 2) - 20);
      targetOffset = Math.min(Math.max(0, estimatedCenterOffset), maxOffset);
    }

    reviewStripRef.current?.scrollTo({ x: targetOffset, animated: true });
  }, [attempt, reviewAnswerId]);

  const resultSummary = attempt ? buildMockResultSummaryNative(attempt) : {
    smartInsights: [],
    smartInsightsEligible: false,
  };
  const smartInsightSections = useMemo(
    () => formatSmartInsightSections(resultSummary.smartInsights || []),
    [resultSummary],
  );
  const totalSmartInsightEntries = useMemo(
    () => smartInsightSections.reduce((total, section) => total + section.entries.length, 0),
    [smartInsightSections],
  );

  useEffect(() => {
    if (smartInsightsTimerRef.current) {
      clearInterval(smartInsightsTimerRef.current);
      smartInsightsTimerRef.current = null;
    }

    if (!smartInsightsOpen || !visible || !attempt) {
      setSmartInsightsVisibleCount(0);
      setSmartInsightsAnimating(false);
      return undefined;
    }

    if (totalSmartInsightEntries <= 0) {
      setSmartInsightsVisibleCount(0);
      setSmartInsightsAnimating(false);
      return undefined;
    }

    setSmartInsightsVisibleCount(0);
    setSmartInsightsAnimating(true);

    smartInsightsTimerRef.current = setInterval(() => {
      LayoutAnimation.configureNext(LayoutAnimation.Presets.easeInEaseOut);
      setSmartInsightsVisibleCount((current) => {
        const next = current + 1;

        if (next >= totalSmartInsightEntries) {
          if (smartInsightsTimerRef.current) {
            clearInterval(smartInsightsTimerRef.current);
            smartInsightsTimerRef.current = null;
          }
          setSmartInsightsAnimating(false);
          return totalSmartInsightEntries;
        }

        return next;
      });
    }, 180);

    return () => {
      if (smartInsightsTimerRef.current) {
        clearInterval(smartInsightsTimerRef.current);
        smartInsightsTimerRef.current = null;
      }
    };
  }, [smartInsightsOpen, totalSmartInsightEntries, attempt?.id, visible, attempt]);

  useEffect(() => () => {
    if (smartInsightsTimerRef.current) {
      clearInterval(smartInsightsTimerRef.current);
      smartInsightsTimerRef.current = null;
    }
  }, []);

  if (!visible) return null;

  if (loading || !attempt || errorMessage) {
    const openingExplanation = mode === 'submitted' && submittedView === 'explanation';
    const title = loading
      ? (mode === 'submitted'
        ? (openingExplanation ? 'Opening Explanation Review' : 'Opening Result')
        : 'Preparing Mock')
      : (mode === 'submitted'
        ? 'Mock result could not open'
        : 'Mock could not start');
    const body = loading
      ? (mode === 'submitted'
        ? 'Completed mock details load ho rahe hain.'
        : 'Mock questions load ho rahe hain.')
      : (errorMessage || (mode === 'submitted'
        ? 'Completed mock could not be opened.'
        : 'Mock could not be started.'));

    return (
      <Modal visible={visible} animationType="slide" onRequestClose={onClose}>
        <SafeAreaView style={{ flex: 1, backgroundColor: palette.overlay }}>
          <View style={{ flex: 1, paddingHorizontal: 16, justifyContent: 'center' }}>
            <View style={{ borderRadius: 24, paddingHorizontal: 22, paddingVertical: 24, backgroundColor: palette.panel, borderWidth: 1, borderColor: palette.borderStrong, alignItems: 'center', gap: 12 }}>
              {loading ? (
                <ActivityIndicator size="large" color={palette.accent} />
              ) : (
                <Ionicons name="alert-circle-outline" size={34} color="#ef4444" />
              )}
              <Text style={{ color: palette.textStrong, fontSize: 20, fontWeight: '800', textAlign: 'center' }}>{title}</Text>
              <Text style={{ color: palette.textSoft, fontSize: 13.5, lineHeight: 20, textAlign: 'center' }}>{body}</Text>
              <View style={{ flexDirection: 'row', gap: 10, marginTop: 8 }}>
                <Pressable
                  style={({ pressed }) => [{ minWidth: 104, height: 42, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: palette.panelAlt, borderWidth: 1, borderColor: palette.borderStrong }, getButtonPressState(pressed)]}
                  onPress={onClose}
                >
                  <Text style={{ color: palette.textStrong, fontSize: 13, fontWeight: '700' }}>{loading ? 'Cancel' : 'Close'}</Text>
                </Pressable>
                {!loading ? (
                  <Pressable
                    style={({ pressed }) => [{ minWidth: 104, height: 42, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: palette.accent }, getButtonPressState(pressed)]}
                    onPress={onRetry}
                  >
                    <Text style={{ color: palette.inverse, fontSize: 13, fontWeight: '700' }}>Retry</Text>
                  </Pressable>
                ) : null}
              </View>
            </View>
          </View>
        </SafeAreaView>
      </Modal>
    );
  }

  const current = attempt.answers?.find((item) => item.id === currentAnswerId) || attempt.answers?.[0];
  const index = attempt.answers?.findIndex((item) => item.id === current?.id) ?? 0;
  const totalQuestions = attempt.answers?.length || 0;
  const isLastQuestion = index === totalQuestions - 1;
  const summary = buildMockSummaryNative(attempt, draftSelections);
  const questionSeconds = current ? (Number(current.time_spent_seconds || 0) + Math.floor((Date.now() - questionEnteredAtRef.current) / 1000)) : 0;
  const timerColor = remainingSeconds <= 60 ? '#ef4444' : '#22c55e';
  const requiresAllAnswers = Boolean(attempt?.mock_test?.meta?.force_all_answered || attempt?.mock_test?.meta?.diagnostic);
  const submitLock = attempt?.submit_lock || {};
  const liveElapsedSeconds = Math.max(
    Number(attempt?.elapsed_seconds || 0),
    Math.max(0, Number(attempt?.duration_seconds || 0) - remainingSeconds),
  );
  const submitUnlockRemaining = submitLock?.required
    ? Math.max(0, Number(submitLock.minimum_seconds || 0) - liveElapsedSeconds)
    : 0;
  const submitLocked = Boolean(submitLock?.required) && remainingSeconds > 0 && submitUnlockRemaining > 0;
  const submitBlocked = busy || (requiresAllAnswers && summary.unattempted > 0) || submitLocked;
  const submitButtonLabel = submitLocked ? `Submit in ${formatMockClockNative(submitUnlockRemaining)}` : 'Submit Test';

  const getProjectedUnattemptedCount = (currentSelectionOverride = undefined) => {
    return (attempt.answers || []).filter((answer) => {
      const selected = answer.id === current?.id && typeof currentSelectionOverride !== 'undefined'
        ? currentSelectionOverride
        : (draftSelections[answer.id] ?? answer.selected_option_id ?? null);

      return !selected || isSkipSelectionNative(answer, selected);
    }).length;
  };

  const persistCurrent = async ({ nextAnswerId = null, markForReview = false, openSummary: shouldOpenSummary = false, clearSelection = false } = {}) => {
    if (!current) return;
    const existingSelection = draftSelections[current.id] ?? current.selected_option_id ?? null;
    const selectedOptionId = clearSelection ? null : (draftSelections[current.id] ?? null);
    const clearTriggeredChange = clearSelection && existingSelection !== null;
    const optionSwitchCount = Number(draftSwitchCounts[current.id] ?? current.option_switch_count ?? 0) + (clearTriggeredChange ? 1 : 0);
    const finalAnswerChanged = Boolean(draftAnswerChanged[current.id] ?? current.final_answer_changed) || clearTriggeredChange;
    const wasRevisited = Boolean(draftRevisited[current.id] ?? current.was_revisited);
    onAnswer(current.id, {
      selected_option_id: selectedOptionId,
      mark_for_review: markForReview,
      time_spent_seconds: questionSeconds,
      elapsed_seconds: liveElapsedSeconds,
      option_switch_count: optionSwitchCount,
      final_answer_changed: finalAnswerChanged,
      was_revisited: wasRevisited,
    });
    if (clearSelection) {
      setDraftSelections((previous) => ({ ...previous, [current.id]: null }));
      setDraftSwitchCounts((previous) => ({ ...previous, [current.id]: optionSwitchCount }));
      setDraftAnswerChanged((previous) => ({ ...previous, [current.id]: finalAnswerChanged }));
    }
    if (nextAnswerId) {
      setCurrentAnswerId(nextAnswerId);
    }
    if (shouldOpenSummary) {
      const projectedUnattempted = getProjectedUnattemptedCount(selectedOptionId);
      if (requiresAllAnswers && projectedUnattempted > 0) {
        const nextUnanswered = (attempt.answers || []).find((answer) => {
          const selected = answer.id === current.id
            ? selectedOptionId
            : (draftSelections[answer.id] ?? answer.selected_option_id ?? null);

          return !selected || isSkipSelectionNative(answer, selected);
        });
        setWarningText(`Diagnostic mock needs all questions answered. ${projectedUnattempted} question${projectedUnattempted === 1 ? '' : 's'} left.`);
        if (nextUnanswered?.id) {
          setCurrentAnswerId(nextUnanswered.id);
        }
        return;
      }
      setSummaryReason('Review your test summary before final submission.');
      setSummaryOpen(true);
    }
  };

  const handleNavigate = (answerId) => {
    if (!current || answerId === current.id) return;
    persistCurrent({ nextAnswerId: answerId, markForReview: current.is_marked_for_review });
  };

  const handleSelectOption = (optionId) => {
    if (!current) return;

    const previousSelected = draftSelections[current.id] ?? current.selected_option_id ?? null;
    if (String(previousSelected ?? '') === String(optionId ?? '')) {
      return;
    }

    setDraftSelections((previous) => ({ ...previous, [current.id]: optionId }));

    if (previousSelected !== null) {
      setDraftSwitchCounts((previous) => ({
        ...previous,
        [current.id]: Number(previous[current.id] ?? current.option_switch_count ?? 0) + 1,
      }));
      setDraftAnswerChanged((previous) => ({ ...previous, [current.id]: true }));
    }
  };

  const reviewCurrent = attempt.answers?.find((item) => item.id === reviewAnswerId) || attempt.answers?.[0] || null;
  const reviewIndex = attempt.answers?.findIndex((item) => item.id === reviewCurrent?.id) ?? 0;
  const triggerAiExplain = () => {
    const explanation = buildBilingualExplanationText(
      reviewCurrent?.question?.explanation,
      reviewCurrent?.question?.explanation_en,
      reviewCurrent?.question?.explanation_hi,
      'Stored explanation is not available for this question yet.',
    );

    if (aiTypingTimerRef.current) {
      clearInterval(aiTypingTimerRef.current);
      aiTypingTimerRef.current = null;
    }

    setAiThinking(true);
    setAiTypedText('');

    setTimeout(() => {
      setAiThinking(false);
      let cursor = 0;

      aiTypingTimerRef.current = setInterval(() => {
        cursor += 2;
        setAiTypedText(explanation.slice(0, cursor));
        reviewScrollRef.current?.scrollToEnd({ animated: true });

        if (cursor >= explanation.length) {
          clearInterval(aiTypingTimerRef.current);
          aiTypingTimerRef.current = null;
        }
      }, 30);
    }, 700);
  };

  const triggerResultAiExplain = () => {
    const resultSummary = buildMockResultSummaryNative(attempt);
    const lines = resultSummary.askAiLines || [];
    if (!lines.length) return;

    if (resultAiTimerRef.current) {
      clearInterval(resultAiTimerRef.current);
    }

    setResultAiOpen(true);
    setResultAiThinking(true);
    setResultAiTypedText('');

    setTimeout(() => {
      setResultAiThinking(false);
      const fullText = lines.join('\n\n');
      let cursor = 0;

      resultAiTimerRef.current = setInterval(() => {
        cursor += 2;
        setResultAiTypedText(fullText.slice(0, cursor));

        if (cursor >= fullText.length) {
          clearInterval(resultAiTimerRef.current);
          resultAiTimerRef.current = null;
        }
      }, 45);
    }, 1500);
  };

  const handleRequestClose = () => {
    if (attempt.status === 'submitted') {
      if (submittedTab === 'explanation') {
        setSubmittedTab('result');
        return;
      }

      if (resultAiOpen) {
        setResultAiOpen(false);
        return;
      }

      onClose();
      return;
    }

    if (summaryOpen) {
      if (!summaryReason.startsWith('Time is over') && !summaryReason.includes('submitted automatically')) {
        setSummaryOpen(false);
      }
      return;
    }

    setWarningText('Use Pause to leave this test.');
  };

  const submittedAttemptSwitcher = Array.isArray(attempt?.attempt_switcher) ? attempt.attempt_switcher : [];
  const resultMockType = `${resultSummary.mockType || attempt?.mock_test?.mock_type || ''}`.trim().toLowerCase();
  const showSmartInsightsLayout = ['full', 'pyq'].includes(resultMockType);
  const showWeakStrongOnlyLayout = resultMockType === 'subject';
  const showTopicMinimalLayout = resultMockType === 'topic';
  const openWeakPractice = () => {
    if (onOpenMentor) {
      onOpenMentor();
      return;
    }

    onClose?.();
  };
  const toggleSmartInsights = () => {
    if (totalSmartInsightEntries <= 0) return;
    LayoutAnimation.configureNext(LayoutAnimation.Presets.easeInEaseOut);
    setSmartInsightsOpen((current) => !current);
  };
  const isLightRunnerTheme = palette.statusBar === 'dark';
  const runnerCardBackground = isLightRunnerTheme ? '#FFFFFF' : palette.panel;
  const runnerCardBorder = isLightRunnerTheme ? '#E5E7EB' : palette.borderStrong;
  const runnerMutedSurface = isLightRunnerTheme ? '#F8FAFC' : palette.panelSoft;
  const runnerMutedBorder = isLightRunnerTheme ? '#E2E8F0' : palette.border;
  const runnerPrimaryText = palette.textStrong;
  const runnerSecondaryText = palette.textSoft;
  const runnerStatusText = isLightRunnerTheme ? '#475569' : palette.textSoft;
  const runnerAccentSurface = isLightRunnerTheme ? '#DBEAFE' : 'rgba(59,130,246,0.16)';
  const runnerAccentBorder = isLightRunnerTheme ? '#BFDBFE' : 'rgba(59,130,246,0.28)';
  const runnerAccentText = isLightRunnerTheme ? '#2563EB' : '#BFDBFE';
  const runnerSuccessSurface = isLightRunnerTheme ? '#ECFDF5' : 'rgba(34,197,94,0.16)';
  const runnerSuccessBorder = isLightRunnerTheme ? '#BBF7D0' : 'rgba(34,197,94,0.28)';
  const runnerSuccessText = isLightRunnerTheme ? '#16A34A' : '#DCFCE7';
  const runnerDangerSurface = isLightRunnerTheme ? '#FEF2F2' : 'rgba(239,68,68,0.16)';
  const runnerDangerBorder = isLightRunnerTheme ? '#FECACA' : 'rgba(239,68,68,0.28)';
  const runnerDangerText = isLightRunnerTheme ? '#DC2626' : '#FECACA';
  const runnerVioletSurface = isLightRunnerTheme ? '#FCF7FF' : 'rgba(124,58,237,0.16)';
  const runnerVioletBorder = isLightRunnerTheme ? '#E9D5FF' : 'rgba(139,92,246,0.28)';
  const runnerVioletText = isLightRunnerTheme ? '#7C3AED' : '#E9D5FF';
  const renderSmartInsightEntry = (entry) => {
    const sharedCardStyle = {
      borderRadius: 12,
      paddingHorizontal: 10,
      paddingVertical: 9,
      backgroundColor: runnerCardBackground,
      borderWidth: 1,
      borderColor: runnerVioletBorder,
      gap: 7,
    };
    const statusStyle = entry.statusTone === 'fast'
      ? { backgroundColor: runnerSuccessSurface, borderColor: runnerSuccessBorder, color: runnerSuccessText }
      : entry.statusTone === 'late'
        ? { backgroundColor: isLightRunnerTheme ? '#FEF3C7' : 'rgba(245,158,11,0.18)', borderColor: isLightRunnerTheme ? '#FDE68A' : 'rgba(245,158,11,0.32)', color: isLightRunnerTheme ? '#B45309' : '#FDE68A' }
        : { backgroundColor: runnerAccentSurface, borderColor: runnerAccentBorder, color: runnerAccentText };

    if (entry.type === 'pace') {
      return (
        <View key={entry.key} style={sharedCardStyle}>
          <View style={{ flexDirection: 'row', alignItems: 'flex-start', justifyContent: 'space-between', gap: 8 }}>
            <View style={{ flex: 1 }}>
              <Text style={{ fontSize: 12.5, fontWeight: '800', color: runnerPrimaryText }}>{entry.label}</Text>
              <Text style={{ marginTop: 2, fontSize: 10.5, lineHeight: 14, color: runnerSecondaryText }}>{entry.primaryLabel} vs ideal pace</Text>
            </View>
            <View style={{ minHeight: 22, paddingHorizontal: 9, borderRadius: 999, alignItems: 'center', justifyContent: 'center', borderWidth: 1, ...statusStyle }}>
              <Text style={{ fontSize: 10, fontWeight: '800', color: statusStyle.color }}>{entry.status}</Text>
            </View>
          </View>
          <View style={{ flexDirection: 'row', gap: 8 }}>
            {[
              { label: entry.primaryLabel, value: entry.primaryValue, meta: entry.primaryMeta },
              { label: entry.secondaryLabel, value: entry.secondaryValue, meta: entry.secondaryMeta },
            ].map((metric) => (
              <View key={`${entry.key}-${metric.label}`} style={{ flex: 1, borderRadius: 10, paddingHorizontal: 8, paddingVertical: 7, backgroundColor: runnerMutedSurface, borderWidth: 1, borderColor: runnerCardBorder }}>
                <Text style={{ fontSize: 10, color: runnerSecondaryText }}>{metric.label}</Text>
                <Text style={{ marginTop: 3, fontSize: 14, fontWeight: '800', color: runnerPrimaryText }}>{metric.value}</Text>
                <Text style={{ marginTop: 2, fontSize: 10, color: runnerSecondaryText }}>{metric.meta}</Text>
              </View>
            ))}
          </View>
        </View>
      );
    }

    if (entry.type === 'pace_summary') {
      const getCheckpointLabelStyle = (anchor) => {
        if (anchor === 'center') {
          return { left: -39 };
        }

        if (anchor === 'end') {
          return { left: -78 };
        }

        return { left: 0 };
      };

      return (
        <View key={entry.key} style={{ paddingTop: 54, paddingBottom: 24 }}>
          <View style={{ position: 'relative', height: 12, borderRadius: 999 }}>
            <View style={{ position: 'absolute', top: 0, left: 0, right: 0, bottom: 0, borderRadius: 999, backgroundColor: '#D1D5DB' }} />
            <View style={{ position: 'absolute', top: 0, left: 0, bottom: 0, width: `${entry.progressPercent || 0}%`, borderRadius: 999, backgroundColor: '#16A34A' }} />
            {(entry.checkpoints || []).map((checkpoint) => (
              <View
                key={checkpoint.key}
                style={{ position: 'absolute', top: 6, left: `${checkpoint.positionPercent || 0}%` }}
              >
                <View style={[{ position: 'absolute', bottom: 24, minWidth: 76, paddingHorizontal: 9, paddingVertical: 7, borderRadius: 12, borderWidth: 1, borderColor: '#DCFCE7', backgroundColor: '#F0FDF4' }, getCheckpointLabelStyle(checkpoint.anchor)]}>
                  <Text style={{ color: '#111827', fontSize: 11, fontWeight: '900', lineHeight: 13 }}>{checkpoint.label}</Text>
                  <Text style={{ marginTop: 3, color: '#16A34A', fontSize: 10, fontWeight: '800', lineHeight: 12 }}>{checkpoint.completedLabel}</Text>
                </View>
                <View style={{ position: 'absolute', left: 0, bottom: 7, width: 1, height: 18, backgroundColor: 'rgba(22,163,74,0.28)' }} />
                <View style={{ position: 'absolute', left: -6, top: -6, width: 12, height: 12, borderRadius: 999, borderWidth: 2, borderColor: '#16A34A', backgroundColor: '#FFFFFF' }} />
              </View>
            ))}
          </View>
          <View style={{ position: 'relative', height: 18, marginTop: 12 }}>
            {(entry.axisLabels || []).map((axisLabel) => (
              <Text
                key={axisLabel.key}
                style={[
                  { position: 'absolute', top: 0, left: `${axisLabel.positionPercent || 0}%`, color: runnerSecondaryText, fontSize: 10, fontWeight: '700', lineHeight: 12 },
                  axisLabel.anchor === 'center'
                    ? { transform: [{ translateX: -18 }] }
                    : axisLabel.anchor === 'end'
                      ? { transform: [{ translateX: -36 }] }
                      : null,
                ]}
              >
                {axisLabel.label}
              </Text>
            ))}
          </View>
        </View>
      );
    }

    if (entry.type === 'subject') {
      return (
          <View key={entry.key} style={[sharedCardStyle, { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }]}>
            <View style={{ flex: 1 }}>
            <Text style={{ fontSize: 12.5, fontWeight: '800', color: runnerPrimaryText }}>{entry.subjectName}</Text>
            <Text style={{ marginTop: 2, fontSize: 10.5, lineHeight: 14, color: runnerSecondaryText }}>{entry.supportText}</Text>
          </View>
          <View style={{ minHeight: 22, paddingHorizontal: 9, borderRadius: 999, alignItems: 'center', justifyContent: 'center', backgroundColor: runnerAccentSurface, borderWidth: 1, borderColor: runnerAccentBorder }}>
            <Text style={{ fontSize: 10, fontWeight: '800', color: runnerAccentText }}>{entry.displayText}</Text>
          </View>
        </View>
      );
    }

    if (entry.type === 'subject_standing_summary') {
      return (
        <View key={entry.key} style={{ gap: 10 }}>
          <View style={{ gap: 10 }}>
            {entry.rows.map((row) => (
              <View
                key={row.key}
                style={{
                  borderRadius: 18,
                  padding: 14,
                  backgroundColor: runnerCardBackground,
                  borderWidth: 1,
                  borderColor: runnerCardBorder,
                  shadowColor: '#0F172A',
                  shadowOpacity: 0.06,
                  shadowRadius: 16,
                  shadowOffset: { width: 0, height: 8 },
                  elevation: 2,
                }}
              >
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 14 }}>
                  <View style={{ flex: 1.8, minWidth: 0, flexDirection: 'row', alignItems: 'center', gap: 10 }}>
                    <View style={{ width: 42, height: 42, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: row.badge.backgroundColor }}>
                      <Text style={{ fontSize: 14, fontWeight: '900', color: row.badge.color }}>{row.badge.label}</Text>
                    </View>
                    <View style={{ flex: 1, minWidth: 0 }}>
                      <Text numberOfLines={2} style={{ fontSize: 13, fontWeight: '900', color: runnerPrimaryText }}>{row.subjectName}</Text>
                      <Text style={{ marginTop: 5, fontSize: 11, fontWeight: '800', color: row.marksTone === 'success' ? '#16A34A' : '#DC2626' }}>{row.correctMarks} / {row.totalMarks}</Text>
                    </View>
                  </View>
                  <View style={{ flex: 0.72, minWidth: 0, paddingLeft: 14, borderLeftWidth: 1, borderLeftColor: runnerCardBorder }}>
                    <Text style={{ fontSize: 9, color: runnerSecondaryText }}>Time Taken</Text>
                    <Text style={{ marginTop: 4, fontSize: 12, fontWeight: '800', color: runnerPrimaryText }}>{row.timeLabel}</Text>
                  </View>
                  <View style={{ flex: 0.78, minWidth: 0, paddingLeft: 14, borderLeftWidth: 1, borderLeftColor: runnerCardBorder }}>
                    <Text style={{ fontSize: 9, color: runnerSecondaryText }}>Standing</Text>
                    <Text style={{ marginTop: 4, fontSize: 12, fontWeight: '800', color: '#2563EB' }}>{row.standingLabel}</Text>
                    <Text style={{ marginTop: 3, fontSize: 9, color: '#2563EB' }}>{row.standingSubLabel}</Text>
                  </View>
                </View>
              </View>
            ))}
          </View>
        </View>
      );
    }

    if (entry.type === 'marked') {
      return (
        <View key={entry.key} style={sharedCardStyle}>
          <View style={{ flexDirection: 'row', alignItems: 'flex-start', justifyContent: 'space-between', gap: 8 }}>
            <View style={{ flex: 1 }}>
              <Text style={{ fontSize: 12.5, fontWeight: '800', color: runnerPrimaryText }}>Marked conversion</Text>
              <Text style={{ marginTop: 2, fontSize: 10.5, lineHeight: 14, color: runnerSecondaryText }}>Review-marked questions ka outcome</Text>
            </View>
            <View style={{ minHeight: 22, paddingHorizontal: 9, borderRadius: 999, alignItems: 'center', justifyContent: 'center', backgroundColor: runnerAccentSurface, borderWidth: 1, borderColor: runnerAccentBorder }}>
              <Text style={{ fontSize: 10, fontWeight: '800', color: runnerAccentText }}>{entry.markedCount} marked</Text>
            </View>
          </View>
          <View style={{ flexDirection: 'row', gap: 8 }}>
            {[
              ['Marked', entry.markedCount],
              ['Correct', entry.correctCount],
              ['Wrong', entry.wrongCount],
            ].map(([label, value]) => (
              <View key={`${entry.key}-${label}`} style={{ flex: 1, borderRadius: 10, paddingHorizontal: 8, paddingVertical: 7, backgroundColor: runnerMutedSurface, borderWidth: 1, borderColor: runnerCardBorder }}>
                <Text style={{ fontSize: 10, color: runnerSecondaryText }}>{label}</Text>
                <Text style={{ marginTop: 3, fontSize: 14, fontWeight: '800', color: runnerPrimaryText }}>{value}</Text>
              </View>
            ))}
          </View>
          <Text style={{ fontSize: 11, lineHeight: 16, color: runnerStatusText }}>{entry.followUp}</Text>
        </View>
      );
    }

    if (entry.type === 'hard') {
      return (
        <View key={entry.key} style={sharedCardStyle}>
          <View style={{ flexDirection: 'row', alignItems: 'flex-start', justifyContent: 'space-between', gap: 8 }}>
            <View style={{ flex: 1 }}>
              <Text style={{ fontSize: 12.5, fontWeight: '800', color: runnerPrimaryText }}>Hard questions with extra time</Text>
              <Text style={{ marginTop: 2, fontSize: 10.5, lineHeight: 14, color: runnerSecondaryText }}>Expected time se zyada delay wale hard questions</Text>
            </View>
            <View style={{ minHeight: 22, paddingHorizontal: 9, borderRadius: 999, alignItems: 'center', justifyContent: 'center', backgroundColor: runnerAccentSurface, borderWidth: 1, borderColor: runnerAccentBorder }}>
              <Text style={{ fontSize: 10, fontWeight: '800', color: runnerAccentText }}>{entry.questionLabels.length} questions</Text>
            </View>
          </View>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6 }}>
            {entry.questionLabels.map((label) => (
              <View key={`${entry.key}-${label}`} style={{ minHeight: 22, paddingHorizontal: 8, borderRadius: 999, alignItems: 'center', justifyContent: 'center', backgroundColor: runnerVioletSurface, borderWidth: 1, borderColor: runnerVioletBorder }}>
                <Text style={{ fontSize: 10, fontWeight: '800', color: runnerVioletText }}>{label}</Text>
              </View>
            ))}
          </View>
          <Text style={{ fontSize: 11, lineHeight: 16, color: runnerStatusText }}>
            {entry.correctCount > 0 && entry.wrongCount === 0
              ? 'Extra time worthwhile raha, kyunki ye sab hard questions sahi convert hue.'
              : entry.correctCount > 0
                ? `Extra time partial worth tha: ${entry.correctCount} sahi aur ${entry.wrongCount} galat hue.`
                : 'Extra time worthwhile nahi raha, kyunki hard questions sahi convert nahi hue.'}
          </Text>
        </View>
      );
    }

    if (entry.type === 'easy') {
      return (
        <View key={entry.key} style={sharedCardStyle}>
          <View style={{ flexDirection: 'row', alignItems: 'flex-start', justifyContent: 'space-between', gap: 8 }}>
            <View style={{ flex: 1 }}>
              <Text style={{ fontSize: 12.5, fontWeight: '800', color: runnerPrimaryText }}>Easy scoring questions lost</Text>
              <Text style={{ marginTop: 2, fontSize: 10.5, lineHeight: 14, color: runnerSecondaryText }}>In questions ko miss karna direct score loss tha</Text>
            </View>
            <View style={{ minHeight: 22, paddingHorizontal: 9, borderRadius: 999, alignItems: 'center', justifyContent: 'center', backgroundColor: runnerAccentSurface, borderWidth: 1, borderColor: runnerAccentBorder }}>
              <Text style={{ fontSize: 10, fontWeight: '800', color: runnerAccentText }}>{entry.questionLabels.length} mistakes</Text>
            </View>
          </View>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6 }}>
            {entry.questionLabels.map((label) => (
              <View key={`${entry.key}-${label}`} style={{ minHeight: 22, paddingHorizontal: 8, borderRadius: 999, alignItems: 'center', justifyContent: 'center', backgroundColor: runnerDangerSurface, borderWidth: 1, borderColor: runnerDangerBorder }}>
                <Text style={{ fontSize: 10, fontWeight: '800', color: runnerDangerText }}>{label}</Text>
              </View>
            ))}
          </View>
          {entry.topics.length ? (
            <>
              <Text style={{ fontSize: 10.5, color: runnerSecondaryText }}>Topic signal</Text>
              <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6 }}>
                {entry.topics.map((topic) => (
                  <View key={`${entry.key}-${topic}`} style={{ minHeight: 22, paddingHorizontal: 8, borderRadius: 999, alignItems: 'center', justifyContent: 'center', backgroundColor: runnerMutedSurface, borderWidth: 1, borderColor: runnerMutedBorder }}>
                    <Text style={{ fontSize: 10, fontWeight: '700', color: runnerPrimaryText }}>{topic}</Text>
                  </View>
                ))}
              </View>
            </>
          ) : null}
        </View>
      );
    }

    return (
      <View key={entry.key} style={sharedCardStyle}>
        <Text style={{ fontSize: 11, lineHeight: 16, color: runnerStatusText }}>{entry.text}</Text>
      </View>
    );
  };

  return (
    <Modal visible={visible} animationType="slide" onRequestClose={handleRequestClose}>
      <SafeAreaView style={{ flex: 1, backgroundColor: palette.overlay }}>
        {attempt.status === 'submitted' ? (
          submittedTab === 'explanation' && reviewCurrent ? (
            <View style={{ flex: 1, paddingHorizontal: 16, paddingTop: 0, paddingBottom: 0 }}>
              <View style={{ borderRadius: 24, paddingHorizontal: 18, paddingTop: 3, paddingBottom: 13, backgroundColor: palette.panel, borderWidth: 1, borderColor: palette.borderStrong, flexDirection: 'row', justifyContent: 'space-between', gap: 12 }}>
                <View style={{ flex: 1 }}>
                  <Text style={{ color: palette.textSoft, fontSize: 11, textTransform: 'uppercase', letterSpacing: 1.4 }}>Explanation Review</Text>
                  <Text style={{ color: palette.textStrong, fontSize: 22, fontWeight: '800', marginTop: 3 }}>Question {reviewIndex + 1} of {attempt.answers.length}</Text>
                  <Text style={{ color: palette.textSoft, fontSize: 11.5, fontWeight: '600', marginTop: 4 }}>
                    {[attempt?.attempt_label || null, `Time Spent ${formatMockClockNative(reviewCurrent?.time_spent_seconds || 0)}`].filter(Boolean).join(' • ')}
                  </Text>
                </View>
                <Pressable style={({ pressed }) => [{ paddingHorizontal: 14, height: 40, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: palette.panelAlt, borderWidth: 1, borderColor: palette.borderStrong }, getButtonPressState(pressed)]} onPress={() => setSubmittedTab('result')}>
                  <Text style={{ color: palette.textStrong, fontSize: 12, fontWeight: '700' }}>Analyse Result</Text>
                </Pressable>
              </View>

              <View style={{ flex: 1, marginTop: 0, borderRadius: 24, padding: 16, backgroundColor: palette.panel, borderWidth: 1, borderColor: palette.borderStrong }}>
                <ScrollView ref={reviewScrollRef} style={{ flex: 1 }} contentContainerStyle={{ paddingBottom: 12 }} showsVerticalScrollIndicator={false}>
                  <View style={{ gap: 4, marginTop: -2 }}>
                    {getBilingualTextLines(
                      reviewCurrent.question.question_text,
                      reviewCurrent.question.question_text_en,
                      reviewCurrent.question.question_text_hi,
                    ).map((line, lineIndex) => (
                      <Text key={`review-question-line-${lineIndex}`} style={{ color: lineIndex === 0 ? palette.textStrong : palette.textSoft, fontSize: lineIndex === 0 ? 18 : 16, lineHeight: lineIndex === 0 ? 28 : 24, fontWeight: lineIndex === 0 ? '700' : '500' }}>{line}</Text>
                    ))}
                  </View>
                  {renderQuestionDiagramNative(reviewCurrent.question.diagram, palette, 'review-question-diagram')}
                  <View style={{ marginTop: 16, gap: 12 }}>
                    {(reviewCurrent.question.options || []).map((option) => {
                      const tone = getReviewOptionToneNative(option, reviewCurrent, palette);
                      return (
                        <View key={option.id} style={{ flexDirection: 'row', alignItems: 'center', gap: 10, paddingHorizontal: 14, paddingVertical: 8, borderRadius: 16, backgroundColor: tone.backgroundColor }}>
                          <View style={{ width: 24, height: 24, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: tone.badgeColor }}>
                            <Text style={{ color: tone.textColor, fontSize: 11, fontWeight: '800', includeFontPadding: false }}>{option.option_key}</Text>
                          </View>
                          <View style={{ flex: 1, gap: 2 }}>
                            {getBilingualTextLines(option.option_text, option.option_text_en, option.option_text_hi).map((line, lineIndex) => (
                              <Text key={`${option.id}-review-line-${lineIndex}`} style={{ color: lineIndex === 0 ? tone.textColor : palette.textSoft, fontSize: lineIndex === 0 ? 14 : 12.5, lineHeight: lineIndex === 0 ? 18 : 16 }}>{line}</Text>
                            ))}
                          </View>
                        </View>
                      );
                    })}
                  </View>
                  <Pressable style={({ pressed }) => [{ alignSelf: 'flex-start', marginTop: 14, paddingHorizontal: 14, paddingVertical: 10, borderRadius: 999, backgroundColor: aiExplainTone.backgroundColor, borderWidth: 1, borderColor: aiExplainTone.borderColor }, getButtonPressState(pressed)]} onPress={triggerAiExplain}>
                    <Text style={{ color: aiExplainTone.textColor, fontSize: 12, fontWeight: '700' }}>Explain with AI</Text>
                  </Pressable>
                  {aiThinking ? (
                    <View style={{ marginTop: 14, flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                      <ActivityIndicator color={palette.accent} size="small" />
                      <Text style={{ color: palette.textSoft, fontSize: 13, fontWeight: '600' }}>AI is Thinking...</Text>
                    </View>
                  ) : null}
                  {aiTypedText ? (
                    <View style={{ marginTop: 14, borderRadius: 18, padding: 14, backgroundColor: palette.panelSoft, borderWidth: 1, borderColor: palette.border }}>
                      <Text style={{ color: palette.text, fontSize: 14, lineHeight: 22 }}>{aiTypedText}</Text>
                    </View>
                  ) : null}
                </ScrollView>
              </View>

              <View style={{ marginTop: 12, paddingTop: 12, paddingBottom: 0, borderTopWidth: 1, borderTopColor: palette.borderStrong, backgroundColor: palette.overlay }}>
                <View style={{ flexDirection: 'row', gap: 12 }}>
                  <Pressable style={({ pressed }) => [{ flex: 1, height: 46, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: palette.panelAlt, borderWidth: 1, borderColor: palette.borderStrong, opacity: reviewIndex <= 0 ? 0.45 : 1 }, getButtonPressState(pressed)]} disabled={reviewIndex <= 0} onPress={() => { setReviewAnswerId(attempt.answers[Math.max(0, reviewIndex - 1)]?.id || reviewCurrent.id); setAiTypedText(''); setAiThinking(false); }}>
                    <Text style={{ color: palette.textStrong, fontSize: 14, fontWeight: '700' }}>Previous</Text>
                  </Pressable>
                  <Pressable style={({ pressed }) => [{ flex: 1, height: 46, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: palette.accent, opacity: reviewIndex >= attempt.answers.length - 1 ? 0.45 : 1 }, getButtonPressState(pressed)]} disabled={reviewIndex >= attempt.answers.length - 1} onPress={() => { setReviewAnswerId(attempt.answers[Math.min(attempt.answers.length - 1, reviewIndex + 1)]?.id || reviewCurrent.id); setAiTypedText(''); setAiThinking(false); }}>
                    <Text style={{ color: palette.inverse, fontSize: 14, fontWeight: '700' }}>Next Question</Text>
                  </Pressable>
                </View>

                <ScrollView
                  ref={reviewStripRef}
                  horizontal
                  showsHorizontalScrollIndicator={false}
                  onLayout={(event) => {
                    reviewStripViewportWidthRef.current = event.nativeEvent.layout.width;
                  }}
                  onContentSizeChange={(width) => {
                    reviewStripContentWidthRef.current = width;
                  }}
                  contentContainerStyle={{ gap: 8, paddingTop: 14, paddingBottom: 0 }}
                >
                  {(attempt.answers || []).map((answer, answerIndex) => {
                    const state = getCompletedReviewStateNative(answer);
                    const isCurrent = answer.id === reviewCurrent.id;
                    const backgroundColor = state === 'correct'
                      ? '#22c55e'
                      : state === 'wrong'
                        ? '#ef4444'
                        : state === 'attempted'
                          ? '#38bdf8'
                          : state === 'skipped'
                            ? '#fb923c'
                            : '#64748b';
                    return (
                      <Pressable
                        key={answer.id}
                        style={({ pressed }) => [{
                          width: isCurrent ? 46 : 40,
                          height: isCurrent ? 46 : 40,
                          borderRadius: isCurrent ? 23 : 20,
                          alignItems: 'center',
                          justifyContent: 'center',
                          borderWidth: 1,
                          borderColor: state === 'fifth_option' ? palette.borderStrong : backgroundColor,
                          backgroundColor,
                          opacity: state === 'fifth_option' ? 0.7 : 1,
                          transform: [{ scale: isCurrent ? 1.08 : 1 }],
                        }, getButtonPressState(pressed)]}
                        onPress={() => { setReviewAnswerId(answer.id); setAiTypedText(''); setAiThinking(false); }}
                      >
                        <Text style={{ color: getRunnerIndexTextColorNative(state, palette), fontSize: isCurrent ? 14 : 13, fontWeight: '800' }}>{answerIndex + 1}</Text>
                      </Pressable>
                    );
                  })}
                </ScrollView>
              </View>
            </View>
          ) : (
            <View style={{ flex: 1, backgroundColor: palette.appBg }}>
              {(() => {
                const performanceMeta = getMockResultPerformanceMeta(resultSummary.scorePercent, isLightRunnerTheme);
                const visibleSections = showAllResultSections ? resultSummary.sections : resultSummary.sections.slice(0, 7);
                const visibleWeakTopics = resultSummary.weakTopics.slice(0, 3);
                const visibleStrongTopics = resultSummary.strongTopics.slice(0, 3);
                return (
                  <>
                    <LinearGradient colors={isLightRunnerTheme ? ['#172554', '#4C1D95'] : ['#0F172A', '#312E81']} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={{ paddingHorizontal: 12, paddingTop: 12, paddingBottom: 14, borderBottomLeftRadius: 22, borderBottomRightRadius: 22 }}>
                      <View style={{ height: 46, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
                        <Pressable style={({ pressed }) => [{ width: 34, height: 34, borderRadius: 17, alignItems: 'center', justifyContent: 'center', backgroundColor: 'rgba(255,255,255,0.14)', borderWidth: 1, borderColor: 'rgba(255,255,255,0.2)' }, getButtonPressState(pressed)]} onPress={onClose}>
                          <Ionicons name="chevron-back" size={18} color="#FFFFFF" />
                        </Pressable>
                        <Text style={{ color: '#FFFFFF', fontSize: 20, fontWeight: '800' }}>Mock Test Result</Text>
                        <Pressable style={({ pressed }) => [{ width: 38, height: 38, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: 'rgba(255,255,255,0.14)', borderWidth: 1, borderColor: 'rgba(255,255,255,0.2)' }, getButtonPressState(pressed)]} onPress={() => setSubmittedTab('explanation')}>
                          <Ionicons name="document-text-outline" size={18} color="#FFFFFF" />
                        </Pressable>
                      </View>
                    </LinearGradient>

                    {submittedAttemptSwitcher.length ? (
                      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ paddingHorizontal: 12, paddingTop: 8, gap: 8 }}>
                        {submittedAttemptSwitcher.map((switchItem) => (
                          <Pressable
                            key={`attempt-switch-${switchItem.label}`}
                            style={({ pressed }) => [
                              {
                                minWidth: 112,
                                height: 38,
                                borderRadius: 14,
                                alignItems: 'center',
                                justifyContent: 'center',
                                paddingHorizontal: 14,
                                backgroundColor: switchItem.active ? (isLightRunnerTheme ? '#E0E7FF' : palette.accentSoft) : runnerCardBackground,
                                borderWidth: 1,
                                borderColor: switchItem.active ? (isLightRunnerTheme ? '#6366F1' : palette.accent) : runnerCardBorder,
                                opacity: switchItem.disabled ? 0.45 : 1,
                              },
                              getButtonPressState(pressed),
                            ]}
                            disabled={switchItem.disabled || switchItem.active || !switchItem.attempt_id}
                            onPress={() => onSwitchSubmittedAttempt?.('result', switchItem.attempt_id)}
                          >
                            <Text style={{ fontSize: 11.5, fontWeight: '800', color: switchItem.active ? (isLightRunnerTheme ? '#312E81' : palette.textStrong) : runnerStatusText, textTransform: 'uppercase', letterSpacing: 0.8 }}>
                              {switchItem.label}
                            </Text>
                          </Pressable>
                        ))}
                      </ScrollView>
                    ) : null}

                    <ScrollView contentContainerStyle={{ paddingHorizontal: 12, paddingTop: 8, paddingBottom: 96 + insets.bottom, gap: 8 }} showsVerticalScrollIndicator={false}>
                      <LinearGradient colors={performanceMeta.heroGradient} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={{ minHeight: 128, borderRadius: 18, padding: 12, borderWidth: 1, borderColor: performanceMeta.heroBorder }}>
                        <View style={{ minHeight: 82, flexDirection: 'row', alignItems: 'center', gap: 10 }}>
                          <View style={{ width: 76, alignItems: 'center', justifyContent: 'center' }}>
                            <HomePremiumProgressRing progress={resultSummary.accuracyPercent} tone={getAccuracyRingTone(resultSummary.accuracyPercent)} valueText={resultSummary.accuracyText} size={76} valueFontSize={20} strokeWidth={7} />
                            <Text style={{ marginTop: 2, fontSize: 10, fontWeight: '600', color: runnerStatusText }}>Accuracy</Text>
                          </View>
                          <View style={{ flex: 1, minWidth: 0 }}>
                            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}>
                              <Ionicons name={performanceMeta.icon} size={15} color={performanceMeta.iconColor} />
                              <Text style={{ flex: 1, fontSize: 14.5, lineHeight: 18, fontWeight: '800', color: runnerPrimaryText }}>{resultSummary.headline || '--'}</Text>
                            </View>
                            <Text style={{ marginTop: 8, fontSize: 24, fontWeight: '800', color: runnerPrimaryText }}>{resultSummary.scoreText}</Text>
                            <Text style={{ marginTop: 2, fontSize: 10, fontWeight: '600', color: runnerSecondaryText }}>Score</Text>
                          </View>
                          <View style={{ width: 48, height: 60, alignItems: 'center', justifyContent: 'flex-end', paddingTop: 12 }}>
                            {normalizedMentorTargetSvg ? (
                              <SvgXml xml={normalizedMentorTargetSvg} width={46} height={46} />
                            ) : (
                              <Ionicons name="analytics-outline" size={36} color={performanceMeta.iconColor} />
                            )}
                          </View>
                        </View>
                        <View style={{ flexDirection: 'row', gap: 8, marginTop: 8 }}>
                          {[
                            { icon: 'podium-outline', label: 'Rank', value: resultSummary.rankText },
                            { icon: 'stats-chart-outline', label: 'Percentile', value: resultSummary.percentileText },
                          ].map((chip) => (
                            <View key={chip.label} style={{ flex: 1, height: 32, borderRadius: 12, paddingHorizontal: 10, flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: isLightRunnerTheme ? 'rgba(255,255,255,0.76)' : palette.panelSoft, borderWidth: 1, borderColor: isLightRunnerTheme ? 'rgba(255,255,255,0.7)' : palette.borderStrong }}>
                              <Ionicons name={chip.icon} size={15} color={performanceMeta.badgeText} />
                              <View style={{ flex: 1, minWidth: 0 }}>
                                <Text numberOfLines={1} style={{ fontSize: 9, fontWeight: '700', color: runnerSecondaryText }}>{chip.label}</Text>
                                <Text numberOfLines={1} style={{ marginTop: 1, fontSize: 11, fontWeight: '700', color: runnerPrimaryText }}>{chip.value || '--'}</Text>
                              </View>
                            </View>
                          ))}
                        </View>
                      </LinearGradient>

                      <View style={{ minHeight: 72, borderRadius: 16, backgroundColor: runnerCardBackground, borderWidth: 1, borderColor: runnerCardBorder, flexDirection: 'row', overflow: 'hidden' }}>
                        {[
                          ['Attempted', resultSummary.attempted, '#2563EB', 'document-text-outline'],
                          ['Correct', resultSummary.correct, '#16A34A', 'checkmark-circle-outline'],
                          ['Incorrect', resultSummary.incorrect, '#DC2626', 'close-circle-outline'],
                          ['Unattempted', resultSummary.unattempted, '#64748B', 'remove-circle-outline'],
                        ].map(([label, value, accent, icon], index) => (
                          <View key={label} style={{ flex: 1, minHeight: 72, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 6, paddingVertical: 8, borderRightWidth: index < 3 ? 1 : 0, borderRightColor: runnerCardBorder }}>
                            <View style={{ width: 28, height: 28, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: `${accent}14` }}>
                              <Ionicons name={icon} size={15} color={accent} />
                            </View>
                            <Text numberOfLines={1} style={{ marginTop: 5, fontSize: 9.5, fontWeight: '600', color: runnerSecondaryText }}>{label}</Text>
                            <Text numberOfLines={1} style={{ marginTop: 2, fontSize: 18, fontWeight: '800', color: accent }}>{value}</Text>
                            <Text numberOfLines={1} style={{ marginTop: 1, fontSize: 9, color: palette.muted }}>Questions</Text>
                          </View>
                        ))}
                      </View>

                      <View style={{ minHeight: 170, borderRadius: 18, padding: 10, backgroundColor: runnerCardBackground, borderWidth: 1, borderColor: runnerCardBorder }}>
                        <View style={{ height: 22, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 8 }}>
                          <Text style={{ fontSize: 15.5, fontWeight: '800', color: runnerPrimaryText }}>{resultSummary.performanceTitle || 'Subject Performance'}</Text>
                          {resultSummary.sections.length > 7 ? (
                            <Pressable style={({ pressed }) => [getButtonPressState(pressed)]} onPress={() => setShowAllResultSections((current) => !current)}>
                              <Text style={{ fontSize: 13, fontWeight: '700', color: runnerAccentText }}>{showAllResultSections ? 'Show Less' : 'View All'}</Text>
                            </Pressable>
                          ) : (
                            <Text style={{ fontSize: 13, fontWeight: '700', color: runnerAccentText }}>{resultSummary.sections.length} {resultSummary.mockType === 'topic' ? 'topic' : 'subjects'}</Text>
                          )}
                        </View>
                        {visibleSections.length > 0 ? visibleSections.map((section, index) => {
                          const sectionPercent = Math.round((Number(section.correct || 0) / Math.max(1, Number(section.total || 1))) * 100);
                          const subjectInitials = `${section.name || ''}`.split(' ').map((part) => part[0]).join('').slice(0, 3).toUpperCase() || '--';
                          return (
                            <View key={`${section.name}-${index}`} style={{ minHeight: 19, marginBottom: index === visibleSections.length - 1 ? 0 : 7 }}>
                              <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                                <View style={{ width: 20, height: 20, borderRadius: 10, alignItems: 'center', justifyContent: 'center', backgroundColor: runnerAccentSurface }}>
                                  <Text style={{ fontSize: 8.5, fontWeight: '800', color: runnerAccentText }}>{subjectInitials}</Text>
                                </View>
                                <View style={{ flex: 1, minWidth: 0 }}>
                                  <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 }}>
                                    <Text numberOfLines={1} style={{ flex: 1, fontSize: 12.5, fontWeight: '700', color: runnerPrimaryText }}>{section.name || '--'}</Text>
                                    <Text style={{ fontSize: 12, fontWeight: '800', color: sectionPercent >= 60 ? runnerSuccessText : runnerDangerText }}>{sectionPercent}%</Text>
                                  </View>
                                  <Text numberOfLines={1} style={{ marginTop: 1, fontSize: 11, color: runnerSecondaryText }}>{section.correct} sahi · {section.wrong} galat · {section.unattempted} baki</Text>
                                </View>
                              </View>
                              <View style={{ marginTop: 4, height: 5, borderRadius: 5, overflow: 'hidden', flexDirection: 'row', backgroundColor: runnerMutedBorder }}>
                                <View style={{ width: `${(section.correct / Math.max(1, section.total)) * 100}%`, backgroundColor: '#16A34A' }} />
                                <View style={{ width: `${(section.wrong / Math.max(1, section.total)) * 100}%`, backgroundColor: '#DC2626' }} />
                                <View style={{ width: `${(section.unattempted / Math.max(1, section.total)) * 100}%`, backgroundColor: '#CBD5E1' }} />
                              </View>
                            </View>
                          );
                        }) : (
                          <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center' }}>
                            <Text style={{ fontSize: 12.5, color: runnerSecondaryText }}>--</Text>
                          </View>
                        )}
                      </View>

                      {showSmartInsightsLayout ? (
                        <>
                          <View style={{ minHeight: 150, flexDirection: 'row', gap: 8 }}>
                            <View style={{ flex: 1, borderRadius: 18, padding: 10, backgroundColor: runnerCardBackground, borderWidth: 1, borderColor: runnerCardBorder }}>
                              <View style={{ height: 22, flexDirection: 'row', alignItems: 'center', gap: 6 }}>
                                <Ionicons name="warning-outline" size={15} color={runnerDangerText} />
                                <Text style={{ fontSize: 15, fontWeight: '800', color: runnerPrimaryText }}>Weak Topics</Text>
                              </View>
                              <View style={{ marginTop: 8, gap: 6 }}>
                                {visibleWeakTopics.length > 0 ? visibleWeakTopics.map((topic) => (
                                  <View key={topic.topic_id} style={{ minHeight: 28, borderRadius: 12, paddingHorizontal: 8, paddingVertical: 6, flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: runnerDangerSurface, borderWidth: 1, borderColor: runnerDangerBorder }}>
                                    <View style={{ flex: 1, minWidth: 0 }}>
                                      <Text numberOfLines={1} style={{ fontSize: 12.5, fontWeight: '700', color: runnerPrimaryText }}>{topic.topic_name || '--'}</Text>
                                      <Text numberOfLines={1} style={{ marginTop: 1, fontSize: 10.5, color: runnerSecondaryText }}>{topic.subject_name || '--'}</Text>
                                    </View>
                                    <Ionicons name="close-outline" size={12} color={runnerDangerText} />
                                  </View>
                                )) : (
                                  <View style={{ minHeight: 28, borderRadius: 12, paddingHorizontal: 8, alignItems: 'center', justifyContent: 'center', backgroundColor: runnerMutedSurface, borderWidth: 1, borderColor: runnerMutedBorder }}>
                                    <Text style={{ fontSize: 12.5, color: runnerSecondaryText }}>--</Text>
                                  </View>
                                )}
                              </View>
                              <Pressable style={({ pressed }) => [{ marginTop: 8, height: 22, alignItems: 'center', justifyContent: 'center' }, getButtonPressState(pressed)]} onPress={openWeakPractice}>
                                <Text style={{ fontSize: 10, fontWeight: '700', color: runnerDangerText }}>Practice Weak Areas</Text>
                              </Pressable>
                            </View>

                            <View style={{ flex: 1, borderRadius: 18, padding: 10, backgroundColor: runnerCardBackground, borderWidth: 1, borderColor: runnerCardBorder }}>
                              <View style={{ height: 22, flexDirection: 'row', alignItems: 'center', gap: 6 }}>
                                <Ionicons name="trophy-outline" size={15} color={runnerSuccessText} />
                                <Text style={{ fontSize: 15, fontWeight: '800', color: runnerPrimaryText }}>Strong Topics</Text>
                              </View>
                              <View style={{ marginTop: 8, gap: 6 }}>
                                {visibleStrongTopics.length > 0 ? visibleStrongTopics.map((topic) => (
                                  <View key={topic.topic_id} style={{ minHeight: 28, borderRadius: 12, paddingHorizontal: 8, paddingVertical: 6, flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: runnerSuccessSurface, borderWidth: 1, borderColor: runnerSuccessBorder }}>
                                    <View style={{ flex: 1, minWidth: 0 }}>
                                      <Text numberOfLines={1} style={{ fontSize: 12.5, fontWeight: '700', color: runnerPrimaryText }}>{topic.topic_name || '--'}</Text>
                                      <Text numberOfLines={1} style={{ marginTop: 1, fontSize: 10.5, color: runnerSecondaryText }}>{topic.subject_name || '--'}</Text>
                                    </View>
                                    <Ionicons name="checkmark-outline" size={12} color={runnerSuccessText} />
                                  </View>
                                )) : (
                                  <View style={{ minHeight: 28, borderRadius: 12, paddingHorizontal: 8, alignItems: 'center', justifyContent: 'center', backgroundColor: runnerMutedSurface, borderWidth: 1, borderColor: runnerMutedBorder }}>
                                    <Text style={{ fontSize: 11.5, color: runnerSecondaryText, textAlign: 'center' }}>Strong topics will show after stable evidence.</Text>
                                  </View>
                                )}
                              </View>
                            </View>
                          </View>

                          {totalSmartInsightEntries > 0 ? (
                          <View style={{ borderRadius: 18, padding: 10, backgroundColor: runnerCardBackground, borderWidth: 1, borderColor: runnerCardBorder }}>
                            <View style={{ minHeight: 32, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 }}>
                              <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}>
                                <Ionicons name="sparkles-outline" size={15} color={runnerVioletText} />
                                <Text style={{ fontSize: 15, fontWeight: '800', color: runnerPrimaryText }}>Smart Insights</Text>
                              </View>
                              <Pressable style={({ pressed }) => [{ minHeight: 32, paddingHorizontal: 12, borderRadius: 999, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, backgroundColor: '#F5F3FF', borderWidth: 1, borderColor: '#C4B5FD', opacity: totalSmartInsightEntries > 0 ? 1 : 0.5 }, getButtonPressState(pressed)]} disabled={totalSmartInsightEntries <= 0} onPress={toggleSmartInsights}>
                                <Text style={{ fontSize: 11, fontWeight: '800', color: '#6D28D9' }}>{smartInsightsOpen ? 'Hide Insights' : 'Get Insights'}</Text>
                                <Ionicons name="arrow-forward" size={12} color="#6D28D9" />
                              </Pressable>
                            </View>
                            {smartInsightsOpen ? (
                              <View style={{ marginTop: 8, gap: 6 }}>
                                {smartInsightsAnimating ? (
                                  <Text style={{ fontSize: 11, fontWeight: '700', color: runnerVioletText }}>Preparing your attempt analysis...</Text>
                                ) : null}
                                {(() => {
                                  let revealCursor = 0;

                                          return smartInsightSections.map((section) => {
                                    const start = revealCursor;
                                    const end = start + section.entries.length;
                                    revealCursor = end;
                                    const visibleCount = Math.max(0, Math.min(section.entries.length, smartInsightsVisibleCount - start));

                                    if (visibleCount <= 0) {
                                      return null;
                                    }

                                    return (
                                      <View key={section.key} style={{ borderRadius: 14, paddingHorizontal: 10, paddingVertical: 9, backgroundColor: section.variant === 'trial_showcase' ? runnerCardBackground : runnerVioletSurface, borderWidth: 1, borderColor: section.variant === 'trial_showcase' ? runnerCardBorder : runnerVioletBorder, gap: 8 }}>
                                        <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 }}>
                                          <Text style={{ flex: 1, fontSize: 12.5, fontWeight: '800', color: runnerPrimaryText }}>{section.title}</Text>
                                          {section.variant === 'trial_showcase' ? (
                                            <Text style={{ fontSize: 10, fontWeight: '700', color: runnerVioletText }}>{section.badgeText || ''}</Text>
                                          ) : section.variant === 'single_summary' ? null : (
                                            <Text style={{ fontSize: 10, fontWeight: '700', color: runnerVioletText }}>{visibleCount}/{section.entries.length} ready</Text>
                                          )}
                                        </View>
                                        <View style={{ gap: 8 }}>
                                          {section.entries.slice(0, visibleCount).map((entry) => renderSmartInsightEntry(entry))}
                                        </View>
                                      </View>
                                    );
                                  });
                                })()}
                              </View>
                            ) : null}
                          </View>
                          ) : null}
                        </>
                      ) : showWeakStrongOnlyLayout ? (
                        <>
                          <View style={{ minHeight: 150, flexDirection: 'row', gap: 8 }}>
                            <View style={{ flex: 1, borderRadius: 18, padding: 10, backgroundColor: runnerCardBackground, borderWidth: 1, borderColor: runnerCardBorder }}>
                              <View style={{ height: 22, flexDirection: 'row', alignItems: 'center', gap: 6 }}>
                                <Ionicons name="warning-outline" size={15} color={runnerDangerText} />
                                <Text style={{ fontSize: 15, fontWeight: '800', color: runnerPrimaryText }}>Weak Topics</Text>
                              </View>
                              <View style={{ marginTop: 8, gap: 6 }}>
                                {visibleWeakTopics.length > 0 ? visibleWeakTopics.map((topic) => (
                                  <View key={topic.topic_id} style={{ minHeight: 28, borderRadius: 12, paddingHorizontal: 8, paddingVertical: 6, flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: runnerDangerSurface, borderWidth: 1, borderColor: runnerDangerBorder }}>
                                    <View style={{ flex: 1, minWidth: 0 }}>
                                      <Text numberOfLines={1} style={{ fontSize: 12.5, fontWeight: '700', color: runnerPrimaryText }}>{topic.topic_name || '--'}</Text>
                                      <Text numberOfLines={1} style={{ marginTop: 1, fontSize: 10.5, color: runnerSecondaryText }}>{topic.subject_name || '--'}</Text>
                                    </View>
                                    <Ionicons name="close-outline" size={12} color={runnerDangerText} />
                                  </View>
                                )) : (
                                  <View style={{ minHeight: 28, borderRadius: 12, paddingHorizontal: 8, alignItems: 'center', justifyContent: 'center', backgroundColor: runnerMutedSurface, borderWidth: 1, borderColor: runnerMutedBorder }}>
                                    <Text style={{ fontSize: 12.5, color: runnerSecondaryText }}>--</Text>
                                  </View>
                                )}
                              </View>
                              <Pressable style={({ pressed }) => [{ marginTop: 8, height: 22, alignItems: 'center', justifyContent: 'center' }, getButtonPressState(pressed)]} onPress={openWeakPractice}>
                                <Text style={{ fontSize: 10, fontWeight: '700', color: runnerDangerText }}>Practice Weak Areas</Text>
                              </Pressable>
                            </View>

                            <View style={{ flex: 1, borderRadius: 18, padding: 10, backgroundColor: runnerCardBackground, borderWidth: 1, borderColor: runnerCardBorder }}>
                              <View style={{ height: 22, flexDirection: 'row', alignItems: 'center', gap: 6 }}>
                                <Ionicons name="trophy-outline" size={15} color={runnerSuccessText} />
                                <Text style={{ fontSize: 15, fontWeight: '800', color: runnerPrimaryText }}>Strong Topics</Text>
                              </View>
                              <View style={{ marginTop: 8, gap: 6 }}>
                                {visibleStrongTopics.length > 0 ? visibleStrongTopics.map((topic) => (
                                  <View key={topic.topic_id} style={{ minHeight: 28, borderRadius: 12, paddingHorizontal: 8, paddingVertical: 6, flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: runnerSuccessSurface, borderWidth: 1, borderColor: runnerSuccessBorder }}>
                                    <View style={{ flex: 1, minWidth: 0 }}>
                                      <Text numberOfLines={1} style={{ fontSize: 12.5, fontWeight: '700', color: runnerPrimaryText }}>{topic.topic_name || '--'}</Text>
                                      <Text numberOfLines={1} style={{ marginTop: 1, fontSize: 10.5, color: runnerSecondaryText }}>{topic.subject_name || '--'}</Text>
                                    </View>
                                    <Ionicons name="checkmark-outline" size={12} color={runnerSuccessText} />
                                  </View>
                                )) : (
                                  <View style={{ minHeight: 28, borderRadius: 12, paddingHorizontal: 8, alignItems: 'center', justifyContent: 'center', backgroundColor: runnerMutedSurface, borderWidth: 1, borderColor: runnerMutedBorder }}>
                                    <Text style={{ fontSize: 11.5, color: runnerSecondaryText, textAlign: 'center' }}>Strong topics will show after stable evidence.</Text>
                                  </View>
                                )}
                              </View>
                            </View>
                          </View>
                        </>
                      ) : showTopicMinimalLayout ? null : null}

                      <View style={{ minHeight: 116 }}>
                        <Pressable style={({ pressed }) => [{ height: 42, borderRadius: 12, overflow: 'hidden' }, getButtonPressState(pressed)]} onPress={openWeakPractice}>
                          <LinearGradient colors={['#2563EB', '#1D4ED8']} start={{ x: 0, y: 0.5 }} end={{ x: 1, y: 0.5 }} style={{ flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8 }}>
                            <Ionicons name="play-circle-outline" size={15} color="#FFFFFF" />
                            <Text style={{ fontSize: 13.5, fontWeight: '800', color: '#FFFFFF' }}>Practice Weak Areas</Text>
                          </LinearGradient>
                        </Pressable>
                        <View style={{ flexDirection: 'row', gap: 8, marginTop: 8 }}>
                          <Pressable style={({ pressed }) => [{ flex: 1, height: 36, borderRadius: 10, borderWidth: 1, borderColor: runnerAccentBorder, alignItems: 'center', justifyContent: 'center', flexDirection: 'row', gap: 6, backgroundColor: runnerCardBackground }, getButtonPressState(pressed)]} onPress={() => setSubmittedTab('explanation')}>
                            <Ionicons name="document-text-outline" size={14} color={runnerAccentText} />
                            <Text style={{ fontSize: 12, fontWeight: '700', color: runnerPrimaryText }}>View Solutions</Text>
                          </Pressable>
                          <Pressable style={({ pressed }) => [{ flex: 1, height: 36, borderRadius: 10, borderWidth: 1, borderColor: runnerAccentBorder, alignItems: 'center', justifyContent: 'center', flexDirection: 'row', gap: 6, backgroundColor: runnerCardBackground, opacity: attempt?.can_reattempt === false ? 0.5 : 1 }, getButtonPressState(pressed)]} disabled={attempt?.can_reattempt === false} onPress={onReattempt}>
                            <Ionicons name="refresh-outline" size={14} color={runnerAccentText} />
                            <Text style={{ fontSize: 12, fontWeight: '700', color: runnerPrimaryText }}>{attempt?.can_reattempt === false ? 'Max Attempts Used' : 'Retry Mock'}</Text>
                          </Pressable>
                        </View>
                        <Pressable style={({ pressed }) => [{ marginTop: 8, height: 30, borderRadius: 10, borderWidth: 1, borderColor: runnerAccentBorder, alignItems: 'center', justifyContent: 'center', flexDirection: 'row', gap: 6, backgroundColor: runnerCardBackground }, getButtonPressState(pressed)]} onPress={onClose}>
                          <Text style={{ fontSize: 13, fontWeight: '700', color: runnerPrimaryText }}>Go to Tests</Text>
                          <Ionicons name="chevron-forward" size={12} color={runnerAccentText} />
                        </Pressable>
                      </View>
                    </ScrollView>
                  </>
                );
              })()}
            </View>
          )
        ) : summaryOpen ? (
          <View style={{ flex: 1, paddingTop: 16, paddingHorizontal: 16, paddingBottom: 0 }}>
            <ScrollView style={{ flex: 1 }} contentContainerStyle={{ gap: 14, paddingBottom: 16 }} showsVerticalScrollIndicator={false}>
              <View style={{ borderRadius: 24, padding: 18, backgroundColor: palette.panel, borderWidth: 1, borderColor: palette.borderStrong }}>
                <Text style={{ color: palette.accent, fontSize: 11, fontWeight: '700', textTransform: 'uppercase', letterSpacing: 1.8 }}>Submission Summary</Text>
                <Text style={{ color: palette.textStrong, fontSize: 24, fontWeight: '800', marginTop: 8 }}>{attempt.mock_test?.title || 'Mock Test'}</Text>
                <Text style={{ color: palette.textSoft, fontSize: 14, lineHeight: 22, marginTop: 8 }}>{summaryReason}</Text>
                {requiresAllAnswers && summary.unattempted > 0 ? (
                  <Text style={{ marginTop: 10, fontSize: 14, fontWeight: '700', color: '#ef4444' }}>Answer all remaining questions to submit this diagnostic mock.</Text>
                ) : null}
                {submitLock?.required ? (
                  <Text style={{ marginTop: 10, fontSize: 14, fontWeight: '700', color: submitLocked ? '#d97706' : '#16a34a' }}>
                    {submitLocked ? `Manual submit unlocks in ${formatMockClockNative(submitUnlockRemaining)}.` : submitLock.rule_text}
                  </Text>
                ) : null}
              </View>
              <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 12, justifyContent: 'space-between' }}>
                {[
                  ['Attempted', summary.attempted],
                  ['Marked Review', summary.marked],
                  ['Unattempted', summary.unattempted],
                  ['Time Taken', formatMockClockNative(summary.totalTimeTaken)],
                ].map(([label, value]) => (
                  <View key={label} style={{ width: summaryCardWidth, borderRadius: 18, padding: 14, backgroundColor: palette.panel, borderWidth: 1, borderColor: palette.border }}>
                    <Text style={{ color: palette.textSoft, fontSize: 12 }}>{label}</Text>
                    <Text style={{ color: palette.textStrong, fontSize: 18, fontWeight: '700', marginTop: 6 }}>{value}</Text>
                  </View>
                ))}
              </View>
            </ScrollView>

            <View style={{
              paddingTop: 12,
              paddingBottom: 8,
              borderTopWidth: 1,
              borderTopColor: palette.borderStrong,
              backgroundColor: palette.overlay,
            }}>
              <View style={{ flexDirection: 'row', gap: 12 }}>
                <Pressable style={({ pressed }) => [{ flex: 1, height: 48, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: palette.panelAlt, borderWidth: 1, borderColor: palette.borderStrong, opacity: summaryReason.startsWith('Time is over') || summaryReason.includes('submitted automatically') ? 0.45 : 1 }, getButtonPressState(pressed)]} disabled={summaryReason.startsWith('Time is over') || summaryReason.includes('submitted automatically')} onPress={() => setSummaryOpen(false)}>
                  <Text style={{ color: palette.textStrong, fontSize: 15, fontWeight: '700' }}>Back</Text>
                </Pressable>
                <Pressable style={({ pressed }) => [{ flex: 1, height: 48, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: palette.accent, opacity: submitBlocked ? 0.45 : 1 }, getButtonPressState(pressed)]} disabled={submitBlocked} onPress={() => onSubmit()}>
                  <Text style={{ color: palette.inverse, fontSize: 15, fontWeight: '700' }}>{submitButtonLabel}</Text>
                </Pressable>
              </View>
            </View>
          </View>
        ) : (
          <View style={{ flex: 1, paddingTop: 0, paddingHorizontal: 16, paddingBottom: 0 }}>
            <View style={{ borderBottomLeftRadius: 24, borderBottomRightRadius: 24, borderTopLeftRadius: 0, borderTopRightRadius: 0, paddingHorizontal: 16, paddingTop: 12, paddingBottom: 10, backgroundColor: palette.panel, borderWidth: 1, borderTopWidth: 0, borderColor: palette.borderStrong }}>
              <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 12 }}>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10, flex: 1 }}>
                  <Pressable style={({ pressed }) => [{ height: 40, flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 12, borderRadius: 14, backgroundColor: palette.panelSoft, borderWidth: 1, borderColor: palette.borderStrong }, getButtonPressState(pressed)]} onPress={onPause}>
                    <Ionicons name="pause-circle-outline" size={18} color={palette.textStrong} />
                    <Text style={{ color: palette.textStrong, fontSize: 14, fontWeight: '700' }}>Pause</Text>
                  </Pressable>
                  <View style={{ flex: 1 }}>
                    <Text style={{ color: palette.accent, fontSize: 11, fontWeight: '700', textTransform: 'uppercase', letterSpacing: 1.6 }}>Live Exam</Text>
                    <Text numberOfLines={1} style={{ color: palette.textStrong, fontSize: 14, fontWeight: '700', marginTop: 4 }}>{attempt.mock_test?.title || 'Mock Attempt'}</Text>
                  </View>
                </View>
                <View>
                  <Text style={{ color: palette.textSoft, fontSize: 11, textTransform: 'uppercase', letterSpacing: 1.2 }}>Total Timer</Text>
                  <Text style={{ color: timerColor, fontSize: 22, fontWeight: '800', marginTop: 4 }}>{formatMockClockNative(remainingSeconds)}</Text>
                </View>
              </View>
              {!!warningText && (
                <View style={{ marginTop: 12, borderRadius: 14, paddingHorizontal: 12, paddingVertical: 10, backgroundColor: 'rgba(239,68,68,0.12)', borderWidth: 1, borderColor: 'rgba(239,68,68,0.28)' }}>
                  <Text style={{ color: '#ef4444', fontSize: 13, fontWeight: '700' }}>{warningText}</Text>
                </View>
              )}
              <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 12 }}>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12, flex: 1 }}>
                  <View style={{ width: 46, height: 46, borderRadius: 23, alignItems: 'center', justifyContent: 'center', borderWidth: 1.5, borderColor: hasMockSelectionNative(draftSelections[current?.id] ?? current?.selected_option_id ?? null) ? '#38bdf8' : palette.borderStrong, backgroundColor: hasMockSelectionNative(draftSelections[current?.id] ?? current?.selected_option_id ?? null) ? 'rgba(56,189,248,0.12)' : palette.panelSoft }}>
                    <Text style={{ color: palette.textStrong, fontSize: 15, fontWeight: '800' }}>{index + 1}</Text>
                  </View>
                  <View style={{ flex: 1 }}>
                    <Text style={{ color: palette.textSoft, fontSize: 11, textTransform: 'uppercase', letterSpacing: 1.2 }}>Question {index + 1} of {totalQuestions}</Text>
                  </View>
                </View>
                <View style={{ alignItems: 'flex-end' }}>
                  <Text style={{ color: palette.textSoft, fontSize: 11, textTransform: 'uppercase', letterSpacing: 1.2 }}>Question Timer</Text>
                  <Text style={{ color: palette.textSoft, fontSize: 14, fontWeight: '400', marginTop: 4 }}>{formatMockClockNative(questionSeconds)}</Text>
                </View>
              </View>

            </View>

            <View style={{ flex: 1, marginTop: 10, borderRadius: 24, padding: 14, backgroundColor: palette.panel, borderWidth: 1, borderColor: palette.borderStrong }}>
              <ScrollView style={{ flex: 1, marginTop: 0 }} contentContainerStyle={{ paddingBottom: 12 }} showsVerticalScrollIndicator={false}>
                <View style={{ gap: 4 }}>
                  {getBilingualTextLines(
                    current?.question?.question_text,
                    current?.question?.question_text_en,
                    current?.question?.question_text_hi,
                  ).map((line, lineIndex) => (
                    <Text key={`mock-question-line-${lineIndex}`} style={{ color: lineIndex === 0 ? palette.textStrong : palette.textSoft, fontSize: lineIndex === 0 ? 18 : 16, lineHeight: lineIndex === 0 ? 28 : 24, fontWeight: lineIndex === 0 ? '700' : '500' }}>{line}</Text>
                  ))}
                </View>
                {renderQuestionDiagramNative(current?.question?.diagram, palette, 'mock-question-diagram')}
                <View style={{ marginTop: 16, gap: 12 }}>
                  {(current?.question?.options || []).map((option) => {
                    const selected = isMockOptionSelectedNative(draftSelections[current?.id] ?? current?.selected_option_id ?? null, option.id);
                    return (
                      <Pressable key={option.id} style={({ pressed }) => [{
                        flexDirection: 'row',
                        alignItems: 'center',
                        gap: 10,
                        paddingHorizontal: 14,
                        paddingVertical: 8,
                        borderRadius: 16,
                        borderWidth: 0,
                        backgroundColor: selected ? 'rgba(56,189,248,0.12)' : palette.panelSoft,
                      }, getCardPressState(pressed)]} delayPressIn={0} pressRetentionOffset={12} onPressIn={() => handleSelectOption(option.id)}>
                        <View style={{ width: 24, height: 24, borderRadius: 12, alignItems: 'center', justifyContent: 'center', borderWidth: 0, backgroundColor: selected ? 'rgba(56,189,248,0.16)' : palette.panelAlt }}>
                          <Text style={{ color: palette.textStrong, fontSize: 11, fontWeight: '800', includeFontPadding: false }}>{option.option_key}</Text>
                        </View>
                        <View style={{ flex: 1, gap: 2 }}>
                          {getBilingualTextLines(option.option_text, option.option_text_en, option.option_text_hi).map((line, lineIndex) => (
                            <Text key={`${option.id}-live-line-${lineIndex}`} style={{ color: lineIndex === 0 ? palette.textStrong : palette.textSoft, fontSize: lineIndex === 0 ? 14 : 12.5, lineHeight: lineIndex === 0 ? 18 : 16, textAlignVertical: 'center', includeFontPadding: false }}>{line}</Text>
                          ))}
                        </View>
                      </Pressable>
                    );
                  })}
                </View>
              </ScrollView>
            </View>

            <View style={{
              marginTop: 12,
              paddingTop: 12,
              paddingBottom: 0,
              borderTopWidth: 1,
              borderTopColor: palette.borderStrong,
              backgroundColor: palette.overlay,
            }}>
              <View style={{ flexDirection: 'row', gap: 8 }}>
                <Pressable style={({ pressed }) => [{ flex: 1, height: 46, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: palette.accent }, getButtonPressState(pressed)]} disabled={busy} onPress={() => persistCurrent({ nextAnswerId: isLastQuestion ? null : attempt.answers[index + 1]?.id, markForReview: true, openSummary: isLastQuestion })}>
                  <Text style={{ color: palette.inverse, fontSize: 13, fontWeight: '700' }}>Mark & Next</Text>
                </Pressable>
                <Pressable style={({ pressed }) => [{ flex: 1, height: 46, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: palette.panelAlt, borderWidth: 1, borderColor: palette.borderStrong }, getButtonPressState(pressed)]} disabled={busy} onPress={() => persistCurrent({ clearSelection: true })}>
                  <Text style={{ color: palette.textStrong, fontSize: 13, fontWeight: '700' }}>Clear</Text>
                </Pressable>
                <Pressable style={({ pressed }) => [{ flex: 1, height: 46, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: '#38bdf8', borderWidth: 1, borderColor: 'rgba(56,189,248,0.48)' }, getButtonPressState(pressed)]} disabled={busy} onPress={() => persistCurrent({ nextAnswerId: isLastQuestion ? null : attempt.answers[index + 1]?.id, openSummary: isLastQuestion })}>
                  <Text style={{ color: '#082f49', fontSize: 13, fontWeight: '700' }}>{isLastQuestion ? 'Submit' : 'Save & Next'}</Text>
                </Pressable>
              </View>

              <ScrollView
                ref={stripRef}
                horizontal
                showsHorizontalScrollIndicator={false}
                onLayout={(event) => {
                  stripViewportWidthRef.current = event.nativeEvent.layout.width;
                }}
                onContentSizeChange={(width) => {
                  stripContentWidthRef.current = width;
                }}
                contentContainerStyle={{ gap: 8, paddingTop: 14, paddingBottom: 0 }}
              >
                {(attempt.answers || []).map((answer, answerIndex) => {
                  const state = getMockAttemptStateNative(answer, draftSelections);
                  const isCurrent = answer.id === current?.id;
                  const backgroundColor = state === 'attempted' ? '#38bdf8' : state === 'review' ? '#fb923c' : '#64748b';
                  return (
                    <Pressable key={answer.id} style={({ pressed }) => [{
                      width: isCurrent ? 46 : 40,
                      height: isCurrent ? 46 : 40,
                      borderRadius: isCurrent ? 23 : 20,
                      alignItems: 'center',
                      justifyContent: 'center',
                      borderWidth: 1,
                      borderColor: state === 'unattempted' ? palette.borderStrong : backgroundColor,
                      backgroundColor,
                      opacity: state === 'unattempted' ? 0.6 : 1,
                      transform: [{ scale: isCurrent ? 1.08 : 1 }],
                    }, getButtonPressState(pressed)]} onPress={() => handleNavigate(answer.id)}>
                      <Text style={{ color: state === 'unattempted' ? palette.textStrong : '#0f172a', fontSize: isCurrent ? 14 : 13, fontWeight: '800' }}>{answerIndex + 1}</Text>
                    </Pressable>
                  );
                })}
              </ScrollView>
            </View>
          </View>
        )}
      </SafeAreaView>
    </Modal>
  );
}

function createThemeStyles(palette, theme) {
  return StyleSheet.create({
    safeArea: {
      backgroundColor: palette.appBg,
    },
    authShell: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
    },
    header: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
    },
    iconButton: {
      backgroundColor: palette.panelSoft,
      borderColor: palette.borderStrong,
    },
    badge: {
      backgroundColor: palette.accentSoft,
    },
    badgeText: {
      color: palette.textStrong,
    },
    hero: {
      backgroundColor: palette.accentSoft,
      borderColor: 'rgba(249,115,22,0.24)',
    },
    homeBannerEyebrow: {
      color: palette.accent,
    },
    homeBannerTitle: {
      color: palette.textStrong,
    },
    homeBannerSubtitle: {
      color: palette.textSoft,
    },
    homeBannerVisual: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
    },
    homeBannerVisualGlow: {
      backgroundColor: palette.accentSoft,
    },
    homeBannerVisualScreen: {
      backgroundColor: palette.panelSoft,
      borderColor: palette.border,
    },
    homeBannerVisualBar: {
      backgroundColor: palette.accentSoft,
    },
    homeBannerVisualCard: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
    },
    homeBannerVisualBadge: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
    },
    homeBannerVisualBadgeText: {
      color: palette.accent,
    },
    homeBannerDotActive: {
      backgroundColor: palette.accent,
    },
    homeStatCard: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
    },
    homeStatIconWrap: {
      backgroundColor: palette.accentSoft,
      borderColor: palette.border,
    },
    homeStatLabel: {
      color: palette.textSoft,
    },
    homeStatValue: {
      color: palette.textStrong,
    },
    homeStatGlow: {
      backgroundColor: palette.accentSoft,
    },
    homeStatMiniBar: {
      backgroundColor: palette.accentSoft,
    },
    homeActionCard: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
      shadowColor: palette.textStrong,
    },
    homeActionPanel: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
    },
    homeActionTitle: {
      color: palette.textStrong,
    },
    homeActionSubtitle: {
      color: palette.textSoft,
    },
    homeActionButton: {
      backgroundColor: palette.accent,
    },
    homeActionVisualGlow: {
      backgroundColor: palette.accentSoft,
    },
    homeActionPanelLine: {
      backgroundColor: palette.accentSoft,
    },
    homeSectionTitle: {
      color: palette.textStrong,
    },
    homeCategoryCard: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
      shadowColor: palette.textStrong,
    },
    homeCategoryIconWrap: {
      backgroundColor: palette.accentSoft,
      borderColor: palette.border,
    },
    homeCategoryArtGlow: {
      backgroundColor: palette.accentSoft,
    },
    homeCategoryArtStrip: {
      backgroundColor: palette.accentSoft,
    },
    homeCategoryTitle: {
      color: palette.textStrong,
    },
    homeCategoryStatusActive: {
      color: palette.accent,
      backgroundColor: palette.accentSoft,
    },
    homeCategoryStatusMuted: {
      color: palette.textSoft,
      backgroundColor: palette.panelAlt,
    },
    homeReferralCard: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
      shadowColor: palette.textStrong,
    },
    homeReferralVisualGlow: {
      backgroundColor: palette.accentSoft,
    },
    homeReferralMiniCard: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
    },
    card: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
    },
    metricCard: {
      backgroundColor: palette.panelSoft,
      borderColor: palette.border,
    },
    actionRow: {
      backgroundColor: palette.panelSoft,
      borderColor: palette.border,
    },
    actionIcon: {
      backgroundColor: palette.accentSoft,
    },
    queueItem: {
      backgroundColor: palette.panelSoft,
      borderColor: palette.border,
    },
    progressRow: {
      backgroundColor: palette.panelSoft,
      borderColor: palette.border,
    },
    secondaryButton: {
      backgroundColor: palette.panelAlt,
      borderColor: palette.borderStrong,
    },
    secondaryButtonText: {
      color: palette.textStrong,
    },
    searchInput: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
      color: palette.textStrong,
    },
    mockTypeCard: {
      backgroundColor: palette.panel,
      borderColor: palette.border,
    },
    attemptCard: {
      backgroundColor: palette.panel,
      borderColor: palette.border,
    },
    tabBar: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
    },
    tabLabel: {
      color: palette.muted,
    },
    tabLabelActive: {
      color: palette.inverse,
    },
    modalShell: {
      backgroundColor: palette.overlay,
    },
    questionCard: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
    },
    optionButton: {
      backgroundColor: palette.panelSoft,
      borderColor: palette.border,
    },
    input: {
      backgroundColor: palette.panelSoft,
      borderColor: palette.borderStrong,
      color: palette.textStrong,
    },
    title: {
      color: palette.textStrong,
    },
    mockModeLabel: {
      color: palette.textSoft,
    },
    cardTitle: {
      color: palette.textStrong,
    },
    headerTitle: {
      color: palette.textStrong,
    },
    heroTitle: {
      color: palette.textStrong,
    },
    copy: {
      color: palette.text,
    },
    kicker: {
      color: palette.accent,
    },
    headerSubtitle: {
      color: palette.textSoft,
    },
    metricLabel: {
      color: palette.muted,
    },
    metricValue: {
      color: palette.textStrong,
    },
    actionLabel: {
      color: palette.textStrong,
    },
    queueTitle: {
      color: palette.textStrong,
    },
    queueMeta: {
      color: palette.textSoft,
    },
    questionText: {
      color: palette.textStrong,
    },
    optionLabel: {
      color: palette.textStrong,
    },
    mockTypeTitle: {
      color: palette.textStrong,
    },
    mockTypeSubtitle: {
      color: palette.textSoft,
    },
    sectionTitle: {
      color: palette.muted,
    },
    attemptTitle: {
      color: palette.textStrong,
    },
    attemptMeta: {
      color: palette.textSoft,
    },
    attemptScore: {
      color: palette.textStrong,
    },
    sectionHeaderTitle: {
      color: palette.textStrong,
    },
    backButton: {
      backgroundColor: palette.panelSoft,
      borderColor: palette.borderStrong,
    },
    backButtonText: {
      color: palette.textStrong,
    },
    aiAnalysisButton: {
      backgroundColor: palette.panelAlt,
      borderColor: palette.borderStrong,
    },
    aiAnalysisButtonText: {
      color: palette.textStrong,
    },
    previousAttemptCard: {
      backgroundColor: palette.panel,
      borderColor: palette.border,
    },
    iconBox: {
      backgroundColor: palette.panelSoft,
      borderColor: palette.border,
    },
    previousAttemptTitle: {
      color: palette.textStrong,
    },
    previousAttemptDate: {
      color: palette.textSoft,
    },
    previousAttemptScore: {
      color: palette.textStrong,
    },
    previousAttemptTrend: {
      color: palette.textSoft,
    },
    unifiedTestCard: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
    },
    unifiedCardTitle: {
      color: palette.textStrong,
    },
    unifiedCardMeta: {
      color: palette.textSoft,
    },
    unifiedCardDifficulty: {
      color: palette.textSoft,
    },
    mockCard: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
    },
    mockCardTitle: {
      color: palette.textStrong,
    },
    mockCardMeta: {
      color: palette.textSoft,
    },
    mockCardDifficulty: {
      color: palette.textSoft,
    },
    filterChip: {
      backgroundColor: palette.panel,
      borderColor: palette.border,
    },
    filterChipActive: {
      backgroundColor: palette.panelAlt,
      borderColor: palette.borderStrong,
    },
    filterChipText: {
      color: palette.textSoft,
    },
    filterChipTextActive: {
      color: palette.textStrong,
    },
    groupTitle: {
      color: palette.textStrong,
    },
    subjectItemCard: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
    },
    subjectItemTitle: {
      color: palette.textStrong,
    },
    subjectItemMeta: {
      color: palette.textSoft,
    },
    pyqCard: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
    },
    pyqTitle: {
      color: palette.textStrong,
    },
    pyqSubtitle: {
      color: palette.textSoft,
    },
    toastCard: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
    },
    toastText: {
      color: palette.textStrong,
    },
    infoText: {
      color: palette.textSoft,
    },
    mentorHeader: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
      shadowColor: palette.textStrong,
    },
    mentorLogoBox: {
      backgroundColor: palette.accentSoft,
    },
    mentorLogoText: {
      color: palette.textStrong,
    },
    mentorBrandName: {
      color: palette.textStrong,
    },
    mentorBrandSubtext: {
      color: palette.textSoft,
    },
    mentorIconButton: {
      backgroundColor: palette.panelSoft,
      borderColor: palette.borderStrong,
    },
    mentorAvatar: {
      backgroundColor: palette.panelSoft,
      borderColor: palette.borderStrong,
    },
    mentorAvatarText: {
      color: palette.textStrong,
    },
    mentorScreenTitle: {
      color: palette.textStrong,
    },
    mentorScreenSubtitle: {
      color: palette.textSoft,
    },
    mentorSectionTitle: {
      color: palette.textStrong,
    },
    mentorHeroCard: {
      backgroundColor: theme === 'dark' ? 'rgba(82, 42, 12, 0.92)' : '#fff0df',
      borderColor: palette.borderStrong,
      shadowColor: palette.textStrong,
    },
    mentorHeroBadge: {
      backgroundColor: theme === 'dark' ? 'rgba(255,255,255,0.12)' : 'rgba(255,255,255,0.9)',
    },
    mentorHeroBadgeText: {
      color: theme === 'dark' ? '#ffd7a7' : '#d86c12',
    },
    mentorWhyText: {
      color: theme === 'dark' ? '#ffd7a7' : '#8e4a11',
    },
    mentorHeroTitle: {
      color: theme === 'dark' ? '#fff8ee' : '#4c2500',
    },
    mentorHeroCopy: {
      color: theme === 'dark' ? '#f7dbc1' : '#7a4412',
    },
    mentorHeroHeart: {
      backgroundColor: theme === 'dark' ? 'rgba(255,255,255,0.12)' : 'rgba(255,255,255,0.86)',
      borderColor: palette.border,
    },
    mentorHeroFocus: {
      backgroundColor: theme === 'dark' ? 'rgba(255,255,255,0.08)' : 'rgba(255,255,255,0.84)',
      borderColor: palette.border,
    },
    mentorHeroSubject: {
      color: theme === 'dark' ? '#ffffff' : '#432100',
    },
    mentorHeroTopic: {
      color: theme === 'dark' ? '#f5d6b8' : '#7a4412',
    },
    mentorHeroTag: {
      backgroundColor: theme === 'dark' ? 'rgba(249,115,22,0.18)' : 'rgba(255,170,87,0.22)',
    },
    mentorHeroTagText: {
      color: theme === 'dark' ? '#fff2dd' : '#8a4405',
    },
    mentorHeroMeta: {
      color: theme === 'dark' ? '#f5d6b8' : '#7a4412',
    },
    mentorProgressTrack: {
      backgroundColor: theme === 'dark' ? 'rgba(255,255,255,0.18)' : 'rgba(255,255,255,0.64)',
    },
    mentorProgressFill: {
      backgroundColor: theme === 'dark' ? '#ffb25c' : '#ef7f1a',
    },
    mentorPrimaryButton: {
      backgroundColor: theme === 'dark' ? '#ffb25c' : '#ef7f1a',
    },
    mentorPrimaryButtonText: {
      color: theme === 'dark' ? '#3a1d00' : '#ffffff',
    },
    mentorMiniCard: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
      shadowColor: palette.textStrong,
    },
    mentorMiniEyebrow: {
      color: palette.accent,
    },
    mentorMiniTitle: {
      color: palette.textStrong,
    },
    mentorMiniDesc: {
      color: palette.textSoft,
    },
    mentorMiniMeta: {
      color: palette.textSoft,
    },
    mentorSecondaryButton: {
      backgroundColor: palette.panelAlt,
      borderColor: palette.borderStrong,
    },
    mentorSecondaryButtonText: {
      color: palette.textStrong,
    },
    mentorSubjectCard: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
      shadowColor: palette.textStrong,
    },
    mentorSubjectDot: {
      backgroundColor: palette.accent,
    },
    mentorSubjectTitle: {
      color: palette.textStrong,
    },
    mentorSubjectWeakness: {
      color: palette.textSoft,
    },
    mentorSubjectImprovement: {
      color: palette.textSoft,
    },
    mentorSubjectButton: {
      backgroundColor: palette.panelAlt,
      borderColor: palette.borderStrong,
    },
    mentorSubjectButtonText: {
      color: palette.textStrong,
    },
    mentorDetailBack: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
    },
    mentorDetailBackText: {
      color: palette.textStrong,
    },
    mentorDetailTitle: {
      color: palette.textStrong,
    },
    mentorDetailSubtitle: {
      color: palette.textSoft,
    },
    mentorInsightCard: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
      shadowColor: palette.textStrong,
    },
    mentorInsightTitle: {
      color: palette.textStrong,
    },
    mentorRingTrack: {
      borderColor: palette.borderStrong,
    },
    mentorRingArcPrimary: {
      borderTopColor: palette.accent,
      borderLeftColor: palette.accent,
      borderRightColor: 'transparent',
      borderBottomColor: 'transparent',
    },
    mentorRingArcSecondary: {
      borderBottomColor: palette.accent,
      borderLeftColor: palette.accent,
      borderTopColor: 'transparent',
      borderRightColor: 'transparent',
    },
    mentorRingValue: {
      color: palette.textStrong,
    },
    mentorInsightSubject: {
      color: palette.textStrong,
    },
    mentorInsightText: {
      color: palette.textSoft,
    },
    mentorInsightMeta: {
      color: palette.textSoft,
    },
    mentorMicroCard: {
      backgroundColor: palette.panelSoft,
      borderColor: palette.border,
    },
    mentorTrendPill: {
      backgroundColor: palette.accentSoft,
    },
    mentorTrendPillText: {
      color: palette.accent,
    },
    mentorLineGraphWave: {
      borderColor: palette.accent,
    },
    mentorLineGraphWaveSoft: {
      borderColor: palette.muted,
    },
    mentorMicroValue: {
      color: palette.textStrong,
    },
    mentorWatchIcon: {
      backgroundColor: palette.accentSoft,
      borderColor: palette.border,
    },
    mentorDetailHero: {
      backgroundColor: theme === 'dark' ? 'rgba(82, 42, 12, 0.94)' : '#ffe8cc',
      borderColor: palette.borderStrong,
      shadowColor: palette.textStrong,
    },
    mentorDetailHeroIcon: {
      backgroundColor: theme === 'dark' ? 'rgba(255,255,255,0.14)' : 'rgba(255,255,255,0.92)',
    },
    mentorDetailHeroTitle: {
      color: theme === 'dark' ? '#fff8ee' : '#4c2500',
    },
    mentorDetailHeroSubtitle: {
      color: theme === 'dark' ? '#f7dbc1' : '#7a4412',
    },
    mentorDetailHeroMeta: {
      color: theme === 'dark' ? '#f7dbc1' : '#7a4412',
    },
    mentorDetailHeroButton: {
      backgroundColor: theme === 'dark' ? '#ffb25c' : '#ffffff',
    },
    mentorDetailHeroButtonText: {
      color: theme === 'dark' ? '#3a1d00' : palette.accent,
    },
    mentorDetailActionCard: {
      backgroundColor: palette.panel,
      borderColor: palette.borderStrong,
      shadowColor: palette.textStrong,
    },
    mentorDetailActionIcon: {
      backgroundColor: palette.panelSoft,
      borderColor: palette.border,
    },
    mentorDetailActionTitle: {
      color: palette.textStrong,
    },
    mentorDetailActionDesc: {
      color: palette.textSoft,
    },
    mentorDetailActionMetaText: {
      color: palette.textSoft,
    },
    mentorDetailActionNote: {
      color: palette.textSoft,
    },
    mentorDetailActionButtonCoverage: {
      backgroundColor: '#2557d6',
    },
    mentorDetailActionButtonImprovement: {
      backgroundColor: '#22b95d',
    },
    notice: {
      color: palette.accent,
    },
  });
}

const styles = StyleSheet.create({
  /* Modern Home Styles */
  modernHeroCard: {
    marginHorizontal: 16,
    marginTop: 16,
    marginBottom: 16,
    padding: 20,
    borderRadius: 28,
    borderWidth: 1,
  },
  modernHeroGreeting: {
    fontSize: 28,
    fontWeight: '700',
    lineHeight: 36,
  },
  modernHeroSubtitle: {
    fontSize: 14,
  },
  modernStatsRow: {
    flexDirection: 'row',
    gap: 12,
    marginTop: 16,
  },
  modernStatMini: {
    flex: 1,
    padding: 12,
    borderRadius: 14,
    borderWidth: 1,
  },
  modernStatLabel: {
    fontSize: 11,
    fontWeight: '600',
    textTransform: 'uppercase',
    letterSpacing: 0.5,
  },
  modernStatValue: {
    fontSize: 18,
    fontWeight: '700',
    marginTop: 4,
  },
  modernSectionTitle: {
    fontSize: 14,
    fontWeight: '700',
    textTransform: 'uppercase',
    letterSpacing: 0.8,
    marginHorizontal: 16,
  },
  modernActionCard: {
    marginHorizontal: 16,
    marginBottom: 12,
    padding: 18,
    borderRadius: 20,
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    shadowOpacity: 0.15,
    shadowRadius: 12,
    shadowOffset: { width: 0, height: 6 },
    elevation: 4,
  },
  modernActionTitle: {
    fontSize: 16,
    fontWeight: '700',
  },
  modernActionSubtext: {
    fontSize: 13,
    marginTop: 2,
  },
  modernRecommendCard: {
    marginHorizontal: 16,
    marginBottom: 16,
    marginTop: 12,
    padding: 16,
    borderRadius: 20,
    borderWidth: 1,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
  },
  modernRecommendIcon: {
    width: 48,
    height: 48,
    borderRadius: 16,
    backgroundColor: 'rgba(34,197,94,0.2)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  modernRecommendTitle: {
    fontSize: 15,
    fontWeight: '700',
  },
  modernRecommendText: {
    fontSize: 13,
    marginTop: 4,
    lineHeight: 18,
  },
  modernReferralCard: {
    marginHorizontal: 16,
    marginBottom: 24,
    padding: 16,
    borderRadius: 20,
    borderWidth: 1,
  },
  modernReferralTitle: {
    fontSize: 15,
    fontWeight: '700',
  },
  modernReferralText: {
    fontSize: 13,
    marginTop: 4,
  },
  modernReferralButton: {
    marginTop: 12,
    paddingHorizontal: 16,
    paddingVertical: 10,
    borderRadius: 10,
    alignItems: 'center',
  },
  modernReferralButtonText: {
    color: '#ffffff',
    fontSize: 13,
    fontWeight: '600',
  },

  mentorRevampScreen: {
    gap: 24,
  },
  mentorRevampHeader: {
    marginHorizontal: -16,
    marginTop: -16,
    paddingHorizontal: 16,
    paddingTop: 16,
    paddingBottom: 24,
    backgroundColor: '#311A8B',
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'flex-start',
    overflow: 'hidden',
    position: 'relative',
  },
  mentorRevampHeaderGlowPrimary: {
    position: 'absolute',
    width: 160,
    height: 160,
    borderRadius: 80,
    backgroundColor: 'rgba(255,255,255,0.08)',
    top: -48,
    left: -38,
  },
  mentorRevampHeaderGlowSecondary: {
    position: 'absolute',
    width: 168,
    height: 168,
    borderRadius: 84,
    backgroundColor: 'rgba(124,58,237,0.18)',
    top: -34,
    right: -40,
  },
  mentorRevampHeaderRobotOrb: {
    position: 'absolute',
    width: 144,
    height: 144,
    borderRadius: 72,
    backgroundColor: 'rgba(124,58,237,0.34)',
    top: -18,
    right: -26,
  },
  mentorRevampHeaderCopy: {
    flex: 1,
    paddingRight: 18,
    zIndex: 1,
  },
  mentorRevampHeaderTitle: {
    color: '#FFFFFF',
    fontSize: 31,
    fontWeight: '800',
    lineHeight: 35,
  },
  mentorRevampHeaderSubtitle: {
    marginTop: 8,
    color: 'rgba(255,255,255,0.88)',
    fontSize: 15,
    lineHeight: 21,
    maxWidth: 220,
  },
  mentorRevampRobotWrap: {
    width: 112,
    height: 112,
    alignItems: 'center',
    justifyContent: 'center',
    zIndex: 1,
  },
  mentorRevampRobotBadge: {
    width: 66,
    height: 66,
    borderRadius: 20,
    backgroundColor: 'rgba(255,255,255,0.14)',
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.16)',
    alignItems: 'center',
    justifyContent: 'center',
    zIndex: 1,
  },
  mentorRevampRobotGlyph: {
    width: 34,
    height: 34,
    alignItems: 'center',
    justifyContent: 'flex-end',
    position: 'relative',
  },
  mentorRevampRobotAntennaStem: {
    position: 'absolute',
    top: 1,
    width: 4,
    height: 8,
    borderRadius: 999,
    backgroundColor: '#FFFFFF',
  },
  mentorRevampRobotAntennaDot: {
    position: 'absolute',
    top: -1,
    width: 8,
    height: 8,
    borderRadius: 999,
    backgroundColor: '#FFFFFF',
  },
  mentorRevampRobotHead: {
    width: 30,
    height: 20,
    borderRadius: 8,
    borderWidth: 3,
    borderColor: '#FFFFFF',
    alignItems: 'center',
    justifyContent: 'center',
    position: 'relative',
  },
  mentorRevampRobotEarLeft: {
    position: 'absolute',
    left: -6,
    width: 5,
    height: 8,
    borderRadius: 4,
    backgroundColor: '#FFFFFF',
  },
  mentorRevampRobotEarRight: {
    position: 'absolute',
    right: -6,
    width: 5,
    height: 8,
    borderRadius: 4,
    backgroundColor: '#FFFFFF',
  },
  mentorRevampRobotEyeRow: {
    flexDirection: 'row',
    gap: 6,
    marginTop: 1,
  },
  mentorRevampRobotEye: {
    width: 4,
    height: 4,
    borderRadius: 999,
    backgroundColor: '#FFFFFF',
  },
  mentorRevampRobotSmile: {
    marginTop: 4,
    width: 12,
    height: 3,
    borderRadius: 999,
    backgroundColor: '#FFFFFF',
  },
  mentorRevampCard: {
    borderRadius: 16,
    borderWidth: 1,
    borderColor: '#E2E8F0',
    backgroundColor: '#FFFFFF',
    padding: 20,
    shadowColor: '#2C3E78',
    shadowOpacity: 0.08,
    shadowRadius: 24,
    shadowOffset: { width: 0, height: 10 },
    elevation: 3,
  },
  mentorRevampAiBadge: {
    alignSelf: 'flex-start',
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    paddingHorizontal: 14,
    paddingVertical: 9,
    borderRadius: 20,
    backgroundColor: '#311A8B',
  },
  mentorRevampAiBadgeText: {
    color: '#FFFFFF',
    fontSize: 14,
    fontWeight: '800',
  },
  mentorRevampPrimaryTop: {
    marginTop: 16,
    flexDirection: 'row',
    justifyContent: 'space-between',
    gap: 8,
    alignItems: 'flex-start',
  },
  mentorRevampPrimaryLeft: {
    flex: 1,
    flexDirection: 'row',
    gap: 14,
  },
  mentorRevampBookCircle: {
    width: 82,
    height: 82,
    borderRadius: 41,
    backgroundColor: '#F1ECFF',
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorRevampPrimaryInfo: {
    flex: 1,
    paddingTop: 4,
  },
  mentorRevampPrimarySubject: {
    fontSize: 18,
    fontWeight: '800',
    lineHeight: 24,
  },
  mentorRevampPrimaryTopic: {
    fontSize: 18,
    fontWeight: '800',
    lineHeight: 24,
  },
  mentorRevampWeakTag: {
    marginTop: 10,
    alignSelf: 'flex-start',
    paddingHorizontal: 12,
    paddingVertical: 6,
    borderRadius: 12,
    backgroundColor: '#FFE5EC',
  },
  mentorRevampWeakTagText: {
    color: '#DF4D79',
    fontSize: 12,
    fontWeight: '800',
  },
  mentorRevampMetaRow: {
    marginTop: 12,
    flexDirection: 'row',
    alignItems: 'center',
    flexWrap: 'wrap',
    gap: 10,
  },
  mentorRevampMetaInline: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 5,
  },
  mentorRevampMetaText: {
    color: '#6D7485',
    fontSize: 12,
    lineHeight: 18,
  },
  mentorRevampMetaDot: {
    width: 5,
    height: 5,
    borderRadius: 999,
    backgroundColor: '#C6CEDE',
  },
  mentorRevampTargetArt: {
    width: 150,
    height: 138,
    alignItems: 'center',
    justifyContent: 'center',
    position: 'relative',
    marginTop: 4,
  },
  mentorRevampTargetShadow: {
    position: 'absolute',
    width: 96,
    height: 14,
    borderRadius: 999,
    backgroundColor: 'rgba(201,187,255,0.42)',
    bottom: 10,
    right: 2,
  },
  mentorRevampTargetRingOuter: {
    position: 'absolute',
    width: 112,
    height: 112,
    borderRadius: 56,
    borderWidth: 16,
    borderColor: '#4A2CFF',
    right: 4,
    top: 6,
  },
  mentorRevampTargetRingMid: {
    position: 'absolute',
    width: 82,
    height: 82,
    borderRadius: 41,
    borderWidth: 14,
    borderColor: '#8B6BFF',
    right: 19,
    top: 21,
  },
  mentorRevampTargetRingInner: {
    position: 'absolute',
    width: 44,
    height: 44,
    borderRadius: 22,
    borderWidth: 10,
    borderColor: '#4A2CFF',
    right: 38,
    top: 40,
  },
  mentorRevampTargetCenter: {
    width: 12,
    height: 12,
    borderRadius: 6,
    backgroundColor: '#3119D7',
    position: 'absolute',
    right: 54,
    top: 56,
  },
  mentorRevampTargetClipboard: {
    position: 'absolute',
    left: 28,
    bottom: 22,
    width: 56,
    height: 70,
    borderRadius: 18,
    backgroundColor: '#FFFFFF',
    borderWidth: 3,
    borderColor: '#7B5CFF',
    paddingTop: 12,
    paddingHorizontal: 10,
  },
  mentorRevampTargetClipTop: {
    position: 'absolute',
    top: -4,
    left: 14,
    width: 24,
    height: 8,
    borderRadius: 4,
    backgroundColor: '#A997FF',
  },
  mentorRevampTargetClipLineStrong: {
    height: 3,
    borderRadius: 999,
    backgroundColor: '#4A2CFF',
    marginBottom: 8,
  },
  mentorRevampTargetClipRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    marginBottom: 7,
  },
  mentorRevampTargetClipDotStrong: {
    width: 7,
    height: 7,
    borderRadius: 999,
    backgroundColor: '#4A2CFF',
  },
  mentorRevampTargetClipDotSoft: {
    width: 7,
    height: 7,
    borderRadius: 999,
    backgroundColor: '#BFC5EB',
  },
  mentorRevampTargetClipLineSoft: {
    flex: 1,
    height: 3,
    borderRadius: 999,
    backgroundColor: '#D7D9EF',
  },
  mentorRevampTargetClipLineSoftShort: {
    width: 16,
    height: 3,
    borderRadius: 999,
    backgroundColor: '#D7D9EF',
  },
  mentorRevampTargetArrowShaft: {
    position: 'absolute',
    width: 82,
    height: 5,
    borderRadius: 999,
    backgroundColor: '#22108C',
    right: 14,
    top: 22,
    transform: [{ rotate: '-48deg' }],
  },
  mentorRevampTargetArrowHead: {
    position: 'absolute',
    width: 0,
    height: 0,
    borderTopWidth: 10,
    borderBottomWidth: 10,
    borderLeftWidth: 16,
    borderTopColor: 'transparent',
    borderBottomColor: 'transparent',
    borderLeftColor: '#22108C',
    right: 1,
    top: 4,
    transform: [{ rotate: '-48deg' }],
  },
  mentorRevampTargetArrowFeatherTop: {
    position: 'absolute',
    width: 18,
    height: 4,
    borderRadius: 999,
    backgroundColor: '#22108C',
    right: 60,
    top: 28,
    transform: [{ rotate: '-112deg' }],
  },
  mentorRevampTargetArrowFeatherBottom: {
    position: 'absolute',
    width: 18,
    height: 4,
    borderRadius: 999,
    backgroundColor: '#22108C',
    right: 50,
    top: 40,
    transform: [{ rotate: '-18deg' }],
  },
  mentorRevampProgressWrap: {
    marginTop: 14,
  },
  mentorRevampProgressHead: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginBottom: 8,
  },
  mentorRevampProgressLabel: {
    fontSize: 14,
    fontWeight: '600',
  },
  mentorRevampProgressValue: {
    color: '#4A2CFF',
    fontSize: 17,
    fontWeight: '800',
  },
  mentorRevampProgressTrack: {
    width: '100%',
    height: 8,
    borderRadius: 999,
    backgroundColor: '#E7EAF2',
    overflow: 'hidden',
  },
  mentorRevampProgressFill: {
    height: '100%',
    borderRadius: 999,
    backgroundColor: '#4A2CFF',
  },
  mentorRevampPrimaryButton: {
    marginTop: 16,
    minHeight: 48,
    borderRadius: 12,
    backgroundColor: '#311A8B',
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 10,
  },
  mentorRevampPrimaryButtonText: {
    color: '#FFFFFF',
    fontSize: 14,
    fontWeight: '700',
  },
  mentorRevampDisabledButton: {
    opacity: 0.45,
  },
  mentorRevampSmartCard: {
    borderRadius: 16,
    borderWidth: 1,
    borderColor: '#E2E8F0',
    backgroundColor: '#F8FBFF',
    padding: 20,
    shadowColor: '#2C3E78',
    shadowOpacity: 0.08,
    shadowRadius: 24,
    shadowOffset: { width: 0, height: 10 },
    elevation: 3,
  },
  mentorRevampSmartHead: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
  },
  mentorRevampSmartTitleWrap: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    flex: 1,
  },
  mentorRevampSmartIconCircle: {
    width: 54,
    height: 54,
    borderRadius: 27,
    backgroundColor: '#EAF2FF',
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorRevampSmartGoalCircle: {
    width: 56,
    height: 56,
    borderRadius: 28,
    backgroundColor: '#EAF2FF',
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorRevampGoalGlyph: {
    width: 34,
    height: 34,
    alignItems: 'center',
    justifyContent: 'center',
    position: 'relative',
  },
  mentorRevampGoalOuter: {
    position: 'absolute',
    width: 28,
    height: 28,
    borderRadius: 14,
    borderWidth: 3,
    borderColor: '#1766FF',
  },
  mentorRevampGoalInner: {
    position: 'absolute',
    width: 18,
    height: 18,
    borderRadius: 9,
    borderWidth: 3,
    borderColor: '#9DC2FF',
  },
  mentorRevampGoalCenter: {
    width: 6,
    height: 6,
    borderRadius: 999,
    backgroundColor: '#1766FF',
  },
  mentorRevampGoalArrowShaft: {
    position: 'absolute',
    width: 18,
    height: 3,
    borderRadius: 999,
    backgroundColor: '#1766FF',
    right: 3,
    top: 6,
    transform: [{ rotate: '-36deg' }],
  },
  mentorRevampGoalArrowHead: {
    position: 'absolute',
    width: 0,
    height: 0,
    borderTopWidth: 5,
    borderBottomWidth: 5,
    borderLeftWidth: 8,
    borderTopColor: 'transparent',
    borderBottomColor: 'transparent',
    borderLeftColor: '#1766FF',
    right: -2,
    top: 2,
    transform: [{ rotate: '-36deg' }],
  },
  mentorRevampSmartTitle: {
    fontSize: 18,
    fontWeight: '800',
  },
  mentorRevampMetricsGrid: {
    marginTop: 14,
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 10,
  },
  mentorRevampMetricCard: {
    width: '23%',
    minWidth: 76,
    minHeight: 112,
    borderRadius: 12,
    borderWidth: 1,
    borderColor: '#E2E8F0',
    backgroundColor: '#FFFFFF',
    paddingVertical: 12,
    paddingHorizontal: 8,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorRevampMetricIconCircle: {
    width: 44,
    height: 44,
    borderRadius: 22,
    backgroundColor: '#EEF5FF',
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 8,
  },
  mentorRevampMetricLabel: {
    minHeight: 30,
    color: '#6D7485',
    fontSize: 12,
    fontWeight: '600',
    textAlign: 'center',
    lineHeight: 15,
  },
  mentorRevampMetricValue: {
    marginTop: 4,
    color: '#1D2538',
    fontSize: 24,
    fontWeight: '800',
  },
  mentorRevampBoostCard: {
    width: '23%',
    minWidth: 76,
    minHeight: 112,
    borderRadius: 12,
    backgroundColor: '#3B82F6',
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 8,
  },
  mentorRevampBoostText: {
    color: '#FFFFFF',
    fontSize: 14,
    fontWeight: '700',
    textAlign: 'center',
    lineHeight: 18,
  },
  mentorRevampDualGrid: {
    flexDirection: 'row',
    gap: 12,
    alignItems: 'stretch',
  },
  mentorRevampRecommendationCard: {
    flex: 1,
    minHeight: 360,
    borderRadius: 16,
    borderWidth: 1,
    padding: 20,
    shadowColor: '#2C3E78',
    shadowOpacity: 0.08,
    shadowRadius: 22,
    shadowOffset: { width: 0, height: 8 },
    elevation: 2,
  },
  mentorRevampRecommendationBadge: {
    alignSelf: 'flex-start',
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    borderRadius: 20,
    paddingHorizontal: 10,
    paddingVertical: 8,
  },
  mentorRevampRecommendationBadgeText: {
    fontSize: 12,
    fontWeight: '800',
  },
  mentorRevampRecommendationTitleRow: {
    marginTop: 12,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
  },
  mentorRevampRecommendationIconCircle: {
    width: 50,
    height: 50,
    borderRadius: 25,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorRevampRecommendationTitle: {
    flex: 1,
    fontSize: 20,
    fontWeight: '800',
    lineHeight: 24,
  },
  mentorRevampTopicsList: {
    marginTop: 14,
    gap: 8,
  },
  mentorRevampTopicRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 8,
  },
  mentorRevampTopicBullet: {
    width: 7,
    height: 7,
    borderRadius: 999,
    marginTop: 7,
  },
  mentorRevampTopicText: {
    flex: 1,
    fontSize: 14,
    lineHeight: 20,
  },
  mentorRevampDivider: {
    height: 1,
    marginVertical: 12,
  },
  mentorRevampStatsStack: {
    gap: 8,
  },
  mentorRevampStatLine: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
  },
  mentorRevampStatLineText: {
    fontSize: 14,
    lineHeight: 18,
  },
  mentorRevampRecommendationButton: {
    marginTop: 'auto',
    minHeight: 48,
    borderRadius: 12,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 10,
  },
  mentorRevampRecommendationButtonText: {
    fontSize: 14,
    fontWeight: '700',
  },
  mentorRevampEmptyState: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 8,
    position: 'relative',
  },
  mentorRevampEmptyDots: {
    position: 'absolute',
    width: 94,
    height: 94,
    borderRadius: 47,
    borderWidth: 8,
    borderColor: '#D8F1E1',
    borderStyle: 'dotted',
    opacity: 0.8,
  },
  mentorRevampEmptyCheckCircle: {
    width: 82,
    height: 82,
    borderRadius: 41,
    backgroundColor: '#EBFFF2',
    borderWidth: 2,
    borderColor: '#12A24A',
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 14,
  },
  mentorRevampEmptyTitle: {
    color: '#0D8C3E',
    fontSize: 20,
    fontWeight: '800',
    lineHeight: 25,
    textAlign: 'center',
  },
  mentorRevampEmptyText: {
    marginTop: 8,
    fontSize: 14,
    lineHeight: 20,
    textAlign: 'center',
  },
  mentorRevampSubjectSection: {
    marginBottom: 8,
  },
  mentorRevampSubjectHeading: {
    marginBottom: 12,
    fontSize: 20,
    fontWeight: '800',
  },
  mentorRevampSubjectGrid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 12,
  },
  mentorRevampSubjectCard: {
    width: '48%',
    minHeight: 148,
    borderRadius: 16,
    borderWidth: 1,
    padding: 14,
    shadowColor: '#2C3E78',
    shadowOpacity: 0.08,
    shadowRadius: 18,
    shadowOffset: { width: 0, height: 8 },
    elevation: 2,
  },
  mentorRevampSubjectIconCircle: {
    width: 56,
    height: 56,
    borderRadius: 28,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 12,
  },
  mentorRevampSubjectLetter: {
    fontSize: 23,
    fontWeight: '800',
    lineHeight: 24,
  },
  mentorRevampSubjectLetterWide: {
    fontSize: 16,
    lineHeight: 18,
    letterSpacing: 0.4,
  },
  mentorRevampSubjectTitle: {
    minHeight: 44,
    fontSize: 16,
    fontWeight: '700',
    lineHeight: 20,
  },
  mentorRevampSubjectMetaRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 6,
    marginTop: 8,
  },
  mentorRevampSubjectMetaPill: {
    minHeight: 26,
    paddingHorizontal: 10,
    borderRadius: 999,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorRevampSubjectMetaText: {
    fontSize: 11,
    fontWeight: '700',
  },
  mentorRevampSubjectStudyText: {
    marginTop: 8,
    fontSize: 12,
    lineHeight: 16,
  },
  mentorRevampSubjectButton: {
    marginTop: 'auto',
    minHeight: 44,
    borderRadius: 12,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorRevampSubjectButtonText: {
    fontSize: 14,
    fontWeight: '700',
  },
  mentorCompactScreen: {
    gap: 0,
  },
  mentorCompactContent: {
    paddingTop: 8,
    gap: 8,
  },
  mentorCompactHeroShell: {
    gap: 4,
  },
  mentorCompactHeroTrack: {
    gap: 8,
  },
  mentorCompactHeroCard: {
    borderRadius: 20,
    borderWidth: 1,
    padding: 12,
    overflow: 'hidden',
    shadowOpacity: 0.06,
    shadowRadius: 12,
    shadowOffset: { width: 0, height: 4 },
    elevation: 2,
  },
  mentorCompactHeroBody: {
    flex: 1,
    position: 'relative',
  },
  mentorCompactHeroBadgeRow: {
    position: 'absolute',
    top: 0,
    right: 0,
    zIndex: 2,
  },
  mentorCompactHeroBadge: {
    minHeight: 26,
    borderRadius: 999,
    backgroundColor: '#10B981',
    paddingHorizontal: 8,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 5,
  },
  mentorCompactHeroBadgeText: {
    color: '#FFFFFF',
    fontSize: 10,
    fontWeight: '800',
  },
  mentorCompactHeroTopRow: {
    marginTop: 0,
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 6,
  },
  mentorCompactHeroLeft: {
    flex: 1,
    minWidth: 0,
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 8,
  },
  mentorCompactHeroIconBox: {
    width: 34,
    height: 34,
    borderRadius: 12,
    alignItems: 'center',
    justifyContent: 'center',
    flexShrink: 0,
  },
  mentorCompactHeroCopy: {
    flex: 1,
    minWidth: 0,
  },
  mentorCompactHeroTitle: {
    fontSize: 17,
    fontWeight: '800',
    lineHeight: 20,
  },
  mentorCompactHeroSubtitle: {
    marginTop: 2,
    fontSize: 11,
    lineHeight: 14,
  },
  mentorCompactHeroChipRow: {
    flexDirection: 'row',
    flexWrap: 'nowrap',
    gap: 4,
    marginTop: 5,
  },
  mentorCompactHeroChip: {
    minHeight: 22,
    borderRadius: 999,
    paddingHorizontal: 7,
    borderWidth: 1,
    borderColor: 'transparent',
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorCompactHeroWeakChip: {
    flexShrink: 1,
    maxWidth: '64%',
  },
  mentorCompactHeroCountChip: {
    flexShrink: 0,
    maxWidth: '34%',
  },
  mentorCompactHeroChipText: {
    fontSize: 9,
    fontWeight: '700',
  },
  mentorCompactHeroWeakChipText: {
    fontSize: 9,
    fontWeight: '800',
    color: '#BE185D',
  },
  mentorCompactHeroArtWrap: {
    width: 64,
    alignItems: 'flex-end',
    justifyContent: 'flex-start',
    flexShrink: 0,
  },
  mentorCompactHeroArtContainer: {
    width: 64,
    height: 64,
    marginTop: 0,
    justifyContent: 'flex-start',
  },
  mentorCompactHeroDescription: {
    marginTop: 6,
    fontSize: 11,
    lineHeight: 14,
  },
  mentorCompactHeroFooter: {
    marginTop: 6,
    gap: 6,
  },
  mentorCompactHeroProgressRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
  },
  mentorCompactHeroProgressHead: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 8,
  },
  mentorCompactHeroProgressLabel: {
    fontSize: 10,
    fontWeight: '600',
    flexShrink: 0,
  },
  mentorCompactHeroProgressValue: {
    fontSize: 10,
    fontWeight: '800',
    color: '#047857',
    flexShrink: 0,
  },
  mentorCompactHeroProgressTrack: {
    flex: 1,
    height: 5,
    borderRadius: 999,
    overflow: 'hidden',
  },
  mentorCompactHeroProgressCaption: {
    marginTop: 4,
    fontSize: 10,
    fontWeight: '500',
  },
  mentorCompactHeroProgressFill: {
    height: '100%',
    borderRadius: 999,
    backgroundColor: '#10B981',
  },
  mentorCompactHeroButton: {
    height: 36,
    borderRadius: 12,
    backgroundColor: '#047857',
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorCompactHeroButtonText: {
    color: '#FFFFFF',
    fontSize: 13,
    fontWeight: '800',
  },
  mentorCompactHeroDots: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
  },
  mentorCompactHeroDot: {
    width: 5,
    height: 5,
    borderRadius: 999,
  },
  mentorCompactHeroDotActive: {
    width: 8,
    backgroundColor: '#10B981',
  },
  mentorCompactSmartCard: {
    borderRadius: 18,
    borderWidth: 1,
    padding: 10,
    overflow: 'hidden',
    shadowOpacity: 0.05,
    shadowRadius: 10,
    shadowOffset: { width: 0, height: 4 },
    elevation: 2,
  },
  mentorCompactSmartHeader: {
    height: 24,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 8,
  },
  mentorCompactSmartTitle: {
    flex: 1,
    fontSize: 15,
    fontWeight: '800',
    lineHeight: 18,
  },
  mentorCompactSmartSubtitle: {
    marginTop: 6,
    fontSize: 11,
    lineHeight: 14,
    fontWeight: '600',
  },
  mentorCompactSmartChip: {
    minHeight: 22,
    borderRadius: 999,
    borderWidth: 1,
    paddingHorizontal: 8,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorCompactSmartChipText: {
    fontSize: 10,
    fontWeight: '700',
  },
  mentorCompactMetricsRow: {
    marginTop: 8,
    flexDirection: 'row',
    alignItems: 'stretch',
    gap: 6,
  },
  mentorCompactMetricCard: {
    flex: 1,
    minWidth: 0,
    height: 70,
    borderRadius: 12,
    borderWidth: 1,
    paddingHorizontal: 4,
    paddingTop: 6,
    paddingBottom: 5,
    alignItems: 'center',
    justifyContent: 'flex-start',
  },
  mentorCompactMetricIconCircle: {
    width: 20,
    height: 20,
    borderRadius: 10,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 0.3,
  },
  mentorCompactMetricLabel: {
    minHeight: 0,
    marginBottom: 0.3,
    fontSize: 8.5,
    lineHeight: 9,
    fontWeight: '700',
    textAlign: 'center',
  },
  mentorCompactMetricValue: {
    marginBottom: 0.3,
    fontSize: 17,
    lineHeight: 19,
    fontWeight: '800',
  },
  mentorCompactMetricSubtext: {
    fontSize: 8,
    lineHeight: 10,
    fontWeight: '600',
  },
  mentorCompactBoostCard: {
    width: 70,
    height: 70,
    borderRadius: 14,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 4,
  },
  mentorCompactBoostText: {
    color: '#FFFFFF',
    fontSize: 12,
    lineHeight: 14,
    fontWeight: '800',
    textAlign: 'center',
  },
  mentorCompactCoverageRow: {
    flexDirection: 'row',
    alignItems: 'stretch',
    gap: 8,
  },
  mentorCompactRecommendationCard: {
    flex: 1,
    borderRadius: 18,
    borderWidth: 1,
    padding: 9,
    overflow: 'hidden',
    justifyContent: 'space-between',
    shadowColor: '#2C3E78',
    shadowOpacity: 0.05,
    shadowRadius: 10,
    shadowOffset: { width: 0, height: 4 },
    elevation: 2,
  },
  mentorCompactRecommendationCardEmpty: {
    justifyContent: 'flex-start',
  },
  mentorCompactRecommendationTopRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 4,
  },
  mentorCompactRecommendationBadge: {
    minHeight: 18,
    borderRadius: 999,
    paddingHorizontal: 6,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorCompactRecommendationBadgeText: {
    fontSize: 8.5,
    fontWeight: '800',
  },
  mentorCompactRecommendationIconCircle: {
    width: 24,
    height: 24,
    borderRadius: 12,
    alignItems: 'center',
    justifyContent: 'center',
    flexShrink: 0,
  },
  mentorCompactRecommendationTitle: {
    marginTop: 3,
    fontSize: 13,
    fontWeight: '800',
    lineHeight: 15,
  },
  mentorCompactRecommendationTopicList: {
    marginTop: 3,
    gap: 1,
  },
  mentorCompactRecommendationTopicRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
  },
  mentorCompactRecommendationTopicBullet: {
    width: 5,
    height: 5,
    borderRadius: 999,
  },
  mentorCompactRecommendationTopicText: {
    flex: 1,
    fontSize: 9.5,
    lineHeight: 11,
  },
  mentorCompactRecommendationEmptyText: {
    marginTop: 5,
    fontSize: 9.5,
    lineHeight: 12,
  },
  mentorCompactRecommendationMeta: {
    marginTop: 3,
    fontSize: 8.5,
    lineHeight: 10,
    fontWeight: '600',
  },
  mentorCompactRecommendationButton: {
    marginTop: 4,
    height: 24,
    borderRadius: 10,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 4,
  },
  mentorCompactRecommendationButtonText: {
    fontSize: 10,
    fontWeight: '800',
  },
  mentorCompactSubjectSection: {
    gap: 6,
  },
  mentorCompactSubjectHeader: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorCompactSubjectHeaderTitle: {
    fontSize: 16,
    fontWeight: '800',
    lineHeight: 18,
  },
  mentorCompactSubjectGrid: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    flexWrap: 'wrap',
    justifyContent: 'flex-start',
  },
  mentorCompactSubjectCard: {
    borderRadius: 16,
    borderWidth: 1,
    paddingTop: 9,
    paddingBottom: 0.5,
    paddingHorizontal: 7,
    marginBottom: 8,
    shadowColor: '#2C3E78',
    shadowOpacity: 0.04,
    shadowRadius: 8,
    shadowOffset: { width: 0, height: 4 },
    elevation: 1,
  },
  mentorCompactSubjectTopRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 6,
  },
  mentorCompactSubjectIconCircle: {
    width: 24,
    height: 24,
    borderRadius: 12,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorCompactSubjectLetter: {
    fontSize: 13,
    fontWeight: '800',
    lineHeight: 14,
  },
  mentorCompactSubjectLetterWide: {
    fontSize: 10,
    lineHeight: 11,
  },
  mentorCompactSubjectReadyBadge: {
    minHeight: 18,
    borderRadius: 999,
    borderWidth: 1,
    paddingHorizontal: 6,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorCompactSubjectReadyText: {
    fontSize: 9,
    fontWeight: '800',
  },
  mentorCompactSubjectTitle: {
    flex: 1,
    fontSize: 12,
    fontWeight: '700',
    lineHeight: 13,
  },
  mentorCompactSubjectButton: {
    height: 24,
    borderRadius: 9,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorCompactSubjectButtonText: {
    fontSize: 10,
    fontWeight: '800',
  },

  mentorLiveScreen: {
    gap: 24,
  },
  mentorLiveHeader: {
    marginHorizontal: -16,
    marginTop: -16,
    position: 'relative',
    overflow: 'hidden',
    backgroundColor: '#311A8B',
  },
  mentorLiveHeaderGradient: {
    ...StyleSheet.absoluteFillObject,
  },
  mentorLiveHeaderInner: {
    paddingHorizontal: 20,
    paddingTop: 18,
    paddingBottom: 12,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
  },
  mentorLiveHeaderCopy: {
    flex: 1,
    paddingLeft: 2,
    paddingRight: 14,
  },
  mentorLiveHeaderTitle: {
    color: '#FFFFFF',
    fontSize: 20,
    fontWeight: '700',
    lineHeight: 24,
  },
  mentorLiveHeaderSubtitle: {
    marginTop: 4,
    color: 'rgba(255,255,255,0.9)',
    fontSize: 12,
    lineHeight: 17,
    maxWidth: 210,
  },
  mentorLiveRobotBadge: {
    width: 46,
    height: 46,
    borderRadius: 14,
    backgroundColor: 'rgba(255,255,255,0.14)',
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.18)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorLiveHeroCard: {
    borderRadius: 16,
    borderWidth: 1,
    borderColor: '#E2E8F0',
    backgroundColor: '#FFFFFF',
    padding: 16,
    marginVertical: 8,
    shadowColor: '#000000',
    shadowOpacity: 0.04,
    shadowRadius: 8,
    shadowOffset: { width: 0, height: 2 },
    elevation: 2,
  },
  mentorLiveBadge: {
    alignSelf: 'flex-start',
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    backgroundColor: '#7C3AED',
    borderRadius: 20,
    paddingHorizontal: 12,
    paddingVertical: 4,
  },
  mentorLiveBadgeText: {
    color: '#FFFFFF',
    fontSize: 12,
    fontWeight: '600',
  },
  mentorLiveHeroMainRow: {
    marginTop: 16,
    flexDirection: 'row',
    alignItems: 'flex-start',
    justifyContent: 'space-between',
    gap: 12,
    marginBottom: 20,
  },
  mentorLiveHeroLeftZone: {
    flex: 1,
    minWidth: 0,
  },
  mentorLiveHeroRightZone: {
    width: 100,
    alignItems: 'flex-end',
    justifyContent: 'flex-start',
  },
  mentorLiveBookCircle: {
    width: 48,
    height: 48,
    borderRadius: 24,
    backgroundColor: '#EDE9FE',
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 12,
  },
  mentorLiveHeroCopy: {
    minWidth: 0,
  },
  mentorLiveHeroTitle: {
    color: '#1E293B',
    fontSize: 20,
    fontWeight: '700',
    lineHeight: 24,
  },
  mentorLiveHeroSubtitle: {
    marginTop: 4,
    color: '#64748B',
    fontSize: 14,
    lineHeight: 18,
  },
  mentorLiveWeakPill: {
    alignSelf: 'flex-start',
    marginTop: 10,
    marginBottom: 8,
    backgroundColor: '#FCE7F3',
    borderRadius: 20,
    paddingHorizontal: 12,
    paddingVertical: 4,
    maxWidth: '100%',
  },
  mentorLiveWeakPillText: {
    color: '#BE185D',
    fontSize: 12,
    fontWeight: '600',
  },
  mentorLiveMetaRow: {
    flexDirection: 'row',
    alignItems: 'center',
    flexWrap: 'wrap',
    rowGap: 6,
    columnGap: 8,
  },
  mentorLiveMetaItem: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
  },
  mentorLiveMetaText: {
    color: '#64748B',
    fontSize: 12,
    lineHeight: 16,
  },
  mentorLiveMetaPipe: {
    color: '#94A3B8',
    fontSize: 12,
    lineHeight: 16,
  },
  mentorLiveMetaFlex: {
    flexShrink: 1,
  },
  mentorHeroArtWrap: {
    width: 100,
    height: 100,
    position: 'relative',
    alignItems: 'center',
    justifyContent: 'center',
    marginTop: 2,
  },
  mentorHeroArtFallback: {
    width: '100%',
    height: '100%',
    position: 'relative',
  },
  mentorHeroShadow: {
    position: 'absolute',
    right: 8,
    bottom: 8,
    width: 58,
    height: 12,
    borderRadius: 999,
    backgroundColor: 'rgba(124,58,237,0.12)',
  },
  mentorHeroTargetOuter: {
    position: 'absolute',
    top: 6,
    right: 4,
    width: 70,
    height: 70,
    borderRadius: 35,
    backgroundColor: '#C084FC',
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorHeroTargetMiddle: {
    width: 50,
    height: 50,
    borderRadius: 25,
    backgroundColor: '#A855F7',
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorHeroTargetInner: {
    width: 30,
    height: 30,
    borderRadius: 15,
    backgroundColor: '#7E22CE',
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorHeroTargetCenter: {
    width: 10,
    height: 10,
    borderRadius: 5,
    backgroundColor: '#FFFFFF',
  },
  mentorHeroArrowShaft: {
    position: 'absolute',
    top: 12,
    right: 12,
    width: 46,
    height: 4,
    borderRadius: 999,
    backgroundColor: '#7C3AED',
    transform: [{ rotate: '-46deg' }],
  },
  mentorHeroArrowHead: {
    position: 'absolute',
    top: -6,
    right: 0,
    width: 0,
    height: 0,
    borderLeftWidth: 8,
    borderRightWidth: 8,
    borderBottomWidth: 14,
    borderLeftColor: 'transparent',
    borderRightColor: 'transparent',
    borderBottomColor: '#7C3AED',
    transform: [{ rotate: '44deg' }],
  },
  mentorHeroArrowFeatherOne: {
    position: 'absolute',
    top: 23,
    right: 42,
    width: 14,
    height: 3,
    borderRadius: 999,
    backgroundColor: '#7C3AED',
    transform: [{ rotate: '-120deg' }],
  },
  mentorHeroArrowFeatherTwo: {
    position: 'absolute',
    top: 30,
    right: 38,
    width: 14,
    height: 3,
    borderRadius: 999,
    backgroundColor: '#7C3AED',
    transform: [{ rotate: '-18deg' }],
  },
  mentorHeroClipboard: {
    position: 'absolute',
    left: 6,
    bottom: 10,
    width: 28,
    height: 34,
    borderRadius: 4,
    backgroundColor: '#F1F5F9',
    borderWidth: 1,
    borderColor: '#CBD5E1',
    paddingTop: 9,
    paddingHorizontal: 4,
  },
  mentorHeroClipboardClip: {
    position: 'absolute',
    top: -3,
    left: 7,
    width: 14,
    height: 5,
    borderRadius: 3,
    backgroundColor: '#C4B5FD',
  },
  mentorHeroClipboardRow: {
    flexDirection: 'row',
    alignItems: 'center',
    marginBottom: 4,
    gap: 3,
  },
  mentorHeroClipboardDotStrong: {
    width: 4,
    height: 4,
    borderRadius: 999,
    backgroundColor: '#7C3AED',
  },
  mentorHeroClipboardDotSoft: {
    width: 4,
    height: 4,
    borderRadius: 999,
    backgroundColor: '#CBD5E1',
  },
  mentorHeroClipboardLine: {
    flex: 1,
    height: 2,
    borderRadius: 999,
    backgroundColor: '#7C3AED',
  },
  mentorHeroClipboardLineSoft: {
    flex: 1,
    height: 2,
    borderRadius: 999,
    backgroundColor: '#CBD5E1',
  },
  mentorHeroClipboardLineSoftShort: {
    width: 10,
    height: 2,
    borderRadius: 999,
    backgroundColor: '#CBD5E1',
  },
  mentorLiveProgressWrap: {
    marginTop: 18,
  },
  mentorLiveProgressHead: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    marginBottom: 8,
  },
  mentorLiveProgressLabel: {
    color: '#1E293B',
    fontSize: 14,
    fontWeight: '600',
  },
  mentorLiveProgressValue: {
    color: '#7C3AED',
    fontSize: 16,
    fontWeight: '700',
  },
  mentorLiveProgressTrack: {
    width: '100%',
    height: 8,
    borderRadius: 999,
    overflow: 'hidden',
    backgroundColor: '#E2E8F0',
  },
  mentorLiveProgressFill: {
    height: '100%',
    borderRadius: 999,
    backgroundColor: '#7C3AED',
  },
  mentorLivePrimaryButton: {
    marginTop: 18,
    minHeight: 48,
    borderRadius: 12,
    backgroundColor: '#7C3AED',
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
  },
  mentorLivePrimaryButtonText: {
    color: '#FFFFFF',
    fontSize: 14,
    fontWeight: '700',
  },
  mentorLiveDisabledButton: {
    opacity: 0.45,
  },
  mentorLiveSmartCard: {
    borderRadius: 16,
    borderWidth: 1,
    borderColor: '#E2E8F0',
    backgroundColor: '#F8FBFF',
    padding: 16,
    shadowColor: '#000000',
    shadowOpacity: 0.04,
    shadowRadius: 8,
    shadowOffset: { width: 0, height: 2 },
    elevation: 2,
  },
  mentorLiveSmartHead: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 12,
  },
  mentorLiveSmartTitleWrap: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    flex: 1,
  },
  mentorLiveSmartIconCircle: {
    width: 52,
    height: 52,
    borderRadius: 999,
    backgroundColor: '#EFF6FF',
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorLiveGoalCircle: {
    width: 52,
    height: 52,
    borderRadius: 999,
    backgroundColor: '#EFF6FF',
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorLiveSectionTitle: {
    color: '#1E293B',
    fontSize: 18,
    fontWeight: '700',
  },
  mentorLiveMetricsRow: {
    marginTop: 16,
    flexDirection: 'row',
    alignItems: 'stretch',
    justifyContent: 'space-between',
    gap: 8,
  },
  mentorLiveMetricCard: {
    flex: 1,
    minWidth: 0,
    height: 62,
    borderRadius: 12,
    borderWidth: 1,
    borderColor: '#E2E8F0',
    backgroundColor: '#FFFFFF',
    paddingHorizontal: 4,
    paddingVertical: 6,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorLiveMetricIconCircle: {
    width: 22,
    height: 22,
    borderRadius: 11,
    backgroundColor: '#EFF6FF',
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 4,
  },
  mentorLiveMetricLabel: {
    minHeight: 20,
    color: '#64748B',
    fontSize: 9,
    fontWeight: '700',
    textAlign: 'center',
    lineHeight: 10,
  },
  mentorLiveMetricValue: {
    marginTop: 2,
    color: '#1E293B',
    fontSize: 18,
    fontWeight: '800',
  },
  mentorLiveBoostCard: {
    flex: 1,
    minWidth: 0,
    minHeight: 116,
    borderRadius: 12,
    backgroundColor: '#3B82F6',
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 8,
  },
  mentorLiveBoostText: {
    color: '#FFFFFF',
    fontSize: 14,
    lineHeight: 18,
    fontWeight: '700',
    textAlign: 'center',
  },
  mentorLiveRecommendationStack: {
    gap: 16,
  },
  mentorLiveSubjectSection: {
    marginBottom: 8,
  },
  mentorLiveSubjectHeading: {
    color: '#1E293B',
    fontSize: 20,
    fontWeight: '700',
    marginBottom: 12,
  },
  mentorLiveSubjectGrid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 12,
  },

  mentorHeader: {
    borderRadius: 26,
    borderWidth: 1,
    padding: 12,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    shadowOpacity: 0.12,
    shadowRadius: 18,
    shadowOffset: { width: 0, height: 10 },
    elevation: 3,
  },
  mentorBrandRow: {
    flexDirection: 'row',
    alignItems: 'center',
  },
  mentorLogoBox: {
    width: 40,
    height: 40,
    borderRadius: 12,
    alignItems: 'center',
    justifyContent: 'center',
    marginRight: 10,
  },
  mentorLogoText: {
    fontSize: 13,
    fontWeight: '800',
  },
  mentorBrandName: {
    fontSize: 14,
    fontWeight: '700',
  },
  mentorBrandSubtext: {
    fontSize: 11,
    marginTop: 2,
  },
  mentorHeaderActions: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
  },
  mentorIconButton: {
    width: 40,
    height: 40,
    borderRadius: 20,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorAvatar: {
    width: 40,
    height: 40,
    borderRadius: 20,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorAvatarText: {
    fontSize: 12,
    fontWeight: '700',
  },
  srOnly: {
    position: 'absolute',
    width: 1,
    height: 1,
    opacity: 0,
  },
  mentorHeading: {
    gap: 4,
  },
  mentorScreenTitle: {
    fontSize: 30,
    fontWeight: '700',
    lineHeight: 34,
  },
  mentorScreenSubtitle: {
    fontSize: 13,
    lineHeight: 20,
    maxWidth: 260,
  },
  mentorSection: {
    gap: 12,
  },
  mentorSectionTitle: {
    fontSize: 16,
    fontWeight: '700',
  },
  mentorHeroCard: {
    borderRadius: 24,
    borderWidth: 1,
    padding: 16,
    shadowOpacity: 0.12,
    shadowRadius: 18,
    shadowOffset: { width: 0, height: 10 },
    elevation: 4,
  },
  mentorHeroTopline: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
  },
  mentorHeroBadge: {
    borderRadius: 999,
    paddingHorizontal: 10,
    paddingVertical: 4,
  },
  mentorHeroBadgeText: {
    fontSize: 10,
    fontWeight: '700',
  },
  mentorWhyText: {
    fontSize: 11,
    fontWeight: '600',
  },
  mentorHeroHeader: {
    marginTop: 10,
    flexDirection: 'row',
    alignItems: 'flex-start',
    justifyContent: 'space-between',
  },
  mentorHeroTextWrap: {
    flex: 1,
    paddingRight: 12,
  },
  mentorHeroTitle: {
    fontSize: 24,
    fontWeight: '700',
  },
  mentorHeroCopy: {
    fontSize: 12,
    lineHeight: 16,
    marginTop: 4,
  },
  mentorHeroHeart: {
    width: 46,
    height: 46,
    borderRadius: 16,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorHeroFocus: {
    marginTop: 12,
    borderRadius: 18,
    borderWidth: 1,
    padding: 12,
  },
  mentorHeroSubject: {
    fontSize: 15,
    fontWeight: '700',
  },
  mentorHeroTopic: {
    fontSize: 12,
    marginTop: 4,
  },
  mentorHeroMetaRow: {
    marginTop: 10,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
  },
  mentorHeroTag: {
    borderRadius: 999,
    paddingHorizontal: 10,
    paddingVertical: 5,
  },
  mentorHeroTagText: {
    fontSize: 10,
    fontWeight: '700',
  },
  mentorHeroMeta: {
    fontSize: 11,
    fontWeight: '600',
  },
  mentorProgressTrack: {
    marginTop: 12,
    height: 8,
    borderRadius: 999,
    overflow: 'hidden',
  },
  mentorProgressFill: {
    width: '72%',
    height: '100%',
    borderRadius: 999,
  },
  mentorPrimaryButton: {
    marginTop: 14,
    minHeight: 46,
    borderRadius: 14,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorButtonInline: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
  },
  mentorPrimaryButtonText: {
    fontSize: 13,
    fontWeight: '700',
  },
  mentorMiniGrid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    justifyContent: 'space-between',
  },
  mentorMiniCard: {
    width: '48.2%',
    borderRadius: 20,
    borderWidth: 1,
    padding: 14,
    marginTop: 12,
    shadowOpacity: 0.08,
    shadowRadius: 14,
    shadowOffset: { width: 0, height: 8 },
    elevation: 2,
  },
  mentorMiniCardBlue: {
    backgroundColor: '#eef4ff',
  },
  mentorMiniCardViolet: {
    backgroundColor: '#f2edff',
  },
  mentorMiniIconWrap: {
    width: 40,
    height: 40,
    borderRadius: 16,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 10,
  },
  mentorMiniIconBlue: {
    backgroundColor: '#7a8cff',
  },
  mentorMiniIconViolet: {
    backgroundColor: '#8a63ff',
  },
  mentorMiniEyebrow: {
    fontSize: 10,
    fontWeight: '600',
  },
  mentorMiniTitle: {
    marginTop: 8,
    fontSize: 15,
    fontWeight: '700',
    lineHeight: 18,
  },
  mentorMiniDesc: {
    marginTop: 6,
    fontSize: 11,
    lineHeight: 15,
  },
  mentorMiniMeta: {
    marginTop: 8,
    fontSize: 11,
    lineHeight: 15,
  },
  mentorSecondaryButton: {
    marginTop: 12,
    minHeight: 40,
    borderRadius: 12,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorButtonToneText: {
    fontSize: 12,
    fontWeight: '700',
    color: '#fff',
  },
  mentorButtonBlue: {
    backgroundColor: '#7a8cff',
  },
  mentorButtonViolet: {
    backgroundColor: '#8a63ff',
  },
  mentorButtonOrange: {
    backgroundColor: '#ff9a31',
  },
  mentorButtonGreen: {
    backgroundColor: '#52b98f',
  },
  mentorSubjectGrid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    justifyContent: 'space-between',
  },
  mentorSubjectCard: {
    width: '48.2%',
    borderRadius: 18,
    borderWidth: 1,
    padding: 14,
    marginTop: 12,
    minHeight: 138,
    shadowOpacity: 0.08,
    shadowRadius: 14,
    shadowOffset: { width: 0, height: 8 },
    elevation: 2,
  },
  mentorSubjectCardBlue: {
    backgroundColor: '#f0f4ff',
  },
  mentorSubjectCardOrange: {
    backgroundColor: '#fff2e8',
  },
  mentorSubjectCardGreen: {
    backgroundColor: '#edf9f3',
  },
  mentorSubjectCardViolet: {
    backgroundColor: '#f3efff',
  },
  mentorSubjectHeader: {
    flexDirection: 'row',
    alignItems: 'center',
  },
  mentorSubjectDot: {
    width: 10,
    height: 10,
    borderRadius: 999,
    marginRight: 8,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorSubjectDotBlue: {
    width: 26,
    height: 26,
    backgroundColor: '#7a8cff',
  },
  mentorSubjectDotOrange: {
    width: 26,
    height: 26,
    backgroundColor: '#ff9a31',
  },
  mentorSubjectDotGreen: {
    width: 26,
    height: 26,
    backgroundColor: '#52b98f',
  },
  mentorSubjectDotViolet: {
    width: 26,
    height: 26,
    backgroundColor: '#8a63ff',
  },
  mentorSubjectTitle: {
    flex: 1,
    fontSize: 14,
    fontWeight: '700',
    lineHeight: 18,
  },
  mentorSubjectWeakness: {
    marginTop: 8,
    fontSize: 11,
    lineHeight: 15,
  },
  mentorSubjectImprovement: {
    marginTop: 4,
    fontSize: 11,
    lineHeight: 15,
  },
  mentorSubjectButton: {
    marginTop: 12,
    minHeight: 38,
    borderRadius: 12,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorDetailScreen: {
    gap: 12,
  },
  mentorDetailBack: {
    alignSelf: 'flex-start',
    minHeight: 34,
    borderRadius: 12,
    borderWidth: 1,
    paddingHorizontal: 11,
    paddingVertical: 7,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
  },
  mentorDetailBackText: {
    fontSize: 12,
    fontWeight: '600',
  },
  mentorDetailHeading: {
    gap: 4,
  },
  mentorDetailTitle: {
    fontSize: 34,
    fontWeight: '800',
    lineHeight: 36,
  },
  mentorDetailSubtitle: {
    fontSize: 13,
    lineHeight: 19,
  },
  mentorInsightGrid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    justifyContent: 'space-between',
    gap: 12,
  },
  mentorInsightCard: {
    width: '48.2%',
    minHeight: 154,
    borderRadius: 22,
    borderWidth: 1,
    padding: 14,
    shadowOpacity: 0.1,
    shadowRadius: 14,
    shadowOffset: { width: 0, height: 8 },
    elevation: 3,
  },
  mentorInsightTitle: {
    fontSize: 13,
    fontWeight: '600',
  },
  mentorInsightBody: {
    marginTop: 14,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
  },
  mentorRingWrap: {
    width: 78,
    height: 78,
    alignItems: 'center',
    justifyContent: 'center',
    position: 'relative',
  },
  mentorRingTrack: {
    position: 'absolute',
    width: 78,
    height: 78,
    borderRadius: 39,
    borderWidth: 7,
  },
  mentorRingArcPrimary: {
    position: 'absolute',
    width: 78,
    height: 78,
    borderRadius: 39,
    borderWidth: 7,
    transform: [{ rotate: '22deg' }],
  },
  mentorRingArcSecondary: {
    position: 'absolute',
    width: 78,
    height: 78,
    borderRadius: 39,
    borderWidth: 7,
    transform: [{ rotate: '226deg' }],
  },
  mentorRingValue: {
    fontSize: 18,
    fontWeight: '800',
  },
  mentorInsightCopy: {
    flex: 1,
    gap: 3,
  },
  mentorInsightSubject: {
    fontSize: 14,
    fontWeight: '700',
  },
  mentorInsightText: {
    fontSize: 11,
    lineHeight: 14,
  },
  mentorInsightMeta: {
    fontSize: 11,
    lineHeight: 14,
  },
  mentorInsightStack: {
    marginTop: 14,
    gap: 10,
  },
  mentorMicroCard: {
    borderRadius: 16,
    borderWidth: 1,
    paddingHorizontal: 10,
    paddingVertical: 10,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 10,
  },
  mentorTrendPill: {
    marginTop: 8,
    alignSelf: 'flex-start',
    maxWidth: '100%',
    borderRadius: 999,
    paddingHorizontal: 8,
    paddingVertical: 4,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
  },
  mentorTrendPillText: {
    fontSize: 10,
    fontWeight: '700',
  },
  mentorLineGraph: {
    width: 44,
    height: 20,
    position: 'relative',
    justifyContent: 'center',
  },
  mentorLineGraphWaveA: {
    position: 'absolute',
    width: 20,
    height: 10,
    borderTopWidth: 2,
    borderRadius: 10,
    left: 0,
    top: 6,
    transform: [{ rotate: '-10deg' }],
  },
  mentorLineGraphWaveB: {
    position: 'absolute',
    width: 20,
    height: 10,
    borderTopWidth: 2,
    borderRadius: 10,
    right: 0,
    top: 3,
    transform: [{ rotate: '18deg' }],
  },
  mentorLineGraphWaveC: {
    position: 'absolute',
    width: 20,
    height: 10,
    borderTopWidth: 2,
    borderRadius: 10,
    left: 2,
    top: 8,
    transform: [{ rotate: '8deg' }],
  },
  mentorLineGraphWaveD: {
    position: 'absolute',
    width: 20,
    height: 10,
    borderTopWidth: 2,
    borderRadius: 10,
    right: 2,
    top: 7,
    transform: [{ rotate: '-6deg' }],
  },
  mentorMicroValue: {
    marginTop: 8,
    fontSize: 14,
    fontWeight: '700',
  },
  mentorWatchIcon: {
    width: 36,
    height: 36,
    borderRadius: 18,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
    flexShrink: 0,
  },
  mentorDetailHero: {
    borderRadius: 24,
    borderWidth: 1,
    padding: 16,
    shadowOpacity: 0.12,
    shadowRadius: 18,
    shadowOffset: { width: 0, height: 10 },
    elevation: 4,
  },
  mentorDetailHeroIcon: {
    width: 48,
    height: 48,
    borderRadius: 24,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorDetailHeroTitle: {
    marginTop: 10,
    fontSize: 22,
    fontWeight: '800',
  },
  mentorDetailHeroSubtitle: {
    marginTop: 4,
    fontSize: 12,
  },
  mentorDetailHeroMeta: {
    marginTop: 6,
    fontSize: 12,
  },
  mentorDetailHeroButton: {
    marginTop: 14,
    minHeight: 44,
    borderRadius: 12,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorDetailHeroButtonText: {
    fontSize: 13,
    fontWeight: '800',
  },
  mentorDetailScopedHero: {
    minHeight: 0,
  },
  mentorDetailHeroStatsRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 8,
    marginTop: 10,
  },
  mentorDetailHeroStatChip: {
    minHeight: 28,
    paddingHorizontal: 10,
    borderRadius: 999,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorDetailHeroStatChipText: {
    fontSize: 11,
    fontWeight: '700',
  },
  mentorDetailActionCard: {
    borderRadius: 22,
    borderWidth: 1,
    padding: 16,
    shadowOpacity: 0.08,
    shadowRadius: 14,
    shadowOffset: { width: 0, height: 8 },
    elevation: 2,
  },
  mentorDetailActionCardCoverage: {
    borderLeftWidth: 3,
    borderLeftColor: '#2f63ea',
  },
  mentorDetailActionCardImprovement: {
    borderLeftWidth: 3,
    borderLeftColor: '#22b95d',
  },
  mentorDetailActionHeader: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    gap: 12,
  },
  mentorDetailActionIcon: {
    width: 40,
    height: 40,
    borderRadius: 20,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorDetailActionTitle: {
    fontSize: 18,
    lineHeight: 22,
    fontWeight: '800',
  },
  mentorDetailActionDesc: {
    marginTop: 4,
    fontSize: 13,
    lineHeight: 18,
  },
  mentorDetailActionMeta: {
    marginTop: 12,
    flexDirection: 'row',
    justifyContent: 'space-between',
    gap: 12,
  },
  mentorDetailActionMetaText: {
    fontSize: 11,
    fontWeight: '600',
  },
  mentorDetailActionNote: {
    marginTop: 4,
    fontSize: 11,
    lineHeight: 16,
  },
  mentorDetailActionButton: {
    marginTop: 14,
    minHeight: 44,
    borderRadius: 12,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mentorDetailActionButtonCoverage: {
    backgroundColor: '#2557d6',
  },
  mentorDetailActionButtonImprovement: {
    backgroundColor: '#22b95d',
  },
  mentorDetailActionButtonText: {
    color: '#ffffff',
    fontSize: 13,
    fontWeight: '800',
  },
  appRoot: {
    flex: 1,
  },
  safeArea: {
    flex: 1,
  },
  authShell: {
    flex: 1,
    margin: 16,
    borderRadius: 32,
    borderWidth: 1,
    padding: 24,
    justifyContent: 'center',
    gap: 14,
  },
  authShellLogin: {
    justifyContent: 'flex-start',
    marginTop: 12,
    paddingHorizontal: 24,
    paddingTop: 28,
    paddingBottom: 24,
    gap: 14,
  },
  authBrandLockup: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 14,
  },
  authBrandCopy: {
    flex: 1,
    minWidth: 0,
  },
  authBrandImage: {
    width: 68,
    height: 68,
    borderRadius: 22,
    backgroundColor: '#FFFFFF',
    resizeMode: 'contain',
  },
  authBrandImageLogin: {
    width: 72,
    height: 72,
    borderRadius: 20,
    backgroundColor: '#FFFFFF',
    resizeMode: 'contain',
  },
  authKickerLogin: {
    fontSize: 13,
    letterSpacing: 4,
    lineHeight: 18,
    fontWeight: '900',
  },
  authTitleLogin: {
    fontSize: 34,
    lineHeight: 40,
    fontWeight: '900',
  },
  authCopyLogin: {
    marginTop: 2,
  },
  authBrandFallback: {
    width: 68,
    height: 68,
    borderRadius: 22,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  authBrandFallbackText: {
    fontSize: 24,
    fontWeight: '800',
  },
  authPasswordWrap: {
    position: 'relative',
    justifyContent: 'center',
  },
  authPasswordInput: {
    paddingRight: 74,
  },
  authInputLogin: {
    minHeight: 54,
    borderRadius: 18,
    borderWidth: 1,
    borderColor: '#E5E7EB',
    backgroundColor: '#F8FAFC',
    color: '#111827',
    paddingHorizontal: 16,
    paddingVertical: 14,
    marginTop: 0,
  },
  authInputLoginFocused: {
    borderColor: '#6D28D9',
  },
  authPasswordToggle: {
    position: 'absolute',
    right: 14,
    top: 0,
    bottom: 0,
    justifyContent: 'center',
  },
  authPasswordToggleText: {
    color: '#3B0764',
    fontSize: 13,
    fontWeight: '900',
  },
  authForgotButton: {
    alignSelf: 'flex-end',
    marginTop: 8,
  },
  authForgotButtonText: {
    color: '#3B0764',
    fontSize: 13,
    fontWeight: '900',
  },
  authExamWrap: {
    gap: 2,
  },
  authExamSelector: {
    minHeight: 48,
    borderRadius: 16,
    borderWidth: 1,
    paddingHorizontal: 14,
    paddingVertical: 12,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
  },
  authExamSelectorText: {
    flex: 1,
    fontSize: 13.5,
    lineHeight: 19,
    fontWeight: '800',
    paddingRight: 12,
  },
  authExamHint: {
    fontSize: 11.5,
    lineHeight: 16,
    marginTop: 6,
  },
  authExamModalOverlay: {
    flex: 1,
    justifyContent: 'center',
    paddingHorizontal: 20,
    backgroundColor: 'rgba(15,23,42,0.36)',
  },
  authExamModalBackdrop: {
    ...StyleSheet.absoluteFillObject,
  },
  authExamModalCard: {
    borderRadius: 22,
    borderWidth: 1,
    padding: 16,
    shadowOpacity: 0.14,
    shadowRadius: 18,
    shadowOffset: { width: 0, height: 10 },
    elevation: 6,
    maxHeight: '70%',
  },
  authExamModalHeader: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 10,
    marginBottom: 12,
  },
  authExamModalTitle: {
    fontSize: 18,
    lineHeight: 24,
    fontWeight: '900',
  },
  authExamModalSubtitle: {
    marginTop: 4,
    fontSize: 12,
    lineHeight: 17,
  },
  authExamModalClose: {
    width: 34,
    height: 34,
    borderRadius: 17,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  authExamModalScroll: {
    minHeight: 60,
  },
  authExamModalList: {
    gap: 10,
    paddingBottom: 2,
  },
  authExamModalItem: {
    minHeight: 48,
    borderRadius: 16,
    borderWidth: 1,
    paddingHorizontal: 14,
    paddingVertical: 12,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 10,
  },
  authExamModalItemText: {
    flex: 1,
    fontSize: 13,
    lineHeight: 18,
    fontWeight: '800',
  },
  authPhoneRow: {
    flexDirection: 'row',
    alignItems: 'stretch',
    gap: 10,
  },
  authCountryCodeChip: {
    minWidth: 118,
    borderRadius: 16,
    borderWidth: 1,
    paddingHorizontal: 12,
    alignItems: 'center',
    justifyContent: 'center',
  },
  authPhoneInput: {
    flex: 1,
  },
  authLegalCard: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 12,
    paddingHorizontal: 14,
    paddingVertical: 14,
    borderRadius: 18,
    borderWidth: 1,
  },
  authLegalText: {
    flex: 1,
    fontSize: 13,
    lineHeight: 20,
  },
  authDeliveryCard: {
    borderRadius: 18,
    borderWidth: 1,
    paddingHorizontal: 14,
    paddingVertical: 14,
  },
  authOtpInput: {
    textAlign: 'center',
    fontSize: 22,
    letterSpacing: 8,
    fontWeight: '700',
  },
  authPrimaryButtonLogin: {
    marginTop: 4,
    minHeight: 56,
    borderRadius: 20,
    backgroundColor: '#3B1B8F',
    justifyContent: 'center',
  },
  authPrimaryButtonDisabled: {
    opacity: 0.82,
  },
  authPrimaryButtonTextLogin: {
    fontSize: 16,
    fontWeight: '900',
    color: '#FFFFFF',
  },
  authSecondaryButtonLogin: {
    marginTop: 18,
    minHeight: 54,
    borderRadius: 18,
    backgroundColor: '#EEF2FF',
    borderColor: '#E5E7EB',
    justifyContent: 'center',
  },
  authSecondaryButtonTextLogin: {
    color: '#111827',
    fontSize: 15,
    fontWeight: '900',
  },
  authHelperTextLogin: {
    marginTop: 2,
  },
  authErrorCard: {
    marginTop: 12,
    borderRadius: 14,
    borderWidth: 1,
    borderColor: '#FECACA',
    backgroundColor: '#FEF2F2',
    padding: 12,
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 10,
  },
  authErrorCopy: {
    flex: 1,
  },
  authErrorTitle: {
    fontSize: 13.5,
    fontWeight: '900',
    color: '#991B1B',
    lineHeight: 18,
  },
  authErrorBody: {
    marginTop: 2,
    fontSize: 12,
    lineHeight: 17,
    color: '#7F1D1D',
  },
  onboardingRoot: {
    flex: 1,
  },
  onboardingPage: {
    flex: 1,
  },
  onboardingLightPage: {
    backgroundColor: '#FFFFFF',
  },
  onboardingHeader: {
    height: 54,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
  },
  onboardingHeaderBrand: {
    flexDirection: 'row',
    alignItems: 'center',
    flex: 1,
    minWidth: 0,
  },
  onboardingHeaderLogo: {
    width: 42,
    height: 42,
    borderRadius: 10,
    backgroundColor: '#FFFFFF',
    resizeMode: 'contain',
  },
  onboardingHeaderCopy: {
    marginLeft: 10,
    flexShrink: 1,
  },
  onboardingHeaderTitle: {
    color: '#FFFFFF',
    fontSize: 17,
    lineHeight: 21,
    fontWeight: '900',
  },
  onboardingHeaderSubtitle: {
    color: 'rgba(255,255,255,0.82)',
    fontSize: 10.5,
    lineHeight: 14,
    fontWeight: '500',
  },
  onboardingLoginButton: {
    height: 38,
    minWidth: 84,
    paddingHorizontal: 18,
    borderRadius: 14,
    borderWidth: 1.2,
    borderColor: 'rgba(255,255,255,0.35)',
    backgroundColor: 'rgba(255,255,255,0.06)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  onboardingLoginButtonText: {
    color: '#FFFFFF',
    fontSize: 14,
    fontWeight: '800',
  },
  onboardingHero: {
    position: 'relative',
  },
  onboardingBadge: {
    alignSelf: 'flex-start',
    minHeight: 32,
    paddingHorizontal: 14,
    borderRadius: 999,
    backgroundColor: 'rgba(124,58,237,0.65)',
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.14)',
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
  },
  onboardingBadgeText: {
    color: '#FFFFFF',
    fontSize: 12,
    fontWeight: '800',
  },
  onboardingHeroBody: {
    marginTop: 20,
    maxWidth: 220,
  },
  onboardingHeroTitle: {
    color: '#FFFFFF',
    fontWeight: '950',
    letterSpacing: -1,
  },
  onboardingHeroTitleHighlight: {
    color: '#FACC15',
  },
  onboardingHeroSubtitle: {
    marginTop: 12,
    color: 'rgba(255,255,255,0.92)',
    fontSize: 14.5,
    lineHeight: 21,
    fontWeight: '500',
    maxWidth: 210,
  },
  onboardingMascotGlow: {
    position: 'absolute',
    borderRadius: 999,
    backgroundColor: 'rgba(124,58,237,0.20)',
  },
  onboardingMascotWrap: {
    position: 'absolute',
  },
  onboardingStarDot: {
    position: 'absolute',
    width: 6,
    height: 6,
    borderRadius: 999,
    backgroundColor: 'rgba(255,255,255,0.25)',
  },
  onboardingHeroFeatureRow: {
    flexDirection: 'row',
    gap: 8,
  },
  onboardingHeroFeatureCard: {
    flex: 1,
    borderRadius: 16,
    paddingVertical: 12,
    paddingHorizontal: 8,
    alignItems: 'center',
    justifyContent: 'flex-start',
    backgroundColor: 'rgba(255,255,255,0.08)',
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.12)',
  },
  onboardingHeroFeatureIconCircle: {
    width: 50,
    height: 50,
    borderRadius: 999,
    backgroundColor: 'rgba(255,255,255,0.10)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  onboardingHeroFeatureTitle: {
    marginTop: 8,
    fontSize: 13,
    lineHeight: 16,
    fontWeight: '900',
    color: '#FFFFFF',
    textAlign: 'center',
  },
  onboardingHeroFeatureDesc: {
    marginTop: 4,
    fontSize: 9.8,
    lineHeight: 13,
    color: 'rgba(255,255,255,0.82)',
    textAlign: 'center',
    maxWidth: 98,
  },
  onboardingTrustStrip: {
    marginTop: 14,
    borderRadius: 14,
    backgroundColor: 'rgba(255,255,255,0.07)',
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.10)',
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-around',
    paddingHorizontal: 8,
  },
  onboardingTrustItem: {
    flex: 1,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 6,
  },
  onboardingTrustDivider: {
    width: 1,
    height: 28,
    backgroundColor: 'rgba(255,255,255,0.15)',
  },
  onboardingTrustText: {
    color: '#FFFFFF',
    fontSize: 10,
    lineHeight: 12.5,
    fontWeight: '500',
    maxWidth: 74,
  },
  onboardingTrustTextStrong: {
    fontWeight: '700',
  },
  onboardingPrimaryLightCta: {
    marginTop: 18,
    borderRadius: 16,
    backgroundColor: '#FFFFFF',
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 10,
  },
  onboardingPrimaryLightCtaText: {
    color: '#6D28D9',
    fontSize: 16,
    fontWeight: '900',
  },
  onboardingLoginHint: {
    marginTop: 12,
    textAlign: 'center',
    fontSize: 12,
    color: 'rgba(255,255,255,0.88)',
  },
  onboardingLoginHintLink: {
    color: '#FACC15',
    textDecorationLine: 'underline',
    fontWeight: '900',
  },
  onboardingDots: {
    marginTop: 18,
    alignSelf: 'center',
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
  },
  onboardingDot: {
    width: 8,
    height: 8,
    borderRadius: 999,
  },
  onboardingDotActive: {
    width: 24,
    height: 7,
  },
  onboardingScreenTwoHeader: {
    height: 44,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    marginBottom: 12,
  },
  onboardingScreenTwoScroll: {
    flex: 1,
    backgroundColor: '#FFFFFF',
  },
  onboardingScreenTwoScrollContent: {
    flexGrow: 1,
  },
  onboardingScreenTwoMain: {
    flexGrow: 1,
  },
  onboardingBackButton: {
    width: 36,
    height: 36,
    borderRadius: 999,
    backgroundColor: '#F5F3FF',
    alignItems: 'center',
    justifyContent: 'center',
  },
  onboardingScreenTwoTitle: {
    fontSize: 19,
    fontWeight: '950',
    color: '#111827',
  },
  onboardingScreenTwoSkip: {
    fontSize: 14,
    fontWeight: '900',
    color: '#4C1D95',
  },
  onboardingFeatureGrid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 8,
  },
  onboardingFeatureGridCard: {
    width: '48.5%',
    borderRadius: 14,
    backgroundColor: '#FFFFFF',
    borderWidth: 1,
    borderColor: '#E5E7EB',
    padding: 9,
    flexDirection: 'row',
    alignItems: 'center',
    shadowColor: 'rgba(15,23,42,0.08)',
    shadowOpacity: 0.08,
    shadowRadius: 8,
    shadowOffset: { width: 0, height: 3 },
    elevation: 2,
  },
  onboardingFeatureGridIconCircle: {
    width: 42,
    height: 42,
    borderRadius: 999,
    alignItems: 'center',
    justifyContent: 'center',
    marginRight: 7,
  },
  onboardingFeatureGridCopy: {
    flex: 1,
    minWidth: 0,
  },
  onboardingFeatureGridTitle: {
    fontSize: 11.2,
    lineHeight: 13.5,
    fontWeight: '900',
    color: '#111827',
  },
  onboardingFeatureGridDesc: {
    marginTop: 3,
    fontSize: 9.8,
    lineHeight: 12.6,
    color: '#1E1B4B',
  },
  onboardingTrialCard: {
    marginTop: 14,
    borderRadius: 16,
    backgroundColor: '#FFFFFF',
    borderWidth: 1.5,
    borderColor: '#6D28D9',
    minHeight: 204,
    position: 'relative',
  },
  onboardingTrialBadge: {
    position: 'absolute',
    top: -14,
    alignSelf: 'center',
    height: 28,
    paddingHorizontal: 22,
    borderRadius: 999,
    backgroundColor: '#6D28D9',
    alignItems: 'center',
    justifyContent: 'center',
  },
  onboardingTrialBadgeText: {
    color: '#FFFFFF',
    fontSize: 11,
    fontWeight: '900',
  },
  onboardingTrialTopRow: {
    flexDirection: 'row',
    marginTop: 8,
  },
  onboardingTrialLeft: {
    flex: 0.45,
    paddingRight: 14,
  },
  onboardingTrialDivider: {
    width: 1,
    backgroundColor: '#E5E7EB',
    marginHorizontal: 10,
  },
  onboardingTrialBenefits: {
    flex: 0.55,
    gap: 8,
  },
  onboardingTrialTitle: {
    fontSize: 20,
    fontWeight: '950',
    color: '#111827',
  },
  onboardingTrialPrice: {
    marginTop: 6,
    fontWeight: '950',
    color: '#6D28D9',
  },
  onboardingTrialSubtitle: {
    fontSize: 11.5,
    lineHeight: 16,
    color: '#111827',
  },
  onboardingBenefitRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 7,
  },
  onboardingBenefitText: {
    fontSize: 11.5,
    lineHeight: 15,
    color: '#111827',
    flex: 1,
  },
  onboardingTrialNote: {
    marginTop: 14,
    minHeight: 52,
    borderRadius: 12,
    backgroundColor: '#F3E8FF',
    paddingHorizontal: 12,
    paddingVertical: 9,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
  },
  onboardingTrialNoteCopy: {
    flex: 1,
  },
  onboardingTrialNoteTitle: {
    fontSize: 12,
    lineHeight: 16,
    fontWeight: '600',
    color: '#111827',
  },
  onboardingTrialNoteSubtitle: {
    fontSize: 10.5,
    lineHeight: 14,
    color: '#4C1D95',
  },
  onboardingPrimaryGradientCta: {
    marginTop: 14,
    height: 54,
    borderRadius: 12,
    overflow: 'hidden',
  },
  onboardingPrimaryGradientCtaPressable: {
    flex: 1,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 10,
  },
  onboardingPrimaryGradientCtaText: {
    fontSize: 17,
    fontWeight: '950',
    color: '#FFFFFF',
  },
  onboardingSecondaryCta: {
    marginTop: 8,
    height: 46,
    borderRadius: 12,
    backgroundColor: '#FFFFFF',
    borderWidth: 1.2,
    borderColor: '#6D28D9',
    alignItems: 'center',
    justifyContent: 'center',
  },
  onboardingSecondaryCtaText: {
    fontSize: 14.5,
    fontWeight: '900',
    color: '#4C1D95',
  },
  onboardingFooterTrust: {
    marginTop: 14,
    paddingTop: 10,
    borderTopWidth: 1,
    borderTopColor: '#E5E7EB',
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    minHeight: 54,
  },
  onboardingFooterTrustItem: {
    flex: 1,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 7,
    paddingHorizontal: 4,
  },
  onboardingFooterTrustIconCircle: {
    width: 34,
    height: 34,
    borderRadius: 999,
    alignItems: 'center',
    justifyContent: 'center',
  },
  onboardingFooterTrustCopy: {
    flexShrink: 1,
  },
  onboardingFooterTrustTitle: {
    fontSize: 10,
    lineHeight: 13,
    fontWeight: '900',
    color: '#111827',
  },
  onboardingFooterTrustSubtitle: {
    lineHeight: 12,
    color: '#1E1B4B',
  },
  centered: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    gap: 12,
  },
  bootstrapLoaderShell: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    overflow: 'hidden',
  },
  bootstrapLoaderGlow: {
    position: 'absolute',
    width: 220,
    height: 220,
    borderRadius: 999,
    backgroundColor: 'rgba(124, 58, 237, 0.26)',
    top: '22%',
    shadowColor: '#8B5CF6',
    shadowOpacity: 0.45,
    shadowRadius: 56,
    shadowOffset: { width: 0, height: 12 },
    elevation: 12,
  },
  bootstrapLoaderContent: {
    width: '100%',
    maxWidth: 320,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 28,
  },
  bootstrapLoaderTitle: {
    color: '#FFFFFF',
    fontSize: 31,
    lineHeight: 39,
    fontWeight: '800',
    textAlign: 'center',
    letterSpacing: -0.6,
  },
  bootstrapLoaderSpinner: {
    marginTop: 24,
    marginBottom: 34,
  },
  bootstrapLoaderLogo: {
    width: 100,
    height: 100,
    borderRadius: 28,
    backgroundColor: '#FFFFFF',
    resizeMode: 'contain',
  },
  bootstrapLoaderBrand: {
    marginTop: 16,
    color: 'rgba(255,255,255,0.92)',
    fontSize: 16,
    fontWeight: '700',
    letterSpacing: 2.2,
    textTransform: 'uppercase',
    textAlign: 'center',
  },
  bootstrapLoaderErrorText: {
    marginTop: 18,
    color: 'rgba(255,255,255,0.86)',
    fontSize: 14,
    lineHeight: 22,
    textAlign: 'center',
  },
  bootstrapLoaderHint: {
    marginTop: 18,
    color: 'rgba(196,181,253,0.92)',
    fontSize: 12,
    lineHeight: 18,
    textAlign: 'center',
  },
  bootstrapLoaderActions: {
    width: '100%',
    marginTop: 22,
    gap: 12,
  },
  bootstrapLoaderPrimaryButton: {
    minHeight: 48,
    borderRadius: 16,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: '#DDD6FE',
    paddingHorizontal: 18,
  },
  bootstrapLoaderPrimaryButtonText: {
    color: '#0F172A',
    fontSize: 15,
    fontWeight: '800',
  },
  bootstrapLoaderSecondaryButton: {
    minHeight: 46,
    borderRadius: 16,
    alignItems: 'center',
    justifyContent: 'center',
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.18)',
    backgroundColor: 'rgba(255,255,255,0.06)',
    paddingHorizontal: 18,
  },
  bootstrapLoaderSecondaryButtonText: {
    color: '#FFFFFF',
    fontSize: 14,
    fontWeight: '700',
  },
  header: {
    marginHorizontal: 16,
    marginTop: 12,
    marginBottom: 10,
    padding: 18,
    borderRadius: 28,
    borderWidth: 1,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 14,
  },
  appPageBanner: {
    marginBottom: 14,
    overflow: 'hidden',
    position: 'relative',
    minHeight: 84,
  },
  appPageBannerHome: {
    minHeight: 96,
  },
  appPageBannerGradient: {
    ...StyleSheet.absoluteFillObject,
  },
  appPageBannerInner: {
    paddingHorizontal: 20,
    paddingTop: 14,
    paddingBottom: 14,
    minHeight: 84,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 12,
  },
  appPageBannerInnerHome: {
    minHeight: 96,
    paddingTop: 18,
    paddingBottom: 18,
  },
  appPageBannerBrandRow: {
    flex: 1,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    minWidth: 0,
  },
  appPageBannerBrandMark: {
    width: 42,
    height: 42,
    borderRadius: 14,
    overflow: 'hidden',
    backgroundColor: '#FFFFFF',
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.18)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  appPageBannerBrandImage: {
    width: '100%',
    height: '100%',
    backgroundColor: '#FFFFFF',
    resizeMode: 'contain',
  },
  appPageBannerBrandInitial: {
    color: '#FFFFFF',
    fontSize: 16,
    fontWeight: '800',
  },
  appPageBannerCopy: {
    flex: 1,
    minWidth: 0,
    paddingRight: 12,
  },
  appPageBannerTitle: {
    fontSize: 20,
    fontWeight: '700',
    lineHeight: 24,
  },
  appPageBannerTitleHome: {
    fontSize: 22,
    lineHeight: 28,
  },
  appPageBannerSubtitle: {
    marginTop: 4,
    fontSize: 12,
    lineHeight: 17,
  },
  appPageBannerIconWrapBold: {
    width: 46,
    height: 46,
    borderRadius: 14,
    backgroundColor: 'rgba(255,255,255,0.14)',
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.18)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  appPageBannerIconWrapSoft: {
    width: 46,
    height: 46,
    borderRadius: 14,
    backgroundColor: 'rgba(255,255,255,0.72)',
    borderWidth: 1,
    borderColor: 'rgba(76,29,149,0.12)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  appPageBannerActionRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
  },
  appPageBannerSide: {
    minWidth: 92,
    minHeight: 42,
    justifyContent: 'center',
  },
  appPageBannerSideHome: {
    minWidth: 108,
    minHeight: 42,
  },
  appPageBannerSideRight: {
    alignItems: 'flex-end',
  },
  appPageBannerCenterContent: {
    position: 'absolute',
    left: 92,
    right: 92,
    top: 14,
    bottom: 14,
    alignItems: 'center',
    justifyContent: 'center',
  },
  appPageBannerCenterContentHome: {
    left: 108,
    right: 108,
    top: 18,
    bottom: 18,
  },
  appPageBannerCenterInline: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
  },
  appPageBannerCenterIconBadge: {
    width: 24,
    height: 24,
    borderRadius: 999,
    backgroundColor: 'rgba(255,255,255,0.16)',
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.22)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  appPageBannerCenterInlineTitle: {
    color: '#FFFFFF',
    fontSize: 20,
    lineHeight: 24,
    fontWeight: '800',
  },
  appPageBannerTitleCentered: {
    textAlign: 'center',
  },
  appPageBannerSubtitleCentered: {
    textAlign: 'center',
  },
  appPageBannerActionButtonSoft: {
    width: 42,
    height: 42,
    borderRadius: 14,
    backgroundColor: 'rgba(255,255,255,0.14)',
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.18)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  appPageBannerActionButtonDisabled: {
    opacity: 0.46,
  },
  appHeaderAvatarImage: {
    width: 38,
    height: 38,
    borderRadius: 12,
  },
  appHeaderAvatarFallback: {
    width: 38,
    height: 38,
    borderRadius: 12,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: 'rgba(255,255,255,0.18)',
  },
  appHeaderAvatarFallbackText: {
    color: '#FFFFFF',
    fontSize: 14,
    fontWeight: '800',
  },
  appPageBannerRankPillSoft: {
    minWidth: 74,
    height: 34,
    paddingHorizontal: 12,
    borderRadius: 12,
    backgroundColor: 'rgba(255,255,255,0.14)',
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.18)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  appPageBannerRankTextSoft: {
    color: '#FFFFFF',
    fontSize: 13,
    fontWeight: '700',
  },
  headerActions: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
  },
  iconButton: {
    width: 42,
    height: 42,
    borderRadius: 16,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  badge: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    paddingHorizontal: 12,
    paddingVertical: 10,
    borderRadius: 999,
  },
  badgeText: {
    fontWeight: '700',
  },
  scrollContent: {
    paddingHorizontal: 16,
    paddingBottom: 136,
    gap: 20,
  },
  homeHeaderLeftRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
  },
  homeHeaderGreetingWrap: {
    minWidth: 0,
    flexShrink: 1,
  },
  homeHeaderLogoWrap: {
    width: 42,
    height: 42,
    borderRadius: 14,
    backgroundColor: '#FFFFFF',
    alignItems: 'center',
    justifyContent: 'center',
    overflow: 'hidden',
  },
  homeHeaderLogo: {
    width: 42,
    height: 42,
    resizeMode: 'contain',
    backgroundColor: '#FFFFFF',
  },
  homeHeaderLogoText: {
    color: '#FFFFFF',
    fontSize: 22,
    fontWeight: '900',
  },
  homeHeaderGreeting: {
    color: 'rgba(255,255,255,0.78)',
    fontSize: 11,
    fontWeight: '700',
    lineHeight: 13,
  },
  homeHeaderStudentName: {
    marginTop: 1,
    color: '#FFFFFF',
    fontSize: 15,
    fontWeight: '800',
    lineHeight: 18,
  },
  homeHeaderNotifyDot: {
    position: 'absolute',
    top: 7,
    right: 8,
    width: 9,
    height: 9,
    borderRadius: 9,
    backgroundColor: '#EF4444',
  },
  notificationUnreadDot: {
    width: 8,
    height: 8,
    borderRadius: 999,
    backgroundColor: '#EF4444',
  },
  notificationClearButton: {
    paddingHorizontal: 12,
    paddingVertical: 8,
    borderRadius: 999,
    borderWidth: 1,
  },
  homeScreen: {
    paddingTop: Platform.OS === 'android' ? 4 : 0,
  },
  homeBannerTrack: {
    gap: 12,
  },
  homePremiumAiCard: {
    backgroundColor: '#FAF5FF',
    borderRadius: 26,
    padding: 20,
    borderWidth: 1,
    borderColor: '#E9D5FF',
    shadowColor: '#0F172A',
    shadowOffset: { width: 0, height: 10 },
    shadowOpacity: 0.08,
    shadowRadius: 20,
    elevation: 5,
  },
  homeBannerImage: {
    ...StyleSheet.absoluteFillObject,
  },
  homeBannerImageOnly: {
    ...StyleSheet.absoluteFillObject,
  },
  homeBannerImageOverlay: {
    ...StyleSheet.absoluteFillObject,
  },
  homePremiumAiTop: {
    width: '100%',
    position: 'relative',
    minHeight: 70,
  },
  homePremiumAiCopy: {
    flex: 1,
    minWidth: 0,
    paddingRight: 82,
  },
  homePremiumAiEyebrow: {
    color: '#6D28D9',
    fontSize: 13,
    fontWeight: '900',
    letterSpacing: 0.6,
    marginBottom: 12,
    textTransform: 'uppercase',
  },
  homePremiumAiTitle: {
    color: '#111827',
    fontSize: 24,
    fontWeight: '900',
    lineHeight: 30,
  },
  homePremiumAiSubtitle: {
    color: '#64748B',
    fontSize: 15,
    lineHeight: 22,
    marginTop: 10,
  },
  homePremiumTargetBox: {
    width: 70,
    height: 70,
    position: 'absolute',
    top: -8,
    right: 0,
    alignItems: 'center',
    justifyContent: 'flex-start',
  },
  homePremiumTargetArtContainer: {
    width: 70,
    height: 70,
    marginTop: -2,
    justifyContent: 'flex-start',
  },
  homePremiumBadgeRow: {
    flexDirection: 'row',
    gap: 10,
    marginTop: 16,
    alignItems: 'stretch',
    width: '100%',
    justifyContent: 'space-between',
  },
  homePremiumBadge: {
    backgroundColor: '#FFFFFF',
    borderRadius: 14,
    paddingVertical: 11,
    paddingHorizontal: 8,
    alignItems: 'center',
    justifyContent: 'center',
    alignSelf: 'flex-start',
  },
  homePremiumBadgeText: {
    color: '#111827',
    fontSize: 12,
    fontWeight: '800',
    textAlign: 'center',
  },
  homePremiumDanger: {
    color: '#EF4444',
    fontWeight: '900',
  },
  homePremiumSuccess: {
    color: '#16A34A',
    fontWeight: '900',
  },
  homePremiumPrimaryButtonWrap: {
    marginTop: 1,
    borderRadius: 16,
    overflow: 'hidden',
  },
  homePremiumPrimaryCta: {
    height: 56,
    borderRadius: 16,
    marginTop: 16,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 12,
  },
  homePremiumPrimaryCtaText: {
    color: '#FFFFFF',
    fontSize: 18,
    fontWeight: '900',
  },
  homePremiumDots: {
    flexDirection: 'row',
    alignSelf: 'center',
    gap: 4,
    marginVertical: 0,
  },
  homePremiumDot: {
    width: 4,
    height: 4,
    borderRadius: 4,
    backgroundColor: '#CBD5E1',
  },
  homePremiumDotActive: {
    backgroundColor: '#6D28D9',
    width: 10,
  },
  homePremiumStatsRow: {
    flexDirection: 'row',
    gap: 10,
  },
  homePremiumStatsRowWrap: {
    flexWrap: 'wrap',
  },
  homePremiumStatCard: {
    flex: 1,
    minHeight: 170,
    backgroundColor: '#FFFFFF',
    borderRadius: 22,
    padding: 14,
    borderWidth: 1,
    borderColor: '#E5E7EB',
    shadowColor: '#0F172A',
    shadowOffset: { width: 0, height: 8 },
    shadowOpacity: 0.07,
    shadowRadius: 16,
    elevation: 4,
  },
  homePremiumStatCardContent: {
    flex: 1,
  },
  homePremiumStatIcon: {
    width: 38,
    height: 38,
    borderRadius: 14,
    backgroundColor: '#F3E8FF',
    alignItems: 'center',
    justifyContent: 'center',
  },
  homePremiumStatTopRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    justifyContent: 'space-between',
    width: '100%',
  },
  homePremiumStatLabelWrap: {
    minHeight: 14,
    marginTop: 2,
    width: '100%',
    justifyContent: 'center',
  },
  homePremiumStatLabel: {
    marginTop: 10,
    color: '#334155',
    fontSize: 13,
    fontWeight: '800',
  },
  homePremiumRingWrap: {
    alignItems: 'center',
    justifyContent: 'center',
  },
  homePremiumRingInner: {
    alignItems: 'center',
    justifyContent: 'center',
  },
  homePremiumRingSvg: {
    position: 'absolute',
    top: 0,
    left: 0,
  },
  homePremiumRingValue: {
    color: '#111827',
    fontSize: 20,
    fontWeight: '900',
    textAlign: 'center',
    paddingHorizontal: 2,
  },
  homePremiumRingValueStack: {
    alignItems: 'center',
    justifyContent: 'center',
    gap: 0,
  },
  homePremiumRingValuePrimary: {
    paddingHorizontal: 0,
  },
  homePremiumRingValueSecondary: {
    paddingHorizontal: 0,
    fontWeight: '800',
    textTransform: 'uppercase',
  },
  homePremiumStatusPill: {
    alignSelf: 'flex-start',
    paddingHorizontal: 8,
    paddingVertical: 5,
    borderRadius: 999,
    marginTop: 6,
  },
  homePremiumStatMetaBlock: {
    width: '100%',
    alignItems: 'flex-start',
    paddingHorizontal: 2,
    marginTop: 4,
  },
  homePremiumStatusDanger: {
    backgroundColor: '#FEE2E2',
  },
  homePremiumStatusWarning: {
    backgroundColor: '#FEF3C7',
  },
  homePremiumStatusSuccess: {
    backgroundColor: '#DCFCE7',
  },
  homePremiumStatusText: {
    fontSize: 10,
    fontWeight: '900',
  },
  homePremiumStatusDangerText: {
    color: '#DC2626',
  },
  homePremiumStatusWarningText: {
    color: '#B45309',
  },
  homePremiumStatusSuccessText: {
    color: '#15803D',
  },
  homePremiumStatFooter: {
    color: '#334155',
    fontSize: 11,
    marginTop: 10,
    lineHeight: 15,
  },
  homePremiumMockCard: {
    marginTop: 18,
    backgroundColor: '#EFF6FF',
    borderRadius: 24,
    padding: 18,
    borderWidth: 1,
    borderColor: '#DBEAFE',
    shadowColor: '#0F172A',
    shadowOffset: { width: 0, height: 8 },
    shadowOpacity: 0.07,
    shadowRadius: 16,
    elevation: 4,
  },
  homePremiumMockTop: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 14,
  },
  homePremiumMockIcon: {
    width: 62,
    height: 62,
    borderRadius: 22,
    backgroundColor: '#2563EB',
    alignItems: 'center',
    justifyContent: 'center',
  },
  homePremiumMockIllustration: {
    width: 70,
    alignItems: 'center',
  },
  homePremiumSectionTitle: {
    color: '#111827',
    fontSize: 22,
    fontWeight: '900',
  },
  homePremiumMuted: {
    color: '#64748B',
    fontSize: 13,
    marginTop: 4,
    lineHeight: 18,
  },
  homePremiumMockSubtitle: {
    color: '#475569',
    fontSize: 14,
    lineHeight: 20,
    marginTop: 8,
  },
  homePremiumMockCta: {
    height: 54,
    borderRadius: 15,
    marginTop: 16,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 10,
  },
  homePremiumMockCtaText: {
    color: '#FFFFFF',
    fontSize: 16,
    fontWeight: '900',
  },
  homePremiumSectionHeader: {
    marginTop: 20,
    marginBottom: 12,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
  },
  homePremiumViewAll: {
    color: '#6D28D9',
    fontSize: 15,
    fontWeight: '900',
  },
  homePremiumExamCard: {
    backgroundColor: '#FFFFFF',
    borderRadius: 22,
    padding: 16,
    minHeight: 96,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 14,
    borderWidth: 1,
    borderColor: '#E5E7EB',
    shadowColor: '#0F172A',
    shadowOffset: { width: 0, height: 8 },
    shadowOpacity: 0.06,
    shadowRadius: 15,
    elevation: 3,
  },
  homePremiumExamIcon: {
    width: 58,
    height: 58,
    borderRadius: 18,
    backgroundColor: '#F3E8FF',
    alignItems: 'center',
    justifyContent: 'center',
  },
  homePremiumExamTitle: {
    color: '#111827',
    fontSize: 18,
    fontWeight: '900',
  },
  homePremiumCurrentBadge: {
    alignSelf: 'flex-start',
    marginTop: 8,
    backgroundColor: '#EDE9FE',
    borderRadius: 999,
    paddingHorizontal: 10,
    paddingVertical: 5,
  },
  homePremiumCurrentBadgeText: {
    color: '#5B21B6',
    fontSize: 11,
    fontWeight: '900',
  },
  homePremiumArrowCircle: {
    width: 42,
    height: 42,
    borderRadius: 42,
    backgroundColor: '#F8FAFC',
    alignItems: 'center',
    justifyContent: 'center',
  },
  homePremiumEmptyCard: {
    backgroundColor: '#FFFFFF',
    borderRadius: 20,
    padding: 18,
    borderWidth: 1,
    borderColor: '#E5E7EB',
  },
  homePremiumEmptyTitle: {
    color: '#111827',
    fontSize: 16,
    fontWeight: '900',
  },
  homePremiumReferBanner: {
    marginTop: 16,
    backgroundColor: '#FFFBEB',
    borderRadius: 22,
    padding: 14,
    minHeight: 84,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    borderWidth: 1,
    borderColor: '#FEF3C7',
    shadowColor: '#0F172A',
    shadowOffset: { width: 0, height: 8 },
    shadowOpacity: 0.06,
    shadowRadius: 14,
    elevation: 3,
  },
  homePremiumReferEmoji: {
    fontSize: 38,
  },
  homePremiumReferTitle: {
    color: '#111827',
    fontSize: 17,
    fontWeight: '900',
  },
  homePremiumInviteBtn: {
    minHeight: 46,
    borderRadius: 14,
    paddingHorizontal: 14,
    backgroundColor: '#6D28D9',
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 4,
  },
  homePremiumInviteText: {
    color: '#FFFFFF',
    fontSize: 13,
    fontWeight: '900',
  },
  homeBannerCard: {
    borderRadius: 24,
    borderWidth: 1,
    padding: 18,
    minHeight: 156,
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    shadowColor: '#0F172A',
    shadowOpacity: 0.06,
    shadowRadius: 12,
    shadowOffset: { width: 0, height: 6 },
    elevation: 3,
  },
  homeBannerCardBlue: {
    backgroundColor: '#EEF2FF',
  },
  homeBannerCardOrange: {
    backgroundColor: '#F3E8FF',
  },
  homeBannerCardViolet: {
    backgroundColor: '#EDE9FE',
  },
  homeBannerCardGreen: {
    backgroundColor: '#ECFEFF',
  },
  homeBannerCopy: {
    flex: 1,
    paddingRight: 12,
  },
  homeBannerEyebrow: {
    fontSize: 10,
    fontWeight: '700',
    textTransform: 'uppercase',
    letterSpacing: 1.2,
  },
  homeBannerTitle: {
    marginTop: 8,
    fontSize: 20,
    fontWeight: '800',
    lineHeight: 24,
  },
  homeBannerSubtitle: {
    marginTop: 8,
    fontSize: 12,
    lineHeight: 18,
  },
  homeBannerCta: {
    marginTop: 12,
    alignSelf: 'flex-start',
    borderRadius: 999,
    paddingHorizontal: 12,
    paddingVertical: 7,
    backgroundColor: 'rgba(255,255,255,0.86)',
  },
  homeBannerCtaText: {
    fontSize: 11,
    fontWeight: '700',
    color: '#311A8B',
  },
  homeBannerVisual: {
    width: 88,
    height: 88,
    borderRadius: 24,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
    position: 'relative',
    overflow: 'hidden',
  },
  homeBannerVisualGlow: {
    position: 'absolute',
    width: 52,
    height: 52,
    borderRadius: 26,
    top: 6,
    left: 10,
    opacity: 0.85,
  },
  homeBannerVisualScreen: {
    width: 54,
    height: 54,
    borderRadius: 18,
    borderWidth: 1,
    paddingHorizontal: 10,
    paddingVertical: 11,
    justifyContent: 'space-between',
  },
  homeBannerVisualBar: {
    height: 5,
    borderRadius: 999,
  },
  homeBannerVisualBarWide: {
    width: '100%',
  },
  homeBannerVisualBarShort: {
    width: '62%',
  },
  homeBannerVisualCard: {
    position: 'absolute',
    right: 8,
    bottom: 10,
    width: 42,
    height: 30,
    borderRadius: 14,
    borderWidth: 1,
    transform: [{ rotate: '14deg' }],
    paddingHorizontal: 8,
    paddingVertical: 8,
    justifyContent: 'space-between',
  },
  homeBannerVisualCardLine: {
    height: 4,
    borderRadius: 999,
    width: '100%',
  },
  homeBannerVisualCardLineShort: {
    width: '70%',
  },
  homeBannerVisualBadge: {
    position: 'absolute',
    top: -2,
    right: -2,
    width: 34,
    height: 34,
    borderRadius: 17,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  homeBannerVisualBadgeText: {
    fontSize: 13,
    fontWeight: '800',
  },
  homeBannerDots: {
    marginTop: 10,
    flexDirection: 'row',
    justifyContent: 'center',
    gap: 8,
  },
  homeBannerDot: {
    width: 8,
    height: 8,
    borderRadius: 999,
    backgroundColor: 'rgba(148,163,184,0.35)',
  },
  homeBannerDotActive: {
    width: 14,
  },
  homeStatsGrid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    justifyContent: 'space-between',
    gap: 10,
  },
  homeStatCard: {
    width: '48.5%',
    borderRadius: 20,
    borderWidth: 1,
    paddingHorizontal: 12,
    paddingVertical: 11,
    overflow: 'hidden',
    shadowColor: '#0F172A',
    shadowOpacity: 0.04,
    shadowRadius: 10,
    shadowOffset: { width: 0, height: 4 },
    elevation: 2,
  },
  homeStatIconWrap: {
    width: 38,
    height: 38,
    borderRadius: 15,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  homeStatLabel: {
    marginTop: 10,
    fontSize: 12,
    fontWeight: '700',
  },
  homeStatValue: {
    marginTop: 4,
    fontSize: 18,
    fontWeight: '800',
  },
  homeStatGlow: {
    position: 'absolute',
    right: -16,
    top: -10,
    width: 58,
    height: 58,
    borderRadius: 29,
    opacity: 0.85,
  },
  homeStatProgressTrack: {
    marginTop: 12,
    height: 5,
    borderRadius: 999,
    overflow: 'hidden',
  },
  homeStatProgressFill: {
    height: '100%',
    borderRadius: 999,
  },
  homeActionCard: {
    borderRadius: 24,
    borderWidth: 1,
    padding: 16,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 12,
    shadowOpacity: 0.1,
    shadowRadius: 16,
    shadowOffset: { width: 0, height: 8 },
    elevation: 3,
  },
  homeActionCardMentor: {
    backgroundColor: '#F5F3FF',
  },
  homeActionCardMock: {
    backgroundColor: '#EEF2FF',
  },
  homeActionCopy: {
    flex: 1,
  },
  homeActionTitle: {
    fontSize: 18,
    fontWeight: '800',
  },
  homeActionSubtitle: {
    marginTop: 6,
    fontSize: 12,
    lineHeight: 18,
  },
  homeCoachPreview: {
    marginTop: 12,
    borderRadius: 18,
    borderWidth: 1,
    paddingHorizontal: 12,
    paddingVertical: 10,
  },
  homeCoachPreviewLabel: {
    fontSize: 10,
    fontWeight: '800',
    textTransform: 'uppercase',
    letterSpacing: 1.2,
  },
  homeCoachPreviewText: {
    marginTop: 6,
    fontSize: 12,
    lineHeight: 18,
  },
  homeCoachPreviewChipRow: {
    marginTop: 10,
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 8,
  },
  homeCoachPreviewChip: {
    borderRadius: 999,
    borderWidth: 1,
    paddingHorizontal: 10,
    paddingVertical: 6,
  },
  homeCoachPreviewChipText: {
    fontSize: 10,
    fontWeight: '700',
  },
  homeActionButton: {
    marginTop: 12,
    alignSelf: 'flex-start',
    minHeight: 38,
    borderRadius: 999,
    paddingHorizontal: 14,
    alignItems: 'center',
    justifyContent: 'center',
  },
  homeActionButtonText: {
    color: '#ffffff',
    fontSize: 12,
    fontWeight: '800',
  },
  homeActionVisual: {
    width: 76,
    height: 76,
    position: 'relative',
    alignItems: 'center',
    justifyContent: 'center',
  },
  homeActionVisualGlow: {
    position: 'absolute',
    width: 62,
    height: 62,
    borderRadius: 31,
    opacity: 0.85,
  },
  homeActionPanel: {
    position: 'absolute',
    borderRadius: 20,
    borderWidth: 1,
  },
  homeActionPanelBack: {
    width: 52,
    height: 52,
    right: 2,
    bottom: 4,
    transform: [{ rotate: '12deg' }],
    opacity: 0.9,
  },
  homeActionPanelFront: {
    width: 58,
    height: 58,
    left: 0,
    top: 0,
    alignItems: 'center',
    justifyContent: 'center',
    shadowOpacity: 0.12,
    shadowRadius: 12,
    shadowOffset: { width: 0, height: 8 },
    elevation: 2,
  },
  homeActionPanelContent: {
    alignItems: 'center',
    gap: 6,
  },
  homeActionPanelLine: {
    width: 22,
    height: 4,
    borderRadius: 999,
  },
  homeActionPanelLineShort: {
    width: 14,
  },
  homeCategoriesSection: {
    gap: 12,
  },
  homeSectionTitle: {
    fontSize: 15,
    fontWeight: '700',
  },
  homeCategoriesGrid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    justifyContent: 'space-between',
    gap: 12,
  },
  homeCategoryCard: {
    width: '48.2%',
    borderRadius: 22,
    borderWidth: 1,
    padding: 14,
    minHeight: 128,
    shadowOpacity: 0.08,
    shadowRadius: 14,
    shadowOffset: { width: 0, height: 8 },
    elevation: 2,
  },
  homeCategoryIconWrap: {
    width: 36,
    height: 36,
    borderRadius: 14,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  homeCategoryArt: {
    position: 'relative',
    height: 44,
    justifyContent: 'center',
    alignSelf: 'flex-start',
  },
  homeCategoryArtGlow: {
    position: 'absolute',
    width: 42,
    height: 42,
    borderRadius: 21,
    left: 2,
    top: 0,
    opacity: 0.7,
  },
  homeCategoryArtStrip: {
    position: 'absolute',
    left: 30,
    top: 24,
    width: 30,
    height: 8,
    borderRadius: 999,
    opacity: 0.85,
  },
  homeCategoryArtDot: {
    position: 'absolute',
    right: -6,
    top: 2,
    width: 12,
    height: 12,
    borderRadius: 999,
    backgroundColor: '#ffffff',
    opacity: 0.88,
  },
  homeCategoryTitle: {
    marginTop: 18,
    fontSize: 14,
    fontWeight: '700',
    lineHeight: 18,
  },
  homeCategoryStatus: {
    marginTop: 12,
    alignSelf: 'flex-start',
    borderRadius: 999,
    paddingHorizontal: 10,
    paddingVertical: 6,
    fontSize: 10,
    fontWeight: '700',
    textTransform: 'uppercase',
    overflow: 'hidden',
  },
  homeCategoryStatusActive: {},
  homeCategoryStatusMuted: {},
  homeReferralCard: {
    borderRadius: 24,
    borderWidth: 1,
    padding: 16,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 12,
    shadowOpacity: 0.1,
    shadowRadius: 16,
    shadowOffset: { width: 0, height: 8 },
    elevation: 3,
  },
  profileScreen: {
    gap: 10,
    paddingBottom: 125,
  },
  profileCard: {
    borderRadius: 20,
    borderWidth: 1,
    padding: 14,
    shadowOpacity: 0.05,
    shadowRadius: 12,
    shadowOffset: { width: 0, height: 4 },
    elevation: 2,
  },
  profileHeaderRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 14,
  },
  profileHeaderTop: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    justifyContent: 'space-between',
    gap: 12,
  },
  profileHeaderName: {
    fontSize: 20,
    fontWeight: '800',
    lineHeight: 24,
  },
  profileSecondaryText: {
    fontSize: 13,
    lineHeight: 18,
    marginTop: 3,
  },
  profilePremiumBadge: {
    borderRadius: 999,
    paddingHorizontal: 10,
    paddingVertical: 5,
  },
  profilePremiumBadgeText: {
    fontSize: 11,
    fontWeight: '700',
  },
  profileUpgradeButton: {
    borderRadius: 999,
    borderWidth: 1,
    paddingHorizontal: 12,
    paddingVertical: 7,
  },
  profileUpgradeText: {
    fontSize: 11,
    fontWeight: '700',
  },
  profileCoinsRow: {
    marginTop: 8,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
  },
  profileCoinsText: {
    fontSize: 12,
    lineHeight: 17,
  },
  profileAvatarWrap: {
    position: 'relative',
    width: 64,
    height: 64,
  },
  profileAvatarImage: {
    width: 64,
    height: 64,
    borderRadius: 999,
    alignItems: 'center',
    justifyContent: 'center',
  },
  profileAvatarText: {
    fontSize: 22,
    fontWeight: '800',
  },
  profileAvatarOverlay: {
    position: 'absolute',
    right: -2,
    bottom: -2,
    width: 22,
    height: 22,
    borderRadius: 999,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  profileAccordionHeader: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
  },
  profileAccordionBody: {
    marginTop: 12,
    gap: 12,
  },
  profileSectionTitle: {
    fontSize: 15,
    fontWeight: '900',
    lineHeight: 19,
    marginBottom: 4,
  },
  profileStatsList: {
    gap: 10,
  },
  profileStatRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
  },
  profileProgressTrack: {
    marginTop: 2,
    height: 6,
    borderRadius: 999,
    overflow: 'hidden',
  },
  profileProgressFill: {
    height: '100%',
    borderRadius: 999,
  },
  profileListRow: {
    minHeight: 38,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    paddingVertical: 0,
  },
  profileListRowLeft: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
  },
  profileRowLabel: {
    fontSize: 13.5,
    lineHeight: 18,
  },
  profileLearningRow: {
    minHeight: 44,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 12,
  },
  profileLearningLabelWrap: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    flex: 1,
  },
  profileToggle: {
    width: 46,
    height: 28,
    borderRadius: 999,
    padding: 4,
    justifyContent: 'center',
  },
  profileToggleKnob: {
    width: 20,
    height: 20,
    borderRadius: 999,
    backgroundColor: '#fff',
  },
  profileSpeedGroup: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
  },
  profileSpeedChip: {
    minHeight: 32,
    borderRadius: 999,
    borderWidth: 1,
    paddingHorizontal: 10,
    alignItems: 'center',
    justifyContent: 'center',
  },
  profileSpeedChipText: {
    fontSize: 12,
    fontWeight: '600',
  },
  profileSubHeader: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    marginBottom: 4,
  },
  profileSubTitle: {
    fontSize: 22,
    fontWeight: '700',
    lineHeight: 28,
  },
  profileEditHero: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 14,
    marginBottom: 16,
  },
  profileFormStack: {
    gap: 12,
  },
  profileFieldWrap: {
    gap: 6,
  },
  profileFieldLabel: {
    fontSize: 13,
    fontWeight: '500',
  },
  profileFieldInput: {
    minHeight: 48,
    borderRadius: 12,
    borderWidth: 1,
    paddingHorizontal: 12,
    paddingVertical: 12,
    fontSize: 14,
  },
  profileFieldError: {
    fontSize: 12,
    lineHeight: 16,
    color: '#f43f5e',
  },
  profileAvatarProgressOverlay: {
    position: 'absolute',
    inset: 0,
    alignItems: 'center',
    justifyContent: 'center',
  },
  profileAvatarProgressSvg: {
    position: 'absolute',
    top: 0,
    left: 0,
  },
  profileAvatarProgressCore: {
    minWidth: 38,
    minHeight: 38,
    paddingHorizontal: 8,
    borderRadius: 999,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: 'rgba(15,23,42,0.72)',
  },
  profileAvatarProgressText: {
    color: '#FFFFFF',
    fontSize: 11,
    fontWeight: '800',
  },
  profileRulesCard: {
    borderWidth: 1,
    borderRadius: 14,
    padding: 12,
    gap: 4,
  },
  profileRulesTitle: {
    fontSize: 12,
    fontWeight: '700',
    marginBottom: 4,
  },
  profileRulesText: {
    fontSize: 12,
    lineHeight: 17,
  },
  profileSelectTrigger: {
    minHeight: 48,
    borderRadius: 12,
    borderWidth: 1,
    paddingHorizontal: 12,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
  },
  profileSelectValue: {
    flex: 1,
    fontSize: 13,
    fontWeight: '600',
  },
  profileSelectMenu: {
    marginTop: 8,
    borderWidth: 1,
    borderRadius: 12,
    overflow: 'hidden',
  },
  profileSelectMenuScroll: {
    maxHeight: 220,
  },
  profileSelectOption: {
    minHeight: 44,
    justifyContent: 'center',
    paddingHorizontal: 12,
    paddingVertical: 10,
  },
  profileSelectOptionText: {
    fontSize: 13,
    lineHeight: 18,
    fontWeight: '500',
  },
  profilePrimaryButton: {
    minHeight: 50,
    borderRadius: 14,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 20,
  },
  profilePrimaryButtonText: {
    color: '#fff',
    fontSize: 15,
    fontWeight: '700',
  },
  communityScreen: {
    flex: 1,
    gap: 0,
    justifyContent: 'flex-start',
  },
  communityHeading: {
    marginBottom: 0,
  },
  communityHeaderPlaceholder: {
    width: 40,
    height: 40,
  },
  communityIconButton: {
    width: 40,
    height: 40,
    borderRadius: 10,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  communitySearchWrap: {
    paddingHorizontal: 16,
    marginBottom: 12,
  },
  communitySearchInputWrap: {
    height: 48,
    borderRadius: 10,
    borderWidth: 1,
    paddingHorizontal: 14,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
  },
  communitySearchInput: {
    flex: 1,
    fontSize: 14,
    paddingVertical: 0,
  },
  communityFilterScroller: {
    height: 48,
    marginTop: 0,
    marginBottom: 8,
  },
  communityTopRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    marginBottom: 8,
  },
  communityGuidelinesButton: {
    flex: 1,
    minHeight: 42,
    borderRadius: 14,
    borderWidth: 1,
    paddingHorizontal: 12,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
  },
  communityGuidelinesButtonText: {
    fontSize: 12.5,
    fontWeight: '700',
    lineHeight: 16,
  },
  communityMutedButton: {
    minHeight: 42,
    borderRadius: 14,
    borderWidth: 1,
    paddingHorizontal: 12,
    alignItems: 'center',
    justifyContent: 'center',
  },
  communityMutedButtonText: {
    fontSize: 11.5,
    fontWeight: '700',
    lineHeight: 15,
  },
  communityFilterRow: {
    minHeight: 48,
    gap: 8,
    paddingVertical: 6,
    alignItems: 'center',
  },
  communityFilterChip: {
    height: 36,
    borderRadius: 16,
    borderWidth: 1,
    paddingHorizontal: 16,
    justifyContent: 'center',
    alignSelf: 'flex-start',
    flexShrink: 0,
  },
  communityFilterChipText: {
    fontSize: 13,
    lineHeight: 16,
    fontWeight: '700',
  },
  communityFeedList: {
    paddingTop: 0,
    paddingBottom: 0,
    justifyContent: 'flex-start',
    flexGrow: 0,
  },
  communityBodyContent: {
    paddingTop: 0,
    justifyContent: 'flex-start',
  },
  communityFeedFlatList: {
    width: '100%',
    alignSelf: 'stretch',
    flexGrow: 0,
  },
  communityCard: {
    height: 155,
    marginBottom: 10,
    padding: 12,
    borderRadius: 18,
    borderWidth: 1,
    shadowOpacity: 0.06,
    shadowRadius: 10,
    shadowOffset: { width: 0, height: 4 },
    elevation: 1,
    overflow: 'hidden',
  },
  communityCardExpanded: {
    height: undefined,
  },
  communityCardHeader: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    minHeight: 34,
  },
  communityCardUserRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    flex: 1,
  },
  communityCardHeaderRight: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    marginLeft: 8,
  },
  communityCardIdentity: {
    flex: 1,
  },
  communityAvatar: {
    width: 34,
    height: 34,
    borderRadius: 17,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  communityAvatarText: {
    fontSize: 13,
    fontWeight: '700',
  },
  communityUserName: {
    fontSize: 13.5,
    fontWeight: '700',
    lineHeight: 17,
  },
  communityTimeText: {
    marginTop: 2,
    fontSize: 10.5,
    lineHeight: 13,
  },
  communityStatusPill: {
    minHeight: 24,
    borderRadius: 999,
    paddingHorizontal: 10,
    alignItems: 'center',
    justifyContent: 'center',
  },
  communityStatusPillText: {
    fontSize: 10,
    fontWeight: '700',
  },
  communityTagRow: {
    gap: 6,
    marginTop: 8,
    minHeight: 22,
  },
  communityListTag: {
    borderRadius: 999,
    backgroundColor: '#F5F3FF',
    paddingHorizontal: 8,
    height: 20,
    alignItems: 'center',
    justifyContent: 'center',
  },
  communityListTagText: {
    fontSize: 9.5,
    lineHeight: 12,
    color: '#6D28D9',
    fontWeight: '700',
  },
  communityCardContentRow: {
    marginTop: 8,
    flexDirection: 'row',
    gap: 10,
    alignItems: 'flex-start',
  },
  communityCardContentRowWithImage: {
    minHeight: 72,
  },
  communityCardCopy: {
    flex: 1,
    minWidth: 0,
  },
  communityCardTitle: {
    fontSize: 15,
    fontWeight: '700',
    lineHeight: 18,
  },
  communityCardDescription: {
    marginTop: 6,
    fontSize: 12,
    lineHeight: 15,
  },
  communityCardImage: {
    width: '100%',
    height: 72,
    maxHeight: 72,
    borderRadius: 14,
    overflow: 'hidden',
  },
  communityCardImageExpanded: {
    height: 220,
    maxHeight: 220,
    marginTop: 8,
  },
  communityCardImageCompact: {
    width: 72,
    flexShrink: 0,
  },
  communitySvgFallback: {
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
    borderWidth: 1,
    borderColor: '#cbd5e1',
  },
  communitySvgFallbackText: {
    fontSize: 12,
    lineHeight: 17,
    color: '#64748b',
    fontWeight: '500',
  },
  communityCardFooter: {
    marginTop: 'auto',
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 12,
    minHeight: 26,
  },
  communityFooterAction: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
  },
  communityFooterText: {
    fontSize: 11,
    lineHeight: 14,
  },
  communitySolvedBadge: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    borderRadius: 999,
    borderWidth: 1,
    paddingHorizontal: 10,
    minHeight: 24,
    justifyContent: 'center',
  },
  communitySolvedText: {
    fontSize: 10,
    fontWeight: '700',
  },
  communitySolveButton: {
    minHeight: 24,
    borderRadius: 999,
    paddingHorizontal: 10,
    justifyContent: 'center',
  },
  communitySolveButtonText: {
    fontSize: 10,
    fontWeight: '700',
  },
  communityFooterSpacer: {
    width: 12,
  },
  communityThreadContainer: {
    flex: 1,
    minHeight: 0,
  },
  communityThreadShell: {
    flex: 1,
    minHeight: 0,
  },
  communityThreadListView: {
    flex: 1,
    minHeight: 0,
  },
  communityThreadList: {
    paddingTop: 0,
  },
  communitySortRow: {
    flexDirection: 'row',
    justifyContent: 'flex-end',
    gap: 8,
    paddingHorizontal: 16,
    paddingBottom: 12,
  },
  communitySortChip: {
    borderRadius: 999,
    borderWidth: 1,
    paddingHorizontal: 10,
    paddingVertical: 6,
  },
  communitySortChipText: {
    fontSize: 12,
    lineHeight: 17,
  },
  communityImageViewerOverlay: {
    flex: 1,
    backgroundColor: 'rgba(2,6,23,0.92)',
  },
  communityImageViewerBackdrop: {
    ...StyleSheet.absoluteFillObject,
  },
  communityImageViewerSafe: {
    flex: 1,
  },
  communityImageViewerHeader: {
    paddingHorizontal: 16,
    paddingTop: 6,
    alignItems: 'flex-end',
  },
  communityImageViewerClose: {
    width: 38,
    height: 38,
    borderRadius: 19,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: 'rgba(15,23,42,0.58)',
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.14)',
  },
  communityImageViewerImage: {
    flex: 1,
    width: '100%',
  },
  communityReplyCard: {
    marginHorizontal: 16,
    marginBottom: 12,
    padding: 16,
    borderRadius: 12,
    borderWidth: 1,
    shadowOpacity: 0.05,
    shadowRadius: 8,
    shadowOffset: { width: 0, height: 3 },
    elevation: 1,
  },
  communityReplyHeader: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 8,
  },
  communityReplyHeaderMain: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    flex: 1,
  },
  communityReplyAvatar: {
    width: 28,
    height: 28,
    borderRadius: 14,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  communityReplyAvatarText: {
    fontSize: 11,
    fontWeight: '700',
  },
  communityReplyMeta: {
    flex: 1,
  },
  communityReplyText: {
    marginTop: 8,
    fontSize: 14,
    lineHeight: 21,
  },
  communityReplyVote: {
    marginTop: 12,
  },
  communityReplyVoteRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 14,
  },
  communityReplyDock: {
    width: '100%',
  },
  communityDebugOverlay: {
    position: 'absolute',
    right: 16,
    top: 16,
    borderRadius: 10,
    backgroundColor: 'rgba(15,23,42,0.82)',
    paddingHorizontal: 10,
    paddingVertical: 8,
    gap: 2,
    zIndex: 20,
  },
  communityDebugOverlayText: {
    color: '#ffffff',
    fontSize: 10,
    lineHeight: 12,
    fontWeight: '700',
  },
  communityReplyBar: {
    borderRadius: 12,
    borderWidth: 1,
    padding: 8,
    flexDirection: 'row',
    alignItems: 'flex-end',
    gap: 8,
    shadowOpacity: 0.08,
    shadowRadius: 10,
    shadowOffset: { width: 0, height: 4 },
    elevation: 3,
  },
  communityReplyLockBar: {
    paddingVertical: 10,
  },
  communityReplyLockButton: {
    minWidth: 92,
    minHeight: 42,
    borderRadius: 14,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 16,
  },
  communityReplyLockButtonText: {
    fontSize: 14,
    fontWeight: '900',
  },
  communityReplyInput: {
    flex: 1,
    minHeight: 44,
    maxHeight: 136,
    borderRadius: 10,
    borderWidth: 1,
    paddingHorizontal: 12,
    paddingVertical: 10,
    fontSize: 14,
    lineHeight: 20,
  },
  communityReplyIconButton: {
    width: 40,
    height: 40,
    borderRadius: 10,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
    alignSelf: 'flex-end',
  },
  communityReplySend: {
    width: 40,
    height: 40,
    borderRadius: 10,
    alignItems: 'center',
    justifyContent: 'center',
    alignSelf: 'flex-end',
  },
  communityReplySendText: {
    fontSize: 12,
    fontWeight: '700',
  },
  communityReplyCancel: {
    minWidth: 62,
    height: 40,
    borderRadius: 10,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 12,
    alignSelf: 'flex-end',
  },
  communityReplyCancelText: {
    fontSize: 12,
    fontWeight: '700',
  },
  communityReplyFooter: {
    width: '100%',
    flexShrink: 0,
  },
  communityReplyPreviewInline: {
    width: '100%',
    marginBottom: 8,
    borderRadius: 12,
    borderWidth: 1,
    padding: 8,
  },
  communityPreviewImage: {
    width: '100%',
    aspectRatio: 16 / 9,
    borderRadius: 12,
  },
  communityPreviewRemove: {
    position: 'absolute',
    top: 14,
    right: 14,
    width: 28,
    height: 28,
    borderRadius: 14,
    alignItems: 'center',
    justifyContent: 'center',
  },
  communityLoadingWrap: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  communityEmptyState: {
    flex: 1,
    minHeight: 160,
    alignItems: 'center',
    justifyContent: 'center',
    gap: 12,
    paddingHorizontal: 24,
    paddingBottom: 24,
  },
  communityEmptyTitle: {
    fontSize: 16,
    fontWeight: '700',
    lineHeight: 20,
    textAlign: 'center',
  },
  communityEmptyCopy: {
    fontSize: 12,
    lineHeight: 18,
    textAlign: 'center',
  },
  communityRetryButton: {
    height: 40,
    paddingHorizontal: 16,
    borderRadius: 12,
    alignItems: 'center',
    justifyContent: 'center',
  },
  communityRetryButtonText: {
    color: '#fff',
    fontSize: 12,
    fontWeight: '700',
  },
  communitySkeletonCard: {
    marginBottom: 10,
    height: 150,
    borderRadius: 18,
    borderWidth: 1,
  },
  communityLoadingMoreText: {
    textAlign: 'center',
    fontSize: 12,
    lineHeight: 17,
    paddingTop: 8,
  },
  communityListSpacer: {
    height: 10,
  },
  communityFab: {
    position: 'absolute',
    left: 16,
    bottom: 92,
    width: 56,
    height: 56,
    borderRadius: 28,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
    shadowOpacity: 0.12,
    shadowRadius: 12,
    shadowOffset: { width: 0, height: 6 },
    elevation: 4,
  },
  communityComposerOverlay: {
    flex: 1,
    justifyContent: 'flex-end',
  },
  communityGuidelinesOverlay: {
    flex: 1,
    justifyContent: 'center',
    paddingHorizontal: 18,
  },
  communityGuidelinesBackdrop: {
    ...StyleSheet.absoluteFillObject,
    backgroundColor: 'rgba(2,6,23,0.54)',
  },
  communityGuidelinesSafe: {
    width: '100%',
  },
  communityGuidelinesSheet: {
    maxHeight: '82%',
    borderRadius: 24,
    borderWidth: 1,
    overflow: 'hidden',
  },
  communityGuidelinesHeader: {
    paddingHorizontal: 16,
    paddingVertical: 14,
    borderBottomWidth: 1,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 12,
  },
  communityGuidelinesHeaderCopy: {
    flex: 1,
  },
  communityGuidelinesTitle: {
    fontSize: 17,
    fontWeight: '700',
    lineHeight: 22,
  },
  communityGuidelinesSubtitle: {
    marginTop: 4,
    fontSize: 12,
    lineHeight: 17,
  },
  communityGuidelinesContent: {
    padding: 16,
    gap: 14,
  },
  communityGuidelinesRuleRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 10,
  },
  communityGuidelinesBullet: {
    width: 24,
    height: 24,
    borderRadius: 12,
    alignItems: 'center',
    justifyContent: 'center',
    marginTop: 1,
  },
  communityGuidelinesBulletText: {
    fontSize: 11,
    fontWeight: '800',
  },
  communityGuidelinesRuleText: {
    flex: 1,
    fontSize: 12.5,
    lineHeight: 19,
  },
  communityMutedSection: {
    marginTop: 8,
    borderRadius: 18,
    borderWidth: 1,
    padding: 14,
  },
  communityMutedSectionTitle: {
    fontSize: 14,
    fontWeight: '700',
    lineHeight: 18,
  },
  communityMutedSectionCopy: {
    marginTop: 4,
    fontSize: 12,
    lineHeight: 17,
  },
  communityMutedUserRow: {
    marginTop: 12,
    paddingTop: 12,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 12,
  },
  communityMutedUserName: {
    flex: 1,
    fontSize: 12.5,
    fontWeight: '600',
    lineHeight: 17,
  },
  communityMutedActionButton: {
    minHeight: 34,
    borderRadius: 12,
    borderWidth: 1,
    paddingHorizontal: 12,
    alignItems: 'center',
    justifyContent: 'center',
  },
  communityMutedActionButtonText: {
    fontSize: 12,
    fontWeight: '700',
  },
  communityMutedEmpty: {
    marginTop: 12,
    fontSize: 12,
    lineHeight: 17,
  },
  communityComposerBackdrop: {
    ...StyleSheet.absoluteFillObject,
    backgroundColor: 'rgba(2,6,23,0.54)',
  },
  communityComposerSheet: {
    maxHeight: '92%',
    borderTopLeftRadius: 20,
    borderTopRightRadius: 20,
    borderWidth: 1,
    overflow: 'hidden',
  },
  communityComposerHeader: {
    height: 56,
    paddingHorizontal: 16,
    borderBottomWidth: 1,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
  },
  communityComposerTitle: {
    fontSize: 17,
    fontWeight: '600',
  },
  communityComposerContent: {
    padding: 16,
    paddingBottom: 32,
  },
  communityUploadBox: {
    minHeight: 144,
    borderRadius: 12,
    borderWidth: 1,
    borderStyle: 'dashed',
    alignItems: 'center',
    justifyContent: 'center',
  },
  communityUploadPlaceholder: {
    alignItems: 'center',
    gap: 8,
  },
  communityUploadPlaceholderText: {
    fontSize: 13,
    lineHeight: 18,
  },
  communityUploadPreview: {
    width: '100%',
    padding: 8,
  },
  communityComposerInput: {
    marginTop: 16,
    height: 48,
    borderRadius: 10,
    borderWidth: 1,
    paddingHorizontal: 14,
    fontSize: 14,
  },
  communityComposerTextarea: {
    marginTop: 12,
    minHeight: 112,
    borderRadius: 10,
    borderWidth: 1,
    paddingHorizontal: 14,
    paddingVertical: 12,
    fontSize: 14,
    lineHeight: 21,
  },
  communityTagGroup: {
    marginTop: 12,
  },
  communityTagHeading: {
    fontSize: 12,
    lineHeight: 17,
  },
  communityTagWrap: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 8,
    marginTop: 8,
  },
  communityTagChip: {
    borderRadius: 999,
    borderWidth: 1,
    paddingHorizontal: 10,
    paddingVertical: 6,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
  },
  communityTagChipText: {
    fontSize: 12,
    lineHeight: 17,
  },
  communitySubmitButton: {
    marginTop: 20,
    height: 48,
    borderRadius: 10,
    alignItems: 'center',
    justifyContent: 'center',
  },
  communitySubmitButtonText: {
    color: '#fff',
    fontSize: 14,
    fontWeight: '600',
  },
  homeReferralVisual: {
    width: 110,
    minHeight: 92,
    alignItems: 'flex-end',
    justifyContent: 'flex-end',
    position: 'relative',
  },
  homeReferralVisualGlow: {
    position: 'absolute',
    width: 76,
    height: 76,
    borderRadius: 38,
    right: 14,
    top: -6,
    opacity: 0.8,
  },
  homeReferralCoin: {
    position: 'absolute',
    right: 58,
    top: -6,
    width: 34,
    height: 34,
    borderRadius: 17,
    backgroundColor: '#f6b11a',
    borderWidth: 2,
    borderColor: 'rgba(255,255,255,0.4)',
  },
  homeReferralCoinSmall: {
    right: 44,
    top: 18,
    width: 22,
    height: 22,
    borderRadius: 11,
  },
  homeReferralMiniCard: {
    position: 'absolute',
    right: 14,
    top: 6,
    width: 40,
    height: 40,
    borderRadius: 14,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
    transform: [{ rotate: '10deg' }],
  },
  hero: {
    borderRadius: 30,
    padding: 20,
    borderWidth: 1,
  },
  card: {
    borderRadius: 28,
    borderWidth: 1,
    padding: 18,
  },
  grid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 12,
  },
  metricCard: {
    width: '47%',
    minHeight: 100,
    borderRadius: 22,
    padding: 16,
    borderWidth: 1,
  },
  metricLabel: {
    fontSize: 12,
    textTransform: 'uppercase',
    letterSpacing: 1.5,
  },
  metricValue: {
    fontSize: 22,
    fontWeight: '700',
    marginTop: 12,
  },
  cardTitle: {
    fontSize: 18,
    fontWeight: '700',
  },
  kicker: {
    fontSize: 12,
    textTransform: 'uppercase',
    letterSpacing: 2,
  },
  title: {
    fontSize: 30,
    fontWeight: '700',
    lineHeight: 38,
  },
  mockModeLabel: {
    fontSize: 21,
    marginTop: 2,
    marginBottom: 8,
    fontWeight: '500',
  },
  headerTitle: {
    fontSize: 22,
    fontWeight: '700',
  },
  headerSubtitle: {
    fontSize: 13,
    marginTop: 4,
  },
  heroTitle: {
    fontSize: 28,
    fontWeight: '700',
    marginTop: 8,
  },
  copy: {
    fontSize: 14,
    lineHeight: 22,
    marginTop: 6,
  },
  input: {
    borderRadius: 18,
    borderWidth: 1,
    paddingHorizontal: 16,
    paddingVertical: 14,
  },
  primaryButton: {
    marginTop: 6,
    borderRadius: 20,
    paddingVertical: 14,
    alignItems: 'center',
    backgroundColor: '#f97316',
  },
  primaryButtonText: {
    color: '#fff',
    fontWeight: '700',
  },
  secondaryButton: {
    marginTop: 10,
    borderRadius: 20,
    paddingVertical: 14,
    alignItems: 'center',
    borderWidth: 1,
  },
  secondaryButtonText: {
    fontWeight: '600',
  },
  infoText: {
    fontSize: 13,
    lineHeight: 20,
  },
  notice: {
    marginHorizontal: 16,
    marginBottom: 10,
    fontSize: 13,
    lineHeight: 19,
  },
  tabBar: {
    position: 'absolute',
    left: 12,
    right: 12,
    bottom: 12,
    borderRadius: 28,
    borderWidth: 1,
    borderTopWidth: 0,
    paddingVertical: 10,
    paddingHorizontal: 6,
    flexDirection: 'row',
    justifyContent: 'space-between',
  },
  tabButton: {
    alignItems: 'center',
    gap: 4,
    flex: 1,
    minWidth: 0,
    borderRadius: 18,
    paddingVertical: 8,
    justifyContent: 'center',
  },
  tabButtonCompact: {
    paddingVertical: 7,
    gap: 3,
  },
  tabButtonActive: {
    backgroundColor: '#EDE9FE',
  },
  tabLabel: {
    fontSize: 10,
    lineHeight: 12,
  },
  tabLabelCompact: {
    fontSize: 9,
    lineHeight: 11,
  },
  tabLabelActive: {
    fontWeight: '700',
    color: '#311A8B',
  },
  viniFabPulseWrap: {
    position: 'absolute',
    right: 14,
    zIndex: 40,
  },
  viniFab: {
    minHeight: 46,
    minWidth: 114,
    justifyContent: 'center',
    backgroundColor: '#4C1D95',
    overflow: 'hidden',
    borderRadius: 999,
    paddingHorizontal: 16,
    paddingVertical: 10,
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.16)',
    shadowColor: '#7C3AED',
    shadowOpacity: 0.3,
    shadowRadius: 12,
    shadowOffset: { width: 0, height: 6 },
    elevation: 8,
  },
  viniFabGradient: {
    ...StyleSheet.absoluteFillObject,
    borderRadius: 999,
  },
  viniFabHighlight: {
    position: 'absolute',
    top: 3,
    left: 4,
    right: 4,
    height: 20,
    borderRadius: 999,
    backgroundColor: 'rgba(255,255,255,0.14)',
  },
  viniFabContent: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
    zIndex: 1,
  },
  viniFabText: {
    color: '#ffffff',
    fontSize: 12,
    fontWeight: '800',
  },
  viniOverlay: {
    flex: 1,
    justifyContent: 'flex-end',
  },
  viniSheetPortal: {
    ...StyleSheet.absoluteFillObject,
    zIndex: 180,
    justifyContent: 'flex-start',
  },
  viniSheetBackdrop: {
    ...StyleSheet.absoluteFillObject,
    backgroundColor: 'rgba(2,6,23,0.72)',
  },
  viniSheetLayer: {
    ...StyleSheet.absoluteFillObject,
    justifyContent: 'flex-start',
  },
  viniSheetSurface: {
    flex: 1,
    width: '100%',
    height: '100%',
    borderTopLeftRadius: 0,
    borderTopRightRadius: 0,
    borderWidth: 1,
    overflow: 'hidden',
  },
  viniSheetBody: {
    flex: 1,
    minHeight: 0,
    position: 'relative',
  },
  viniSheetWrap: {
    flex: 1,
    width: '100%',
  },
  viniSheet: {
    flex: 1,
    borderTopLeftRadius: 28,
    borderTopRightRadius: 28,
    borderWidth: 1,
    overflow: 'hidden',
  },
  viniSheetAndroid: {
    borderTopLeftRadius: 0,
    borderTopRightRadius: 0,
  },
  viniHeader: {
    flexDirection: 'row',
    alignItems: 'center',
    paddingHorizontal: 16,
    paddingVertical: 10,
    borderBottomWidth: 1,
    gap: 10,
  },
  viniBrandPill: {
    flexDirection: 'row',
    alignItems: 'center',
    position: 'relative',
    overflow: 'hidden',
    flexGrow: 0,
    flexShrink: 1,
    alignSelf: 'flex-start',
    minHeight: 42,
    borderRadius: 18,
    paddingHorizontal: 10,
    paddingVertical: 7,
    minWidth: 0,
    maxWidth: 150,
  },
  viniBrandIconWrap: {
    width: 26,
    height: 26,
    borderRadius: 999,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: 'rgba(255,255,255,0.18)',
    marginRight: 8,
  },
  viniBrandSheen: {
    ...StyleSheet.absoluteFillObject,
  },
  viniBrandTextWrap: {
    flex: 1,
    minWidth: 0,
  },
  viniHeaderActions: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    marginLeft: 'auto',
  },
  viniHeaderClose: {
    width: 36,
    height: 36,
    borderRadius: 14,
  },
  viniSignalWrap: {
    width: 34,
    height: 34,
    alignItems: 'center',
    justifyContent: 'center',
    position: 'relative',
  },
  viniSignalWave: {
    position: 'absolute',
    borderRadius: 999,
    borderWidth: 1,
  },
  viniSignalWavePrimary: {
    width: 22,
    height: 22,
    borderColor: 'rgba(34,197,94,0.45)',
    backgroundColor: 'rgba(34,197,94,0.08)',
  },
  viniSignalWaveSecondary: {
    width: 30,
    height: 30,
    borderColor: 'rgba(74,222,128,0.3)',
    backgroundColor: 'rgba(74,222,128,0.06)',
  },
  viniSignalCore: {
    width: 14,
    height: 14,
    borderRadius: 999,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: 'rgba(34,197,94,0.16)',
  },
  viniSignalDot: {
    width: 8,
    height: 8,
    borderRadius: 999,
    backgroundColor: '#22c55e',
  },
  viniCoinPill: {
    flexDirection: 'row',
    alignItems: 'center',
    paddingHorizontal: 10,
    paddingVertical: 8,
    borderRadius: 999,
    borderWidth: 1,
    gap: 6,
  },
  viniCoinText: {
    fontSize: 12.5,
    fontWeight: '800',
  },
  viniCoinIcon: {
    width: 17,
    height: 17,
    borderRadius: 999,
    backgroundColor: '#facc15',
    borderWidth: 1,
    borderColor: '#eab308',
    alignItems: 'center',
    justifyContent: 'center',
    shadowColor: '#f59e0b',
    shadowOpacity: 0.16,
    shadowRadius: 6,
    shadowOffset: { width: 0, height: 2 },
  },
  viniCoinIconInner: {
    width: 8,
    height: 8,
    borderRadius: 999,
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.55)',
    backgroundColor: 'rgba(255,255,255,0.18)',
  },
  viniBrandEyebrow: {
    color: '#F7FFFB',
    fontSize: 9,
    fontWeight: '800',
    textTransform: 'uppercase',
    letterSpacing: 0.9,
  },
  viniBrandTitle: {
    color: '#FFFFFF',
    marginTop: 1,
    fontSize: 12.5,
    fontWeight: '800',
  },
  viniEyebrow: {
    fontSize: 10,
    fontWeight: '800',
    textTransform: 'uppercase',
    letterSpacing: 1.2,
  },
  viniTitle: {
    marginTop: 1,
    fontSize: 15,
    fontWeight: '800',
  },
  viniMessages: {
    flex: 1,
    minHeight: 0,
  },
  viniMessagesContainer: {
    flex: 1,
    minHeight: 0,
  },
  viniMessagesContent: {
    paddingHorizontal: 14,
    paddingVertical: 8,
    flexGrow: 1,
    gap: 10,
  },
  viniIntroCard: {
    borderRadius: 22,
    borderWidth: 1,
    padding: 12,
  },
  viniIntroText: {
    fontSize: 14,
    lineHeight: 20,
    fontWeight: '700',
  },
  viniIntroSubtext: {
    marginTop: 8,
    fontSize: 12,
    lineHeight: 18,
  },
  viniBubbleRow: {
    flexDirection: 'row',
    justifyContent: 'flex-start',
  },
  viniBubbleRowUser: {
    justifyContent: 'flex-end',
  },
  viniBubbleRowAssistant: {
    justifyContent: 'flex-start',
  },
  viniBubble: {
    maxWidth: '86%',
    borderRadius: 22,
    paddingHorizontal: 14,
    paddingVertical: 12,
  },
  viniThinkingBubble: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    borderWidth: 1,
  },
  viniThinkingText: {
    fontSize: 13,
    fontWeight: '700',
  },
  viniBubbleUser: {
    backgroundColor: '#f97316',
  },
  viniBubbleAssistant: {
    borderWidth: 1,
  },
  viniBubbleText: {
    fontSize: 14,
    lineHeight: 20,
  },
  viniSourceBadge: {
    marginTop: 10,
    alignSelf: 'flex-start',
    borderRadius: 999,
    borderWidth: 1,
    paddingHorizontal: 8,
    paddingVertical: 4,
  },
  viniSourceBadgeText: {
    fontSize: 10,
    fontWeight: '700',
    textTransform: 'uppercase',
    letterSpacing: 0.8,
  },
  viniComposer: {
    flexDirection: 'row',
    alignItems: 'flex-end',
    gap: 8,
    borderTopWidth: 1,
    paddingHorizontal: 12,
    paddingTop: 8,
    paddingBottom: 10,
    backgroundColor: 'transparent',
  },
  viniComposerDock: {
    width: '100%',
  },
  viniComposerSticky: {
    position: 'absolute',
    left: 0,
    right: 0,
    bottom: 0,
  },
  viniInput: {
    flex: 1,
    minHeight: 48,
    maxHeight: 120,
    borderRadius: 18,
    borderWidth: 1,
    paddingHorizontal: 14,
    paddingVertical: 10,
    fontSize: 14,
    textAlignVertical: 'top',
  },
  viniSendButton: {
    width: 44,
    height: 44,
    borderRadius: 14,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: '#f97316',
  },
  actionRow: {
    borderRadius: 20,
    paddingHorizontal: 16,
    paddingVertical: 14,
    flexDirection: 'row',
    alignItems: 'center',
    borderWidth: 1,
    gap: 12,
  },
  actionIcon: {
    width: 36,
    height: 36,
    borderRadius: 14,
    alignItems: 'center',
    justifyContent: 'center',
  },
  actionLabel: {
    flex: 1,
    fontSize: 14,
    fontWeight: '600',
  },
  queueItem: {
    borderRadius: 18,
    borderWidth: 1,
    padding: 14,
  },
  queueTitle: {
    fontSize: 14,
    fontWeight: '600',
  },
  queueMeta: {
    fontSize: 12,
    marginTop: 4,
  },
  progressRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    borderRadius: 18,
    borderWidth: 1,
    padding: 14,
  },
  modalShell: {
    flex: 1,
  },
  questionCard: {
    borderRadius: 24,
    padding: 18,
    borderWidth: 1,
  },
  questionText: {
    fontSize: 16,
    lineHeight: 24,
    marginTop: 8,
    marginBottom: 12,
  },
  optionButton: {
    borderRadius: 18,
    borderWidth: 1,
    padding: 14,
    marginTop: 10,
  },
  optionLabel: {
    lineHeight: 20,
  },
  searchWrap: {
    flex: 1,
    marginBottom: 16,
    position: 'relative',
  },
  searchRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    marginTop: 2,
    marginBottom: 2,
  },
  mockListBackButton: {
    width: 90,
    height: 40,
    borderRadius: 12,
    borderWidth: 1,
    paddingHorizontal: 12,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 4,
  },
  mockListBackButtonText: {
    fontSize: 14,
    fontWeight: '600',
  },
  mockListSearchWrap: {
    flex: 1,
    height: 40,
    borderRadius: 20,
    borderWidth: 1,
    flexDirection: 'row',
    alignItems: 'center',
    paddingHorizontal: 12,
    gap: 10,
    backgroundColor: '#FFFFFF',
    borderColor: '#E5E7EB',
  },
  mockListSearchLeadingIcon: {
    marginTop: 0,
  },
  mockListSearchInput: {
    flex: 1,
    minWidth: 0,
    fontSize: 14,
    paddingVertical: 0,
  },
  backButton: {
    marginBottom: 16,
    height: 46,
    borderRadius: 14,
    borderWidth: 1,
    paddingHorizontal: 12,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
  },
  backButtonText: {
    fontSize: 13,
    fontWeight: '600',
  },
  searchInput: {
    borderRadius: 22,
    borderWidth: 1,
    paddingHorizontal: 16,
    paddingVertical: 12,
    fontSize: 14,
    paddingRight: 40,
  },
  searchIcon: {
    position: 'absolute',
    right: 12,
    top: 12,
  },
  mockCompactScreen: {
    gap: 8,
    paddingTop: 4,
  },
  mockListScreen: {
    gap: 16,
    paddingTop: 2,
  },
  mockListActiveCard: {
    minHeight: 140,
    borderRadius: 16,
    padding: 16,
    borderWidth: 1,
    borderColor: '#DBEAFE',
    overflow: 'hidden',
    shadowColor: '#0F172A',
    shadowOpacity: 0.05,
    shadowRadius: 12,
    shadowOffset: { width: 0, height: 6 },
    elevation: 2,
  },
  mockListActiveTopRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 14,
  },
  mockListActiveIllustration: {
    width: 72,
    height: 72,
    alignItems: 'center',
    justifyContent: 'center',
    position: 'relative',
    flexShrink: 0,
  },
  mockListActiveIllustrationSheet: {
    width: 54,
    height: 62,
    borderRadius: 18,
    backgroundColor: '#DBEAFE',
    alignItems: 'center',
    justifyContent: 'center',
    borderWidth: 1,
    borderColor: '#BFDBFE',
  },
  mockListActiveIllustrationClock: {
    position: 'absolute',
    right: 1,
    bottom: 2,
    width: 26,
    height: 26,
    borderRadius: 13,
    backgroundColor: '#FFFFFF',
    alignItems: 'center',
    justifyContent: 'center',
    borderWidth: 1,
    borderColor: '#BFDBFE',
  },
  mockListActiveContent: {
    flex: 1,
    minWidth: 0,
  },
  mockListActiveStatusBadge: {
    alignSelf: 'flex-start',
    minHeight: 22,
    borderRadius: 11,
    paddingHorizontal: 10,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mockListActiveStatusText: {
    fontSize: 12,
    fontWeight: '700',
  },
  mockListActiveTitle: {
    marginTop: 8,
    fontSize: 16,
    lineHeight: 20,
    fontWeight: '800',
    color: '#111827',
  },
  mockListActiveMeta: {
    marginTop: 4,
    fontSize: 12,
    lineHeight: 16,
    color: '#6B7280',
  },
  mockListActiveProgressText: {
    marginTop: 10,
    fontSize: 12,
    lineHeight: 16,
    color: '#6B7280',
  },
  mockListActiveProgressRow: {
    marginTop: 8,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
  },
  mockListActiveProgressTrack: {
    flex: 1,
    height: 6,
    borderRadius: 6,
    backgroundColor: '#E5E7EB',
    overflow: 'hidden',
  },
  mockListActiveProgressFill: {
    height: '100%',
    borderRadius: 6,
    backgroundColor: '#3B82F6',
  },
  mockListActiveProgressPill: {
    minWidth: 46,
    height: 26,
    borderRadius: 13,
    backgroundColor: '#FFFFFF',
    borderWidth: 1,
    borderColor: '#DBEAFE',
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 10,
  },
  mockListActiveProgressValue: {
    fontSize: 12,
    fontWeight: '700',
    color: '#2563EB',
  },
  mockListActiveButtonsRow: {
    marginTop: 12,
    flexDirection: 'row',
    gap: 8,
  },
  mockListActivePrimaryButton: {
    flex: 1,
    height: 40,
    borderRadius: 10,
    overflow: 'hidden',
  },
  mockListActivePrimaryButtonFill: {
    flex: 1,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
  },
  mockListActivePrimaryButtonText: {
    fontSize: 14,
    fontWeight: '700',
    color: '#FFFFFF',
  },
  mockListActiveSecondaryButton: {
    flex: 1,
    height: 40,
    borderRadius: 10,
    borderWidth: 1,
    borderColor: '#E5E7EB',
    backgroundColor: '#FFFFFF',
    alignItems: 'center',
    justifyContent: 'center',
  },
  mockListActiveSecondaryButtonText: {
    fontSize: 14,
    fontWeight: '600',
    color: '#111827',
  },
  mockListFilterRow: {
    alignItems: 'center',
    gap: 8,
    paddingRight: 4,
  },
  mockListSecondaryFilterScroller: {
    marginTop: -4,
  },
  mockListFilterChip: {
    height: 36,
    borderRadius: 18,
    paddingHorizontal: 14,
    backgroundColor: '#F3F4F6',
    alignItems: 'center',
    justifyContent: 'center',
  },
  mockListFilterChipActive: {
    backgroundColor: '#2563EB',
  },
  mockListFilterChipText: {
    fontSize: 13,
    fontWeight: '600',
    color: '#374151',
  },
  mockListFilterChipTextActive: {
    color: '#FFFFFF',
  },
  mockListFilterDivider: {
    width: 1,
    height: 20,
    backgroundColor: '#E5E7EB',
    marginHorizontal: 2,
  },
  mockListSectionHeader: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 8,
  },
  mockListSectionTitle: {
    flex: 1,
    fontSize: 16,
    fontWeight: '800',
  },
  mockListSectionCount: {
    fontSize: 13,
    fontWeight: '600',
    color: '#2563EB',
  },
  mockListGeneratorCard: {
    borderRadius: 18,
    borderWidth: 1,
    paddingHorizontal: 14,
    paddingVertical: 14,
    shadowOpacity: 0.04,
    shadowRadius: 8,
    shadowOffset: { width: 0, height: 4 },
    elevation: 1,
  },
  mockListGeneratorCardAi: {
    overflow: 'hidden',
  },
  mockListGeneratorTopRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 10,
  },
  mockListGeneratorBadge: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    alignSelf: 'flex-start',
    borderRadius: 999,
    backgroundColor: '#EEF2FF',
    paddingHorizontal: 10,
    paddingVertical: 6,
  },
  mockListGeneratorBadgeText: {
    fontSize: 10.5,
    fontWeight: '800',
    color: '#4338CA',
    textTransform: 'uppercase',
    letterSpacing: 0.8,
  },
  mockListGeneratorTitle: {
    marginTop: 10,
    fontSize: 18,
    lineHeight: 22,
    fontWeight: '800',
  },
  mockListGeneratorDescription: {
    marginTop: 6,
    fontSize: 13,
    lineHeight: 19,
  },
  mockListGeneratorHint: {
    marginTop: 8,
    fontSize: 12.5,
    lineHeight: 18,
    fontWeight: '700',
    color: '#2563EB',
  },
  mockListGeneratorButton: {
    minHeight: 44,
    borderRadius: 14,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 16,
    flexDirection: 'row',
    gap: 8,
  },
  mockListGeneratorButtonShell: {
    marginTop: 12,
    minHeight: 44,
    borderRadius: 14,
  },
  mockListGeneratorButtonDisabled: {
    opacity: 0.75,
  },
  mockListGeneratorButtonText: {
    fontSize: 14,
    fontWeight: '800',
    color: '#FFFFFF',
  },
  mockListGeneratorButtonTextDisabled: {
    color: '#64748B',
  },
  mockListItemsWrap: {
    gap: 10,
  },
  mockListItemCard: {
    borderRadius: 14,
    borderWidth: 1,
    paddingHorizontal: 12,
    paddingVertical: 12,
    shadowOpacity: 0.04,
    shadowRadius: 8,
    shadowOffset: { width: 0, height: 4 },
    elevation: 1,
  },
  mockListItemTopRow: {
    minHeight: 48,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 10,
  },
  mockListItemLeft: {
    flex: 1,
    minWidth: 0,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
  },
  mockListItemIconWrap: {
    width: 40,
    height: 40,
    borderRadius: 20,
    alignItems: 'center',
    justifyContent: 'center',
    flexShrink: 0,
  },
  mockListItemCopy: {
    flex: 1,
    minWidth: 0,
  },
  mockListItemTitle: {
    fontSize: 14,
    lineHeight: 18,
    fontWeight: '800',
  },
  mockListItemMeta: {
    marginTop: 4,
    fontSize: 12,
    lineHeight: 16,
  },
  mockListItemAiBadge: {
    marginTop: 7,
    alignSelf: 'flex-start',
    flexDirection: 'row',
    alignItems: 'center',
    gap: 5,
    borderRadius: 999,
    paddingHorizontal: 8,
    paddingVertical: 4,
    borderWidth: 1,
  },
  mockListItemAiBadgeText: {
    fontSize: 10.5,
    fontWeight: '800',
    letterSpacing: 0.4,
    textTransform: 'uppercase',
  },
  mockListItemRight: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
  },
  mockListItemStatusBadge: {
    minHeight: 21,
    borderRadius: 11,
    paddingHorizontal: 8,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mockListItemStatusText: {
    fontSize: 10.5,
    fontWeight: '700',
  },
  mockListItemArrowButton: {
    width: 18,
    height: 18,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mockListActiveBadgeRow: {
    flexDirection: 'row',
    alignItems: 'center',
    flexWrap: 'wrap',
    gap: 8,
  },
  mockListActiveAiBadge: {
    minHeight: 24,
    borderRadius: 999,
    paddingHorizontal: 9,
    borderWidth: 1,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 5,
  },
  mockListActiveAiBadgeText: {
    fontSize: 10.5,
    fontWeight: '800',
    letterSpacing: 0.45,
    textTransform: 'uppercase',
  },
  mockListCompletedStatsCard: {
    marginTop: 12,
    minHeight: 76,
    borderRadius: 14,
    borderWidth: 1,
    borderColor: '#E5E7EB',
    backgroundColor: '#FFFFFF',
    paddingHorizontal: 8,
    paddingVertical: 6,
    flexDirection: 'row',
    alignItems: 'stretch',
  },
  mockListCompletedStatColumn: {
    flex: 1,
    minWidth: 0,
    paddingHorizontal: 4,
    alignItems: 'center',
    justifyContent: 'flex-start',
    gap: 2,
  },
  mockListCompletedStatHead: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    minHeight: 16,
  },
  mockListCompletedStatLabel: {
    fontSize: 11,
    lineHeight: 13,
    color: '#6B7280',
    fontWeight: '600',
    textAlign: 'center',
  },
  mockListCompletedStatValue: {
    fontSize: 14,
    lineHeight: 16,
    fontWeight: '800',
    color: '#111827',
    textAlign: 'center',
  },
  mockListCompletedStatSubvalue: {
    fontSize: 11,
    lineHeight: 12,
    color: '#6B7280',
    textAlign: 'center',
  },
  mockListPerformanceBadge: {
    minHeight: 22,
    borderRadius: 12,
    paddingHorizontal: 10,
    alignItems: 'center',
    justifyContent: 'center',
    marginTop: 4,
  },
  mockListPerformanceBadgeText: {
    fontSize: 11,
    fontWeight: '800',
  },
  mockListEmptyCard: {
    borderRadius: 14,
    borderWidth: 1,
    paddingHorizontal: 16,
    paddingVertical: 18,
    alignItems: 'center',
  },
  mockListEmptyTitle: {
    fontSize: 15,
    fontWeight: '800',
  },
  mockListEmptyText: {
    marginTop: 6,
    fontSize: 13,
    lineHeight: 18,
    textAlign: 'center',
  },
  mockCompactSearchWrap: {
    borderRadius: 22,
    borderWidth: 1,
    paddingHorizontal: 14,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    shadowOpacity: 0.04,
    shadowRadius: 8,
    shadowOffset: { width: 0, height: 4 },
    elevation: 1,
  },
  mockCompactSearchInput: {
    flex: 1,
    minWidth: 0,
    fontSize: 13,
    paddingVertical: 0,
  },
  mockCompactFilterButton: {
    width: 32,
    height: 32,
    borderRadius: 16,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mockCompactHeroCard: {
    borderRadius: 20,
    padding: 14,
    overflow: 'hidden',
    justifyContent: 'space-between',
    shadowColor: '#0F172A',
    shadowOpacity: 0.12,
    shadowRadius: 16,
    shadowOffset: { width: 0, height: 8 },
    elevation: 4,
  },
  mockCompactHeroTopRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 12,
  },
  mockCompactHeroArt: {
    width: 54,
    height: 54,
    alignItems: 'center',
    justifyContent: 'center',
    position: 'relative',
    flexShrink: 0,
  },
  mockCompactHeroClipboard: {
    width: 42,
    height: 50,
    borderRadius: 14,
    backgroundColor: 'rgba(255,255,255,0.22)',
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.2)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  mockCompactHeroClock: {
    position: 'absolute',
    right: -2,
    bottom: 2,
    width: 22,
    height: 22,
    borderRadius: 11,
    backgroundColor: '#FFFFFF',
    alignItems: 'center',
    justifyContent: 'center',
  },
  mockCompactHeroContent: {
    flex: 1,
    minWidth: 0,
  },
  mockCompactHeroHead: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 8,
  },
  mockCompactHeroTitle: {
    flex: 1,
    color: '#FFFFFF',
    fontSize: 16,
    lineHeight: 19,
    fontWeight: '800',
  },
  mockCompactHeroBadge: {
    minHeight: 24,
    borderRadius: 999,
    paddingHorizontal: 9,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mockCompactHeroBadgeReady: {
    backgroundColor: '#16A34A',
  },
  mockCompactHeroBadgePaused: {
    backgroundColor: '#F59E0B',
  },
  mockCompactHeroBadgeText: {
    color: '#FFFFFF',
    fontSize: 10,
    fontWeight: '800',
    letterSpacing: 0.4,
  },
  mockCompactHeroMetaRow: {
    height: 20,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    marginTop: 6,
  },
  mockCompactHeroMetaChip: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    minWidth: 0,
  },
  mockCompactHeroMetaText: {
    color: 'rgba(255,255,255,0.86)',
    fontSize: 10.5,
    lineHeight: 13,
    fontWeight: '600',
    includeFontPadding: false,
  },
  mockCompactHeroDescription: {
    marginTop: 8,
    color: 'rgba(255,255,255,0.86)',
    fontSize: 11,
    lineHeight: 14,
  },
  mockCompactHeroFooter: {
    marginTop: 10,
  },
  mockCompactHeroCta: {
    height: 36,
    borderRadius: 14,
    backgroundColor: '#FFFFFF',
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
  },
  mockCompactHeroCtaText: {
    color: '#312E81',
    fontSize: 13,
    fontWeight: '800',
  },
  mockCompactTypeScroller: {
    gap: 8,
    paddingRight: 4,
  },
  mockCompactTypeCard: {
    width: 88,
    height: 90,
    borderRadius: 18,
    borderWidth: 1,
    paddingHorizontal: 10,
    paddingBottom: 10,
    paddingTop: 0,
    shadowOpacity: 0.04,
    shadowRadius: 8,
    shadowOffset: { width: 0, height: 4 },
    elevation: 1,
  },
  mockCompactTypeCardTightSides: {
    paddingHorizontal: 4,
  },
  mockCompactTypeCardNarrow: {
    width: 84,
  },
  mockCompactTypeIconBox: {
    width: 28,
    height: 28,
    borderRadius: 10,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mockCompactTypeTitle: {
    marginTop: 10,
    fontSize: 13,
    lineHeight: 16,
    fontWeight: '800',
  },
  mockCompactTypeMeta: {
    marginTop: 4,
    fontSize: 10.5,
    lineHeight: 13,
  },
  mockCompactTypeArrow: {
    marginTop: 'auto',
    width: 24,
    height: 24,
    borderRadius: 12,
    alignItems: 'center',
    justifyContent: 'center',
    alignSelf: 'flex-end',
  },
  mockCompactAttemptsHeader: {
    marginTop: 2,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 8,
  },
  mockCompactAttemptsTitle: {
    flex: 1,
    fontSize: 17,
    lineHeight: 20,
    fontWeight: '800',
  },
  mockCompactAiButton: {
    height: 28,
    borderRadius: 14,
    paddingHorizontal: 10,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 6,
  },
  mockCompactAiButtonText: {
    fontSize: 11,
    fontWeight: '700',
  },
  mockCompactAttemptsList: {
    gap: 6,
  },
  mockCompactAttemptRow: {
    minHeight: 62,
    borderRadius: 16,
    borderWidth: 1,
    paddingLeft: 0,
    paddingRight: 10,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    shadowOpacity: 0.04,
    shadowRadius: 8,
    shadowOffset: { width: 0, height: 4 },
    elevation: 1,
  },
  mockCompactAttemptLeft: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 0,
    flex: 1,
    minWidth: 0,
  },
  mockCompactAttemptIconBox: {
    width: 34,
    height: 34,
    borderRadius: 12,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
    flexShrink: 0,
  },
  mockCompactAttemptCopy: {
    flex: 1,
    minWidth: 0,
  },
  mockCompactAttemptTitle: {
    fontSize: 12.5,
    lineHeight: 16,
    fontWeight: '800',
  },
  mockCompactAttemptMeta: {
    marginTop: 2,
    fontSize: 10,
    lineHeight: 12,
  },
  mockCompactAttemptRight: {
    minWidth: 82,
    alignItems: 'flex-end',
    gap: 4,
    marginLeft: 10,
  },
  mockCompactAttemptScoreRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
  },
  mockCompactAttemptScore: {
    fontSize: 15,
    lineHeight: 18,
    fontWeight: '800',
  },
  mockCompactAttemptTrendChip: {
    minHeight: 20,
    borderRadius: 999,
    paddingHorizontal: 8,
    alignItems: 'center',
    justifyContent: 'center',
  },
  mockCompactAttemptTrendText: {
    fontSize: 9.5,
    fontWeight: '700',
  },
  mockCompactViewAll: {
    height: 28,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 4,
    alignSelf: 'flex-end',
    marginTop: 2,
  },
  mockCompactViewAllText: {
    fontSize: 11,
    fontWeight: '700',
  },
  liveTestCard: {
    borderRadius: 28,
    padding: 20,
    backgroundColor: '#311A8B',
    marginBottom: 16,
    shadowColor: '#0F172A',
    shadowOpacity: 0.12,
    shadowRadius: 16,
    shadowOffset: { width: 0, height: 10 },
    elevation: 5,
  },
  liveTestHead: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'flex-start',
    marginBottom: 12,
  },
  liveTestTitle: {
    color: '#fff',
    fontSize: 18,
    fontWeight: '700',
  },
  liveBadge: {
    borderRadius: 12,
    paddingHorizontal: 10,
    paddingVertical: 6,
    backgroundColor: 'rgba(255,255,255,0.2)',
  },
  liveBadgeText: {
    color: '#fff',
    fontSize: 10,
    fontWeight: '700',
    textTransform: 'uppercase',
    letterSpacing: 0.5,
  },
  liveTestMeta: {
    color: 'rgba(255,255,255,0.9)',
    fontSize: 13,
    marginBottom: 8,
  },
  liveTestSmall: {
    color: 'rgba(255,255,255,0.75)',
    fontSize: 12,
    marginBottom: 2,
  },
  registerButton: {
    marginTop: 14,
    borderRadius: 16,
    paddingVertical: 12,
    backgroundColor: '#fff',
    alignItems: 'center',
  },
  registerButtonText: {
    color: '#311A8B',
    fontSize: 14,
    fontWeight: '700',
  },
  mockGrid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 12,
    marginBottom: 18,
  },
  mockTypeCard: {
    width: '47%',
    borderRadius: 20,
    borderWidth: 1,
    padding: 16,
    alignItems: 'flex-start',
    shadowColor: '#0F172A',
    shadowOpacity: 0.05,
    shadowRadius: 10,
    shadowOffset: { width: 0, height: 5 },
    elevation: 2,
  },
  mockTypeTitle: {
    fontSize: 13,
    fontWeight: '700',
  },
  mockTypeSubtitle: {
    fontSize: 11,
    marginTop: 6,
  },
  sectionTitle: {
    fontSize: 11,
    fontWeight: '700',
    textTransform: 'uppercase',
    letterSpacing: 1.2,
    marginVertical: 14,
  },
  attemptCard: {
    borderRadius: 20,
    borderWidth: 1,
    padding: 14,
    marginBottom: 10,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    shadowColor: '#0F172A',
    shadowOpacity: 0.04,
    shadowRadius: 10,
    shadowOffset: { width: 0, height: 4 },
    elevation: 2,
  },
  attemptTitle: {
    fontSize: 14,
    fontWeight: '700',
  },
  attemptMeta: {
    fontSize: 12,
    marginTop: 4,
  },
  attemptScore: {
    fontSize: 14,
    fontWeight: '700',
  },
  attemptTrend: {
    fontSize: 11,
    fontWeight: '700',
    marginTop: 3,
  },
  previousAttemptsSection: {
    marginTop: 20,
    paddingHorizontal: 16,
  },
  headerRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginBottom: 10,
  },
  sectionHeaderTitle: {
    fontSize: 18,
    fontWeight: '700',
  },
  aiAnalysisButton: {
    paddingHorizontal: 10,
    paddingVertical: 6,
    borderRadius: 10,
    borderWidth: 1,
  },
  aiAnalysisButtonText: {
    fontSize: 12,
    fontWeight: '600',
  },
  listContainer: {
    flexDirection: 'column',
    gap: 10,
  },
  previousAttemptCard: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    padding: 14,
    borderRadius: 16,
    borderWidth: 1,
    shadowColor: '#0F172A',
    shadowOpacity: 0.04,
    shadowRadius: 10,
    shadowOffset: { width: 0, height: 4 },
    elevation: 2,
  },
  leftSection: {
    flexDirection: 'row',
    gap: 10,
    alignItems: 'center',
    flex: 1,
  },
  iconBox: {
    width: 36,
    height: 36,
    borderRadius: 8,
    alignItems: 'center',
    justifyContent: 'center',
    borderWidth: 1,
  },
  textBlock: {
    flexDirection: 'column',
    gap: 2,
  },
  rightSection: {
    flexDirection: 'column',
    alignItems: 'flex-end',
    gap: 2,
  },
  previousAttemptTitle: {
    fontSize: 14,
    fontWeight: '700',
  },
  previousAttemptDate: {
    fontSize: 12,
  },
  previousAttemptScore: {
    fontSize: 14,
    fontWeight: '700',
  },
  previousAttemptTrend: {
    fontSize: 12,
  },
  unifiedTestCard: {
    padding: 14,
    borderRadius: 16,
    borderWidth: 1,
    shadowColor: '#0F172A',
    shadowOpacity: 0.04,
    shadowRadius: 10,
    shadowOffset: { width: 0, height: 4 },
    elevation: 2,
  },
  unifiedCardTitle: {
    fontSize: 15,
    fontWeight: '700',
    textAlign: 'left',
  },
  unifiedCardMeta: {
    fontSize: 13,
    marginTop: 6,
    textAlign: 'left',
  },
  unifiedCardDifficulty: {
    fontSize: 13,
    marginTop: 4,
    textAlign: 'left',
  },
  cardButtonRow: {
    marginTop: 10,
    flexDirection: 'row',
    justifyContent: 'flex-end',
  },
  fullMockContainer: {
    paddingHorizontal: 16,
  },
  mockCard: {
    padding: 14,
    borderRadius: 14,
    flexDirection: 'column',
    gap: 8,
    borderWidth: 1,
  },
  mockCardTitle: {
    fontSize: 15,
    fontWeight: '700',
  },
  mockCardMeta: {
    fontSize: 13,
  },
  mockCardDifficulty: {
    fontSize: 13,
    fontWeight: '500',
  },
  startTestButton: {
    marginTop: 2,
    alignSelf: 'flex-start',
    paddingHorizontal: 14,
    paddingVertical: 10,
  },
  startTestButtonText: {
    fontSize: 13,
    fontWeight: '700',
  },
  subjectContainer: {
    paddingHorizontal: 16,
  },
  subjectScrollBar: {
    gap: 8,
    paddingBottom: 4,
  },
  filterChip: {
    borderRadius: 999,
    borderWidth: 1,
    paddingHorizontal: 12,
    paddingVertical: 8,
  },
  filterChipActive: {},
  filterChipText: {
    fontSize: 12,
    fontWeight: '600',
  },
  filterChipTextActive: {},
  subjectContent: {
    marginTop: 12,
    gap: 12,
  },
  groupBlock: {
    gap: 10,
  },
  groupTitle: {
    fontSize: 15,
    fontWeight: '700',
  },
  subjectItemCard: {
    padding: 14,
    borderRadius: 14,
    borderWidth: 1,
    gap: 8,
  },
  subjectItemTitle: {
    fontSize: 14,
    fontWeight: '700',
  },
  subjectItemMeta: {
    fontSize: 12,
  },
  pyqContainer: {
    paddingHorizontal: 16,
  },
  pyqCard: {
    padding: 14,
    borderRadius: 14,
    borderWidth: 1,
    gap: 8,
  },
  pyqTitle: {
    fontSize: 14,
    fontWeight: '700',
  },
  pyqSubtitle: {
    fontSize: 12,
  },
  billingSheet: {
    alignSelf: 'center',
    width: '100%',
    maxWidth: 640,
    maxHeight: '86%',
    borderTopLeftRadius: 34,
    borderTopRightRadius: 34,
    backgroundColor: '#FFFFFF',
    overflow: 'hidden',
    shadowColor: '#0F172A',
    shadowOffset: { width: 0, height: -12 },
    shadowOpacity: 0.18,
    shadowRadius: 36,
    elevation: 20,
  },
  billingHeader: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 14,
    paddingTop: 18,
    paddingHorizontal: 22,
  },
  billingEyebrow: {
    fontSize: 11,
    lineHeight: 14,
    fontWeight: '900',
    letterSpacing: 2.6,
    color: '#4C1D95',
  },
  billingTitle: {
    marginTop: 8,
    fontSize: 28,
    lineHeight: 34,
    fontWeight: '900',
    color: '#0F172A',
  },
  billingSubtitle: {
    marginTop: 6,
    fontSize: 14.5,
    lineHeight: 21,
    color: '#64748B',
  },
  billingCloseButton: {
    width: 52,
    height: 52,
    borderRadius: 18,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: '#FFFFFF',
    borderWidth: 1,
    borderColor: '#E5E7EB',
  },
  billingStatusSummary: {
    flexDirection: 'row',
    marginTop: 18,
    marginHorizontal: 22,
    borderRadius: 22,
    borderWidth: 1,
    borderColor: '#D8E1F0',
    backgroundColor: '#FFFFFF',
    overflow: 'hidden',
  },
  billingStatusSummaryCell: {
    flex: 1,
    minHeight: 108,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    paddingHorizontal: 16,
    paddingVertical: 14,
  },
  billingStatusSummaryDivider: {
    width: 1,
    backgroundColor: '#E5E7EB',
    marginVertical: 14,
  },
  billingStatusSummaryIcon: {
    width: 54,
    height: 54,
    borderRadius: 18,
    alignItems: 'center',
    justifyContent: 'center',
  },
  billingStatusSummaryIconPurple: {
    backgroundColor: '#EDE9FE',
  },
  billingStatusSummaryIconViolet: {
    backgroundColor: '#F3E8FF',
  },
  billingStatusSummaryBody: {
    flex: 1,
  },
  billingStatusSummaryLabel: {
    fontSize: 13,
    fontWeight: '800',
    color: '#64748B',
  },
  billingStatusSummaryValue: {
    marginTop: 3,
    fontSize: 16,
    lineHeight: 22,
    fontWeight: '900',
    color: '#0F172A',
  },
  billingStatusSummarySubtext: {
    marginTop: 4,
    fontSize: 12,
    lineHeight: 16,
    color: '#64748B',
  },
  billingScrollContent: {
    paddingBottom: 8,
    gap: 18,
  },
  billingConnectionCard: {
    marginTop: 2,
    marginHorizontal: 22,
    borderRadius: 16,
    borderWidth: 1,
    borderColor: '#BFDBFE',
    backgroundColor: '#EFF6FF',
    paddingHorizontal: 14,
    paddingVertical: 12,
  },
  billingConnectionText: {
    fontSize: 12,
    lineHeight: 18,
    fontWeight: '700',
    color: '#1E3A8A',
  },
  billingSection: {
    paddingHorizontal: 22,
  },
  billingSectionTitle: {
    marginTop: 6,
    fontSize: 18,
    lineHeight: 22,
    fontWeight: '900',
    color: '#111827',
  },
  billingSectionSubtitle: {
    marginTop: 2,
    fontSize: 13,
    lineHeight: 18,
    color: '#64748B',
  },
  billingPremiumCard: {
    marginTop: 10,
    borderRadius: 24,
    borderWidth: 1.5,
    backgroundColor: '#FFFFFF',
    padding: 18,
    shadowOffset: { width: 0, height: 18 },
    shadowOpacity: 0.14,
    shadowRadius: 38,
    elevation: 10,
  },
  billingPremiumCardTitle: {
    fontSize: 20,
    lineHeight: 26,
    fontWeight: '900',
    color: '#0F172A',
  },
  billingPremiumCardSubtitle: {
    marginTop: 4,
    fontSize: 13,
    lineHeight: 19,
    color: '#64748B',
  },
  billingPremiumBadge: {
    alignSelf: 'flex-start',
    minHeight: 34,
    borderRadius: 999,
    borderWidth: 1,
    paddingHorizontal: 12,
    alignItems: 'center',
    justifyContent: 'center',
  },
  billingPremiumBadgeText: {
    fontSize: 11,
    lineHeight: 14,
    fontWeight: '900',
  },
  billingOfferRibbonWrap: {
    position: 'absolute',
    top: 0,
    right: 0,
    alignItems: 'flex-end',
    zIndex: 2,
  },
  billingOfferRibbonPrimary: {
    minHeight: 40,
    minWidth: 138,
    borderBottomLeftRadius: 16,
    borderTopRightRadius: 22,
    paddingHorizontal: 14,
    alignItems: 'center',
    justifyContent: 'center',
  },
  billingOfferRibbonPrimaryText: {
    fontSize: 11,
    lineHeight: 14,
    fontWeight: '900',
    color: '#FFFFFF',
  },
  billingOfferRibbonSecondary: {
    minHeight: 34,
    minWidth: 110,
    borderBottomLeftRadius: 14,
    paddingHorizontal: 12,
    alignItems: 'center',
    justifyContent: 'center',
  },
  billingOfferRibbonSecondaryText: {
    fontSize: 10.5,
    lineHeight: 13,
    fontWeight: '900',
  },
  billingOfferBodyRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 16,
    marginTop: 14,
  },
  billingOfferBodyRowStacked: {
    flexDirection: 'column',
  },
  billingOfferPrimaryPane: {
    flex: 1,
    minWidth: 0,
  },
  billingOfferFeaturePane: {
    flex: 1.02,
    minWidth: 0,
    gap: 8,
  },
  billingOfferMrpText: {
    marginTop: 14,
    fontSize: 18,
    lineHeight: 24,
    color: '#94A3B8',
    textDecorationLine: 'line-through',
    fontWeight: '700',
  },
  billingPremiumPriceRow: {
    flexDirection: 'row',
    alignItems: 'flex-end',
    marginTop: 6,
    gap: 6,
    flexWrap: 'wrap',
  },
  billingPremiumPrice: {
    fontSize: 42,
    lineHeight: 46,
    fontWeight: '900',
    color: '#0F172A',
  },
  billingPremiumPeriod: {
    fontSize: 13.5,
    lineHeight: 20,
    color: '#64748B',
    marginBottom: 5,
  },
  billingOfferReferralStrip: {
    marginTop: 16,
    borderRadius: 14,
    borderWidth: 1,
    borderColor: '#E9D5FF',
    backgroundColor: '#FAF5FF',
    paddingHorizontal: 12,
    paddingVertical: 10,
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 10,
  },
  billingOfferReferralIconWrap: {
    width: 26,
    height: 26,
    borderRadius: 13,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: '#FFFFFF',
  },
  billingOfferReferralCopy: {
    flex: 1,
  },
  billingOfferReferralTitle: {
    fontSize: 13.5,
    lineHeight: 18,
    fontWeight: '900',
  },
  billingOfferReferralMeta: {
    marginTop: 2,
    fontSize: 11.5,
    lineHeight: 16,
    color: '#16A34A',
    fontWeight: '700',
  },
  billingFeatureGrid: {
    flexDirection: 'column',
    gap: 8,
    marginTop: 0,
  },
  billingFeatureChip: {
    minHeight: 42,
    borderRadius: 999,
    backgroundColor: '#F8FAFC',
    borderWidth: 1,
    borderColor: '#EEF2F7',
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    paddingHorizontal: 12,
    paddingVertical: 10,
  },
  billingFeatureChipHalf: {
    width: '48.5%',
  },
  billingFeatureChipText: {
    flex: 1,
    fontSize: 13,
    lineHeight: 17,
    fontWeight: '700',
    color: '#0F172A',
  },
  billingPrimaryActionButton: {
    marginTop: 16,
    borderRadius: 16,
    overflow: 'hidden',
  },
  billingPrimaryActionGradient: {
    minHeight: 52,
    borderRadius: 16,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    position: 'relative',
    paddingHorizontal: 18,
  },
  billingActionButtonText: {
    color: '#FFFFFF',
    fontSize: 15,
    lineHeight: 18,
    fontWeight: '900',
  },
  billingActionArrowBubble: {
    position: 'absolute',
    right: 14,
    width: 34,
    height: 34,
    borderRadius: 17,
    backgroundColor: '#FFFFFF',
    alignItems: 'center',
    justifyContent: 'center',
  },
  billingCoinActionText: {
    color: '#FFFFFF',
    fontSize: 13.5,
    lineHeight: 17,
    fontWeight: '900',
  },
  billingOfferFootnoteRow: {
    marginTop: 12,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 6,
  },
  billingPremiumFootnote: {
    fontSize: 11,
    lineHeight: 15,
    color: '#64748B',
    textAlign: 'center',
  },
  billingOfferNoticeText: {
    marginTop: 10,
    fontSize: 11.5,
    lineHeight: 16,
    color: '#D97706',
    textAlign: 'center',
  },
  billingCoinGrid: {
    flexDirection: 'row',
    gap: 12,
    marginTop: 10,
  },
  billingCoinGridStacked: {
    flexDirection: 'column',
  },
  billingInfoCard: {
    marginTop: 16,
    marginHorizontal: 22,
    borderRadius: 18,
    borderWidth: 1,
    borderColor: '#D8E1F0',
    backgroundColor: '#F8FAFC',
    padding: 14,
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 10,
  },
  billingInfoText: {
    flex: 1,
    fontSize: 12,
    lineHeight: 18,
    color: '#334155',
  },
  billingCoinCard: {
    flex: 1,
    minHeight: 132,
    borderRadius: 22,
    borderWidth: 1,
    borderColor: '#E5E7EB',
    backgroundColor: '#FFFFFF',
    padding: 14,
    shadowColor: '#0F172A',
    shadowOffset: { width: 0, height: 10 },
    shadowOpacity: 0.08,
    shadowRadius: 28,
    elevation: 6,
  },
  billingCoinCardPopular: {
    borderWidth: 2,
    borderColor: '#06B6D4',
  },
  billingCoinBadge: {
    position: 'absolute',
    top: 12,
    right: 12,
    minHeight: 24,
    borderRadius: 999,
    backgroundColor: '#ECFEFF',
    paddingHorizontal: 9,
    alignItems: 'center',
    justifyContent: 'center',
  },
  billingCoinBadgeText: {
    fontSize: 10,
    lineHeight: 12,
    fontWeight: '900',
    color: '#0891B2',
  },
  billingCoinTitle: {
    fontSize: 16,
    lineHeight: 20,
    fontWeight: '900',
    color: '#111827',
  },
  billingCoinSubtitle: {
    marginTop: 4,
    fontSize: 13,
    lineHeight: 18,
    color: '#64748B',
  },
  billingCoinPrice: {
    marginTop: 8,
    fontSize: 28,
    lineHeight: 32,
    fontWeight: '900',
    color: '#111827',
  },
  billingCoinActionButton: {
    marginTop: 12,
    borderRadius: 14,
    overflow: 'hidden',
  },
  billingCoinActionGradient: {
    height: 42,
    borderRadius: 14,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 16,
  },
  billingButtonDisabled: {
    opacity: 0.56,
  },
  billingRestoreButton: {
    alignSelf: 'center',
    marginTop: 14,
    paddingHorizontal: 10,
    paddingVertical: 6,
  },
  billingRestoreButtonDisabled: {
    opacity: 0.56,
  },
  billingRestoreButtonText: {
    fontSize: 14,
    lineHeight: 18,
    fontWeight: '900',
    color: '#6D28D9',
  },
  billingSupportHintRow: {
    marginTop: 6,
    paddingHorizontal: 20,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
  },
  billingSupportHint: {
    fontSize: 12,
    lineHeight: 16,
    color: '#64748B',
  },
  toastWrap: {
    position: 'absolute',
    left: 0,
    right: 0,
    bottom: 88,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 24,
  },
  toastCard: {
    borderRadius: 999,
    borderWidth: 1,
    paddingHorizontal: 16,
    paddingVertical: 10,
  },
  toastText: {
    fontSize: 13,
    fontWeight: '600',
    textAlign: 'center',
  },
  permissionPromptOverlay: {
    flex: 1,
    backgroundColor: 'rgba(2, 6, 23, 0.42)',
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 20,
  },
  permissionPromptBackdrop: {
    position: 'absolute',
    top: 0,
    right: 0,
    bottom: 0,
    left: 0,
  },
  permissionPromptSafe: {
    width: '100%',
    maxWidth: 420,
  },
  permissionPromptCard: {
    borderRadius: 28,
    borderWidth: 1,
    paddingHorizontal: 20,
    paddingTop: 20,
    paddingBottom: 18,
    shadowOffset: { width: 0, height: 18 },
    shadowOpacity: 0.18,
    shadowRadius: 34,
    elevation: 16,
  },
  permissionPromptIconWrap: {
    width: 52,
    height: 52,
    borderRadius: 18,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  permissionPromptTitle: {
    marginTop: 16,
    fontSize: 21,
    lineHeight: 26,
    fontWeight: '900',
  },
  permissionPromptBody: {
    marginTop: 8,
    fontSize: 14,
    lineHeight: 20,
  },
  appPermissionsCard: {
    borderRadius: 28,
    borderWidth: 1,
    paddingHorizontal: 20,
    paddingTop: 20,
    paddingBottom: 18,
    shadowOffset: { width: 0, height: 18 },
    shadowOpacity: 0.18,
    shadowRadius: 34,
    elevation: 16,
  },
  appPermissionsIconWrap: {
    width: 58,
    height: 58,
    borderRadius: 20,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  appPermissionsStatusList: {
    marginTop: 18,
    gap: 10,
  },
  appPermissionsStatusRow: {
    borderRadius: 18,
    borderWidth: 1,
    paddingHorizontal: 12,
    paddingVertical: 11,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 12,
  },
  appPermissionsStatusMain: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    flex: 1,
  },
  appPermissionsStatusIcon: {
    width: 34,
    height: 34,
    borderRadius: 12,
    alignItems: 'center',
    justifyContent: 'center',
  },
  appPermissionsStatusLabel: {
    fontSize: 13.5,
    fontWeight: '800',
  },
  appPermissionsStatusValue: {
    fontSize: 12.5,
    fontWeight: '700',
  },
  appPermissionsFooterActions: {
    marginTop: 14,
  },
  permissionPromptActions: {
    flexDirection: 'row',
    gap: 10,
    marginTop: 18,
  },
  permissionPromptSecondaryButton: {
    flex: 1,
    minHeight: 48,
    borderRadius: 16,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 14,
  },
  permissionPromptSecondaryText: {
    fontSize: 14,
    fontWeight: '800',
  },
  permissionPromptPrimaryButton: {
    flex: 1,
    minHeight: 48,
    borderRadius: 16,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 14,
  },
  permissionPromptPrimaryButtonDisabled: {
    opacity: 0.62,
  },
  permissionPromptPrimaryText: {
    color: '#FFFFFF',
    fontSize: 14,
    fontWeight: '900',
  },
  resultSummaryTitle: {
    fontSize: 15,
    fontWeight: '700',
    lineHeight: 20,
    marginBottom: 12,
  },
  resultSummaryGrid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 12,
  },
  resultSummaryTile: {
    minHeight: 86,
    borderRadius: 14,
    borderWidth: 1,
    paddingHorizontal: 14,
    paddingVertical: 12,
    justifyContent: 'space-between',
  },
  resultSummaryLabel: {
    fontSize: 12,
    fontWeight: '600',
    lineHeight: 17,
  },
  resultSummaryValue: {
    marginTop: 10,
    fontSize: 22,
    fontWeight: '800',
    lineHeight: 28,
  },
});
