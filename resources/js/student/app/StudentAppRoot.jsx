import '../../bootstrap';
import { Suspense, lazy, useEffect, useMemo, useRef, useState } from 'react';
import { BrowserRouter, Link, Route, Routes, useLocation, useNavigate } from 'react-router-dom';
import {
    ArrowRight,
    ArrowLeft,
    Activity,
    AlertTriangle,
    BadgeInfo,
    Bell,
    BookOpen,
    Brain,
    Camera,
    Check,
    CheckCircle2,
    ChevronDown,
    ChevronRight,
    ChevronLeft,
    CircleAlert,
    ClipboardCheck,
    Clock3,
    Crown,
    Filter,
    Flame,
    Gauge,
    Gift,
    Heart,
    HelpCircle,
    History,
    Home,
    ImagePlus,
    ClipboardList,
    Layers3,
    Lock,
    LogOut,
    Mail,
    MessageSquare,
    Moon,
    MoreHorizontal,
    Minus,
    Pencil,
    Play,
    Plus,
    PauseCircle,
    RefreshCcw,
    Rocket,
    Search,
    Send,
    ReceiptText,
    ShieldCheck,
    Sparkles,
    Sun,
    Target,
    TimerReset,
    Trash2,
    Trophy,
    TrendingDown,
    TrendingUp,
    UsersRound,
    UserRound,
    Volume2,
    VolumeX,
    Wallet,
    X,
} from 'lucide-react';
import clsx from 'clsx';
import { createUuid } from '../../services/http-client';
import {
    answerMock,
    answerPractice,
    clearBootstrapCache,
    completePractice,
    clearNotifications,
    createDoubt,
    deleteNotification,
    deleteDoubt,
    deleteReply,
    createReply,
    generateAiMock,
    getCachedBootstrapSnapshot,
    loadMockAttempt,
    loadBootstrap,
    loadNotifications,
    loadDoubtThread,
    loadDoubts,
    loadPracticeSession,
    loadViniSync,
    markAllNotificationsRead,
    pauseMock,
    reportMockQuestion,
    registerMockViolation,
    resumeMock,
    subscribeToStudentSessionUpdates,
    subscribeToUserNotifications,
    subscribeToViniResponses,
    startMock,
    startPractice,
    submitMock,
    generateViniSessionId,
    sendAiMessage,
    requestAccountDeletion,
    toggleCommunityDownvote,
    toggleCommunityUpvote,
    toggleSolved,
    updateDoubt,
    updateReply,
    updateStudentPassword,
    updateProfile,
    verifyProfileUpdate,
    resendProfileUpdateOtp,
    logoutStudent,
    withdrawAccountDeletionRequest,
} from '../../services/student-api';

function lazyImportWithRefresh(importer, key) {
    return lazy(async () => {
        try {
            const module = await importer();

            if (typeof window !== 'undefined') {
                window.sessionStorage.removeItem(`vertexexam.lazy-retry.${key}`);
            }

            return module;
        } catch (error) {
            const message = String(error?.message || '');
            const isChunkLoadFailure = /Failed to fetch dynamically imported module|Importing a module script failed|error loading dynamically imported module/i.test(message);

            if (isChunkLoadFailure && typeof window !== 'undefined') {
                const storageKey = `vertexexam.lazy-retry.${key}`;
                const alreadyRetried = window.sessionStorage.getItem(storageKey) === '1';

                if (!alreadyRetried) {
                    window.sessionStorage.setItem(storageKey, '1');
                    window.location.reload();

                    return new Promise(() => {});
                }
            }

            throw error;
        }
    });
}

const LazyCommunityPage = lazyImportWithRefresh(() => import('../routes/CommunityPage'), 'community');
const LazyMockPage = lazyImportWithRefresh(() => import('../routes/MockPage'), 'mock');
const LazyPracticePage = lazyImportWithRefresh(() => import('../routes/PracticePage'), 'practice');
const LazyProfilePage = lazyImportWithRefresh(() => import('../routes/ProfilePage'), 'profile');
const LazyRevisionPage = lazyImportWithRefresh(() => import('../routes/RevisionPage'), 'revision');

const navItems = [
    { path: '/', label: 'Home', icon: Home },
    { path: '/practice', label: 'Mentor', icon: BookOpen },
    { path: '/mock', label: 'Mock', icon: ClipboardCheck },
    { path: '/community', label: 'Community', icon: UsersRound },
    { path: '/profile', label: 'Profile', icon: UserRound },
];

const homeBannerCards = [];

const homeExamCategories = [];

const practiceModes = [
    ['subject', 'Subject Wise Practice', 'Precision drilling for one subject', BookOpen],
    ['topic', 'Topic Wise Practice', 'Deep focus on a chosen chapter', Layers3],
    ['weak_subject', 'Weak Subject Practice', 'Recover your lowest accuracy zone', Target],
    ['mixed', 'Mixed Practice', 'Balanced speed + accuracy session', Sparkles],
    ['timed', 'Timed Practice', 'Exam tempo with a ticking clock', TimerReset],
    ['pyq', 'PYQ Practice', 'Previous year pattern recognition', History],
];

const revisionCategories = [
    ['Wrong Questions', 'wrong_question'],
    ['Bookmarked', 'bookmark'],
    ['Skipped', 'skipped'],
    ['Due Revision', 'due'],
    ['Mock Errors', 'mock_error'],
];
const mockQuestionReportOptions = [
    ['wrong_question', 'Wrong Question'],
    ['formatting_issue', 'Formatting Issue'],
    ['image_not_visible', 'Image Not Visible'],
    ['other', 'Other'],
];

const mockOverviewAttempts = [];

const fullMockCards = [];

const subjectMockGroups = {};

const topicMockGroups = {};

const pyqMockCards = [];
const viniSessionStorageKey = 'vertexexam.vini.session_id';
const defaultStudentBranding = {
    website_name: 'Vertex Exam',
    app_name: 'Vertex Exam',
    website_logo_url: null,
    app_logo_url: null,
    favicon_url: null,
};

const mentorMiniCards = [];

const mentorSubjectCards = [];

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
const studentAppBaseName = (() => {
    if (typeof window === 'undefined') {
        return '/app';
    }

    const currentPath = `${window.location.pathname || '/app'}`;
    const match = currentPath.match(/^(.*\/app)(?:\/.*)?$/);

    return match?.[1] || '/app';
})();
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

const communitySkeletonItems = Array.from({ length: 5 }, (_, index) => ({ id: `skeleton-${index}` }));

function applyOptimisticMockAnswer(attempt, payload) {
    if (!attempt?.answers?.length) {
        return attempt;
    }

    const answers = attempt.answers.map((answer) => {
        if (answer.id !== payload.answer_id) {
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

function applyMockAnswerDelta(currentAttempt, payload = {}) {
    if (!currentAttempt) {
        return currentAttempt;
    }

    const attemptDelta = payload?.attempt || {};
    const answerDelta = payload?.answer || null;

    return {
        ...currentAttempt,
        ...attemptDelta,
        answers: Array.isArray(currentAttempt.answers)
            ? currentAttempt.answers.map((answer) => (
                answerDelta && Number(answer.id) === Number(answerDelta.id)
                    ? { ...answer, ...answerDelta }
                    : answer
            ))
            : currentAttempt.answers,
    };
}

function getApiErrorStatus(error) {
    return Number(error?.response?.status || 0);
}

function getApiErrorRedirect(error) {
    return `${error?.response?.data?.redirect || ''}`.trim();
}

function getApiErrorMessage(error, fallback = 'Something went wrong.') {
    return error?.response?.data?.message
        || error?.response?.data?.errors?.attempt?.[0]
        || error?.message
        || fallback;
}

function isMockSessionRecoveryError(error) {
    return [401, 409].includes(getApiErrorStatus(error)) || getApiErrorRedirect(error) !== '';
}

function recoverMockSessionFailure(error) {
    const redirect = getApiErrorRedirect(error);

    if (typeof window === 'undefined') {
        return;
    }

    if (redirect) {
        window.location.assign(redirect);
        return;
    }

    if (getApiErrorStatus(error) === 401) {
        window.location.reload();
    }
}

function applyOptimisticPracticeAnswer(session, payload) {
    if (!session?.session_questions?.length) {
        return session;
    }

    const sessionQuestions = session.session_questions.map((sessionQuestion) => {
        if (sessionQuestion.id !== payload.session_question_id) {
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

function applyPracticeAnswerDelta(currentSession, payload = {}) {
    if (!currentSession) {
        return currentSession;
    }

    const sessionDelta = payload?.session || {};
    const questionDelta = payload?.question || null;

    return {
        ...currentSession,
        ...sessionDelta,
        session_questions: Array.isArray(currentSession.session_questions)
            ? currentSession.session_questions.map((item) => (
                questionDelta && Number(item.id) === Number(questionDelta.id)
                    ? { ...item, ...questionDelta }
                    : item
            ))
            : currentSession.session_questions,
    };
}

function appendClientAssetVersion(url, version = Date.now()) {
    if (!url) {
        return '';
    }

    const separator = url.includes('?') ? '&' : '?';
    return `${url}${separator}refresh=${version}`;
}

function normalizeProfilePhoneValue(phone, countryCode = '+91') {
    const rawPhone = `${phone || ''}`.trim();
    let digits = rawPhone.replace(/\D+/g, '');
    const countryDigits = `${countryCode || '+91'}`.replace(/\D+/g, '');

    if (!digits) {
        return '';
    }

    if (rawPhone.startsWith('+')) {
        return digits;
    }

    if (digits.startsWith('00')) {
        digits = digits.slice(2);
    }

    if (countryDigits && digits.startsWith(countryDigits) && digits.length > countryDigits.length + 6) {
        return digits;
    }

    const localDigits = digits.replace(/^0+/, '');

    if (!localDigits) {
        return '';
    }

    return countryDigits ? `${countryDigits}${localDigits}` : localDigits;
}

function normalizeNotificationItem(notification = {}) {
    return {
        id: notification?.id,
        title: notification?.title || 'Notification',
        body: notification?.body || '',
        type: notification?.type || 'info',
        action_url: notification?.action_url || '',
        is_read: Boolean(notification?.is_read),
        published_at: notification?.published_at || null,
    };
}

function normalizeNotificationFeed(items = []) {
    return Array.isArray(items)
        ? items
            .map((item) => normalizeNotificationItem(item))
            .filter((item) => item.id !== undefined && item.id !== null)
        : [];
}

function mergeNotificationFeed(current = [], incoming = []) {
    const merged = new Map();

    [...incoming, ...current].forEach((item) => {
        const normalized = normalizeNotificationItem(item);
        if (normalized.id === undefined || normalized.id === null) {
            return;
        }

        merged.set(String(normalized.id), normalized);
    });

    return Array.from(merged.values()).sort((left, right) => {
        const leftTime = left.published_at ? new Date(left.published_at).getTime() : 0;
        const rightTime = right.published_at ? new Date(right.published_at).getTime() : 0;
        if (leftTime !== rightTime) {
            return rightTime - leftTime;
        }

        return Number(right.id || 0) - Number(left.id || 0);
    });
}

function countUnreadNotifications(items = []) {
    return normalizeNotificationFeed(items).filter((item) => !item.is_read).length;
}

function getStudentBrandingSeed() {
    if (typeof window === 'undefined') {
        return defaultStudentBranding;
    }

    return {
        ...defaultStudentBranding,
        ...(window.__VERTEX_STUDENT_BRANDING__ || {}),
    };
}

function StudentBootstrapLoader({ branding = defaultStudentBranding }) {
    const logoUrl = branding?.app_logo_url || branding?.website_logo_url || branding?.favicon_url || null;
    const brandName = `${branding?.website_name || branding?.app_name || 'Vertex Exam'}`.trim() || 'Vertex Exam';

    return (
        <div className="student-shell">
            <div className="relative flex min-h-screen items-center justify-center overflow-hidden px-6 py-10">
                <div className="absolute inset-0 bg-[radial-gradient(circle_at_top,rgba(124,58,237,0.22),transparent_30%),linear-gradient(180deg,#040814_0%,#0b1120_52%,#111827_100%)]" />
                <div className="absolute left-1/2 top-[22%] h-48 w-48 -translate-x-1/2 rounded-full bg-violet-500/20 blur-3xl" />
                <div className="relative z-10 flex w-full max-w-sm flex-col items-center text-center">
                    <h1 className="max-w-[16rem] text-[2rem] font-semibold leading-tight text-white">
                        Your Personal AI Teacher is Loading
                    </h1>
                    <div className="mt-6 h-5 w-5 animate-spin rounded-full border-2 border-white/15 border-t-violet-300" />
                    <div className="mt-9 flex flex-col items-center">
                        {logoUrl ? (
                            <img src={logoUrl} alt={`${brandName} logo`} className="h-24 w-24 rounded-[28px] bg-white object-contain p-1 shadow-[0_16px_50px_rgba(76,29,149,0.35)]" />
                        ) : (
                            <div className="flex h-24 w-24 items-center justify-center rounded-[28px] bg-white/10 text-3xl font-bold text-white shadow-[0_16px_50px_rgba(76,29,149,0.35)]">
                                {brandName.slice(0, 1).toUpperCase()}
                            </div>
                        )}
                        <p className="mt-4 text-base font-semibold uppercase tracking-[0.16em] text-white/92">{brandName}</p>
                    </div>
                </div>
            </div>
        </div>
    );
}

function StudentAppRoutes({
    bootstrap,
    busy,
    aiMockGenerating = false,
    theme = 'light',
    onToggleTheme,
    onCoachAction,
    onMockCardAction,
    onAction,
    onSetPracticeSession,
    onSetMockAttempt,
    onSetMockSubmittedView,
    onOpenMockIntro,
    onSetMockIntroError,
    onShowNotice,
    onOpenUpgrade,
    onOpenVini,
    onOpenNotifications,
    notificationUnreadCount = 0,
    onOpenSubmittedAttempt,
    onGenerateAiMock,
    onResumeMockAttempt,
    onReattemptMock,
    startPracticeRequest,
    startMockRequest,
    loadSessionRequest,
    community,
    onRefreshBootstrap,
    onUpdateProfile,
    onVerifyProfileUpdate,
    onResendProfileUpdateOtp,
    onUpdateStudentPassword,
    onRequestAccountDeletion,
    onWithdrawAccountDeletionRequest,
    onLogoutStudent,
}) {
    const navigate = useNavigate();

    return (
        <Routes>
            <Route path="/" element={
                <HomePage
                    bootstrap={bootstrap}
                    navigate={navigate}
                    onCoachAction={onCoachAction}
                    onMockCardAction={onMockCardAction}
                    onStartPractice={(payload) => onAction(async () => onSetPracticeSession(await startPracticeRequest(payload)))}
                    onStartMockId={(mockId) => onAction(async () => {
                        onSetMockSubmittedView('result');
                        onSetMockAttempt(await startMockRequest(mockId));
                    })}
                    theme={theme}
                    onToggleTheme={onToggleTheme}
                    onShowNotice={onShowNotice}
                    onOpenVini={onOpenVini}
                    onOpenNotifications={onOpenNotifications}
                    notificationUnreadCount={notificationUnreadCount}
                />
            } />
            <Route path="/practice" element={
                <Suspense fallback={<StudentRouteLoader title="Loading mentor..." />}>
                    <LazyPracticePage
                        bootstrap={bootstrap}
                        busy={busy}
                        theme={theme}
                        onToggleTheme={onToggleTheme}
                        onStart={(payload) => onAction(async () => onSetPracticeSession(await startPracticeRequest(payload)))}
                        onStartDiagnostic={() => {
                            const diagnosticItem = bootstrap?.ui?.trial_experience?.diagnostic_card || null;

                            if (diagnosticItem) {
                                onMockCardAction(diagnosticItem);
                                return;
                            }

                            navigate('/mock?view=full');
                        }}
                        onOpenUpgrade={(notice) => onOpenUpgrade(notice)}
                        onOpenVini={onOpenVini}
                        onResume={() => bootstrap.ongoing_session && onAction(async () => onSetPracticeSession(await loadSessionRequest(bootstrap.ongoing_session.id)))}
                        onOpenNotifications={onOpenNotifications}
                        notificationUnreadCount={notificationUnreadCount}
                    />
                </Suspense>
            } />
            <Route path="/mock" element={
                <Suspense fallback={<StudentRouteLoader title="Loading mock center..." />}>
                    <LazyMockPage
                        bootstrap={bootstrap}
                        busy={busy}
                        aiMockGenerating={aiMockGenerating}
                        theme={theme}
                        onToggleTheme={onToggleTheme}
                        onStart={(item) => onOpenMockIntro(item)}
                        onResumeMock={(attemptId) => onResumeMockAttempt(attemptId)}
                        onOpenSubmittedAttempt={onOpenSubmittedAttempt}
                        onStartPractice={(payload) => onAction(async () => onSetPracticeSession(await startPracticeRequest(payload)))}
                        onOpenUpgrade={(notice) => onOpenUpgrade(notice)}
                        onReattemptMock={(item) => {
                            if (!item?.payload?.mock_id) {
                                return;
                            }
                            if (item?.can_reattempt === false) {
                                onShowNotice('This mock already has 2 submitted attempts. Review Attempt 1 and Attempt 2 from the result screen.');
                                return;
                            }
                            onSetMockSubmittedView('result');
                            onSetMockAttempt(null);
                            onSetMockIntroError('');
                            onOpenMockIntro({
                                ...item,
                                action_type: 'mock',
                            });
                        }}
                        onGenerateAiMock={onGenerateAiMock}
                        onOpenNotifications={onOpenNotifications}
                        notificationUnreadCount={notificationUnreadCount}
                    />
                </Suspense>
            } />
            <Route path="/revision" element={
                <Suspense fallback={<StudentRouteLoader title="Loading revision queue..." />}>
                    <LazyRevisionPage
                        bootstrap={bootstrap}
                        busy={busy}
                        onStartRevision={(questionIds) => onAction(async () => onSetPracticeSession(await startPracticeRequest({
                            exam_id: bootstrap.catalog.exam_id,
                            mode: 'revision',
                            question_ids: questionIds,
                            question_count: questionIds.length,
                        })))}
                    />
                </Suspense>
            } />
            <Route path="/community" element={
                <Suspense fallback={<StudentRouteLoader title="Loading community..." />}>
                    <LazyCommunityPage
                        community={community}
                        bootstrap={bootstrap}
                        theme={theme}
                        onToggleTheme={onToggleTheme}
                        onOpenUpgrade={(notice) => onOpenUpgrade(notice)}
                        onOpenNotifications={onOpenNotifications}
                        notificationUnreadCount={notificationUnreadCount}
                    />
                </Suspense>
            } />
            <Route path="/progress" element={
                <Suspense fallback={<StudentRouteLoader title="Loading community..." />}>
                    <LazyCommunityPage
                        community={community}
                        bootstrap={bootstrap}
                        theme={theme}
                        onToggleTheme={onToggleTheme}
                        onOpenUpgrade={(notice) => onOpenUpgrade(notice)}
                        onOpenNotifications={onOpenNotifications}
                        notificationUnreadCount={notificationUnreadCount}
                    />
                </Suspense>
            } />
            <Route path="/profile" element={
                <Suspense fallback={<StudentRouteLoader title="Loading profile..." />}>
                    <LazyProfilePage
                        bootstrap={bootstrap}
                        busy={busy}
                        theme={theme}
                        onToggleTheme={onToggleTheme}
                        onOpenUpgrade={(notice) => onOpenUpgrade(notice)}
                        onSave={async (payload, options = {}) => {
                            const response = await onUpdateProfile(payload, {
                                onUploadProgress: options.onProgress,
                            });

                            if (response?.status === 'saved') {
                                const refreshed = await onRefreshBootstrap(true);
                                return {
                                    ...response,
                                    bootstrap: refreshed,
                                };
                            }

                            return response;
                        }}
                        onVerifyProfileUpdate={async (payload) => {
                            await onVerifyProfileUpdate(payload);
                            const refreshed = await onRefreshBootstrap(true);
                            return {
                                message: 'Profile updated successfully.',
                                bootstrap: refreshed,
                            };
                        }}
                        onResendProfileUpdateOtp={async (payload) => {
                            return onResendProfileUpdateOtp(payload);
                        }}
                        onChangePassword={async (payload) => {
                            await onUpdateStudentPassword(payload);
                        }}
                        onRequestAccountDeletion={async (payload) => {
                            const response = await onRequestAccountDeletion(payload);
                            await onRefreshBootstrap(true);
                            return response;
                        }}
                        onWithdrawAccountDeletion={async () => {
                            const response = await onWithdrawAccountDeletionRequest();
                            await onRefreshBootstrap(true);
                            return response;
                        }}
                        onLogout={async () => {
                            await onLogoutStudent();
                            window.location.href = '/';
                        }}
                        onOpenNotifications={onOpenNotifications}
                        notificationUnreadCount={notificationUnreadCount}
                    />
                </Suspense>
            } />
        </Routes>
    );
}

function StudentApp() {
    "use no memo";

    const brandingSeed = useMemo(() => getStudentBrandingSeed(), []);
    const initialBootstrapSnapshotRef = useRef(null);
    if (initialBootstrapSnapshotRef.current === null) {
        initialBootstrapSnapshotRef.current = getCachedBootstrapSnapshot({ includeExpired: true });
    }

    const [bootstrap, setBootstrap] = useState(() => initialBootstrapSnapshotRef.current?.data || null);
    const [busy, setBusy] = useState(false);
    const [isAiMockGenerating, setIsAiMockGenerating] = useState(false);
    const [notice, setNotice] = useState('');
    const [practiceSession, setPracticeSession] = useState(null);
    const [mockAttempt, setMockAttempt] = useState(null);
    const [mockSubmittedView, setMockSubmittedView] = useState('result');
    const practiceSessionRef = useRef(null);
    const mockAttemptRef = useRef(null);
    const mockSaveQueueRef = useRef(Promise.resolve());
    const aiMockGenerationInFlightRef = useRef(false);
    const [theme, setTheme] = useState(() => {
        if (typeof window !== 'undefined') {
            const saved = localStorage.getItem('theme');
            return saved || 'light';
        }
        return 'light';
    });

    useEffect(() => {
        localStorage.setItem('theme', theme);
        document.documentElement.setAttribute('data-theme', theme);
        document.body.setAttribute('data-theme', theme);
    }, [theme]);

    useEffect(() => {
        practiceSessionRef.current = practiceSession;
    }, [practiceSession]);

    useEffect(() => {
        mockAttemptRef.current = mockAttempt;
    }, [mockAttempt]);

    const refreshBootstrap = async (force = false, options = {}) => {
        const data = await loadBootstrap({
            force,
            signal: options.signal,
            allowStaleOnError: options.allowStaleOnError,
            onPartial(partialBootstrap) {
                setBootstrap(partialBootstrap);
            },
        });
        setBootstrap(data);
        return data;
    };

    useEffect(() => {
        const controller = new AbortController();
        const hasCachedBootstrap = Boolean(initialBootstrapSnapshotRef.current?.data);

        refreshBootstrap(hasCachedBootstrap, {
            signal: controller.signal,
            allowStaleOnError: hasCachedBootstrap,
        }).catch((error) => {
            if (isAbortLikeError(error)) {
                return;
            }

            setNotice((current) => current || 'Dashboard data could not be loaded.');
        });

        return () => controller.abort();
    }, []);

    const handleAction = async (runner) => {
        setBusy(true);
        try {
            await runner();
            await refreshBootstrap(true);
        } catch (error) {
            setNotice(error?.response?.data?.message || error?.response?.data?.errors?.plan?.[0] || 'Something went wrong.');
        } finally {
            setBusy(false);
        }
    };

    const handleGenerateAiMock = async (payload = {}) => {
        if (aiMockGenerationInFlightRef.current) {
            return;
        }

        aiMockGenerationInFlightRef.current = true;
        setIsAiMockGenerating(true);

        try {
            const response = await generateAiMock(payload);
            await refreshBootstrap(true);
            setNotice(response?.message || 'AI mock generated successfully.');
        } catch (error) {
            setNotice(error?.response?.data?.message || error?.message || 'AI mock could not be generated right now.');
        } finally {
            aiMockGenerationInFlightRef.current = false;
            setIsAiMockGenerating(false);
        }
    };

    const handlePracticeAnswer = async (payload) => {
        const previousSession = practiceSessionRef.current;
        const sessionId = previousSession?.id;
        const currentSessionQuestion = previousSession?.session_questions?.find((item) => item.id === payload.session_question_id);

        if (! sessionId) {
            return previousSession;
        }

        const versionedPayload = {
            ...payload,
            operation_id: createUuid(),
            expected_version: Number(currentSessionQuestion?.version || 0),
        };

        setBusy(true);
        setPracticeSession((current) => current?.id === sessionId
            ? applyOptimisticPracticeAnswer(current, versionedPayload)
            : current
        );

        try {
            const syncedSession = await answerPractice(sessionId, versionedPayload);

            setPracticeSession((current) => current?.id === sessionId
                ? applyPracticeAnswerDelta(current, syncedSession)
                : current
            );

            return syncedSession;
        } catch (error) {
            if (error?.response?.status === 409 && error?.response?.data) {
                setPracticeSession((current) => current?.id === sessionId
                    ? applyPracticeAnswerDelta(current, error.response.data)
                    : current
                );
                setNotice(error?.response?.data?.message || 'Practice answer state was refreshed from the server.');
                return error.response.data;
            }

            setPracticeSession((current) => current?.id === sessionId
                ? previousSession
                : current
            );

            setNotice(
                error?.response?.data?.message
                || error?.response?.data?.errors?.questions?.[0]
                || 'Practice answer could not be saved.'
            );

            throw error;
        } finally {
            setBusy(false);
        }
    };

    const queueMockSave = (runner) => {
        mockSaveQueueRef.current = mockSaveQueueRef.current
            .catch(() => null)
            .then(runner);

        return mockSaveQueueRef.current;
    };

    const handleMockAnswer = (payload) => {
        const attemptId = mockAttemptRef.current?.id;
        const previousAttempt = mockAttemptRef.current;
        const currentAnswer = previousAttempt?.answers?.find((item) => item.id === payload.answer_id);

        if (!attemptId) {
            return Promise.resolve(previousAttempt);
        }

        const versionedPayload = {
            ...payload,
            operation_id: createUuid(),
            expected_version: Number(currentAnswer?.version || 0),
        };

        setMockAttempt((current) => current?.id === attemptId ? applyOptimisticMockAnswer(current, versionedPayload) : current);

        return queueMockSave(async () => {
            try {
                const syncedAttempt = await answerMock(attemptId, versionedPayload);
                setMockAttempt((current) => current?.id === attemptId ? applyMockAnswerDelta(current, syncedAttempt) : current);

                if (syncedAttempt?.status === 'submitted') {
                    refreshBootstrap(true).catch(() => null);
                }

                return syncedAttempt;
            } catch (error) {
                if (error?.response?.status === 409 && error?.response?.data) {
                    setMockAttempt((current) => current?.id === attemptId ? applyMockAnswerDelta(current, error.response.data) : current);
                    setNotice(getApiErrorMessage(error, 'Mock answer state was refreshed from the server.'));
                    return error.response.data;
                }

                setNotice(getApiErrorMessage(error, 'Mock answer could not be saved. Resyncing the test.'));

                if (isMockSessionRecoveryError(error)) {
                    setMockAttempt((current) => current?.id === attemptId ? previousAttempt : current);
                    recoverMockSessionFailure(error);
                    return previousAttempt;
                }

                try {
                    const restoredAttempt = await loadMockAttempt(attemptId);
                    setMockAttempt((current) => current?.id === attemptId ? restoredAttempt : current);
                    return restoredAttempt;
                } catch (restoreError) {
                    if (isMockSessionRecoveryError(restoreError)) {
                        setNotice(getApiErrorMessage(restoreError, 'Your session changed before this answer could be saved.'));
                        recoverMockSessionFailure(restoreError);
                    }

                    setMockAttempt((current) => current?.id === attemptId ? previousAttempt : current);
                    return previousAttempt;
                }
            }
        });
    };

    const openSubmittedMockAttempt = async (view, attemptId) => {
        if (!attemptId) {
            return;
        }

        setBusy(true);
        try {
            setMockSubmittedView(view || 'result');
            setMockAttempt(await loadMockAttempt(attemptId));
        } catch (error) {
            setNotice(error?.response?.data?.message || 'Completed mock could not be opened.');
        } finally {
            setBusy(false);
        }
    };

    if (!bootstrap) {
        return <StudentBootstrapLoader branding={brandingSeed} />;
    }

    return (
        <BrowserRouter basename={studentAppBaseName}>
            <AppScaffold
                bootstrap={bootstrap}
                busy={busy}
                aiMockGenerating={isAiMockGenerating}
                notice={notice}
                setNotice={setNotice}
                practiceSession={practiceSession}
                setPracticeSession={setPracticeSession}
                onPracticeAnswer={handlePracticeAnswer}
                mockAttempt={mockAttempt}
                setMockAttempt={setMockAttempt}
                mockSubmittedView={mockSubmittedView}
                setMockSubmittedView={setMockSubmittedView}
                onMockAnswer={handleMockAnswer}
                onOpenSubmittedAttempt={openSubmittedMockAttempt}
                onRefresh={refreshBootstrap}
                onAction={handleAction}
                onGenerateAiMock={handleGenerateAiMock}
                theme={theme}
                onToggleTheme={() => setTheme((current) => current === 'light' ? 'dark' : 'light')}
            />
        </BrowserRouter>
    );
}

function StudentRouteLoader({ title = 'Loading...' }) {
    return (
        <div className="student-page">
            <div className="student-page__content student-page__content--reading">
                <div className="student-card student-card--form">
                    <p className="text-sm font-semibold" style={{ color: 'var(--text-strong)' }}>{title}</p>
                    <p className="mt-2 text-sm" style={{ color: 'var(--text-soft)' }}>Please wait while this section loads.</p>
                </div>
            </div>
        </div>
    );
}

function isAbortLikeError(error) {
    return error?.code === 'ERR_CANCELED'
        || error?.name === 'AbortError'
        || /aborted|canceled/i.test(`${error?.message || ''}`);
}

function useCommunityStore(setNotice) {
    const emptyComposerState = {
        title: '',
        description: '',
        tags: [],
        image: null,
        imagePreview: '',
        existingImageUrl: '',
        removeImage: false,
        tagSearch: '',
    };
    const emptyReplyDraft = {
        text: '',
        image: null,
        imagePreview: '',
        existingImageUrl: '',
        removeImage: false,
    };
    const [items, setItems] = useState([]);
    const [pagination, setPagination] = useState({ currentPage: 1, nextPage: 1, hasMore: true, limit: 10 });
    const [loading, setLoading] = useState(true);
    const [loadingMore, setLoadingMore] = useState(false);
    const [error, setError] = useState('');
    const [query, setQuery] = useState('');
    const [debouncedQuery, setDebouncedQuery] = useState('');
    const [filter, setFilter] = useState('all');
    const [showSearch, setShowSearch] = useState(false);
    const [showFilters, setShowFilters] = useState(false);
    const [composerOpen, setComposerOpen] = useState(false);
    const [composerBusy, setComposerBusy] = useState(false);
    const [composer, setComposer] = useState(emptyComposerState);
    const [thread, setThread] = useState(null);
    const [threadLoading, setThreadLoading] = useState(false);
    const [threadSort, setThreadSort] = useState('top');
    const [replyDraft, setReplyDraft] = useState(emptyReplyDraft);
    const [replyBusy, setReplyBusy] = useState(false);
    const [editingDoubtId, setEditingDoubtId] = useState(null);
    const [editingReplyId, setEditingReplyId] = useState(null);
    const feedAbortControllerRef = useRef(null);
    const threadAbortControllerRef = useRef(null);

    useEffect(() => {
        const timeout = setTimeout(() => setDebouncedQuery(query.trim()), 300);
        return () => clearTimeout(timeout);
    }, [query]);

    useEffect(() => () => {
        feedAbortControllerRef.current?.abort();
        threadAbortControllerRef.current?.abort();
    }, []);

    const fetchFeed = async ({ page = 1, append = false } = {}) => {
        const loader = append ? setLoadingMore : setLoading;
        feedAbortControllerRef.current?.abort();
        const controller = new AbortController();
        feedAbortControllerRef.current = controller;

        loader(true);
        setError('');

        try {
            const data = await loadDoubts({
                page,
                limit: 10,
                q: debouncedQuery || undefined,
                filter,
                signal: controller.signal,
            });

            if (controller.signal.aborted) {
                return;
            }

            setItems((current) => append ? [...current, ...data.data] : data.data);
            setPagination(data.pagination);
        } catch (error) {
            if (isAbortLikeError(error)) {
                return;
            }
            setError(error?.response?.data?.message || error.message || 'Unable to load community feed.');
        } finally {
            if (feedAbortControllerRef.current === controller) {
                feedAbortControllerRef.current = null;
                loader(false);
            }
        }
    };

    useEffect(() => {
        fetchFeed({ page: 1, append: false });
    }, [debouncedQuery, filter]);

    const loadMore = () => {
        if (loading || loadingMore || !pagination.hasMore || !pagination.nextPage) {
            return;
        }

        fetchFeed({ page: pagination.nextPage, append: true });
    };

    const updateFeedItem = (doubtId, mutator) => {
        setItems((current) => current.map((item) => item.id === String(doubtId) ? mutator(item) : item));
    };

    const replaceTempItem = (tempId, replacement) => {
        setItems((current) => current.map((item) => item.id === tempId ? replacement : item));
    };

    const openThread = async (doubtId, sort = threadSort) => {
        threadAbortControllerRef.current?.abort();
        const controller = new AbortController();
        threadAbortControllerRef.current = controller;

        setThreadLoading(true);
        try {
            const data = await loadDoubtThread(doubtId, {
                sort,
                signal: controller.signal,
            });

            if (controller.signal.aborted) {
                return;
            }

            setThread({
                doubt: data.doubt,
                replies: data.replies,
            });
            setThreadSort(data.sort || sort);
        } catch (error) {
            if (isAbortLikeError(error)) {
                return;
            }
            setNotice(error?.response?.data?.message || error.message || 'Unable to open this doubt.');
        } finally {
            if (threadAbortControllerRef.current === controller) {
                threadAbortControllerRef.current = null;
                setThreadLoading(false);
            }
        }
    };

    const closeThread = () => {
        threadAbortControllerRef.current?.abort();
        threadAbortControllerRef.current = null;
        setThread(null);
        setReplyDraft(emptyReplyDraft);
        setEditingReplyId(null);
        setThreadSort('top');
    };

    const resetComposer = () => {
        setComposer(emptyComposerState);
        setEditingDoubtId(null);
    };

    const closeComposer = () => {
        setComposerOpen(false);
        resetComposer();
    };

    const startEditDoubt = (doubt) => {
        setEditingDoubtId(String(doubt.id));
        setComposer({
            title: doubt.title || '',
            description: doubt.description || '',
            tags: Array.isArray(doubt.tags) ? doubt.tags : [],
            image: null,
            imagePreview: doubt.imageUrl || '',
            existingImageUrl: doubt.imageUrl || '',
            removeImage: false,
            tagSearch: '',
        });
        setComposerOpen(true);
    };

    const startEditReply = (reply) => {
        setEditingReplyId(String(reply.id));
        setReplyDraft({
            text: reply.text || '',
            image: null,
            imagePreview: reply.imageUrl || '',
            existingImageUrl: reply.imageUrl || '',
            removeImage: false,
        });
    };
    const cancelReplyEdit = () => {
        setEditingReplyId(null);
        setReplyDraft(emptyReplyDraft);
    };

    const toggleVote = async ({ doubtId = null, replyId = null, voteType = 'upvote' }) => {
        const feedTargetId = doubtId ? String(doubtId) : thread?.doubt?.id;
        let previousDoubt = null;
        let previousReply = null;
        const isUpvote = voteType === 'upvote';

        if (doubtId) {
            updateFeedItem(doubtId, (item) => {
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

            setThread((current) => {
                if (!current || current.doubt.id !== String(doubtId)) {
                    return current;
                }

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
            setThread((current) => {
                if (!current) return current;

                return {
                    ...current,
                    replies: current.replies.map((reply) => {
                        if (reply.id !== String(replyId)) {
                            return reply;
                        }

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
            const data = await (isUpvote ? toggleCommunityUpvote : toggleCommunityDownvote)({
                doubt_id: doubtId || undefined,
                reply_id: replyId || undefined,
            });

            if (data.targetType === 'doubt' && feedTargetId) {
                updateFeedItem(feedTargetId, (item) => ({
                    ...item,
                    hasUpvoted: data.hasUpvoted,
                    hasDownvoted: data.hasDownvoted,
                    upvotesCount: data.upvotesCount,
                    downvotesCount: data.downvotesCount,
                }));

                setThread((current) => current?.doubt?.id === feedTargetId ? {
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
                setThread((current) => current ? {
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
                updateFeedItem(previousDoubt.id, () => previousDoubt);
                setThread((current) => current?.doubt?.id === previousDoubt.id ? {
                    ...current,
                    doubt: previousDoubt,
                } : current);
            }

            if (previousReply) {
                setThread((current) => current ? {
                    ...current,
                    replies: current.replies.map((reply) => reply.id === previousReply.id ? previousReply : reply),
                } : current);
            }

            setNotice(error?.response?.data?.message || error.message || 'Unable to update vote.');
        }
    };

    const toggleUpvote = (payload) => toggleVote({ ...payload, voteType: 'upvote' });
    const toggleDownvote = (payload) => toggleVote({ ...payload, voteType: 'downvote' });

    const toggleSolvedState = async (doubtId) => {
        let previous = null;

        updateFeedItem(doubtId, (item) => {
            previous = item;
            return {
                ...item,
                isSolved: !item.isSolved,
            };
        });

        setThread((current) => {
            if (!current || current.doubt.id !== String(doubtId)) {
                return current;
            }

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
            const data = await toggleSolved(doubtId);
            updateFeedItem(doubtId, () => data.doubt);
            setThread((current) => current?.doubt?.id === String(doubtId) ? {
                ...current,
                doubt: data.doubt,
            } : current);
        } catch (error) {
            if (previous) {
                updateFeedItem(previous.id, () => previous);
                setThread((current) => current?.doubt?.id === previous.id ? {
                    ...current,
                    doubt: previous,
                } : current);
            }
            setNotice(error?.response?.data?.message || error.message || 'Unable to update solved status.');
        }
    };

    const removeDoubt = async (doubtId) => {
        const confirmed = window.confirm('Delete this post? This action cannot be undone.');
        if (!confirmed) {
            return;
        }

        try {
            await deleteDoubt(doubtId);
            setItems((current) => current.filter((item) => item.id !== String(doubtId)));
            setThread((current) => current?.doubt?.id === String(doubtId) ? null : current);
            setReplyDraft(emptyReplyDraft);
            setEditingReplyId(null);
            setNotice('Post deleted.');
        } catch (error) {
            setNotice(error?.response?.data?.message || error.message || 'Unable to delete post.');
        }
    };

    const removeReply = async (replyId) => {
        const confirmed = window.confirm('Delete this reply? This action cannot be undone.');
        if (!confirmed) {
            return;
        }

        const currentDoubtId = thread?.doubt?.id || null;

        try {
            await deleteReply(replyId);
            setThread((current) => current ? {
                ...current,
                replies: current.replies.filter((reply) => reply.id !== String(replyId)),
            } : current);
            if (currentDoubtId) {
                updateFeedItem(currentDoubtId, (item) => ({
                    ...item,
                    repliesCount: Math.max(0, Number(item.repliesCount || 0) - 1),
                }));
            }
            if (editingReplyId === String(replyId)) {
                setReplyDraft(emptyReplyDraft);
                setEditingReplyId(null);
            }
            setNotice('Reply deleted.');
        } catch (error) {
            setNotice(error?.response?.data?.message || error.message || 'Unable to delete reply.');
        }
    };

    const submitDoubt = async () => {
        if (editingDoubtId) {
            setComposerBusy(true);

            try {
                const payload = new FormData();
                payload.append('title', composer.title.trim());
                payload.append('description', composer.description.trim());
                composer.tags.forEach((tag, index) => payload.append(`tags[${index}]`, tag));
                if (composer.image) {
                    payload.append('image', composer.image);
                } else if (composer.removeImage) {
                    payload.append('remove_image', '1');
                }

                const data = await updateDoubt(editingDoubtId, payload);
                if (data.doubt) {
                    updateFeedItem(editingDoubtId, () => data.doubt);
                }
                setThread((current) => current?.doubt?.id === String(editingDoubtId) ? {
                    ...current,
                    doubt: data.doubt,
                } : current);
                closeComposer();
                setNotice(data.message || 'Post updated.');
            } catch (error) {
                setNotice(error?.response?.data?.message || error.message || 'Unable to update post.');
            } finally {
                setComposerBusy(false);
            }

            return;
        }

        setComposerBusy(true);

        try {
            const payload = new FormData();
            payload.append('title', composer.title.trim());
            payload.append('description', composer.description.trim());
            composer.tags.forEach((tag, index) => payload.append(`tags[${index}]`, tag));
            if (composer.image) {
                payload.append('image', composer.image);
            }

            const data = await createDoubt(payload);
            closeComposer();
            if (data.published) {
                await fetchFeed({ page: 1, append: false });
            }
            setNotice(data.message || 'Post published');
        } catch (error) {
            setNotice(error?.response?.data?.message || error.message || 'Unable to post doubt.');
        } finally {
            setComposerBusy(false);
        }
    };

    const submitReply = async () => {
        if (!thread) return;

        if (editingReplyId) {
            setReplyBusy(true);

            try {
                const payload = new FormData();
                payload.append('text', replyDraft.text.trim());
                if (replyDraft.image) {
                    payload.append('image', replyDraft.image);
                } else if (replyDraft.removeImage) {
                    payload.append('remove_image', '1');
                }

                const data = await updateReply(editingReplyId, payload);
                setThread((current) => current ? {
                    ...current,
                    replies: current.replies.map((reply) => reply.id === String(editingReplyId) ? data.reply : reply),
                } : current);
                setReplyDraft(emptyReplyDraft);
                setEditingReplyId(null);
                setNotice(data.message || 'Reply updated.');
            } catch (error) {
                setNotice(error?.response?.data?.message || error.message || 'Unable to update reply.');
            } finally {
                setReplyBusy(false);
            }

            return;
        }

        setReplyBusy(true);

        try {
            const payload = new FormData();
            payload.append('doubt_id', thread.doubt.id);
            payload.append('text', replyDraft.text.trim());
            if (replyDraft.image) {
                payload.append('image', replyDraft.image);
            }

            const data = await createReply(payload);
            if (data.published && data.reply) {
                setThread((current) => current ? {
                    ...current,
                    replies: [data.reply, ...current.replies],
                } : current);
                updateFeedItem(thread.doubt.id, (item) => ({ ...item, repliesCount: item.repliesCount + 1 }));
            }
            setReplyDraft(emptyReplyDraft);
            setNotice(data.message || 'Reply published');
        } catch (error) {
            setNotice(error?.response?.data?.message || error.message || 'Unable to send reply.');
        } finally {
            setReplyBusy(false);
        }
    };

    return {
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
        composerOpen,
        setComposerOpen,
        closeComposer,
        composer,
        setComposer,
        composerBusy,
        editingDoubtId,
        startEditDoubt,
        thread,
        threadLoading,
        openThread,
        closeThread,
        loadMore,
        retry: () => fetchFeed({ page: 1, append: false }),
        toggleUpvote,
        toggleDownvote,
        toggleSolvedState,
        removeDoubt,
        submitDoubt,
        threadSort,
        setThreadSort,
        replyDraft,
        setReplyDraft,
        replyBusy,
        editingReplyId,
        startEditReply,
        cancelReplyEdit,
        removeReply,
        submitReply,
    };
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

function toFiniteNumber(value, fallback = null) {
    if (value === null || value === undefined || value === '') {
        return fallback;
    }
    const n = Number(value);
    return Number.isFinite(n) ? n : fallback;
}

function clampPercent(value) {
    const n = toFiniteNumber(value, 0);
    return Math.max(0, Math.min(100, Math.round(n)));
}

function clampNumber(value, min = 0, max = 999999) {
    const n = toFiniteNumber(value, min);
    return Math.max(min, Math.min(max, n));
}

function getAttemptScorePercent(attempt) {
    const candidates = [
        attempt?.percentage,
        attempt?.score_percent,
        attempt?.result_percentage,
        attempt?.accuracy_percent,
        attempt?.score,
    ];

    for (const candidate of candidates) {
        if (typeof candidate === 'string' && candidate.includes('%')) {
            const parsed = Number.parseFloat(candidate);
            if (Number.isFinite(parsed)) {
                return clampPercent(parsed);
            }
        }

        const direct = toFiniteNumber(candidate, null);
        if (direct !== null) {
            return clampPercent(direct);
        }
    }

    const score = toFiniteNumber(attempt?.score ?? attempt?.marks_obtained ?? attempt?.obtained_marks, null);
    const total = toFiniteNumber(attempt?.total_marks ?? attempt?.max_marks, null);

    if (score !== null && total && total > 0) {
        return clampPercent((score / total) * 100);
    }

    const correct = toFiniteNumber(attempt?.correct ?? attempt?.correct_count, null);
    const attempted = toFiniteNumber(attempt?.attempted, null);

    if (correct !== null && attempted && attempted > 0) {
        return clampPercent((correct / attempted) * 100);
    }

    const accuracy = toFiniteNumber(attempt?.accuracy, null);
    const hasExplicitScoreEvidence = [
        attempt?.score,
        attempt?.marks_obtained,
        attempt?.obtained_marks,
        attempt?.correct,
        attempt?.correct_count,
        attempt?.wrong_count,
        attempt?.attempted,
    ].some((value) => value !== null && value !== undefined && value !== '');

    if (accuracy !== null && hasExplicitScoreEvidence) {
        return clampPercent(accuracy);
    }

    return null;
}

function getAttemptStatusLabel(scorePercent, delta) {
    if (scorePercent === null) return { label: 'Pending', tone: 'neutral', icon: 'time-outline' };
    if (delta > 2) return { label: 'Improving', tone: 'success', icon: 'trending-up-outline' };
    if (delta < -2) return { label: 'Needs Work', tone: 'danger', icon: 'trending-down-outline' };
    return { label: 'Stable', tone: 'warning', icon: 'remove-outline' };
}

function getAccuracyRingColor(percent) {
    return clampPercent(percent) >= 60 ? '#16A34A' : '#EF4444';
}

function getBackendAttemptStatusLabel(trendOrLabel, payload = null) {
    const trendPayload = payload || (trendOrLabel && typeof trendOrLabel === 'object' ? trendOrLabel : null);

    if (trendPayload?.label) {
        return {
            label: trendPayload.label,
            tone: trendPayload.tone || 'neutral',
            icon: trendPayload.icon || 'remove-outline',
        };
    }

    const normalized = String(trendOrLabel || '').trim().toLowerCase();

    if (normalized === 'improving') {
        return { label: 'Improving', tone: 'success', icon: 'trending-up-outline' };
    }

    if (normalized === 'needs work' || normalized === 'needs focus') {
        return { label: 'Needs Work', tone: 'danger', icon: 'trending-down-outline' };
    }

    if (normalized === 'stable') {
        return { label: 'Stable', tone: 'warning', icon: 'remove-outline' };
    }

    if (normalized === 'building') {
        return { label: 'Building', tone: 'neutral', icon: 'remove-outline' };
    }

    return null;
}

function getInitials(name = '') {
    return name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() || '')
        .join('') || 'VE';
}

function getSafeViniErrorMessage(error) {
    const candidate = error?.response?.data?.message || error?.message || '';
    const text = String(candidate || '').trim();

    if (!text) {
        return 'Vini is unavailable right now. Please try again.';
    }

    const noisySignals = ['sqlstate', 'exception', 'stack trace', 'insert into', 'connection:', '<!doctype', '<html'];
    const lowered = text.toLowerCase();

    if (noisySignals.some((signal) => lowered.includes(signal)) || text.length > 240) {
        return 'Vini is unavailable right now. Please try again.';
    }

    return text;
}

function toViniAssistantMessage(response) {
    const requestId = response?.request_id || `assistant-${Date.now()}`;

    return {
        id: `assistant-${requestId}`,
        role: 'assistant',
        text: response?.message || 'Vini could not answer right now.',
        source: response?.meta?.answer_basis || response?.type || 'unknown',
        requestId,
    };
}

function mergeViniMessages(current, incoming) {
    const existing = new Map(current.map((message) => [message.id, message]));

    for (const message of incoming) {
        if (!message?.id) {
            continue;
        }

        existing.set(message.id, message);
    }

    return Array.from(existing.values());
}

function getActionErrorMessage(error, fallback = 'Something went wrong.') {
    const directMessage = error?.response?.data?.message;
    if (directMessage) {
        return directMessage;
    }

    const errors = error?.response?.data?.errors;
    if (errors && typeof errors === 'object') {
        for (const value of Object.values(errors)) {
            if (Array.isArray(value) && value[0]) {
                return value[0];
            }

            if (typeof value === 'string' && value.trim()) {
                return value;
            }
        }
    }

    return error?.message || fallback;
}

function AppScaffold(props) {
    const location = useLocation();
    const navigate = useNavigate();
    const {
        bootstrap,
        busy,
        notice,
        setNotice,
        practiceSession,
        setPracticeSession,
        onPracticeAnswer,
        mockAttempt,
        setMockAttempt,
        mockSubmittedView,
        setMockSubmittedView,
        onMockAnswer,
        onOpenSubmittedAttempt,
        onAction,
        onRefresh,
        theme,
        onToggleTheme,
        aiMockGenerating = false,
        onGenerateAiMock,
    } = props;
    const community = useCommunityStore(setNotice);
    const [mockIntro, setMockIntro] = useState(null);
    const [mockIntroBusy, setMockIntroBusy] = useState(false);
    const [mockIntroError, setMockIntroError] = useState('');
    const [viniOpen, setViniOpen] = useState(false);
    const [viniDraft, setViniDraft] = useState('');
    const [viniSending, setViniSending] = useState(false);
    const [viniMessages, setViniMessages] = useState([]);
    const [viniSessionId, setViniSessionId] = useState(() => localStorage.getItem(viniSessionStorageKey) || generateViniSessionId());
    const [notificationsVisible, setNotificationsVisible] = useState(false);
    const [notificationFeed, setNotificationFeed] = useState(() => normalizeNotificationFeed(bootstrap.notifications || []));
    const [notificationUnreadCount, setNotificationUnreadCount] = useState(() => Number(bootstrap.notifications_meta?.unread_count || countUnreadNotifications(bootstrap.notifications || [])));
    const [notificationPagination, setNotificationPagination] = useState(() => ({
        hasMore: false,
        nextCursor: null,
        limit: 20,
    }));
    const [notificationLoadingMore, setNotificationLoadingMore] = useState(false);
    const viniRealtimeBufferRef = useRef(new Map());
    const viniRealtimeWaitersRef = useRef(new Map());
    const notificationPollTimerRef = useRef(null);
    const notificationRequestAbortRef = useRef(null);

    useEffect(() => {
        localStorage.setItem(viniSessionStorageKey, viniSessionId);
    }, [viniSessionId]);

    useEffect(() => {
        setNotificationFeed(normalizeNotificationFeed(bootstrap.notifications || []));
        setNotificationUnreadCount(Number(bootstrap.notifications_meta?.unread_count || countUnreadNotifications(bootstrap.notifications || [])));
        setNotificationPagination({
            hasMore: false,
            nextCursor: null,
            limit: 20,
        });
    }, [bootstrap.notifications, bootstrap.notifications_meta?.unread_count]);

    useEffect(() => () => {
        viniRealtimeWaitersRef.current.forEach((waiter) => {
            window.clearTimeout(waiter.timeoutId);
            waiter.reject(new Error('Vini realtime listener closed.'));
        });
        viniRealtimeWaitersRef.current.clear();
        viniRealtimeBufferRef.current.clear();
        if (notificationPollTimerRef.current) {
            window.clearInterval(notificationPollTimerRef.current);
        }
        notificationRequestAbortRef.current?.abort();
    }, []);

    const applyNotificationSnapshot = (payload = {}, options = {}) => {
        const notifications = normalizeNotificationFeed(payload.notifications || []);
        setNotificationFeed((current) => options.append ? [...current, ...notifications] : notifications);
        setNotificationUnreadCount(Number(payload.meta?.unread_count ?? countUnreadNotifications(notifications)));
        setNotificationPagination({
            hasMore: Boolean(payload.meta?.has_more),
            nextCursor: payload.meta?.next_cursor || null,
            limit: Number(payload.meta?.limit || 20),
        });
    };

    const refreshNotifications = async (options = {}) => {
        const {
            append = false,
            cursor = null,
            limit = 20,
        } = options;

        if (!append) {
            notificationRequestAbortRef.current?.abort();
        }

        const controller = new AbortController();
        notificationRequestAbortRef.current = controller;
        const data = await loadNotifications({
            signal: controller.signal,
            cursor,
            limit,
        });

        if (controller.signal.aborted) {
            return null;
        }

        applyNotificationSnapshot(data || {}, { append });

        if (notificationRequestAbortRef.current === controller) {
            notificationRequestAbortRef.current = null;
        }

        return data;
    };

    const openNotifications = async () => {
        setNotificationsVisible(true);

        try {
            await refreshNotifications();
        } catch (error) {
            if (isAbortLikeError(error)) {
                return;
            }
            setNotice(error?.response?.data?.message || error.message || 'Notifications could not be loaded.');
        }
    };

    const loadMoreNotifications = async () => {
        if (!notificationPagination.hasMore || !notificationPagination.nextCursor || notificationLoadingMore) {
            return;
        }

        setNotificationLoadingMore(true);

        try {
            await refreshNotifications({
                append: true,
                cursor: notificationPagination.nextCursor,
                limit: notificationPagination.limit,
            });
        } catch (error) {
            if (!isAbortLikeError(error)) {
                setNotice(error?.response?.data?.message || error.message || 'More notifications could not be loaded.');
            }
        } finally {
            setNotificationLoadingMore(false);
        }
    };

    const closeNotifications = () => setNotificationsVisible(false);

    const markNotificationsRead = async () => {
        if (notificationUnreadCount <= 0) {
            return;
        }

        setNotificationFeed((current) => current.map((item) => ({ ...item, is_read: true })));
        setNotificationUnreadCount(0);

        try {
            await markAllNotificationsRead();
        } catch {
            refreshNotifications().catch(() => null);
        }
    };

    const handleDeleteNotification = async (notification) => {
        if (!notification?.id) {
            return;
        }

        const wasUnread = !notification.is_read;
        setNotificationFeed((current) => current.filter((item) => String(item.id) !== String(notification.id)));
        setNotificationUnreadCount((current) => Math.max(0, current - (wasUnread ? 1 : 0)));

        try {
            const response = await deleteNotification(notification.id);
            if (response?.meta?.unread_count !== undefined) {
                setNotificationUnreadCount(Number(response.meta.unread_count || 0));
            }
        } catch (error) {
            refreshNotifications().catch(() => null);
            setNotice(error?.response?.data?.message || error.message || 'Notification could not be removed.');
        }
    };

    const handleClearNotifications = async () => {
        const previousFeed = notificationFeed;
        const previousUnreadCount = notificationUnreadCount;

        setNotificationFeed([]);
        setNotificationUnreadCount(0);

        try {
            await clearNotifications();
        } catch (error) {
            setNotificationFeed(previousFeed);
            setNotificationUnreadCount(previousUnreadCount);
            setNotice(error?.response?.data?.message || error.message || 'Notifications could not be cleared.');
        }
    };

    const handleOpenNotificationItem = (notification) => {
        const actionUrl = `${notification?.action_url || ''}`.trim();
        closeNotifications();

        if (!actionUrl) {
            return;
        }

        if (/^https?:\/\//i.test(actionUrl)) {
            window.open(actionUrl, '_blank', 'noopener,noreferrer');
            return;
        }

        window.location.assign(actionUrl.startsWith('/') ? actionUrl : `/app/${actionUrl.replace(/^\/+/, '')}`);
    };

    const waitForViniRealtimeResponse = ({ requestId, timeoutMs = 12000 }) => {
        if (!requestId) {
            return Promise.reject(new Error('Missing Vini realtime request id.'));
        }

        const buffered = viniRealtimeBufferRef.current.get(requestId);
        if (buffered) {
            viniRealtimeBufferRef.current.delete(requestId);
            return Promise.resolve(buffered);
        }

        return new Promise((resolve, reject) => {
            const timeoutId = window.setTimeout(() => {
                viniRealtimeWaitersRef.current.delete(requestId);
                reject(new Error('Vini realtime response timed out.'));
            }, timeoutMs);

            viniRealtimeWaitersRef.current.set(requestId, {
                timeoutId,
                reject,
                resolve: (response) => {
                    window.clearTimeout(timeoutId);
                    viniRealtimeWaitersRef.current.delete(requestId);
                    resolve(response);
                },
            });
        });
    };

    const handleViniRealtimeResponse = (response) => {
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
    };

    useEffect(() => {
        let active = true;

        async function syncViniHistory() {
            if (!viniOpen || !viniSessionId) {
                return;
            }

            try {
                const responses = await loadViniSync(viniSessionId);
                if (!active || !Array.isArray(responses) || responses.length === 0) {
                    return;
                }

                const syncedMessages = responses.map(toViniAssistantMessage);
                setViniMessages((current) => mergeViniMessages(current, syncedMessages));
            } catch {
                // Silent sync fallback for reconnect recovery.
            }
        }

        syncViniHistory();

        return () => {
            active = false;
        };
    }, [viniOpen, viniSessionId]);

    useEffect(() => {
        if (!viniOpen || !bootstrap?.user?.id || !viniSessionId) {
            return undefined;
        }

        return subscribeToViniResponses({
            realtimeConfig: bootstrap?.platform?.realtime?.vini,
            userId: bootstrap.user.id,
            sessionId: viniSessionId,
            onResponse: handleViniRealtimeResponse,
        });
    }, [bootstrap, viniOpen, viniSessionId]);

    useEffect(() => {
        if (!bootstrap?.user?.id) {
            return undefined;
        }

        return subscribeToUserNotifications({
            realtimeConfig: bootstrap?.platform?.realtime?.vini,
            userId: bootstrap.user.id,
            onNotification: (notification) => {
                const normalized = {
                    ...normalizeNotificationItem(notification),
                    is_read: notificationsVisible ? true : Boolean(notification?.is_read),
                };
                setNotificationFeed((current) => mergeNotificationFeed(current, [normalized]));

                if (!notificationsVisible && !normalized.is_read) {
                    setNotificationUnreadCount((current) => current + 1);
                } else if (notificationsVisible) {
                    setNotificationUnreadCount(0);
                    markAllNotificationsRead().catch(() => refreshNotifications().catch(() => null));
                }
            },
        });
    }, [bootstrap?.platform?.realtime?.vini, bootstrap?.user?.id, notificationsVisible]);

    useEffect(() => {
        const currentSessionUuid = String(bootstrap?.auth?.session_uuid || '').trim();
        if (!bootstrap?.user?.id || !currentSessionUuid) {
            return undefined;
        }

        return subscribeToStudentSessionUpdates({
            realtimeConfig: bootstrap?.platform?.realtime?.vini,
            userId: bootstrap.user.id,
            onSessionUpdate: (payload = {}) => {
                const activeLoginUuid = String(payload?.active_login_uuid || '').trim();
                if (!activeLoginUuid || activeLoginUuid === currentSessionUuid) {
                    return;
                }

                clearBootstrapCache();
                window.location.assign(String(payload?.redirect || '/login'));
            },
        });
    }, [bootstrap?.auth?.session_uuid, bootstrap?.platform?.realtime?.vini, bootstrap?.user?.id]);

    useEffect(() => {
        if (notificationsVisible) {
            markNotificationsRead().catch(() => null);
        }
    }, [notificationsVisible]);

    useEffect(() => {
        if (notificationPollTimerRef.current) {
            window.clearInterval(notificationPollTimerRef.current);
            notificationPollTimerRef.current = null;
        }

        notificationPollTimerRef.current = window.setInterval(() => {
            if (document.hidden) {
                return;
            }

            refreshNotifications().catch(() => null);
        }, 60000);

        return () => {
            if (notificationPollTimerRef.current) {
                window.clearInterval(notificationPollTimerRef.current);
                notificationPollTimerRef.current = null;
            }
        };
    }, []);

    useEffect(() => {
        const themeColorTag = document.querySelector('meta[name="theme-color"]');
        const msNavTag = document.querySelector('meta[name="msapplication-navbutton-color"]');
        const isCommunityPath = location.pathname === '/community' || location.pathname === '/progress';
        const isMockResultView = mockAttempt?.status === 'submitted' && mockSubmittedView === 'result';
        const themeColor = location.pathname === '/practice'
            ? '#047857'
            : isMockResultView
                ? '#312E81'
                : location.pathname === '/mock'
                ? '#1D4ED8'
                : location.pathname === '/profile'
                    ? '#EA580C'
                : isCommunityPath
                    ? '#6D28D9'
                    : '#4C1D95';

        if (!themeColorTag) {
            return;
        }

        themeColorTag.setAttribute('content', themeColor);
        document.documentElement.style.setProperty('--app-route-theme', themeColor);
        document.body?.style?.setProperty('--app-route-theme', themeColor);

        if (msNavTag) {
            msNavTag.setAttribute('content', themeColor);
        }
    }, [location.pathname, mockAttempt?.status, mockSubmittedView]);

    const runMockCardAction = async (item, action = null) => {
        if (!item) {
            setNotice('No live item is available for this section yet');
            return;
        }

        if (item.action_type === 'resume_mock' && item.payload?.attempt_id) {
            await onAction(async () => setMockAttempt(await resumeMock(item.payload.attempt_id)));
            navigate('/mock?view=full');
            return;
        }

        if (item.action_type === 'mock' && item.payload?.mock_id) {
            setMockIntroError('');
            setMockIntro(buildMockIntroItemFromCard(item));
            navigate('/mock?view=full');
            return;
        }

        if (item.action_type === 'submitted_mock' && item.payload?.submitted_attempt_id) {
            if (action === 'reattempt' && item.payload?.mock_id) {
                if (item.can_reattempt === false) {
                    setNotice('This mock already has 2 submitted attempts. Review Attempt 1 and Attempt 2 from the result screen.');
                    return;
                }

                setMockSubmittedView('result');
                setMockAttempt(null);
                setMockIntroError('');
                setMockIntro(buildMockIntroItemFromCard(item));
                navigate('/mock?view=full');
                return;
            }

            await onOpenSubmittedAttempt(action === 'explanation' ? 'explanation' : 'result', item.payload.submitted_attempt_id);
            navigate('/mock?view=full');
            return;
        }

        if (item.action_type === 'practice' && item.payload) {
            await onAction(async () => setPracticeSession(await startPractice(item.payload)));
            navigate('/practice');
            return;
        }

        setNotice('No live item is available for this section yet');
    };

    const runCoachAction = async (actionType, payload = {}) => {
        const normalized = String(actionType || '');

        if (normalized.includes('practice_resume') && payload?.session_id) {
            await onAction(async () => setPracticeSession(await loadSession(payload.session_id)));
            navigate('/practice');
            return;
        }

        if (normalized.includes('revision')) {
            navigate('/practice');
            return;
        }

        if (normalized.includes('mock')) {
            navigate('/mock?view=full');
            return;
        }

        if (normalized.includes('profile')) {
            navigate('/profile');
            return;
        }

        navigate('/practice');
    };

    const buildMockIntroItemFromAttempt = (attempt) => {
        if (!attempt) {
            return null;
        }

        const mockId = attempt?.mock_test?.id || attempt?.mock_test_id || attempt?.payload?.mock_id || null;
        if (!mockId) {
            return null;
        }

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

    const buildMockIntroItemFromCard = (item) => {
        if (!item) {
            return null;
        }

        const mockId = item?.payload?.mock_id || item?.id || null;
        if (!mockId) {
            return null;
        }

        return {
            ...item,
            action_type: 'mock',
            payload: {
                mock_id: mockId,
            },
        };
    };

    const openUpgradePortal = (notice = '') => {
        if (notice) {
            setNotice(notice);
        }

        window.location.assign('/upgrade/plans');
    };

    const handleSendViniMessage = async () => {
        const message = viniDraft.trim();
        if (!message || viniSending) {
            return;
        }

        const userMessage = {
            id: `user-${Date.now()}`,
            role: 'user',
            text: message,
        };

        setViniMessages((current) => [...current, userMessage]);
        setViniDraft('');
        setViniSending(true);

        try {
            const response = await sendAiMessage({
                message,
                session_id: viniSessionId,
                delivery: 'auto',
            }, {
                waitForRealtimeResponse: waitForViniRealtimeResponse,
            });

            if (response?.session_id) {
                setViniSessionId(response.session_id);
            }

            setViniMessages((current) => mergeViniMessages(current, [toViniAssistantMessage(response)]));
        } catch (error) {
            setViniMessages((current) => [
                ...current,
                {
                    id: `assistant-error-${Date.now()}`,
                    role: 'assistant',
                    text: getSafeViniErrorMessage(error),
                    source: 'error',
                },
            ]);
        } finally {
            setViniSending(false);
        }
    };

    const isPracticeRoute = location.pathname === '/practice';
    const isMockRoute = location.pathname === '/mock';
    const isCommunityRoute = location.pathname === '/community' || location.pathname === '/progress';
    const isProfileRoute = location.pathname === '/profile';
    const isHomeRoute = location.pathname === '/';
    const isMentorRoute = location.pathname === '/mentor';
    const isRevisionRoute = location.pathname === '/revision';
    const isFullBleedStudentRoute = isPracticeRoute || isMockRoute || isCommunityRoute || isProfileRoute || isHomeRoute || isMentorRoute || isRevisionRoute;
    const isViniEnabled = bootstrap?.platform?.vini?.enabled !== false;

    useEffect(() => {
        if (!isViniEnabled && viniOpen) {
            setViniOpen(false);
        }
    }, [isViniEnabled, viniOpen]);

    const studentAppRoutesProps = {
        bootstrap,
        busy,
        aiMockGenerating,
        theme,
        onToggleTheme,
        onCoachAction: runCoachAction,
        onMockCardAction: runMockCardAction,
        onAction,
        onSetPracticeSession: setPracticeSession,
        onSetMockAttempt: setMockAttempt,
        onSetMockSubmittedView: setMockSubmittedView,
        onOpenMockIntro: setMockIntro,
        onSetMockIntroError: setMockIntroError,
        onShowNotice: setNotice,
        onOpenUpgrade: openUpgradePortal,
        onOpenVini: isViniEnabled ? () => setViniOpen(true) : undefined,
        onOpenNotifications: openNotifications,
        notificationUnreadCount,
        onOpenSubmittedAttempt,
        onGenerateAiMock,
        onResumeMockAttempt: (attemptId) => onAction(async () => setMockAttempt(await resumeMock(attemptId))),
        startPracticeRequest: startPractice,
        startMockRequest: startMock,
        loadSessionRequest: loadSession,
        community,
        onRefreshBootstrap: onRefresh,
        onUpdateProfile: updateProfile,
        onVerifyProfileUpdate: verifyProfileUpdate,
        onResendProfileUpdateOtp: resendProfileUpdateOtp,
        onUpdateStudentPassword: updateStudentPassword,
        onRequestAccountDeletion: requestAccountDeletion,
        onWithdrawAccountDeletionRequest: withdrawAccountDeletionRequest,
        onLogoutStudent: logoutStudent,
    };

    return (
        <div className="student-shell" data-theme-mode={theme}>
            <div className="student-layout-offset w-full">
            <div
                className={clsx(
                    'mx-auto flex min-h-screen flex-col',
                    isFullBleedStudentRoute
                        ? 'student-app-content--practice w-full px-0 pt-0'
                        : 'student-app-content--standard w-full max-w-[860px] px-4 pt-4 sm:px-5'
                )}
            >
                {notice && (
                    <div className="student-notice" role="alert" aria-live="polite">
                        <span className="student-notice__text">{notice}</span>
                        <button type="button" onClick={() => setNotice('')} className="student-notice__dismiss">Dismiss</button>
                    </div>
                )}

                <StudentAppRoutes {...studentAppRoutesProps} />
            </div>
            </div>

            <BottomNav currentPath={location.pathname} theme={theme} />

            {isViniEnabled && !practiceSession && !(isCommunityRoute && community.thread) && (
                <div className="student-vini-dock">
                    <div className="student-vini-dock__inner">
                        <button
                            type="button"
                            onClick={() => setViniOpen(true)}
                            className="vini-fab-web pointer-events-auto"
                            aria-label="Ask Vini"
                        >
                            <span aria-hidden="true" className="vini-fab-web__gradient" />
                            <span aria-hidden="true" className="vini-fab-web__highlight" />
                            <span className="vini-fab-web__content">
                                <Sparkles className="h-[18px] w-[18px]" />
                                <span className="vini-fab-web__text">Ask Vini</span>
                            </span>
                        </button>
                    </div>
                </div>
            )}

            {isViniEnabled && viniOpen && (
                <ViniChatModal
                    open={viniOpen}
                    onClose={() => setViniOpen(false)}
                    draft={viniDraft}
                    onDraftChange={setViniDraft}
                    onSend={handleSendViniMessage}
                    sending={viniSending}
                    messages={viniMessages}
                    coachPrompt={bootstrap?.coach?.listen_prompt}
                    theme={theme}
                />
            )}

            <NotificationsSheetWeb
                visible={notificationsVisible}
                notifications={notificationFeed}
                unreadCount={notificationUnreadCount}
                onClose={closeNotifications}
                onOpenItem={handleOpenNotificationItem}
                onDeleteItem={handleDeleteNotification}
                onClearAll={handleClearNotifications}
                hasMore={notificationPagination.hasMore}
                loadingMore={notificationLoadingMore}
                onLoadMore={loadMoreNotifications}
            />

            {practiceSession && (
                <PracticePlayer
                    session={practiceSession}
                    busy={busy}
                    theme={theme}
                    onClose={() => setPracticeSession(null)}
                    onAnswer={onPracticeAnswer}
                    onComplete={() => onAction(async () => {
                        await completePractice(practiceSession.id);
                        setPracticeSession(null);
                    })}
                />
            )}

            {mockAttempt && (
                <MockExamPlayer
                    attempt={mockAttempt}
                    busy={busy}
                    submittedView={mockSubmittedView}
                    theme={theme}
                    onClose={() => {
                        setMockSubmittedView('result');
                        setMockAttempt(null);
                    }}
                    onAnswer={onMockAnswer}
                    onSubmit={(options = {}) => onAction(async () => {
                        setMockSubmittedView('result');
                        setMockAttempt(await submitMock(mockAttempt.id, options));
                    })}
                    onReattempt={() => {
                        if (mockAttempt?.can_reattempt === false) {
                            setNotice('This mock already has 2 submitted attempts. Review Attempt 1 and Attempt 2 from the result screen.');
                            return;
                        }
                        setMockSubmittedView('result');
                        const introItem = buildMockIntroItemFromAttempt(mockAttempt);
                        if (!introItem) {
                            return;
                        }
                        setMockAttempt(null);
                        setMockIntroError('');
                        setMockIntro(introItem);
                    }}
                    onPause={() => onAction(async () => {
                        await pauseMock(mockAttempt.id);
                        setMockSubmittedView('result');
                        setMockAttempt(null);
                    })}
                    onReportQuestion={async (payload) => {
                        const response = await reportMockQuestion(mockAttempt.id, payload);
                        setNotice(response?.message || 'Thanks. Your report has been submitted for review.');
                        await onRefresh(true);
                        return response;
                    }}
                    onRegisterViolation={() => onAction(async () => setMockAttempt(await registerMockViolation(mockAttempt.id)))}
                    onSwitchSubmittedAttempt={onOpenSubmittedAttempt}
                    onOpenMentor={() => onAction(async () => {
                        setMockSubmittedView('result');
                        setMockAttempt(null);
                        navigate('/practice');
                    })}
                />
            )}

            {mockIntro && (
                <MockIntroSheet
                    mock={mockIntro}
                    busy={busy || mockIntroBusy}
                    errorText={mockIntroError}
                    onClose={() => {
                        setMockIntroError('');
                        setMockIntro(null);
                    }}
                    onStart={async () => {
                        setMockIntroError('');
                        setMockIntroBusy(true);

                        try {
                            setMockSubmittedView('result');
                            setMockAttempt(await startMock(mockIntro.payload.mock_id, mockIntro.payload));
                            setMockIntro(null);
                            onRefresh(true).catch(() => null);
                        } catch (error) {
                            setMockIntroError(getActionErrorMessage(error, 'Unable to start this test.'));
                        } finally {
                            setMockIntroBusy(false);
                        }
                    }}
                />
            )}
        </div>
    );
}

function HomePageLegacy({ bootstrap, navigate, theme, onToggleTheme }) {
    const firstName = bootstrap.user.name.split(' ')[0] || 'Student';
    const readinessScore = Math.round(bootstrap.readiness.score || 0);
    const accuracy = bootstrap.overview.accuracy || 0;
    const streak = bootstrap.overview.streak || 0;
    const studyHours = bootstrap.overview.study_hours || 0;
    const coachHeadline = resolveCoachHeadline(bootstrap, 'Improve with a focused session');
    const coachSummary = resolveCoachSummary(bootstrap, 'Focus on the topic that will move your score fastest.');
    const coachCtaLabel = resolveCoachPrimaryLabel(bootstrap, 'Improve Now');
    const coachActionPath = derivePath(resolveCoachActionType(bootstrap, 'mixed_practice'));
    const branding = bootstrap.platform?.branding || null;
    const referralInvite = buildReferralInvitePayload(bootstrap.user, branding);
    const handleShareReferral = async () => {
        const result = await shareReferralInvite(referralInvite);

        if (result === 'missing' || result === 'unsupported') {
            navigate('/profile');
        }
    };

    const actionCards = [
        { 
            title: 'Ace Your Mock', 
            subtitle: 'Full exam-like tests', 
            icon: ClipboardCheck, 
            gradient: 'from-orange-500 via-orange-400 to-amber-500', 
            onClick: () => navigate('/mock'),
            button: 'Attempt Now'
        },
        { 
            title: 'Smart Practice', 
            subtitle: 'AI-guided learning', 
            icon: BookOpen, 
            gradient: 'from-blue-500 via-cyan-400 to-teal-500', 
            onClick: () => navigate('/practice'),
            button: 'Start Practice'
        },
        { 
            title: 'Revision Sprint', 
            subtitle: 'Clear your doubts', 
            icon: RefreshCcw, 
            gradient: 'from-purple-500 via-pink-400 to-rose-500', 
            onClick: () => navigate('/revision'),
            button: 'Revise Now'
        },
        { 
            title: 'Track Progress', 
            subtitle: 'See your growth', 
            icon: Gauge, 
            gradient: 'from-green-500 via-emerald-400 to-teal-500', 
            onClick: () => navigate('/progress'),
            button: 'View Stats'
        },
    ];

    // Quick action items (minimal tiles) - subset of main actions
    const quickActions = [
        { icon: ClipboardCheck, label: 'Full Mock', onClick: () => navigate('/mock'), color: 'text-orange-500' },
        { icon: BookOpen, label: 'Subject Practice', onClick: () => navigate('/practice'), color: 'text-blue-500' },
        { icon: History, label: 'PYQs', onClick: () => navigate('/practice'), color: 'text-violet-500' },
        { icon: Sparkles, label: 'AI Mentor', onClick: () => navigate('/practice'), color: 'text-emerald-500' },
    ];

    return (
        <div className="space-y-8 pb-12">
            {/* ========== PREMIUM HERO SECTION ========== */}
            {/* Redesigned hero: cohesive block with greeting + stats preview + primary CTA */}
            <div className="home-hero">
                <div className="home-hero__background" />
                <div className="home-hero__content">
                    {/* Header with theme toggle */}
                    <div className="home-hero__header">
                        <div className="home-hero__greeting-stack">
                            <p className="home-hero__welcome-label">Welcome back</p>
                            <h1 className="home-hero__title">Hi, {firstName}</h1>
                            <p className="home-hero__subtitle">Your next score jump starts now.</p>
                        </div>
                        {theme && (
                            <button 
                                onClick={onToggleTheme} 
                                className="home-hero__theme-toggle"
                                aria-label="Toggle theme"
                            >
                                {theme === 'light' ? (
                                    <Moon className="h-5 w-5" />
                                ) : (
                                    <Sun className="h-5 w-5" />
                                )}
                            </button>
                        )}
                    </div>

                    {/* Stats preview inline in hero */}
                    <div className="home-hero__stats">
                        <div className="home-hero__stat-item">
                            <span className="home-hero__stat-value">{streak}d</span>
                            <span className="home-hero__stat-label">Daily Streak</span>
                        </div>
                        <div className="home-hero__stat-divider" />
                        <div className="home-hero__stat-item">
                            <span className="home-hero__stat-value">{readinessScore}%</span>
                            <span className="home-hero__stat-label">Readiness</span>
                        </div>
                        <div className="home-hero__stat-divider" />
                        <div className="home-hero__stat-item">
                            <span className="home-hero__stat-value">{accuracy}%</span>
                            <span className="home-hero__stat-label">Accuracy</span>
                        </div>
                    </div>

                    {/* Primary CTA */}
                    <button 
                        onClick={() => navigate('/mock')}
                        className="home-hero__cta-primary"
                    >
                        <span>Start Mock Test</span>
                        <ArrowRight className="h-5 w-5" />
                    </button>
                </div>
            </div>

            {/* ========== PERFORMANCE SNAPSHOT (Consolidated) ========== */}
            {/* Convert 4 cards → 1 unified horizontal module with progress bars */}
            <div className="home-section">
                <h2 className="home-section__title">Performance Overview</h2>
                <div className="home-performance-grid">
                    <div className="home-performance-item">
                        <div className="home-performance-item__header">
                            <Target className="home-performance-item__icon text-emerald-500" />
                            <span className="home-performance-item__label">Accuracy</span>
                        </div>
                        <div className="home-performance-item__metric">{accuracy}%</div>
                        <div className="home-performance-item__bar">
                            <div 
                                className="home-performance-item__bar-fill"
                                style={{ width: `${Math.min(accuracy, 100)}%`, backgroundColor: '#10b981' }}
                            />
                        </div>
                    </div>

                    <div className="home-performance-item">
                        <div className="home-performance-item__header">
                            <Trophy className="home-performance-item__icon text-purple-500" />
                            <span className="home-performance-item__label">Readiness</span>
                        </div>
                        <div className="home-performance-item__metric">{readinessScore}%</div>
                        <div className="home-performance-item__bar">
                            <div 
                                className="home-performance-item__bar-fill"
                                style={{ width: `${Math.min(readinessScore, 100)}%`, backgroundColor: '#a855f7' }}
                            />
                        </div>
                    </div>

                    <div className="home-performance-item">
                        <div className="home-performance-item__header">
                            <Flame className="home-performance-item__icon text-orange-500" />
                            <span className="home-performance-item__label">Daily Streak</span>
                        </div>
                        <div className="home-performance-item__metric">{streak}d</div>
                        <div className="home-performance-item__bar">
                            <div 
                                className="home-performance-item__bar-fill"
                                style={{ width: `${Math.min(streak * 5, 100)}%`, backgroundColor: '#f97316' }}
                            />
                        </div>
                    </div>

                    <div className="home-performance-item">
                        <div className="home-performance-item__header">
                            <Clock3 className="home-performance-item__icon text-blue-500" />
                            <span className="home-performance-item__label">Study Time</span>
                        </div>
                        <div className="home-performance-item__metric">{studyHours}h</div>
                        <div className="home-performance-item__bar">
                            <div 
                                className="home-performance-item__bar-fill"
                                style={{ width: `${Math.min((studyHours / 100) * 100, 100)}%`, backgroundColor: '#3b82f6' }}
                            />
                        </div>
                    </div>
                </div>
            </div>

            {/* ========== QUICK ACTIONS (Minimal Tiles) ========== */}
            {/* Fast, clickable, NOT card-heavy - just minimal tiles */}
            <div className="home-section">
                <h2 className="home-section__title">Quick Start</h2>
                <div className="home-quick-actions">
                    {quickActions.map(({ icon: Icon, label, onClick, color }) => (
                        <button
                            key={label}
                            onClick={onClick}
                            className="home-quick-action"
                        >
                            <div className={`home-quick-action__icon ${color}`}>
                                <Icon className="h-6 w-6" />
                            </div>
                            <span className="home-quick-action__label">{label}</span>
                        </button>
                    ))}
                </div>
            </div>

            {/* ========== MAIN ENTRY POINT: MOCK + PRACTICE ========== */}
            {/* Core feature section - structured, not repeating Quick Actions */}
            <div className="home-section">
                <h2 className="home-section__title">Pick your learning path</h2>
                <p className="home-section__subtitle">Select the session type that matches your current goal.</p>
                <div className="home-main-ctas">
                    {[
                        { title: 'Full Mock', subtitle: 'Exam-like simulation', icon: ClipboardCheck, onClick: () => navigate('/mock'), tone: 'orange' },
                        { title: 'Subject-wise', subtitle: 'Target one subject', icon: BookOpen, onClick: () => navigate('/practice'), tone: 'blue' },
                        { title: 'Topic-wise', subtitle: 'Chapter-level focus', icon: Layers3, onClick: () => navigate('/practice'), tone: 'violet' },
                    ].map(({ title, subtitle, icon: Icon, onClick, tone }) => (
                        <button
                            key={title}
                            onClick={onClick}
                            className={clsx('home-main-card', {
                                'home-main-card--orange': tone === 'orange',
                                'home-main-card--blue': tone === 'blue',
                                'home-main-card--violet': tone === 'violet',
                            })}
                        >
                            <div className="home-main-card__content">
                                <div className={`home-main-card__icon-wrapper home-main-card__icon-wrapper--${tone}`}>
                                    <Icon className="home-main-card__icon" />
                                </div>
                                <div className="home-main-card__text">
                                    <h3 className="home-main-card__title">{title}</h3>
                                    <p className="home-main-card__subtitle">{subtitle}</p>
                                </div>
                                <ArrowRight className="home-main-card__arrow" />
                            </div>
                        </button>
                    ))}
                </div>
            </div>

            {/* ========== CONTINUE / IMPROVE SECTION ========== */}
            <div className="home-section">
                <div className="home-improve-card">
                    <div>
                        <p className="home-improve-card__eyebrow">Your next move</p>
                        <h2 className="home-improve-card__title">{coachHeadline}</h2>
                        <p className="home-improve-card__text">{coachSummary}</p>
                    </div>
                    <button onClick={() => navigate(coachActionPath)} className="home-improve-card__cta">{coachCtaLabel}</button>
                </div>
            </div>

            {/* ========== EXAM CATEGORIES ========== */}
            <div className="home-section">
                <h2 className="home-section__title">Exam Categories</h2>
                <p className="home-section__subtitle">Active subjects and upcoming focus areas at a glance.</p>
                <div className="home-category-grid">
                    {(bootstrap.catalog.subjects || []).slice(0, 4).map((subject, index) => {
                        const hasTopics = subject.topics?.length > 0;
                        const status = hasTopics ? 'Active' : index < 3 ? 'Active' : 'Coming Soon';
                        return (
                            <div key={subject.id || subject.name} className="home-category-item">
                                <div>
                                    <p className="home-category-item__name">{subject.name}</p>
                                    <p className="home-category-item__meta">{hasTopics ? `${subject.topics.length} topics` : 'Coming soon'}</p>
                                </div>
                                <span className={clsx('home-category-item__status', status === 'Active' ? 'home-category-item__status--active' : 'home-category-item__status--coming')}>
                                    {status}
                                </span>
                            </div>
                        );
                    })}
                </div>
            </div>

            {/* ========== REFER & EARN (Compact, Bottom) ========== */}
            <div className="home-section">
                <div className="home-referral">
                    <div className="home-referral__content">
                        <h3 className="home-referral__title">Refer & Earn 🎁</h3>
                        <p className="home-referral__text">Invite friends and unlock premium benefits</p>
                    </div>
                    <button
                        onClick={handleShareReferral}
                        className="home-referral__cta"
                    >
                        <Gift className="h-4 w-4" />
                        <span>Invite</span>
                    </button>
                </div>
            </div>
        </div>
    );
}

function MentorRobotIconWeb({ className }) {
    return (
        <svg viewBox="0 0 64 64" aria-hidden="true" className={className}>
            <path d="M32 6v8" fill="none" stroke="currentColor" strokeWidth="4" strokeLinecap="round" />
            <circle cx="32" cy="6" r="3.5" fill="currentColor" />
            <rect x="14" y="18" width="36" height="28" rx="8" fill="none" stroke="currentColor" strokeWidth="4" />
            <path d="M14 28h-5m46 0h-5" fill="none" stroke="currentColor" strokeWidth="4" strokeLinecap="round" />
            <circle cx="27" cy="31" r="3" fill="currentColor" />
            <circle cx="37" cy="31" r="3" fill="currentColor" />
            <path d="M24 39c2.5 2.5 13.5 2.5 16 0" fill="none" stroke="currentColor" strokeWidth="4" strokeLinecap="round" />
        </svg>
    );
}

function HomeHeroTargetArtWeb({ className }) {
    return (
        <svg viewBox="0 0 160 160" aria-hidden="true" className={className}>
            <defs>
                <linearGradient id="studentHomeTargetPurple" x1="0%" y1="0%" x2="100%" y2="100%">
                    <stop offset="0%" stopColor="#4c1d95" />
                    <stop offset="100%" stopColor="#7c3aed" />
                </linearGradient>
            </defs>
            <circle cx="82" cy="82" r="52" fill="none" stroke="url(#studentHomeTargetPurple)" strokeWidth="10" />
            <circle cx="82" cy="82" r="34" fill="none" stroke="#8b5cf6" strokeWidth="10" />
            <circle cx="82" cy="82" r="16" fill="none" stroke="#2563eb" strokeWidth="10" />
            <circle cx="82" cy="82" r="6" fill="#2563eb" />
            <path d="M108 56l28-28" fill="none" stroke="#2563eb" strokeWidth="8" strokeLinecap="round" />
            <path d="M130 28l10 2-2 10-8-8z" fill="#2563eb" />
            <path d="M121 21l21 1 1 21-10-10z" fill="none" stroke="#4c1d95" strokeWidth="6" strokeLinejoin="round" />
        </svg>
    );
}

function notificationToneStyles(type = 'info') {
    const normalized = `${type || 'info'}`.toLowerCase();

    if (normalized === 'success') {
        return {
            iconBg: 'var(--success-soft)',
            iconColor: 'var(--success)',
            labelBg: 'var(--success-soft)',
            labelColor: 'var(--success)',
        };
    }

    if (normalized === 'warning') {
        return {
            iconBg: 'var(--warning-soft)',
            iconColor: 'var(--warning)',
            labelBg: 'var(--warning-soft)',
            labelColor: 'var(--warning)',
        };
    }

    if (normalized === 'error' || normalized === 'danger') {
        return {
            iconBg: 'var(--danger-soft)',
            iconColor: 'var(--danger)',
            labelBg: 'var(--danger-soft)',
            labelColor: 'var(--danger)',
        };
    }

    return {
        iconBg: 'var(--info-soft)',
        iconColor: 'var(--info)',
        labelBg: 'var(--info-soft)',
        labelColor: 'var(--info)',
    };
}

function NotificationsSheetWeb({
    visible,
    notifications,
    unreadCount,
    onClose,
    onOpenItem,
    onDeleteItem,
    onClearAll,
    hasMore = false,
    loadingMore = false,
    onLoadMore,
}) {

    if (!visible) {
        return null;
    }

    return (
        <div
            className="student-modal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="notification-modal-title"
            onMouseDown={(event) => {
                if (event.target === event.currentTarget) {
                    onClose?.();
                }
            }}
        >
            <div className="student-modal__panel student-modal__panel--notifications">
                <div className="student-modal__header">
                    <div className="student-modal__copy">
                        <p className="student-modal__eyebrow">Notification Center</p>
                        <h2 id="notification-modal-title" className="student-modal__title">Notifications</h2>
                        <p className="student-modal__subtitle">
                            {unreadCount > 0 ? `${unreadCount} new update${unreadCount === 1 ? '' : 's'}` : 'You are all caught up.'}
                        </p>
                    </div>
                    <div className="student-modal__actions">
                        {notifications.length > 0 ? (
                            <button type="button" onClick={onClearAll} className="student-button student-button--secondary student-button--small">
                                Clear Notifications
                            </button>
                        ) : null}
                        <button type="button" onClick={onClose} className="student-icon-button" aria-label="Close notifications">
                            <X className="h-5 w-5" />
                        </button>
                    </div>
                </div>

                <div className="student-modal__body student-notification-list">
                    {!notifications.length ? (
                        <div className="student-empty-state">
                            <Bell className="student-empty-state__icon" />
                            <p className="student-empty-state__title">No notifications yet.</p>
                            <p className="student-empty-state__text">Admin announcements and in-app updates will appear here.</p>
                        </div>
                    ) : notifications.map((item) => {
                        const tone = notificationToneStyles(item.type);
                        const hasAction = `${item?.action_url || ''}`.trim() !== '';

                        return (
                            <article key={String(item.id)} className={clsx('student-notification-card', !item.is_read && 'is-unread')}>
                                <div className="student-notification-card__icon" style={{ background: tone.iconBg, color: tone.iconColor }}>
                                    <Bell className="h-5 w-5" />
                                </div>
                                <div className="student-notification-card__body">
                                    <div className="student-notification-card__top">
                                        <div className="student-notification-card__copy">
                                            <div className="student-notification-card__title-row">
                                                <h3 className="student-notification-card__title">{item.title}</h3>
                                                {!item.is_read ? <span className="student-notification-card__unread-dot" /> : null}
                                            </div>
                                            <p className="student-notification-card__text">{item.body || 'No details available for this update.'}</p>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={() => onDeleteItem(item)}
                                            className="student-icon-button student-icon-button--danger student-icon-button--small"
                                            aria-label={`Delete notification ${item.title || ''}`.trim()}
                                        >
                                            <X className="h-4 w-4" />
                                        </button>
                                    </div>

                                    <div className="student-notification-card__footer">
                                        <span className="student-badge" style={{ background: tone.labelBg, color: tone.labelColor }}>
                                            {labelize(item.type || 'info')}
                                        </span>
                                        <time className="student-notification-card__time">
                                            {item.published_at ? formatRelativeTime(item.published_at) : 'Recently'}
                                        </time>
                                    </div>

                                    {hasAction ? (
                                        <button type="button" onClick={() => onOpenItem(item)} className="student-button student-button--secondary student-button--small">
                                            Open
                                            <ArrowRight className="h-4 w-4" />
                                        </button>
                                    ) : null}
                                </div>
                            </article>
                        );
                    })}

                    {hasMore ? (
                        <div className="flex justify-center pt-2">
                            <button
                                type="button"
                                onClick={() => onLoadMore?.()}
                                disabled={loadingMore}
                                className="student-button student-button--secondary student-button--small"
                            >
                                {loadingMore ? 'Loading...' : 'Load More'}
                            </button>
                        </div>
                    ) : null}
                </div>
            </div>
        </div>
    );
}

function StudentHeaderBrandMark({ branding, title }) {
    const logoUrl = branding?.app_logo_url || branding?.website_logo_url || null;
    const brandInitial = branding?.brand_initial || 'V';

    return (
        <div className="student-header__logo" aria-hidden="true">
            {logoUrl ? (
                <img src={logoUrl} alt="" className="student-header__logo-image" />
            ) : (
                <span className="student-header__logo-fallback">{brandInitial}</span>
            )}
        </div>
    );
}

function StudentMainHeader({
    tone = 'home',
    branding = null,
    eyebrow = '',
    title,
    subtitle = '',
    badge = null,
    searchContent = null,
    actions = null,
    className = '',
}) {
    return (
        <header className={clsx('student-main-header', `student-main-header--${tone}`, className)}>
            <div className="student-main-header__inner">
                <div className="student-main-header__brand">
                    <StudentHeaderBrandMark branding={branding} title={title} />
                    {badge ? <span className="student-main-header__badge">{badge}</span> : null}
                    <div className="student-main-header__copy">
                        {eyebrow ? <span className="student-main-header__eyebrow">{eyebrow}</span> : null}
                        <h1 className="student-main-header__title">{title}</h1>
                        {subtitle ? <p className="student-main-header__subtitle">{subtitle}</p> : null}
                    </div>
                </div>

                {searchContent ? (
                    <div className="student-main-header__search-slot">
                        {searchContent}
                    </div>
                ) : null}

                {actions ? (
                    <div className="student-main-header__actions">
                        {actions}
                    </div>
                ) : null}
            </div>
        </header>
    );
}

function StudentDetailHeader({
    tone = 'home',
    title,
    subtitle = '',
    onBack,
    rightContent = null,
    className = '',
}) {
    return (
        <header className={clsx('student-detail-header', `student-detail-header--${tone}`, className)}>
            <div className="student-detail-header__inner">
                <button
                    type="button"
                    className="student-detail-header__back"
                    onClick={onBack}
                    aria-label="Back"
                >
                    <ArrowLeft className="h-5 w-5" />
                </button>

                <div className="student-detail-header__copy">
                    <h1 className="student-detail-header__title">{title}</h1>
                    {subtitle ? <p className="student-detail-header__subtitle">{subtitle}</p> : null}
                </div>

                <div className="student-detail-header__actions">
                    {rightContent || <span className="student-detail-header__action-spacer" aria-hidden="true" />}
                </div>
            </div>
        </header>
    );
}

function StudentHeaderIconButton({ label, onClick, children, className = '' }) {
    return (
        <button
            type="button"
            className={clsx('student-header__action', className)}
            onClick={onClick}
            aria-label={label}
            title={label}
        >
            {children}
        </button>
    );
}

function HomePage({ bootstrap, navigate, onCoachAction, onMockCardAction, onStartPractice, onStartMockId, theme = 'light', onToggleTheme, onShowNotice, onOpenVini, onOpenNotifications, notificationUnreadCount = 0 }) {
    const [bannerIndex, setBannerIndex] = useState(0);
    const [bannerPaused, setBannerPaused] = useState(false);
    const [prefersReducedMotion, setPrefersReducedMotion] = useState(false);
    const [showAllExamCategories, setShowAllExamCategories] = useState(false);
    const homeUi = bootstrap.ui?.home || {};
    const catalog = bootstrap.catalog || {};
    const overview = bootstrap.overview || {};
    const readiness = bootstrap.readiness || {};
    const recommendation = bootstrap.recommendation || {};
    const coachHeadline = resolveCoachHeadline(bootstrap, 'Let\'s improve your score');
    const coachSummary = resolveCoachSummary(bootstrap, 'Target your weak area with guided mentor practice.');
    const coachWhySummary = resolveCoachWhySummary(bootstrap);
    const coachActionType = resolveCoachActionType(bootstrap, recommendation.action_type || 'mixed_practice');
    const coachPrimaryLabel = resolveCoachPrimaryLabel(bootstrap, 'Improve Now');
    const trialExperience = bootstrap.ui?.trial_experience || {};
    const freeModeExperience = bootstrap.ui?.free_mode_experience || {};
    const freeModeEnabled = Boolean(freeModeExperience?.enabled);
    const freeMock = freeModeExperience?.mock || {};
    const freeHomeBanner = freeModeExperience?.home_banner || null;
    const diagnosticCard = trialExperience?.diagnostic_card || null;
    const mentorLocked = Boolean(trialExperience?.mentor_locked && diagnosticCard);
    const viniEnabled = typeof onOpenVini === 'function';
    const resolvedExamCategories = Array.isArray(homeUi.exam_categories) && homeUi.exam_categories.length
        ? homeUi.exam_categories
        : homeExamCategories;
    const branding = bootstrap.platform?.branding || null;
    const logoUrl = branding?.app_logo_url || branding?.website_logo_url || null;
    const brandInitial = branding?.brand_initial || getInitials(bootstrap.user?.name || 'Vertex Exam').slice(0, 1);
    const referralInvite = buildReferralInvitePayload(bootstrap.user, branding);
    const firstName = bootstrap.user?.name?.split(' ')?.[0] || 'Student';
    const selectedExamName = bootstrap.user?.selected_exam || catalog.exam_name || catalog.exams?.[0]?.name || recommendation.title || 'Active Exam';
    const subjectCount = Number(catalog.subjects?.length || homeUi.subject_count || 0);
    const unreadCount = Number(notificationUnreadCount || bootstrap.notifications_meta?.unread_count || countUnreadNotifications(bootstrap.notifications || []));
    const ThemeIcon = theme === 'light' ? Moon : Sun;
    const homeAccuracy = Math.round(Number(overview.accuracy || 0));
    const recentMockAverage = Math.round(Number(overview.recent_mock_average || 0));
    const streakDays = Math.max(0, Number(overview.streak || 0));
    const performanceTrend = overview.performance_trend || {};
    const recentActivities = Array.isArray(bootstrap.mock_attempt_history)
        ? bootstrap.mock_attempt_history.slice(0, 3).map((item, index) => {
            const actionType = item.action_type
                || (item.payload?.submitted_attempt_id ? 'submitted_mock' : item.payload?.attempt_id ? 'resume_mock' : 'mock');
            const timestamp = item.updated_at || item.created_at || null;
            const status = actionType === 'submitted_mock'
                ? 'Completed'
                : actionType === 'resume_mock'
                    ? 'In progress'
                    : 'Updated';
            const timeLabel = timestamp ? formatRelativeTime(timestamp) : 'Recently updated';

            return {
                id: item.id || item.attempt_id || `attempt-${index}`,
                title: item.mock_test?.title || item.title || 'Recent Activity',
                meta: `${status} - ${timeLabel}`,
                tone: actionType === 'submitted_mock' ? 'success' : actionType === 'resume_mock' ? 'warning' : 'neutral',
                action: { ...item, action_type: actionType },
            };
        })
        : [];
    const coachPayload = resolveCoach(bootstrap)?.primary_cta?.payload || recommendation.payload || {};
    const trendLabel = performanceTrend?.label || performanceTrend?.status || performanceTrend?.direction || readiness.band || 'Building';
    const focusLabel = recommendation.topic || recommendation.action_label || coachHeadline || 'Next Weak Area';
    const fallbackHomeBanners = [{
        id: freeModeEnabled ? 'free-home-banner' : 'primary-home-banner',
        eyebrow: 'Active Exam',
        title: selectedExamName,
        subtitle: subjectCount > 0
            ? `${subjectCount} subjects mapped and ready for study.`
            : (coachSummary || 'Stay focused and practice smartly.'),
        cta: freeModeEnabled ? (freeHomeBanner?.cta || coachPrimaryLabel || 'Explore') : 'Explore',
        action_type: freeModeEnabled ? (freeHomeBanner?.action_type || coachActionType) : coachActionType,
        payload: freeModeEnabled ? (freeHomeBanner?.payload || coachPayload) : coachPayload,
        focus_value: recommendation.topic || recommendation.action_label || focusLabel,
        trend_value: trendLabel,
    }];
    const displayHomeBanners = Array.isArray(homeUi.banners) && homeUi.banners.length
        ? homeUi.banners
        : fallbackHomeBanners;
    const examCategoryPalettes = [
        {
            bgColor: 'bg-gradient-to-br from-blue-50 to-blue-100',
            badgeBg: 'bg-blue-100',
            badgeText: 'text-blue-700',
        },
        {
            bgColor: 'bg-gradient-to-br from-red-50 to-red-100',
            badgeBg: 'bg-red-100',
            badgeText: 'text-red-700',
        },
        {
            bgColor: 'bg-gradient-to-br from-green-50 to-green-100',
            badgeBg: 'bg-green-100',
            badgeText: 'text-green-700',
        },
        {
            bgColor: 'bg-gradient-to-br from-amber-50 to-amber-100',
            badgeBg: 'bg-amber-100',
            badgeText: 'text-amber-700',
        },
    ];
    const displayExamCategories = resolvedExamCategories.map((category, index) => {
        const tone = category?.tone || (category?.is_current ? 'current' : category?.active ? 'active' : 'coming');
        const palette = examCategoryPalettes[index % examCategoryPalettes.length];

        return {
            ...category,
            tone,
            subtitle: `${category?.subtitle || ''}`.trim() || (tone === 'coming' ? 'Category coming soon' : tone === 'current' ? 'Your current preparation track' : 'Linked exam available in your profile'),
            description: `${category?.description || ''}`.trim(),
            status: `${category?.status || (tone === 'coming' ? 'Coming Soon' : 'Active')}`.trim(),
            logoUrl: resolveStudentPublicUrl(category?.logo_url || ''),
            bgColor: palette.bgColor,
            badgeBg: palette.badgeBg,
            badgeText: palette.badgeText,
        };
    });
    const hasExtraExamCategories = displayExamCategories.length > 3;
    const visibleExamCategories = showAllExamCategories || !hasExtraExamCategories
        ? displayExamCategories
        : displayExamCategories.slice(0, 3);
    const readinessScore = Math.round(Number(readiness.score || 0));
    const referralCoins = Number(bootstrap.referral?.coins || 0);
    const referralSubtitle = referralCoins > 0
        ? `Invite friends and earn ${referralCoins} AI coins + premium rewards.`
        : 'Invite friends and earn AI coins + premium rewards.';
    const recentMockAction = recentActivities[0]?.action || null;
    const recentMockTitle = recentMockAction?.mock_test?.title
        || recentMockAction?.title
        || (freeModeEnabled ? 'Weekly Full Mock' : 'Full Mock Test');
    const recentMockMeta = recentMockAction?.meta
        || (recentMockAction?.mock_test?.question_count && recentMockAction?.mock_test?.duration_minutes
            ? `${recentMockAction.mock_test.question_count} Qs | ${recentMockAction.mock_test.duration_minutes} mins`
            : freeModeEnabled
                ? (freeMock.limit_note || '1 weekly full mock available in free mode.')
                : '100 Qs | 90 mins');
    const recentMockDescription = recentMockAverage > 0
        ? `Recent mock average: ${recentMockAverage}%`
        : freeModeEnabled
            ? (freeMock.limit_note || '1 weekly full mock available in free mode.')
            : 'Track performance from your latest attempts.';
    const homePerformanceCards = [
        {
            icon: CheckCircle2,
            label: 'Accuracy',
            value: `${homeAccuracy}%`,
            progress: Math.max(0, Math.min(100, homeAccuracy)),
            ringColor: getAccuracyRingColor(homeAccuracy),
            status: homeAccuracy >= 70 ? 'Strong performance' : homeAccuracy >= 40 ? 'Improving' : 'Needs practice',
            statusTone: homeAccuracy >= 70 ? 'success' : homeAccuracy >= 40 ? 'warning' : 'danger',
            footer: homeAccuracy >= 70 ? 'Keep building consistency' : homeAccuracy >= 40 ? 'Push accuracy with revision' : "Improve with today's plan",
        },
        {
            icon: TrendingUp,
            label: 'Readiness',
            value: `${readinessScore}%`,
            progress: Math.max(0, Math.min(100, readinessScore)),
            ringColor: '#ef4444',
            status: readinessScore >= 70 ? 'Exam ready' : readinessScore >= 40 ? 'On track' : 'Needs recovery',
            statusTone: readinessScore >= 70 ? 'success' : readinessScore >= 40 ? 'warning' : 'danger',
            footer: readinessScore >= 70 ? 'Maintain your current rhythm' : readinessScore >= 40 ? 'Keep practicing weak areas' : 'Focus on weak areas first',
        },
        {
            icon: Flame,
            label: 'Daily Streak',
            value: `${streakDays || 0} Day${streakDays === 1 ? '' : 's'}`,
            progress: Math.max(10, Math.min(100, streakDays > 0 ? streakDays * 14 : 12)),
            ringColor: '#f59e0b',
            status: streakDays > 0 ? 'Daily streak active' : 'Start your streak',
            statusTone: streakDays >= 7 ? 'success' : 'warning',
            footer: streakDays > 0 ? 'Open the app daily to keep it going' : 'Login today to start it',
        },
    ];
    const renderRingStyle = (progress, ringColor) => ({
        background: `conic-gradient(${ringColor} ${Math.max(0, Math.min(100, progress)) * 3.6}deg, #e5e7eb 0deg)`,
    });
    const handleShareReferral = async () => {
        const result = await shareReferralInvite(referralInvite);

        if (result === 'copied_message') {
            onShowNotice?.('Referral invite copied. Share it with your friends.');
            return;
        }

        if (result === 'shared') {
            onShowNotice?.('Referral invite opened.');
            return;
        }

        if (result === 'missing') {
            onShowNotice?.('Referral code is not available right now.');
            return;
        }

        if (result === 'unsupported') {
            onShowNotice?.('Sharing is not supported on this device right now.');
        }
    };
    const renderReferralCard = (className = '') => (
        <button type="button" className={clsx('ve-home-referral-card', className)} onClick={handleShareReferral}>
            <span className="ve-home-referral-card__gift" aria-hidden="true">🎁</span>
            <div className="ve-home-referral-card__copy">
                <h3 className="ve-home-referral-card__title">Refer &amp; Earn</h3>
                <p className="ve-home-referral-card__subtitle">{referralSubtitle}</p>
            </div>
            <span className="ve-home-referral-card__cta">
                Invite Friends
                <ArrowRight className="h-3.5 w-3.5" />
            </span>
        </button>
    );
    const runFreeModeAction = (action = {}) => {
        if (!action) {
            return;
        }

        if (action.action_type === 'practice' && action.payload && onStartPractice) {
            onStartPractice(action.payload);
            return;
        }

        if (action.action_type === 'mock_center') {
            openHomeMock();
            return;
        }

        if (action.action_type === 'profile') {
            if (action.payload?.notice) {
                onShowNotice?.(action.payload.notice);
            }
            navigate('/profile');
        }
    };
    const openHomeMentor = () => {
        if (String(coachActionType).includes('mock')) {
            openHomeMock();
            return;
        }

        if (String(coachActionType).includes('profile')) {
            navigate('/profile');
            return;
        }

        navigate('/practice');
    };
    const openHomeMock = () => navigate('/mock?view=full');
    const openRecentMock = () => {
        if (recentMockAction && onMockCardAction) {
            onMockCardAction(recentMockAction, recentMockAction.action_type === 'submitted_mock' ? 'result' : null);
            return;
        }

        openHomeMock();
    };

    const handleBannerPress = (banner) => {
        if (banner?.action_type === 'notifications') {
            onOpenNotifications?.();
            return;
        }

        if (banner?.action_type === 'practice_resume' && banner?.payload?.session_id) {
            onCoachAction?.(banner.action_type, banner.payload);
            return;
        }

        if (String(banner?.action_type || '').includes('revision')) {
            onCoachAction?.(banner.action_type, banner.payload || {});
            return;
        }

        if (['mock', 'resume_mock', 'submitted_mock'].includes(banner?.action_type) && onMockCardAction) {
            onMockCardAction({
                action_type: banner.action_type,
                payload: banner.payload || {},
                cta_label: banner.cta,
                title: banner.title,
                meta: banner.subtitle,
            });
            return;
        }

        if (banner?.action_type === 'mock' && banner?.payload?.mock_id && onStartMockId) {
            onStartMockId(banner.payload.mock_id);
            return;
        }

        if (banner?.action_type === 'practice' && banner?.payload && onStartPractice) {
            onStartPractice(banner.payload);
            return;
        }

        if (banner?.action_type === 'profile') {
            navigate('/profile');
            return;
        }

        if (banner?.action_type === 'mock_center') {
            openHomeMock();
            return;
        }

        if (onCoachAction && banner?.action_type) {
            onCoachAction(banner.action_type, banner.payload || {});
            return;
        }

        navigate(derivePath(banner?.action_type || 'practice'));
    };

    const handleCategoryPress = (category) => {
        if (category?.action_type === 'switch_exam' && category?.exam_id) {
            navigate(`/profile?switch_exam_id=${encodeURIComponent(category.exam_id)}`);
            return;
        }

        if (category?.action_type === 'practice') {
            if (category?.payload && onStartPractice) {
                onStartPractice(category.payload);
                return;
            }

            navigate('/practice');
            return;
        }

        if ((category?.active || category?.tone === 'current') && category?.action_type !== 'none') {
            openHomeMock();
            return;
        }

        if (category?.action_type === 'mock_center' || String(category?.action_type || '').includes('mock')) {
            openHomeMock();
            return;
        }

        if (category?.action_type === 'profile') {
            navigate('/profile');
            return;
        }

        if (category?.action_type && onCoachAction) {
            onCoachAction(category.action_type, category.payload || {});
            return;
        }

        if (String(category?.title || '').toLowerCase().includes('subject')) {
            navigate('/practice');
            return;
        }

        onShowNotice?.('Coming Soon');
    };

    useEffect(() => {
        if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
            return undefined;
        }

        const mediaQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
        const syncPreference = () => setPrefersReducedMotion(mediaQuery.matches);
        syncPreference();
        mediaQuery.addEventListener?.('change', syncPreference);

        return () => mediaQuery.removeEventListener?.('change', syncPreference);
    }, []);

    useEffect(() => {
        if (bannerPaused || prefersReducedMotion || displayHomeBanners.length <= 1) {
            return undefined;
        }

        const interval = window.setInterval(() => {
            setBannerIndex((current) => (current + 1) % displayHomeBanners.length);
        }, 6000);

        return () => window.clearInterval(interval);
    }, [bannerPaused, prefersReducedMotion, displayHomeBanners.length]);

    return (
        <div className="ve-home-page">
            <StudentMainHeader
                tone="home"
                branding={branding}
                eyebrow="Hi,"
                title={firstName}
                subtitle="Let's make today productive!"
                actions={(
                    <>
                        <StudentHeaderIconButton
                            label={`Switch to ${theme === 'light' ? 'dark' : 'light'} theme`}
                            onClick={onToggleTheme}
                        >
                            <ThemeIcon className="h-5 w-5" />
                        </StudentHeaderIconButton>
                        <StudentHeaderIconButton
                            label="Notifications"
                            onClick={() => onOpenNotifications?.()}
                            className="student-header__action--notification"
                        >
                            <Bell className="h-5 w-5" />
                            {unreadCount > 0 ? (
                                <span className="student-header__dot">{Math.min(99, unreadCount)}</span>
                            ) : null}
                        </StudentHeaderIconButton>
                        <StudentHeaderIconButton
                            label="Profile"
                            onClick={() => navigate('/profile')}
                        >
                            <HeaderAvatarBadge avatarUrl={bootstrap.user.avatar_url || ''} name={firstName} />
                        </StudentHeaderIconButton>
                    </>
                )}
            />

            <div className="ve-home-shell">
                <div className="ve-home-layout">
                    <div className="ve-home-main">
                        <section className="ve-home-hero-shell">
                        <div
                            className="ve-home-hero-viewport"
                            onMouseEnter={() => setBannerPaused(true)}
                            onMouseLeave={() => setBannerPaused(false)}
                            onTouchStart={() => setBannerPaused(true)}
                            onTouchEnd={() => setBannerPaused(false)}
                        >
                            <div
                                className="ve-home-hero-track"
                                style={{
                                    transform: `translateX(-${bannerIndex * 100}%)`,
                                    transition: 'transform 420ms ease',
                                }}
                            >
                                {displayHomeBanners.map((banner, index) => {
                                    const isImageOnlyBanner = Boolean(banner?.image_only && banner?.image_url);
                                    const heroTitle = banner.title || selectedExamName;
                                    const heroSubtitle = banner.subtitle
                                        || (subjectCount > 0 ? `${subjectCount} subjects mapped and ready for study.` : coachSummary);
                                    const heroFocusValue = banner.focus_value || banner.focus || focusLabel;
                                    const heroTrendValue = banner.trend_value || banner.trend || trendLabel;

                                    const heroCardStyle = isImageOnlyBanner
                                        ? {
                                            backgroundImage: `url(${banner.image_url})`,
                                            backgroundSize: 'cover',
                                            backgroundPosition: 'center',
                                            backgroundRepeat: 'no-repeat',
                                        }
                                        : (banner.image_url ? {
                                            backgroundImage: `linear-gradient(135deg, rgba(15,23,42,0.78), rgba(76,29,149,0.62)), url(${banner.image_url})`,
                                            backgroundSize: 'cover',
                                            backgroundPosition: 'center',
                                        } : undefined);

                                    return (
                                        <article
                                            key={banner.id || `${heroTitle}-${index}`}
                                            className={clsx('ve-home-hero-card', isImageOnlyBanner && 've-home-hero-card--image-only')}
                                            style={heroCardStyle}
                                            aria-label={isImageOnlyBanner ? heroTitle : undefined}
                                        >
                                            {isImageOnlyBanner ? (
                                                null
                                            ) : (
                                                <>
                                                    <div className="ve-home-hero-card__copy">
                                                        <p className="ve-home-hero-card__eyebrow">{banner.eyebrow || 'Active Exam'}</p>
                                                        <h2 className="ve-home-hero-card__title">{heroTitle}</h2>
                                                        <p className="ve-home-hero-card__subtitle">{heroSubtitle}</p>
                                                    </div>

                                                    <div className="ve-home-hero-card__art">
                                                        <HomeHeroTargetArtWeb className="h-full w-full" />
                                                    </div>

                                                    <div className="ve-home-hero-card__badges">
                                                        <span className="ve-home-hero-card__badge">
                                                            Focus:
                                                            <strong>{heroFocusValue}</strong>
                                                        </span>
                                                        <span className="ve-home-hero-card__badge">
                                                            Trend:
                                                            <strong className="is-success">{heroTrendValue}</strong>
                                                        </span>
                                                    </div>

                                                    <button type="button" className="ve-home-hero-card__cta" onClick={() => handleBannerPress(banner)}>
                                                        {banner.cta || 'Explore'}
                                                        <ArrowRight className="h-4 w-4" />
                                                    </button>
                                                </>
                                            )}
                                        </article>
                                    );
                                })}
                            </div>
                        </div>

                        {displayHomeBanners.length > 1 ? (
                            <div className="ve-home-hero-dots">
                                {displayHomeBanners.map((banner, index) => (
                                    <button
                                        key={banner.id || `hero-dot-${index}`}
                                        type="button"
                                        className={clsx('ve-home-hero-dot', index === bannerIndex && 'is-active')}
                                        onClick={() => setBannerIndex(index)}
                                        aria-label={`Go to banner ${index + 1}`}
                                    />
                                ))}
                            </div>
                        ) : null}
                        </section>

                        <section className="ve-home-stats">
                        {homePerformanceCards.map(({ icon: Icon, label, value, progress, ringColor, status, statusTone, footer }) => (
                            <article key={label} className="ve-home-stat-card">
                                <div className="ve-home-stat-card__top">
                                    <span className="ve-home-stat-card__icon">
                                        <Icon className="h-4 w-4" />
                                    </span>
                                    <span className="ve-home-stat-ring" style={renderRingStyle(progress, ringColor)}>
                                        <span className="ve-home-stat-ring__inner">{value}</span>
                                    </span>
                                </div>
                                <p className="ve-home-stat-card__label">{label}</p>
                                <span className={clsx('ve-home-stat-card__status', `is-${statusTone}`)}>{status}</span>
                                <p className="ve-home-stat-card__footer">{footer}</p>
                            </article>
                        ))}
                        </section>

                        <button type="button" className="ve-home-mock-card" onClick={openRecentMock}>
                        <div className="ve-home-mock-card__top">
                            <span className="ve-home-mock-card__icon">
                                <ClipboardCheck className="h-5 w-5" />
                            </span>
                            <div className="ve-home-mock-card__copy">
                                <h3 className="ve-home-mock-card__title">{recentMockTitle}</h3>
                                <p className="ve-home-mock-card__meta">{recentMockMeta}</p>
                                <p className="ve-home-mock-card__desc">{recentMockDescription}</p>
                            </div>
                            <BadgeInfo className="ve-home-mock-card__doc h-7 w-7 shrink-0" />
                        </div>
                        <span className="ve-home-mock-card__cta">
                            {recentMockAction?.action_type === 'submitted_mock' ? 'Analyse Result' : freeModeEnabled ? 'Open Mock Center' : 'Start Mock'}
                            <ArrowRight className="h-4 w-4" />
                        </span>
                        </button>

                        <section className="ve-home-section">
                        <div className="ve-home-section__header">
                            <div>
                                <h2 className="ve-home-section__title">Explore Exams</h2>
                                <p className="ve-home-exam-section-subtitle">Choose your target exam and start preparing</p>
                            </div>
                            {hasExtraExamCategories ? (
                                <button
                                    type="button"
                                    className="ve-home-section__link"
                                    onClick={() => setShowAllExamCategories((current) => !current)}
                                >
                                    {showAllExamCategories ? 'Show Less' : 'View All'}
                                </button>
                            ) : null}
                        </div>
                        <div className="ve-home-exam-grid" aria-label="Exam categories">
                            {visibleExamCategories.map((category) => {
                                const isActive = category.tone === 'active' || category.tone === 'current';
                                const isComing = category.tone === 'coming';
                                const canSwitch = category.action_type === 'switch_exam' && !isComing;

                                return (
                                    <article
                                        key={category.id || category.title}
                                        className={clsx(
                                            've-home-exam-card',
                                            isActive && 've-home-exam-card--active',
                                            isComing && 've-home-exam-card--coming'
                                        )}
                                        aria-disabled={isComing}
                                    >
                                        <div className="ve-home-exam-card__header">
                                            <div className={clsx(
                                                've-home-exam-card__logo-container',
                                                category.logoUrl ? 've-home-exam-card__logo-container--plain' : category.bgColor
                                            )}>
                                                {category.logoUrl ? (
                                                    <img src={category.logoUrl} alt={category.title} className="ve-home-exam-card__logo-image" />
                                                ) : (
                                                    <div className="ve-home-exam-card__logo-placeholder">SVG</div>
                                                )}
                                            </div>
                                            <span className={clsx('ve-home-exam-card__badge', category.badgeBg, category.badgeText)}>
                                                {category.status}
                                            </span>
                                        </div>
                                        
                                        <div className="ve-home-exam-card__content">
                                            <h3 className="ve-home-exam-card__title">{category.title}</h3>
                                            {category.subtitle ? (
                                                <p className="ve-home-exam-card__subtitle">{category.subtitle}</p>
                                            ) : null}
                                            {category.description ? (
                                                <p className="ve-home-exam-card__description">{category.description}</p>
                                            ) : null}
                                        </div>

                                        {canSwitch ? (
                                            <button
                                                type="button"
                                                className="ve-home-exam-card__action"
                                                onClick={() => handleCategoryPress(category)}
                                            >
                                                {category.cta_label || 'Change Now'}
                                                <ArrowRight className="h-4 w-4" />
                                            </button>
                                        ) : null}
                                        
                                        {isComing && (
                                            <div className="ve-home-exam-card__coming-overlay">
                                                <span className="ve-home-exam-card__coming-text">Coming Soon</span>
                                            </div>
                                        )}
                                    </article>
                                );
                            })}
                        </div>
                        </section>

                        {renderReferralCard('ve-home-mobile-only')}
                    </div>

                    <aside className="ve-home-side">
                        {renderReferralCard('ve-home-desktop-only')}

                        <section className="ve-home-assistant-card ve-home-desktop-only">
                        <div className="ve-home-assistant-card__copy">
                            <p className="ve-home-assistant-card__eyebrow">AI Coach - Vini</p>
                            <h3 className="ve-home-assistant-card__title">{mentorLocked ? 'Unlock your coach' : "Hi! I'm Vini"}</h3>
                            <p className="ve-home-assistant-card__subtitle">
                                {mentorLocked
                                    ? 'Complete 1 Full, Expert, or PYQ mock to unlock mentor guidance.'
                                    : (coachWhySummary || coachSummary || 'Your AI study buddy is ready to help today.')}
                            </p>
                        </div>
                        <div className="ve-home-assistant-card__robot">
                            <MentorRobotIconWeb className="h-20 w-20" />
                        </div>
                        <button
                            type="button"
                            className="ve-home-assistant-card__button"
                            onClick={() => {
                                if (mentorLocked && diagnosticCard && onMockCardAction) {
                                    onMockCardAction(diagnosticCard);
                                    return;
                                }

                                if (onOpenVini) {
                                    onOpenVini();
                                    return;
                                }

                                if (onCoachAction) {
                                    onCoachAction(coachActionType, coachPayload);
                                }
                            }}
                        >
                            {mentorLocked ? (diagnosticCard?.cta_label || 'Open Mock') : (viniEnabled ? 'Ask Vini Anything' : coachPrimaryLabel)}
                            <ArrowRight className="h-4 w-4" />
                        </button>
                        </section>

                        {recentActivities.length ? (
                            <section className="ve-home-activity-card ve-home-desktop-only">
                            <div className="ve-home-section__header ve-home-section__header--tight">
                                <h2 className="ve-home-section__title ve-home-section__title--small">Recent Activity</h2>
                                <button type="button" className="ve-home-section__link" onClick={openHomeMock}>View All Activity</button>
                            </div>
                            <div className="ve-home-activity-list">
                                {recentActivities.map((item) => (
                                    <button
                                        key={item.id}
                                        type="button"
                                        className="ve-home-activity-item"
                                        onClick={() => onMockCardAction(item.action, item.action?.action_type === 'submitted_mock' ? 'result' : null)}
                                    >
                                        <span className={clsx('ve-home-activity-item__icon', `is-${item.tone}`)}>
                                            {item.tone === 'success'
                                                ? <CheckCircle2 className="h-4 w-4" />
                                                : item.tone === 'warning'
                                                    ? <Clock3 className="h-4 w-4" />
                                                    : <Activity className="h-4 w-4" />}
                                        </span>
                                        <span className="ve-home-activity-item__copy">
                                            <span className="ve-home-activity-item__title">{item.title}</span>
                                            <span className="ve-home-activity-item__meta">{item.meta}</span>
                                        </span>
                                        <ChevronRight className="h-4 w-4 ve-home-activity-item__arrow" />
                                    </button>
                                ))}
                            </div>
                            </section>
                        ) : null}
                    </aside>
                </div>
            </div>
        </div>
    );
}

function AppPageBannerWeb({ title, subtitle, icon: Icon = Sparkles, rightContent = null, className = '', subtitleLines = 2, branding = null, avatarUrl = '', avatarName = '' }) {
    const logoUrl = branding?.app_logo_url || branding?.website_logo_url || null;
    const brandInitial = branding?.brand_initial || 'V';

    return (
        <section className={clsx('app-page-banner', className)}>
            <div className="app-page-banner__gradient" />
            <div className="app-page-banner__inner">
                <div className="app-page-banner__brand-row">
                    <div className="app-page-banner__brand-mark">
                        {logoUrl ? (
                            <img src={logoUrl} alt="Product logo" className="app-page-banner__brand-image" />
                        ) : (
                            <span className="app-page-banner__brand-initial">{brandInitial}</span>
                        )}
                    </div>
                    <div className="app-page-banner__copy">
                        <h1 className="app-page-banner__title">{title}</h1>
                        <p className="app-page-banner__subtitle" style={{ WebkitLineClamp: subtitleLines }}>
                            {subtitle}
                        </p>
                    </div>
                </div>
                {rightContent || (
                    avatarUrl ? (
                        <img src={avatarUrl} alt={avatarName || title} className="app-page-banner__avatar" />
                    ) : (
                        <div className="app-page-banner__icon-wrap">
                            <Icon className="h-6 w-6" />
                        </div>
                    )
                )}
            </div>
        </section>
    );
}

function isMeaningfulCommunityPost(item) {
    const title = String(item?.title || '').trim();
    const body = String(item?.description || item?.body || item?.content || '').trim();
    const combined = `${title} ${body}`.trim();

    if (combined.length < 10) {
        return false;
    }

    const lower = combined.toLowerCase();
    const badPatterns = [
        /^(h|s|j|x|z){4,}$/i,
        /hshshs/i,
        /jssushvd/i,
        /test\s*test/i,
        /^dummy/i,
    ];

    return !badPatterns.some((pattern) => pattern.test(lower));
}

function getCommunityTextPreview(doubt) {
    const description = String(doubt?.description || doubt?.body || doubt?.content || '').trim();
    return description;
}

function getCommunityTitle(doubt) {
    const title = String(doubt?.title || '').trim();
    if (title) {
        return title;
    }

    const preview = getCommunityTextPreview(doubt);
    if (!preview) {
        return 'Community Update';
    }

    return preview.length > 68 ? `${preview.slice(0, 68).trim()}...` : preview;
}

function slugifyCommunityValue(value) {
    return String(value || '')
        .trim()
        .toLowerCase()
        .replace(/\s+/g, ' ');
}

function labelizeCommunityValue(value) {
    return String(value || '')
        .trim()
        .split(/\s+/)
        .filter(Boolean)
        .map((chunk) => chunk.charAt(0).toUpperCase() + chunk.slice(1))
        .join(' ');
}

function getCommunityVisibleTags(doubt, limit = 3) {
    return Array.from(
        new Set(
            (Array.isArray(doubt?.tags) ? doubt.tags : [])
                .map((tag) => String(tag || '').trim())
                .filter(Boolean)
        )
    ).slice(0, limit);
}

function getCommunityStatus(doubt) {
    const solved = Boolean(doubt?.isSolved);
    return solved
        ? { label: 'Solved', tone: 'solved' }
        : { label: 'Unsolved', tone: 'unsolved' };
}

function buildCommunityFilterOptions(items, currentFilter = 'all') {
    const baseOptions = [
        { value: 'all', label: 'All' },
        { value: 'solved', label: 'Solved' },
        { value: 'unsolved', label: 'Unsolved' },
    ];

    const tagCounts = new Map();

    items.forEach((item) => {
        getCommunityVisibleTags(item, 6).forEach((tag) => {
            const normalized = slugifyCommunityValue(tag);
            if (!normalized || normalized.length < 2) {
                return;
            }

            tagCounts.set(normalized, {
                value: normalized,
                label: tag,
                count: (tagCounts.get(normalized)?.count || 0) + 1,
            });
        });
    });

    const preferredOrder = communityTagOptions.map((tag) => slugifyCommunityValue(tag));
    const dynamicOptions = Array.from(tagCounts.values())
        .sort((left, right) => {
            const leftIndex = preferredOrder.indexOf(left.value);
            const rightIndex = preferredOrder.indexOf(right.value);

            if (leftIndex !== -1 || rightIndex !== -1) {
                if (leftIndex === -1) return 1;
                if (rightIndex === -1) return -1;
                return leftIndex - rightIndex;
            }

            if (right.count !== left.count) {
                return right.count - left.count;
            }

            return left.label.localeCompare(right.label);
        })
        .map((item) => ({ value: item.value, label: item.label }));

    const optionMap = new Map(baseOptions.map((option) => [option.value, option]));
    dynamicOptions.forEach((option) => optionMap.set(option.value, option));

    if (!optionMap.has(currentFilter) && !['all', 'solved', 'unsolved'].includes(currentFilter)) {
        optionMap.set(currentFilter, {
            value: currentFilter,
            label: labelizeCommunityValue(currentFilter),
        });
    }

    return Array.from(optionMap.values());
}

function buildCommunityInsights(items) {
    const tagCounts = new Map();
    const contributorMap = new Map();
    let totalAnswers = 0;
    let solvedCount = 0;
    let activeToday = 0;

    items.forEach((item) => {
        const answers = Number(item?.repliesCount || 0);
        totalAnswers += Math.max(0, answers);

        if (item?.isSolved) {
            solvedCount += 1;
        }

        const createdAtValue = item?.createdAt ? Date.parse(item.createdAt) : NaN;
        if (Number.isFinite(createdAtValue) && Date.now() - createdAtValue <= 24 * 60 * 60 * 1000) {
            activeToday += 1;
        }

        getCommunityVisibleTags(item, 8).forEach((tag) => {
            const normalized = slugifyCommunityValue(tag);
            if (!normalized) {
                return;
            }

            tagCounts.set(normalized, {
                label: tag,
                count: (tagCounts.get(normalized)?.count || 0) + 1,
            });
        });

        const userName = String(item?.user?.name || 'Community Member').trim();
        const contributorKey = `${userName}-${item?.user?.id || userName}`;
        const existing = contributorMap.get(contributorKey) || {
            id: contributorKey,
            name: userName,
            initials: getInitials(userName),
            posts: 0,
            answers: 0,
            score: 0,
        };

        existing.posts += 1;
        existing.answers += answers;
        existing.score = existing.posts * 10 + existing.answers;
        contributorMap.set(contributorKey, existing);
    });

    const topTags = Array.from(tagCounts.values())
        .sort((left, right) => right.count - left.count || left.label.localeCompare(right.label))
        .slice(0, 8);

    const topContributors = Array.from(contributorMap.values())
        .sort((left, right) => right.score - left.score || left.name.localeCompare(right.name))
        .slice(0, 4);

    return {
        totalPosts: items.length,
        solvedCount,
        totalAnswers,
        activeToday,
        topTags,
        topContributors,
    };
}

function getMockViewLabel(mockView) {
    if (mockView === 'full') return 'Full Mock';
    if (mockView === 'subject') return 'Subject';
    if (mockView === 'topic') return 'Topic';
    if (mockView === 'pyq') return 'PYQ';
    if (mockView === 'result') return 'Result Analysis';
    return '';
}


function ProfilePage({
    bootstrap,
    busy,
    onOpenUpgrade,
    onSave,
    onVerifyProfileUpdate,
    onResendProfileUpdateOtp,
    onChangePassword,
    onRequestAccountDeletion,
    onWithdrawAccountDeletion,
    onLogout,
    theme = 'light',
    onToggleTheme,
    onOpenNotifications,
    notificationUnreadCount = 0,
}) {
    const location = useLocation();
    const navigate = useNavigate();
    const initialState = profileStateDistricts[bootstrap.user.state] ? bootstrap.user.state : '';
    const initialDistrict = initialState && profileStateDistricts[initialState]?.includes(bootstrap.user.district || '')
        ? bootstrap.user.district
        : '';
    const [screen, setScreen] = useState('main');
    const [notice, setNotice] = useState('');
    const [avatarFile, setAvatarFile] = useState(null);
    const [avatarPreview, setAvatarPreview] = useState(bootstrap.user.avatar_url || '');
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
    const [accountDeletionRequest, setAccountDeletionRequest] = useState(bootstrap.user.account_deletion_request || null);
    const [profileUpdateVerification, setProfileUpdateVerification] = useState(bootstrap.user.profile_update_verification || null);
    const [profileOtp, setProfileOtp] = useState('');
    const [profileOtpBusy, setProfileOtpBusy] = useState(false);
    const [deleteConfirmVisible, setDeleteConfirmVisible] = useState(false);
    const [deleteBusy, setDeleteBusy] = useState(false);
    const [deleteErrors, setDeleteErrors] = useState({});
    const [deleteForm, setDeleteForm] = useState({
        current_password: '',
        confirmation: '',
    });
    const [logoutConfirmVisible, setLogoutConfirmVisible] = useState(false);
    const [examChangeConfirmVisible, setExamChangeConfirmVisible] = useState(false);
    const [examChangeTarget, setExamChangeTarget] = useState(null);
    const editAvatarInputRef = useRef(null);
    const committedExamIdRef = useRef(String(bootstrap.catalog.exam_id || bootstrap.user.selected_exam_id || ''));
    const isPremium = bootstrap.user.plan_type === 'premium';
    const examOptions = getProfileExamOptions(bootstrap);
    const districtOptions = useMemo(() => profileStateDistricts[profileForm.state] || [], [profileForm.state]);
    const ThemeIcon = theme === 'light' ? Moon : Sun;
    const branding = bootstrap.platform?.branding || null;
    const logoUrl = branding?.app_logo_url || branding?.website_logo_url || null;
    const brandInitial = branding?.brand_initial || getInitials(bootstrap.user?.name || 'Vertex Exam').slice(0, 1);
    const unreadCount = Number(notificationUnreadCount || bootstrap.notifications_meta?.unread_count || countUnreadNotifications(bootstrap.notifications || []));
    const profileName = bootstrap.user?.name || 'Student';
    const firstName = bootstrap.user?.name?.split(' ')?.[0] || 'Student';
    const selectedExamOption = examOptions.find((exam) => String(exam.value) === String(profileForm.selected_exam_id));
    const selectedExamLabel = selectedExamOption
        ? `${selectedExamOption.label} Aspirant`
        : (bootstrap.user?.selected_exam ? `${bootstrap.user.selected_exam} Aspirant` : '--');
    const planLabel = formatProfilePlanLabel(bootstrap.user.plan_type);
    const planEndsAt = formatProfileDateLabel(bootstrap.user.premium_ends_at || bootstrap.user.trial_ends_at || null);
    const coinsBalance = toNonNegativeNumber(bootstrap.user?.coins_left ?? bootstrap.user?.coins ?? bootstrap.wallet?.coins_balance ?? bootstrap.referral?.coins ?? null, null);
    const coinsLine = formatCoins(bootstrap.user, bootstrap.wallet);
    const pricingPreview = useMemo(() => buildProfilePricingPreview(bootstrap.pricing), [bootstrap.pricing]);

    useEffect(() => {
        const nextCommittedExamId = String(bootstrap.catalog.exam_id || bootstrap.user.selected_exam_id || '');
        if (nextCommittedExamId) {
            committedExamIdRef.current = nextCommittedExamId;
        }
    }, [bootstrap.catalog.exam_id, bootstrap.user.selected_exam_id]);

    useEffect(() => {
        const params = new URLSearchParams(location.search || '');
        const switchExamId = params.get('switch_exam_id');
        if (!switchExamId) {
            return;
        }

        const matchedExam = examOptions.find((exam) => String(exam.value) === String(switchExamId));
        if (!matchedExam) {
            navigate('/profile', { replace: true });
            return;
        }

        if (String(committedExamIdRef.current || '') === String(matchedExam.value || '')) {
            navigate('/profile', { replace: true });
            return;
        }

        setScreen('edit');
        setProfileForm((current) => ({ ...current, selected_exam_id: String(matchedExam.value) }));
        setExamChangeTarget(matchedExam);
        setExamChangeConfirmVisible(true);
        navigate('/profile', { replace: true });
    }, [examOptions, location.search, navigate]);

    const dailyLimitLabel = getProfileDailyLimitLabel(bootstrap.plan_rule);
    const termsUrl = buildProfileWebsiteUrl('/terms-and-conditions');
    const privacyUrl = buildProfileWebsiteUrl('/privacy-policy');
    const contactUsUrl = buildProfileWebsiteUrl('/contact-us');
    const refundCancellationUrl = buildProfileWebsiteUrl('/refund-and-cancellation');
    const supportEmail = `${branding?.support_email || bootstrap?.platform?.branding?.support_email || ''}`.trim();
    const supportWhatsapp = `${branding?.support_whatsapp || bootstrap?.platform?.branding?.support_whatsapp || ''}`.trim();
    const faqUrl = `${branding?.faq_url || bootstrap?.platform?.branding?.faq_url || ''}`.trim();
    const supportWhatsappUrl = supportWhatsapp ? `https://wa.me/${supportWhatsapp.replace(/\D+/g, '')}` : '';
    const versionLabel = profileVersion || '--';
    const planButtonLabel = isPremium ? 'Plan History' : 'Upgrade Plan';
    const planDateLabel = isPremium ? planEndsAt : 'Not available';
    const heroBadgeLabel = isPremium ? 'Premium User' : `${planLabel} Plan`;
    const planCardTitle = pricingPreview.length
        ? (isPremium ? 'Live Renewal Pricing' : 'Live Upgrade Pricing')
        : (isPremium ? 'Plan Details' : 'Upgrade Plan');
    const referralInvite = buildReferralInvitePayload(bootstrap.user, branding);
    const invitedCount = Number(bootstrap.referral?.invited || 0);
    const convertedCount = Number(bootstrap.referral?.converted || 0);
    const premiumDaysEarned = Number(bootstrap.referral?.premium_days_earned || 0);
    const referralMetricItems = [
        { key: 'invited', label: 'Invited', value: invitedCount },
        { key: 'converted', label: 'Converted', value: convertedCount },
        { key: 'premium-days', label: 'Premium Days', value: premiumDaysEarned },
    ];
    const signupRewardCoins = Number(bootstrap.referral?.reward_rules?.signup_coins || 2);
    const halfYearlyReferralDays = Number(bootstrap.referral?.reward_rules?.half_yearly_premium_days || 15);
    const yearlyReferralDays = Number(bootstrap.referral?.reward_rules?.yearly_premium_days || 30);
    const deletionScheduledLabel = formatProfileDateLabel(accountDeletionRequest?.scheduled_for);
    const summaryBlocks = [
        { key: 'coins', label: 'Coins Left', value: coinsBalance === null ? '--' : String(coinsBalance), icon: Wallet, tone: 'orange' },
        { key: 'plan', label: 'Plan Status', value: planLabel || '--', icon: Crown, tone: 'orange' },
        { key: 'limit', label: 'Daily Limit', value: dailyLimitLabel, icon: Gauge, tone: 'orange' },
    ];
    const accountSummaryRows = [
        { label: 'Plan', value: planLabel || '--', icon: Crown, tone: 'orange' },
        { label: 'Valid Till', value: planEndsAt === '--' ? 'Not available' : planEndsAt, icon: TimerReset, tone: 'purple' },
        { label: 'Coins Left', value: coinsBalance === null ? '--' : `${coinsBalance} coins`, icon: Wallet, tone: 'gold' },
        { label: 'Daily Limit', value: dailyLimitLabel, icon: Gauge, tone: 'green' },
    ];

    const openExternalUrl = (url, fallbackMessage) => {
        if (!url) {
            setNotice(fallbackMessage);
            return;
        }

        if (/^mailto:/i.test(url)) {
            window.location.assign(url);
            return;
        }

        try {
            const parsedUrl = new URL(url, window.location.origin);
            if (parsedUrl.origin === window.location.origin) {
                window.location.assign(parsedUrl.toString());
                return;
            }
        } catch {
            // Fall through to popup/open handling below.
        }

        const opened = window.open(url, '_blank', 'noopener,noreferrer');
        if (!opened) {
            window.location.assign(url);
        }
    };

    const handleManagePlan = () => {
        if (bootstrap.upgrade?.manage_url) {
            window.location.assign(bootstrap.upgrade.manage_url);
            return;
        }

        onOpenUpgrade?.('Account upgrades are managed securely on the website.');
    };

    const requestExamChange = (nextExamId) => {
        const normalizedExamId = String(nextExamId || '').trim();
        if (!normalizedExamId) {
            return;
        }

        const matchedExam = examOptions.find((exam) => String(exam.value) === normalizedExamId);
        if (!matchedExam) {
            setNotice('Selected exam is not available right now.');
            return;
        }

        if (String(committedExamIdRef.current || '') === normalizedExamId) {
            setExamChangeConfirmVisible(false);
            setExamChangeTarget(null);
            setProfileForm((current) => ({ ...current, selected_exam_id: normalizedExamId }));
            return;
        }

        setProfileForm((current) => ({ ...current, selected_exam_id: normalizedExamId }));
        setExamChangeTarget(matchedExam);
        setExamChangeConfirmVisible(true);
    };

    const cancelExamChange = () => {
        setProfileForm((current) => ({ ...current, selected_exam_id: String(committedExamIdRef.current || '') }));
        setExamChangeTarget(null);
        setExamChangeConfirmVisible(false);
    };

    const confirmExamChange = async () => {
        if (!examChangeTarget?.value) {
            cancelExamChange();
            return;
        }

        setExamChangeConfirmVisible(false);

        try {
            await submitProfile({ selected_exam_id: String(examChangeTarget.value) });
        } finally {
            setExamChangeTarget(null);
        }
    };

    const handleContactSupport = () => {
        if (supportWhatsappUrl) {
            openExternalUrl(supportWhatsappUrl, 'Support contact is not configured yet.');
            return;
        }

        if (supportEmail) {
            openExternalUrl(`mailto:${supportEmail}`, 'Support contact is not configured yet.');
            return;
        }

        setNotice('Support contact is not configured yet.');
    };

    const handleReportIssue = () => {
        if (supportEmail) {
            openExternalUrl(`mailto:${supportEmail}?subject=${encodeURIComponent('Vertex Exam App Issue')}`, 'Issue reporting is not configured yet.');
            return;
        }

        setNotice('Issue reporting is not configured yet.');
    };

    const handleBillingHelp = () => {
        if (refundCancellationUrl) {
            openExternalUrl(refundCancellationUrl, 'Refund and cancellation page is not available right now.');
            return;
        }

        if (supportEmail) {
            openExternalUrl(`mailto:${supportEmail}?subject=${encodeURIComponent('Refund / Cancellation / Billing Help')}`, 'Billing help contact is not configured yet.');
            return;
        }

        setNotice('Billing help contact is not configured yet.');
    };

    const handleShareReferral = async () => {
        const result = await shareReferralInvite(referralInvite);

        if (result === 'copied_message') {
            setNotice('Referral invite copied. Share it with your friends.');
            return;
        }

        if (result === 'shared') {
            setNotice('Referral invite opened.');
            return;
        }

        if (result === 'missing') {
            setNotice('Referral code is not available right now.');
            return;
        }

        if (result === 'unsupported') {
            setNotice('Sharing is not supported on this device right now.');
        }
    };

    const handleCopyReferralCode = async () => {
        if (!referralInvite.referralCode) {
            setNotice('Referral code is not available right now.');
            return;
        }

        const copied = await copyTextToClipboard(referralInvite.referralCode);
        setNotice(copied ? 'Referral code copied.' : 'Could not copy referral code right now.');
    };

    const handleLogoutConfirm = async () => {
        try {
            await onLogout();
            setLogoutConfirmVisible(false);
        } catch {
            setLogoutConfirmVisible(false);
        }
    };

    useEffect(() => {
        if (profileForm.district && !districtOptions.includes(profileForm.district)) {
            setProfileForm((current) => current.district ? {
                ...current,
                district: '',
            } : current);
        }
    }, [districtOptions, profileForm.district]);

    useEffect(() => {
        if (avatarFile) {
            return undefined;
        }

        setAvatarPreview(bootstrap.user.avatar_url || '');
        return undefined;
    }, [avatarFile, bootstrap.user.avatar_url]);

    useEffect(() => {
        setAccountDeletionRequest(bootstrap.user.account_deletion_request || null);
    }, [bootstrap.user.account_deletion_request]);

    useEffect(() => {
        setProfileUpdateVerification(bootstrap.user.profile_update_verification || null);
    }, [bootstrap.user.profile_update_verification]);

    useEffect(() => {
        if (!notice) return undefined;
        const timeout = window.setTimeout(() => setNotice(''), 2200);
        return () => window.clearTimeout(timeout);
    }, [notice]);

    const profilePhoneChanged = normalizeProfilePhoneValue(profileForm.phone, bootstrap.user.phone_country_code)
        !== normalizeProfilePhoneValue(bootstrap.user.phone, bootstrap.user.phone_country_code);
    const profilePrimaryActionLabel = profileUpdateVerification
        ? 'Submit Changes'
        : (profilePhoneChanged ? 'Send OTP' : 'Submit Changes');
    const profilePrimaryActionBusyLabel = profileUpdateVerification
        ? 'Submitting...'
        : (profilePhoneChanged ? 'Sending OTP...' : 'Submitting...');

    const onAvatarSelected = (event) => {
        const file = event.target.files?.[0];
        if (!file) return;

        setAvatarFile(file);
        setAvatarPreview(URL.createObjectURL(file));
        setAvatarUploadProgress(null);
    };

    const submitProfile = async (overrides = {}) => {
        const selectedExamId = overrides.selected_exam_id ?? profileForm.selected_exam_id;
        const payload = new FormData();
        payload.append('name', profileForm.name);
        payload.append('phone', profileForm.phone);
        payload.append('state', profileForm.state);
        payload.append('district', profileForm.district);
        payload.append('selected_exam_id', selectedExamId);
        payload.append('preferred_language', bootstrap.user.preferred_language || 'english');
        if (bootstrap.user.target_exam_date) {
            payload.append('target_exam_date', bootstrap.user.target_exam_date);
        }
        if (avatarFile) {
            payload.append('avatar', avatarFile);
        }

        try {
            if (avatarFile) {
                setAvatarUploadProgress(0);
            } else {
                setAvatarUploadProgress(null);
            }

            const response = await onSave(payload, {
                onProgress: (event) => {
                    const total = Number(event?.total || 0);
                    const loaded = Number(event?.loaded || 0);
                    if (total > 0) {
                        setAvatarUploadProgress(Math.max(0, Math.min(100, Math.round((loaded / total) * 100))));
                    }
                },
            });
            if (avatarFile) {
                setAvatarUploadProgress(100);
                await new Promise((resolve) => window.setTimeout(resolve, 320));
            }
            setAvatarUploadProgress(null);
            setAvatarFile(null);
            const refreshedBootstrap = response?.bootstrap || null;
            const refreshedUser = refreshedBootstrap?.user || null;
            const refreshedCatalog = refreshedBootstrap?.catalog || null;
            const refreshedInitialState = profileStateDistricts[refreshedUser?.state] ? refreshedUser.state : '';
            const refreshedInitialDistrict = refreshedInitialState && profileStateDistricts[refreshedInitialState]?.includes(refreshedUser?.district || '')
                ? refreshedUser.district
                : '';
            if (refreshedUser) {
                setProfileForm({
                    name: refreshedUser.name || '',
                    phone: refreshedUser.phone || '',
                    state: refreshedInitialState,
                    district: refreshedInitialDistrict,
                    selected_exam_id: String(refreshedCatalog?.exam_id || profileForm.selected_exam_id || ''),
                });
                committedExamIdRef.current = String(refreshedCatalog?.exam_id || refreshedUser?.selected_exam_id || profileForm.selected_exam_id || '');
                const latestAvatarUrl = appendClientAssetVersion(refreshedUser?.avatar_url || '', Date.now());
                if (latestAvatarUrl) {
                    setAvatarPreview(latestAvatarUrl);
                }
            }
            setProfileUpdateVerification(response?.verification || null);
            setProfileOtp('');
            if (response?.status === 'saved') {
                setScreen('main');
                setNotice(response?.message || 'Profile updated successfully.');
                return;
            }
            setNotice(response?.message || 'OTP sent to your WhatsApp number. Verify it to save phone number changes.');
        } catch (error) {
            setAvatarUploadProgress(null);
            setNotice(error?.response?.data?.message || error?.response?.data?.errors?.name?.[0] || error?.response?.data?.errors?.preferred_language?.[0] || 'Unable to update profile.');
        }
    };

    const submitProfileOtp = async () => {
        if (!profileUpdateVerification?.verification_token) {
            setNotice('No active profile update verification was found.');
            return;
        }

        const normalizedOtp = `${profileOtp || ''}`.replace(/\D+/g, '').slice(0, 6);

        if (!normalizedOtp) {
            setNotice('Enter the OTP sent to your WhatsApp number.');
            return;
        }

        try {
            setProfileOtpBusy(true);
            const response = await onVerifyProfileUpdate?.({
                verification_token: profileUpdateVerification.verification_token,
                otp: normalizedOtp,
            });
            const refreshedBootstrap = response?.bootstrap || null;
            const refreshedUser = refreshedBootstrap?.user || null;
            const refreshedCatalog = refreshedBootstrap?.catalog || null;
            const refreshedInitialState = profileStateDistricts[refreshedUser?.state] ? refreshedUser.state : '';
            const refreshedInitialDistrict = refreshedInitialState && profileStateDistricts[refreshedInitialState]?.includes(refreshedUser?.district || '')
                ? refreshedUser.district
                : '';
            const latestAvatarUrl = appendClientAssetVersion(refreshedUser?.avatar_url || '', Date.now());
            if (latestAvatarUrl) {
                setAvatarPreview(latestAvatarUrl);
            }
            if (refreshedUser) {
                setProfileForm({
                    name: refreshedUser.name || '',
                    phone: refreshedUser.phone || '',
                    state: refreshedInitialState,
                    district: refreshedInitialDistrict,
                    selected_exam_id: String(refreshedCatalog?.exam_id || profileForm.selected_exam_id || ''),
                });
                committedExamIdRef.current = String(refreshedCatalog?.exam_id || refreshedUser?.selected_exam_id || profileForm.selected_exam_id || '');
            }
            setAvatarFile(null);
            setProfileUpdateVerification(null);
            setProfileOtp('');
            setScreen('main');
            setNotice(response?.message || 'Profile updated successfully.');
        } catch (error) {
            const actionMessage = getActionErrorMessage(error, 'Unable to verify profile OTP.');
            setNotice(actionMessage);

            const verificationError = error?.response?.data?.errors?.verification_token?.[0] || '';
            if (verificationError) {
                setProfileUpdateVerification(null);
            }
        } finally {
            setProfileOtpBusy(false);
        }
    };

    const resendProfileOtp = async () => {
        if (!profileUpdateVerification?.verification_token) {
            setNotice('No active profile update verification was found.');
            return;
        }

        try {
            const response = await onResendProfileUpdateOtp?.({
                verification_token: profileUpdateVerification.verification_token,
            });
            setProfileUpdateVerification(response?.verification || profileUpdateVerification);
            setNotice(response?.message || 'A fresh OTP has been sent to your WhatsApp number.');
        } catch (error) {
            setNotice(getActionErrorMessage(error, 'Unable to resend OTP right now.'));
        }
    };

    const submitPassword = async () => {
        const errors = validateProfilePasswordForm(passwordForm);
        setPasswordErrors(errors);
        if (Object.keys(errors).length > 0) {
            return;
        }

        try {
            await onChangePassword({
                old_password: passwordForm.old_password,
                new_password: passwordForm.new_password,
                new_password_confirmation: passwordForm.confirm_password,
            });
            setPasswordForm({
                old_password: '',
                new_password: '',
                confirm_password: '',
            });
            setPasswordErrors({});
            setNotice('Password updated successfully.');
            setScreen('main');
        } catch (error) {
            setNotice(error?.response?.data?.message || error?.response?.data?.errors?.old_password?.[0] || error?.response?.data?.errors?.new_password?.[0] || 'Unable to update password.');
            setPasswordErrors((current) => ({
                ...current,
                old_password: error?.response?.data?.message || error?.response?.data?.errors?.old_password?.[0] || 'Unable to update password.',
            }));
        }
    };

    const closeDeleteRequestModal = () => {
        setDeleteConfirmVisible(false);
        setDeleteErrors({});

        if (!accountDeletionRequest) {
            setDeleteForm({
                current_password: '',
                confirmation: '',
            });
        }
    };

    const submitDeleteRequest = async () => {
        const nextErrors = {};

        if (!deleteForm.current_password.trim()) {
            nextErrors.current_password = 'Enter your current password.';
        }

        if (deleteForm.confirmation.trim() !== 'DELETE') {
            nextErrors.confirmation = 'Type DELETE to confirm account deletion.';
        }

        setDeleteErrors(nextErrors);
        if (Object.keys(nextErrors).length > 0) {
            return;
        }

        try {
            setDeleteBusy(true);
            const response = await onRequestAccountDeletion?.({
                current_password: deleteForm.current_password,
                confirmation: deleteForm.confirmation,
            });

            setAccountDeletionRequest(response?.deletion_request || null);
            setDeleteForm({
                current_password: '',
                confirmation: '',
            });
            setDeleteErrors({});
            setNotice(response?.message || 'Your account deletion has been scheduled.');
        } catch (error) {
            setDeleteErrors({
                current_password: error?.response?.data?.errors?.current_password?.[0] || '',
                confirmation: error?.response?.data?.errors?.confirmation?.[0] || '',
            });
            setNotice(getActionErrorMessage(error, 'Unable to schedule account deletion.'));
        } finally {
            setDeleteBusy(false);
        }
    };

    const withdrawDeleteRequest = async () => {
        try {
            setDeleteBusy(true);
            await onWithdrawAccountDeletion?.();
            setAccountDeletionRequest(null);
            setDeleteConfirmVisible(false);
            setDeleteForm({
                current_password: '',
                confirmation: '',
            });
            setDeleteErrors({});
            setNotice('Your account deletion request has been withdrawn.');
        } catch (error) {
            setNotice(getActionErrorMessage(error, 'Unable to withdraw the delete request.'));
        } finally {
            setDeleteBusy(false);
        }
    };

    if (screen === 'edit') {
        return (
            <ProfileSubScreen
                title="Edit Profile"
                onBack={() => setScreen('main')}
                footer={(
                    <button
                        type="button"
                        disabled={busy || profileOtpBusy}
                        onClick={profilePhoneChanged && profileUpdateVerification ? submitProfileOtp : submitProfile}
                        className="w-full rounded-[14px] px-4 py-3 text-sm font-semibold text-white transition duration-150 active:scale-[0.98]"
                        style={{ background: 'var(--accent)' }}
                    >
                        {(busy || profileOtpBusy) ? profilePrimaryActionBusyLabel : profilePrimaryActionLabel}
                    </button>
                )}
            >
                <div className="flex items-center gap-4 rounded-[18px] border p-4" style={{ borderColor: 'var(--border-strong)', background: 'var(--surface-soft)' }}>
                    <ProfileAvatar avatarUrl={avatarPreview} name={profileForm.name} editable onTrigger={() => editAvatarInputRef.current?.click()} uploadProgress={avatarUploadProgress} />
                    <div className="min-w-0 flex-1">
                        <p className="text-base font-semibold" style={{ color: 'var(--text-strong)' }}>{profileForm.name}</p>
                        <p className="mt-1 text-xs" style={{ color: 'var(--text-soft)' }}>Upload or change your profile image</p>
                    </div>
                    <input ref={editAvatarInputRef} type="file" accept="image/*" className="hidden" onChange={onAvatarSelected} />
                </div>

                <div className="space-y-3">
                    <ProfileInput label="Name" value={profileForm.name} onChange={(event) => setProfileForm((current) => ({ ...current, name: event.target.value }))} />
                    <ProfileInput label="WhatsApp Number" value={profileForm.phone} onChange={(event) => setProfileForm((current) => ({ ...current, phone: event.target.value }))} inputMode="numeric" />
                    <ProfileInput label="Email ID" value={bootstrap.user.email || ''} readOnly disabled />
                    <p className="rounded-[14px] border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                        Contact support to edit the email id.
                    </p>
                    <ProfileSelect
                        label="State"
                        value={profileForm.state}
                        placeholder="Select State"
                        onChange={(value) => setProfileForm((current) => ({ ...current, state: value, district: '' }))}
                        options={Object.keys(profileStateDistricts).map((state) => ({ value: state, label: state }))}
                    />
                    <ProfileSelect
                        label="District"
                        value={profileForm.district}
                        placeholder={profileForm.state ? 'Select District' : 'Select State First'}
                        onChange={(value) => setProfileForm((current) => ({ ...current, district: value }))}
                        options={districtOptions.map((district) => ({ value: district, label: district }))}
                        disabled={!profileForm.state}
                    />
                    <ProfileSelect
                        label="Target Exam"
                        value={profileForm.selected_exam_id}
                        onChange={(value) => requestExamChange(value)}
                        options={examOptions}
                    />
                    <p className="rounded-[14px] border border-orange-200 bg-orange-50 px-4 py-3 text-sm text-orange-900">
                        WhatsApp OTP is required only when you change your mobile number.
                    </p>
                    {profileUpdateVerification ? (
                        <div className="space-y-3 rounded-[18px] border border-orange-200 bg-orange-50 p-4">
                            <div>
                                <h3 className="text-[15px] font-semibold text-orange-900">Verify Profile Changes</h3>
                                <p className="mt-1 text-sm text-orange-800">
                                    OTP sent to {profileUpdateVerification.destination || 'your WhatsApp number'}. Enter it below, then press Submit Changes to finish saving your mobile number update.
                                </p>
                            </div>
                            <div className="space-y-3">
                                <ProfileInput label="OTP" value={profileOtp} onChange={(event) => setProfileOtp(event.target.value)} inputMode="numeric" maxLength={6} />
                                <div className="flex flex-wrap gap-3">
                                    <button type="button" className="ve-profile-modal__button is-cancel" onClick={resendProfileOtp} disabled={busy || profileOtpBusy}>
                                        Resend OTP
                                    </button>
                                </div>
                            </div>
                        </div>
                    ) : null}
                </div>
            </ProfileSubScreen>
        );
    }

    if (screen === 'password') {
        return (
            <ProfileSubScreen
                title="Change Password"
                onBack={() => setScreen('main')}
                footer={(
                    <button
                        type="button"
                        disabled={busy}
                        onClick={submitPassword}
                        className="w-full rounded-[14px] px-4 py-3 text-sm font-semibold text-white transition duration-150 active:scale-[0.98]"
                        style={{ background: 'var(--accent)' }}
                    >
                        {busy ? 'Saving...' : 'Save Changes'}
                    </button>
                )}
            >
                <div className="space-y-3">
                    <ProfileInput label="Old Password" type="password" value={passwordForm.old_password} onChange={(event) => setPasswordForm((current) => ({ ...current, old_password: event.target.value }))} error={passwordErrors.old_password} />
                    <ProfileInput label="New Password" type="password" value={passwordForm.new_password} onChange={(event) => setPasswordForm((current) => ({ ...current, new_password: event.target.value }))} error={passwordErrors.new_password} />
                    <ProfileInput label="Confirm Password" type="password" value={passwordForm.confirm_password} onChange={(event) => setPasswordForm((current) => ({ ...current, confirm_password: event.target.value }))} error={passwordErrors.confirm_password} />
                    <div className="rounded-[16px] border p-3" style={{ borderColor: 'var(--border-strong)', background: 'var(--surface-soft)' }}>
                        <p className="text-[12px] font-semibold" style={{ color: 'var(--text-strong)' }}>Password rules</p>
                        <div className="mt-2 space-y-1 text-[12px]" style={{ color: 'var(--text-soft)' }}>
                            <p>Minimum 8 characters</p>
                            <p>Include at least 1 number</p>
                            <p>Include at least 1 special character</p>
                        </div>
                    </div>
                </div>
            </ProfileSubScreen>
        );
    }

    return (
        <div className="ve-profile-page">
            <StudentMainHeader
                tone="profile"
                branding={branding}
                title="Profile"
                subtitle="Manage your account."
                actions={(
                    <>
                        <StudentHeaderIconButton label="Toggle theme" onClick={() => onToggleTheme?.()}>
                            <ThemeIcon className="h-5 w-5" />
                        </StudentHeaderIconButton>
                        <StudentHeaderIconButton
                            label="Notifications"
                            onClick={() => onOpenNotifications?.()}
                            className="student-header__desktop-action student-header__action--notification"
                        >
                            <Bell className="h-5 w-5" />
                            {unreadCount > 0 ? <span className="student-header__dot">{unreadCount > 9 ? '9+' : unreadCount}</span> : null}
                        </StudentHeaderIconButton>
                        <StudentHeaderIconButton
                            label={`Edit profile for ${profileName}`}
                            onClick={() => setScreen('edit')}
                            className="student-header__desktop-action"
                        >
                            <HeaderAvatarBadge avatarUrl={avatarPreview} name={profileName} className="ve-profile-header__profile-badge" />
                        </StudentHeaderIconButton>
                    </>
                )}
            />

            <div className="ve-profile-shell">
                <div className="ve-profile-layout">
                    <main className="ve-profile-main">
                        <section className="ve-profile-hero">
                            <div className="ve-profile-hero__avatar-wrap">
                                {avatarPreview ? (
                                    <img src={avatarPreview} alt={profileForm.name} className="ve-profile-hero__avatar-image" />
                                ) : (
                                    <div className="ve-profile-hero__avatar-fallback">{getInitials(profileForm.name)}</div>
                                )}
                                <button type="button" className="ve-profile-hero__avatar-edit" onClick={() => setScreen('edit')} aria-label="Edit avatar">
                                    {avatarPreview ? <Pencil className="h-3 w-3" /> : <Plus className="h-3 w-3" />}
                                </button>
                            </div>

                            <div className="ve-profile-hero__copy">
                                <h2 className="ve-profile-hero__name">{profileName}</h2>
                                <p className="ve-profile-hero__exam">{selectedExamLabel}</p>
                                <div className="ve-profile-hero__badge-row">
                                    <span className="ve-profile-hero__badge">
                                        <Crown className="h-[13px] w-[13px]" />
                                        <span>{heroBadgeLabel}</span>
                                    </span>
                                </div>
                                <div className="ve-profile-hero__coins">
                                    <Wallet className="h-[14px] w-[14px]" />
                                    <span>{coinsLine}</span>
                                </div>
                            </div>

                            <div className="ve-profile-hero__plan-card">
                                <Sparkles className="ve-profile-hero__plan-icon" />
                                <div className="ve-profile-hero__plan-copy">
                                    <p className="ve-profile-hero__plan-label">{isPremium ? 'Valid Till' : 'Plan Status'}</p>
                                    <strong className="ve-profile-hero__plan-value">{isPremium ? planDateLabel : planLabel}</strong>
                                </div>
                                <button type="button" className="ve-profile-hero__plan-button" onClick={handleManagePlan}>
                                    {planButtonLabel}
                                </button>
                            </div>
                        </section>

                        <section className="ve-profile-summary">
                            <div className="ve-profile-summary__grid">
                                {summaryBlocks.map((item) => (
                                    <div key={item.key} className="ve-profile-summary__block">
                                        <div className="ve-profile-summary__icon-wrap">
                                            <item.icon className="h-[15px] w-[15px]" />
                                        </div>
                                        <div className="ve-profile-summary__copy">
                                            <span className="ve-profile-summary__label">{item.label}</span>
                                            <strong className="ve-profile-summary__value">{item.value || '--'}</strong>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </section>

                        <section className="ve-profile-card">
                            <h3 className="ve-profile-card__title">Refer &amp; Earn</h3>
                            <div
                                className="mt-4 rounded-[22px] border p-4 sm:p-5"
                                style={{
                                    borderColor: 'var(--border-strong)',
                                    background: 'linear-gradient(135deg, color-mix(in srgb, var(--accent) 10%, transparent), color-mix(in srgb, var(--info) 6%, transparent))',
                                }}
                            >
                                <div className="flex items-start gap-3">
                                    <span className="inline-flex h-10 w-10 items-center justify-center rounded-2xl" style={{ background: 'var(--accent-soft)', color: 'var(--accent)' }}>
                                        <Gift className="h-5 w-5" />
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <p className="text-sm font-black" style={{ color: 'var(--text-strong)' }}>Invite friends and unlock rewards</p>
                                        <p className="mt-1 text-sm leading-6" style={{ color: 'var(--text-soft)' }}>
                                            You get {signupRewardCoins} AI coins when a friend registers with your code, {halfYearlyReferralDays} premium days on a half yearly premium purchase, and {yearlyReferralDays} premium days on a yearly premium purchase.
                                        </p>
                                    </div>
                                </div>

                                <div
                                    className="student-profile-referral-metrics"
                                    style={{
                                        borderColor: 'var(--border-strong)',
                                        background: 'color-mix(in srgb, var(--panel-strong) 82%, var(--surface-soft) 18%)',
                                    }}
                                >
                                    {referralMetricItems.map((item) => (
                                        <div key={item.key} className="student-profile-referral-metric">
                                            <p className="student-profile-referral-metric__label" style={{ color: 'var(--text-soft)' }}>{item.label}</p>
                                            <p className="student-profile-referral-metric__value" style={{ color: 'var(--text-strong)' }}>{item.value}</p>
                                        </div>
                                    ))}
                                </div>

                                <div className="mt-4 rounded-2xl border border-dashed px-4 py-3" style={{ borderColor: 'var(--border-strong)', background: 'color-mix(in srgb, var(--panel-strong) 82%, var(--surface-soft) 18%)' }}>
                                    <p className="text-[11px] font-black uppercase tracking-[0.18em]" style={{ color: 'var(--text-soft)' }}>Your Referral Code</p>
                                    <div className="mt-2 flex flex-wrap items-center justify-between gap-3">
                                        <strong className="text-lg font-black tracking-[0.18em]" style={{ color: 'var(--text-strong)' }}>{referralInvite.referralCode || '--'}</strong>
                                        <div className="flex flex-wrap gap-2">
                                            <button
                                                type="button"
                                                className="inline-flex min-h-[42px] items-center justify-center rounded-2xl border px-4 text-sm font-bold"
                                                style={{ borderColor: 'var(--border-strong)', background: 'var(--panel-strong)', color: 'var(--text-strong)' }}
                                                onClick={handleCopyReferralCode}
                                            >
                                                Copy Code
                                            </button>
                                            <button
                                                type="button"
                                                className="inline-flex min-h-[42px] items-center justify-center rounded-2xl px-4 text-sm font-bold text-white"
                                                style={{ background: 'var(--accent)', boxShadow: 'var(--shadow)' }}
                                                onClick={handleShareReferral}
                                            >
                                                Invite Friends
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section className="ve-profile-card">
                            <h3 className="ve-profile-card__title">Account</h3>
                            <button type="button" className="ve-profile-row" onClick={() => setScreen('edit')}>
                                <span className="ve-profile-row__icon is-purple"><Pencil className="h-[18px] w-[18px]" /></span>
                                <span className="ve-profile-row__copy">
                                    <strong>Edit Profile</strong>
                                    <small>Update your personal information</small>
                                </span>
                                <ChevronRight className="ve-profile-row__chevron" />
                            </button>
                            <button type="button" className="ve-profile-row is-bordered" onClick={() => setScreen('password')}>
                                <span className="ve-profile-row__icon is-purple"><Lock className="h-[18px] w-[18px]" /></span>
                                <span className="ve-profile-row__copy">
                                    <strong>Change Password</strong>
                                    <small>Update your account password</small>
                                </span>
                                <ChevronRight className="ve-profile-row__chevron" />
                            </button>
                            <button type="button" className="ve-profile-row is-bordered" onClick={() => setDeleteConfirmVisible(true)}>
                                <span className="ve-profile-row__icon is-orange"><Trash2 className="h-[18px] w-[18px]" /></span>
                                <span className="ve-profile-row__copy">
                                    <strong>{accountDeletionRequest ? 'Withdraw Delete Request' : 'Delete Account'}</strong>
                                    <small>{accountDeletionRequest ? `Scheduled for ${deletionScheduledLabel}` : 'Open delete request form'}</small>
                                </span>
                                <ChevronRight className="ve-profile-row__chevron" />
                            </button>
                        </section>

                        <section className="ve-profile-card">
                            <h3 className="ve-profile-card__title">Support</h3>
                            {supportEmail ? (
                                <button type="button" className="ve-profile-row" onClick={() => openExternalUrl(`mailto:${supportEmail}`, 'Support contact is not configured yet.')}>
                                    <span className="ve-profile-row__icon is-teal"><Mail className="h-[18px] w-[18px]" /></span>
                                    <span className="ve-profile-row__copy">
                                        <strong>{supportEmail}</strong>
                                        <small>Support email address</small>
                                    </span>
                                    <ChevronRight className="ve-profile-row__chevron" />
                                </button>
                            ) : null}
                            <button type="button" className="ve-profile-row" onClick={handleContactSupport}>
                                <span className="ve-profile-row__icon is-blue"><MessageSquare className="h-[18px] w-[18px]" /></span>
                                <span className="ve-profile-row__copy">
                                    <strong>Contact Support</strong>
                                    <small>Get help from our support team</small>
                                </span>
                                <ChevronRight className="ve-profile-row__chevron" />
                            </button>
                            <button type="button" className="ve-profile-row is-bordered" onClick={handleReportIssue}>
                                <span className="ve-profile-row__icon is-orange"><CircleAlert className="h-[18px] w-[18px]" /></span>
                                <span className="ve-profile-row__copy">
                                    <strong>Report an Issue</strong>
                                    <small>Report bugs or suggest improvements</small>
                                </span>
                                <ChevronRight className="ve-profile-row__chevron" />
                            </button>
                            <button type="button" className="ve-profile-row is-bordered" onClick={handleBillingHelp}>
                                <span className="ve-profile-row__icon is-purple"><ReceiptText className="h-[18px] w-[18px]" /></span>
                                <span className="ve-profile-row__copy">
                                    <strong>Refund / Cancellation Help</strong>
                                    <small>Help for billing and refunds</small>
                                </span>
                                <ChevronRight className="ve-profile-row__chevron" />
                            </button>
                            <button type="button" className="ve-profile-row is-bordered" onClick={() => openExternalUrl(faqUrl, 'FAQ is not configured yet.')}>
                                <span className="ve-profile-row__icon is-purple"><HelpCircle className="h-[18px] w-[18px]" /></span>
                                <span className="ve-profile-row__copy">
                                    <strong>FAQ</strong>
                                    <small>Frequently asked questions</small>
                                </span>
                                <ChevronRight className="ve-profile-row__chevron" />
                            </button>
                        </section>

                        <section className="ve-profile-card">
                            <h3 className="ve-profile-card__title">About</h3>
                            <button type="button" className="ve-profile-row" onClick={() => setNotice(`App version ${versionLabel}`)}>
                                <span className="ve-profile-row__icon is-slate"><BadgeInfo className="h-[18px] w-[18px]" /></span>
                                <span className="ve-profile-row__copy">
                                    <strong>Version {versionLabel}</strong>
                                    <small>You are using the latest version</small>
                                </span>
                                <ChevronRight className="ve-profile-row__chevron" />
                            </button>
                            <button type="button" className="ve-profile-row is-bordered" onClick={() => openExternalUrl(termsUrl, 'Terms page is not available.')}>
                                <span className="ve-profile-row__icon is-purple"><BookOpen className="h-[18px] w-[18px]" /></span>
                                <span className="ve-profile-row__copy">
                                    <strong>Terms &amp; Conditions</strong>
                                    <small>Read our terms and conditions</small>
                                </span>
                                <ChevronRight className="ve-profile-row__chevron" />
                            </button>
                            <button type="button" className="ve-profile-row is-bordered" onClick={() => openExternalUrl(privacyUrl, 'Privacy policy is not available.')}>
                                <span className="ve-profile-row__icon is-slate"><ShieldCheck className="h-[18px] w-[18px]" /></span>
                                <span className="ve-profile-row__copy">
                                    <strong>Privacy Policy</strong>
                                    <small>Read our privacy policy</small>
                                </span>
                                <ChevronRight className="ve-profile-row__chevron" />
                            </button>
                            <button type="button" className="ve-profile-row is-bordered" onClick={() => openExternalUrl(contactUsUrl, 'Contact us page is not available.')}>
                                <span className="ve-profile-row__icon is-blue"><MessageSquare className="h-[18px] w-[18px]" /></span>
                                <span className="ve-profile-row__copy">
                                    <strong>Contact Us</strong>
                                    <small>Open the contact page</small>
                                </span>
                                <ChevronRight className="ve-profile-row__chevron" />
                            </button>
                            <button type="button" className="ve-profile-row is-bordered" onClick={() => openExternalUrl(refundCancellationUrl, 'Refund and cancellation page is not available.')}>
                                <span className="ve-profile-row__icon is-orange"><ReceiptText className="h-[18px] w-[18px]" /></span>
                                <span className="ve-profile-row__copy">
                                    <strong>Refund / Cancellation Help</strong>
                                    <small>Read refund and billing help</small>
                                </span>
                                <ChevronRight className="ve-profile-row__chevron" />
                            </button>
                        </section>
                    </main>

                    <aside className="ve-profile-side">
                        <section className="ve-profile-side-card">
                            <h3 className="ve-profile-side-card__title">Account Summary</h3>
                            <div className="ve-profile-side-list">
                                {accountSummaryRows.map((item) => (
                                    <div key={item.label} className="ve-profile-side-list__item">
                                        <span className={clsx('ve-profile-side-list__icon', `is-${item.tone}`)}><item.icon className="h-[16px] w-[16px]" /></span>
                                        <span className="ve-profile-side-list__copy">
                                            <strong>{item.label}</strong>
                                            <small>{item.value || '--'}</small>
                                        </span>
                                    </div>
                                ))}
                            </div>
                        </section>

                        <section className="ve-profile-side-card">
                            <h3 className="ve-profile-side-card__title">{planCardTitle}</h3>
                            <div className="ve-profile-plan-detail">
                                <div className="ve-profile-plan-detail__row">
                                    <span>Plan Name</span>
                                    <strong>{planLabel || '--'}</strong>
                                </div>
                                <div className="ve-profile-plan-detail__row">
                                    <span>{isPremium ? 'Valid Till' : 'Status'}</span>
                                    <strong>{isPremium ? planDateLabel : 'Upgrade available'}</strong>
                                </div>
                                <div className="ve-profile-plan-detail__row">
                                    <span>Manage</span>
                                    <strong>{bootstrap.upgrade?.cta_label || planButtonLabel}</strong>
                                </div>
                                {pricingPreview.map((plan) => (
                                    <div key={plan.key} className="ve-profile-plan-detail__row">
                                        <span>{plan.label}</span>
                                        <strong>{plan.value}</strong>
                                    </div>
                                ))}
                            </div>
                            <button type="button" className="ve-profile-side-card__button" onClick={handleManagePlan}>
                                {bootstrap.upgrade?.cta_label || planButtonLabel}
                            </button>
                        </section>

                        {(supportEmail || faqUrl || supportWhatsappUrl) ? (
                            <section className="ve-profile-side-card">
                                <h3 className="ve-profile-side-card__title">Quick Help</h3>
                                <div className="ve-profile-side-grid">
                                    <button type="button" className="ve-profile-side-grid__item" onClick={handleContactSupport}>
                                        <MessageSquare className="h-5 w-5 text-[#7c3aed]" />
                                        <span>Contact Support</span>
                                    </button>
                                    {faqUrl ? (
                                        <button type="button" className="ve-profile-side-grid__item" onClick={() => openExternalUrl(faqUrl, 'FAQ is not configured yet.')}>
                                            <HelpCircle className="h-5 w-5 text-[#7c3aed]" />
                                            <span>Help Center</span>
                                        </button>
                                    ) : null}
                                </div>
                            </section>
                        ) : null}

                        <section className="ve-profile-side-card">
                            <h3 className="ve-profile-side-card__title">Delete Account</h3>
                            <p className="ve-profile-side-card__copy">
                                {accountDeletionRequest
                                    ? `Deletion scheduled for ${deletionScheduledLabel}. You can still withdraw this request.`
                                    : 'Start a 7-day delete request if you want to permanently remove this account.'}
                            </p>
                            <button
                                type="button"
                                className="ve-profile-logout-button"
                                onClick={() => setDeleteConfirmVisible(true)}
                                style={accountDeletionRequest
                                    ? { background: '#fff7ed', color: '#9a3412', borderColor: '#fdba74' }
                                    : { background: '#fff1f2', color: '#be123c', borderColor: '#fda4af' }}
                            >
                                <Trash2 className="h-[18px] w-[18px]" />
                                <span>{accountDeletionRequest ? 'Withdraw Request' : 'Delete Account'}</span>
                            </button>
                        </section>

                        <section className="ve-profile-side-card ve-profile-side-card--logout">
                            <h3 className="ve-profile-side-card__title">Logout</h3>
                            <p className="ve-profile-side-card__copy">Logout from your account on this device.</p>
                            <button type="button" className="ve-profile-logout-button" onClick={() => setLogoutConfirmVisible(true)}>
                                <LogOut className="h-[18px] w-[18px]" />
                                <span>Logout</span>
                            </button>
                        </section>
                    </aside>
                </div>

                <button type="button" className="ve-profile-logout-button ve-profile-logout-button--mobile" onClick={() => setLogoutConfirmVisible(true)}>
                    <LogOut className="h-[18px] w-[18px]" />
                    <span>Logout</span>
                </button>
            </div>

            {logoutConfirmVisible ? (
                <div className="ve-profile-modal" role="dialog" aria-modal="true" aria-label="Logout confirmation">
                    <div className="ve-profile-modal__backdrop" onClick={() => setLogoutConfirmVisible(false)} aria-hidden="true" />
                    <div className="ve-profile-modal__panel">
                        <h3 className="ve-profile-modal__title">Logout?</h3>
                        <p className="ve-profile-modal__copy">Are you sure you want to logout?</p>
                        <div className="ve-profile-modal__actions">
                            <button type="button" className="ve-profile-modal__button is-cancel" onClick={() => setLogoutConfirmVisible(false)}>
                                Cancel
                            </button>
                            <button type="button" className="ve-profile-modal__button is-danger" onClick={handleLogoutConfirm} disabled={busy}>
                                {busy ? 'Logging out...' : 'Logout'}
                            </button>
                        </div>
                    </div>
                </div>
            ) : null}

            {deleteConfirmVisible ? (
                <div className="ve-profile-modal" role="dialog" aria-modal="true" aria-label="Account deletion confirmation">
                    <div className="ve-profile-modal__backdrop" onClick={deleteBusy ? undefined : closeDeleteRequestModal} aria-hidden="true" />
                    <div className="ve-profile-modal__panel">
                        {accountDeletionRequest ? (
                            <>
                                <h3 className="ve-profile-modal__title">Deletion scheduled</h3>
                                <p className="ve-profile-modal__copy">
                                    Your account will be deleted on {deletionScheduledLabel}. Till then, the app will keep working normally and you can still take back this decision.
                                </p>
                                <div className="mt-4 rounded-[16px] border border-amber-200 bg-amber-50 px-4 py-3 text-left text-sm text-amber-900">
                                    <p className="font-semibold">Deletion window active</p>
                                    <p className="mt-1">Tap below if you want to withdraw this delete request before the 7-day window ends.</p>
                                </div>
                                <div className="ve-profile-modal__actions">
                                    <button type="button" className="ve-profile-modal__button is-cancel" onClick={closeDeleteRequestModal} disabled={deleteBusy}>
                                        Close
                                    </button>
                                    <button type="button" className="ve-profile-modal__button is-danger" onClick={withdrawDeleteRequest} disabled={deleteBusy}>
                                        {deleteBusy ? 'Withdrawing...' : 'Withdraw Delete Request'}
                                    </button>
                                </div>
                            </>
                        ) : (
                            <>
                                <h3 className="ve-profile-modal__title">Delete account?</h3>
                                <p className="ve-profile-modal__copy">
                                    Your account will stay fully active for the next 7 days. Enter your current password and type DELETE to schedule permanent deletion.
                                </p>
                                <div className="mt-4 space-y-3 text-left">
                                    <ProfileInput
                                        label="Current Password"
                                        type="password"
                                        value={deleteForm.current_password}
                                        onChange={(event) => setDeleteForm((current) => ({ ...current, current_password: event.target.value }))}
                                        error={deleteErrors.current_password}
                                    />
                                    <ProfileInput
                                        label="Type DELETE to Confirm"
                                        type="text"
                                        value={deleteForm.confirmation}
                                        onChange={(event) => setDeleteForm((current) => ({ ...current, confirmation: event.target.value }))}
                                        error={deleteErrors.confirmation}
                                    />
                                </div>
                                <div className="ve-profile-modal__actions">
                                    <button type="button" className="ve-profile-modal__button is-cancel" onClick={closeDeleteRequestModal} disabled={deleteBusy}>
                                        Cancel
                                    </button>
                                    <button type="button" className="ve-profile-modal__button is-danger" onClick={submitDeleteRequest} disabled={busy || deleteBusy}>
                                        {deleteBusy ? 'Scheduling...' : 'Schedule Deletion'}
                                    </button>
                                </div>
                            </>
                        )}
                    </div>
                </div>
            ) : null}

            {examChangeConfirmVisible && examChangeTarget ? (
                <div className="ve-profile-modal" role="dialog" aria-modal="true" aria-label="Change target exam confirmation">
                    <div className="ve-profile-modal__backdrop" onClick={cancelExamChange} aria-hidden="true" />
                    <div className="ve-profile-modal__panel">
                        <h3 className="ve-profile-modal__title">Change exam?</h3>
                        <p className="ve-profile-modal__copy">
                            Are you sure you want to change your target exam to {examChangeTarget.label}?
                        </p>
                        <div className="ve-profile-modal__actions">
                            <button type="button" className="ve-profile-modal__button is-cancel" onClick={cancelExamChange}>
                                Cancel
                            </button>
                            <button type="button" className="ve-profile-modal__button is-primary" onClick={confirmExamChange}>
                                Accept
                            </button>
                        </div>
                    </div>
                </div>
            ) : null}

            {notice && (
                <div className="pointer-events-none fixed bottom-24 left-1/2 z-50 w-[calc(100%-2rem)] max-w-sm -translate-x-1/2">
                    <div
                        className="rounded-2xl border px-4 py-3 text-center text-sm font-semibold backdrop-blur-xl"
                        style={{ borderColor: 'var(--border-strong)', background: 'color-mix(in srgb, var(--panel-strong) 92%, transparent)', color: 'var(--text-strong)', boxShadow: 'var(--shadow)' }}
                    >
                        {notice}
                    </div>
                </div>
            )}
        </div>
    );
}

function ProfileSurface({ title, children }) {
    return (
        <section className="rounded-[20px] border p-4" style={{ background: 'var(--panel)', borderColor: 'var(--border-strong)', boxShadow: 'var(--shadow)' }}>
            {title && <p className="mb-3 text-[16px] font-semibold" style={{ color: 'var(--text-strong)' }}>{title}</p>}
            <div className="space-y-0">{children}</div>
        </section>
    );
}

function ProfileAccordion({ title, icon: Icon, open, onToggle, children }) {
    return (
        <section className="overflow-hidden rounded-[20px] border" style={{ background: 'var(--panel)', borderColor: 'var(--border-strong)', boxShadow: 'var(--shadow)' }}>
            <button
                type="button"
                onClick={onToggle}
                className="flex w-full items-center justify-between px-4 py-4 text-left transition duration-150 active:scale-[0.99]"
            >
                <div className="flex items-center gap-3">
                    <Icon className="h-4 w-4" style={{ color: 'var(--text-strong)' }} />
                    <span className="text-[16px] font-semibold" style={{ color: 'var(--text-strong)' }}>{title}</span>
                </div>
                <ChevronDown
                    className={clsx('h-4 w-4 transition duration-200', open && 'rotate-180')}
                    style={{ color: 'var(--text-soft)' }}
                />
            </button>
            <div
                className="grid overflow-hidden transition-[grid-template-rows,opacity,transform] duration-300 ease-out"
                style={{
                    gridTemplateRows: open ? '1fr' : '0fr',
                    opacity: open ? 1 : 0,
                    transform: `translateY(${open ? '0px' : '-6px'})`,
                }}
            >
                <div className="min-h-0">
                    <div className="border-t px-4 pb-4 pt-3" style={{ borderColor: 'var(--border)' }}>
                        {children}
                    </div>
                </div>
            </div>
        </section>
    );
}

function ProfileRowButton({ icon: Icon, label, onClick, border = false }) {
    return (
        <button
            type="button"
            onClick={onClick}
            className={clsx('flex w-full items-center justify-between py-3 text-left transition duration-150 active:scale-[0.98]', border && 'border-t')}
            style={border ? { borderColor: 'var(--border)' } : undefined}
        >
            <div className="flex items-center gap-3">
                <Icon className="h-4 w-4" style={{ color: 'var(--text-soft)' }} />
                <span className="text-[14px]" style={{ color: 'var(--text-strong)' }}>{label}</span>
            </div>
            <ChevronRight className="h-4 w-4" style={{ color: 'var(--text-soft)' }} />
        </button>
    );
}

function ProfileAvatar({ avatarUrl, name, editable = false, onTrigger, uploadProgress = null }) {
    const hasAvatar = Boolean(avatarUrl);
    const showUploadProgress = uploadProgress !== null;

    return (
        <button type="button" onClick={onTrigger} className="relative shrink-0 transition duration-150 active:scale-[0.98]">
            {hasAvatar ? (
                <img src={avatarUrl} alt={name} className="h-16 w-16 rounded-full object-cover" />
            ) : (
                <div className="flex h-16 w-16 items-center justify-center rounded-full text-lg font-semibold" style={{ background: 'var(--accent-soft)', color: 'var(--text-strong)' }}>
                    {getInitials(name)}
                </div>
            )}
            {showUploadProgress ? (
                <span className="ve-profile-avatar-progress">
                    <span className="ve-profile-avatar-progress__ring" style={{ background: `conic-gradient(#f97316 0deg ${(uploadProgress / 100) * 360}deg, rgba(15, 23, 42, 0.16) ${(uploadProgress / 100) * 360}deg 360deg)` }} />
                    <span className="ve-profile-avatar-progress__core">{uploadProgress}%</span>
                </span>
            ) : null}
            {editable && (
                <span className="absolute bottom-0 right-0 flex h-6 w-6 items-center justify-center rounded-full border" style={{ background: 'var(--panel)', borderColor: 'var(--border-strong)', color: 'var(--text-strong)' }}>
                    {hasAvatar ? <Pencil className="h-3.5 w-3.5" /> : <Plus className="h-3.5 w-3.5" />}
                </span>
            )}
        </button>
    );
}

function HeaderAvatarBadge({ avatarUrl, name, className = 've-header-avatar-badge' }) {
    if (avatarUrl) {
        return <img src={avatarUrl} alt={name} className={`ve-header-avatar-image ${className}`.trim()} />;
    }

    return <span className={className}>{getInitials(name)}</span>;
}

function ProfileSubScreen({ title, onBack, children, footer, className = '' }) {
    return (
        <div className={clsx('student-subpage', className)}>
            <StudentDetailHeader
                tone="profile"
                title={title}
                subtitle={title === 'Change Password' ? 'Keep your account secure.' : 'Update your account details.'}
                onBack={onBack}
                rightContent={(
                    <span className="student-detail-header__icon" aria-hidden="true">
                        {title === 'Change Password' ? <Lock className="h-5 w-5" /> : <UserRound className="h-5 w-5" />}
                    </span>
                )}
            />

            <div className="student-subpage__content">
                <section className="student-card student-card--form">
                    {children}
                </section>

                {footer ? <div className="student-subpage__footer">{footer}</div> : null}
            </div>
        </div>
    );
}

function ProfileInput({ label, error, ...props }) {
    return (
        <label className="block space-y-2">
            <span className="text-[13px] font-medium" style={{ color: 'var(--text-soft)' }}>{label}</span>
            <input
                {...props}
                className="w-full rounded-[12px] border px-3 py-3 text-sm outline-none"
                style={{ background: 'var(--surface-soft)', borderColor: 'var(--border-strong)', color: 'var(--text-strong)' }}
            />
            {error && <p className="text-xs text-rose-400">{error}</p>}
        </label>
    );
}

function ProfileSelect({ label, value, onChange, options, placeholder = 'Select option', disabled = false }) {
    return (
        <label className="block space-y-2">
            <span className="text-[13px] font-medium" style={{ color: 'var(--text-soft)' }}>{label}</span>
            <select
                value={value}
                onChange={(event) => onChange(event.target.value)}
                disabled={disabled}
                className="w-full rounded-[12px] border px-3 py-3 text-sm outline-none"
                style={{
                    background: 'var(--surface-soft)',
                    borderColor: 'var(--border-strong)',
                    color: value ? 'var(--text-strong)' : 'var(--text-soft)',
                    opacity: disabled ? 0.72 : 1,
                }}
            >
                <option value="">{placeholder}</option>
                {options.map((option) => (
                    <option key={option.value} value={option.value}>{option.label}</option>
                ))}
            </select>
        </label>
    );
}

function getProfileExamOptions(bootstrap) {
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

function toNonNegativeNumber(value, fallback = null) {
    const n = Number(value);
    if (!Number.isFinite(n)) return fallback;
    return Math.max(0, n);
}

function formatProfilePlanLabel(planType) {
    const normalized = String(planType || '').toLowerCase();

    if (normalized === 'premium') return 'Premium';
    if (normalized === 'free') return 'Free';
    if (normalized === 'trial') return 'Trial';

    return normalized ? normalized.charAt(0).toUpperCase() + normalized.slice(1) : '--';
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

function buildProfilePricingPreview(pricingPlans = []) {
    if (!Array.isArray(pricingPlans) || pricingPlans.length === 0) {
        return [];
    }

    return pricingPlans
        .filter((plan) => toNonNegativeNumber(plan?.current_price ?? plan?.standard_price ?? plan?.mrp_price, null) !== null)
        .sort((left, right) => {
            const featuredDelta = Number(Boolean(right?.is_featured)) - Number(Boolean(left?.is_featured));
            if (featuredDelta !== 0) {
                return featuredDelta;
            }

            const leftAmount = toNonNegativeNumber(left?.current_price ?? left?.standard_price ?? left?.mrp_price, Number.MAX_SAFE_INTEGER);
            const rightAmount = toNonNegativeNumber(right?.current_price ?? right?.standard_price ?? right?.mrp_price, Number.MAX_SAFE_INTEGER);

            return leftAmount - rightAmount;
        })
        .slice(0, 2)
        .map((plan) => ({
            key: `${plan?.slug || plan?.id || 'plan'}`,
            label: `${plan?.display_title || plan?.name || 'Premium Plan'}`.trim(),
            value: formatProfilePricingValue(plan),
        }));
}

function formatProfilePricingValue(plan = {}) {
    const amount = toNonNegativeNumber(plan?.current_price ?? plan?.standard_price ?? plan?.mrp_price, null);
    const periodLabel = `${plan?.period_label || plan?.billing_cycle_label || plan?.duration_label || ''}`.trim();

    if (amount === null) {
        return periodLabel || '--';
    }

    const normalizedPeriod = periodLabel.toLowerCase();

    return normalizedPeriod
        ? `Rs ${Number(amount).toLocaleString('en-IN')} / ${normalizedPeriod}`
        : `Rs ${Number(amount).toLocaleString('en-IN')}`;
}

function getProfileDailyLimitLabel(planRule = {}) {
    const totalLimit = toNonNegativeNumber(planRule?.daily_practice_limit_total, 0);
    const subjectLimit = toNonNegativeNumber(planRule?.daily_subject_practice_limit, 0);
    const randomLimit = toNonNegativeNumber(planRule?.daily_random_practice_limit, 0);
    const mockLimit = toNonNegativeNumber(planRule?.daily_mock_limit, 0);
    const weeklyMockLimit = toNonNegativeNumber(planRule?.weekly_mock_limit, 0);

    if (totalLimit > 0) return `${totalLimit} Q/Day`;
    if (subjectLimit > 0 && randomLimit > 0) return `${subjectLimit + randomLimit} Q/Day`;
    if (subjectLimit > 0) return `${subjectLimit} Q/Day`;
    if (randomLimit > 0) return `${randomLimit} Q/Day`;
    if (mockLimit > 0) return `${mockLimit} Mock/Day`;
    if (weeklyMockLimit > 0) return `${weeklyMockLimit} Mock/Week`;

    return '--';
}

function formatCoins(user = {}, wallet = {}) {
    const coinsLeft = toNonNegativeNumber(user?.coins_left ?? user?.coins ?? wallet?.coins_balance ?? null, null);
    if (coinsLeft !== null) return `${coinsLeft} coins left`;

    const used = toNonNegativeNumber(user?.daily_coins_used, null);
    const limit = toNonNegativeNumber(user?.daily_coin_limit, null);
    if (used !== null && limit !== null) return `${Math.min(used, limit)}/${limit} coins used today`;

    return '-- coins';
}

async function copyTextToClipboard(text) {
    if (!text || typeof document === 'undefined') {
        return false;
    }

    if (typeof navigator !== 'undefined' && navigator.clipboard?.writeText) {
        try {
            await navigator.clipboard.writeText(text);

            return true;
        } catch {
        }
    }

    try {
        const textArea = document.createElement('textarea');
        textArea.value = text;
        textArea.setAttribute('readonly', '');
        textArea.style.position = 'absolute';
        textArea.style.left = '-9999px';
        document.body.appendChild(textArea);
        textArea.select();
        const copied = document.execCommand('copy');
        document.body.removeChild(textArea);

        return copied;
    } catch {
        return false;
    }
}

function buildProfileWebsiteUrl(path) {
    if (typeof window === 'undefined' || !window.location?.origin) {
        return null;
    }

    try {
        return new URL(path, window.location.origin).toString();
    } catch {
        return null;
    }
}

function resolveStudentPublicUrl(path) {
    const rawPath = `${path || ''}`.trim();
    if (!rawPath) {
        return null;
    }

    if (/^(https?:)?\/\//i.test(rawPath) || /^(data:|blob:)/i.test(rawPath)) {
        return rawPath;
    }

    const studentApiBase = document
        .querySelector('meta[name="student-api-base"]')
        ?.getAttribute('content')
        ?.replace(/\/$/, '') || '';

    const publicRoot = studentApiBase.replace(/\/student-api$/i, '');

    if (!publicRoot) {
        return rawPath;
    }

    return `${publicRoot}${rawPath.startsWith('/') ? rawPath : `/${rawPath}`}`;
}

function resolveQuestionDiagramUrl(diagram) {
    const raw = `${diagram?.url || ''}`.trim();
    if (!raw) {
        return null;
    }

    if (typeof window === 'undefined' || !window.location?.origin) {
        return raw;
    }

    try {
        return new URL(raw, window.location.origin).toString();
    } catch {
        return raw;
    }
}

function getQuestionDiagramDisplayMeta(diagram) {
    const width = Number(diagram?.width || 0);
    const height = Number(diagram?.height || 0);

    if (width > 0 && height > width * 1.05) {
        return {
            displayHeightClass: 'max-h-[22rem]',
            framePaddingClass: 'p-3',
        };
    }

    if (width > height * 1.1) {
        return {
            displayHeightClass: 'max-h-[17rem]',
            framePaddingClass: 'p-2.5',
        };
    }

    return {
        displayHeightClass: 'max-h-[19.5rem]',
        framePaddingClass: 'p-3',
    };
}

function QuestionDiagram({ diagram, className = 'mt-4' }) {
    const url = resolveQuestionDiagramUrl(diagram);
    if (!url) {
        return null;
    }
    const { displayHeightClass, framePaddingClass } = getQuestionDiagramDisplayMeta(diagram);

    const meta = [];
    if (diagram?.width && diagram?.height) {
        meta.push(`${diagram.width} x ${diagram.height}px`);
    }
    if (diagram?.size_bytes) {
        meta.push(`${(Number(diagram.size_bytes) / 1024).toFixed(1)} KB`);
    }

    return (
        <div className={className}>
            <div className="overflow-hidden rounded-[24px] border p-3" style={{ borderColor: 'var(--border)', background: 'var(--surface)' }}>
                <div className="mb-3 flex flex-wrap items-center justify-between gap-3 text-[11px] uppercase tracking-[0.24em]" style={{ color: 'var(--text-soft)' }}>
                    <span>Diagram</span>
                    {meta.length > 0 ? <span className="text-right">{meta.join(' | ')}</span> : null}
                </div>
                <div className={`overflow-hidden rounded-[20px] border bg-white ${framePaddingClass}`} style={{ borderColor: 'rgba(148, 163, 184, 0.18)' }}>
                    <img src={url} alt="Question diagram" className={`${displayHeightClass} w-full object-contain`} />
                </div>
                {false ? (
                    <p className="mt-3 text-xs" style={{ color: 'var(--text-soft)' }}>{meta.join(' · ')}</p>
                ) : null}
            </div>
        </div>
    );
}

function buildReferralInvitePayload(user = {}, branding = null) {
    const referralCode = `${user?.referral_code || ''}`.trim();
    const brandName = `${branding?.website_name || branding?.app_name || 'Vertex Exam'}`.trim() || 'Vertex Exam';
    const inviteUrl = referralCode ? buildProfileWebsiteUrl(`/refer/${encodeURIComponent(referralCode)}`) : null;
    const posterUrl = buildProfileWebsiteUrl('/images/referrals/refer-and-earn-poster.webp');
    const inviteMessage = referralCode
        ? `Join ${brandName} with my referral code ${referralCode}. Open my invite here: ${inviteUrl || buildProfileWebsiteUrl('/') || ''}`
        : '';

    return {
        referralCode,
        brandName,
        inviteUrl,
        posterUrl,
        inviteMessage,
        shareTitle: `${brandName} Referral`,
    };
}

async function shareReferralInvite(invite) {
    if (!invite?.referralCode) {
        return 'missing';
    }

    if (typeof navigator !== 'undefined' && typeof navigator.share === 'function') {
        try {
            if (invite.posterUrl && typeof File !== 'undefined' && typeof navigator.canShare === 'function') {
                const response = await fetch(invite.posterUrl, { cache: 'no-store' });

                if (response.ok) {
                    const blob = await response.blob();
                    const file = new File([blob], 'vertex-referral-poster.webp', { type: blob.type || 'image/webp' });

                    if (navigator.canShare({ files: [file] })) {
                        await navigator.share({
                            title: invite.shareTitle,
                            text: invite.inviteMessage,
                            files: [file],
                        });

                        return 'shared';
                    }
                }
            }

            await navigator.share({
                title: invite.shareTitle,
                text: invite.inviteMessage,
                url: invite.inviteUrl || undefined,
            });

            return 'shared';
        } catch (error) {
            if (error?.name === 'AbortError') {
                return 'cancelled';
            }
        }
    }

    return (await copyTextToClipboard(invite.inviteMessage)) ? 'copied_message' : 'unsupported';
}

function validateProfilePasswordForm(passwordForm) {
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

function PracticePlayer({ session, busy, onClose, onAnswer, onComplete, theme = 'light' }) {
    const current = session.session_questions?.find((item) => item.selected_option_id === null && !item.is_skipped) || session.session_questions?.[0];
    const index = session.session_questions?.findIndex((item) => item.id === current?.id) ?? 0;
    const answered = session.answered_count + session.skipped_count;

    if (! current) return null;

    return (
        <FullscreenPlayer title="Practice Session" subtitle={`${session.mode} • ${answered}/${session.question_count}`} onClose={onClose}>
            <BilingualQuestionView
                item={current}
                index={index}
                total={session.question_count}
                theme={theme}
                busy={busy}
                onAnswer={(selectedOptionId) => onAnswer({ session_question_id: current.id, selected_option_id: selectedOptionId, time_spent_seconds: 45 })}
                onSkip={() => onAnswer({ session_question_id: current.id, is_skipped: true, time_spent_seconds: 15 })}
                onBookmark={() => onAnswer({ session_question_id: current.id, bookmark: true, time_spent_seconds: 25 })}
            />
            <button type="button" onClick={onComplete} className="primary-cta mt-4 w-full justify-center">Finish Practice</button>
        </FullscreenPlayer>
    );
}

function MockPlayer({ attempt, busy, onClose, onAnswer, onSubmit }) {
    if (attempt.status === 'submitted' && submittedTab === 'explanation' && reviewCurrent) {
        return (
            <FullscreenPlayer title="Mock Explanation" subtitle={attempt.mock_test?.title || 'Mock review'} onClose={onClose}>
                <div ref={reviewScrollRef} className="space-y-4">
                    <div className="flex items-center justify-between gap-3 rounded-[28px] border px-4 py-4" style={{ background: 'var(--panel-strong)', borderColor: 'var(--border-strong)' }}>
                        <div>
                            <p className="text-xs uppercase tracking-[0.22em]" style={{ color: 'var(--text-muted)' }}>Explanation Review</p>
                            <h2 className="mt-1 text-lg font-semibold" style={{ color: 'var(--text-strong)' }}>Question {reviewIndex + 1} of {attempt.answers.length}</h2>
                        </div>
                        <button type="button" onClick={() => setSubmittedTab('result')} className="secondary-cta justify-center">Analyse Result</button>
                    </div>
                    <div className="rounded-[28px] border p-4" style={{ background: 'var(--surface-soft)', borderColor: 'var(--border)' }}>
                        <h3 className="text-lg font-semibold leading-8" style={{ color: 'var(--text-strong)' }}>{reviewCurrent.question.question_text}</h3>
                        <QuestionDiagram diagram={reviewCurrent.question.diagram} />
                        <div className="mt-5 space-y-3">
                            {reviewCurrent.question.options.map((option) => {
                                const tone = getReviewOptionTone(option, reviewCurrent);
                                return (
                                    <div key={option.id} className="flex items-center gap-2.5 rounded-[20px] border-0 px-4 py-2" style={{ background: tone.background }}>
                                        <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full border-0 text-[11px] font-semibold" style={{ background: tone.badgeBackground, color: tone.color }}>{option.option_key}</span>
                                        <span className="flex-1 text-sm leading-5" style={{ color: tone.color }}>{option.option_text}</span>
                                    </div>
                                );
                            })}
                        </div>
                        <div className="mt-4 flex justify-start">
                            {reviewQuestionIsBilingual ? (
                                <div className="grid w-full max-w-sm grid-cols-2 gap-3">
                                    <button type="button" onClick={() => triggerAiExplain('hi')} className="rounded-full border border-fuchsia-400/30 bg-fuchsia-500/14 px-3 py-2 text-xs font-semibold text-fuchsia-100 transition duration-100 hover:bg-fuchsia-500/20 active:scale-[0.97]">
                                        Explain with AI HI
                                    </button>
                                    <button type="button" onClick={() => triggerAiExplain('en')} className="rounded-full border border-fuchsia-400/30 bg-fuchsia-500/14 px-3 py-2 text-xs font-semibold text-fuchsia-100 transition duration-100 hover:bg-fuchsia-500/20 active:scale-[0.97]">
                                        Explain with AI EN
                                    </button>
                                </div>
                            ) : (
                                <button type="button" onClick={() => triggerAiExplain()} className="rounded-full border border-fuchsia-400/30 bg-fuchsia-500/14 px-3 py-2 text-xs font-semibold text-fuchsia-100 transition duration-100 hover:bg-fuchsia-500/20 active:scale-[0.97]">
                                    Explain with AI
                                </button>
                            )}
                        </div>
                        {aiThinking ? (
                            <div className="mt-4 inline-flex items-center gap-2 rounded-2xl border px-3 py-2 text-sm" style={{ background: 'var(--surface)', borderColor: 'var(--border)', color: 'var(--text-soft)' }}>
                                <Sparkles className="h-4 w-4 animate-pulse" />
                                AI is Thinking...
                            </div>
                        ) : null}
                        {aiTypedText ? (
                            <div className="mt-4 rounded-2xl border p-4 text-sm leading-7" style={{ background: 'var(--surface)', borderColor: 'var(--border)', color: 'var(--text-main)' }}>
                                {aiTypedText}
                            </div>
                        ) : null}
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <button type="button" disabled={reviewIndex <= 0} onClick={() => { setReviewAnswerId(attempt.answers[Math.max(0, reviewIndex - 1)]?.id || reviewCurrent.id); setAiTypedText(''); setAiThinking(false); }} className="secondary-cta justify-center disabled:opacity-40">Previous</button>
                        <button type="button" disabled={reviewIndex >= attempt.answers.length - 1} onClick={() => { setReviewAnswerId(attempt.answers[Math.min(attempt.answers.length - 1, reviewIndex + 1)]?.id || reviewCurrent.id); setAiTypedText(''); setAiThinking(false); }} className="primary-cta justify-center disabled:opacity-40">Next Question</button>
                    </div>
                </div>
            </FullscreenPlayer>
        );
    }

    if (attempt.status === 'submitted') {
        const resultSummary = buildMockResultSummary(attempt);
        return (
            <FullscreenPlayer title="Mock Result" subtitle={attempt.mock_test?.title || 'Mock review'} onClose={onClose}>
                <div className="space-y-4">
                    <div className="rounded-xl p-4" style={{ background: 'var(--panel-strong)', boxShadow: 'var(--shadow)' }}>
                        <div className="flex items-center gap-2 text-[16px] font-bold text-[#9a5a1d]">
                            <CircleAlert className="h-4 w-4" />
                            <span>{resultSummary.headline}</span>
                        </div>
                        <div className="mt-4 flex flex-wrap justify-between">
                            {[
                                ['Score', resultSummary.scoreText],
                                ['Rank', resultSummary.rankText],
                                ['Percentile', resultSummary.percentileText],
                                ['Accuracy', resultSummary.accuracyText],
                            ].map(([label, value]) => (
                                <div key={label} className="mb-3 flex h-[70px] w-[48%] flex-col justify-center rounded-xl border px-3" style={{ borderColor: 'var(--border-strong)', background: 'var(--surface-soft)' }}>
                                    <p className="text-[12px]" style={{ color: 'var(--text-soft)' }}>{label}</p>
                                    <p className="mt-1 text-[20px] font-bold" style={{ color: 'var(--text-strong)' }}>{value}</p>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className="rounded-xl p-4" style={{ background: 'var(--panel-strong)', boxShadow: 'var(--shadow)' }}>
                        <div className="flex items-center justify-between gap-2" style={{ color: 'var(--text-main)' }}>
                            <div className="flex w-[24%] items-center gap-1"><span className="text-[#16a34a]">✔</span><span className="text-[12px]">Attempted: {resultSummary.attempted}</span></div>
                            <div className="flex w-[24%] items-center gap-1"><span className="text-[#16a34a]">✔</span><span className="text-[12px]">Correct: {resultSummary.correct}</span></div>
                            <div className="flex w-[24%] items-center gap-1"><span className="text-[#dc2626]">✖</span><span className="text-[12px]">Incorrect: {resultSummary.incorrect}</span></div>
                            <div className="flex w-[24%] items-center gap-1"><span style={{ color: 'var(--text-soft)' }}>○</span><span className="text-[12px]">Unattempted: {resultSummary.unattempted}</span></div>
                        </div>
                    </div>

                    <div className="rounded-xl p-4" style={{ background: 'var(--panel-strong)', boxShadow: 'var(--shadow)' }}>
                        <p className="text-[14px] font-semibold" style={{ color: 'var(--text-strong)' }}>{resultSummary.resolvedCutoffRangeText || resultSummary.cutoffRangeText}</p>
                        <div className="relative mt-4 h-6">
                            <div className="absolute left-0 right-0 top-1/2 h-[4px] -translate-y-1/2 rounded-full bg-[#e5e7eb]"></div>
                            {resultSummary.cutoffAvailable && resultSummary.cutoffStartPercent !== null && resultSummary.cutoffEndPercent !== null ? (
                                <div className="absolute top-1/2 h-[4px] -translate-y-1/2 rounded-full bg-[#93c5fd]" style={{ left: `${resultSummary.cutoffStartPercent}%`, width: `${resultSummary.cutoffEndPercent - resultSummary.cutoffStartPercent}%` }}></div>
                            ) : null}
                            <div className="absolute top-1/2 h-3 w-3 -translate-y-1/2 rounded-full border-2 border-white bg-[#1d4ed8] shadow" style={{ left: `calc(${resultSummary.scorePercent}% - 6px)` }}></div>
                        </div>
                        <p className="mt-3 text-[14px]" style={{ color: 'var(--text-main)' }}>{resultSummary.belowText}</p>
                        <p className="mt-1 text-[14px] font-semibold" style={{ color: 'var(--text-strong)' }}>{resultSummary.clearText}</p>
                    </div>

                    {resultSummary.sections.length > 0 && (
                        <div className="rounded-xl p-4" style={{ background: 'var(--panel-strong)', boxShadow: 'var(--shadow)' }}>
                            <div className="space-y-4">
                                {resultSummary.sections.map((section) => (
                                    <div key={section.name} className="space-y-2">
                                        <div className="flex items-center justify-between gap-3">
                                            <p className="text-[16px] font-semibold" style={{ color: 'var(--text-strong)' }}>{section.name}</p>
                                            <p className="text-[13px]" style={{ color: 'var(--text-main)' }}>{section.correct} sahi • {section.wrong} galat • {section.unattempted} baki</p>
                                        </div>
                                        <div className="flex h-2 overflow-hidden rounded-full bg-[#e5e7eb]">
                                            <div className="h-full bg-[#16a34a]" style={{ width: `${(section.correct / section.total) * 100}%` }}></div>
                                            <div className="h-full bg-[#dc2626]" style={{ width: `${(section.wrong / section.total) * 100}%` }}></div>
                                            <div className="h-full bg-[#9ca3af]" style={{ width: `${(section.unattempted / section.total) * 100}%` }}></div>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}

                    {resultSummary.weakTopics.length > 0 && (
                        <div className="rounded-xl p-4" style={{ background: 'var(--panel-strong)', boxShadow: 'var(--shadow)' }}>
                            <p className="text-[20px] font-bold" style={{ color: 'var(--text-strong)' }}>Aapke weak topics</p>
                            <div className="mt-4 space-y-3">
                                {resultSummary.weakTopics.map((topic) => (
                                    <div key={topic.topic_id} className="flex items-center justify-between rounded-xl border border-[#fee2e2] bg-[#fff7f7] px-3 py-3">
                                        <div>
                                            <p className="text-[15px] font-semibold" style={{ color: 'var(--text-strong)' }}>{topic.topic_name}</p>
                                            <p className="mt-1 text-[13px]" style={{ color: 'var(--text-soft)' }}>{topic.subject_name}</p>
                                        </div>
                                        <span className="text-[18px] text-[#dc2626]">x</span>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}

                    <div className="rounded-xl p-4" style={{ background: 'var(--panel-strong)', boxShadow: 'var(--shadow)' }}>
                        <div className="flex items-center justify-between gap-3">
                            <p className="text-[20px] font-bold" style={{ color: 'var(--text-strong)' }}>AI Insights</p>
                            <button type="button" onClick={triggerResultAiExplain} className="rounded-full bg-[#dbeafe] px-3 py-2 text-[12px] font-semibold text-[#1d4ed8]">AI se pucho</button>
                        </div>
                        <div className="mt-4 space-y-3">
                            {resultSummary.insights.map((insight, index) => (
                                <div key={`${insight.text}-${index}`} className="flex items-start gap-3 rounded-xl border border-[#f1e6d7] bg-[#fffaf2] px-3 py-3">
                                    <div className="mt-1 flex h-6 w-6 items-center justify-center rounded-full bg-[#f7d9a7] text-[12px] font-bold text-[#9a5a1d]">{insight.icon}</div>
                                    <p className="text-[14px]" style={{ color: 'var(--text-main)' }}>{insight.text}</p>
                                </div>
                            ))}
                        </div>
                        {resultAiOpen && (
                            <div className="mt-4 rounded-2xl border border-[#dbe7f5] bg-[#f8fbff] p-4">
                                {resultAiThinking ? (
                                    <p className="text-[14px] font-medium" style={{ color: 'var(--text-main)' }}>AI thinking...</p>
                                ) : (
                                    <div className="max-h-[40vh] overflow-y-auto">
                                        <p className="whitespace-pre-wrap text-[14px] leading-7" style={{ color: 'var(--text-main)' }}>{resultAiTypedText}</p>
                                    </div>
                                )}
                            </div>
                        )}
                    </div>

                    {resultSummary.nextSteps.length > 0 && (
                        <div className="rounded-xl p-4" style={{ background: 'var(--panel-strong)', boxShadow: 'var(--shadow)' }}>
                            <p className="text-[20px] font-bold" style={{ color: 'var(--text-strong)' }}>Ab kya karein</p>
                            <div className="mt-4 space-y-3">
                                {resultSummary.nextSteps.map((step) => (
                                    <p key={`${step.topic_id}-${step.text}`} className="rounded-xl border border-[#dbeafe] bg-[#f8fbff] px-3 py-3 text-[14px]" style={{ color: 'var(--text-main)' }}>{step.text}</p>
                                ))}
                            </div>
                        </div>
                    )}

                    <div className="rounded-xl bg-white p-4 shadow-[0_8px_24px_rgba(0,0,0,0.06)]">
                        <button type="button" onClick={() => setSubmittedTab('explanation')} className="flex h-12 w-full items-center justify-center rounded-xl bg-[#2563eb] text-[14px] font-semibold text-white">Practice Weak Areas</button>
                        <div className="mt-3 grid grid-cols-2 gap-3">
                            <button type="button" onClick={() => setSubmittedTab('explanation')} className="flex h-12 items-center justify-center rounded-xl border border-[#dbe2ec] bg-white text-[14px] font-semibold text-[#1f2937]">View Solutions</button>
                            <button type="button" onClick={onReattempt} className="flex h-12 items-center justify-center rounded-xl border border-[#dbe2ec] bg-white text-[14px] font-semibold text-[#1f2937]">Retry Mock</button>
                        </div>
                        <button type="button" onClick={onClose} className="mt-3 flex h-12 w-full items-center justify-center rounded-xl border border-[#dbe2ec] bg-white text-[14px] font-semibold text-[#1f2937]">Go to Tests</button>
                    </div>
                </div>
            </FullscreenPlayer>
        );
    }

    if (attempt.status === 'submitted__legacy_unused') {
        const resultSummary = buildMockResultSummary(attempt);
        return (
            <FullscreenPlayer title="Mock Result" subtitle={attempt.mock_test?.title || 'Mock review'} onClose={onClose}>
                <div className="space-y-4">
                    <div className="rounded-3xl border border-orange-400/20 bg-gradient-to-br from-orange-500/20 to-slate-950/50 p-5">
                        <p className="text-sm uppercase tracking-[0.25em] text-orange-200/70">Result</p>
                        <h2 className="mt-2 text-4xl font-semibold text-white">{attempt.score}</h2>
                        <p className="mt-2 text-sm text-slate-300">Accuracy {attempt.accuracy}% • Correct {attempt.correct_count} • Wrong {attempt.wrong_count}</p>
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <MetricMini label="Skipped" value={attempt.skipped_count} />
                        <MetricMini label="Time" value={`${Math.round((attempt.time_spent_seconds || 0) / 60)} min`} />
                    </div>
                    <div className="rounded-2xl border border-white/8 bg-slate-950/40 p-4">
                        <p className="text-sm font-semibold text-white">Weak areas</p>
                        <div className="mt-3 flex flex-wrap gap-2">
                            {Object.keys(attempt.analysis?.weak_areas || {}).length === 0 && <span className="text-sm text-slate-300">No major weakness spikes detected.</span>}
                            {Object.entries(attempt.analysis?.weak_areas || {}).map(([topic, count]) => (
                                <span key={topic} className="rounded-full bg-white/6 px-3 py-1 text-xs text-slate-200">{topic} • {count}</span>
                            ))}
                        </div>
                    </div>
                </div>
            </FullscreenPlayer>
        );
    }

    const current = attempt.answers?.find((item) => item.selected_option_id === null && !item.is_marked_for_review) || attempt.answers?.[0];
    const index = attempt.answers?.findIndex((item) => item.id === current?.id) ?? 0;

    if (! current) return null;

    return (
        <FullscreenPlayer title="Mock Attempt" subtitle={`${attempt.mock_test?.title || 'Mock'} • ${index + 1}/${attempt.answers.length}`} onClose={onClose}>
            <BilingualQuestionView
                item={current}
                index={index}
                total={attempt.answers.length}
                busy={busy}
                onAnswer={(selectedOptionId) => onAnswer({ answer_id: current.id, selected_option_id: selectedOptionId, time_spent_seconds: 52 })}
                onSkip={() => onAnswer({ answer_id: current.id, mark_for_review: true, time_spent_seconds: 12 })}
                onBookmark={() => onAnswer({ answer_id: current.id, bookmark: true, time_spent_seconds: 18 })}
            />
            <button type="button" onClick={onSubmit} className="primary-cta mt-4 w-full justify-center">Submit Mock</button>
        </FullscreenPlayer>
    );
}

function QuestionView({ item, index, total, onAnswer, onSkip, onBookmark, theme = 'light' }) {
    const question = item.question;
    return (
        <div className="space-y-4">
            <div
                className="rounded-full border px-4 py-2 text-xs uppercase tracking-[0.25em]"
                style={{ borderColor: 'var(--border)', background: 'var(--surface-soft)', color: 'var(--text-soft)' }}
            >
                Question {index + 1} of {total}
            </div>
            <div
                className="rounded-3xl border p-5"
                style={{ borderColor: 'var(--border-strong)', background: 'var(--panel-strong)', boxShadow: 'var(--shadow)' }}
            >
                <p className="text-xs uppercase tracking-[0.2em]" style={{ color: 'var(--warning)' }}>{question.subject?.name || 'Subject'} • {question.topic?.name || 'Topic'}</p>
                <h3 className="mt-3 text-lg font-semibold leading-8" style={{ color: 'var(--text-strong)' }}>{question.question_text}</h3>
                <QuestionDiagram diagram={question.diagram} />
                <div className="mt-5 space-y-3">
                    {question.options.map((option) => (
                        <button key={option.id} type="button" onClick={() => onAnswer(option.id)} className="option-card">
                            <span className="option-key">{option.option_key}</span>
                            <span>{option.option_text}</span>
                        </button>
                    ))}
                </div>
            </div>
            <div className="grid grid-cols-2 gap-3">
                <button type="button" onClick={onSkip} className="secondary-cta justify-center">Skip / Review</button>
                <button type="button" onClick={onBookmark} className="secondary-cta justify-center">Bookmark</button>
            </div>
        </div>
    );
}

function BilingualQuestionView({ item, index, total, onAnswer, onSkip, onBookmark, theme = 'light' }) {
    const question = item.question;
    const aiScrollRef = useRef(null);
    const aiTypingTimerRef = useRef(null);
    const [aiThinking, setAiThinking] = useState(false);
    const [aiTypedText, setAiTypedText] = useState('');
    const questionLanguage = String(question?.language || '').trim().toLowerCase();
    const questionHasEnglish = Boolean(String(question?.question_text_en || question?.explanation_en || '').trim());
    const questionHasHindi = Boolean(String(question?.question_text_hi || question?.explanation_hi || '').trim());
    const questionIsBilingual = questionLanguage === 'bilingual' || (!questionLanguage && questionHasEnglish && questionHasHindi);

    useEffect(() => () => {
        if (aiTypingTimerRef.current) {
            window.clearInterval(aiTypingTimerRef.current);
            aiTypingTimerRef.current = null;
        }
    }, []);

    useEffect(() => {
        if (aiTypingTimerRef.current) {
            window.clearInterval(aiTypingTimerRef.current);
            aiTypingTimerRef.current = null;
        }
        setAiThinking(false);
        setAiTypedText('');
    }, [item?.id]);

    const resolveQuestionAiExplanation = (language = 'auto') => {
        const englishText = String(question?.explanation_en || question?.explanation || question?.explanation_hi || '').trim();
        const hindiText = String(question?.explanation_hi || question?.explanation || question?.explanation_en || '').trim();

        if (language === 'en') {
            return englishText || 'Stored English explanation is not available for this question yet.';
        }

        if (language === 'hi') {
            return hindiText || 'इस प्रश्न के लिए stored Hindi explanation अभी उपलब्ध नहीं है।';
        }

        return String(question?.explanation || '').trim() || englishText || hindiText || 'Stored explanation is not available for this question yet.';
    };

    const triggerAiExplain = (language = 'auto') => {
        const explanation = resolveQuestionAiExplanation(language);

        if (aiTypingTimerRef.current) {
            window.clearInterval(aiTypingTimerRef.current);
            aiTypingTimerRef.current = null;
        }

        setAiThinking(true);
        setAiTypedText('');

        window.setTimeout(() => {
            setAiThinking(false);
            let cursor = 0;
            aiTypingTimerRef.current = window.setInterval(() => {
                cursor += 2;
                setAiTypedText(explanation.slice(0, cursor));
                aiScrollRef.current?.scrollIntoView({ behavior: 'smooth', block: 'end' });

                if (cursor >= explanation.length) {
                    window.clearInterval(aiTypingTimerRef.current);
                    aiTypingTimerRef.current = null;
                }
            }, 32);

            aiScrollRef.current?.scrollIntoView({ behavior: 'smooth', block: 'end' });
        }, 700);
    };

    return (
        <div className="space-y-4">
            <div
                className="rounded-full border px-4 py-2 text-xs uppercase tracking-[0.25em]"
                style={{ borderColor: 'var(--border)', background: 'var(--surface-soft)', color: 'var(--text-soft)' }}
            >
                Question {index + 1} of {total}
            </div>
            <div
                className="rounded-3xl border p-5"
                style={{ borderColor: 'var(--border-strong)', background: 'var(--panel-strong)', boxShadow: 'var(--shadow)' }}
            >
                <p className="text-xs uppercase tracking-[0.2em]" style={{ color: 'var(--warning)' }}>{question.subject?.name || 'Subject'} â€¢ {question.topic?.name || 'Topic'}</p>
                <h3 className="mt-3 text-lg font-semibold leading-8" style={{ color: 'var(--text-strong)' }}>{question.question_text}</h3>
                <QuestionDiagram diagram={question.diagram} />
                <div className="mt-5 space-y-3">
                    {question.options.map((option) => (
                        <button key={option.id} type="button" onClick={() => onAnswer(option.id)} className="option-card">
                            <span className="option-key">{option.option_key}</span>
                            <span>{option.option_text}</span>
                        </button>
                    ))}
                </div>
                <div ref={aiScrollRef} className="mt-4 space-y-3">
                    {questionIsBilingual ? (
                        <div className="grid w-full max-w-sm grid-cols-2 gap-3">
                            <button type="button" onClick={() => triggerAiExplain('hi')} className="rounded-full border border-fuchsia-400/30 bg-fuchsia-500/14 px-3 py-2 text-xs font-semibold text-fuchsia-100 transition duration-100 hover:bg-fuchsia-500/20 active:scale-[0.97]">
                                Explain with AI HI
                            </button>
                            <button type="button" onClick={() => triggerAiExplain('en')} className="rounded-full border border-fuchsia-400/30 bg-fuchsia-500/14 px-3 py-2 text-xs font-semibold text-fuchsia-100 transition duration-100 hover:bg-fuchsia-500/20 active:scale-[0.97]">
                                Explain with AI EN
                            </button>
                        </div>
                    ) : (
                        <button type="button" onClick={() => triggerAiExplain()} className="rounded-full border border-fuchsia-400/30 bg-fuchsia-500/14 px-3 py-2 text-xs font-semibold text-fuchsia-100 transition duration-100 hover:bg-fuchsia-500/20 active:scale-[0.97]">
                            Explain with AI
                        </button>
                    )}
                    {aiThinking ? (
                        <div className="inline-flex items-center gap-2 rounded-2xl border px-3 py-2 text-sm" style={{ background: 'var(--surface)', borderColor: 'var(--border)', color: 'var(--text-soft)' }}>
                            <Sparkles className="h-4 w-4 animate-pulse" />
                            AI is Thinking...
                        </div>
                    ) : null}
                    {aiTypedText ? (
                        <div className="rounded-2xl border p-4 text-sm leading-7" style={{ background: 'var(--surface)', borderColor: 'var(--border)', color: 'var(--text-main)' }}>
                            {aiTypedText}
                        </div>
                    ) : null}
                </div>
            </div>
            <div className="grid grid-cols-2 gap-3">
                <button type="button" onClick={onSkip} className="secondary-cta justify-center">Skip / Review</button>
                <button type="button" onClick={onBookmark} className="secondary-cta justify-center">Bookmark</button>
            </div>
        </div>
    );
}

function FullscreenPlayer({ title, subtitle, onClose, children }) {
    return (
        <div className="student-runner" role="dialog" aria-modal="true" aria-label={title}>
            <div className="student-runner__shell">
                <div className="student-runner__header">
                    <div className="student-runner__copy">
                        <p className="student-runner__eyebrow">{title}</p>
                        <p className="student-runner__subtitle">{subtitle}</p>
                    </div>
                    <button type="button" onClick={onClose} className="student-button student-button--secondary">
                        Close
                    </button>
                </div>
                <div className="student-runner__body">
                    {children}
                </div>
            </div>
        </div>
    );
}

function SectionCard({ title, icon: Icon, actionLabel, actionDisabled = false, onAction, children }) {
    return (
        <section className="rounded-[24px] border p-4 shadow-[0_8px_24px_rgba(15,23,42,0.04)]" style={{ background: 'var(--panel-strong)', borderColor: 'var(--border-strong)' }}>
            <div className="mb-4 flex items-center justify-between gap-3">
                <div className="flex items-center gap-3">
                    <div className="flex h-9 w-9 items-center justify-center rounded-2xl" style={{ background: 'color-mix(in srgb, var(--surface-soft) 70%, #dbeafe)', color: '#2563eb' }}>
                        <Icon className="h-4 w-4" />
                    </div>
                    <h2 className="text-base font-semibold" style={{ color: 'var(--text-strong)' }}>{title}</h2>
                </div>
                {actionLabel && (
                    <button
                        type="button"
                        onClick={onAction}
                        disabled={actionDisabled}
                        className="inline-flex min-h-11 items-center gap-2 rounded-full border px-3 py-2 text-xs font-medium disabled:cursor-not-allowed disabled:opacity-50"
                        style={{ borderColor: 'var(--border-strong)', background: 'var(--surface-soft)', color: 'var(--text-strong)' }}
                    >
                        {actionLabel}
                    </button>
                )}
            </div>
            {children}
        </section>
    );
}

function HeroCard({ target }) {
    return (
        <div className="hero-card rounded-[36px] px-5 py-5">
            <div className="flex items-start justify-between gap-4">
                <div className="max-w-[70%]">
                    <p className="text-xs uppercase tracking-[0.28em] text-orange-200/70">{target.title}</p>
                    <h2 className="mt-2 text-2xl font-semibold leading-tight text-white">{target.headline}</h2>
                    <p className="mt-3 text-sm leading-6 text-slate-200/85">{target.reason}</p>
                </div>
                <div className="progress-ring">
                    <span>{target.progress}%</span>
                </div>
            </div>
            <button type="button" className="primary-cta mt-5">
                <Play className="h-4 w-4" /> {target.cta}
            </button>
        </div>
    );
}

function MetricCard({ icon: Icon, label, value, subtext, tone }) {
    return (
        <div className="metric-card">
            <div className={clsx('metric-icon', `tone-${tone}`)}>
                <Icon className="h-4 w-4" />
            </div>
            <p className="mt-4 text-xs uppercase tracking-[0.22em] text-slate-400">{label}</p>
            <p className="mt-2 text-xl font-semibold text-white">{value}</p>
            <p className="mt-1 text-xs text-slate-300">{subtext}</p>
        </div>
    );
}

function MetricMini({ label, value }) {
    return (
        <div className="rounded-2xl border px-4 py-3" style={{ background: 'var(--surface)', borderColor: 'var(--border)' }}>
            <p className="text-xs uppercase tracking-[0.2em]" style={{ color: 'var(--text-muted)' }}>{label}</p>
            <p className="mt-2 text-lg font-semibold" style={{ color: 'var(--text-strong)' }}>{value}</p>
        </div>
    );
}

function ActionCard({ title, subtitle, icon: Icon, onClick }) {
    return (
        <button type="button" onClick={onClick} className="action-card text-left">
            <Icon className="h-5 w-5 text-orange-300" />
            <p className="mt-4 text-sm font-semibold text-white">{title}</p>
            <p className="mt-1 text-xs leading-5 text-slate-300">{subtitle}</p>
        </button>
    );
}

function PlanBadge({ plan }) {
    const icon = plan === 'premium' ? Crown : plan === 'trial' ? Sparkles : Lock;
    const Icon = icon;
    return (
        <span className={clsx('inline-flex items-center gap-2 rounded-full px-3 py-2 text-[10px] font-medium uppercase tracking-[0.2em]', plan === 'premium' ? 'bg-amber-500/15 text-amber-100' : plan === 'trial' ? 'bg-sky-500/15 text-sky-100' : 'bg-slate-800 text-slate-200')}>
            <Icon className="h-3.5 w-3.5" /> {plan}
        </span>
    );
}

function ViniChatModal({ open, onClose, draft, onDraftChange, onSend, sending, messages, coachPrompt, theme = 'dark' }) {
    if (!open) {
        return null;
    }

    return (
        <div
            className="student-vini-modal"
            role="dialog"
            aria-modal="true"
            aria-label="Vini AI chat"
            onClick={onClose}
        >
            <div className="student-vini-modal__panel" onClick={(event) => event.stopPropagation()}>
                <div className="student-vini-modal__header">
                    <div>
                        <p className="student-vini-modal__eyebrow">Vini AI</p>
                        <h3 className="student-vini-modal__title">Exam Mentor</h3>
                    </div>
                    <button type="button" onClick={onClose} className="student-icon-button" aria-label="Close Vini chat">
                        <X className="h-4 w-4" />
                    </button>
                </div>

                <div className="student-vini-modal__body">
                    {messages.length === 0 ? (
                        <div className="student-vini-modal__welcome">
                            <p className="student-vini-modal__welcome-title">Poocho jo bhi exam, topic, mock analysis, formula, ya current affairs se related ho.</p>
                            {coachPrompt ? <p className="student-vini-modal__welcome-copy">{coachPrompt}</p> : null}
                        </div>
                    ) : null}

                    {messages.map((item) => (
                        <div key={item.id} className={clsx('flex', item.role === 'user' ? 'justify-end' : 'justify-start')}>
                            <div className={clsx('student-vini-modal__message', item.role === 'user' ? 'student-vini-modal__message--user' : 'student-vini-modal__message--assistant')}>
                                <p>{item.text}</p>
                                {item.role === 'assistant' && item.source ? (
                                    <span className="student-vini-modal__source">
                                        {labelize(item.source)}
                                    </span>
                                ) : null}
                            </div>
                        </div>
                    ))}

                    {sending ? (
                        <div className="flex justify-start">
                            <div className="student-vini-modal__message student-vini-modal__message--assistant">
                                Vini is thinking...
                            </div>
                        </div>
                    ) : null}
                </div>

                <div className="student-vini-modal__composer">
                    <div className="flex items-end gap-3">
                        <textarea
                            rows={2}
                            value={draft}
                            onChange={(event) => onDraftChange(event.target.value)}
                            placeholder="Ask Vini about a topic, current affairs, mock mistake, ya formula..."
                            className="student-vini-modal__textarea"
                        />
                        <button
                            type="button"
                            onClick={onSend}
                            disabled={sending || !draft.trim()}
                            className="student-vini-modal__send"
                        >
                            <Send className="h-4 w-4" />
                        </button>
                    </div>
                </div>
            </div>
        </div>
    );
}

function BottomNav({ currentPath, theme = 'light' }) {
    const normalizedPath = currentPath === '/progress' ? '/community' : currentPath;
    return (
        <nav className="student-bottom-nav">
            <div className="student-bottom-nav__inner grid grid-cols-5 gap-1 lg:flex lg:h-full lg:flex-col lg:gap-3">
                <div
                    className={clsx(
                        'hidden lg:flex lg:flex-col lg:gap-1 lg:rounded-[22px] lg:px-4 lg:py-4',
                        theme === 'light' ? 'lg:border lg:border-[#ede9fe] lg:bg-[#faf7ff]' : 'lg:border lg:border-white/10 lg:bg-white/5'
                    )}
                >
                    <span className={clsx('text-[11px] font-semibold uppercase tracking-[0.24em]', theme === 'light' ? 'text-[#7c3aed]' : 'text-fuchsia-200')}>Vertex Exam</span>
                    <span className="text-sm font-semibold" style={{ color: 'var(--text-strong)' }}>Navigation</span>
                </div>
                {navItems.map((item) => {
                    const Icon = item.icon;
                    const active = normalizedPath === item.path;
                    return (
                        <Link
                            key={item.path}
                            to={item.path}
                            aria-label={item.label}
                            className={clsx(
                                'student-bottom-nav__item px-1 py-2 transition lg:flex-row lg:justify-start lg:gap-3 lg:px-4 lg:py-3 lg:text-[14px]',
                                active && 'is-active'
                            )}
                        >
                            <Icon className="student-bottom-nav__icon mb-1 lg:mb-0" />
                            <span className="student-bottom-nav__label">{item.label}</span>
                        </Link>
                    );
                })}
            </div>
        </nav>
    );
}

function FormInput({ label, value, onChange, type = 'text' }) {
    return (
        <label className="block">
            <span className="mb-2 block text-xs uppercase tracking-[0.2em] text-slate-400">{label}</span>
            <input type={type} value={value || ''} onChange={(event) => onChange(event.target.value)} className="field-control" />
        </label>
    );
}

function FormSelect({ label, value, onChange, options, allowBlank = false }) {
    return (
        <label className="block">
            <span className="mb-2 block text-xs uppercase tracking-[0.2em] text-slate-400">{label}</span>
            <select value={value || ''} onChange={(event) => onChange(event.target.value)} className="field-control">
                {allowBlank && <option value="">Any</option>}
                {options.map((option) => (
                    <option key={option.value} value={option.value}>{option.label}</option>
                ))}
            </select>
        </label>
    );
}

function labelize(value) {
    return (value || '').replace(/_/g, ' ').replace(/\b\w/g, (char) => char.toUpperCase());
}

function humanizePlan(plan) {
    return plan === 'premium' ? 'Premium' : plan === 'trial' ? 'Trial Access' : 'Free Mode';
}

function resolveCoach(bootstrap) {
    const coach = bootstrap?.coach;

    return coach && coach.enabled !== false ? coach : null;
}

function resolveCoachHeadline(bootstrap, fallback = 'Let\'s improve your score') {
    return resolveCoach(bootstrap)?.headline || fallback;
}

function resolveCoachSummary(bootstrap, fallback = 'Target your weak area with guided mentor practice.') {
    return resolveCoach(bootstrap)?.summary || bootstrap?.recommendation?.reason || fallback;
}

function resolveCoachWhySummary(bootstrap, fallback = '') {
    return resolveCoach(bootstrap)?.why_summary || fallback;
}

function resolveCoachWeeklyReview(bootstrap) {
    return resolveCoach(bootstrap)?.weekly_review_preview || null;
}

function resolveCoachActionType(bootstrap, fallback = 'mixed_practice') {
    return resolveCoach(bootstrap)?.primary_cta?.action_type || bootstrap?.recommendation?.action_type || fallback;
}

function resolveCoachPrimaryLabel(bootstrap, fallback = 'Improve Now') {
    return resolveCoach(bootstrap)?.primary_cta?.label || fallback;
}

function derivePath(actionType) {
    if (String(actionType).includes('revision')) return '/practice';
    if (String(actionType).includes('mock')) return '/mock?view=full';
    if (String(actionType).includes('profile')) return '/profile';
    if (String(actionType).includes('subject') || String(actionType).includes('practice')) return '/practice';
    return '/practice';
}

function getChartTheme(theme) {
    return theme === 'dark'
        ? {
            axis: '#94a3b8',
            grid: '#1e293b',
            tooltipBg: '#0f172a',
            tooltipBorder: 'rgba(148,163,184,0.2)',
        }
        : {
            axis: '#5b6b80',
            grid: '#d9e2ec',
            tooltipBg: '#ffffff',
            tooltipBorder: 'rgba(15,23,42,0.1)',
        };
}

async function loadSession(sessionId) {
    return loadPracticeSession(sessionId);
}

function formatExamClock(totalSeconds) {
    const safe = Math.max(0, Number(totalSeconds || 0));
    const hours = Math.floor(safe / 3600);
    const minutes = Math.floor((safe % 3600) / 60);
    const seconds = safe % 60;

    return [hours, minutes, seconds].map((part) => String(part).padStart(2, '0')).join(':');
}

function findAnswerOption(answer, optionId) {
    if (optionId === null || typeof optionId === 'undefined') {
        return null;
    }

    return (answer.question?.options || []).find((option) => String(option.id) === String(optionId)) || null;
}

function isSkipSelection(answer, optionId) {
    return findAnswerOption(answer, optionId)?.option_key === 'E';
}

function getAttemptedState(answer, draftSelections) {
    const selected = draftSelections[answer.id] ?? answer.selected_option_id ?? null;

    if (answer.is_marked_for_review) return 'review';
    if (selected && !isSkipSelection(answer, selected)) return 'attempted';

    return 'unattempted';
}

function getCompletedReviewState(answer) {
    const selected = answer.selected_option_id ?? null;

    if (!selected) return 'skipped';

    const selectedOption = (answer.question?.options || []).find((option) => String(option.id) === String(selected));
    if (selectedOption?.option_key === 'E') return 'fifth_option';

    const correctOption = (answer.question?.options || []).find((option) => option.is_correct);
    if (!correctOption) return 'attempted';

    return String(correctOption.id) === String(selected) ? 'correct' : 'wrong';
}

function buildAttemptSummary(attempt, draftSelections) {
    const answers = attempt.answers || [];
    const attempted = answers.filter((answer) => {
        const selected = draftSelections[answer.id] ?? answer.selected_option_id ?? null;
        return selected && !isSkipSelection(answer, selected);
    }).length;
    const marked = answers.filter((answer) => answer.is_marked_for_review).length;

    return {
        attempted,
        marked,
        unattempted: Math.max(0, answers.length - attempted),
        totalTimeTaken: attempt.elapsed_seconds || attempt.time_spent_seconds || 0,
    };
}

function getReviewOptionTone(option, answer, isLightTheme = false) {
    if (option.is_correct) {
        return {
            background: 'rgba(34,197,94,0.14)',
            color: isLightTheme ? '#166534' : '#dcfce7',
            badgeBackground: 'rgba(34,197,94,0.2)',
        };
    }

    if (answer.selected_option_id === option.id && !option.is_correct) {
        return {
            background: 'rgba(239,68,68,0.14)',
            color: isLightTheme ? '#b91c1c' : '#fecaca',
            badgeBackground: 'rgba(239,68,68,0.22)',
        };
    }

    return {
        background: 'var(--surface)',
        color: 'var(--text-main)',
        badgeBackground: 'var(--surface-soft)',
    };
}

function getAiExplainButtonTone(isLightTheme = false) {
    return {
        background: isLightTheme ? 'rgba(217,70,239,0.08)' : 'rgba(217,70,239,0.14)',
        borderColor: isLightTheme ? 'rgba(162,28,175,0.24)' : 'rgba(217,70,239,0.3)',
        color: isLightTheme ? '#86198f' : '#f5d0fe',
    };
}

function buildMockResultSummary(attempt) {
    const safeScore = Number(attempt?.score ?? 0);
    const safeAccuracy = getAccuracyPercentV2(attempt);
    const correct = Number(attempt?.correct_count ?? 0);
    const incorrect = Number(attempt?.wrong_count ?? 0);
    const unattempted = Number(attempt?.skipped_count ?? 0);
    const attempted = correct + incorrect;
    const questionCount = Number(attempt?.answers?.length || attempt?.mock_test?.question_count || attempt?.instruction_snapshot?.question_count || 0);
    const marksPerQuestion = Number(attempt?.instruction_snapshot?.mark_per_question || attempt?.mock_test?.meta?.mark_per_question || 1);
    const totalMarks = Math.max(questionCount * marksPerQuestion, questionCount || safeScore || 1);
    const analysisUi = attempt?.analysis?.ui || {};
    const cutoff = analysisUi.cutoff || {};
    const weakTopics = (analysisUi.weak_topics || []).map((topic, index) => ({
        topic_id: topic.topic_id ?? topic.master_topic_id ?? index + 1,
        topic_name: topic.topic_name ?? topic.name ?? 'Weak topic',
        name: topic.name ?? topic.topic_name ?? 'Weak topic',
        subject_name: topic.subject_name ?? '',
        weakness: topic.weakness ?? null,
    }));
    const nextSteps = analysisUi.next_steps || [];
    const askAiLines = analysisUi.ask_ai_lines || [];
    const sections = (analysisUi.subject_sections || []).map((section) => ({
        name: section.subject_name,
        score: Number(section.score ?? section.correct ?? 0),
        correct: Number(section.correct || 0),
        wrong: Number(section.wrong || 0),
        unattempted: Number(section.unattempted || 0),
        total: Math.max(1, Number(section.total || 0)),
    }));
    const insightIcons = {
        easy_mistake: '!',
        time_issue: '⏱',
        guessing: '⚡',
        skipping: '⚡',
    };
    const insightTitles = {
        easy_mistake: 'Easy Mistakes',
        time_issue: 'Time Pattern',
        guessing: 'Guessing Pattern',
        skipping: 'Skipping Pattern',
    };
    const insights = (analysisUi.insights || []).map((insight) => ({
        icon: insightIcons[insight.type] || '•',
        title: insightTitles[insight.type] || 'Insight',
        subtitle: insight.text,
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

    const publishedRank = toFiniteNumber(attempt?.rank, null);
    const publishedPercentile = toFiniteNumber(attempt?.percentile, null);
    const totalCandidates = toFiniteNumber(attempt?.total_candidates ?? attempt?.analysis?.ui?.total_candidates, null);

    return {
        headline: analysisUi.headline || 'You need improvement',
        scoreText: `${safeScore} / ${totalMarks}`,
        rankText: publishedRank !== null ? `${clampNumber(publishedRank)}/${totalCandidates !== null ? clampNumber(totalCandidates, 1) : '--'}` : 'Not published',
        percentileText: publishedPercentile !== null ? `${clampPercent(publishedPercentile)}%` : 'Not published',
        accuracyText: `${safeAccuracy}%`,
        attempted,
        correct,
        incorrect,
        unattempted,
        cutoffRangeText,
        scorePercent,
        cutoffAvailable,
        cutoffStartPercent,
        cutoffEndPercent,
        sections,
        weakTopics,
        resolvedCutoffRangeText: cutoffRangeText,
        belowText,
        clearText,
        insights,
        nextSteps,
        askAiLines,
    };
}

function getAccuracyPercentV2(result) {
    const correct = toFiniteNumber(result?.correct ?? result?.correct_count, null);
    const wrong = toFiniteNumber(result?.wrong ?? result?.wrong_count ?? result?.incorrect, null);
    const attempted = toFiniteNumber(
        result?.attempted,
        correct !== null && wrong !== null ? correct + wrong : null,
    );

    if (correct !== null && attempted && attempted > 0) {
        return clampPercent((correct / attempted) * 100);
    }

    const direct = toFiniteNumber(
        result?.accuracy_percent
        ?? result?.accuracy
        ?? result?.percentage
        ?? result?.result_percentage,
        null,
    );

    if (direct !== null) {
        return clampPercent(direct);
    }

    return 0;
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

function getResultScoreV2(result) {
    const obtainedRaw = toFiniteNumber(
        result?.score
        ?? result?.marks_obtained
        ?? result?.obtained_marks,
        null,
    );
    const totalRaw = toFiniteNumber(
        result?.total_marks
        ?? result?.max_marks
        ?? result?.total_score,
        null,
    );

    return {
        obtained: obtainedRaw === null ? '--' : clampNumber(obtainedRaw),
        total: totalRaw === null ? '--' : clampNumber(totalRaw),
        obtainedValue: obtainedRaw === null ? null : clampNumber(obtainedRaw),
        totalValue: totalRaw === null ? null : clampNumber(totalRaw),
    };
}

function getMockResultPerformanceMetaV2(scorePercent, isLightTheme = true) {
    const safePercent = clampPercent(scorePercent);

    if (safePercent >= 80) {
        return {
            label: 'Excellent',
            textColor: isLightTheme ? '#166534' : '#DCFCE7',
            badgeText: isLightTheme ? '#16A34A' : '#DCFCE7',
            badgeBg: isLightTheme ? '#DCFCE7' : 'rgba(34,197,94,0.16)',
            badgeBorder: isLightTheme ? '#BBF7D0' : 'rgba(34,197,94,0.3)',
            heroGradient: isLightTheme ? ['#ECFDF5', '#DCFCE7'] : ['#052e2b', '#14532d'],
            heroBorder: isLightTheme ? '#BBF7D0' : 'rgba(34,197,94,0.3)',
            ringColor: isLightTheme ? '#16A34A' : '#4ADE80',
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
            ringColor: isLightTheme ? '#2563EB' : '#93C5FD',
            iconColor: isLightTheme ? '#2563EB' : '#BFDBFE',
        };
    }

    if (safePercent >= 40) {
        return {
            label: 'Average',
            textColor: isLightTheme ? '#92400E' : '#FDE68A',
            badgeText: isLightTheme ? '#D97706' : '#FDE68A',
            badgeBg: isLightTheme ? '#FEF3C7' : 'rgba(245,158,11,0.16)',
            badgeBorder: isLightTheme ? '#FDE68A' : 'rgba(245,158,11,0.3)',
            heroGradient: isLightTheme ? ['#FFFBEB', '#FEF3C7'] : ['#451a03', '#78350f'],
            heroBorder: isLightTheme ? '#FDE68A' : 'rgba(245,158,11,0.3)',
            ringColor: isLightTheme ? '#F59E0B' : '#FBBF24',
            iconColor: isLightTheme ? '#D97706' : '#FCD34D',
        };
    }

    return {
        label: 'Poor',
        textColor: isLightTheme ? '#991B1B' : '#FECACA',
        badgeText: isLightTheme ? '#DC2626' : '#FECACA',
        badgeBg: isLightTheme ? '#FEE2E2' : 'rgba(239,68,68,0.16)',
        badgeBorder: isLightTheme ? '#FECACA' : 'rgba(239,68,68,0.3)',
        heroGradient: isLightTheme ? ['#FFF7ED', '#FEE2E2'] : ['#450a0a', '#7f1d1d'],
        heroBorder: isLightTheme ? '#FED7AA' : 'rgba(239,68,68,0.3)',
        ringColor: isLightTheme ? '#EF4444' : '#F87171',
        iconColor: isLightTheme ? '#DC2626' : '#FCA5A5',
    };
}

function getMockResultActionCardsV2(summary) {
    const weakTopicCount = summary.weakTopics.length;
    const actionHints = summary.nextSteps.slice(0, 3);

    return [
        {
            key: 'practice',
            title: 'Weak Areas Practice',
            subtitle: actionHints[0]?.text || (weakTopicCount > 0 ? `${weakTopicCount} weak topic${weakTopicCount === 1 ? '' : 's'} tracked` : 'Weak topics not available'),
            iconColor: '#2563EB',
            iconBg: '#DBEAFE',
            cta: 'practice',
        },
        {
            key: 'solutions',
            title: 'Review Solutions',
            subtitle: actionHints[1]?.text || `${summary.incorrect} incorrect answer${summary.incorrect === 1 ? '' : 's'}`,
            iconColor: '#16A34A',
            iconBg: '#DCFCE7',
            cta: 'solutions',
        },
        {
            key: 'retry',
            title: 'Retry Mock',
            subtitle: actionHints[2]?.text || `${summary.accuracyText} accuracy right now`,
            iconColor: '#7C3AED',
            iconBg: '#F3E8FF',
            cta: 'retry',
        },
    ];
}

function buildMockResultSummaryV2(attempt) {
    const scorePair = getResultScoreV2(attempt);
    const safeScore = scorePair.obtainedValue ?? 0;
    const correct = clampNumber(attempt?.correct_count ?? attempt?.correct ?? 0);
    const incorrect = clampNumber(attempt?.wrong_count ?? attempt?.incorrect ?? 0);
    const unattempted = clampNumber(attempt?.skipped_count ?? attempt?.unattempted ?? 0);
    const attempted = clampNumber(attempt?.attempted ?? (correct + incorrect));
    const questionCount = clampNumber(attempt?.answers?.length || attempt?.mock_test?.question_count || attempt?.instruction_snapshot?.question_count || 0);
    const marksPerQuestion = Math.max(0, toFiniteNumber(attempt?.instruction_snapshot?.mark_per_question || attempt?.mock_test?.meta?.mark_per_question || 1, 1));
    const derivedTotalMarks = questionCount > 0 ? questionCount * marksPerQuestion : 0;
    const totalMarks = scorePair.totalValue ?? Math.max(derivedTotalMarks, safeScore, 0);
    const accuracyPercent = getAccuracyPercentV2(attempt);
    const analysisUi = attempt?.analysis?.ui || {};
    const mockType = `${attempt?.mock_test?.mock_type || ''}`.trim().toLowerCase();
    const cutoff = analysisUi.cutoff || {};
    const weakTopics = (analysisUi.weak_topics || []).map((topic, index) => ({
        topic_id: topic.topic_id ?? topic.master_topic_id ?? index + 1,
        topic_name: topic.topic_name ?? topic.name ?? 'Weak topic',
        subject_name: topic.subject_name ?? topic.subject ?? '',
        weakness: topic.weakness ?? null,
    })).filter((topic) => String(topic.topic_name || '').trim().length > 0);
    const strongTopics = (analysisUi.strong_topics || []).map((topic, index) => ({
        topic_id: topic.topic_id ?? topic.master_topic_id ?? index + 1,
        topic_name: topic.topic_name ?? topic.name ?? 'Strong topic',
        subject_name: topic.subject_name ?? topic.subject ?? '',
        strongIndex: topic.strong_index ?? null,
        accuracy: topic.accuracy ?? null,
    })).filter((topic) => String(topic.topic_name || '').trim().length > 0);
    const nextSteps = (analysisUi.next_steps || []).map((step, index) => ({
        id: step.id ?? step.topic_id ?? index + 1,
        title: step.title ?? '',
        text: step.text ?? step.subtitle ?? step.title ?? 'Recommended next step',
    }));
    const askAiLines = (analysisUi.ask_ai_lines || []).filter(Boolean);
    const rawSections = (analysisUi.subject_sections || []).map((section) => ({
        name: section.subject_name || section.name || 'Subject',
        score: clampNumber(section.score ?? section.correct ?? 0),
        correct: clampNumber(section.correct || 0),
        wrong: clampNumber(section.wrong || 0),
        unattempted: clampNumber(section.unattempted || 0),
        total: clampNumber(section.total || 0),
    })).filter((section) => String(section.name || '').trim().length > 0);
    const sections = mockType === 'topic'
        ? [{
            name: getTopicPerformanceLabel(attempt?.mock_test?.title || attempt?.mock_test?.name, rawSections[0]?.name || 'Topic'),
            score: clampNumber(correct || 0),
            correct: clampNumber(correct || 0),
            wrong: clampNumber(incorrect || 0),
            unattempted: clampNumber(unattempted || 0),
            total: clampNumber((attempted || 0) + (unattempted || 0), 0),
        }]
        : rawSections;
    const insightIcons = {
        easy_mistake: 'warning',
        time_issue: 'clock',
        guessing: 'flash',
        skipping: 'flash',
    };
    const insights = (analysisUi.insights || []).map((insight) => ({
        icon: insightIcons[insight.type] || 'sparkles',
        text: insight.text,
    })).filter((insight) => String(insight.text || '').trim().length > 0);
    const smartInsights = (analysisUi.smart_insights || []).map((section, sectionIndex) => ({
        key: section.key ?? `smart-${sectionIndex + 1}`,
        title: section.title ?? 'Smart Insight',
        variant: section.variant ?? null,
        subtitle: section.subtitle ?? '',
        badge_text: section.badge_text ?? '',
        summary: section.summary && typeof section.summary === 'object' ? section.summary : {},
        total_duration_seconds: Number(section.total_duration_seconds || 0),
        items: Array.isArray(section.items) ? section.items : [],
        lines: (section.lines || []).filter((line) => String(line || '').trim().length > 0),
    })).filter((section) => {
        if (section.key === 'pace_timeline' && section.variant === 'single_summary') {
            return section.items.length > 0;
        }

        return section.lines.length > 0;
    });
    const cutoffAvailable = Boolean(cutoff.available);
    const cutoffMin = toFiniteNumber(cutoff.range_min ?? cutoff.cutoff, null);
    const cutoffMax = toFiniteNumber(cutoff.range_max ?? cutoff.cutoff, null);
    const cutoffRangeText = cutoffAvailable && cutoffMin !== null && cutoffMax !== null
        ? `Expected Cutoff: ${cutoffMin} - ${cutoffMax}`
        : 'Cutoff data is not available yet';
    const scorePercent = totalMarks > 0 ? clampPercent((safeScore / totalMarks) * 100) : 0;
    const cutoffReference = toFiniteNumber(cutoff.cutoff ?? cutoffMin, 0);
    const scoreGap = Math.max(0, toFiniteNumber(cutoff.gap || (cutoffReference ? cutoffReference - safeScore : 0), 0));
    const belowText = cutoffAvailable
        ? (safeScore >= cutoffReference ? 'Aap cutoff line ke upar ho.' : `Aap ${scoreGap} marks cutoff se neeche ho.`)
        : 'Result analysis weakness system ke hisaab se dikhaya gaya hai.';
    const clearText = cutoffAvailable
        ? (safeScore >= cutoffReference ? 'Aap clear karne ki strong position me ho.' : (scoreGap <= 10 ? 'Bas thoda aur push chahiye.' : 'Ab weak topics par kaam karna hoga.'))
        : `Overall weakness: ${toFiniteNumber(attempt?.analysis?.overall_mock_weakness, 0)?.toFixed(2) ?? '0.00'}`;
    const performanceMeta = getMockResultPerformanceMetaV2(scorePercent);

    return {
        headline: analysisUi.headline || 'Paper overall theek raha',
        scoreText: `${scorePair.obtained} / ${scorePair.total}`,
        scoreObtained: scorePair.obtained,
        scoreTotal: scorePair.total,
        scorePercent,
        rankText: toFiniteNumber(attempt?.rank, null) !== null
            ? `${clampNumber(attempt.rank)}/${toFiniteNumber(attempt?.total_candidates ?? attempt?.analysis?.ui?.total_candidates, null) !== null ? clampNumber(attempt?.total_candidates ?? attempt?.analysis?.ui?.total_candidates, 1) : '--'}`
            : 'Not published',
        percentileText: toFiniteNumber(attempt?.percentile, null) !== null ? `${clampPercent(attempt.percentile)}%` : 'Not published',
        accuracyText: `${accuracyPercent}%`,
        accuracyPercent,
        attempted,
        correct,
        incorrect,
        unattempted,
        mockType,
        performanceTitle: mockType === 'topic' ? 'Topic Performance' : 'Subject Performance',
        sections,
        weakTopics,
        strongTopics,
        belowText,
        clearText,
        insights: insights.length > 0
            ? insights
            : askAiLines.slice(0, 3).map((line, index) => ({
                icon: ['warning', 'clock', 'flash'][index] || 'sparkles',
                text: line,
            })),
        smartInsights,
        smartInsightsEligible: ['full', 'expert', 'pyq'].includes(mockType),
        nextSteps,
        askAiLines,
        performanceMeta,
        actionCards: getMockResultActionCardsV2({
            weakTopics,
            nextSteps,
            incorrect,
            accuracyText: `${accuracyPercent}%`,
        }),
    };
}

function collectWeakTopicIds(weakTopics) {
    return Array.from(new Set((Array.isArray(weakTopics) ? weakTopics : [])
        .map((topic) => Number(topic?.topic_id || topic?.master_topic_id || 0))
        .filter((id) => Number.isInteger(id) && id > 0)));
}

function buildMockResultPracticePayload(attempt, summary) {
    if (attempt?.result_practice_payload) {
        return attempt.result_practice_payload;
    }

    const weakTopicIds = collectWeakTopicIds(summary?.weakTopics);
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
    const normalized = String(status || '').trim().toLowerCase();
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
    const normalized = String(subjectName || '').trim().toLowerCase();
    const presets = {
        english: { label: 'ABC', tone: 'violet' },
        'general awareness': { label: 'GA', tone: 'blue' },
        'general science': { label: 'GS', tone: 'cyan' },
        'haryana gk': { label: 'HG', tone: 'orange' },
        hindi: { label: 'अ', tone: 'pink' },
        'logical reasoning': { label: 'LR', tone: 'purple' },
        mathematics: { label: 'M', tone: 'green' },
    };

    if (presets[normalized]) {
        return presets[normalized];
    }

    const words = String(subjectName || 'Subject')
        .split(/\s+/)
        .filter(Boolean);
    const label = words.slice(0, 2).map((word) => word[0]).join('').toUpperCase() || 'S';

    return { label, tone: 'slate' };
}

function formatSmartInsightSections(smartInsights) {
    return (Array.isArray(smartInsights) ? smartInsights : []).map((section) => {
        const items = Array.isArray(section?.items) ? section.items : [];
        const lines = Array.isArray(section?.lines) ? section.lines.filter((line) => String(line || '').trim().length > 0) : [];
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
                        status: String(item?.status || 'on time'),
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
                        rank: clampNumber(item?.rank || 0, 0),
                        cohortSize: clampNumber(item?.cohort_size || 0, 0),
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

function MockIntroSheet({ mock, busy = false, errorText = '', onClose, onStart }) {
    const [agreed, setAgreed] = useState(false);
    const [agreementInvalid, setAgreementInvalid] = useState(false);
    const [agreementShakeTick, setAgreementShakeTick] = useState(0);
    const agreementInvalidTimerRef = useRef(null);
    const instructions = mock.instruction_snapshot || {};
    const startButtonStyle = agreed && !busy
        ? {
            background: 'var(--action-primary)',
            color: '#ffffff',
            border: '1px solid transparent',
            boxShadow: '0 16px 32px color-mix(in srgb, var(--action-primary) 24%, transparent)',
        }
        : {
            background: 'var(--surface-alt)',
            color: 'var(--text-strong)',
            border: '1px solid var(--border-strong)',
            boxShadow: 'none',
        };
    const instructionLines = [
        `This test contains ${instructions.question_count || mock.question_count || 0} questions.`,
        `Each question has ${instructions.options_per_question || 5} options. The last option is Not attempted.`,
        `You have ${instructions.duration_minutes || mock.duration || 0} minutes to complete this test.`,
        `Each correct answer carries ${instructions.mark_per_question || 1} mark.`,
        'Selecting a wrong option or selecting Not attempted gives 0 marks.',
        `Leaving a question completely blank deducts ${instructions.unselected_penalty || 1} mark.`,
        ...(mock?.submit_lock?.required ? [mock.submit_lock.rule_text] : []),
    ];

    useEffect(() => () => {
        if (agreementInvalidTimerRef.current) {
            window.clearTimeout(agreementInvalidTimerRef.current);
        }
    }, []);

    const clearAgreementFeedback = () => {
        if (agreementInvalidTimerRef.current) {
            window.clearTimeout(agreementInvalidTimerRef.current);
            agreementInvalidTimerRef.current = null;
        }
        setAgreementInvalid(false);
    };

    const triggerAgreementFeedback = () => {
        if (typeof window !== 'undefined' && typeof window.navigator?.vibrate === 'function') {
            window.navigator.vibrate(35);
        }
        if (agreementInvalidTimerRef.current) {
            window.clearTimeout(agreementInvalidTimerRef.current);
        }
        setAgreementInvalid(true);
        setAgreementShakeTick((tick) => tick + 1);
        agreementInvalidTimerRef.current = window.setTimeout(() => {
            setAgreementInvalid(false);
            agreementInvalidTimerRef.current = null;
        }, 520);
    };

    const handleAgreementChange = (event) => {
        const nextChecked = event.target.checked;
        setAgreed(nextChecked);
        if (nextChecked) {
            clearAgreementFeedback();
        }
    };

    const handleStartClick = () => {
        if (busy) {
            return;
        }

        if (!agreed) {
            triggerAgreementFeedback();
            return;
        }

        clearAgreementFeedback();
        onStart();
    };

    return (
        <div className="fixed inset-0 z-50 overflow-y-auto px-4 py-5 backdrop-blur-xl" style={{ background: 'var(--overlay)' }} role="dialog" aria-modal="true" aria-labelledby="mock-intro-title">
            <div className="mx-auto max-w-md">
                <div className="rounded-[30px] border p-5 shadow-2xl" style={{ background: 'var(--panel-strong)', borderColor: 'var(--border-strong)', boxShadow: 'var(--shadow)' }}>
                    <div className="flex items-start justify-between gap-4">
                        <div>
                            <p className="text-xs uppercase tracking-[0.26em] text-orange-200/70">Exam Instructions</p>
                            <h2 id="mock-intro-title" className="mt-2 text-2xl font-semibold" style={{ color: 'var(--text-strong)' }}>{mock.title}</h2>
                            <p className="mt-2 text-sm" style={{ color: 'var(--text-soft)' }}>{mock.exam || 'Vertex Exam mock test'} will begin after you confirm the rules below.</p>
                        </div>
                        <button type="button" onClick={onClose} className="icon-badge" aria-label="Close mock instructions">
                            <X className="h-4 w-4" />
                        </button>
                    </div>

                    <div className="mt-5 space-y-3">
                        {instructionLines.map((line) => (
                            <div key={line} className="flex items-start gap-3 rounded-2xl border px-4 py-3" style={{ background: 'var(--surface-soft)', borderColor: 'var(--border)' }}>
                                <div className="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full border text-xs font-semibold" style={{ background: 'var(--surface-alt)', borderColor: 'var(--border-strong)', color: 'var(--text-strong)' }}>i</div>
                                <p className="text-sm leading-6" style={{ color: 'var(--text-main)' }}>{line}</p>
                            </div>
                        ))}
                    </div>

                    <label
                        key={`mock-intro-agreement-${agreementShakeTick}`}
                        className={clsx(
                            'mt-5 flex items-start gap-3 rounded-2xl border px-4 py-4 ve-mock-intro-check',
                            agreementInvalid && 've-mock-intro-check--invalid ve-mock-intro-check--shake',
                        )}
                        style={{ background: 'var(--surface-soft)', borderColor: agreementInvalid ? '#ef4444' : 'var(--border)' }}
                    >
                        <input type="checkbox" checked={agreed} onChange={handleAgreementChange} className="mt-1 h-4 w-4 accent-orange-500" />
                        <span className="text-sm leading-6" style={{ color: 'var(--text-main)' }}>I have carefully read the instructions and have understood them. I agree not to cheat or use unfair means in this exam.</span>
                    </label>

                    {errorText ? (
                        <p className="mt-4 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                            {errorText}
                        </p>
                    ) : null}

                    <div className="mt-5 grid grid-cols-2 gap-3">
                        <button type="button" onClick={onClose} disabled={busy} className="secondary-cta justify-center disabled:cursor-not-allowed disabled:opacity-50">Cancel</button>
                        <button
                            type="button"
                            disabled={busy}
                            onClick={handleStartClick}
                            className="primary-cta justify-center disabled:cursor-not-allowed disabled:opacity-100"
                            style={startButtonStyle}
                        >
                            Agree & Start
                        </button>
                    </div>
                </div>
            </div>
        </div>
    );
}

function MockExamPlayer({ attempt, busy, submittedView = 'result', theme = 'light', onClose, onAnswer, onSubmit, onPause, onReportQuestion, onRegisterViolation, onReattempt, onSwitchSubmittedAttempt, onOpenMentor }) {
    const [currentAnswerId, setCurrentAnswerId] = useState(() => {
        const firstPending = attempt.answers?.find((item) => item.selected_option_id === null && !item.is_marked_for_review);
        return firstPending?.id || attempt.answers?.[0]?.id || null;
    });
    const [draftSelections, setDraftSelections] = useState(() => Object.fromEntries((attempt.answers || []).map((item) => [item.id, item.selected_option_id ?? null])));
    const [summaryOpen, setSummaryOpen] = useState(false);
    const [summaryReason, setSummaryReason] = useState('');
    const [, setQuestionTick] = useState(0);
    const [remainingSeconds, setRemainingSeconds] = useState(() => Math.max(0, attempt.time_remaining_seconds || 0));
    const [warningText, setWarningText] = useState('');
    const [draftSwitchCounts, setDraftSwitchCounts] = useState(() => Object.fromEntries((attempt.answers || []).map((item) => [item.id, Number(item.option_switch_count || 0)])));
    const [draftAnswerChanged, setDraftAnswerChanged] = useState(() => Object.fromEntries((attempt.answers || []).map((item) => [item.id, Boolean(item.final_answer_changed)])));
    const [draftRevisited, setDraftRevisited] = useState(() => Object.fromEntries((attempt.answers || []).map((item) => [item.id, Boolean(item.was_revisited)])));
    const questionEnteredAtRef = useRef(Date.now());
    const stripRefs = useRef(new Map());
    const stripContainerRef = useRef(null);
    const reviewStripRefs = useRef(new Map());
    const reviewStripContainerRef = useRef(null);
    const hiddenAtRef = useRef(null);
    const localViolationCountRef = useRef(Number(attempt.violation_count || 0));
    const [submittedTab, setSubmittedTab] = useState(submittedView);
    const [reviewAnswerId, setReviewAnswerId] = useState(() => attempt.answers?.[0]?.id || null);
    const [reviewFilter, setReviewFilter] = useState('all');
    const [questionReportOpen, setQuestionReportOpen] = useState(false);
    const [questionReportIssueType, setQuestionReportIssueType] = useState('wrong_question');
    const [questionReportMoreInfo, setQuestionReportMoreInfo] = useState('');
    const [questionReportSubmitting, setQuestionReportSubmitting] = useState(false);
    const [questionReportError, setQuestionReportError] = useState('');
    const [aiThinking, setAiThinking] = useState(false);
    const [aiTypedText, setAiTypedText] = useState('');
    const [resultAiOpen, setResultAiOpen] = useState(false);
    const [resultAiThinking, setResultAiThinking] = useState(false);
    const [resultAiTypedText, setResultAiTypedText] = useState('');
    const [smartInsightsOpen, setSmartInsightsOpen] = useState(false);
    const [smartInsightsVisibleCount, setSmartInsightsVisibleCount] = useState(0);
    const [smartInsightsAnimating, setSmartInsightsAnimating] = useState(false);
    const reviewScrollRef = useRef(null);
    const aiTypingTimerRef = useRef(null);
    const resultAiTimerRef = useRef(null);
    const smartInsightsTimerRef = useRef(null);
    const visitedAnswerIdsRef = useRef(new Set());
    const requiresAllAnswers = Boolean(attempt?.mock_test?.meta?.force_all_answered || attempt?.mock_test?.meta?.diagnostic);

    useEffect(() => {
        const answers = attempt.answers || [];
        const firstPending = answers.find((item) => item.selected_option_id === null && !item.is_marked_for_review);

        setCurrentAnswerId((current) => current && answers.some((item) => item.id === current) ? current : (firstPending?.id || answers[0]?.id || null));
        setDraftSelections(Object.fromEntries(answers.map((item) => [item.id, item.selected_option_id ?? null])));
        setDraftSwitchCounts(Object.fromEntries(answers.map((item) => [item.id, Number(item.option_switch_count || 0)])));
        setDraftAnswerChanged(Object.fromEntries(answers.map((item) => [item.id, Boolean(item.final_answer_changed)])));
        setDraftRevisited(Object.fromEntries(answers.map((item) => [item.id, Boolean(item.was_revisited)])));
        setRemainingSeconds(Math.max(0, attempt.time_remaining_seconds || 0));
        localViolationCountRef.current = Number(attempt.violation_count || 0);
        setSummaryOpen(false);
        setSummaryReason('');
        setWarningText('');
        setSubmittedTab(submittedView || 'result');
        setReviewFilter('all');
        setReviewAnswerId((current) => current && answers.some((item) => item.id === current) ? current : (answers[0]?.id || null));
        setQuestionReportOpen(false);
        setQuestionReportIssueType('wrong_question');
        setQuestionReportMoreInfo('');
        setQuestionReportError('');
        setQuestionReportSubmitting(false);
        setAiThinking(false);
        setAiTypedText('');
        setResultAiOpen(false);
        setResultAiThinking(false);
        setResultAiTypedText('');
        if (smartInsightsTimerRef.current) {
            window.clearInterval(smartInsightsTimerRef.current);
            smartInsightsTimerRef.current = null;
        }
        setSmartInsightsOpen(false);
        setSmartInsightsVisibleCount(0);
        setSmartInsightsAnimating(false);
        visitedAnswerIdsRef.current = new Set();
    }, [attempt?.id, submittedView]);

    useEffect(() => {
        setRemainingSeconds(Math.max(0, attempt.time_remaining_seconds || 0));
        localViolationCountRef.current = Number(attempt.violation_count || 0);
    }, [attempt?.id, attempt?.time_remaining_seconds, attempt?.violation_count]);

    useEffect(() => () => {
        if (aiTypingTimerRef.current) {
            window.clearInterval(aiTypingTimerRef.current);
        }
        if (resultAiTimerRef.current) {
            window.clearInterval(resultAiTimerRef.current);
        }
    }, []);

    useEffect(() => {
        questionEnteredAtRef.current = Date.now();
        setQuestionTick(0);
        const timer = window.setInterval(() => setQuestionTick((current) => current + 1), 1000);
        return () => window.clearInterval(timer);
    }, [currentAnswerId]);

    useEffect(() => {
        if (!currentAnswerId) {
            return;
        }

        if (visitedAnswerIdsRef.current.has(currentAnswerId)) {
            setDraftRevisited((previous) => ({ ...previous, [currentAnswerId]: true }));
            return;
        }

        visitedAnswerIdsRef.current.add(currentAnswerId);
    }, [currentAnswerId]);

    useEffect(() => {
        if (attempt.status === 'submitted' || summaryOpen) return undefined;
        const timer = window.setInterval(() => {
            setRemainingSeconds((current) => {
                if (current <= 1) {
                    window.clearInterval(timer);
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
        return () => window.clearInterval(timer);
    }, [attempt.status, requiresAllAnswers, summaryOpen]);

    useEffect(() => {
        const container = stripContainerRef.current;
        const currentNode = stripRefs.current.get(currentAnswerId);

        if (!container || !currentNode) {
            return;
        }

        const totalQuestions = attempt.answers?.length || 0;
        const currentIndex = attempt.answers?.findIndex((item) => item.id === currentAnswerId) ?? -1;
        const maxScrollLeft = Math.max(0, container.scrollWidth - container.clientWidth);

        if (currentIndex <= 2) {
            container.scrollTo({ left: 0, behavior: 'smooth' });
            return;
        }

        if (currentIndex >= totalQuestions - 4) {
            container.scrollTo({ left: maxScrollLeft, behavior: 'smooth' });
            return;
        }

        const targetLeft = currentNode.offsetLeft - ((container.clientWidth - currentNode.offsetWidth) / 2);
        const clampedLeft = Math.min(Math.max(0, targetLeft), maxScrollLeft);
        container.scrollTo({ left: clampedLeft, behavior: 'smooth' });
    }, [currentAnswerId]);

    useEffect(() => {
        const container = reviewStripContainerRef.current;
        const currentNode = reviewStripRefs.current.get(reviewAnswerId);

        if (!container || !currentNode) {
            return;
        }

        const filteredAnswers = (attempt.answers || []).filter((answer) => {
            const state = getCompletedReviewState(answer);
            if (reviewFilter === 'correct') return state === 'correct';
            if (reviewFilter === 'wrong') return state === 'wrong';
            if (reviewFilter === 'unattempted') return state === 'fifth_option' || state === 'skipped';
            return true;
        });
        const reviewAnswers = filteredAnswers.length ? filteredAnswers : (attempt.answers || []);
        const totalQuestions = reviewAnswers.length || 0;
        const currentIndex = reviewAnswers.findIndex((item) => item.id === reviewAnswerId);
        const maxScrollLeft = Math.max(0, container.scrollWidth - container.clientWidth);

        if (currentIndex <= 2) {
            container.scrollTo({ left: 0, behavior: 'smooth' });
            return;
        }

        if (currentIndex >= totalQuestions - 4) {
            container.scrollTo({ left: maxScrollLeft, behavior: 'smooth' });
            return;
        }

        const targetLeft = currentNode.offsetLeft - ((container.clientWidth - currentNode.offsetWidth) / 2);
        const clampedLeft = Math.min(Math.max(0, targetLeft), maxScrollLeft);
        container.scrollTo({ left: clampedLeft, behavior: 'smooth' });
    }, [reviewAnswerId, attempt.answers, reviewFilter]);

    useEffect(() => {
        if (attempt.status === 'submitted') return undefined;
        const handleVisibility = async () => {
            if (document.visibilityState === 'hidden') {
                if (localViolationCountRef.current >= 1) {
                    setSummaryReason('Repeated tab switching detected. Your test has been submitted automatically.');
                    await onSubmit({ force: true });
                    return;
                }
                hiddenAtRef.current = Date.now();
                return;
            }
            if (!hiddenAtRef.current) return;
            const secondsAway = Math.floor((Date.now() - hiddenAtRef.current) / 1000);
            hiddenAtRef.current = null;
            if (secondsAway >= 60) {
                setSummaryReason('You were away for more than one minute. Your test has been submitted automatically.');
                await onSubmit({ force: true });
                return;
            }
            localViolationCountRef.current += 1;
            setWarningText('Switching tabs is not allowed. Your test will be submitted automatically next time.');
            await onRegisterViolation();
        };
        document.addEventListener('visibilitychange', handleVisibility);
        return () => document.removeEventListener('visibilitychange', handleVisibility);
    }, [attempt.status, onRegisterViolation, onSubmit]);

    useEffect(() => {
        if (!warningText) return undefined;
        const timeout = window.setTimeout(() => setWarningText(''), 2800);
        return () => window.clearTimeout(timeout);
    }, [warningText]);

    const current = attempt.answers?.find((item) => item.id === currentAnswerId) || attempt.answers?.[0];
    const index = attempt.answers?.findIndex((item) => item.id === current?.id) ?? 0;
    const summary = buildAttemptSummary(attempt, draftSelections);
    const questionSeconds = current ? (Number(current.time_spent_seconds || 0) + Math.floor((Date.now() - questionEnteredAtRef.current) / 1000)) : 0;
    const totalQuestions = attempt.answers?.length || 0;
    const isLastQuestion = index === totalQuestions - 1;
    const timerTone = remainingSeconds <= 60 ? 'text-red-400 animate-pulse' : 'text-emerald-400';
    const isLightTheme = theme === 'light';
    const aiExplainButtonTone = getAiExplainButtonTone(isLightTheme);
    const runnerEyebrowColor = isLightTheme ? 'var(--accent)' : 'rgba(254, 215, 170, 0.82)';
    const runnerSelectedTone = isLightTheme
        ? { borderColor: 'rgba(14, 116, 144, 0.28)', background: 'rgba(56, 189, 248, 0.16)', color: '#075985', boxShadow: '0 0 0 5px rgba(56, 189, 248, 0.10)' }
        : { borderColor: 'rgba(125, 211, 252, 0.7)', background: 'rgba(56, 189, 248, 0.15)', color: '#e0f2fe', boxShadow: '0 0 0 5px rgba(56, 189, 248, 0.08)' };
    const runnerDefaultTone = { borderColor: 'var(--border-strong)', background: 'var(--surface-soft)', color: 'var(--text-strong)' };
    const runnerWarningTone = isLightTheme
        ? { borderColor: 'rgba(239, 68, 68, 0.2)', background: 'rgba(239, 68, 68, 0.08)', color: '#b91c1c' }
        : { borderColor: 'rgba(239, 68, 68, 0.3)', background: 'rgba(239, 68, 68, 0.1)', color: '#fecaca' };
    const runnerSaveNextTone = isLightTheme
        ? { background: 'var(--info)', color: '#ffffff' }
        : { background: '#38bdf8', color: '#082f49' };
    const getRunnerStripTone = (state) => {
        if (state === 'attempted') {
            return isLightTheme
                ? { borderColor: 'rgba(56, 189, 248, 0.38)', background: 'rgba(56, 189, 248, 0.18)', color: '#075985' }
                : { borderColor: 'rgba(125, 211, 252, 0.6)', background: '#38bdf8', color: '#082f49' };
        }

        if (state === 'review') {
            return isLightTheme
                ? { borderColor: 'rgba(245, 158, 11, 0.38)', background: 'rgba(251, 191, 36, 0.2)', color: '#92400e' }
                : { borderColor: 'rgba(253, 186, 116, 0.6)', background: '#f59e0b', color: '#451a03' };
        }

        return isLightTheme
            ? { borderColor: 'var(--border-strong)', background: 'var(--surface-soft)', color: 'var(--text-soft)' }
            : { borderColor: 'rgba(100, 116, 139, 0.4)', background: 'rgba(51, 65, 85, 0.74)', color: '#e2e8f0' };
    };
    const getReviewStripTone = (state) => {
        if (state === 'correct') {
            return isLightTheme
                ? { borderColor: 'rgba(22, 163, 74, 0.34)', background: 'rgba(22, 163, 74, 0.16)', color: '#166534' }
                : { borderColor: 'rgba(110, 231, 183, 0.52)', background: '#34d399', color: '#052e16' };
        }

        if (state === 'wrong') {
            return isLightTheme
                ? { borderColor: 'rgba(220, 38, 38, 0.3)', background: 'rgba(248, 113, 113, 0.14)', color: '#b91c1c' }
                : { borderColor: 'rgba(251, 113, 133, 0.52)', background: '#fb7185', color: '#4c0519' };
        }

        if (state === 'attempted') {
            return isLightTheme
                ? { borderColor: 'rgba(56, 189, 248, 0.38)', background: 'rgba(56, 189, 248, 0.18)', color: '#075985' }
                : { borderColor: 'rgba(125, 211, 252, 0.6)', background: '#38bdf8', color: '#082f49' };
        }

        if (state === 'skipped') {
            return isLightTheme
                ? { borderColor: 'rgba(245, 158, 11, 0.38)', background: 'rgba(251, 191, 36, 0.2)', color: '#92400e' }
                : { borderColor: 'rgba(253, 186, 116, 0.6)', background: '#f59e0b', color: '#451a03' };
        }

        return isLightTheme
            ? { borderColor: 'var(--border-strong)', background: 'var(--surface-soft)', color: 'var(--text-soft)' }
            : { borderColor: 'rgba(100, 116, 139, 0.4)', background: 'rgba(51, 65, 85, 0.74)', color: '#e2e8f0' };
    };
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
    const submitButtonLabel = submitLocked ? `Submit in ${formatExamClock(submitUnlockRemaining)}` : 'Submit Test';

    const getProjectedUnattemptedCount = (currentSelectionOverride = undefined) => {
        return (attempt.answers || []).filter((answer) => {
            const selected = answer.id === current?.id && typeof currentSelectionOverride !== 'undefined'
                ? currentSelectionOverride
                : (draftSelections[answer.id] ?? answer.selected_option_id ?? null);

            return !selected || isSkipSelection(answer, selected);
        }).length;
    };

    const persistCurrent = async ({ nextAnswerId = null, markForReview = false, openSummary = false, clearSelection = false } = {}) => {
        if (!current) return;
        const existingSelection = draftSelections[current.id] ?? current.selected_option_id ?? null;
        const selectedOptionId = clearSelection ? null : (draftSelections[current.id] ?? null);
        const clearTriggeredChange = clearSelection && existingSelection !== null;
        const optionSwitchCount = Number(draftSwitchCounts[current.id] ?? current.option_switch_count ?? 0) + (clearTriggeredChange ? 1 : 0);
        const finalAnswerChanged = Boolean(draftAnswerChanged[current.id] ?? current.final_answer_changed) || clearTriggeredChange;
        const wasRevisited = Boolean(draftRevisited[current.id] ?? current.was_revisited);
        onAnswer({
            answer_id: current.id,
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
        if (openSummary) {
            const projectedUnattempted = getProjectedUnattemptedCount(selectedOptionId);
            if (requiresAllAnswers && projectedUnattempted > 0) {
                const nextUnanswered = (attempt.answers || []).find((answer) => {
                    const selected = answer.id === current.id
                        ? selectedOptionId
                        : (draftSelections[answer.id] ?? answer.selected_option_id ?? null);

                    return !selected || isSkipSelection(answer, selected);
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

    const filteredReviewAnswers = (attempt.answers || []).filter((answer) => {
        const state = getCompletedReviewState(answer);
        if (reviewFilter === 'correct') return state === 'correct';
        if (reviewFilter === 'wrong') return state === 'wrong';
        if (reviewFilter === 'unattempted') return state === 'fifth_option' || state === 'skipped';
        return true;
    });
    const reviewPool = filteredReviewAnswers.length ? filteredReviewAnswers : (attempt.answers || []);
    const reviewCurrent = reviewPool.find((item) => item.id === reviewAnswerId) || reviewPool[0] || null;
    const reviewIndex = reviewPool.findIndex((item) => item.id === reviewCurrent?.id) ?? 0;
    const reviewQuestion = reviewCurrent?.question ?? {};
    const reviewQuestionLanguage = String(reviewQuestion.language || '').trim().toLowerCase();
    const reviewQuestionHasEnglish = Boolean(String(reviewQuestion.question_text_en || reviewQuestion.explanation_en || '').trim());
    const reviewQuestionHasHindi = Boolean(String(reviewQuestion.question_text_hi || reviewQuestion.explanation_hi || '').trim());
    const reviewQuestionIsBilingual = reviewQuestionLanguage === 'bilingual' || (!reviewQuestionLanguage && reviewQuestionHasEnglish && reviewQuestionHasHindi);

    useEffect(() => {
        if (!reviewPool.length) return;
        if (!reviewPool.some((item) => item.id === reviewAnswerId)) {
            setReviewAnswerId(reviewPool[0].id);
        }
    }, [reviewAnswerId, reviewPool]);
    const resolveReviewAiExplanation = (language = 'auto') => {
        if (!reviewCurrent?.question) {
            return 'Stored explanation is not available for this question yet.';
        }

        const englishText = String(reviewQuestion.explanation_en || reviewQuestion.explanation || reviewQuestion.explanation_hi || '').trim();
        const hindiText = String(reviewQuestion.explanation_hi || reviewQuestion.explanation || reviewQuestion.explanation_en || '').trim();

        if (language === 'en') {
            return englishText || 'Stored English explanation is not available for this question yet.';
        }

        if (language === 'hi') {
            return hindiText || 'Stored Hindi explanation is not available for this question yet.';
        }

        return String(reviewQuestion.explanation || '').trim() || englishText || hindiText || 'Stored explanation is not available for this question yet.';
    };

    const triggerAiExplain = (language = 'auto') => {
        const explanation = resolveReviewAiExplanation(language);

        if (aiTypingTimerRef.current) {
            window.clearInterval(aiTypingTimerRef.current);
        }

        setAiThinking(true);
        setAiTypedText('');

        window.setTimeout(() => {
            setAiThinking(false);
            const words = explanation.split(/\s+/).filter(Boolean);
            let cursor = 0;
            aiTypingTimerRef.current = window.setInterval(() => {
                cursor += 1;
                setAiTypedText(words.slice(0, cursor).join(' '));
                reviewScrollRef.current?.scrollTo({ top: reviewScrollRef.current.scrollHeight, behavior: 'smooth' });

                if (cursor >= words.length) {
                    window.clearInterval(aiTypingTimerRef.current);
                    aiTypingTimerRef.current = null;
                }
            }, 55);
        }, 1500);
    };

    const triggerResultAiExplain = () => {
        const resultSummary = buildMockResultSummaryV2(attempt);
        const lines = resultSummary.askAiLines || [];
        if (!lines.length) {
            return;
        }

        if (resultAiTimerRef.current) {
            window.clearInterval(resultAiTimerRef.current);
        }

        setResultAiOpen(true);
        setResultAiThinking(true);
        setResultAiTypedText('');

        window.setTimeout(() => {
            setResultAiThinking(false);
            const fullText = lines.join('\n\n');
            let cursor = 0;
            resultAiTimerRef.current = window.setInterval(() => {
                cursor += 2;
                setResultAiTypedText(fullText.slice(0, cursor));

                if (cursor >= fullText.length) {
                    window.clearInterval(resultAiTimerRef.current);
                    resultAiTimerRef.current = null;
                }
            }, 45);
        }, 1500);
    };

    const openQuestionReportModal = () => {
        setQuestionReportIssueType('wrong_question');
        setQuestionReportMoreInfo('');
        setQuestionReportError('');
        setQuestionReportOpen(true);
    };

    const submitQuestionReport = async () => {
        if (!reviewCurrent || typeof onReportQuestion !== 'function') {
            return;
        }

        setQuestionReportSubmitting(true);
        setQuestionReportError('');

        try {
            await onReportQuestion({
                answer_id: reviewCurrent.id,
                issue_type: questionReportIssueType,
                more_info: questionReportMoreInfo.trim(),
            });
            setQuestionReportOpen(false);
            setQuestionReportIssueType('wrong_question');
            setQuestionReportMoreInfo('');
        } catch (error) {
            setQuestionReportError(getApiErrorMessage(error, 'Unable to submit the question report right now.'));
        } finally {
            setQuestionReportSubmitting(false);
        }
    };

    const submittedResultSummary = attempt.status === 'submitted' ? buildMockResultSummaryV2(attempt) : null;
    const smartInsightSections = useMemo(
        () => formatSmartInsightSections(submittedResultSummary?.smartInsights || []),
        [submittedResultSummary]
    );
    const totalSmartInsightEntries = useMemo(
        () => smartInsightSections.reduce((total, section) => total + section.entries.length, 0),
        [smartInsightSections]
    );

    useEffect(() => {
        if (smartInsightsTimerRef.current) {
            window.clearInterval(smartInsightsTimerRef.current);
            smartInsightsTimerRef.current = null;
        }

        if (!smartInsightsOpen) {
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

        smartInsightsTimerRef.current = window.setInterval(() => {
            setSmartInsightsVisibleCount((current) => {
                const next = current + 1;
                if (next >= totalSmartInsightEntries) {
                    if (smartInsightsTimerRef.current) {
                        window.clearInterval(smartInsightsTimerRef.current);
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
                window.clearInterval(smartInsightsTimerRef.current);
                smartInsightsTimerRef.current = null;
            }
        };
    }, [smartInsightsOpen, totalSmartInsightEntries, attempt?.id]);

    useEffect(() => () => {
        if (smartInsightsTimerRef.current) {
            window.clearInterval(smartInsightsTimerRef.current);
            smartInsightsTimerRef.current = null;
        }
    }, []);
    const submittedPerformanceMeta = getMockResultPerformanceMetaV2(submittedResultSummary?.scorePercent || 0, isLightTheme);
    const submittedAttemptSwitcher = Array.isArray(attempt?.attempt_switcher) ? attempt.attempt_switcher : [];
    const resultMockType = `${submittedResultSummary?.mockType || attempt?.mock_test?.mock_type || ''}`.trim().toLowerCase();
    const showSmartInsightsLayout = ['full', 'expert', 'pyq'].includes(resultMockType);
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
        if (totalSmartInsightEntries <= 0) {
            return;
        }

        setSmartInsightsOpen((current) => !current);
    };
    const renderSmartInsightEntry = (entry) => {
        if (entry.type === 'pace') {
            return (
                <div key={entry.key} className="ve-mock-result-insight__entry ve-mock-result-insight__entry--pace">
                    <div className="ve-mock-result-insight__entry-top">
                        <div>
                            <strong>{entry.label}</strong>
                            <small>{entry.primaryLabel} vs ideal pace</small>
                        </div>
                        <span className={clsx('ve-mock-result-insight__status', `ve-mock-result-insight__status--${entry.statusTone}`)}>
                            {entry.status}
                        </span>
                    </div>
                    <div className="ve-mock-result-insight__metric-grid">
                        <div className="ve-mock-result-insight__metric">
                            <span>{entry.primaryLabel}</span>
                            <strong>{entry.primaryValue}</strong>
                            <small>{entry.primaryMeta}</small>
                        </div>
                        <div className="ve-mock-result-insight__metric">
                            <span>{entry.secondaryLabel}</span>
                            <strong>{entry.secondaryValue}</strong>
                            <small>{entry.secondaryMeta}</small>
                        </div>
                    </div>
                </div>
            );
        }

        if (entry.type === 'pace_summary') {
            return (
                <div key={entry.key} className="ve-mock-result-pace-summary">
                    <div className="ve-mock-result-pace-summary__track">
                        <div className="ve-mock-result-pace-summary__track-base" />
                        <div
                            className="ve-mock-result-pace-summary__track-fill"
                            style={{ width: `${entry.progressPercent || 0}%` }}
                        />
                        {(entry.checkpoints || []).map((checkpoint) => (
                            <div
                                key={checkpoint.key}
                                className="ve-mock-result-pace-summary__checkpoint"
                                style={{ left: `${checkpoint.positionPercent || 0}%` }}
                            >
                                <div
                                    className={clsx(
                                        've-mock-result-pace-summary__checkpoint-label',
                                        `is-${checkpoint.anchor || 'center'}`
                                    )}
                                >
                                    <strong>{checkpoint.label}</strong>
                                    <span>{checkpoint.completedLabel}</span>
                                </div>
                                <div className="ve-mock-result-pace-summary__checkpoint-stem" />
                                <div className="ve-mock-result-pace-summary__checkpoint-dot" />
                            </div>
                        ))}
                    </div>
                    <div className="ve-mock-result-pace-summary__axis">
                        {(entry.axisLabels || []).map((axisLabel) => (
                            <span
                                key={axisLabel.key}
                                className={clsx(
                                    've-mock-result-pace-summary__axis-label',
                                    `is-${axisLabel.anchor || 'center'}`
                                )}
                                style={{ left: `${axisLabel.positionPercent || 0}%` }}
                            >
                                {axisLabel.label}
                            </span>
                        ))}
                    </div>
                </div>
            );
        }

        if (entry.type === 'subject') {
            return (
                <div key={entry.key} className="ve-mock-result-insight__entry ve-mock-result-insight__entry--subject">
                    <div>
                        <strong>{entry.subjectName}</strong>
                        <small>{entry.supportText}</small>
                    </div>
                    <span className="ve-mock-result-insight__pill">{entry.displayText}</span>
                </div>
            );
        }

        if (entry.type === 'subject_standing_summary') {
            return (
                <div key={entry.key} className="ve-subject-standing">
                    <div className="ve-subject-standing__grid">
                        {entry.rows.map((row) => (
                            <article key={row.key} className="ve-subject-card">
                                <div className="ve-subject-card__row ve-subject-card__row--standing">
                                    <div className="ve-subject-card__subject">
                                        <div className={clsx('ve-subject-card__badge', `is-${row.badge.tone}`)}>{row.badge.label}</div>
                                        <div className="ve-subject-card__subject-copy">
                                            <strong>{row.subjectName}</strong>
                                            <small className={clsx(`is-${row.marksTone || 'danger'}`)}>{row.correctMarks} / {row.totalMarks}</small>
                                        </div>
                                    </div>
                                    <div className="ve-subject-card__detail">
                                        <span>Time Taken</span>
                                        <strong>{row.timeLabel}</strong>
                                    </div>
                                    <div className="ve-subject-card__detail ve-subject-card__detail--standing">
                                        <span>Standing</span>
                                        <strong>{row.standingLabel}</strong>
                                        <small>{row.standingSubLabel}</small>
                                    </div>
                                </div>
                            </article>
                        ))}
                    </div>
                </div>
            );
        }

        if (entry.type === 'marked') {
            return (
                <div key={entry.key} className="ve-mock-result-insight__entry">
                    <div className="ve-mock-result-insight__entry-top">
                        <div>
                            <strong>Marked conversion</strong>
                            <small>Review-marked questions ka outcome</small>
                        </div>
                        <span className="ve-mock-result-insight__pill">{entry.markedCount} marked</span>
                    </div>
                    <div className="ve-mock-result-insight__metric-grid ve-mock-result-insight__metric-grid--triple">
                        <div className="ve-mock-result-insight__metric">
                            <span>Marked</span>
                            <strong>{entry.markedCount}</strong>
                        </div>
                        <div className="ve-mock-result-insight__metric">
                            <span>Correct</span>
                            <strong>{entry.correctCount}</strong>
                        </div>
                        <div className="ve-mock-result-insight__metric">
                            <span>Wrong</span>
                            <strong>{entry.wrongCount}</strong>
                        </div>
                    </div>
                    <p className="ve-mock-result-insight__footnote">{entry.followUp}</p>
                </div>
            );
        }

        if (entry.type === 'hard') {
            return (
                <div key={entry.key} className="ve-mock-result-insight__entry">
                    <div className="ve-mock-result-insight__entry-top">
                        <div>
                            <strong>Hard questions with extra time</strong>
                            <small>Expected time se zyada delay wale hard questions</small>
                        </div>
                        <span className="ve-mock-result-insight__pill">{entry.questionLabels.length} questions</span>
                    </div>
                    <div className="ve-mock-result-insight__chips">
                        {entry.questionLabels.map((label) => (
                            <span key={`${entry.key}-${label}`} className="ve-mock-result-insight__chip">{label}</span>
                        ))}
                    </div>
                    <p className="ve-mock-result-insight__footnote">
                        {entry.correctCount > 0 && entry.wrongCount === 0
                            ? 'Extra time worthwhile raha, kyunki ye sab hard questions sahi convert hue.'
                            : entry.correctCount > 0
                                ? `Extra time partial worth tha: ${entry.correctCount} sahi aur ${entry.wrongCount} galat hue.`
                                : 'Extra time worthwhile nahi raha, kyunki hard questions sahi convert nahi hue.'}
                    </p>
                </div>
            );
        }

        if (entry.type === 'easy') {
            return (
                <div key={entry.key} className="ve-mock-result-insight__entry">
                    <div className="ve-mock-result-insight__entry-top">
                        <div>
                            <strong>Easy scoring questions lost</strong>
                            <small>In questions ko miss karna direct score loss tha</small>
                        </div>
                        <span className="ve-mock-result-insight__pill">{entry.questionLabels.length} mistakes</span>
                    </div>
                    <div className="ve-mock-result-insight__chips">
                        {entry.questionLabels.map((label) => (
                            <span key={`${entry.key}-${label}`} className="ve-mock-result-insight__chip ve-mock-result-insight__chip--danger">{label}</span>
                        ))}
                    </div>
                    {entry.topics.length ? (
                        <>
                            <small className="ve-mock-result-insight__subtle">Topic signal</small>
                            <div className="ve-mock-result-insight__chips">
                                {entry.topics.map((topic) => (
                                    <span key={`${entry.key}-${topic}`} className="ve-mock-result-insight__chip ve-mock-result-insight__chip--soft">{topic}</span>
                                ))}
                            </div>
                        </>
                    ) : null}
                </div>
            );
        }

        return (
            <div key={entry.key} className="ve-mock-result-insight__entry">
                <p className="ve-mock-result-insight__footnote">{entry.text}</p>
            </div>
        );
    };
    if (attempt.status === 'submitted' && submittedTab === 'explanation' && reviewCurrent) {
        return (
            <FullscreenPlayer title="Mock Explanation" subtitle={attempt.mock_test?.title || 'Mock review'} onClose={() => setSubmittedTab('result')}>
                <div className="space-y-4">
                    <div ref={reviewScrollRef} className="max-h-[calc(100vh-14rem)] space-y-4 overflow-y-auto pr-1">
                        <div className="rounded-[28px] border px-4 py-4" style={{ background: 'var(--panel-strong)', borderColor: 'var(--border-strong)' }}>
                            <div className="flex items-start justify-between gap-3">
                                <div className="flex-1">
                                    <p className="text-xs uppercase tracking-[0.22em]" style={{ color: 'var(--text-muted)' }}>Explanation Review</p>
                                    <h2 className="mt-1 text-lg font-semibold" style={{ color: 'var(--text-strong)' }}>Question {reviewIndex + 1} of {reviewPool.length}</h2>
                                    <p className="mt-1 text-xs font-medium" style={{ color: 'var(--text-soft)' }}>
                                        {[attempt?.attempt_label || null, `Time Spent ${formatExamClock(reviewCurrent?.time_spent_seconds || 0)}`].filter(Boolean).join(' • ')}
                                    </p>
                                </div>
                                <div className="flex items-center gap-2">
                                    <button
                                        type="button"
                                        onClick={openQuestionReportModal}
                                        className="inline-flex h-10 w-10 items-center justify-center rounded-full border transition duration-100 hover:brightness-105 active:scale-[0.97]"
                                        style={{ background: 'rgba(251, 113, 133, 0.12)', borderColor: 'rgba(251, 113, 133, 0.28)', color: '#fb7185' }}
                                        aria-label="Report this question"
                                        title="Report this question"
                                    >
                                        <AlertTriangle className="h-4 w-4" />
                                    </button>
                                    <button type="button" onClick={() => setSubmittedTab('result')} className="secondary-cta justify-center">Analyse Result</button>
                                </div>
                            </div>
                            <div className="mt-3 flex flex-wrap gap-2">
                                {[
                                    ['all', 'All'],
                                    ['correct', 'Correct'],
                                    ['wrong', 'Wrong'],
                                    ['unattempted', 'Unattempt'],
                                ].map(([value, label]) => {
                                    const active = reviewFilter === value;
                                    return (
                                        <button
                                            key={value}
                                            type="button"
                                            onClick={() => { setReviewFilter(value); setAiTypedText(''); setAiThinking(false); }}
                                            className="rounded-full border px-3 py-1.5 text-xs font-semibold transition duration-100 active:scale-[0.97]"
                                            style={{
                                                background: active ? 'var(--surface)' : 'transparent',
                                                borderColor: active ? 'var(--border-strong)' : 'var(--border)',
                                                color: active ? 'var(--text-strong)' : 'var(--text-soft)',
                                            }}
                                        >
                                            {label}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                        <div className="rounded-[28px] border p-4" style={{ background: 'var(--surface-soft)', borderColor: 'var(--border)' }}>
                            <h3 className="text-lg font-semibold leading-8" style={{ color: 'var(--text-strong)' }}>{reviewCurrent.question.question_text}</h3>
                            <QuestionDiagram diagram={reviewCurrent.question.diagram} />
                            <div className="mt-5 space-y-3">
                                {reviewCurrent.question.options.map((option) => {
                                    const tone = getReviewOptionTone(option, reviewCurrent, isLightTheme);
                                    return (
                                        <div key={option.id} className="flex items-center gap-2.5 rounded-[20px] border-0 px-4 py-2" style={{ background: tone.background }}>
                                            <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full border-0 text-[11px] font-semibold" style={{ background: tone.badgeBackground, color: tone.color }}>{option.option_key}</span>
                                            <span className="flex-1 text-sm leading-5" style={{ color: tone.color }}>{option.option_text}</span>
                                        </div>
                                    );
                                })}
                            </div>
                            <div className="mt-4 flex justify-start">
                                {reviewQuestionIsBilingual ? (
                                    <div className="grid w-full max-w-sm grid-cols-2 gap-3">
                                        <button
                                            type="button"
                                            onClick={() => triggerAiExplain('hi')}
                                            className="rounded-full border px-3 py-2 text-xs font-semibold transition duration-100 hover:brightness-105 active:scale-[0.97]"
                                            style={{ background: aiExplainButtonTone.background, borderColor: aiExplainButtonTone.borderColor, color: aiExplainButtonTone.color }}
                                        >
                                            Explain with AI HI
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => triggerAiExplain('en')}
                                            className="rounded-full border px-3 py-2 text-xs font-semibold transition duration-100 hover:brightness-105 active:scale-[0.97]"
                                            style={{ background: aiExplainButtonTone.background, borderColor: aiExplainButtonTone.borderColor, color: aiExplainButtonTone.color }}
                                        >
                                            Explain with AI EN
                                        </button>
                                    </div>
                                ) : (
                                    <button
                                        type="button"
                                        onClick={() => triggerAiExplain()}
                                        className="rounded-full border px-3 py-2 text-xs font-semibold transition duration-100 hover:brightness-105 active:scale-[0.97]"
                                        style={{ background: aiExplainButtonTone.background, borderColor: aiExplainButtonTone.borderColor, color: aiExplainButtonTone.color }}
                                    >
                                        Explain with AI
                                    </button>
                                )}
                            </div>
                            {aiThinking ? (
                                <div className="mt-4 inline-flex items-center gap-2 rounded-2xl border px-3 py-2 text-sm" style={{ background: 'var(--surface)', borderColor: 'var(--border)', color: 'var(--text-soft)' }}>
                                    <Sparkles className="h-4 w-4 animate-pulse" />
                                    AI is Thinking...
                                </div>
                            ) : null}
                            {aiTypedText ? (
                                <div className="mt-4 rounded-2xl border p-4 text-sm leading-7" style={{ background: 'var(--surface)', borderColor: 'var(--border)', color: 'var(--text-main)' }}>
                                    {aiTypedText}
                                </div>
                            ) : null}
                        </div>
                    </div>
                    <div className="sticky bottom-0 space-y-3 rounded-[28px] border p-3 backdrop-blur-xl" style={{ background: 'color-mix(in srgb, var(--panel-strong) 92%, transparent)', borderColor: 'var(--border-strong)', boxShadow: 'var(--shadow)' }}>
                        <div className="grid grid-cols-2 gap-3">
                            <button type="button" disabled={reviewIndex <= 0} onClick={() => { setReviewAnswerId(reviewPool[Math.max(0, reviewIndex - 1)]?.id || reviewCurrent.id); setAiTypedText(''); setAiThinking(false); }} className="secondary-cta justify-center disabled:opacity-40">Previous</button>
                            <button type="button" disabled={reviewIndex >= reviewPool.length - 1} onClick={() => { setReviewAnswerId(reviewPool[Math.min(reviewPool.length - 1, reviewIndex + 1)]?.id || reviewCurrent.id); setAiTypedText(''); setAiThinking(false); }} className="primary-cta justify-center disabled:opacity-40">Next Question</button>
                        </div>
                        <div ref={reviewStripContainerRef} className="no-scrollbar overflow-x-auto">
                            <div className="flex min-w-full items-center gap-2 pb-1">
                                {reviewPool.map((answer) => {
                                    const state = getCompletedReviewState(answer);
                                    const isCurrent = answer.id === reviewCurrent.id;
                                    const answerIndex = (attempt.answers || []).findIndex((item) => item.id === answer.id);
                                    return (
                                        <button
                                            key={answer.id}
                                            type="button"
                                            ref={(node) => {
                                                if (node) reviewStripRefs.current.set(answer.id, node);
                                            }}
                                            onClick={() => { setReviewAnswerId(answer.id); setAiTypedText(''); setAiThinking(false); }}
                                            className={clsx(
                                                'flex h-11 w-11 shrink-0 items-center justify-center rounded-full border text-sm font-semibold transition duration-150',
                                                isCurrent && 'scale-110',
                                            )}
                                            style={getReviewStripTone(state)}
                                        >
                                            {answerIndex + 1}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    </div>
                    {questionReportOpen ? (
                        <div className="fixed inset-0 z-[90] flex items-center justify-center bg-slate-950/65 px-4 py-6">
                            <div className="w-full max-w-md rounded-[28px] border p-5 shadow-2xl" style={{ background: 'var(--panel-strong)', borderColor: 'rgba(251, 113, 133, 0.24)' }}>
                                <div className="flex items-start justify-between gap-3">
                                    <div>
                                        <p className="text-xs font-semibold uppercase tracking-[0.24em]" style={{ color: '#fb7185' }}>Report Question</p>
                                        <h3 className="mt-2 text-xl font-semibold" style={{ color: 'var(--text-strong)' }}>Tell admin what is wrong</h3>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => { setQuestionReportOpen(false); setQuestionReportError(''); }}
                                        className="inline-flex h-10 w-10 items-center justify-center rounded-full border transition duration-100 active:scale-[0.97]"
                                        style={{ background: 'var(--surface)', borderColor: 'var(--border)', color: 'var(--text-soft)' }}
                                        aria-label="Close report question modal"
                                    >
                                        <X className="h-4 w-4" />
                                    </button>
                                </div>

                                <div className="mt-5 space-y-3">
                                    {mockQuestionReportOptions.map(([value, label]) => {
                                        const active = questionReportIssueType === value;

                                        return (
                                            <button
                                                key={value}
                                                type="button"
                                                onClick={() => setQuestionReportIssueType(value)}
                                                className="flex w-full items-center gap-3 rounded-[20px] border px-4 py-3 text-left transition duration-100 active:scale-[0.99]"
                                                style={{
                                                    background: active ? 'rgba(251, 113, 133, 0.08)' : 'var(--surface)',
                                                    borderColor: active ? 'rgba(251, 113, 133, 0.34)' : 'var(--border)',
                                                    color: 'var(--text-strong)',
                                                }}
                                            >
                                                <span
                                                    className="flex h-5 w-5 shrink-0 items-center justify-center rounded-full border"
                                                    style={{
                                                        borderColor: active ? '#fb7185' : 'var(--border-strong)',
                                                        background: active ? '#fb7185' : 'transparent',
                                                    }}
                                                >
                                                    {active ? <span className="h-2.5 w-2.5 rounded-full bg-white" /> : null}
                                                </span>
                                                <span className="text-sm font-semibold">{label}</span>
                                            </button>
                                        );
                                    })}
                                </div>

                                <label className="mt-5 block text-sm" style={{ color: 'var(--text-soft)' }}>
                                    <span>More Info (Optional)</span>
                                    <textarea
                                        value={questionReportMoreInfo}
                                        onChange={(event) => setQuestionReportMoreInfo(event.target.value)}
                                        rows={4}
                                        maxLength={1000}
                                        className="admin-input mt-2 w-full"
                                        placeholder="Add any extra detail for the admin team"
                                    />
                                </label>

                                {questionReportError ? (
                                    <div className="mt-4 rounded-2xl border px-4 py-3 text-sm" style={{ background: 'rgba(239, 68, 68, 0.08)', borderColor: 'rgba(239, 68, 68, 0.24)', color: '#fecaca' }}>
                                        {questionReportError}
                                    </div>
                                ) : null}

                                <div className="mt-5 flex gap-3">
                                    <button type="button" onClick={() => { setQuestionReportOpen(false); setQuestionReportError(''); }} className="secondary-cta flex-1 justify-center">
                                        Cancel
                                    </button>
                                    <button
                                        type="button"
                                        disabled={questionReportSubmitting}
                                        onClick={submitQuestionReport}
                                        className="primary-cta flex-1 justify-center disabled:opacity-60"
                                    >
                                        {questionReportSubmitting ? 'Submitting...' : 'Submit'}
                                    </button>
                                </div>
                            </div>
                        </div>
                    ) : null}
                </div>
            </FullscreenPlayer>
        );
    }

    if (attempt.status === 'submitted__legacy_web_old') {
        return (
            <FullscreenPlayer title="Mock Result" subtitle={attempt.mock_test?.title || 'Mock review'} onClose={onClose}>
                <div className="space-y-4">
                    <div className="rounded-[30px] border p-5" style={{ background: 'linear-gradient(135deg, var(--accent-soft), var(--surface) 72%)', borderColor: 'var(--border-strong)' }}>
                        <p className="text-sm uppercase tracking-[0.25em] text-orange-200/70">Submitted</p>
                        <h2 className="mt-2 text-4xl font-semibold" style={{ color: 'var(--text-strong)' }}>{attempt.score}</h2>
                        <p className="mt-2 text-sm" style={{ color: 'var(--text-soft)' }}>Accuracy {attempt.accuracy}% • Correct {attempt.correct_count} • Wrong {attempt.wrong_count}</p>
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <MetricMini label="Skipped" value={attempt.skipped_count} />
                        <MetricMini label="Time" value={formatExamClock(attempt.time_spent_seconds || 0)} />
                    </div>
                    <div className="rounded-2xl border p-4" style={{ background: 'var(--surface)', borderColor: 'var(--border)' }}>
                        <p className="text-sm font-semibold" style={{ color: 'var(--text-strong)' }}>Weak areas</p>
                        <div className="mt-3 flex flex-wrap gap-2">
                            {Object.keys(attempt.analysis?.weak_areas || {}).length === 0 && <span className="text-sm" style={{ color: 'var(--text-soft)' }}>No major weakness spikes detected.</span>}
                            {Object.entries(attempt.analysis?.weak_areas || {}).map(([topic, count]) => (
                                <span key={topic} className="rounded-full px-3 py-1 text-xs" style={{ background: 'var(--surface-soft)', color: 'var(--text-main)' }}>{topic} • {count}</span>
                            ))}
                        </div>
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <button type="button" onClick={onReattempt} className="secondary-cta justify-center">Reattempt</button>
                        <button
                            type="button"
                            onClick={() => setSubmittedTab('explanation')}
                            className="justify-center rounded-2xl border px-4 py-3 text-sm font-semibold transition duration-100 hover:brightness-105 active:scale-[0.97]"
                            style={{ background: aiExplainButtonTone.background, borderColor: aiExplainButtonTone.borderColor, color: aiExplainButtonTone.color }}
                        >
                            Explanation
                        </button>
                    </div>
                    <button type="button" onClick={onClose} className="primary-cta w-full justify-center">Close Result</button>
                </div>
            </FullscreenPlayer>
        );
    }

    if (attempt.status === 'submitted') {
        return (
            <div className="ve-mock-result-view">
                <StudentDetailHeader
                    tone="mock"
                    title="Mock Test Result"
                    subtitle={attempt.mock_test?.title || 'Analyse performance and review solutions.'}
                    onBack={onClose}
                    rightContent={(
                        <StudentHeaderIconButton label="View solutions" onClick={() => setSubmittedTab('explanation')}>
                            <ClipboardList className="h-5 w-5" />
                        </StudentHeaderIconButton>
                    )}
                />

                {submittedAttemptSwitcher.length ? (
                    <div className="px-4 pt-3">
                        <div className="mx-auto max-w-[1120px] overflow-x-auto">
                            <div className="flex min-w-max gap-2 pb-1">
                                {submittedAttemptSwitcher.map((switchItem) => (
                                    <button
                                        key={`attempt-switch-${switchItem.label}`}
                                        type="button"
                                        disabled={switchItem.disabled || switchItem.active || !switchItem.attempt_id}
                                        onClick={() => onSwitchSubmittedAttempt?.('result', switchItem.attempt_id)}
                                        className="rounded-full border px-4 py-2 text-xs font-semibold uppercase tracking-[0.16em] transition duration-100 active:scale-[0.97] disabled:cursor-not-allowed disabled:opacity-45"
                                        style={{
                                            background: switchItem.active ? 'var(--surface)' : 'var(--panel-strong)',
                                            borderColor: switchItem.active ? 'var(--border-strong)' : 'var(--border)',
                                            color: switchItem.active ? 'var(--text-strong)' : 'var(--text-soft)',
                                        }}
                                    >
                                        {switchItem.label}
                                    </button>
                                ))}
                            </div>
                        </div>
                    </div>
                ) : null}

                <div className="ve-mock-result-shell">
                    <section
                        className="ve-mock-result-hero"
                        style={{
                            background: `linear-gradient(135deg, ${submittedPerformanceMeta.heroGradient[0]} 0%, ${submittedPerformanceMeta.heroGradient[1]} 100%)`,
                            borderColor: submittedPerformanceMeta.heroBorder,
                        }}
                    >
                        <div className="ve-mock-result-hero__top">
                            <div
                                className="ve-mock-result-ring"
                                style={{
                                    '--mock-result-progress': `${submittedResultSummary?.accuracyPercent || 0}%`,
                                    '--mock-result-progress-deg': `${Math.max(0, Math.min(100, Number(submittedResultSummary?.accuracyPercent || 0))) * 3.6}deg`,
                                    '--mock-result-ring-color': getAccuracyRingColor(submittedResultSummary?.accuracyPercent || 0),
                                }}
                            >
                                <div className="ve-mock-result-ring__inner">
                                    <strong>{submittedResultSummary?.accuracyText || '0%'}</strong>
                                    <span>Accuracy</span>
                                </div>
                            </div>

                            <div className="ve-mock-result-hero__copy">
                                <div className="ve-mock-result-hero__headline" style={{ color: submittedPerformanceMeta.textColor }}>
                                    <Target className="h-4 w-4" />
                                    <span>{submittedResultSummary?.headline || '--'}</span>
                                </div>
                                <p className="ve-mock-result-hero__score">{submittedResultSummary?.scoreText || '-- / --'}</p>
                                <span className="ve-mock-result-hero__score-label">Score</span>
                            </div>

                            <div className="ve-mock-result-hero__art" style={{ color: submittedPerformanceMeta.iconColor }}>
                                <Gauge className="h-11 w-11" />
                            </div>
                        </div>

                        <div className="ve-mock-result-hero__meta">
                            <div className="ve-mock-result-hero__meta-card">
                                <Trophy className="h-4 w-4" style={{ color: submittedPerformanceMeta.badgeText }} />
                                <div>
                                    <span>Rank</span>
                                    <strong>{submittedResultSummary?.rankText || 'Not published'}</strong>
                                </div>
                            </div>
                            <div className="ve-mock-result-hero__meta-card">
                                <TrendingUp className="h-4 w-4" style={{ color: submittedPerformanceMeta.badgeText }} />
                                <div>
                                    <span>Percentile</span>
                                    <strong>{submittedResultSummary?.percentileText || 'Not published'}</strong>
                                </div>
                            </div>
                        </div>
                    </section>

                    <section className="ve-mock-result-stats">
                        {[
                            { label: 'Attempted', value: submittedResultSummary?.attempted ?? 0, color: '#2563EB', icon: <ClipboardCheck className="h-4 w-4" /> },
                            { label: 'Correct', value: submittedResultSummary?.correct ?? 0, color: '#16A34A', icon: <CheckCircle2 className="h-4 w-4" /> },
                            { label: 'Incorrect', value: submittedResultSummary?.incorrect ?? 0, color: '#DC2626', icon: <X className="h-4 w-4" /> },
                            { label: 'Unattempted', value: submittedResultSummary?.unattempted ?? 0, color: '#64748B', icon: <CircleAlert className="h-4 w-4" /> },
                        ].map((item, index) => (
                            <div key={item.label} className="ve-mock-result-stats__item" style={{ borderRightWidth: index < 3 ? 1 : 0 }}>
                                <span className="ve-mock-result-stats__icon" style={{ background: `${item.color}14`, color: item.color }}>
                                    {item.icon}
                                </span>
                                <span className="ve-mock-result-stats__label">{item.label}</span>
                                <strong className="ve-mock-result-stats__value" style={{ color: item.color }}>{item.value}</strong>
                                <small>Questions</small>
                            </div>
                        ))}
                    </section>

                    <div className="ve-mock-result-layout">
                        <div className="ve-mock-result-main">
                            <section className="ve-mock-result-card ve-mock-result-card--subjects">
                                <div className="ve-mock-result-card__header">
                                    <h2>{submittedResultSummary?.performanceTitle || 'Subject Performance'}</h2>
                                    <span className="ve-mock-result-card__count">
                                        {(submittedResultSummary?.sections || []).length} {(submittedResultSummary?.mockType || '') === 'topic' ? 'topic' : 'subjects'}
                                    </span>
                                </div>

                                <div className="ve-mock-result-subjects">
                                    {(submittedResultSummary?.sections || []).length ? (submittedResultSummary?.sections || []).map((section, index) => {
                                        const total = clampNumber(section.total || 0);
                                        const correctPct = total > 0 ? Math.max(0, Math.min(100, (section.correct / total) * 100)) : 0;
                                        const wrongPct = total > 0 ? Math.max(0, Math.min(100 - correctPct, (section.wrong / total) * 100)) : 0;
                                        const pendingPct = total > 0 ? Math.max(0, Math.min(100 - correctPct - wrongPct, (section.unattempted / total) * 100)) : 100;
                                        const sectionPercent = total > 0 ? clampPercent((section.correct / total) * 100) : 0;
                                        const initials = String(section.name || '--').split(/\s+/).map((part) => part[0]).join('').slice(0, 3).toUpperCase() || '--';
                                        const percentColor = sectionPercent >= 80 ? '#16A34A' : sectionPercent >= 60 ? '#2563EB' : sectionPercent >= 40 ? '#D97706' : '#DC2626';

                                        return (
                                            <div key={`${section.name}-${index}`} className="ve-mock-result-subject">
                                                <div className="ve-mock-result-subject__row">
                                                    <span className="ve-mock-result-subject__badge">{initials}</span>
                                                    <div className="ve-mock-result-subject__copy">
                                                        <div className="ve-mock-result-subject__line">
                                                            <strong>{section.name || '--'}</strong>
                                                            <span style={{ color: percentColor }}>{sectionPercent}%</span>
                                                        </div>
                                                        <small>{section.correct} sahi · {section.wrong} galat · {section.unattempted} baki</small>
                                                    </div>
                                                </div>
                                                <div className="ve-mock-result-subject__bar">
                                                    <span style={{ width: `${correctPct}%`, background: '#16A34A' }} />
                                                    <span style={{ width: `${wrongPct}%`, background: '#DC2626' }} />
                                                    <span style={{ width: `${pendingPct}%`, background: '#94A3B8' }} />
                                                </div>
                                            </div>
                                        );
                                    }) : (
                                        <div className="ve-mock-result-empty">No subject performance available.</div>
                                    )}
                                </div>
                            </section>

                            <section className="ve-mock-result-buttons">
                                <button type="button" className="ve-mock-result-buttons__primary" onClick={openWeakPractice}>
                                    <span>Practice Weak Areas</span>
                                    <ArrowRight className="h-4 w-4" />
                                </button>
                                <div className="ve-mock-result-buttons__secondary">
                                    <button type="button" className="ve-mock-result-buttons__ghost" onClick={() => setSubmittedTab('explanation')}>Review Solutions</button>
                                    <button type="button" className="ve-mock-result-buttons__ghost" onClick={onReattempt} disabled={attempt?.can_reattempt === false}>
                                        {attempt?.can_reattempt === false ? 'Max Attempts Used' : 'Retry Mock'}
                                    </button>
                                </div>
                                <button type="button" className="ve-mock-result-buttons__plain" onClick={onClose}>Go to Tests</button>
                            </section>
                        </div>

                        <aside className="ve-mock-result-side">
                            {showSmartInsightsLayout ? (
                                <>
                                    <div className="ve-mock-result-side__topic-grid">
                                        <section className="ve-mock-result-card ve-mock-result-card--split">
                                            <div className="ve-mock-result-card__header">
                                                <h2><CircleAlert className="h-4 w-4" /> Weak Topics</h2>
                                            </div>
                                            <div className="ve-mock-result-stack">
                                                {(submittedResultSummary?.weakTopics || []).slice(0, 3).length ? (submittedResultSummary?.weakTopics || []).slice(0, 3).map((topic) => (
                                                    <div key={topic.topic_id} className="ve-mock-result-topic ve-mock-result-topic--weak">
                                                        <div>
                                                            <strong>{topic.topic_name || '--'}</strong>
                                                            <small>{topic.subject_name || 'Community'}</small>
                                                        </div>
                                                        <X className="h-3 w-3" />
                                                    </div>
                                                )) : (
                                                    <div className="ve-mock-result-empty">No weak topics 🎉</div>
                                                )}
                                            </div>
                                            <button type="button" className="ve-mock-result-card__link ve-mock-result-card__link--danger" onClick={openWeakPractice}>
                                                Practice Weak Areas
                                            </button>
                                        </section>

                                        <section className="ve-mock-result-card ve-mock-result-card--split">
                                            <div className="ve-mock-result-card__header">
                                                <h2><Trophy className="h-4 w-4" /> Strong Topics</h2>
                                            </div>
                                            <div className="ve-mock-result-stack">
                                                {(submittedResultSummary?.strongTopics || []).slice(0, 3).length ? (submittedResultSummary?.strongTopics || []).slice(0, 3).map((topic) => (
                                                    <div key={topic.topic_id} className="ve-mock-result-topic" style={{ alignItems: 'center', background: 'color-mix(in srgb, var(--success-soft) 72%, var(--surface-soft))', borderColor: 'color-mix(in srgb, var(--success) 24%, var(--border-strong))', color: 'var(--success)' }}>
                                                        <div>
                                                            <strong>{topic.topic_name || '--'}</strong>
                                                            <small>{topic.subject_name || 'Community'}</small>
                                                        </div>
                                                        <Check className="h-3 w-3" />
                                                    </div>
                                                )) : (
                                                    <div className="ve-mock-result-empty">Strong topics will show after stable evidence.</div>
                                                )}
                                            </div>
                                    </section>
                                </div>

                                {totalSmartInsightEntries > 0 ? (
                                <section className="ve-mock-result-card ve-mock-result-card--split ve-mock-result-card--smart-insights">
                                    <div className="ve-mock-result-card__header ve-mock-result-card__header--smart">
                                        <h2><Sparkles className="h-4 w-4" /> Smart Insights</h2>
                                        <button
                                                type="button"
                                                className="ve-mock-result-smart-trigger"
                                                onClick={toggleSmartInsights}
                                                disabled={!totalSmartInsightEntries}
                                            >
                                                <span>{smartInsightsOpen ? 'Hide Insights' : 'Get Insights'}</span>
                                                <ArrowRight className="h-3.5 w-3.5" />
                                            </button>
                                        </div>
                                    {smartInsightsOpen ? (
                                        <div className="ve-mock-result-smart">
                                            {smartInsightsAnimating ? (
                                                <div className="ve-mock-result-smart__intro">Preparing your attempt analysis...</div>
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
                                                            <div key={section.key} className={clsx('ve-mock-result-insight', section.variant === 'trial_showcase' && 've-mock-result-insight--subject-showcase')}>
                                                                <div className="ve-mock-result-insight__header">
                                                                    <strong>{section.title || 'Smart Insight'}</strong>
                                                                    {section.variant === 'trial_showcase' ? (
                                                                        <small>{section.badgeText || ''}</small>
                                                                    ) : section.variant === 'single_summary' ? null : (
                                                                        <small>{visibleCount}/{section.entries.length} insights ready</small>
                                                                    )}
                                                                </div>
                                                                <div className="ve-mock-result-insight__body">
                                                                    {section.entries.slice(0, visibleCount).map((entry) => renderSmartInsightEntry(entry))}
                                                                </div>
                                                            </div>
                                                        );
                                                    });
                                                })()}
                                            </div>
                                    ) : null}
                                </section>
                                ) : null}
                            </>
                        ) : showWeakStrongOnlyLayout ? (
                                <>
                                    <section className="ve-mock-result-card ve-mock-result-card--split">
                                        <div className="ve-mock-result-card__header">
                                            <h2><CircleAlert className="h-4 w-4" /> Weak Topics</h2>
                                        </div>
                                        <div className="ve-mock-result-stack">
                                            {(submittedResultSummary?.weakTopics || []).slice(0, 3).length ? (submittedResultSummary?.weakTopics || []).slice(0, 3).map((topic) => (
                                                <div key={topic.topic_id} className="ve-mock-result-topic ve-mock-result-topic--weak">
                                                    <div>
                                                        <strong>{topic.topic_name || '--'}</strong>
                                                        <small>{topic.subject_name || 'Community'}</small>
                                                    </div>
                                                    <X className="h-3 w-3" />
                                                </div>
                                            )) : (
                                                <div className="ve-mock-result-empty">No weak topics 🎉</div>
                                            )}
                                        </div>
                                        <button type="button" className="ve-mock-result-card__link ve-mock-result-card__link--danger" onClick={openWeakPractice}>
                                            Practice Weak Areas
                                        </button>
                                    </section>

                                    <section className="ve-mock-result-card ve-mock-result-card--split">
                                        <div className="ve-mock-result-card__header">
                                            <h2><Trophy className="h-4 w-4" /> Strong Topics</h2>
                                        </div>
                                        <div className="ve-mock-result-stack">
                                            {(submittedResultSummary?.strongTopics || []).slice(0, 3).length ? (submittedResultSummary?.strongTopics || []).slice(0, 3).map((topic) => (
                                                <div key={topic.topic_id} className="ve-mock-result-topic" style={{ alignItems: 'center', background: 'color-mix(in srgb, var(--success-soft) 72%, var(--surface-soft))', borderColor: 'color-mix(in srgb, var(--success) 24%, var(--border-strong))', color: 'var(--success)' }}>
                                                    <div>
                                                        <strong>{topic.topic_name || '--'}</strong>
                                                        <small>{topic.subject_name || 'Community'}</small>
                                                    </div>
                                                    <Check className="h-3 w-3" />
                                                </div>
                                            )) : (
                                                <div className="ve-mock-result-empty">Strong topics will show after stable evidence.</div>
                                            )}
                                        </div>
                                    </section>
                                </>
                            ) : null}

                            <section className="ve-mock-result-card ve-mock-result-card--summary">
                                <div className="ve-mock-result-card__header">
                                    <h2>Score Summary</h2>
                                </div>
                                <div className="ve-mock-result-summary-grid">
                                    {[
                                        ['Score', submittedResultSummary?.scoreText || '-- / --'],
                                        ['Accuracy', submittedResultSummary?.accuracyText || '0%'],
                                        ['Rank', submittedResultSummary?.rankText || 'Not published'],
                                        ['Percentile', submittedResultSummary?.percentileText || 'Not published'],
                                    ].map(([label, value]) => (
                                        <div key={label} className="ve-mock-result-summary-grid__item">
                                            <span>{label}</span>
                                            <strong>{value}</strong>
                                        </div>
                                    ))}
                                </div>
                                <p className="ve-mock-result-summary__note">{submittedResultSummary?.clearText || '--'}</p>
                            </section>
                        </aside>
                    </div>
                </div>
            </div>
        );
    }

    if (!current) return null;

    return (
        <div className="fixed inset-0 z-50 overflow-hidden backdrop-blur-xl" style={{ background: 'var(--overlay)' }}>
            <div className="mx-auto flex h-full w-full max-w-[920px] flex-col px-4 pb-4 pt-0 sm:px-5 lg:px-6">
                <div className="rounded-b-[28px] rounded-t-none border border-t-0 px-4 py-3" style={{ background: 'var(--panel-strong)', borderColor: 'var(--border-strong)', boxShadow: 'var(--shadow)' }}>
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                        <div className="flex min-w-0 items-center gap-2">
                            <button type="button" onClick={onPause} className="inline-flex h-10 items-center gap-2 rounded-2xl border px-3 text-sm font-semibold" style={{ background: 'var(--surface-soft)', borderColor: 'var(--border-strong)', color: 'var(--text-strong)' }}>
                                <PauseCircle className="h-4 w-4" />
                                Pause
                            </button>
                            <div className="min-w-0">
                                <p className="text-xs uppercase tracking-[0.25em]" style={{ color: runnerEyebrowColor }}>Live Exam</p>
                                <p className="mt-1 truncate text-sm" style={{ color: 'var(--text-strong)' }}>{attempt.mock_test?.title || 'Mock Attempt'}</p>
                            </div>
                        </div>
                        <div className="text-left sm:text-right">
                            <p className="text-[11px] uppercase tracking-[0.22em]" style={{ color: 'var(--text-muted)' }}>Total Timer</p>
                            <p className={clsx('mt-1 text-xl font-semibold', timerTone)}>{formatExamClock(remainingSeconds)}</p>
                        </div>
                    </div>
                    {warningText && (
                        <div className="mt-3 rounded-2xl border px-3 py-3 text-sm font-medium" style={runnerWarningTone}>{warningText}</div>
                    )}
                    <div className="mt-3 flex items-start justify-between gap-3">
                        <div className="flex items-center gap-3">
                            <div
                                className="flex h-11 w-11 items-center justify-center rounded-full border text-sm font-semibold"
                                style={draftSelections[current.id] ? runnerSelectedTone : runnerDefaultTone}
                            >
                                {index + 1}
                            </div>
                            <div>
                                <p className="text-xs uppercase tracking-[0.22em]" style={{ color: 'var(--text-muted)' }}>Question {index + 1} of {totalQuestions}</p>
                            </div>
                        </div>
                        <div className="flex flex-col items-end text-right">
                            <p className="text-[11px] uppercase tracking-[0.22em]" style={{ color: 'var(--text-muted)' }}>Question Timer</p>
                            <p className="mt-1 text-sm font-normal" style={{ color: 'var(--text-muted)' }}>{formatExamClock(questionSeconds)}</p>
                        </div>
                    </div>
                </div>

                {summaryOpen ? (
                    <div className="mt-3 flex-1 overflow-y-auto rounded-[30px] border p-5" style={{ background: 'var(--panel-strong)', borderColor: 'var(--border-strong)' }}>
                        <p className="text-xs uppercase tracking-[0.25em]" style={{ color: runnerEyebrowColor }}>Submission Summary</p>
                        <h2 className="mt-2 text-2xl font-semibold" style={{ color: 'var(--text-strong)' }}>{attempt.mock_test?.title}</h2>
                        <p className="mt-2 text-sm leading-6" style={{ color: 'var(--text-soft)' }}>{summaryReason}</p>
                        <div className="mt-5 grid grid-cols-2 gap-3">
                            <MetricMini label="Attempted" value={summary.attempted} />
                            <MetricMini label="Marked Review" value={summary.marked} />
                            <MetricMini label="Unattempted" value={summary.unattempted} />
                            <MetricMini label="Time Taken" value={formatExamClock(summary.totalTimeTaken)} />
                        </div>
                        <div className="mt-5 rounded-2xl border p-4" style={{ background: 'var(--surface-soft)', borderColor: 'var(--border)' }}>
                            <p className="text-sm font-semibold" style={{ color: 'var(--text-strong)' }}>Final check</p>
                            <p className="mt-2 text-sm leading-6" style={{ color: 'var(--text-soft)' }}>Once submitted, your answers will be locked and the result analysis screen will open immediately.</p>
                            {requiresAllAnswers && summary.unattempted > 0 ? (
                                <p className="mt-2 text-sm font-semibold text-rose-500">
                                    Answer all remaining questions to submit this diagnostic mock.
                                </p>
                            ) : null}
                            {submitLock?.required ? (
                                <p className={clsx('mt-2 text-sm font-semibold', submitLocked ? 'text-amber-500' : 'text-emerald-500')}>
                                    {submitLocked ? `Manual submit unlocks in ${formatExamClock(submitUnlockRemaining)}.` : submitLock.rule_text}
                                </p>
                            ) : null}
                        </div>
                        <div className="mt-5 grid grid-cols-2 gap-3">
                            <button type="button" onClick={() => !summaryReason.startsWith('Time is over') && !summaryReason.includes('submitted automatically') && setSummaryOpen(false)} className="secondary-cta justify-center" disabled={summaryReason.startsWith('Time is over') || summaryReason.includes('submitted automatically')}>Back to Exam</button>
                            <button type="button" onClick={() => onSubmit()} disabled={submitBlocked} className="primary-cta justify-center disabled:cursor-not-allowed disabled:opacity-50">{submitButtonLabel}</button>
                        </div>
                    </div>
                ) : (
                    <>
                        <div className="mt-3 flex-1 overflow-y-auto rounded-[30px] border p-4" style={{ background: 'var(--panel-strong)', borderColor: 'var(--border-strong)' }}>
                            <div className="hidden">
                                <div className="flex items-center gap-3">
                                    <div className={clsx('flex h-12 w-12 items-center justify-center rounded-full border text-sm font-semibold', draftSelections[current.id] ? 'border-sky-300/70 bg-sky-400/15 text-sky-100 shadow-[0_0_0_5px_rgba(56,189,248,0.08)]' : 'border-white/15 bg-white/5 text-white')}>
                                        {index + 1}
                                    </div>
                                    <div>
                                        <p className="text-xs uppercase tracking-[0.22em] text-slate-400">Question {index + 1} of {totalQuestions}</p>
                                        <p className="mt-1 text-sm text-slate-300">{current.question.subject?.name || 'Subject'} • {current.question.topic?.name || 'Topic'}</p>
                                    </div>
                                </div>
                                <div className="flex flex-col items-end text-right">
                                    <p className="text-[11px] uppercase tracking-[0.22em]" style={{ color: 'var(--text-muted)' }}>Question Timer</p>
                                    <p className="mt-1 text-sm font-normal" style={{ color: 'var(--text-muted)' }}>{formatExamClock(questionSeconds)}</p>
                                </div>
                            </div>
                            <div className="rounded-[28px] border p-4" style={{ background: 'var(--surface-soft)', borderColor: 'var(--border)' }}>
                                <h3 className="text-lg font-semibold leading-8" style={{ color: 'var(--text-strong)' }}>{current.question.question_text}</h3>
                                <QuestionDiagram diagram={current.question.diagram} />
                                <div className="mt-5 space-y-3">
                                    {current.question.options.map((option) => {
                                        const selected = (draftSelections[current.id] ?? current.selected_option_id ?? null) === option.id;
                                        return (
                                            <button
                                                key={option.id}
                                                type="button"
                                                onClick={() => handleSelectOption(option.id)}
                                                className={clsx('flex w-full items-center gap-2.5 rounded-[20px] border-0 px-4 py-2 text-left transition duration-100 active:scale-[0.98]', selected && 'shadow-[0_0_0_4px_rgba(56,189,248,0.08)]')}
                                                style={{ background: selected ? runnerSelectedTone.background : 'var(--surface)' }}
                                            >
                                                <span
                                                    className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full border-0 text-[11px] font-semibold"
                                                    style={{ background: selected ? runnerSelectedTone.background : 'var(--surface-soft)', color: selected ? runnerSelectedTone.color : 'var(--text-soft)' }}
                                                >
                                                    {option.option_key}
                                                </span>
                                                <span className="flex-1 text-sm leading-5" style={{ color: selected ? 'var(--text-strong)' : 'var(--text-main)' }}>{option.option_text}</span>
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>
                        </div>
                        <div className="mock-runner__actions mt-3 grid grid-cols-3 gap-2">
                            <button type="button" disabled={busy} onClick={() => persistCurrent({ nextAnswerId: isLastQuestion ? null : attempt.answers[index + 1]?.id, markForReview: true, openSummary: isLastQuestion })} className="primary-cta justify-center">Mark & Next</button>
                            <button type="button" disabled={busy} onClick={() => persistCurrent({ clearSelection: true })} className="secondary-cta justify-center">Clear</button>
                            <button
                                type="button"
                                disabled={busy}
                                onClick={() => persistCurrent({ nextAnswerId: isLastQuestion ? null : attempt.answers[index + 1]?.id, openSummary: isLastQuestion })}
                                className="justify-center rounded-2xl px-4 py-3 text-sm font-semibold transition duration-100 disabled:cursor-not-allowed disabled:opacity-50 active:scale-[0.97]"
                                style={runnerSaveNextTone}
                            >
                                {isLastQuestion ? 'Submit' : 'Save & Next'}
                            </button>
                        </div>
                        <div ref={stripContainerRef} className="no-scrollbar mt-3 overflow-x-auto">
                            <div className="flex min-w-full items-center gap-2 pb-1">
                                {(attempt.answers || []).map((answer, answerIndex) => {
                                    const state = getAttemptedState(answer, draftSelections);
                                    const isCurrent = answer.id === current.id;
                                    return (
                                        <button
                                            key={answer.id}
                                            type="button"
                                            ref={(node) => {
                                                if (node) stripRefs.current.set(answer.id, node);
                                            }}
                                            onClick={() => handleNavigate(answer.id)}
                                            className={clsx('flex h-11 w-11 shrink-0 items-center justify-center rounded-full border text-sm font-semibold transition duration-150', isCurrent && 'scale-110')}
                                            style={getRunnerStripTone(state)}
                                        >
                                            {answerIndex + 1}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    </>
                )}
            </div>
        </div>
    );
}

export {
    appendClientAssetVersion,
    clampPercent,
    HeaderAvatarBadge,
    MetricMini,
    SectionCard,
    StudentDetailHeader,
    StudentHeaderIconButton,
    StudentMainHeader,
    buildCommunityFilterOptions,
    buildCommunityInsights,
    communitySkeletonItems,
    communityTagGroups,
    communityTagOptions,
    countUnreadNotifications,
    formatRelativeTime,
    getActionErrorMessage,
    getAttemptScorePercent,
    getAttemptStatusLabel,
    getBackendAttemptStatusLabel,
    getCommunityStatus,
    getCommunityTextPreview,
    getCommunityTitle,
    getCommunityVisibleTags,
    getInitials,
    getMockViewLabel,
    isMeaningfulCommunityPost,
    labelize,
    normalizeProfilePhoneValue,
    profileStateDistricts,
    profileVersion,
    resolveCoachSummary,
    resolveCoachWhySummary,
    revisionCategories,
    toFiniteNumber,
};

export default StudentApp;
