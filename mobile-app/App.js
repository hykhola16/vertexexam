import React, { createContext, useContext, useEffect, useMemo, useRef, useState } from 'react';
import { StatusBar } from 'expo-status-bar';
import {
  ActivityIndicator,
  AppState,
  Dimensions,
  FlatList,
  Image,
  KeyboardAvoidingView,
  LayoutAnimation,
  Modal,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  UIManager,
  useWindowDimensions,
  View,
} from 'react-native';
import { SafeAreaProvider, SafeAreaView, useSafeAreaInsets } from 'react-native-safe-area-context';
import { Ionicons } from '@expo/vector-icons';
import * as ImagePicker from 'expo-image-picker';

const API_BASE_URL = process.env.EXPO_PUBLIC_API_URL || 'http://192.168.1.9:8000';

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
const profileVersion = '1.0.3';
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

const ThemeContext = createContext(null);

const palettes = {
  light: {
    appBg: '#eef4fb',
    panel: '#ffffff',
    panelSoft: '#f7f9fc',
    panelAlt: '#eef3f9',
    border: 'rgba(15,23,42,0.08)',
    borderStrong: 'rgba(15,23,42,0.12)',
    textStrong: '#0f1f32',
    text: '#25384d',
    textSoft: '#516377',
    muted: '#7c8ea3',
    accent: '#f97316',
    accentSoft: 'rgba(249,115,22,0.14)',
    inverse: '#ffffff',
    overlay: '#eef4fb',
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
    accent: '#f97316',
    accentSoft: 'rgba(249,115,22,0.18)',
    inverse: '#ffffff',
    overlay: '#050b14',
    statusBar: 'light',
  },
};

function useThemeMode() {
  return useContext(ThemeContext);
}

export default function App() {
  const [token, setToken] = useState('');
  const [bootstrap, setBootstrap] = useState(null);
  const [screen, setScreen] = useState('home');
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const [practiceSession, setPracticeSession] = useState(null);
  const [mockAttempt, setMockAttempt] = useState(null);
  const [mockSubmittedView, setMockSubmittedView] = useState('result');
  const mockAttemptRef = useRef(null);
  const mockSaveQueueRef = useRef(Promise.resolve());
  const [theme, setTheme] = useState('light');
  const [form, setForm] = useState({
    email: '',
    password: '',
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
  const [communityComposer, setCommunityComposer] = useState({
    title: '',
    description: '',
    tags: [],
    image: null,
    imagePreview: '',
    tagSearch: '',
  });
  const [communityThread, setCommunityThread] = useState(null);
  const [communityThreadLoading, setCommunityThreadLoading] = useState(false);
  const [communityThreadSort, setCommunityThreadSort] = useState('top');
  const [communityReplyDraft, setCommunityReplyDraft] = useState({
    text: '',
    image: null,
    imagePreview: '',
  });
  const [communityReplyBusy, setCommunityReplyBusy] = useState(false);
  const [viniVisible, setViniVisible] = useState(false);
  const [viniDraft, setViniDraft] = useState('');
  const [viniSending, setViniSending] = useState(false);
  const [viniMessages, setViniMessages] = useState([]);

  const palette = palettes[theme];
  const themeStyles = useMemo(() => createThemeStyles(palette, theme), [palette, theme]);
  const themeValue = useMemo(() => ({
    theme,
    palette,
    themeStyles,
    toggleTheme: () => setTheme((current) => current === 'light' ? 'dark' : 'light'),
  }), [theme, palette, themeStyles]);

  useEffect(() => {
    mockAttemptRef.current = mockAttempt;
  }, [mockAttempt]);

  async function fetchJson(path, options = {}, authToken = token) {
    const isFormData = typeof FormData !== 'undefined' && options?.body instanceof FormData;
    const response = await fetch(`${API_BASE_URL}${path}`, {
      headers: {
        Accept: 'application/json',
        ...(isFormData ? {} : { 'Content-Type': 'application/json' }),
        ...(authToken ? { Authorization: `Bearer ${authToken}` } : {}),
      },
      ...options,
    });

    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
      throw new Error(data?.message || Object.values(data?.errors || {})?.flat?.()[0] || 'Request failed');
    }

    return data;
  }

  useEffect(() => {
    const timeout = setTimeout(() => setCommunityDebouncedQuery(communityQuery.trim()), 300);
    return () => clearTimeout(timeout);
  }, [communityQuery]);

  async function refreshBootstrap(authToken = token) {
    setBusy(true);
    try {
      const data = await fetchJson('/api/student/bootstrap', {}, authToken);
      setBootstrap(data);
    } catch (error) {
      setMessage(error.message);
    } finally {
      setBusy(false);
    }
  }

  async function login() {
    setBusy(true);
    try {
      const data = await fetchJson('/api/mobile/login', {
        method: 'POST',
        body: JSON.stringify(form),
      }, '');
      setToken(data.token);
      setMessage('Connected to Vertex Exam backend.');
      await refreshBootstrap(data.token);
    } catch (error) {
      setMessage(`${error.message}. API URL: ${API_BASE_URL}. Check EXPO_PUBLIC_API_URL and ensure your phone is on the same Wi-Fi as Laravel.`);
    } finally {
      setBusy(false);
    }
  }

  async function startPractice(payload) {
    setBusy(true);
    try {
      const data = await fetchJson('/api/practice-sessions', {
        method: 'POST',
        body: JSON.stringify(payload),
      });
      setPracticeSession(data);
    } catch (error) {
      setMessage(error.message);
    } finally {
      setBusy(false);
    }
  }

  async function answerPractice(sessionQuestionId, extra = {}) {
    if (!practiceSession) return;
    setBusy(true);
    try {
      const data = await fetchJson(`/api/practice-sessions/${practiceSession.id}/answer`, {
        method: 'POST',
        body: JSON.stringify({ session_question_id: sessionQuestionId, time_spent_seconds: 35, ...extra }),
      });
      setPracticeSession(data);
    } catch (error) {
      setMessage(error.message);
    } finally {
      setBusy(false);
    }
  }

  async function finishPractice() {
    if (!practiceSession) return;
    setBusy(true);
    try {
      await fetchJson(`/api/practice-sessions/${practiceSession.id}/complete`, { method: 'POST' });
      setPracticeSession(null);
      await refreshBootstrap();
    } catch (error) {
      setMessage(error.message);
    } finally {
      setBusy(false);
    }
  }

  async function startMock(mockId) {
    setBusy(true);
    try {
      const data = await fetchJson(`/api/mock-tests/${mockId}/start`, { method: 'POST' });
      setMockAttempt(data);
    } catch (error) {
      setMessage(error.message);
    } finally {
      setBusy(false);
    }
  }

  async function resumeMockAttempt(attemptId) {
    setBusy(true);
    try {
      const data = await fetchJson(`/api/mock-attempts/${attemptId}/resume`, { method: 'POST' });
      setMockAttempt(data);
    } catch (error) {
      setMessage(error.message);
    } finally {
      setBusy(false);
    }
  }

  async function pauseMockAttempt(attemptId) {
    setBusy(true);
    try {
      await fetchJson(`/api/mock-attempts/${attemptId}/pause`, { method: 'POST' });
      setMockAttempt(null);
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
    if (!attemptId) return mockAttemptRef.current;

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
        setMessage(error.message || 'Mock answer could not be saved. Resyncing the test.');
        try {
          const restored = await fetchJson(`/api/mock-attempts/${attemptId}`);
          setMockAttempt((current) => current?.id === attemptId ? restored : current);
          return restored;
        } catch {
          return mockAttemptRef.current;
        }
      }
    });
  }

  async function submitCurrentMock() {
    if (!mockAttempt) return;
    setBusy(true);
    try {
      setMockSubmittedView('result');
      const data = await fetchJson(`/api/mock-attempts/${mockAttempt.id}/submit`, { method: 'POST' });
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
    setBusy(true);
    try {
      setMockSubmittedView(view || 'result');
      const data = await fetchJson(`/api/mock-attempts/${attemptId}`);
      setMockAttempt(data);
    } catch (error) {
      setMessage(error.message || 'Completed mock could not be opened.');
    } finally {
      setBusy(false);
    }
  }

  async function saveStudentProfile(payload) {
    if (!bootstrap) return;
    setBusy(true);
    try {
      await fetchJson('/api/student/profile', {
        method: 'PUT',
        body: payload,
      });
      setMessage('Profile updated successfully.');
      await refreshBootstrap();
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
      setMessage(data.message || 'Password updated successfully.');
      return data;
    } catch (error) {
      setMessage(error.message);
      throw error;
    } finally {
      setBusy(false);
    }
  }

  async function logoutStudent() {
    setBusy(true);
    try {
      await fetchJson('/api/mobile/logout', { method: 'POST' });
      setToken('');
      setBootstrap(null);
      setScreen('home');
      setMessage('Logged out successfully.');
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
      const data = await fetchJson('/api/v1/ai/chat', {
        method: 'POST',
        body: JSON.stringify({ message: text }),
      });

      setViniMessages((current) => [
        ...current,
        {
          id: `assistant-${Date.now()}`,
          role: 'assistant',
          text: data?.answer || 'Vini could not answer right now.',
          source: data?.source || 'unknown',
        },
      ]);
    } catch (error) {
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

  function buildCommunityImagePayload(asset, fallbackName) {
    if (!asset?.uri) return null;

    const fileName = asset.fileName || fallbackName;
    const extension = fileName.split('.').pop() || 'jpg';

    return {
      uri: asset.uri,
      name: fileName,
      type: asset.mimeType || `image/${extension}`,
    };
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

  async function pickCommunityImage(target) {
    const permission = await ImagePicker.requestMediaLibraryPermissionsAsync();
    if (!permission.granted) {
      setMessage('Media permission is required to attach an image.');
      return;
    }

    const result = await ImagePicker.launchImageLibraryAsync({
      mediaTypes: ImagePicker.MediaTypeOptions.Images,
      quality: 0.8,
      allowsEditing: true,
      aspect: [16, 9],
    });

    if (result.canceled || !result.assets?.[0]) {
      return;
    }

    const asset = result.assets[0];

    if (target === 'composer') {
      setCommunityComposer((current) => ({
        ...current,
        image: asset,
        imagePreview: asset.uri,
      }));
      return;
    }

    setCommunityReplyDraft((current) => ({
      ...current,
      image: asset,
      imagePreview: asset.uri,
    }));
  }

  async function submitCommunityDoubt() {
    const tempId = `temp-doubt-${Date.now()}`;
    const optimisticItem = {
      id: tempId,
      userId: 'self',
      title: communityComposer.title.trim(),
      description: communityComposer.description.trim(),
      imageUrl: communityComposer.imagePreview || '',
      tags: communityComposer.tags,
      upvotesCount: 0,
      repliesCount: 0,
      isSolved: false,
      createdAt: new Date().toISOString(),
      hasUpvoted: false,
      canMarkSolved: true,
      user: {
        id: 'self',
        name: 'You',
        avatar: null,
      },
    };

    setCommunityComposerBusy(true);
    setCommunityItems((current) => [optimisticItem, ...current]);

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
      setCommunityItems((current) => current.map((item) => item.id === tempId ? data.doubt : item));
      setCommunityComposerVisible(false);
      setCommunityComposer({
        title: '',
        description: '',
        tags: [],
        image: null,
        imagePreview: '',
        tagSearch: '',
      });
      setMessage('Doubt posted to community.');
    } catch (error) {
      setCommunityItems((current) => current.filter((item) => item.id !== tempId));
      setMessage(error.message);
    } finally {
      setCommunityComposerBusy(false);
    }
  }

  async function toggleCommunityVote({ doubtId = null, replyId = null }) {
    let previousDoubt = null;
    let previousReply = null;

    if (doubtId) {
      updateCommunityItem(doubtId, (item) => {
        previousDoubt = item;
        return {
          ...item,
          hasUpvoted: !item.hasUpvoted,
          upvotesCount: item.upvotesCount + (item.hasUpvoted ? -1 : 1),
        };
      });

      setCommunityThread((current) => {
        if (!current || current.doubt.id !== String(doubtId)) return current;
        previousDoubt = previousDoubt || current.doubt;
        return {
          ...current,
          doubt: {
            ...current.doubt,
            hasUpvoted: !current.doubt.hasUpvoted,
            upvotesCount: current.doubt.upvotesCount + (current.doubt.hasUpvoted ? -1 : 1),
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
            return {
              ...reply,
              hasUpvoted: !reply.hasUpvoted,
              upvotesCount: reply.upvotesCount + (reply.hasUpvoted ? -1 : 1),
            };
          }),
        };
      });
    }

    try {
      const data = await fetchJson('/api/upvote', {
        method: 'POST',
        body: JSON.stringify({
          doubt_id: doubtId || null,
          reply_id: replyId || null,
        }),
      });

      if (data.targetType === 'doubt') {
        updateCommunityItem(data.targetId, (item) => ({ ...item, hasUpvoted: data.hasUpvoted, upvotesCount: data.upvotesCount }));
        setCommunityThread((current) => current?.doubt?.id === data.targetId ? {
          ...current,
          doubt: {
            ...current.doubt,
            hasUpvoted: data.hasUpvoted,
            upvotesCount: data.upvotesCount,
          },
        } : current);
      }

      if (data.targetType === 'reply') {
        setCommunityThread((current) => current ? {
          ...current,
          replies: current.replies.map((reply) => reply.id === data.targetId ? {
            ...reply,
            hasUpvoted: data.hasUpvoted,
            upvotesCount: data.upvotesCount,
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
    if (!communityThread) return;

    const tempId = `temp-reply-${Date.now()}`;
    const optimisticReply = {
      id: tempId,
      doubtId: communityThread.doubt.id,
      userId: 'self',
      text: communityReplyDraft.text.trim(),
      imageUrl: communityReplyDraft.imagePreview || '',
      upvotesCount: 0,
      createdAt: new Date().toISOString(),
      hasUpvoted: false,
      user: { id: 'self', name: 'You', avatar: null },
    };

    setCommunityReplyBusy(true);
    setCommunityThread((current) => current ? { ...current, replies: [optimisticReply, ...current.replies] } : current);
    updateCommunityItem(communityThread.doubt.id, (item) => ({ ...item, repliesCount: item.repliesCount + 1 }));

    try {
      const body = new FormData();
      body.append('doubt_id', communityThread.doubt.id);
      body.append('text', communityReplyDraft.text.trim());
      const imagePayload = buildCommunityImagePayload(communityReplyDraft.image, `community-reply-${Date.now()}.jpg`);
      if (imagePayload) {
        body.append('image', imagePayload);
      }

      const data = await fetchJson('/api/reply', { method: 'POST', body });
      setCommunityThread((current) => current ? {
        ...current,
        replies: current.replies.map((reply) => reply.id === tempId ? data.reply : reply),
      } : current);
      setCommunityReplyDraft({ text: '', image: null, imagePreview: '' });
    } catch (error) {
      setCommunityThread((current) => current ? {
        ...current,
        replies: current.replies.filter((reply) => reply.id !== tempId),
      } : current);
      updateCommunityItem(communityThread.doubt.id, (item) => ({ ...item, repliesCount: Math.max(0, item.repliesCount - 1) }));
      setMessage(error.message);
    } finally {
      setCommunityReplyBusy(false);
    }
  }

  const value = {
    token,
    bootstrap,
    screen,
    setScreen,
    busy,
    message,
    setMessage,
    practiceSession,
    setPracticeSession,
    mockAttempt,
    setMockAttempt,
    mockSubmittedView,
    setMockSubmittedView,
    login,
    startPractice,
    answerPractice,
    finishPractice,
    startMock,
    resumeMockAttempt,
    openSubmittedMockAttempt,
    pauseMockAttempt,
    registerMockViolation,
    answerMock,
    submitCurrentMock,
    saveStudentProfile,
    updateStudentPassword,
    logoutStudent,
    form,
    setForm,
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
    sendViniMessage,
    fetchCommunityFeed,
    loadMoreCommunity,
    openCommunityThread,
    pickCommunityImage,
    submitCommunityDoubt,
    toggleCommunityVote,
    toggleCommunitySolved,
    submitCommunityReply,
  };

  return (
    <SafeAreaProvider>
      <ThemeContext.Provider value={themeValue}>
        <AppBody {...value} />
      </ThemeContext.Provider>
    </SafeAreaProvider>
  );
}

function AppBody({
  token,
  bootstrap,
  busy,
  message,
  setMessage,
  practiceSession,
  setPracticeSession,
  mockAttempt,
  setMockAttempt,
  mockSubmittedView,
  setMockSubmittedView,
  login,
  startPractice,
  answerPractice,
  finishPractice,
  startMock,
  resumeMockAttempt,
  openSubmittedMockAttempt,
  pauseMockAttempt,
  registerMockViolation,
  answerMock,
  submitCurrentMock,
  saveStudentProfile,
  updateStudentPassword,
  logoutStudent,
  form,
  setForm,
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
  sendViniMessage,
  fetchCommunityFeed,
  loadMoreCommunity,
  openCommunityThread,
  pickCommunityImage,
  submitCommunityDoubt,
  toggleCommunityVote,
  toggleCommunitySolved,
  submitCommunityReply,
}) {
  const insets = useSafeAreaInsets();
  const { width: screenWidth } = useWindowDimensions();
  const compactTabBar = screenWidth < 380;
  const { palette, theme, themeStyles, toggleTheme } = useThemeMode();
  const [mockView, setMockView] = useState('overview');
  const [subjectFilter, setSubjectFilter] = useState('All');
  const [topicFilter, setTopicFilter] = useState('All');
  const [toastMessage, setToastMessage] = useState('');
  const [practiceDetail, setPracticeDetail] = useState(null);
  const [mockIntro, setMockIntro] = useState(null);
  const [practiceScrollY, setPracticeScrollY] = useState(0);
  const [practiceQuestionId, setPracticeQuestionId] = useState(null);
  const [homeBannerIndex, setHomeBannerIndex] = useState(0);
  const [homeBannerPaused, setHomeBannerPaused] = useState(false);
  const scrollRef = useRef(null);
  const homeBannerRef = useRef(null);
  const practiceStripRef = useRef(null);
  const practiceStripViewportWidthRef = useRef(0);
  const practiceStripContentWidthRef = useRef(0);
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
  const catalog = bootstrap?.catalog || {};
  const revisionQueue = bootstrap?.revision_queue || [];
  const subjectSummaries = bootstrap?.subjects || [];
  const milestones = bootstrap?.milestones || [];
  const homeUi = bootstrap?.ui?.home || {};
  const mentorUi = bootstrap?.ui?.mentor || {};
  const mockCenterUi = bootstrap?.ui?.mock_center || {};
  const resolvedHomeBanners = Array.isArray(homeUi.banners) && homeUi.banners.length ? homeUi.banners : homeBannerData;
  const resolvedExamCategories = Array.isArray(homeUi.exam_categories) && homeUi.exam_categories.length ? homeUi.exam_categories : homeExamCategories;
  const resolvedMentorHero = mentorUi.hero || {};
  const resolvedMentorMiniCards = Array.isArray(mentorUi.mini_cards) && mentorUi.mini_cards.length ? mentorUi.mini_cards : mentorMiniCards;
  const resolvedMentorSubjectCards = Array.isArray(mentorUi.subject_cards) && mentorUi.subject_cards.length ? mentorUi.subject_cards : mentorSubjectCards;
  const resolvedPreviousAttempts = Array.isArray(mockCenterUi.previous_attempts) && mockCenterUi.previous_attempts.length ? mockCenterUi.previous_attempts : previousAttemptsData;
  const resolvedFullMocks = Array.isArray(mockCenterUi.full_mocks) && mockCenterUi.full_mocks.length ? mockCenterUi.full_mocks : fullMockData;
  const resolvedSubjectGroups = mockCenterUi.subject_groups && typeof mockCenterUi.subject_groups === 'object' && Object.keys(mockCenterUi.subject_groups).length ? mockCenterUi.subject_groups : subjectMockGroups;
  const resolvedTopicGroups = mockCenterUi.topic_groups && typeof mockCenterUi.topic_groups === 'object' && Object.keys(mockCenterUi.topic_groups).length ? mockCenterUi.topic_groups : topicMockGroups;
  const resolvedPyqMocks = Array.isArray(mockCenterUi.pyq_mocks) && mockCenterUi.pyq_mocks.length ? mockCenterUi.pyq_mocks : pyqData;
  const revisionIds = revisionQueue.map((item) => item.question_id);
  const currentQuestion = practiceSession?.session_questions?.find((item) => item.id === practiceQuestionId)
    || practiceSession?.session_questions?.find((item) => item.selected_option_id === null && !item.is_skipped)
    || practiceSession?.session_questions?.[0];
  const currentMockQuestion = mockAttempt?.answers?.find((item) => item.selected_option_id === null && !item.is_marked_for_review) || mockAttempt?.answers?.[0];
  const showSoonMessage = () => setToastMessage('Test attempt will be available soon');
  const isMockSubscreen = mockView !== 'overview';
  const mockViewLabel = getMockViewLabel(mockView);
  const homeBannerWidth = Math.min(Dimensions.get('window').width - 32, 388);
  const homeBannerSnapInterval = homeBannerWidth + HOME_BANNER_GAP;
  const homeBannerCount = resolvedHomeBanners.length;
  const homePerformanceCards = [
    { icon: 'checkbox-outline', label: 'Accuracy', value: `${overview.accuracy || 0}%` },
    { icon: 'sparkles-outline', label: 'Readiness', value: `${readiness.score || 0}%` },
    { icon: 'flame-outline', label: 'Streak', value: `${overview.streak || 0} Days` },
    { icon: 'trophy-outline', label: 'Mock Avg', value: `${overview.mock_average || 0}` },
  ];
  const appSubjects = catalog.subjects || [];
  const heroPracticePayload = resolvedMentorHero.payload || null;
  const isDarkTheme = theme === 'dark';
  const getMentorMiniToneStyle = (tone) => (!isDarkTheme ? styles[`mentorMiniCard${capitalize(tone)}`] : null);
  const getMentorMiniButtonToneStyle = (tone) => styles[`mentorButton${capitalize(tone)}`];
  const getMentorMiniIconToneStyle = (tone) => styles[`mentorMiniIcon${capitalize(tone)}`];
  const getMentorSubjectToneStyle = (tone) => (!isDarkTheme ? styles[`mentorSubjectCard${capitalize(tone)}`] : null);
  const getMentorSubjectButtonToneStyle = (tone) => styles[`mentorButton${capitalize(tone)}`];
  const getMentorSubjectDotToneStyle = (tone) => styles[`mentorSubjectDot${capitalize(tone)}`];
  const openPracticeDetail = (card) => {
    setPracticeDetail(card);
    requestAnimationFrame(() => scrollRef.current?.scrollTo({ y: 0, animated: false }));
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
    if (banner.action_type === 'practice_resume' && banner.payload?.session_id) {
      runCoachAction(banner.action_type, banner.payload);
      return;
    }
    if (String(banner.action_type || '').includes('revision')) {
      runCoachAction(banner.action_type, banner.payload);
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
        if (item.payload?.mock_id) {
          setMockSubmittedView('result');
          startMock(item.payload.mock_id);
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
    if (screen !== 'practice') {
      setPracticeDetail(null);
    }
  }, [screen]);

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

  useEffect(() => {
    if (screen !== 'home') return undefined;
    if (homeBannerPaused) return undefined;
    if (!homeBannerCount) return undefined;

    const interval = setInterval(() => {
      setHomeBannerIndex((current) => (current + 1) % homeBannerCount);
    }, 3000);

    return () => clearInterval(interval);
  }, [screen, homeBannerPaused, homeBannerCount]);

  useEffect(() => {
    if (screen !== 'home') return;
    homeBannerRef.current?.scrollTo({ x: homeBannerIndex * homeBannerSnapInterval, animated: true });
  }, [homeBannerIndex, homeBannerSnapInterval, screen]);

  if (!bootstrap) {
    return (
      <SafeAreaView style={[styles.safeArea, themeStyles.safeArea]}>
        <StatusBar style={palette.statusBar} />
        {!token ? (
          <View style={[styles.authShell, themeStyles.authShell]}>
            <Text style={[styles.kicker, themeStyles.kicker]}>Vertex Exam Mobile</Text>
            <Text style={[styles.title, themeStyles.title]}>Login and test the student experience in Expo Go.</Text>
            <Text style={[styles.copy, themeStyles.copy]}>Point EXPO_PUBLIC_API_URL to your Laravel server IP, then sign in with your real student account.</Text>

            <TextInput
              style={[styles.input, themeStyles.input]}
              autoCapitalize="none"
              placeholder="Email"
              placeholderTextColor={palette.muted}
              value={form.email}
              onChangeText={(email) => setForm((current) => ({ ...current, email }))}
            />
            <TextInput
              style={[styles.input, themeStyles.input]}
              secureTextEntry
              placeholder="Password"
              placeholderTextColor={palette.muted}
              value={form.password}
              onChangeText={(password) => setForm((current) => ({ ...current, password }))}
            />
            <Pressable style={styles.primaryButton} onPress={login}>
              {busy ? <ActivityIndicator color="#fff" /> : <Text style={styles.primaryButtonText}>Connect Mobile App</Text>}
            </Pressable>
            <Text style={[styles.infoText, themeStyles.infoText]}>Use the same student credentials that exist in your Laravel database.</Text>
            {!!message && <Text style={[styles.notice, themeStyles.notice]}>{message}</Text>}
          </View>
        ) : (
          <View style={styles.centered}>
            <ActivityIndicator color={palette.accent} />
            <Text style={[styles.copy, themeStyles.copy]}>Loading your mobile dashboard...</Text>
          </View>
        )}
      </SafeAreaView>
    );
  }
  return (
    <SafeAreaView style={[styles.safeArea, themeStyles.safeArea]}>
      <StatusBar style={palette.statusBar} />

      {screen === 'home' && (
        <View style={[styles.header, themeStyles.header]}>
          <View style={{ flex: 1 }}>
            <Text style={[styles.headerTitle, themeStyles.headerTitle]}>Hi, {bootstrap.user.name.split(' ')[0]} 👋</Text>
            <Text style={[styles.headerSubtitle, themeStyles.headerSubtitle]}>Stay focused. Your next score jump starts today.</Text>
          </View>
          <View style={styles.headerActions}>
            <Pressable style={[styles.iconButton, themeStyles.iconButton]}>
              <Ionicons name="notifications-outline" size={18} color={palette.textStrong} />
            </Pressable>
            <Pressable style={[styles.iconButton, themeStyles.iconButton]} onPress={() => setScreen('profile')}>
              <Ionicons name="person-outline" size={18} color={palette.textStrong} />
            </Pressable>
            <Pressable style={[styles.iconButton, themeStyles.iconButton]} onPress={toggleTheme}>
              <Ionicons name={theme === 'dark' ? 'sunny-outline' : 'moon-outline'} size={18} color={palette.textStrong} />
            </Pressable>
          </View>
        </View>
      )}

      {!!message && (
        <Text style={[styles.notice, themeStyles.notice]}>{message}</Text>
      )}

      {screen === 'community' && (
        <CommunityScreen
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
          composer={communityComposer}
          setComposer={setCommunityComposer}
          composerBusy={communityComposerBusy}
          thread={communityThread}
          setThread={setCommunityThread}
          threadLoading={communityThreadLoading}
          threadSort={communityThreadSort}
          setThreadSort={setCommunityThreadSort}
          replyDraft={communityReplyDraft}
          setReplyDraft={setCommunityReplyDraft}
          replyBusy={communityReplyBusy}
          onRetry={() => fetchCommunityFeed({ page: 1, append: false })}
          onLoadMore={loadMoreCommunity}
          onOpenThread={openCommunityThread}
          onPickComposerImage={() => pickCommunityImage('composer')}
          onPickReplyImage={() => pickCommunityImage('reply')}
          onSubmitDoubt={submitCommunityDoubt}
          onToggleUpvote={toggleCommunityVote}
          onToggleSolved={toggleCommunitySolved}
          onSubmitReply={submitCommunityReply}
        />
      )}

      {screen !== 'community' && (
      <ScrollView
        ref={scrollRef}
        contentContainerStyle={styles.scrollContent}
        showsVerticalScrollIndicator={false}
        scrollEventThrottle={16}
        onScroll={(event) => {
          if (screen === 'practice' && !practiceDetail) {
            setPracticeScrollY(event.nativeEvent.contentOffset.y);
          }
        }}
      >
        {screen === 'home' && (
          <View style={styles.homeScreen}>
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
                  {resolvedHomeBanners.map((banner) => (
                    <Pressable
                      key={banner.id || banner.title}
                      style={({ pressed }) => [
                        styles.homeBannerCard,
                        styles[`homeBannerCard${capitalize(banner.tone || 'blue')}`],
                        { width: homeBannerWidth },
                        getCardPressState(pressed),
                      ]}
                      onPress={() => handleBannerPress(banner)}
                    >
                      <View style={[styles.homeBannerOrb, styles.homeBannerOrbLarge]} />
                      <View style={[styles.homeBannerOrb, styles.homeBannerOrbSmall]} />
                      <View style={styles.homeBannerCopy}>
                        <Text style={[styles.homeBannerEyebrow, themeStyles.homeBannerEyebrow]}>{banner.eyebrow}</Text>
                        <Text style={[styles.homeBannerTitle, themeStyles.homeBannerTitle]}>{banner.title}</Text>
                        <Text style={[styles.homeBannerSubtitle, themeStyles.homeBannerSubtitle]}>{banner.subtitle}</Text>
                        <View style={styles.homeBannerCta}>
                          <Text style={styles.homeBannerCtaText}>{banner.cta}</Text>
                        </View>
                      </View>
                      <View style={[styles.homeBannerVisual, themeStyles.homeBannerVisual]}>
                        <View style={[styles.homeBannerVisualGlow, themeStyles.homeBannerVisualGlow]} />
                        <View style={[styles.homeBannerVisualScreen, themeStyles.homeBannerVisualScreen]}>
                          <View style={[styles.homeBannerVisualBar, styles.homeBannerVisualBarWide, themeStyles.homeBannerVisualBar]} />
                          <View style={[styles.homeBannerVisualBar, themeStyles.homeBannerVisualBar]} />
                          <View style={[styles.homeBannerVisualBar, styles.homeBannerVisualBarShort, themeStyles.homeBannerVisualBar]} />
                        </View>
                        <View style={[styles.homeBannerVisualCard, themeStyles.homeBannerVisualCard]}>
                          <View style={[styles.homeBannerVisualCardLine, themeStyles.homeBannerVisualBar]} />
                          <View style={[styles.homeBannerVisualCardLine, styles.homeBannerVisualCardLineShort, themeStyles.homeBannerVisualBar]} />
                        </View>
                        <View style={[styles.homeBannerVisualBadge, themeStyles.homeBannerVisualBadge]}>
                          <Text style={[styles.homeBannerVisualBadgeText, themeStyles.homeBannerVisualBadgeText]}>{bootstrap.user.name.slice(0, 1).toUpperCase()}</Text>
                        </View>
                      </View>
                    </Pressable>
                  ))}
                </ScrollView>

                <View style={styles.homeBannerDots}>
                  {resolvedHomeBanners.map((banner, index) => (
                    <Pressable
                      key={banner.id || banner.title}
                      style={[
                        styles.homeBannerDot,
                        index === homeBannerIndex && styles.homeBannerDotActive,
                        index === homeBannerIndex && themeStyles.homeBannerDotActive,
                      ]}
                      onPress={() => setHomeBannerIndex(index)}
                    />
                  ))}
                </View>
              </View>

              <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.homeStatsStrip}>
                {homePerformanceCards.map((card) => (
                  <View key={card.label} style={[styles.homeStatCard, themeStyles.homeStatCard]}>
                    <View style={[styles.homeStatGlow, themeStyles.homeStatGlow]} />
                    <View style={[styles.homeStatIconWrap, themeStyles.homeStatIconWrap]}>
                      <Ionicons name={card.icon} size={16} color={palette.accent} />
                    </View>
                    <Text style={[styles.homeStatLabel, themeStyles.homeStatLabel]}>{card.label}</Text>
                    <Text style={[styles.homeStatValue, themeStyles.homeStatValue]}>{card.value}</Text>
                    <View style={styles.homeStatMiniRow}>
                      <View style={[styles.homeStatMiniBar, styles.homeStatMiniBarWide, themeStyles.homeStatMiniBar]} />
                      <View style={[styles.homeStatMiniBar, themeStyles.homeStatMiniBar]} />
                    </View>
                  </View>
                ))}
              </ScrollView>

              <Pressable style={({ pressed }) => [styles.homeActionCard, styles.homeActionCardMentor, themeStyles.homeActionCard, getCardPressState(pressed)]} onPress={() => runCoachAction(coachActionType, coach?.primary_cta?.payload || recommendation.payload || {})}>
                <View style={styles.homeActionCopy}>
                  <Text style={[styles.homeActionTitle, themeStyles.homeActionTitle]}>{coachHeadline}</Text>
                  <Text style={[styles.homeActionSubtitle, themeStyles.homeActionSubtitle]}>{coachSummary}</Text>
                  {coach && coachWhySummary && coachWhySummary !== coachSummary ? (
                    <Text style={[styles.homeActionSubtitle, themeStyles.homeActionSubtitle, { marginTop: 8 }]}>{coachWhySummary}</Text>
                  ) : null}
                  {coachWeeklyReview ? (
                    <View style={[styles.homeCoachPreview, { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }]}>
                      <Text style={[styles.homeCoachPreviewLabel, { color: palette.textSoft }]}>{coachWeeklyReview.headline || 'Weekly review preview'}</Text>
                      <Text style={[styles.homeCoachPreviewText, { color: palette.textStrong }]}>{coachWeeklyReview.summary}</Text>
                      <View style={styles.homeCoachPreviewChipRow}>
                        {[coachWeeklyReview.consistency_label, coachWeeklyReview.focus_label, coachWeeklyReview.readiness_band].filter(Boolean).map((item) => (
                          <View key={item} style={[styles.homeCoachPreviewChip, { borderColor: palette.borderStrong, backgroundColor: palette.panel }]}>
                            <Text style={[styles.homeCoachPreviewChipText, { color: palette.textStrong }]}>{item}</Text>
                          </View>
                        ))}
                      </View>
                    </View>
                  ) : null}
                  <Pressable style={({ pressed }) => [styles.homeActionButton, themeStyles.homeActionButton, getButtonPressState(pressed)]} onPress={() => runCoachAction(coachActionType, coach?.primary_cta?.payload || recommendation.payload || {})}>
                    <Text style={styles.homeActionButtonText}>{coachPrimaryLabel}</Text>
                  </Pressable>
                </View>
                <View style={styles.homeActionVisual}>
                  <View style={[styles.homeActionVisualGlow, themeStyles.homeActionVisualGlow]} />
                  <View style={[styles.homeActionPanel, styles.homeActionPanelBack, themeStyles.homeActionPanel]} />
                  <View style={[styles.homeActionPanel, styles.homeActionPanelFront, themeStyles.homeActionPanel]}>
                    <View style={styles.homeActionPanelContent}>
                      <Ionicons name="sparkles-outline" size={22} color={palette.accent} />
                      <View style={[styles.homeActionPanelLine, themeStyles.homeActionPanelLine]} />
                      <View style={[styles.homeActionPanelLine, styles.homeActionPanelLineShort, themeStyles.homeActionPanelLine]} />
                    </View>
                  </View>
                </View>
              </Pressable>

              <Pressable style={({ pressed }) => [styles.homeActionCard, styles.homeActionCardMock, themeStyles.homeActionCard, getCardPressState(pressed)]} onPress={openHomeMock}>
                <View style={styles.homeActionCopy}>
                  <Text style={[styles.homeActionTitle, themeStyles.homeActionTitle]}>Full Mock Test</Text>
                  <Text style={[styles.homeActionSubtitle, themeStyles.homeActionSubtitle]}>100 Qs | 90 mins</Text>
                  <Pressable style={({ pressed }) => [styles.homeActionButton, themeStyles.homeActionButton, getButtonPressState(pressed)]} onPress={openHomeMock}>
                    <Text style={styles.homeActionButtonText}>Start Mock</Text>
                  </Pressable>
                </View>
                <View style={styles.homeActionVisual}>
                  <View style={[styles.homeActionVisualGlow, themeStyles.homeActionVisualGlow]} />
                  <View style={[styles.homeActionPanel, styles.homeActionPanelBack, themeStyles.homeActionPanel]} />
                  <View style={[styles.homeActionPanel, styles.homeActionPanelFront, themeStyles.homeActionPanel]}>
                    <View style={styles.homeActionPanelContent}>
                      <Ionicons name="clipboard-outline" size={22} color={palette.accent} />
                      <View style={[styles.homeActionPanelLine, themeStyles.homeActionPanelLine]} />
                      <View style={[styles.homeActionPanelLine, styles.homeActionPanelLineShort, themeStyles.homeActionPanelLine]} />
                    </View>
                  </View>
                </View>
              </Pressable>

              <View style={styles.homeCategoriesSection}>
                <Text style={[styles.homeSectionTitle, themeStyles.homeSectionTitle]}>Exam Categories</Text>
                <View style={styles.homeCategoriesGrid}>
                  {resolvedExamCategories.map((category) => (
                    <Pressable
                      key={category.id || category.title}
                      style={({ pressed }) => [styles.homeCategoryCard, themeStyles.homeCategoryCard, getCardPressState(pressed)]}
                      onPress={() => handleHomeCategoryPress(category)}
                    >
                      <View style={styles.homeCategoryArt}>
                        <View style={[styles.homeCategoryArtGlow, themeStyles.homeCategoryArtGlow]} />
                        <View style={[styles.homeCategoryIconWrap, themeStyles.homeCategoryIconWrap]}>
                          <Ionicons name={category.icon} size={18} color={palette.accent} />
                        </View>
                        <View style={[styles.homeCategoryArtStrip, themeStyles.homeCategoryArtStrip]} />
                        <View style={styles.homeCategoryArtDot} />
                      </View>
                      <Text style={[styles.homeCategoryTitle, themeStyles.homeCategoryTitle]}>{category.title}</Text>
                      <Text style={[styles.homeCategoryStatus, category.active ? styles.homeCategoryStatusActive : styles.homeCategoryStatusMuted, category.active ? themeStyles.homeCategoryStatusActive : themeStyles.homeCategoryStatusMuted]}>
                        {category.status}
                      </Text>
                    </Pressable>
                  ))}
                </View>
              </View>

              <Pressable style={({ pressed }) => [styles.homeReferralCard, themeStyles.homeReferralCard, getCardPressState(pressed)]} onPress={() => setScreen('profile')}>
                <View style={styles.homeActionCopy}>
                  <Text style={[styles.homeActionTitle, themeStyles.homeActionTitle]}>Refer &amp; Earn</Text>
                  <Text style={[styles.homeActionSubtitle, themeStyles.homeActionSubtitle]}>Invite friends and earn AI coins + premium rewards.</Text>
                </View>
                <View style={styles.homeReferralVisual}>
                  <View style={[styles.homeReferralVisualGlow, themeStyles.homeReferralVisualGlow]} />
                  <View style={styles.homeReferralCoin} />
                  <View style={[styles.homeReferralCoin, styles.homeReferralCoinSmall]} />
                  <View style={[styles.homeReferralMiniCard, themeStyles.homeReferralMiniCard]}>
                    <Ionicons name="paper-plane-outline" size={14} color={palette.accent} />
                  </View>
                  <Pressable style={({ pressed }) => [styles.homeActionButton, themeStyles.homeActionButton, getButtonPressState(pressed)]} onPress={() => setScreen('profile')}>
                    <Text style={styles.homeActionButtonText}>Invite Friends</Text>
                  </Pressable>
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
              />
            ) : (
              <>
                <View style={styles.mentorHeading}>
                  <Text style={[styles.mentorScreenTitle, themeStyles.mentorScreenTitle]}>Mentor</Text>
                  <Text style={[styles.mentorScreenSubtitle, themeStyles.mentorScreenSubtitle]}>Improve your performance with AI guidance</Text>
                </View>

                <View style={styles.mentorSection}>
                  <Text style={[styles.mentorSectionTitle, themeStyles.mentorSectionTitle]}>Suggested Practice</Text>

                  <Pressable style={({ pressed }) => [styles.mentorHeroCard, themeStyles.mentorHeroCard, getCardPressState(pressed)]} onPress={() => heroPracticePayload && startPractice(heroPracticePayload)}>
                    <View style={styles.mentorHeroTopline}>
                      <View style={[styles.mentorHeroBadge, themeStyles.mentorHeroBadge]}>
                        <Text style={[styles.mentorHeroBadgeText, themeStyles.mentorHeroBadgeText]}>{resolvedMentorHero.eyebrow || 'Recommended for you'}</Text>
                      </View>
                      <Text style={[styles.mentorWhyText, themeStyles.mentorWhyText]}>Why this?</Text>
                    </View>

                    <View style={styles.mentorHeroHeader}>
                      <View style={styles.mentorHeroTextWrap}>
                        <Text style={[styles.mentorHeroTitle, themeStyles.mentorHeroTitle]}>{resolvedMentorHero.title || 'AI Recommended'}</Text>
                        <Text style={[styles.mentorHeroCopy, themeStyles.mentorHeroCopy]}>{resolvedMentorHero.copy || 'Based on your recent performance'}</Text>
                      </View>
                      <View style={[styles.mentorHeroHeart, themeStyles.mentorHeroHeart]}>
                        <Ionicons name="heart-outline" size={20} color={palette.accent} />
                      </View>
                    </View>

                    <View style={[styles.mentorHeroFocus, themeStyles.mentorHeroFocus]}>
                      <Text style={[styles.mentorHeroSubject, themeStyles.mentorHeroSubject]}>{resolvedMentorHero.subject || 'Focused Practice'}</Text>
                      <Text style={[styles.mentorHeroTopic, themeStyles.mentorHeroTopic]}>{resolvedMentorHero.topic || 'Next best topic'}</Text>
                      <View style={styles.mentorHeroMetaRow}>
                        <View style={[styles.mentorHeroTag, themeStyles.mentorHeroTag]}>
                          <Text style={[styles.mentorHeroTagText, themeStyles.mentorHeroTagText]}>{resolvedMentorHero.tag || 'Weak Topic'}</Text>
                        </View>
                        <Text style={[styles.mentorHeroMeta, themeStyles.mentorHeroMeta]}>{resolvedMentorHero.meta || '10 Questions | 9 mins'}</Text>
                      </View>
                    </View>

                    <View style={[styles.mentorProgressTrack, themeStyles.mentorProgressTrack]}>
                      <View style={[styles.mentorProgressFill, themeStyles.mentorProgressFill, { width: `${Math.max(18, Math.min(100, resolvedMentorHero.progress || 62))}%` }]} />
                    </View>

                    <Pressable style={({ pressed }) => [styles.mentorPrimaryButton, themeStyles.mentorPrimaryButton, getButtonPressState(pressed)]} onPress={() => heroPracticePayload && startPractice(heroPracticePayload)}>
                      <View style={styles.mentorButtonInline}>
                        <Text style={[styles.mentorPrimaryButtonText, themeStyles.mentorPrimaryButtonText]}>Start Practice</Text>
                        <Ionicons name="arrow-forward" size={14} color={palette.inverse} />
                      </View>
                    </Pressable>
                  </Pressable>

                  <View style={styles.mentorMiniGrid}>
                    {resolvedMentorMiniCards.map((card) => (
                      <Pressable
                        key={card.title}
                        style={({ pressed }) => [styles.mentorMiniCard, themeStyles.mentorMiniCard, getMentorMiniToneStyle(card.tone), getCardPressState(pressed)]}
                        onPress={() => card.payload && startPractice(card.payload)}
                      >
                        <View style={[styles.mentorMiniIconWrap, getMentorMiniIconToneStyle(card.tone)]}>
                          <Ionicons name={card.title?.toLowerCase().includes('coverage') ? 'alert-circle-outline' : 'sparkles-outline'} size={18} color="#fff" />
                        </View>
                        <Text style={[styles.mentorMiniEyebrow, themeStyles.mentorMiniEyebrow]}>{card.eyebrow}</Text>
                        <Text style={[styles.mentorMiniTitle, themeStyles.mentorMiniTitle]}>{card.title}</Text>
                        <Text style={[styles.mentorMiniDesc, themeStyles.mentorMiniDesc]}>{card.description}</Text>
                        <Text style={[styles.mentorMiniMeta, themeStyles.mentorMiniMeta]}>{card.meta}</Text>
                        {card.note ? <Text style={[styles.mentorMiniMeta, themeStyles.mentorMiniMeta]}>{card.note}</Text> : null}
                        <Pressable disabled={!card.payload} style={({ pressed }) => [styles.mentorSecondaryButton, getMentorMiniButtonToneStyle(card.tone), !card.payload && { opacity: 0.45 }, getButtonPressState(pressed)]} onPress={() => card.payload && startPractice(card.payload)}>
                          <Text style={styles.mentorButtonToneText}>{card.cta}</Text>
                        </Pressable>
                      </Pressable>
                    ))}
                  </View>
                </View>

                <View style={styles.mentorSection}>
                  <Text style={[styles.mentorSectionTitle, themeStyles.mentorSectionTitle]}>Improve by Subject</Text>
                  <View style={styles.mentorSubjectGrid}>
                    {resolvedMentorSubjectCards.map((card) => (
                      <Pressable
                        key={card.subject_id || card.title}
                        style={({ pressed }) => [styles.mentorSubjectCard, themeStyles.mentorSubjectCard, getMentorSubjectToneStyle(card.tone), getCardPressState(pressed)]}
                        onPress={() => openPracticeDetail(card)}
                      >
                        <View style={styles.mentorSubjectHeader}>
                          <View style={[styles.mentorSubjectDot, getMentorSubjectDotToneStyle(card.tone)]}>
                            <Ionicons name={getSubjectIconName(card.title)} size={12} color="#fff" />
                          </View>
                          <Text style={[styles.mentorSubjectTitle, themeStyles.mentorSubjectTitle]}>{card.title}</Text>
                        </View>
                        <Text style={[styles.mentorSubjectWeakness, themeStyles.mentorSubjectWeakness]}>Weakness: {card.trendLabel || 'Recovering'}</Text>
                        <Text style={[styles.mentorSubjectImprovement, themeStyles.mentorSubjectImprovement]}>+{card.improvement} marks improve possible</Text>
                        <Pressable style={({ pressed }) => [styles.mentorSubjectButton, getMentorSubjectButtonToneStyle(card.tone), getButtonPressState(pressed)]} onPress={() => openPracticeDetail(card)}>
                          <View style={styles.mentorButtonInline}>
                            <Text style={styles.mentorButtonToneText}>Practice</Text>
                            <Ionicons name="arrow-forward" size={12} color="#fff" />
                          </View>
                        </Pressable>
                      </Pressable>
                    ))}
                  </View>
                </View>
              </>
            )}
          </>
        )}

        {screen === 'mock' && (
          <>
            <Text style={[styles.title, themeStyles.title]}>Mock Center</Text>
            {isMockSubscreen ? (
              <Text style={[styles.mockModeLabel, themeStyles.mockModeLabel]}>{mockViewLabel}</Text>
            ) : (
              <Text style={[styles.copy, themeStyles.copy]}>Pick the right test, track earlier attempts, and jump into the next mock.</Text>
            )}

            <View style={styles.searchRow}>
              {isMockSubscreen && (
                <Pressable style={({ pressed }) => [styles.backButton, themeStyles.backButton, getButtonPressState(pressed)]} onPress={() => setMockView('overview')}>
                  <Ionicons name="chevron-back-outline" size={18} color={palette.textStrong} />
                  <Text style={[styles.backButtonText, themeStyles.backButtonText]}>Back</Text>
                </Pressable>
              )}
              <View style={styles.searchWrap}>
                <TextInput
                  style={[styles.searchInput, themeStyles.searchInput]}
                  placeholder="Search Tests..."
                  placeholderTextColor={palette.muted}
                />
                <Ionicons name="search" size={18} color={palette.muted} style={styles.searchIcon} />
              </View>
            </View>

            {!isMockSubscreen && (
              <>
                <View style={styles.liveTestCard}>
                  <View style={styles.liveTestHead}>
                    <Text style={styles.liveTestTitle}>{resolvedFullMocks[0]?.title || 'Mock Library'}</Text>
                    <View style={styles.liveBadge}>
                      <Text style={styles.liveBadgeText}>{resolvedFullMocks[0]?.action_type === 'resume_mock' ? 'PAUSED' : resolvedFullMocks[0] ? 'READY' : 'BUILDING'}</Text>
                    </View>
                  </View>
                  <Text style={styles.liveTestMeta}>{resolvedFullMocks[0]?.meta || 'Active mocks from your admin library will appear here.'}</Text>
                  <Text style={styles.liveTestSmall}>{resolvedFullMocks[0]?.difficulty ? `${resolvedFullMocks[0].difficulty} difficulty` : 'Real exam data is now wired here.'}</Text>
                  <Text style={styles.liveTestSmall}>{resolvedFullMocks[0]?.action_type === 'resume_mock' ? 'Resume your saved mock attempt from where you paused.' : resolvedFullMocks[0]?.action_type === 'mock' ? 'Start a real mock attempt from the live library.' : 'Publish mocks from admin to activate this section.'}</Text>
                  {resolvedFullMocks[0]?.action_type === 'resume_mock' ? (
                    <View style={{ alignSelf: 'flex-start', marginTop: 8, paddingHorizontal: 12, paddingVertical: 6, borderRadius: 999, backgroundColor: 'rgba(255,255,255,0.18)', borderWidth: 1, borderColor: 'rgba(255,255,255,0.28)' }}>
                      <Text style={{ color: '#fff', fontSize: 11, fontWeight: '700', textTransform: 'uppercase', letterSpacing: 1 }}>Paused • Resume Test</Text>
                    </View>
                  ) : null}
                  {resolvedFullMocks[0]?.action_type === 'submitted_mock' ? (
                    <View style={{ marginTop: 12, gap: 8 }}>
                      <Pressable style={styles.registerButton} onPress={() => handleMockItemAction(resolvedFullMocks[0], 'reattempt')}>
                        <Text style={styles.registerButtonText}>Reattempt</Text>
                      </Pressable>
                      <View style={{ flexDirection: 'row', gap: 8 }}>
                        <Pressable style={({ pressed }) => [{ flex: 1, height: 40, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: 'rgba(255,255,255,0.12)', borderWidth: 1, borderColor: 'rgba(255,255,255,0.18)' }, getButtonPressState(pressed)]} onPress={() => handleMockItemAction(resolvedFullMocks[0], 'result')}>
                          <Text style={{ color: '#fff', fontSize: 12, fontWeight: '700' }}>Analyse Result</Text>
                        </Pressable>
                        <Pressable style={({ pressed }) => [{ flex: 1, height: 40, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: 'rgba(217,70,239,0.18)', borderWidth: 1, borderColor: 'rgba(217,70,239,0.28)' }, getButtonPressState(pressed)]} onPress={() => handleMockItemAction(resolvedFullMocks[0], 'explanation')}>
                          <Text style={{ color: '#f5d0fe', fontSize: 12, fontWeight: '700' }}>Explanation</Text>
                        </Pressable>
                      </View>
                    </View>
                  ) : (
                    <Pressable style={styles.registerButton} onPress={() => handleMockItemAction(resolvedFullMocks[0])}>
                      <Text style={styles.registerButtonText}>{resolvedFullMocks[0]?.cta_label || (resolvedFullMocks[0]?.action_type === 'resume_mock' ? 'Resume Test' : resolvedFullMocks[0]?.action_type === 'mock' ? 'Start Mock' : 'Open Library')}</Text>
                    </Pressable>
                  )}
                </View>

                <View style={styles.mockGrid}>
                  {[
                    ['clipboard-outline', '#fdba74', 'Full Mock', '100 Qs | 90 mins', 'full'],
                    ['book-outline', '#60a5fa', 'Subject', '30 Qs | 25 mins', 'subject'],
                    ['layers-outline', '#c084fc', 'Topic', '10 Qs | 8 mins', 'topic'],
                    ['time-outline', '#fbbf24', 'PYQ', 'Previous year Qs', 'pyq'],
                  ].map(([icon, color, title, subtitle, viewKey]) => (
                    <Pressable key={title} style={({ pressed }) => [styles.mockTypeCard, themeStyles.mockTypeCard, getCardPressState(pressed)]} onPress={() => setMockView(viewKey)}>
                      <Ionicons name={icon} size={20} color={color} style={{ marginBottom: 8 }} />
                      <Text style={[styles.mockTypeTitle, themeStyles.mockTypeTitle]}>{title}</Text>
                      <Text style={[styles.mockTypeSubtitle, themeStyles.mockTypeSubtitle]}>{subtitle}</Text>
                    </Pressable>
                  ))}
                </View>
              </>
            )}
              <MockCenterContent
                mockView={mockView}
                subjectFilter={subjectFilter}
                setSubjectFilter={setSubjectFilter}
                topicFilter={topicFilter}
                setTopicFilter={setTopicFilter}
                previousAttempts={resolvedPreviousAttempts}
                fullMocks={resolvedFullMocks}
                subjectGroups={resolvedSubjectGroups}
                topicGroups={resolvedTopicGroups}
                pyqMocks={resolvedPyqMocks}
                onStartTest={handleMockItemAction}
                onAiAnalysis={() => setToastMessage('Test attempt will be available soon')}
              />
          </>
        )}

        {screen === 'revision' && (
          <Card title="Revision Queue">
            <Text style={[styles.copy, themeStyles.copy]}>{revisionQueue.length} items are ready right now.</Text>
            {revisionQueue.map((item) => (
              <View key={item.id} style={[styles.queueItem, themeStyles.queueItem]}>
                <Text style={[styles.queueTitle, themeStyles.queueTitle]}>{item.subject} â€¢ {item.topic}</Text>
                <Text style={[styles.queueMeta, themeStyles.queueMeta]}>{item.source} â€¢ {item.estimated_time}</Text>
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
                <Metric label="Streak" value={`${overview.streak || 0}d`} />
                <Metric label="AI Coins" value={`${referral.coins || 0}`} />
                <Metric label="Rank Band" value={readiness.band || 'Building'} />
              </View>
            </Card>

            <Card title="Study Circles">
              {subjectSummaries.slice(0, 4).map((subject, index) => (
                <View key={subject.id} style={[styles.progressRow, themeStyles.progressRow]}>
                  <View style={{ flex: 1 }}>
                    <Text style={[styles.queueTitle, themeStyles.queueTitle]}>{subject.name} Circle</Text>
                    <Text style={[styles.queueMeta, themeStyles.queueMeta]}>{subject.attempts} attempts â€¢ {subject.mastery}</Text>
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
            onChangePassword={updateStudentPassword}
            onLogout={logoutStudent}
            onToast={setToastMessage}
          />
        )}
      </ScrollView>
      )}

      <View
        style={[
          styles.tabBar,
          themeStyles.tabBar,
          {
            left: compactTabBar ? 8 : 12,
            right: compactTabBar ? 8 : 12,
            bottom: Math.max(compactTabBar ? 8 : 12, insets.bottom ? insets.bottom + 4 : 12),
            paddingVertical: compactTabBar ? 8 : 10,
            paddingHorizontal: compactTabBar ? 4 : 6,
          },
        ]}
      >
        {tabs.map(([key, label, icon]) => {
          const active = screen === key;
          return (
            <Pressable
              key={key}
              style={[styles.tabButton, active && styles.tabButtonActive, compactTabBar && styles.tabButtonCompact]}
              onPress={() => {
                setScreen(key);
                if (key === 'mock') {
                  setMockView('overview');
                }
              }}
            >
              <Ionicons name={icon} size={18} color={active ? palette.inverse : palette.muted} />
              <Text
                numberOfLines={1}
                style={[
                  styles.tabLabel,
                  themeStyles.tabLabel,
                  active && styles.tabLabelActive,
                  active && themeStyles.tabLabelActive,
                  compactTabBar && styles.tabLabelCompact,
                ]}
              >
                {label}
              </Text>
            </Pressable>
          );
        })}
      </View>

      <Pressable
        style={({ pressed }) => [
          styles.viniFab,
          { bottom: Math.max(compactTabBar ? 86 : 92, insets.bottom ? insets.bottom + 82 : 92) },
          getButtonPressState(pressed),
        ]}
        onPress={() => setViniVisible(true)}
      >
        <Ionicons name="chatbubble-ellipses-outline" size={18} color="#ffffff" />
        <Text style={styles.viniFabText}>Ask Vini</Text>
      </Pressable>

      <Modal visible={!!practiceSession} animationType="slide">
        <SafeAreaView style={[styles.modalShell, themeStyles.modalShell]}>
          <View style={{ flex: 1, paddingHorizontal: 16, paddingTop: 16, paddingBottom: 0 }}>
            <View style={[styles.questionCard, themeStyles.questionCard, { paddingBottom: 16 }]}>
              <Text style={[styles.title, themeStyles.title, { marginBottom: 0 }]}>Practice Session</Text>
              {currentQuestion ? (
                <>
                  <Text style={[styles.queueMeta, themeStyles.queueMeta]}>
                    Question {(practiceSession?.session_questions || []).findIndex((item) => item.id === currentQuestion.id) + 1} of {(practiceSession?.session_questions || []).length}
                  </Text>
                  <Text style={[styles.queueMeta, themeStyles.queueMeta, { marginTop: 6 }]}>
                    {currentQuestion.question.subject?.name} • {currentQuestion.question.topic?.name}
                  </Text>
                </>
              ) : (
                <Text style={[styles.copy, themeStyles.copy, { marginTop: 8 }]}>All questions in this session are already processed.</Text>
              )}
            </View>

            {currentQuestion ? (
              <>
                <View style={{ flex: 1, marginTop: 12, borderRadius: 24, padding: 16, backgroundColor: palette.panel, borderWidth: 1, borderColor: palette.borderStrong }}>
                  <ScrollView style={{ flex: 1 }} contentContainerStyle={{ paddingBottom: 12 }} showsVerticalScrollIndicator={false}>
                    <Text style={[styles.questionText, themeStyles.questionText]}>{currentQuestion.question.question_text}</Text>
                    <View style={{ marginTop: 16, gap: 12 }}>
                      {(currentQuestion.question.options || []).map((option) => {
                        const selected = currentQuestion.selected_option_id === option.id;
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
                              backgroundColor: selected ? 'rgba(56,189,248,0.12)' : palette.panelSoft,
                              borderWidth: selected ? 1 : 0,
                              borderColor: selected ? 'rgba(56,189,248,0.48)' : 'transparent',
                            }, getCardPressState(pressed)]}
                            disabled={busy}
                            onPress={() => answerPractice(currentQuestion.id, { selected_option_id: option.id })}
                          >
                            <View style={{ width: 24, height: 24, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: selected ? 'rgba(56,189,248,0.16)' : palette.panelAlt }}>
                              <Text style={{ color: palette.textStrong, fontSize: 11, fontWeight: '800', includeFontPadding: false }}>{option.option_key}</Text>
                            </View>
                            <Text style={{ flex: 1, color: palette.textStrong, fontSize: 14, lineHeight: 18 }}>{option.option_text}</Text>
                          </Pressable>
                        );
                      })}
                    </View>
                  </ScrollView>
                </View>

                <View style={{ marginTop: 12, paddingTop: 12, paddingBottom: 0, borderTopWidth: 1, borderTopColor: palette.borderStrong, backgroundColor: palette.overlay }}>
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
                      style={({ pressed }) => [{ flex: 1, height: 46, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: palette.accent, opacity: ((practiceSession?.session_questions || []).findIndex((item) => item.id === currentQuestion.id) >= (practiceSession?.session_questions || []).length - 1) ? 0.45 : 1 }, getButtonPressState(pressed)]}
                      disabled={(practiceSession?.session_questions || []).findIndex((item) => item.id === currentQuestion.id) >= (practiceSession?.session_questions || []).length - 1}
                      onPress={() => {
                        const currentIndex = (practiceSession?.session_questions || []).findIndex((item) => item.id === currentQuestion.id);
                        setPracticeQuestionId(practiceSession?.session_questions?.[Math.min((practiceSession?.session_questions || []).length - 1, currentIndex + 1)]?.id || currentQuestion.id);
                      }}
                    >
                      <Text style={{ color: palette.inverse, fontSize: 14, fontWeight: '700' }}>Next Question</Text>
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
                          <Text style={{ color: state === 'unattempted' ? palette.textStrong : '#0f172a', fontSize: isCurrent ? 14 : 13, fontWeight: '800' }}>{questionIndex + 1}</Text>
                        </Pressable>
                      );
                    })}
                  </ScrollView>

                  <View style={{ flexDirection: 'row', gap: 8, marginTop: 14 }}>
                    <Pressable style={({ pressed }) => [styles.secondaryButton, themeStyles.secondaryButton, { flex: 1, marginTop: 0 }, getButtonPressState(pressed)]} onPress={() => setPracticeSession(null)}>
                      <Text style={[styles.secondaryButtonText, themeStyles.secondaryButtonText]}>Close</Text>
                    </Pressable>
                    <Pressable style={({ pressed }) => [styles.primaryButton, { flex: 1, marginTop: 0 }, getButtonPressState(pressed)]} onPress={finishPractice}>
                      <Text style={styles.primaryButtonText}>Finish Practice</Text>
                    </Pressable>
                  </View>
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
        themeStyles={themeStyles}
        onClose={() => setMockIntro(null)}
        onStart={() => {
          if (!mockIntro?.payload?.mock_id) return;
          startMock(mockIntro.payload.mock_id);
          setMockIntro(null);
        }}
      />

      <MockExamModalNative
        visible={!!mockAttempt}
        attempt={mockAttempt}
        busy={busy}
        submittedView={mockSubmittedView}
        palette={palette}
        themeStyles={themeStyles}
        onClose={() => {
          setMockSubmittedView('result');
          setMockAttempt(null);
        }}
        onAnswer={(answerId, payload) => answerMock(answerId, payload)}
        onSubmit={submitCurrentMock}
        onReattempt={() => {
          setMockSubmittedView('result');
          return (mockAttempt?.mock_test?.id || mockAttempt?.mock_test_id) && startMock(mockAttempt?.mock_test?.id || mockAttempt?.mock_test_id);
        }}
        onPause={() => {
          setMockSubmittedView('result');
          return mockAttempt?.id && pauseMockAttempt(mockAttempt.id);
        }}
        onRegisterViolation={() => mockAttempt?.id && registerMockViolation(mockAttempt.id)}
      />

      {!!toastMessage && (
        <View pointerEvents="none" style={styles.toastWrap}>
          <View style={[styles.toastCard, themeStyles.toastCard]}>
            <Text style={[styles.toastText, themeStyles.toastText]}>{toastMessage}</Text>
          </View>
        </View>
      )}

      <ViniChatModalNative
        visible={viniVisible}
        palette={palette}
        themeStyles={themeStyles}
        coachPrompt={bootstrap?.coach?.listen_prompt}
        messages={viniMessages}
        draft={viniDraft}
        onDraftChange={setViniDraft}
        onClose={() => setViniVisible(false)}
        onSend={sendViniMessage}
        sending={viniSending}
      />
    </SafeAreaView>
  );
}

function CommunityScreen({
  palette,
  themeStyles,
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
  composer,
  setComposer,
  composerBusy,
  thread,
  setThread,
  threadLoading,
  threadSort,
  setThreadSort,
  replyDraft,
  setReplyDraft,
  replyBusy,
  onRetry,
  onLoadMore,
  onOpenThread,
  onPickComposerImage,
  onPickReplyImage,
  onSubmitDoubt,
  onToggleUpvote,
  onToggleSolved,
  onSubmitReply,
}) {
  const filteredTags = useMemo(() => communityTagOptions.filter((tag) => tag.toLowerCase().includes((composer.tagSearch || '').trim().toLowerCase())), [composer.tagSearch]);

  useEffect(() => {
    if (thread?.doubt?.id) {
      onOpenThread(thread.doubt.id, threadSort);
    }
  }, [threadSort]);

  const renderFeedCard = ({ item }) => (
    <CommunityDoubtCard
      doubt={item}
      palette={palette}
      themeStyles={themeStyles}
      onOpen={() => onOpenThread(item.id, threadSort)}
      onUpvote={() => onToggleUpvote({ doubtId: item.id })}
    />
  );

  const renderReplyCard = ({ item }) => (
    <CommunityReplyCard
      reply={item}
      palette={palette}
      themeStyles={themeStyles}
      onUpvote={() => onToggleUpvote({ replyId: item.id })}
    />
  );

  return (
    <View style={styles.communityScreen}>
      <View style={styles.communityHeading}>
        <Text style={[styles.title, themeStyles.title]}>Community</Text>
        <Text style={[styles.copy, themeStyles.copy]}>Ask doubts, filter by subject, and keep track of solved discussions.</Text>
      </View>

      {thread ? (
        <View style={styles.communityBackRow}>
          <Pressable style={({ pressed }) => [styles.backButton, themeStyles.backButton, getButtonPressState(pressed)]} onPress={() => {
            setThread(null);
            setReplyDraft({ text: '', image: null, imagePreview: '' });
          }}>
            <Ionicons name="chevron-back-outline" size={18} color={palette.textStrong} />
            <Text style={[styles.backButtonText, themeStyles.backButtonText]}>Back</Text>
          </Pressable>
        </View>
      ) : null}

      {!thread && (
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.communityFilterRow}>
          {communityFilterOptions.map(([value, label]) => (
            <Pressable
              key={value}
              style={[
                styles.communityFilterChip,
                {
                  backgroundColor: filter === value ? palette.accentSoft : palette.panel,
                  borderColor: palette.borderStrong,
                },
              ]}
              onPress={() => setFilter(value)}
            >
              <Text style={[styles.communityFilterChipText, { color: filter === value ? palette.textStrong : palette.textSoft }]}>{label}</Text>
            </Pressable>
          ))}
        </ScrollView>
      )}

      {thread ? (
        <View style={styles.communityThreadContainer}>
          {threadLoading ? (
            <View style={styles.communityLoadingWrap}>
              <ActivityIndicator color={palette.accent} />
            </View>
          ) : (
            <>
              <FlatList
                data={thread.replies}
                keyExtractor={(item) => item.id}
                renderItem={renderReplyCard}
                contentContainerStyle={styles.communityThreadList}
                ListHeaderComponent={(
                  <View>
                    <CommunityDoubtCard
                      doubt={thread.doubt}
                      palette={palette}
                      themeStyles={themeStyles}
                      expanded
                      onOpen={null}
                      onUpvote={() => onToggleUpvote({ doubtId: thread.doubt.id })}
                      onToggleSolved={thread.doubt.canMarkSolved ? () => onToggleSolved(thread.doubt.id) : null}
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

              <View style={[styles.communityReplyBar, { backgroundColor: palette.panel, borderColor: palette.borderStrong, shadowColor: palette.textStrong }]}>
                <TextInput
                  style={[styles.communityReplyInput, { color: palette.textStrong, borderColor: palette.borderStrong, backgroundColor: palette.panelSoft }]}
                  placeholder="Write a reply"
                  placeholderTextColor={palette.muted}
                  value={replyDraft.text}
                  onChangeText={(text) => setReplyDraft((current) => ({ ...current, text }))}
                />
                <Pressable style={[styles.communityReplyIconButton, { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }]} onPress={onPickReplyImage}>
                  <Ionicons name="image-outline" size={20} color={palette.textStrong} />
                </Pressable>
                <Pressable style={[styles.communityReplySend, { backgroundColor: palette.accent, opacity: replyBusy || !replyDraft.text.trim() ? 0.45 : 1 }]} disabled={replyBusy || !replyDraft.text.trim()} onPress={onSubmitReply}>
                  <Ionicons name="send" size={16} color={palette.inverse} />
                </Pressable>
              </View>

              {replyDraft.imagePreview ? (
                <View style={[styles.communityReplyPreview, { backgroundColor: palette.panel, borderColor: palette.borderStrong }]}>
                  <Image source={{ uri: replyDraft.imagePreview }} style={styles.communityPreviewImage} />
                  <Pressable style={[styles.communityPreviewRemove, { backgroundColor: palette.overlay }]} onPress={() => setReplyDraft((current) => ({ ...current, image: null, imagePreview: '' }))}>
                    <Ionicons name="close" size={14} color={palette.textStrong} />
                  </Pressable>
                </View>
              ) : null}
            </>
          )}
        </View>
      ) : (
        <>
          {loading ? (
            <FlatList
              data={communitySkeletonItems}
              keyExtractor={(item) => item.id}
              renderItem={() => <View style={[styles.communitySkeletonCard, { backgroundColor: palette.panel, borderColor: palette.borderStrong }]} />}
              contentContainerStyle={styles.communityFeedList}
            />
          ) : error ? (
            <View style={styles.communityEmptyState}>
              <Text style={[styles.communityEmptyTitle, { color: palette.textStrong }]}>Could not load doubts</Text>
              <Text style={[styles.communityEmptyCopy, { color: palette.textSoft }]}>{error}</Text>
              <Pressable style={[styles.communityRetryButton, { backgroundColor: palette.accent }]} onPress={onRetry}>
                <Text style={styles.communityRetryButtonText}>Retry</Text>
              </Pressable>
            </View>
          ) : !items.length ? (
            <View style={styles.communityEmptyState}>
              <Ionicons name="people-outline" size={48} color={palette.muted} />
              <Text style={[styles.communityEmptyTitle, { color: palette.textStrong }]}>No doubts yet</Text>
              <Text style={[styles.communityEmptyCopy, { color: palette.textSoft }]}>Start the first thread from the plus button below.</Text>
            </View>
          ) : (
            <FlatList
              data={items}
              keyExtractor={(item) => item.id}
              renderItem={renderFeedCard}
              contentContainerStyle={styles.communityFeedList}
              onEndReached={onLoadMore}
              onEndReachedThreshold={0.35}
              ListFooterComponent={loadingMore ? <Text style={[styles.communityLoadingMoreText, { color: palette.muted }]}>Loading more...</Text> : <View style={styles.communityListSpacer} />}
            />
          )}

          <Pressable style={[styles.communityFab, { backgroundColor: palette.accent }]} onPress={() => setComposerVisible(true)}>
            <Ionicons name="add" size={28} color={palette.inverse} />
          </Pressable>
        </>
      )}

      <Modal visible={composerVisible} transparent animationType="slide" onRequestClose={() => setComposerVisible(false)}>
        <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={styles.communityComposerOverlay}>
          <Pressable style={styles.communityComposerBackdrop} onPress={() => setComposerVisible(false)} />
          <View style={[styles.communityComposerSheet, { backgroundColor: palette.panel, borderColor: palette.borderStrong }]}>
            <View style={[styles.communityComposerHeader, { borderBottomColor: palette.border }]}>
              <View style={styles.communityHeaderPlaceholder} />
              <Text style={[styles.communityComposerTitle, { color: palette.textStrong }]}>Ask a Doubt</Text>
              <Pressable style={[styles.communityIconButton, { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }]} onPress={() => setComposerVisible(false)}>
                <Ionicons name="close" size={20} color={palette.textStrong} />
              </Pressable>
            </View>

            <ScrollView contentContainerStyle={styles.communityComposerContent} keyboardShouldPersistTaps="handled">
              <Pressable style={[styles.communityUploadBox, { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }]} onPress={onPickComposerImage}>
                {!composer.imagePreview ? (
                  <View style={styles.communityUploadPlaceholder}>
                    <Ionicons name="image-outline" size={22} color={palette.textSoft} />
                    <Text style={[styles.communityUploadPlaceholderText, { color: palette.textSoft }]}>Add image</Text>
                  </View>
                ) : (
                  <View style={styles.communityUploadPreview}>
                    <Image source={{ uri: composer.imagePreview }} style={styles.communityPreviewImage} />
                    <Pressable style={[styles.communityPreviewRemove, { backgroundColor: palette.overlay }]} onPress={() => setComposer((current) => ({ ...current, image: null, imagePreview: '' }))}>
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
                <Text style={styles.communitySubmitButtonText}>{composerBusy ? 'Posting...' : 'Post Doubt'}</Text>
              </Pressable>
            </ScrollView>
          </View>
        </KeyboardAvoidingView>
      </Modal>
    </View>
  );
}

function ViniChatModalNative({ visible, palette, themeStyles, coachPrompt, messages, draft, onDraftChange, onClose, onSend, sending }) {
  return (
    <Modal visible={visible} animationType="slide" transparent onRequestClose={onClose}>
      <SafeAreaView style={[styles.viniOverlay, { backgroundColor: 'rgba(2,6,23,0.72)' }]}>
        <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={styles.viniSheetWrap}>
          <View style={[styles.viniSheet, { backgroundColor: palette.panel, borderColor: palette.borderStrong }]}>
            <View style={[styles.viniHeader, { borderBottomColor: palette.borderStrong }]}>
              <View style={{ flex: 1 }}>
                <Text style={[styles.viniEyebrow, { color: palette.accent }]}>Vini AI</Text>
                <Text style={[styles.viniTitle, { color: palette.textStrong }]}>Exam Mentor</Text>
              </View>
              <Pressable style={[styles.iconButton, themeStyles.iconButton]} onPress={onClose}>
                <Ionicons name="close-outline" size={20} color={palette.textStrong} />
              </Pressable>
            </View>

            <ScrollView style={styles.viniMessages} contentContainerStyle={styles.viniMessagesContent} showsVerticalScrollIndicator={false}>
              {!messages.length ? (
                <View style={[styles.viniIntroCard, { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }]}>
                  <Text style={[styles.viniIntroText, { color: palette.textStrong }]}>Poocho jo bhi exam, topic, mock mistake, formula, ya current affairs se related ho.</Text>
                  {!!coachPrompt && <Text style={[styles.viniIntroSubtext, { color: palette.textSoft }]}>{coachPrompt}</Text>}
                </View>
              ) : null}

              {messages.map((item) => (
                <View key={item.id} style={[styles.viniBubbleRow, item.role === 'user' ? styles.viniBubbleRowUser : styles.viniBubbleRowAssistant]}>
                  <View style={[
                    styles.viniBubble,
                    item.role === 'user'
                      ? styles.viniBubbleUser
                      : [styles.viniBubbleAssistant, { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }],
                  ]}>
                    <Text style={[styles.viniBubbleText, { color: item.role === 'user' ? '#ffffff' : palette.textStrong }]}>{item.text}</Text>
                    {item.role === 'assistant' && item.source ? (
                      <View style={[styles.viniSourceBadge, { borderColor: palette.borderStrong, backgroundColor: palette.panel }]}>
                        <Text style={[styles.viniSourceBadgeText, { color: palette.textSoft }]}>{labelize(item.source)}</Text>
                      </View>
                    ) : null}
                  </View>
                </View>
              ))}

              {sending ? (
                <View style={styles.viniBubbleRow}>
                  <View style={[styles.viniBubble, styles.viniBubbleAssistant, { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }]}>
                    <Text style={[styles.viniBubbleText, { color: palette.textStrong }]}>Vini is thinking...</Text>
                  </View>
                </View>
              ) : null}
            </ScrollView>

            <View style={[styles.viniComposer, { borderTopColor: palette.borderStrong }]}>
              <TextInput
                style={[styles.viniInput, { color: palette.textStrong, backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }]}
                placeholder="Ask Vini about a topic, current affairs, ya mock mistake..."
                placeholderTextColor={palette.muted}
                multiline
                value={draft}
                onChangeText={onDraftChange}
              />
              <Pressable
                style={({ pressed }) => [styles.viniSendButton, { opacity: sending || !draft.trim() ? 0.55 : 1 }, getButtonPressState(pressed)]}
                disabled={sending || !draft.trim()}
                onPress={onSend}
              >
                <Ionicons name="send-outline" size={18} color="#ffffff" />
              </Pressable>
            </View>
          </View>
        </KeyboardAvoidingView>
      </SafeAreaView>
    </Modal>
  );
}

function ProfileScreen({ bootstrap, busy, onSaveProfile, onChangePassword, onLogout, onToast }) {
  const { palette, themeStyles } = useThemeMode();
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
  const [avatarPreview, setAvatarPreview] = useState(bootstrap.user.avatar_url || '');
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

  const isPremium = bootstrap.user.plan_type === 'premium';
  const examOptions = getMobileProfileExamOptions(bootstrap);
  const districtOptions = useMemo(() => profileStateDistricts[profileForm.state] || [], [profileForm.state]);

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

  const toggleAccordion = (value) => {
    setOpenAccordion((current) => current === value ? null : value);
  };

  const pickProfileImage = async () => {
    const permission = await ImagePicker.requestMediaLibraryPermissionsAsync();
    if (!permission.granted) {
      onToast('Media permission is required to change avatar.');
      return;
    }

    const result = await ImagePicker.launchImageLibraryAsync({
      mediaTypes: ImagePicker.MediaTypeOptions.Images,
      quality: 0.8,
      allowsEditing: true,
      aspect: [1, 1],
    });

    if (result.canceled || !result.assets?.[0]) return;

    const asset = result.assets[0];
    setAvatarAsset(asset);
    setAvatarPreview(asset.uri);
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
      const extension = (avatarAsset.fileName || 'avatar.jpg').split('.').pop() || 'jpg';
      body.append('avatar', {
        uri: avatarAsset.uri,
        name: avatarAsset.fileName || `profile-avatar.${extension}`,
        type: avatarAsset.mimeType || `image/${extension}`,
      });
    }

    try {
      await onSaveProfile(body);
      setSubScreen('main');
      onToast('Profile updated successfully.');
    } catch (error) {
      // handled upstream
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
      setPasswordErrors((current) => ({
        ...current,
        old_password: error.message || 'Unable to update password.',
      }));
    }
  };

  if (subScreen === 'edit') {
    return (
      <View style={styles.profileScreen}>
        <View style={styles.profileSubHeader}>
          <Pressable style={({ pressed }) => [styles.backButton, themeStyles.backButton, getButtonPressState(pressed)]} onPress={() => setSubScreen('main')}>
            <Ionicons name="chevron-back-outline" size={18} color={palette.textStrong} />
            <Text style={[styles.backButtonText, themeStyles.backButtonText]}>Back</Text>
          </Pressable>
          <Text style={[styles.profileSubTitle, { color: palette.textStrong }]}>Edit Profile</Text>
        </View>

        <View style={[styles.profileCard, { backgroundColor: palette.panel, borderColor: palette.borderStrong, shadowColor: palette.textStrong }]}>
          <View style={styles.profileEditHero}>
            <ProfileAvatarNative avatarUrl={avatarPreview} name={profileForm.name} onPress={pickProfileImage} palette={palette} />
            <View style={{ flex: 1 }}>
              <Text style={[styles.profileHeaderName, { color: palette.textStrong }]}>{profileForm.name}</Text>
              <Text style={[styles.profileSecondaryText, { color: palette.textSoft }]}>Upload or change your profile image</Text>
            </View>
          </View>

          <View style={styles.profileFormStack}>
            <ProfileField label="Name" value={profileForm.name} onChangeText={(name) => setProfileForm((current) => ({ ...current, name }))} palette={palette} />
            <ProfileField label="WhatsApp Number" value={profileForm.phone} onChangeText={(phone) => setProfileForm((current) => ({ ...current, phone }))} keyboardType="number-pad" palette={palette} />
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
          </View>
        </View>

        <Pressable style={({ pressed }) => [styles.profilePrimaryButton, { backgroundColor: palette.accent }, getButtonPressState(pressed)]} disabled={busy} onPress={submitProfile}>
          <Text style={styles.profilePrimaryButtonText}>{busy ? 'Saving...' : 'Save Changes'}</Text>
        </Pressable>
      </View>
    );
  }

  if (subScreen === 'password') {
    return (
      <View style={styles.profileScreen}>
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
    <View style={styles.profileScreen}>
      <View style={[styles.profileCard, { backgroundColor: palette.panel, borderColor: palette.borderStrong, shadowColor: palette.textStrong }]}>
        <View style={styles.profileHeaderRow}>
          <ProfileAvatarNative avatarUrl={avatarPreview} name={bootstrap.user.name} onPress={pickProfileImage} palette={palette} />
          <View style={{ flex: 1 }}>
            <View style={styles.profileHeaderTop}>
              <View style={{ flex: 1 }}>
                <Text style={[styles.profileHeaderName, { color: palette.textStrong }]} numberOfLines={1}>{bootstrap.user.name}</Text>
                <Text style={[styles.profileSecondaryText, { color: palette.textSoft }]}>{bootstrap.user.selected_exam || 'Competitive Exam'} Aspirant</Text>
              </View>
              {isPremium ? (
                <View style={[styles.profilePremiumBadge, { backgroundColor: palette.accentSoft }]}>
                  <Text style={[styles.profilePremiumBadgeText, { color: palette.textStrong }]}>Premium User</Text>
                </View>
              ) : (
                <Pressable style={({ pressed }) => [styles.profileUpgradeButton, { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }, getButtonPressState(pressed)]} onPress={() => onToast('Upgrade plans are available in premium packs.')}>
                  <Text style={[styles.profileUpgradeText, { color: palette.textStrong }]}>Upgrade</Text>
                </Pressable>
              )}
            </View>

            {isPremium ? (
              <View style={styles.profileCoinsRow}>
                <Ionicons name="wallet-outline" size={14} color={palette.textSoft} />
                <Text style={[styles.profileCoinsText, { color: palette.textSoft }]}>{bootstrap.referral.coins} Coins | Daily Usage: -5/day</Text>
              </View>
            ) : null}
          </View>
        </View>
      </View>

      <ProfileAccordionNative title="My Stats" open={openAccordion === 'stats'} onToggle={() => toggleAccordion('stats')} palette={palette}>
        <View style={styles.profileStatsList}>
          {[
            ['flame-outline', `${bootstrap.overview.streak} Day Streak`],
            ['book-outline', `${bootstrap.overview.attempted} Questions Solved`],
            ['checkbox-outline', `Accuracy: ${bootstrap.overview.accuracy}%`],
          ].map(([icon, label]) => (
            <View key={label} style={styles.profileStatRow}>
              <Ionicons name={icon} size={16} color={palette.accent} />
              <Text style={[styles.profileRowLabel, { color: palette.textStrong }]}>{label}</Text>
            </View>
          ))}
          <View style={[styles.profileProgressTrack, { backgroundColor: palette.panelSoft }]}>
            <View style={[styles.profileProgressFill, { width: `${Math.min(100, bootstrap.overview.accuracy)}%`, backgroundColor: palette.accent }]} />
          </View>
        </View>
      </ProfileAccordionNative>

      <ProfileSectionNative title="Account" palette={palette}>
        <ProfileListRowNative icon="create-outline" label="Edit Profile" palette={palette} onPress={() => setSubScreen('edit')} />
        <ProfileListRowNative icon="key-outline" label="Change Password" palette={palette} onPress={() => setSubScreen('password')} border />
      </ProfileSectionNative>

      <ProfileAccordionNative title="Learning Experience" open={openAccordion === 'learning'} onToggle={() => toggleAccordion('learning')} palette={palette}>
        <View style={styles.profileLearningRow}>
          <View style={styles.profileLearningLabelWrap}>
            <Ionicons name={muteVoiceAssistant ? 'volume-mute-outline' : 'volume-high-outline'} size={18} color={palette.textStrong} />
            <Text style={[styles.profileRowLabel, { color: palette.textStrong }]}>Voice Assistant</Text>
          </View>
          <Pressable style={({ pressed }) => [styles.profileToggle, { backgroundColor: muteVoiceAssistant ? palette.accent : palette.panelSoft }, getButtonPressState(pressed)]} onPress={() => setMuteVoiceAssistant((current) => !current)}>
            <View style={[styles.profileToggleKnob, { alignSelf: muteVoiceAssistant ? 'flex-end' : 'flex-start' }]} />
          </Pressable>
        </View>
        <View style={styles.profileLearningRow}>
          <Text style={[styles.profileRowLabel, { color: palette.textStrong }]}>Playback Speed</Text>
          <View style={styles.profileSpeedGroup}>
            {['0.75x', '1x', '1.5x'].map((speed) => (
              <Pressable
                key={speed}
                style={({ pressed }) => [
                  styles.profileSpeedChip,
                  {
                    backgroundColor: playbackSpeed === speed ? palette.accentSoft : palette.panelSoft,
                    borderColor: palette.borderStrong,
                  },
                  getButtonPressState(pressed),
                ]}
                onPress={() => setPlaybackSpeed(speed)}
              >
                <Text style={[styles.profileSpeedChipText, { color: palette.textStrong }]}>{speed}</Text>
              </Pressable>
            ))}
          </View>
        </View>
      </ProfileAccordionNative>

      <ProfileSectionNative title="Security" palette={palette}>
        <ProfileListRowNative icon="log-out-outline" label="Logout" palette={palette} onPress={onLogout} />
      </ProfileSectionNative>

      <ProfileSectionNative title="Support" palette={palette}>
        <ProfileListRowNative icon="chatbubble-ellipses-outline" label="Contact Support" palette={palette} onPress={() => onToast('Support contact will be available soon.')} />
        <ProfileListRowNative icon="alert-circle-outline" label="Report Issue" palette={palette} onPress={() => onToast('Issue reporting will be available soon.')} border />
        <ProfileListRowNative icon="help-circle-outline" label="FAQ" palette={palette} onPress={() => onToast('FAQ screen will be available soon.')} border />
      </ProfileSectionNative>

      <ProfileSectionNative title="About" palette={palette}>
        <ProfileListRowNative icon="information-circle-outline" label={`Version: ${profileVersion}`} palette={palette} onPress={() => onToast(`App version ${profileVersion}`)} />
        <ProfileListRowNative icon="document-text-outline" label="Terms & Conditions" palette={palette} onPress={() => onToast('Terms & Conditions page will be available soon.')} border />
      </ProfileSectionNative>
    </View>
  );
}

function ProfileSectionNative({ title, palette, children }) {
  return (
    <View style={[styles.profileCard, { backgroundColor: palette.panel, borderColor: palette.borderStrong, shadowColor: palette.textStrong }]}>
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

function ProfileListRowNative({ icon, label, onPress, palette, border = false }) {
  return (
    <Pressable
      style={({ pressed }) => [
        styles.profileListRow,
        border && { borderTopWidth: 1, borderTopColor: palette.border },
        getButtonPressState(pressed),
      ]}
      onPress={onPress}
    >
      <View style={styles.profileListRowLeft}>
        <Ionicons name={icon} size={18} color={palette.textSoft} />
        <Text style={[styles.profileRowLabel, { color: palette.textStrong }]}>{label}</Text>
      </View>
      <Ionicons name="chevron-forward-outline" size={18} color={palette.textSoft} />
    </Pressable>
  );
}

function ProfileAvatarNative({ avatarUrl, name, onPress, palette }) {
  const hasAvatar = Boolean(avatarUrl);

  return (
    <Pressable style={({ pressed }) => [styles.profileAvatarWrap, getButtonPressState(pressed)]} onPress={onPress}>
      {hasAvatar ? (
        <Image source={{ uri: avatarUrl }} style={styles.profileAvatarImage} />
      ) : (
        <View style={[styles.profileAvatarImage, { backgroundColor: palette.accentSoft }]}>
          <Text style={[styles.profileAvatarText, { color: palette.textStrong }]}>{getInitials(name)}</Text>
        </View>
      )}
      <View style={[styles.profileAvatarOverlay, { backgroundColor: palette.panel, borderColor: palette.borderStrong }]}>
        <Ionicons name={hasAvatar ? 'create-outline' : 'add'} size={12} color={palette.textStrong} />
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

function CommunityDoubtCard({ doubt, palette, onOpen, onUpvote, onToggleSolved, expanded = false }) {
  const metaTags = Array.from(new Set([
    ...(doubt.isAdminPost ? ['Admin'] : []),
    ...(doubt.postType === 'announcement' ? ['Announcement'] : []),
    ...(doubt.pinSlot === 'admin' ? ['Pinned Update'] : []),
    ...(doubt.pinSlot === 'doubt' ? ['Pinned Doubt'] : []),
    ...(doubt.tags || []),
  ]));

  return (
    <View style={[styles.communityCard, { backgroundColor: palette.panel, borderColor: palette.borderStrong, shadowColor: palette.textStrong }]}>
      <View style={styles.communityCardHeader}>
        <View style={styles.communityCardUserRow}>
          <View style={[styles.communityAvatar, { backgroundColor: palette.accentSoft, borderColor: palette.borderStrong }]}>
            <Text style={[styles.communityAvatarText, { color: palette.textStrong }]}>{getInitials(doubt.user?.name)}</Text>
          </View>
          <View style={styles.communityCardIdentity}>
            <Text style={[styles.communityUserName, { color: palette.textStrong }]}>{doubt.user?.name}</Text>
            <Text style={[styles.communityTimeText, { color: palette.muted }]}>{formatRelativeTime(doubt.createdAt)}</Text>
          </View>
        </View>
        <Ionicons name="ellipsis-horizontal" size={20} color={palette.muted} />
      </View>

      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.communityTagRow}>
        {metaTags.map((tag, index) => (
          <View key={`${tag}-${index}`} style={[styles.communityListTag, { backgroundColor: palette.panelSoft, borderColor: palette.borderStrong }]}>
            <Text style={[styles.communityListTagText, { color: palette.textSoft }]}>{tag}</Text>
          </View>
        ))}
      </ScrollView>

      <Text style={[styles.communityCardTitle, { color: palette.textStrong }]} numberOfLines={expanded ? 0 : 2}>{doubt.title}</Text>
      <Text style={[styles.communityCardDescription, { color: palette.textSoft }]} numberOfLines={expanded ? 0 : 3}>{doubt.description}</Text>

      {!!doubt.imageUrl && (
        <CommunityMedia uri={doubt.imageUrl} />
      )}

      <View style={styles.communityCardFooter}>
        <Pressable style={styles.communityFooterAction} onPress={(event) => {
          event.stopPropagation?.();
          onUpvote();
        }}>
          <Ionicons name="trending-up-outline" size={20} color={doubt.hasUpvoted ? palette.textStrong : palette.textSoft} />
          <Text style={[styles.communityFooterText, { color: doubt.hasUpvoted ? palette.textStrong : palette.textSoft }]}>{doubt.upvotesCount}</Text>
        </Pressable>
        <Pressable style={styles.communityFooterAction} onPress={onOpen} disabled={!onOpen}>
          <Ionicons name="chatbubble-outline" size={20} color={palette.textSoft} />
          <Text style={[styles.communityFooterText, { color: palette.textSoft }]}>{doubt.repliesCount}</Text>
        </Pressable>
        {doubt.isSolved ? (
          <View style={[styles.communitySolvedBadge, { backgroundColor: palette.accentSoft, borderColor: palette.borderStrong }]}>
            <Ionicons name="checkmark-circle-outline" size={16} color={palette.textStrong} />
            <Text style={[styles.communitySolvedText, { color: palette.textStrong }]}>Solved</Text>
          </View>
        ) : onToggleSolved ? (
          <Pressable style={[styles.communitySolveButton, { backgroundColor: palette.accentSoft }]} onPress={(event) => {
            event.stopPropagation?.();
            onToggleSolved();
          }}>
            <Text style={[styles.communitySolveButtonText, { color: palette.textStrong }]}>Mark as solved</Text>
          </Pressable>
        ) : (
          <View style={styles.communityFooterSpacer} />
        )}
      </View>
    </View>
  );
}

function CommunityReplyCard({ reply, palette, onUpvote }) {
  return (
    <View style={[styles.communityReplyCard, { backgroundColor: palette.panel, borderColor: palette.borderStrong, shadowColor: palette.textStrong }]}>
      <View style={styles.communityReplyHeader}>
        <View style={[styles.communityReplyAvatar, { backgroundColor: palette.accentSoft, borderColor: palette.borderStrong }]}>
          <Text style={[styles.communityReplyAvatarText, { color: palette.textStrong }]}>{getInitials(reply.user?.name)}</Text>
        </View>
        <View style={styles.communityReplyMeta}>
          <Text style={[styles.communityUserName, { color: palette.textStrong }]}>{reply.user?.name}</Text>
          <Text style={[styles.communityTimeText, { color: palette.muted }]}>{formatRelativeTime(reply.createdAt)}</Text>
        </View>
      </View>
      <Text style={[styles.communityReplyText, { color: palette.textSoft }]}>{reply.text}</Text>
      {!!reply.imageUrl && <CommunityMedia uri={reply.imageUrl} />}
      <Pressable style={[styles.communityFooterAction, styles.communityReplyVote]} onPress={onUpvote}>
        <Ionicons name="trending-up-outline" size={20} color={reply.hasUpvoted ? palette.textStrong : palette.textSoft} />
        <Text style={[styles.communityFooterText, { color: reply.hasUpvoted ? palette.textStrong : palette.textSoft }]}>{reply.upvotesCount}</Text>
      </Pressable>
    </View>
  );
}

function CommunityMedia({ uri }) {
  if (/\.svg(\?|$)/i.test(uri)) {
    return (
      <View style={[styles.communityCardImage, styles.communitySvgFallback]}>
        <Ionicons name="image-outline" size={22} color="#94a3b8" />
        <Text style={styles.communitySvgFallbackText}>Diagram preview available on web</Text>
      </View>
    );
  }

  return <Image source={{ uri }} style={styles.communityCardImage} />;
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

function MentorSubjectScreen({ detail, busy, onBack, onStart }) {
  const { palette, themeStyles } = useThemeMode();
  const readiness = Math.max(0, Math.min(detail.readiness || 0, 100));
  const primaryRotation = `${22 + ((Math.min(readiness, 50) / 50) * 180)}deg`;
  const secondaryRotation = `${202 + ((Math.max(readiness - 50, 0) / 50) * 180)}deg`;

  return (
    <View style={styles.mentorDetailScreen}>
      <Pressable style={({ pressed }) => [styles.mentorDetailBack, themeStyles.mentorDetailBack, getButtonPressState(pressed)]} onPress={onBack}>
        <Ionicons name="arrow-back-outline" size={16} color={palette.textStrong} />
        <Text style={[styles.mentorDetailBackText, themeStyles.mentorDetailBackText]}>Back</Text>
      </Pressable>

      <View style={styles.mentorDetailHeading}>
        <Text style={[styles.mentorDetailTitle, themeStyles.mentorDetailTitle]}>{detail.title}</Text>
        <Text style={[styles.mentorDetailSubtitle, themeStyles.mentorDetailSubtitle]}>Improve this subject with AI guidance</Text>
      </View>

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
              <Text style={[styles.mentorInsightText, themeStyles.mentorInsightText]}>Based on recent performance</Text>
              <Text style={[styles.mentorInsightMeta, themeStyles.mentorInsightMeta]}>{detail.readinessMeta}</Text>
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
                  <Ionicons name="trending-up-outline" size={11} color={palette.accent} />
                </View>
              </View>
              <View style={styles.mentorLineGraph}>
                <View style={[styles.mentorLineGraphWaveA, themeStyles.mentorLineGraphWave]} />
                <View style={[styles.mentorLineGraphWaveB, themeStyles.mentorLineGraphWave]} />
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

      <View style={[styles.mentorDetailHero, themeStyles.mentorDetailHero]}>
        <View style={[styles.mentorDetailHeroIcon, themeStyles.mentorDetailHeroIcon]}>
          <Ionicons name="sparkles-outline" size={24} color={palette.accent} />
        </View>
        <Text style={[styles.mentorDetailHeroTitle, themeStyles.mentorDetailHeroTitle]}>Recommended Practice</Text>
        <Text style={[styles.mentorDetailHeroSubtitle, themeStyles.mentorDetailHeroSubtitle]}>Weak topic focus</Text>
        <Text style={[styles.mentorDetailHeroMeta, themeStyles.mentorDetailHeroMeta]}>{detail.heroMeta}</Text>
        <Pressable
          disabled={busy}
          style={({ pressed }) => [styles.mentorDetailHeroButton, themeStyles.mentorDetailHeroButton, getButtonPressState(pressed)]}
          onPress={() => detail.hero_payload && onStart(detail.hero_payload)}
        >
          <Text style={[styles.mentorDetailHeroButtonText, themeStyles.mentorDetailHeroButtonText]}>Start Practice</Text>
        </Pressable>
      </View>

      <View style={[styles.mentorDetailActionCard, themeStyles.mentorDetailActionCard, styles.mentorDetailActionCardCoverage]}>
        <View style={styles.mentorDetailActionHeader}>
          <View>
            <Text style={[styles.mentorDetailActionTitle, themeStyles.mentorDetailActionTitle]}>New Coverage</Text>
            <Text style={[styles.mentorDetailActionDesc, themeStyles.mentorDetailActionDesc]}>{detail.discovery_label || 'New or lightly covered topics'}</Text>
          </View>
          <View style={[styles.mentorDetailActionIcon, themeStyles.mentorDetailActionIcon]}>
            <Ionicons name="sparkles-outline" size={18} color={palette.accent} />
          </View>
        </View>
        <View style={styles.mentorDetailActionMeta}>
          <Text style={[styles.mentorDetailActionMetaText, themeStyles.mentorDetailActionMetaText]}>Suggested by AI</Text>
          <Text style={[styles.mentorDetailActionMetaText, themeStyles.mentorDetailActionMetaText]}>{detail.discovery_meta || 'Start new or lightly covered topics'}</Text>
        </View>
        <Text style={[styles.mentorDetailActionNote, themeStyles.mentorDetailActionNote]}>{detail.discoverySystem || 'Start with the topics you have not covered enough yet.'}</Text>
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
            <Text style={[styles.mentorDetailActionTitle, themeStyles.mentorDetailActionTitle]}>Coverage Gap</Text>
            <Text style={[styles.mentorDetailActionDesc, themeStyles.mentorDetailActionDesc]}>{detail.coverage_label || 'Mixed forgotten topics'}</Text>
          </View>
          <View style={[styles.mentorDetailActionIcon, themeStyles.mentorDetailActionIcon]}>
            <Ionicons name="alert-circle-outline" size={18} color={palette.accent} />
          </View>
        </View>
        <View style={styles.mentorDetailActionMeta}>
          <Text style={[styles.mentorDetailActionMetaText, themeStyles.mentorDetailActionMetaText]}>Suggested by AI</Text>
          <Text style={[styles.mentorDetailActionMetaText, themeStyles.mentorDetailActionMetaText]}>{detail.coverage_meta || 'Why this?'}</Text>
        </View>
        <Text style={[styles.mentorDetailActionNote, themeStyles.mentorDetailActionNote]}>{detail.coverageSystem}</Text>
        <Pressable
          disabled={busy || !detail.coverage_payload}
          style={({ pressed }) => [styles.mentorDetailActionButton, styles.mentorDetailActionButtonCoverage, themeStyles.mentorDetailActionButtonCoverage, (!detail.coverage_payload || busy) && { opacity: 0.45 }, getButtonPressState(pressed)]}
          onPress={() => detail.coverage_payload && onStart(detail.coverage_payload)}
        >
          <Text style={styles.mentorDetailActionButtonText}>Review Now</Text>
        </Pressable>
      </View>

      <View style={[styles.mentorDetailActionCard, themeStyles.mentorDetailActionCard, styles.mentorDetailActionCardImprovement]}>
        <View style={styles.mentorDetailActionHeader}>
          <View>
            <Text style={[styles.mentorDetailActionTitle, themeStyles.mentorDetailActionTitle]}>Full Improvement</Text>
            <Text style={[styles.mentorDetailActionDesc, themeStyles.mentorDetailActionDesc]}>{detail.fullMeta}</Text>
          </View>
          <View style={[styles.mentorDetailActionIcon, themeStyles.mentorDetailActionIcon]}>
            <Ionicons name="trending-up-outline" size={18} color={palette.accent} />
          </View>
        </View>
        <View style={styles.mentorDetailActionMeta}>
          <Text style={[styles.mentorDetailActionMetaText, themeStyles.mentorDetailActionMetaText]}>Suggested by AI</Text>
          <Text style={[styles.mentorDetailActionMetaText, themeStyles.mentorDetailActionMetaText]}>Why this?</Text>
        </View>
        <Text style={[styles.mentorDetailActionNote, themeStyles.mentorDetailActionNote]}>Mix of weak and forgotten topics</Text>
        <Pressable
          disabled={busy}
          style={({ pressed }) => [styles.mentorDetailActionButton, styles.mentorDetailActionButtonImprovement, themeStyles.mentorDetailActionButtonImprovement, getButtonPressState(pressed)]}
          onPress={() => detail.improvement_payload && onStart(detail.improvement_payload)}
        >
          <Text style={styles.mentorDetailActionButtonText}>Start Practice</Text>
        </Pressable>
      </View>
    </View>
  );
}

function MockResultScreen() {
  const { palette } = useThemeMode();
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
      <View style={styles.mockResultHeader}>
        <View>
          <Text style={styles.mockResultTitle}>Full Mock 01</Text>
          <Text style={styles.mockResultSubtitle}>Your score breakdown and next focus areas.</Text>
        </View>
        <View style={[styles.resultBadge, { backgroundColor: palette.accentSoft, borderColor: palette.accent }]}> 
          <Text style={[styles.resultBadgeText, { color: palette.accent }]}>Rank 02</Text>
        </View>
      </View>

      <View style={[styles.resultCard, { backgroundColor: palette.panel, borderColor: palette.borderStrong }]}> 
        <View style={styles.resultHeroRow}>
          <View>
            <Text style={styles.resultHeroLabel}>Score</Text>
            <Text style={styles.resultHeroValue}>71</Text>
            <Text style={styles.resultHeroMeta}>71 / 100</Text>
          </View>
          <View style={styles.resultHeroDetail}>
            <Text style={styles.resultHeroDetailLabel}>Accuracy</Text>
            <Text style={styles.resultHeroDetailValue}>71%</Text>
          </View>
        </View>

        <View style={styles.resultHeroStats}>
          <View style={[styles.resultStatItem, { backgroundColor: palette.panelAlt, borderColor: palette.border }]}> 
            <Text style={styles.resultStatValue}>100</Text>
            <Text style={styles.resultStatLabel}>Questions</Text>
          </View>
          <View style={[styles.resultStatItem, { backgroundColor: palette.panelAlt, borderColor: palette.border }]}> 
            <Text style={styles.resultStatValue}>71</Text>
            <Text style={styles.resultStatLabel}>Correct</Text>
          </View>
          <View style={[styles.resultStatItem, { backgroundColor: palette.panelAlt, borderColor: palette.border }]}> 
            <Text style={styles.resultStatValue}>29</Text>
            <Text style={styles.resultStatLabel}>Incorrect</Text>
          </View>
          <View style={[styles.resultStatItem, { backgroundColor: palette.panelAlt, borderColor: palette.border }]}> 
            <Text style={styles.resultStatValue}>90</Text>
            <Text style={styles.resultStatLabel}>Minutes</Text>
          </View>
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
          <View key={section.title} style={[styles.sectionScoreCard, { backgroundColor: palette.panel, borderColor: palette.borderStrong }]}> 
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
  mockView,
  subjectFilter,
  setSubjectFilter,
  topicFilter,
  setTopicFilter,
  previousAttempts,
  fullMocks,
  subjectGroups,
  topicGroups,
  pyqMocks,
  onStartTest,
  onAiAnalysis,
}) {
  const { palette, themeStyles } = useThemeMode();
  const subjectTabsResolved = ['All', ...Object.keys(subjectGroups || {})];
  const topicTabsResolved = ['All', ...Object.keys(topicGroups || {})];

  if (mockView === 'result') {
    return <MockResultScreen />;
  }

  if (mockView === 'full') {
    return (
      <View style={styles.fullMockContainer}>
        <View style={styles.listContainer}>
          {fullMocks.map((item) => (
            <UnifiedTestCard key={item.title} item={item} onPress={onStartTest} />
          ))}
        </View>
      </View>
    );
  }

  if (mockView === 'subject') {
    return (
        <FilterSection
          containerStyle={styles.subjectContainer}
          selected={subjectFilter}
          onSelect={setSubjectFilter}
          groups={subjectGroups}
          tabs={subjectTabsResolved}
          cardType="subject"
          onStartTest={onStartTest}
        />
    );
  }

  if (mockView === 'topic') {
    return (
        <FilterSection
          containerStyle={styles.subjectContainer}
          selected={topicFilter}
          onSelect={setTopicFilter}
          groups={topicGroups}
          tabs={topicTabsResolved}
          cardType="topic"
          onStartTest={onStartTest}
        />
    );
  }

  if (mockView === 'pyq') {
    return (
      <View style={styles.pyqContainer}>
        <View style={styles.listContainer}>
          {pyqMocks.map((item) => (
            <UnifiedTestCard key={item.title} item={item} onPress={onStartTest} />
          ))}
        </View>
      </View>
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
        {previousAttempts.map((item) => (
          <Pressable key={item.id || item.title} style={({ pressed }) => [styles.previousAttemptCard, themeStyles.previousAttemptCard, getCardPressState(pressed)]} onPress={() => onStartTest(item)}>
            <View style={styles.leftSection}>
              <View style={[styles.iconBox, themeStyles.iconBox]}>
                <Ionicons name="clipboard-outline" size={18} color={palette.textStrong} />
              </View>
              <View style={styles.textBlock}>
                <Text style={[styles.previousAttemptTitle, themeStyles.previousAttemptTitle]}>{item.title}</Text>
                <Text style={[styles.previousAttemptDate, themeStyles.previousAttemptDate]}>{item.date}</Text>
              </View>
            </View>
            <View style={styles.rightSection}>
              <Text style={[styles.previousAttemptScore, themeStyles.previousAttemptScore]}>{item.score}</Text>
              <Text style={[styles.previousAttemptTrend, themeStyles.previousAttemptTrend]}>{item.trend}</Text>
            </View>
          </Pressable>
        ))}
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
          <Pressable style={({ pressed }) => [styles.primaryButton, styles.startTestButton, getButtonPressState(pressed)]} onPress={(event) => handleButtonPress(event, 'reattempt')}>
            <Text style={[styles.primaryButtonText, styles.startTestButtonText]}>Reattempt</Text>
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

function getMockViewLabel(mockView) {
  if (mockView === 'full') return 'Full Mock';
  if (mockView === 'subject') return 'Subject';
  if (mockView === 'topic') return 'Topic';
  if (mockView === 'pyq') return 'PYQ';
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

function capitalize(value) {
  return `${value}`.charAt(0).toUpperCase() + `${value}`.slice(1);
}

function labelize(value) {
  return `${value || ''}`.replace(/_/g, ' ').replace(/\b\w/g, (char) => char.toUpperCase());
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

function getMockAttemptStateNative(answer, draftSelections) {
  const selected = draftSelections[answer.id] ?? answer.selected_option_id ?? null;
  if (answer.is_marked_for_review) return 'review';
  if (selected && !isSkipSelectionNative(answer, selected)) return 'attempted';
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

function buildMockSummaryNative(attempt, draftSelections) {
  const answers = attempt?.answers || [];
  const attempted = answers.filter((answer) => {
    const selected = draftSelections[answer.id] ?? answer.selected_option_id ?? null;
    return selected && !isSkipSelectionNative(answer, selected);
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
  const safeAccuracy = Number(attempt?.accuracy ?? 0);
  const correct = Number(attempt?.correct_count ?? 0);
  const incorrect = Number(attempt?.wrong_count ?? 0);
  const unattempted = Number(attempt?.skipped_count ?? 0);
  const attempted = correct + incorrect;
  const questionCount = Number(attempt?.answers?.length || attempt?.mock_test?.question_count || attempt?.instruction_snapshot?.question_count || 0);
  const marksPerQuestion = Number(attempt?.instruction_snapshot?.mark_per_question || attempt?.mock_test?.meta?.mark_per_question || 1);
  const totalMarks = Math.max(questionCount * marksPerQuestion, questionCount || safeScore || 1);
  const analysisUi = attempt?.analysis?.ui || {};
  const cutoff = analysisUi.cutoff || {};
  const weakTopics = analysisUi.weak_topics || [];
  const nextSteps = analysisUi.next_steps || [];
  const askAiLines = analysisUi.ask_ai_lines || [];
  const sections = (analysisUi.subject_sections || []).map((section) => ({
    name: section.subject_name,
    correct: Number(section.correct || 0),
    wrong: Number(section.wrong || 0),
    unattempted: Number(section.unattempted || 0),
    total: Math.max(1, Number(section.total || 0)),
  }));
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

  return {
    headline: analysisUi.headline || 'You need improvement',
    scoreText: `${safeScore} / ${totalMarks}`,
    rankText: attempt?.rank ? `#${attempt.rank}` : 'Not published',
    percentileText: attempt?.percentile ? `${attempt.percentile}%` : 'Not published',
    accuracyText: `${safeAccuracy}%`,
    attempted,
    correct,
    incorrect,
    unattempted,
    cutoffRangeText,
    belowText,
    clearText,
    scorePercent,
    cutoffAvailable,
    cutoffStartPercent,
    cutoffEndPercent,
    sections,
    weakTopics,
    insights,
    nextSteps,
    askAiLines,
  };
}

function MockIntroModalNative({ visible, mock, palette, onClose, onStart }) {
  const [agreed, setAgreed] = useState(false);

  useEffect(() => {
    if (!visible) setAgreed(false);
  }, [visible]);

  const instructions = mock?.instruction_snapshot || {};

  return (
    <Modal visible={visible} animationType="slide" transparent>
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
                  <Text style={{ color: palette.textSoft, fontSize: 13, lineHeight: 20, marginTop: 8 }}>{mock?.exam || 'Vertex Exam mock test'} will begin after you confirm the rules below.</Text>
                </View>
                <Pressable style={({ pressed }) => [{ width: 42, height: 42, borderRadius: 21, alignItems: 'center', justifyContent: 'center', backgroundColor: palette.panelSoft, borderWidth: 1, borderColor: palette.borderStrong }, getButtonPressState(pressed)]} onPress={onClose}>
                  <Ionicons name="close-outline" size={20} color={palette.textStrong} />
                </Pressable>
              </View>

              {[
                `This test contains ${instructions.question_count || mock?.question_count || 0} questions.`,
                `Each question can show up to ${instructions.options_per_question || 5} options.`,
                `You have ${instructions.duration_minutes || mock?.duration || 0} minutes to complete this test.`,
                `Each correct answer carries ${instructions.mark_per_question || 4} marks.`,
                `Every wrong answer deducts ${instructions.negative_mark || 1} marks.`,
              ].map((line) => (
                <View key={line} style={{ flexDirection: 'row', gap: 12, padding: 14, borderRadius: 18, backgroundColor: palette.panelSoft, borderWidth: 1, borderColor: palette.border }}>
                  <View style={{ width: 24, height: 24, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: palette.panelAlt }}>
                    <Text style={{ color: palette.textStrong, fontSize: 12, fontWeight: '700' }}>i</Text>
                  </View>
                  <Text style={{ flex: 1, color: palette.text, fontSize: 14, lineHeight: 22 }}>{line}</Text>
                </View>
              ))}

              <Pressable style={({ pressed }) => [{ flexDirection: 'row', gap: 12, padding: 14, borderRadius: 18, backgroundColor: palette.panelSoft, borderWidth: 1, borderColor: palette.borderStrong }, getCardPressState(pressed)]} onPress={() => setAgreed((current) => !current)}>
                <View style={{ width: 22, height: 22, borderRadius: 11, borderWidth: 1.5, borderColor: agreed ? palette.accent : palette.borderStrong, alignItems: 'center', justifyContent: 'center', marginTop: 2, backgroundColor: agreed ? palette.accentSoft : 'transparent' }}>
                  {agreed ? <Ionicons name="checkmark" size={14} color={palette.accent} /> : null}
                </View>
                <Text style={{ flex: 1, color: palette.text, fontSize: 14, lineHeight: 22 }}>
                  I have carefully read the instructions and have understood them. I agree not to cheat or use unfair means in this exam.
                </Text>
              </Pressable>

              <View style={{ flexDirection: 'row', gap: 12 }}>
                <Pressable style={({ pressed }) => [{ flex: 1, height: 48, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: palette.panelAlt, borderWidth: 1, borderColor: palette.borderStrong }, getButtonPressState(pressed)]} onPress={onClose}>
                  <Text style={{ color: palette.textStrong, fontSize: 15, fontWeight: '700' }}>Cancel</Text>
                </Pressable>
                <Pressable style={({ pressed }) => [{ flex: 1, height: 48, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: agreed ? palette.accent : palette.panelAlt, opacity: agreed ? 1 : 0.5 }, getButtonPressState(pressed)]} disabled={!agreed} onPress={onStart}>
                  <Text style={{ color: palette.inverse, fontSize: 15, fontWeight: '700' }}>Agree & Start</Text>
                </Pressable>
              </View>
            </View>
          </ScrollView>
        </View>
      </SafeAreaView>
    </Modal>
  );
}

function MockExamModalNative({ visible, attempt, busy, submittedView = 'result', palette, onClose, onAnswer, onSubmit, onPause, onRegisterViolation, onReattempt }) {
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
  const aiTypingTimerRef = useRef(null);
  const resultAiTimerRef = useRef(null);
  const reviewScrollRef = useRef(null);
  const reviewStripRef = useRef(null);
  const reviewStripViewportWidthRef = useRef(0);
  const reviewStripContentWidthRef = useRef(0);
  const visitedAnswerIdsRef = useRef(new Set());
  const aiExplainTone = getAiExplainToneNative(palette);

  useEffect(() => {
    if (!visible || !attempt) return;
    const firstPending = attempt.answers?.find((item) => item.selected_option_id === null && !item.is_marked_for_review);
    setCurrentAnswerId((current) => current && attempt.answers?.some((item) => item.id === current) ? current : (firstPending?.id || attempt.answers?.[0]?.id || null));
    setDraftSelections(Object.fromEntries((attempt.answers || []).map((item) => [item.id, item.selected_option_id ?? null])));
    setDraftSwitchCounts(Object.fromEntries((attempt.answers || []).map((item) => [item.id, Number(item.option_switch_count || 0)])));
    setDraftAnswerChanged(Object.fromEntries((attempt.answers || []).map((item) => [item.id, Boolean(item.final_answer_changed)])));
    setDraftRevisited(Object.fromEntries((attempt.answers || []).map((item) => [item.id, Boolean(item.was_revisited)])));
    setRemainingSeconds(Math.max(0, attempt.time_remaining_seconds || 0));
    violationCountRef.current = Number(attempt.violation_count || 0);
    setSubmittedTab(submittedView || 'result');
    setReviewAnswerId((current) => current && attempt.answers?.some((item) => item.id === current) ? current : (attempt.answers?.[0]?.id || null));
    setAiThinking(false);
    setAiTypedText('');
    setResultAiOpen(false);
    setResultAiThinking(false);
    setResultAiTypedText('');
    visitedAnswerIdsRef.current = new Set();
  }, [attempt, visible, submittedView]);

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
          setSummaryReason('Time is over. Review the summary and submit your test.');
          setSummaryOpen(true);
          return 0;
        }
        return current - 1;
      });
    }, 1000);
    return () => clearInterval(timer);
  }, [attempt, visible, summaryOpen]);

  useEffect(() => {
    if (!visible || !attempt || attempt.status === 'submitted') return undefined;
    const subscription = AppState.addEventListener('change', async (nextState) => {
      const previousState = appStateRef.current;
      appStateRef.current = nextState;

      if ((previousState === 'active') && (nextState === 'inactive' || nextState === 'background')) {
        if (violationCountRef.current >= 1) {
          setSummaryReason('Repeated app switching detected. Your test has been submitted automatically.');
          await onSubmit();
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
          await onSubmit();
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

  if (!visible || !attempt) return null;

  const current = attempt.answers?.find((item) => item.id === currentAnswerId) || attempt.answers?.[0];
  const index = attempt.answers?.findIndex((item) => item.id === current?.id) ?? 0;
  const totalQuestions = attempt.answers?.length || 0;
  const isLastQuestion = index === totalQuestions - 1;
  const summary = buildMockSummaryNative(attempt, draftSelections);
  const questionSeconds = current ? (Number(current.time_spent_seconds || 0) + Math.floor((Date.now() - questionEnteredAtRef.current) / 1000)) : 0;
  const timerColor = remainingSeconds <= 60 ? '#ef4444' : '#22c55e';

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
    const explanation = reviewCurrent?.question?.explanation?.trim() || 'Stored explanation is not available for this question yet.';

    if (aiTypingTimerRef.current) {
      clearInterval(aiTypingTimerRef.current);
    }

    setAiThinking(true);
    setAiTypedText('');

    setTimeout(() => {
      setAiThinking(false);
      const words = explanation.split(/\s+/).filter(Boolean);
      let cursor = 0;

      aiTypingTimerRef.current = setInterval(() => {
        cursor += 1;
        setAiTypedText(words.slice(0, cursor).join(' '));
        reviewScrollRef.current?.scrollToEnd({ animated: true });

        if (cursor >= words.length) {
          clearInterval(aiTypingTimerRef.current);
          aiTypingTimerRef.current = null;
        }
      }, 55);
    }, 1500);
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

  return (
    <Modal visible={visible} animationType="slide">
      <SafeAreaView style={{ flex: 1, backgroundColor: palette.overlay }}>
        {attempt.status === 'submitted' ? (
          submittedTab === 'explanation' && reviewCurrent ? (
            <View style={{ flex: 1, paddingHorizontal: 16, paddingTop: 16, paddingBottom: 0 }}>
              <View style={{ borderRadius: 24, padding: 18, backgroundColor: palette.panel, borderWidth: 1, borderColor: palette.borderStrong, flexDirection: 'row', justifyContent: 'space-between', gap: 12 }}>
                <View style={{ flex: 1 }}>
                  <Text style={{ color: palette.textSoft, fontSize: 11, textTransform: 'uppercase', letterSpacing: 1.4 }}>Explanation Review</Text>
                  <Text style={{ color: palette.textStrong, fontSize: 22, fontWeight: '800', marginTop: 8 }}>Question {reviewIndex + 1} of {attempt.answers.length}</Text>
                </View>
                <Pressable style={({ pressed }) => [{ paddingHorizontal: 14, height: 40, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: palette.panelAlt, borderWidth: 1, borderColor: palette.borderStrong }, getButtonPressState(pressed)]} onPress={() => setSubmittedTab('result')}>
                  <Text style={{ color: palette.textStrong, fontSize: 12, fontWeight: '700' }}>Analyse Result</Text>
                </Pressable>
              </View>

              <View style={{ flex: 1, marginTop: 12, borderRadius: 24, padding: 16, backgroundColor: palette.panel, borderWidth: 1, borderColor: palette.borderStrong }}>
                <ScrollView ref={reviewScrollRef} style={{ flex: 1 }} contentContainerStyle={{ paddingBottom: 12 }} showsVerticalScrollIndicator={false}>
                  <Text style={{ color: palette.textStrong, fontSize: 18, lineHeight: 28, fontWeight: '700' }}>{reviewCurrent.question.question_text}</Text>
                  <View style={{ marginTop: 16, gap: 12 }}>
                    {(reviewCurrent.question.options || []).map((option) => {
                      const tone = getReviewOptionToneNative(option, reviewCurrent, palette);
                      return (
                        <View key={option.id} style={{ flexDirection: 'row', alignItems: 'center', gap: 10, paddingHorizontal: 14, paddingVertical: 8, borderRadius: 16, backgroundColor: tone.backgroundColor }}>
                          <View style={{ width: 24, height: 24, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: tone.badgeColor }}>
                            <Text style={{ color: tone.textColor, fontSize: 11, fontWeight: '800', includeFontPadding: false }}>{option.option_key}</Text>
                          </View>
                          <Text style={{ flex: 1, color: tone.textColor, fontSize: 14, lineHeight: 18 }}>{option.option_text}</Text>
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
                        <Text style={{ color: state === 'fifth_option' ? palette.textStrong : '#0f172a', fontSize: isCurrent ? 14 : 13, fontWeight: '800' }}>{answerIndex + 1}</Text>
                      </Pressable>
                    );
                  })}
                </ScrollView>
              </View>
            </View>
          ) : (
            <ScrollView contentContainerStyle={{ padding: 16 }}>
              {(() => {
                const resultSummary = buildMockResultSummaryNative(attempt);
                return (
                  <>
                    <View style={{ backgroundColor: '#ffffff', borderRadius: 12, padding: 16, marginBottom: 16, shadowColor: '#000', shadowOpacity: 0.06, shadowRadius: 24, shadowOffset: { width: 0, height: 8 }, elevation: 3 }}>
                      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                        <Ionicons name="warning-outline" size={18} color="#9a5a1d" />
                        <Text style={{ fontSize: 16, fontWeight: '700', color: '#9a5a1d' }}>{resultSummary.headline}</Text>
                      </View>
                      <View style={{ flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between', marginTop: 16 }}>
                        {[
                          ['Score', resultSummary.scoreText],
                          ['Rank', resultSummary.rankText],
                          ['Percentile', resultSummary.percentileText],
                          ['Accuracy', resultSummary.accuracyText],
                        ].map(([label, value]) => (
                          <View key={label} style={{ width: '48%', height: 70, borderRadius: 12, padding: 12, marginBottom: 12, justifyContent: 'center', backgroundColor: '#f7f9fc', borderWidth: 1, borderColor: '#e9edf5' }}>
                            <Text style={{ fontSize: 12, color: '#6b7280' }}>{label}</Text>
                            <Text style={{ marginTop: 4, fontSize: 20, fontWeight: '700', color: '#111827' }}>{value}</Text>
                          </View>
                        ))}
                      </View>
                    </View>

                    <View style={{ backgroundColor: '#ffffff', borderRadius: 12, padding: 16, marginBottom: 16, shadowColor: '#000', shadowOpacity: 0.06, shadowRadius: 24, shadowOffset: { width: 0, height: 8 }, elevation: 3 }}>
                      <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
                        <View style={{ width: '24%', flexDirection: 'row', alignItems: 'center', gap: 4 }}><Text style={{ fontSize: 12, color: '#16a34a' }}>✔</Text><Text style={{ fontSize: 12, color: '#374151' }}>Attempted: {resultSummary.attempted}</Text></View>
                        <View style={{ width: '24%', flexDirection: 'row', alignItems: 'center', gap: 4 }}><Text style={{ fontSize: 12, color: '#16a34a' }}>✔</Text><Text style={{ fontSize: 12, color: '#374151' }}>Correct: {resultSummary.correct}</Text></View>
                        <View style={{ width: '24%', flexDirection: 'row', alignItems: 'center', gap: 4 }}><Text style={{ fontSize: 12, color: '#dc2626' }}>✖</Text><Text style={{ fontSize: 12, color: '#374151' }}>Incorrect: {resultSummary.incorrect}</Text></View>
                        <View style={{ width: '24%', flexDirection: 'row', alignItems: 'center', gap: 4 }}><Text style={{ fontSize: 12, color: '#6b7280' }}>○</Text><Text style={{ fontSize: 12, color: '#374151' }}>Unattempted: {resultSummary.unattempted}</Text></View>
                      </View>
                    </View>

                    <View style={{ backgroundColor: '#ffffff', borderRadius: 12, padding: 16, marginBottom: 16, shadowColor: '#000', shadowOpacity: 0.06, shadowRadius: 24, shadowOffset: { width: 0, height: 8 }, elevation: 3 }}>
                      <Text style={{ fontSize: 14, fontWeight: '700', color: '#111827' }}>{resultSummary.cutoffRangeText}</Text>
                      <View style={{ marginTop: 16, height: 24, justifyContent: 'center' }}>
                        <View style={{ height: 4, borderRadius: 999, backgroundColor: '#e5e7eb' }} />
                        {resultSummary.cutoffAvailable && resultSummary.cutoffStartPercent !== null && resultSummary.cutoffEndPercent !== null ? (
                          <View style={{ position: 'absolute', left: `${resultSummary.cutoffStartPercent}%`, width: `${resultSummary.cutoffEndPercent - resultSummary.cutoffStartPercent}%`, height: 4, borderRadius: 999, backgroundColor: '#93c5fd' }} />
                        ) : null}
                        <View style={{ position: 'absolute', left: `${resultSummary.scorePercent}%`, marginLeft: -6, width: 12, height: 12, borderRadius: 999, backgroundColor: '#1d4ed8', borderWidth: 2, borderColor: '#ffffff' }} />
                      </View>
                      <Text style={{ marginTop: 12, fontSize: 14, color: '#374151' }}>{resultSummary.belowText}</Text>
                      <Text style={{ marginTop: 4, fontSize: 14, fontWeight: '700', color: '#111827' }}>{resultSummary.clearText}</Text>
                    </View>

                    {resultSummary.sections.length > 0 ? (
                      <View style={{ backgroundColor: '#ffffff', borderRadius: 12, padding: 16, marginBottom: 16, shadowColor: '#000', shadowOpacity: 0.06, shadowRadius: 24, shadowOffset: { width: 0, height: 8 }, elevation: 3 }}>
                        {resultSummary.sections.map((section) => (
                          <View key={section.name} style={{ marginBottom: 16 }}>
                            <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 8 }}>
                              <Text style={{ fontSize: 16, fontWeight: '600', color: '#111827' }}>{section.name}</Text>
                              <Text style={{ fontSize: 13, color: '#4b5563' }}>{section.correct} sahi • {section.wrong} galat • {section.unattempted} baki</Text>
                            </View>
                            <View style={{ flexDirection: 'row', height: 8, borderRadius: 999, overflow: 'hidden', backgroundColor: '#e5e7eb' }}>
                              <View style={{ width: `${(section.correct / section.total) * 100}%`, backgroundColor: '#16a34a' }} />
                              <View style={{ width: `${(section.wrong / section.total) * 100}%`, backgroundColor: '#dc2626' }} />
                              <View style={{ width: `${(section.unattempted / section.total) * 100}%`, backgroundColor: '#9ca3af' }} />
                            </View>
                          </View>
                        ))}
                      </View>
                    ) : null}

                    {resultSummary.weakTopics.length > 0 ? (
                      <View style={{ backgroundColor: '#ffffff', borderRadius: 12, padding: 16, marginBottom: 16, shadowColor: '#000', shadowOpacity: 0.06, shadowRadius: 24, shadowOffset: { width: 0, height: 8 }, elevation: 3 }}>
                        <Text style={{ fontSize: 20, fontWeight: '700', color: '#111827' }}>Aapke weak topics</Text>
                        <View style={{ marginTop: 16, gap: 12 }}>
                          {resultSummary.weakTopics.map((topic) => (
                            <View key={topic.topic_id} style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', borderRadius: 12, padding: 12, borderWidth: 1, borderColor: '#fee2e2', backgroundColor: '#fff7f7' }}>
                              <View style={{ flex: 1 }}>
                                <Text style={{ fontSize: 15, fontWeight: '600', color: '#111827' }}>{topic.topic_name}</Text>
                                <Text style={{ marginTop: 4, fontSize: 13, color: '#6b7280' }}>{topic.subject_name}</Text>
                              </View>
                              <Text style={{ fontSize: 18, color: '#dc2626' }}>x</Text>
                            </View>
                          ))}
                        </View>
                      </View>
                    ) : null}

                    <View style={{ backgroundColor: '#ffffff', borderRadius: 12, padding: 16, marginBottom: 16, shadowColor: '#000', shadowOpacity: 0.06, shadowRadius: 24, shadowOffset: { width: 0, height: 8 }, elevation: 3 }}>
                      <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 12 }}>
                        <Text style={{ fontSize: 20, fontWeight: '700', color: '#111827' }}>AI Insights</Text>
                        <Pressable style={({ pressed }) => [{ paddingHorizontal: 12, paddingVertical: 8, borderRadius: 999, backgroundColor: '#dbeafe' }, getButtonPressState(pressed)]} onPress={triggerResultAiExplain}>
                          <Text style={{ fontSize: 12, fontWeight: '700', color: '#1d4ed8' }}>AI se pucho</Text>
                        </Pressable>
                      </View>
                      <View style={{ marginTop: 16, gap: 12 }}>
                        {resultSummary.insights.map((insight, index) => (
                          <View key={`${insight.text}-${index}`} style={{ flexDirection: 'row', gap: 12, borderRadius: 12, padding: 12, borderWidth: 1, borderColor: '#f1e6d7', backgroundColor: '#fffaf2' }}>
                            <Ionicons name={insight.icon} size={18} color="#9a5a1d" style={{ marginTop: 2 }} />
                            <Text style={{ flex: 1, fontSize: 14, color: '#4b5563' }}>{insight.text}</Text>
                          </View>
                        ))}
                      </View>
                      {resultAiOpen ? (
                        <View style={{ marginTop: 16, borderRadius: 18, padding: 14, backgroundColor: '#f8fbff', borderWidth: 1, borderColor: '#dbe7f5', maxHeight: '40%' }}>
                          {resultAiThinking ? (
                            <Text style={{ fontSize: 14, fontWeight: '600', color: '#4b5563' }}>AI thinking...</Text>
                          ) : (
                            <ScrollView nestedScrollEnabled>
                              <Text style={{ fontSize: 14, lineHeight: 24, color: '#374151' }}>{resultAiTypedText}</Text>
                            </ScrollView>
                          )}
                        </View>
                      ) : null}
                    </View>

                    {resultSummary.nextSteps.length > 0 ? (
                      <View style={{ backgroundColor: '#ffffff', borderRadius: 12, padding: 16, marginBottom: 16, shadowColor: '#000', shadowOpacity: 0.06, shadowRadius: 24, shadowOffset: { width: 0, height: 8 }, elevation: 3 }}>
                        <Text style={{ fontSize: 20, fontWeight: '700', color: '#111827' }}>Ab kya karein</Text>
                        <View style={{ marginTop: 16, gap: 12 }}>
                          {resultSummary.nextSteps.map((step) => (
                            <Text key={`${step.topic_id}-${step.text}`} style={{ borderRadius: 12, padding: 12, borderWidth: 1, borderColor: '#dbeafe', backgroundColor: '#f8fbff', fontSize: 14, color: '#374151' }}>{step.text}</Text>
                          ))}
                        </View>
                      </View>
                    ) : null}

                    <View style={{ backgroundColor: '#ffffff', borderRadius: 12, padding: 16, marginBottom: 16, shadowColor: '#000', shadowOpacity: 0.06, shadowRadius: 24, shadowOffset: { width: 0, height: 8 }, elevation: 3 }}>
                      <Pressable style={({ pressed }) => [{ height: 48, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: '#2563eb' }, getButtonPressState(pressed)]} onPress={() => setSubmittedTab('explanation')}>
                        <Text style={{ fontSize: 14, fontWeight: '700', color: '#ffffff' }}>Practice Weak Areas</Text>
                      </Pressable>
                      <View style={{ flexDirection: 'row', gap: 12, marginTop: 16 }}>
                        <Pressable style={({ pressed }) => [{ flex: 1, height: 48, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: '#ffffff', borderWidth: 1, borderColor: '#dbe2ec' }, getButtonPressState(pressed)]} onPress={() => setSubmittedTab('explanation')}>
                          <Text style={{ fontSize: 14, fontWeight: '600', color: '#1f2937' }}>View Solutions</Text>
                        </Pressable>
                        <Pressable style={({ pressed }) => [{ flex: 1, height: 48, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: '#ffffff', borderWidth: 1, borderColor: '#dbe2ec' }, getButtonPressState(pressed)]} onPress={onReattempt}>
                          <Text style={{ fontSize: 14, fontWeight: '600', color: '#1f2937' }}>Retry Mock</Text>
                        </Pressable>
                      </View>
                      <Pressable style={({ pressed }) => [{ marginTop: 12, height: 48, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: '#ffffff', borderWidth: 1, borderColor: '#dbe2ec' }, getButtonPressState(pressed)]} onPress={onClose}>
                        <Text style={{ fontSize: 14, fontWeight: '600', color: '#1f2937' }}>Go to Tests</Text>
                      </Pressable>
                    </View>
                  </>
                );
              })()}
            </ScrollView>
          )
        ) : summaryOpen ? (
          <View style={{ flex: 1, paddingTop: 16, paddingHorizontal: 16, paddingBottom: 0 }}>
            <ScrollView style={{ flex: 1 }} contentContainerStyle={{ gap: 14, paddingBottom: 16 }} showsVerticalScrollIndicator={false}>
              <View style={{ borderRadius: 24, padding: 18, backgroundColor: palette.panel, borderWidth: 1, borderColor: palette.borderStrong }}>
                <Text style={{ color: palette.accent, fontSize: 11, fontWeight: '700', textTransform: 'uppercase', letterSpacing: 1.8 }}>Submission Summary</Text>
                <Text style={{ color: palette.textStrong, fontSize: 24, fontWeight: '800', marginTop: 8 }}>{attempt.mock_test?.title || 'Mock Test'}</Text>
                <Text style={{ color: palette.textSoft, fontSize: 14, lineHeight: 22, marginTop: 8 }}>{summaryReason}</Text>
              </View>
              <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 12, justifyContent: 'space-between' }}>
                {[
                  ['Attempted', summary.attempted],
                  ['Marked Review', summary.marked],
                  ['Unattempted', summary.unattempted],
                  ['Time Taken', formatMockClockNative(summary.totalTimeTaken)],
                ].map(([label, value]) => (
                  <View key={label} style={{ width: '48%', borderRadius: 18, padding: 14, backgroundColor: palette.panel, borderWidth: 1, borderColor: palette.border }}>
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
                <Pressable style={({ pressed }) => [{ flex: 1, height: 48, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: palette.accent }, getButtonPressState(pressed)]} onPress={onSubmit}>
                  <Text style={{ color: palette.inverse, fontSize: 15, fontWeight: '700' }}>Submit Test</Text>
                </Pressable>
              </View>
            </View>
          </View>
        ) : (
          <View style={{ flex: 1, paddingTop: 0, paddingHorizontal: 16, paddingBottom: 0 }}>
            <View style={{ borderBottomLeftRadius: 24, borderBottomRightRadius: 24, borderTopLeftRadius: 0, borderTopRightRadius: 0, paddingHorizontal: 16, paddingTop: 12, paddingBottom: 14, backgroundColor: palette.panel, borderWidth: 1, borderTopWidth: 0, borderColor: palette.borderStrong }}>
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
                  <View style={{ width: 46, height: 46, borderRadius: 23, alignItems: 'center', justifyContent: 'center', borderWidth: 1.5, borderColor: draftSelections[current?.id] ? '#38bdf8' : palette.borderStrong, backgroundColor: draftSelections[current?.id] ? 'rgba(56,189,248,0.12)' : palette.panelSoft }}>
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
                <Text style={{ color: palette.textStrong, fontSize: 18, lineHeight: 28, fontWeight: '700' }}>{current?.question?.question_text}</Text>
                <View style={{ marginTop: 16, gap: 12 }}>
                  {(current?.question?.options || []).map((option) => {
                    const selected = (draftSelections[current?.id] ?? current?.selected_option_id ?? null) === option.id;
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
                      }, getCardPressState(pressed)]} onPress={() => handleSelectOption(option.id)}>
                        <View style={{ width: 24, height: 24, borderRadius: 12, alignItems: 'center', justifyContent: 'center', borderWidth: 0, backgroundColor: selected ? 'rgba(56,189,248,0.16)' : palette.panelAlt }}>
                          <Text style={{ color: palette.textStrong, fontSize: 11, fontWeight: '800', includeFontPadding: false }}>{option.option_key}</Text>
                        </View>
                        <Text style={{ flex: 1, color: palette.textStrong, fontSize: 14, lineHeight: 18, textAlignVertical: 'center', includeFontPadding: false }}>{option.option_text}</Text>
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
    gap: 18,
  },
  mentorDetailBack: {
    alignSelf: 'flex-start',
    minHeight: 36,
    borderRadius: 12,
    borderWidth: 1,
    paddingHorizontal: 12,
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
  centered: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    gap: 12,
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
    paddingBottom: 120,
    gap: 16,
  },
  homeScreen: {
    gap: 16,
  },
  homeBannerTrack: {
    gap: 12,
  },
  homeBannerCard: {
    borderRadius: 26,
    borderWidth: 1,
    padding: 16,
    minHeight: 148,
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    shadowOpacity: 0.12,
    shadowRadius: 16,
    shadowOffset: { width: 0, height: 8 },
    elevation: 3,
  },
  homeBannerCardBlue: {
    backgroundColor: '#dcecff',
  },
  homeBannerCardOrange: {
    backgroundColor: '#ffe3c3',
  },
  homeBannerCardViolet: {
    backgroundColor: '#e9e0ff',
  },
  homeBannerCardGreen: {
    backgroundColor: '#ddf7e7',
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
    color: '#d66e12',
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
  homeStatsStrip: {
    gap: 10,
    paddingRight: 2,
  },
  homeStatCard: {
    minWidth: 114,
    borderRadius: 20,
    borderWidth: 1,
    paddingHorizontal: 14,
    paddingVertical: 12,
    overflow: 'hidden',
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
    fontSize: 11,
    fontWeight: '600',
  },
  homeStatValue: {
    marginTop: 4,
    fontSize: 16,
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
  homeStatMiniRow: {
    marginTop: 12,
    gap: 6,
  },
  homeStatMiniBar: {
    height: 4,
    borderRadius: 999,
    width: '56%',
  },
  homeStatMiniBarWide: {
    width: '74%',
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
    backgroundColor: '#fff1dd',
  },
  homeActionCardMock: {
    backgroundColor: '#edf4ff',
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
    gap: 14,
    paddingBottom: 112,
  },
  profileCard: {
    borderRadius: 16,
    borderWidth: 1,
    padding: 16,
    shadowOpacity: 0.06,
    shadowRadius: 10,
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
    fontSize: 19,
    fontWeight: '700',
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
    paddingVertical: 6,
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
    marginTop: 10,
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
    fontSize: 18,
    fontWeight: '700',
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
    fontSize: 16,
    fontWeight: '600',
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
    minHeight: 52,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    paddingVertical: 12,
  },
  profileListRowLeft: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
  },
  profileRowLabel: {
    fontSize: 14,
    lineHeight: 20,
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
    marginBottom: 2,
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
  },
  communityHeading: {
    marginBottom: 10,
  },
  communityBackRow: {
    marginBottom: 12,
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
  communityFilterRow: {
    paddingHorizontal: 16,
    paddingRight: 28,
    gap: 8,
    marginBottom: 12,
    paddingBottom: 4,
  },
  communityFilterChip: {
    borderRadius: 999,
    borderWidth: 1,
    minHeight: 36,
    paddingHorizontal: 12,
    justifyContent: 'center',
    alignSelf: 'flex-start',
    flexShrink: 0,
  },
  communityFilterChipText: {
    fontSize: 12,
    lineHeight: 17,
    fontWeight: '600',
  },
  communityFeedList: {
    paddingTop: 12,
    paddingBottom: 156,
  },
  communityCard: {
    marginHorizontal: 16,
    marginBottom: 12,
    padding: 16,
    borderRadius: 12,
    borderWidth: 1,
    shadowOpacity: 0.06,
    shadowRadius: 10,
    shadowOffset: { width: 0, height: 4 },
    elevation: 1,
  },
  communityCardHeader: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
  },
  communityCardUserRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    flex: 1,
  },
  communityCardIdentity: {
    flex: 1,
  },
  communityAvatar: {
    width: 32,
    height: 32,
    borderRadius: 16,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  communityAvatarText: {
    fontSize: 12,
    fontWeight: '700',
  },
  communityUserName: {
    fontSize: 14,
    fontWeight: '600',
    lineHeight: 20,
  },
  communityTimeText: {
    fontSize: 12,
    lineHeight: 17,
  },
  communityTagRow: {
    gap: 6,
    marginTop: 8,
  },
  communityListTag: {
    borderRadius: 999,
    borderWidth: 1,
    paddingHorizontal: 10,
    paddingVertical: 6,
  },
  communityListTagText: {
    fontSize: 12,
    lineHeight: 17,
  },
  communityCardTitle: {
    marginTop: 8,
    fontSize: 17,
    fontWeight: '600',
    lineHeight: 24,
  },
  communityCardDescription: {
    marginTop: 6,
    fontSize: 14,
    lineHeight: 21,
  },
  communityCardImage: {
    marginTop: 10,
    width: '100%',
    aspectRatio: 16 / 9,
    borderRadius: 12,
    overflow: 'hidden',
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
    marginTop: 12,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 12,
  },
  communityFooterAction: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
  },
  communityFooterText: {
    fontSize: 13,
    lineHeight: 18,
  },
  communitySolvedBadge: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    borderRadius: 999,
    borderWidth: 1,
    paddingHorizontal: 10,
    paddingVertical: 6,
  },
  communitySolvedText: {
    fontSize: 12,
    fontWeight: '600',
  },
  communitySolveButton: {
    borderRadius: 10,
    paddingHorizontal: 10,
    paddingVertical: 6,
  },
  communitySolveButtonText: {
    fontSize: 12,
    fontWeight: '600',
  },
  communityFooterSpacer: {
    width: 12,
  },
  communityThreadContainer: {
    flex: 1,
  },
  communityThreadList: {
    paddingTop: 12,
    paddingBottom: 196,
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
    gap: 8,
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
  communityReplyBar: {
    position: 'absolute',
    left: 16,
    right: 16,
    bottom: 92,
    borderRadius: 12,
    borderWidth: 1,
    padding: 8,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    shadowOpacity: 0.08,
    shadowRadius: 10,
    shadowOffset: { width: 0, height: 4 },
    elevation: 3,
  },
  communityReplyInput: {
    flex: 1,
    height: 40,
    borderRadius: 10,
    borderWidth: 1,
    paddingHorizontal: 12,
    fontSize: 14,
  },
  communityReplyIconButton: {
    width: 40,
    height: 40,
    borderRadius: 10,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  communityReplySend: {
    width: 40,
    height: 40,
    borderRadius: 10,
    alignItems: 'center',
    justifyContent: 'center',
  },
  communityReplyPreview: {
    position: 'absolute',
    left: 16,
    right: 16,
    bottom: 152,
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
    minHeight: 320,
    alignItems: 'center',
    justifyContent: 'center',
    gap: 12,
    paddingHorizontal: 24,
    paddingBottom: 96,
  },
  communityEmptyTitle: {
    fontSize: 17,
    fontWeight: '600',
    lineHeight: 24,
    textAlign: 'center',
  },
  communityEmptyCopy: {
    fontSize: 14,
    lineHeight: 21,
    textAlign: 'center',
  },
  communityRetryButton: {
    height: 48,
    paddingHorizontal: 16,
    borderRadius: 10,
    alignItems: 'center',
    justifyContent: 'center',
  },
  communityRetryButtonText: {
    color: '#fff',
    fontSize: 14,
    fontWeight: '600',
  },
  communitySkeletonCard: {
    marginHorizontal: 16,
    marginBottom: 12,
    height: 220,
    borderRadius: 12,
    borderWidth: 1,
  },
  communityLoadingMoreText: {
    textAlign: 'center',
    fontSize: 12,
    lineHeight: 17,
    paddingTop: 8,
  },
  communityListSpacer: {
    height: 20,
  },
  communityFab: {
    position: 'absolute',
    right: 16,
    bottom: 92,
    width: 56,
    height: 56,
    borderRadius: 28,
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
  communityComposerBackdrop: {
    ...StyleSheet.absoluteFillObject,
    backgroundColor: 'rgba(2,6,23,0.54)',
  },
  communityComposerSheet: {
    height: '92%',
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
    backgroundColor: '#f97316',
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
  },
  viniFab: {
    position: 'absolute',
    right: 14,
    zIndex: 40,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    backgroundColor: '#f97316',
    borderRadius: 999,
    paddingHorizontal: 14,
    paddingVertical: 12,
    shadowColor: '#f97316',
    shadowOpacity: 0.28,
    shadowRadius: 16,
    shadowOffset: { width: 0, height: 8 },
    elevation: 8,
  },
  viniFabText: {
    color: '#ffffff',
    fontSize: 13,
    fontWeight: '800',
  },
  viniOverlay: {
    flex: 1,
    justifyContent: 'flex-end',
  },
  viniSheetWrap: {
    maxHeight: '86%',
  },
  viniSheet: {
    borderTopLeftRadius: 28,
    borderTopRightRadius: 28,
    borderWidth: 1,
    overflow: 'hidden',
  },
  viniHeader: {
    flexDirection: 'row',
    alignItems: 'center',
    paddingHorizontal: 16,
    paddingVertical: 14,
    borderBottomWidth: 1,
  },
  viniEyebrow: {
    fontSize: 11,
    fontWeight: '800',
    textTransform: 'uppercase',
    letterSpacing: 1.2,
  },
  viniTitle: {
    marginTop: 4,
    fontSize: 18,
    fontWeight: '800',
  },
  viniMessages: {
    maxHeight: 460,
  },
  viniMessagesContent: {
    paddingHorizontal: 14,
    paddingVertical: 14,
    gap: 12,
  },
  viniIntroCard: {
    borderRadius: 22,
    borderWidth: 1,
    padding: 14,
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
    gap: 10,
    borderTopWidth: 1,
    paddingHorizontal: 14,
    paddingTop: 12,
    paddingBottom: 16,
  },
  viniInput: {
    flex: 1,
    minHeight: 52,
    maxHeight: 112,
    borderRadius: 18,
    borderWidth: 1,
    paddingHorizontal: 14,
    paddingVertical: 12,
    fontSize: 14,
    textAlignVertical: 'top',
  },
  viniSendButton: {
    width: 48,
    height: 48,
    borderRadius: 16,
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
  liveTestCard: {
    borderRadius: 28,
    padding: 18,
    backgroundColor: '#f97316',
    marginBottom: 16,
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
    color: '#f97316',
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
    borderRadius: 22,
    borderWidth: 1,
    padding: 14,
    alignItems: 'flex-start',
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
    padding: 12,
    borderRadius: 12,
    borderWidth: 1,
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
    borderRadius: 14,
    borderWidth: 1,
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
});
