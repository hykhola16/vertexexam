import './bootstrap';
import { useEffect, useMemo, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter, Link, Route, Routes, useLocation, useNavigate } from 'react-router-dom';
import {
    ArrowRight,
    ArrowLeft,
    Activity,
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
    Cpu,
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
    Menu,
    MessageSquare,
    Moon,
    MoreHorizontal,
    Pencil,
    Play,
    Plus,
    PauseCircle,
    RefreshCcw,
    Rocket,
    Search,
    Send,
    Sparkles,
    Sun,
    Target,
    TimerReset,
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
import {
    Area,
    AreaChart,
    CartesianGrid,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import clsx from 'clsx';
import {
    answerMock,
    answerPractice,
    completePractice,
    createDoubt,
    createReply,
    loadMockAttempt,
    loadBootstrap,
    loadDoubtThread,
    loadDoubts,
    pauseMock,
    registerMockViolation,
    resumeMock,
    startMock,
    startPractice,
    submitMock,
    sendAiMessage,
    toggleCommunityUpvote,
    toggleSolved,
    updateStudentPassword,
    updateProfile,
    logoutStudent,
} from './services/student-api';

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

const mockOverviewAttempts = [];

const fullMockCards = [];

const subjectMockGroups = {};

const topicMockGroups = {};

const pyqMockCards = [];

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

function StudentApp() {
    const [bootstrap, setBootstrap] = useState(null);
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState('');
    const [practiceSession, setPracticeSession] = useState(null);
    const [mockAttempt, setMockAttempt] = useState(null);
    const [mockSubmittedView, setMockSubmittedView] = useState('result');
    const mockAttemptRef = useRef(null);
    const mockSaveQueueRef = useRef(Promise.resolve());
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
        mockAttemptRef.current = mockAttempt;
    }, [mockAttempt]);

    const refreshBootstrap = async () => {
        const data = await loadBootstrap();
        setBootstrap(data);
    };

    useEffect(() => {
        refreshBootstrap().catch(() => setNotice('Dashboard data could not be loaded.'));
    }, []);

    const handleAction = async (runner) => {
        setBusy(true);
        try {
            await runner();
            await refreshBootstrap();
        } catch (error) {
            setNotice(error?.response?.data?.message || error?.response?.data?.errors?.plan?.[0] || 'Something went wrong.');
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

        if (!attemptId) {
            return Promise.resolve(mockAttemptRef.current);
        }

        setMockAttempt((current) => current?.id === attemptId ? applyOptimisticMockAnswer(current, payload) : current);

        return queueMockSave(async () => {
            try {
                const syncedAttempt = await answerMock(attemptId, payload);
                setMockAttempt((current) => current?.id === attemptId ? mergeMockAttemptSnapshot(syncedAttempt, current) : current);

                if (syncedAttempt?.status === 'submitted') {
                    refreshBootstrap().catch(() => null);
                }

                return syncedAttempt;
            } catch (error) {
                setNotice(error?.response?.data?.message || error?.response?.data?.errors?.attempt?.[0] || 'Mock answer could not be saved. Resyncing the test.');

                try {
                    const restoredAttempt = await loadMockAttempt(attemptId);
                    setMockAttempt((current) => current?.id === attemptId ? restoredAttempt : current);
                    return restoredAttempt;
                } catch {
                    return mockAttemptRef.current;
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
        return (
            <div className="student-shell">
                <div className="mx-auto flex min-h-screen max-w-md items-center justify-center px-6">
                    <div className="glass-panel w-full rounded-[32px] p-8 text-center">
                        <div className="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-orange-500/20 text-orange-300">
                            <Sparkles className="h-7 w-7" />
                        </div>
                        <h1 className="text-2xl font-semibold text-white">Loading Vertex Exam</h1>
                        <p className="mt-2 text-sm text-slate-300">Building your AI study cockpit and syncing your latest prep signals.</p>
                    </div>
                </div>
            </div>
        );
    }

    return (
        <BrowserRouter basename="/app">
            <AppScaffold
                bootstrap={bootstrap}
                busy={busy}
                notice={notice}
                setNotice={setNotice}
                practiceSession={practiceSession}
                setPracticeSession={setPracticeSession}
                mockAttempt={mockAttempt}
                setMockAttempt={setMockAttempt}
                mockSubmittedView={mockSubmittedView}
                setMockSubmittedView={setMockSubmittedView}
                onMockAnswer={handleMockAnswer}
                onOpenSubmittedAttempt={openSubmittedMockAttempt}
                onRefresh={refreshBootstrap}
                onAction={handleAction}
                theme={theme}
                onToggleTheme={() => setTheme((current) => current === 'light' ? 'dark' : 'light')}
            />
        </BrowserRouter>
    );
}

function useCommunityStore(setNotice) {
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
    const [composer, setComposer] = useState({
        title: '',
        description: '',
        tags: [],
        image: null,
        imagePreview: '',
        tagSearch: '',
    });
    const [thread, setThread] = useState(null);
    const [threadLoading, setThreadLoading] = useState(false);
    const [threadSort, setThreadSort] = useState('top');
    const [replyDraft, setReplyDraft] = useState({
        text: '',
        image: null,
        imagePreview: '',
    });
    const [replyBusy, setReplyBusy] = useState(false);

    useEffect(() => {
        const timeout = setTimeout(() => setDebouncedQuery(query.trim()), 300);
        return () => clearTimeout(timeout);
    }, [query]);

    const fetchFeed = async ({ page = 1, append = false } = {}) => {
        const loader = append ? setLoadingMore : setLoading;
        loader(true);
        setError('');

        try {
            const data = await loadDoubts({
                page,
                limit: 10,
                q: debouncedQuery || undefined,
                filter,
            });

            setItems((current) => append ? [...current, ...data.data] : data.data);
            setPagination(data.pagination);
        } catch (error) {
            setError(error?.response?.data?.message || error.message || 'Unable to load community feed.');
        } finally {
            loader(false);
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
        setThreadLoading(true);
        try {
            const data = await loadDoubtThread(doubtId, { sort });
            setThread({
                doubt: data.doubt,
                replies: data.replies,
            });
            setThreadSort(data.sort || sort);
        } catch (error) {
            setNotice(error?.response?.data?.message || error.message || 'Unable to open this doubt.');
        } finally {
            setThreadLoading(false);
        }
    };

    const closeThread = () => {
        setThread(null);
        setReplyDraft({ text: '', image: null, imagePreview: '' });
        setThreadSort('top');
    };

    const toggleUpvote = async ({ doubtId = null, replyId = null }) => {
        const feedTargetId = doubtId ? String(doubtId) : thread?.doubt?.id;
        let previousDoubt = null;
        let previousReply = null;

        if (doubtId) {
            updateFeedItem(doubtId, (item) => {
                previousDoubt = item;
                return {
                    ...item,
                    hasUpvoted: !item.hasUpvoted,
                    upvotesCount: item.upvotesCount + (item.hasUpvoted ? -1 : 1),
                };
            });

            setThread((current) => {
                if (!current || current.doubt.id !== String(doubtId)) {
                    return current;
                }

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
            setThread((current) => {
                if (!current) return current;

                return {
                    ...current,
                    replies: current.replies.map((reply) => {
                        if (reply.id !== String(replyId)) {
                            return reply;
                        }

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
            const data = await toggleCommunityUpvote({
                doubt_id: doubtId || undefined,
                reply_id: replyId || undefined,
            });

            if (data.targetType === 'doubt' && feedTargetId) {
                updateFeedItem(feedTargetId, (item) => ({
                    ...item,
                    hasUpvoted: data.hasUpvoted,
                    upvotesCount: data.upvotesCount,
                }));

                setThread((current) => current?.doubt?.id === feedTargetId ? {
                    ...current,
                    doubt: {
                        ...current.doubt,
                        hasUpvoted: data.hasUpvoted,
                        upvotesCount: data.upvotesCount,
                    },
                } : current);
            }

            if (data.targetType === 'reply') {
                setThread((current) => current ? {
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

    const submitDoubt = async () => {
        const tempId = `temp-doubt-${Date.now()}`;
        const optimisticItem = {
            id: tempId,
            userId: 'self',
            title: composer.title.trim(),
            description: composer.description.trim(),
            imageUrl: composer.imagePreview || '',
            tags: composer.tags,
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

        setComposerBusy(true);
        setItems((current) => [optimisticItem, ...current]);

        try {
            const payload = new FormData();
            payload.append('title', composer.title.trim());
            payload.append('description', composer.description.trim());
            composer.tags.forEach((tag, index) => payload.append(`tags[${index}]`, tag));
            if (composer.image) {
                payload.append('image', composer.image);
            }

            const data = await createDoubt(payload);
            replaceTempItem(tempId, data.doubt);
            setComposerOpen(false);
            setComposer({
                title: '',
                description: '',
                tags: [],
                image: null,
                imagePreview: '',
                tagSearch: '',
            });
            setNotice('Doubt posted to community.');
        } catch (error) {
            setItems((current) => current.filter((item) => item.id !== tempId));
            setNotice(error?.response?.data?.message || error.message || 'Unable to post doubt.');
        } finally {
            setComposerBusy(false);
        }
    };

    const submitReply = async () => {
        if (!thread) return;

        const tempId = `temp-reply-${Date.now()}`;
        const optimisticReply = {
            id: tempId,
            doubtId: thread.doubt.id,
            userId: 'self',
            text: replyDraft.text.trim(),
            imageUrl: replyDraft.imagePreview || '',
            upvotesCount: 0,
            createdAt: new Date().toISOString(),
            hasUpvoted: false,
            user: {
                id: 'self',
                name: 'You',
                avatar: null,
            },
        };

        setReplyBusy(true);
        setThread((current) => current ? {
            ...current,
            replies: [optimisticReply, ...current.replies],
        } : current);
        updateFeedItem(thread.doubt.id, (item) => ({ ...item, repliesCount: item.repliesCount + 1 }));

        try {
            const payload = new FormData();
            payload.append('doubt_id', thread.doubt.id);
            payload.append('text', replyDraft.text.trim());
            if (replyDraft.image) {
                payload.append('image', replyDraft.image);
            }

            const data = await createReply(payload);
            setThread((current) => current ? {
                ...current,
                replies: current.replies.map((reply) => reply.id === tempId ? data.reply : reply),
            } : current);
            setReplyDraft({ text: '', image: null, imagePreview: '' });
        } catch (error) {
            setThread((current) => current ? {
                ...current,
                replies: current.replies.filter((reply) => reply.id !== tempId),
            } : current);
            updateFeedItem(thread.doubt.id, (item) => ({ ...item, repliesCount: Math.max(0, item.repliesCount - 1) }));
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
        composer,
        setComposer,
        composerBusy,
        thread,
        threadLoading,
        openThread,
        closeThread,
        loadMore,
        retry: () => fetchFeed({ page: 1, append: false }),
        toggleUpvote,
        toggleSolvedState,
        submitDoubt,
        threadSort,
        setThreadSort,
        replyDraft,
        setReplyDraft,
        replyBusy,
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
    const { bootstrap, busy, notice, setNotice, practiceSession, setPracticeSession, mockAttempt, setMockAttempt, mockSubmittedView, setMockSubmittedView, onMockAnswer, onOpenSubmittedAttempt, onAction, onRefresh, theme, onToggleTheme } = props;
    const community = useCommunityStore(setNotice);
    const [mockIntro, setMockIntro] = useState(null);
    const [mockIntroBusy, setMockIntroBusy] = useState(false);
    const [mockIntroError, setMockIntroError] = useState('');
    const [viniOpen, setViniOpen] = useState(false);
    const [viniDraft, setViniDraft] = useState('');
    const [viniSending, setViniSending] = useState(false);
    const [viniMessages, setViniMessages] = useState([]);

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
            setMockIntro(item);
            navigate('/mock?view=full');
            return;
        }

        if (item.action_type === 'submitted_mock' && item.payload?.submitted_attempt_id) {
            if (action === 'reattempt' && item.payload?.mock_id) {
                await onAction(async () => {
                    setMockSubmittedView('result');
                    setMockAttempt(await startMock(item.payload.mock_id));
                });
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
            const response = await sendAiMessage({ message });
            setViniMessages((current) => [
                ...current,
                {
                    id: `assistant-${Date.now()}`,
                    role: 'assistant',
                    text: response?.answer || 'Vini could not answer right now.',
                    source: response?.source || 'unknown',
                },
            ]);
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

    return (
        <div className={clsx('student-shell min-h-screen', isPracticeRoute ? 'bg-[#f8f9fc] pb-28 lg:pb-24' : 'pb-28')} data-theme-mode={theme}>
            <div className={clsx('mx-auto flex min-h-screen flex-col', isPracticeRoute ? 'max-w-none px-0 pt-0 pb-20' : 'w-full max-w-[860px] px-4 pt-4 pb-10 sm:px-5')}>
                {notice && (
                    <div className="mb-4 flex items-center justify-between rounded-2xl border border-orange-400/30 bg-orange-500/10 px-4 py-3 text-sm text-orange-100">
                        <span>{notice}</span>
                        <button type="button" onClick={() => setNotice('')} className="text-orange-200">Dismiss</button>
                    </div>
                )}

                <Routes>
                    <Route path="/" element={
                        <HomePage
                            bootstrap={bootstrap}
                            navigate={navigate}
                            onCoachAction={runCoachAction}
                            onMockCardAction={runMockCardAction}
                            onStartPractice={(payload) => onAction(async () => setPracticeSession(await startPractice(payload)))}
                            onStartMockId={(mockId) => onAction(async () => {
                                setMockSubmittedView('result');
                                setMockAttempt(await startMock(mockId));
                            })}
                            theme={theme}
                            onToggleTheme={onToggleTheme}
                            onShowNotice={setNotice}
                        />
                    } />
                    <Route path="/practice" element={
                        <PracticePage
                            bootstrap={bootstrap}
                            busy={busy}
                            theme={theme}
                            onStart={(payload) => onAction(async () => setPracticeSession(await startPractice(payload)))}
                            onStartDiagnostic={() => runMockCardAction(bootstrap?.ui?.trial_experience?.diagnostic_card || null)}
                            onOpenUpgrade={(notice) => openUpgradePortal(notice)}
                            onResume={() => bootstrap.ongoing_session && onAction(async () => setPracticeSession(await loadSession(bootstrap.ongoing_session.id)))}
                        />
                    } />
                    <Route path="/mock" element={
                        <MockPage
                            bootstrap={bootstrap}
                            busy={busy}
                            onStart={(item) => setMockIntro(item)}
                            onResumeMock={(attemptId) => onAction(async () => setMockAttempt(await resumeMock(attemptId)))}
                            onOpenSubmittedAttempt={onOpenSubmittedAttempt}
                            onStartPractice={(payload) => onAction(async () => setPracticeSession(await startPractice(payload)))}
                            onOpenUpgrade={(notice) => openUpgradePortal(notice)}
                            onReattemptMock={(item) => onAction(async () => {
                                if (!item?.payload?.mock_id) {
                                    return;
                                }
                                setMockSubmittedView('result');
                                setMockAttempt(await startMock(item.payload.mock_id));
                            })}
                        />
                    } />
                    <Route path="/revision" element={
                        <RevisionPage
                            bootstrap={bootstrap}
                            busy={busy}
                            onStartRevision={(questionIds) => onAction(async () => setPracticeSession(await startPractice({
                                exam_id: bootstrap.catalog.exam_id,
                                mode: 'revision',
                                question_ids: questionIds,
                                question_count: questionIds.length,
                            })))}
                        />
                    } />
                    <Route path="/community" element={<CommunityPage community={community} bootstrap={bootstrap} theme={theme} />} />
                    <Route path="/progress" element={<CommunityPage community={community} theme={theme} />} />
                    <Route path="/profile" element={
                        <ProfilePage
                            bootstrap={bootstrap}
                            busy={busy}
                            onOpenUpgrade={(notice) => openUpgradePortal(notice)}
                            onSave={async (payload) => {
                                await updateProfile(payload);
                                await onRefresh();
                            }}
                            onChangePassword={async (payload) => {
                                await updateStudentPassword(payload);
                            }}
                            onLogout={async () => {
                                await logoutStudent();
                                window.location.href = '/';
                            }}
                        />
                    } />
                </Routes>
            </div>

            <BottomNav currentPath={location.pathname} />

            {!isPracticeRoute && (
                <div className="pointer-events-none fixed bottom-[4.15rem] left-1/2 z-40 w-[calc(100%-1.5rem)] max-w-md -translate-x-1/2 px-1 lg:bottom-24 lg:w-full lg:max-w-none lg:px-8">
                    <div className="flex justify-end lg:mx-auto lg:max-w-[1120px]">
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

            {viniOpen && (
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

            {practiceSession && (
                <PracticePlayer
                    session={practiceSession}
                    busy={busy}
                    onClose={() => setPracticeSession(null)}
                    onAnswer={(payload) => onAction(async () => setPracticeSession(await answerPractice(practiceSession.id, payload)))}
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
                    onSubmit={() => onAction(async () => {
                        setMockSubmittedView('result');
                        setMockAttempt(await submitMock(mockAttempt.id));
                    })}
                    onReattempt={() => onAction(async () => {
                        setMockSubmittedView('result');
                        setMockAttempt(await startMock(mockAttempt.mock_test?.id || mockAttempt.mock_test_id));
                    })}
                    onPause={() => onAction(async () => {
                        await pauseMock(mockAttempt.id);
                        setMockSubmittedView('result');
                        setMockAttempt(null);
                    })}
                    onRegisterViolation={() => onAction(async () => setMockAttempt(await registerMockViolation(mockAttempt.id)))}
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
                            setMockAttempt(await startMock(mockIntro.payload.mock_id));
                            setMockIntro(null);
                            await refreshBootstrap();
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
                            <span className="home-hero__stat-label">Streak</span>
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
                            <span className="home-performance-item__label">Streak</span>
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
                        onClick={() => navigate('/profile')}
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

function HomePage({ bootstrap, navigate, onCoachAction, onMockCardAction, onStartPractice, onStartMockId, theme = 'light', onToggleTheme, onShowNotice }) {
    const [bannerIndex, setBannerIndex] = useState(0);
    const [bannerPaused, setBannerPaused] = useState(false);
    const homeUi = bootstrap.ui?.home || {};
    const overview = bootstrap.overview || {};
    const readiness = bootstrap.readiness || {};
    const recommendation = bootstrap.recommendation || {};
    const coach = resolveCoach(bootstrap);
    const coachHeadline = resolveCoachHeadline(bootstrap, 'Let\'s improve your score');
    const coachSummary = resolveCoachSummary(bootstrap, 'Target your weak area with guided mentor practice.');
    const coachWhySummary = resolveCoachWhySummary(bootstrap);
    const coachWeeklyReview = resolveCoachWeeklyReview(bootstrap);
    const coachActionType = resolveCoachActionType(bootstrap, recommendation.action_type || 'mixed_practice');
    const coachPrimaryLabel = resolveCoachPrimaryLabel(bootstrap, 'Improve Now');
    const trialExperience = bootstrap.ui?.trial_experience || {};
    const freeModeExperience = bootstrap.ui?.free_mode_experience || {};
    const freeModeEnabled = Boolean(freeModeExperience?.enabled);
    const freeHome = freeModeExperience?.home || {};
    const freeMock = freeModeExperience?.mock || {};
    const freeHomeBanner = freeModeExperience?.home_banner || null;
    const diagnosticCard = trialExperience?.diagnostic_card || null;
    const mentorLocked = Boolean(trialExperience?.mentor_locked && diagnosticCard);
    const resolvedHomeBanners = freeModeEnabled && freeHomeBanner
        ? [freeHomeBanner]
        : (Array.isArray(homeUi.banners) && homeUi.banners.length
            ? homeUi.banners
            : homeBannerCards);
    const resolvedExamCategories = Array.isArray(homeUi.exam_categories) && homeUi.exam_categories.length
        ? homeUi.exam_categories
        : homeExamCategories;
    const unreadCount = bootstrap.notifications?.length ?? 0;
    const ThemeIcon = theme === 'light' ? Moon : Sun;
    const recentAccuracy = Math.round(Number(overview.recent_accuracy || 0));
    const recentMockAverage = Math.round(Number(overview.recent_mock_average || 0));
    const performanceTrend = overview.performance_trend || {};
    const homePerformanceCards = [
        { icon: Sparkles, label: 'Readiness', value: `${Math.round(Number(readiness.score || 0))}%`, progress: Math.max(0, Math.min(100, Number(readiness.score || 0))) },
        { icon: CheckCircle2, label: 'Recent Accuracy', value: `${recentAccuracy}%`, progress: Math.max(0, Math.min(100, recentAccuracy)) },
        { icon: Trophy, label: 'Recent Mock Avg', value: `${recentMockAverage}%`, progress: Math.max(0, Math.min(100, recentMockAverage)) },
        { icon: TrendingUp, label: 'Trend', value: performanceTrend.label || 'Building', progress: Math.max(0, Math.min(100, Number(performanceTrend.score || 28))) },
    ];
    const categoryIcons = [Layers3, BadgeInfo, Gauge, ClipboardCheck];

    const coachPayload = resolveCoach(bootstrap)?.primary_cta?.payload || recommendation.payload || {};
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

    const handleBannerPress = (banner) => {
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
        if (category?.active && category?.action_type !== 'none') {
            openHomeMock();
            return;
        }

        onShowNotice?.('Coming Soon');
    };

    useEffect(() => {
        if (bannerPaused || resolvedHomeBanners.length <= 1) {
            return undefined;
        }

        const interval = window.setInterval(() => {
            setBannerIndex((current) => (current + 1) % resolvedHomeBanners.length);
        }, 6000);

        return () => window.clearInterval(interval);
    }, [bannerPaused, resolvedHomeBanners.length]);

    return (
        <div className="space-y-4 pb-12">
            <AppPageBannerWeb
                title={`Hi, ${bootstrap.user.name.split(' ')[0]}`}
                subtitle="Stay focused and practice smartly."
                subtitleLines={1}
                branding={bootstrap.platform?.branding || null}
                rightContent={(
                    <div className="app-page-banner__action-row">
                        <button type="button" className="app-page-banner__action-button relative">
                            <Bell className="h-5 w-5" />
                            {unreadCount > 0 ? (
                                <span className="absolute right-2 top-2 inline-flex h-2.5 w-2.5 rounded-full bg-rose-400 ring-2 ring-[#312e81]" />
                            ) : null}
                        </button>
                        <button type="button" onClick={() => navigate('/profile')} className="app-page-banner__action-button">
                            <UserRound className="h-5 w-5" />
                        </button>
                        <button type="button" onClick={onToggleTheme} className="app-page-banner__action-button" aria-label={`Switch to ${theme === 'light' ? 'dark' : 'light'} theme`}>
                            <ThemeIcon className="h-5 w-5" />
                        </button>
                    </div>
                )}
            />

            <div className="home-banner-shell">
                <div
                    className="overflow-hidden rounded-[28px]"
                    onMouseEnter={() => setBannerPaused(true)}
                    onMouseLeave={() => setBannerPaused(false)}
                    onTouchStart={() => setBannerPaused(true)}
                    onTouchEnd={() => setBannerPaused(false)}
                >
                    <div
                        className="home-banner-track"
                        style={{
                            gap: 0,
                            overflow: 'visible',
                            transform: `translateX(-${bannerIndex * 100}%)`,
                            transition: 'transform 420ms ease',
                        }}
                    >
                        {resolvedHomeBanners.map((banner) => (
                            <button
                                key={banner.id || banner.title}
                                type="button"
                                className={clsx('home-banner-card', `home-banner-card--${banner.tone || 'blue'}`)}
                                onClick={() => handleBannerPress(banner)}
                            >
                                <span className="home-banner-orb home-banner-orb--one" />
                                <span className="home-banner-orb home-banner-orb--two" />
                                <div className="home-banner-copy">
                                    <p className="home-banner-eyebrow">{banner.eyebrow}</p>
                                    <h2 className="home-banner-title">{banner.title}</h2>
                                    <p className="home-banner-subtitle">{banner.subtitle}</p>
                                    <span className="home-banner-cta">{banner.cta}</span>
                                </div>
                                <div className="home-banner-visual">
                                    <div className="home-banner-visual__screen">
                                        <span className="home-banner-visual__bar home-banner-visual__bar--wide" />
                                        <span className="home-banner-visual__bar" />
                                        <span className="home-banner-visual__bar home-banner-visual__bar--short" />
                                    </div>
                                    <div className="home-banner-visual__card" />
                                    <div className="home-banner-visual__badge">{bootstrap.user.name.slice(0, 1).toUpperCase()}</div>
                                </div>
                            </button>
                        ))}
                    </div>
                </div>

                <div className="home-banner-dots">
                    {resolvedHomeBanners.map((banner, index) => (
                        <button
                            key={banner.id || `dot-${index}`}
                            type="button"
                            className={clsx('home-banner-dot', index === bannerIndex && 'home-banner-dot--active')}
                            onClick={() => setBannerIndex(index)}
                            aria-label={`Go to banner ${index + 1}`}
                        />
                    ))}
                </div>
            </div>

            <div className="home-stats-strip">
                {homePerformanceCards.map(({ icon: Icon, label, value, progress }) => (
                    <div key={label} className="home-stat-card">
                        <span className="home-stat-card__shine" />
                        <div className="home-stat-card__icon-wrap">
                            <Icon className="home-stat-card__icon" />
                        </div>
                        <p className="home-stat-card__label">{label}</p>
                        <p className="home-stat-card__value">{value}</p>
                        <div className="mt-3 h-1.5 overflow-hidden rounded-full bg-white/55">
                            <div className="h-full rounded-full bg-[linear-gradient(90deg,#1d4ed8_0%,#06b6d4_100%)]" style={{ width: `${progress}%` }} />
                        </div>
                    </div>
                ))}
            </div>

            {freeModeEnabled ? (
                <section className="home-action-card home-action-card--mentor">
                    <div className="max-w-[72%]">
                        <p className="text-[11px] font-semibold uppercase tracking-[0.22em] text-white/70">{freeHome.eyebrow || 'Free Mode'}</p>
                        <h3 className="home-action-card__title">{freeHome.title || 'Your trial has ended'}</h3>
                        <p className="home-action-card__subtitle">{freeHome.subtitle}</p>
                        {Array.isArray(freeHome.chips) && freeHome.chips.length ? (
                            <div className="mt-3 flex flex-wrap gap-2">
                                {freeHome.chips.map((item) => (
                                    <span key={item} className="rounded-full border border-white/15 px-3 py-1 text-[11px] font-semibold text-white/85">
                                        {item}
                                    </span>
                                ))}
                            </div>
                        ) : null}
                        <div className="mt-4 flex flex-wrap gap-3">
                            <button
                                type="button"
                                onClick={() => runFreeModeAction(freeHome.primary_cta)}
                                className="rounded-full bg-white px-4 py-2 text-[12px] font-semibold text-[#1e293b] transition duration-150 active:scale-[0.98]"
                            >
                                {freeHome.primary_cta?.label || 'Start Free Practice'}
                            </button>
                            <button
                                type="button"
                                onClick={() => runFreeModeAction(freeHome.secondary_cta)}
                                className="rounded-full border border-white/20 bg-white/10 px-4 py-2 text-[12px] font-semibold text-white transition duration-150 active:scale-[0.98]"
                            >
                                {freeHome.secondary_cta?.label || 'Manage Plan'}
                            </button>
                        </div>
                    </div>
                    <div className="home-action-card__visual">
                        <div className="home-action-card__panel home-action-card__panel--back" />
                        <div className="home-action-card__panel home-action-card__panel--front">
                            <Lock className="home-action-card__icon" />
                        </div>
                    </div>
                </section>
            ) : (
                <button
                    type="button"
                    className="home-action-card home-action-card--mentor"
                    onClick={() => {
                        if (mentorLocked && diagnosticCard && onMockCardAction) {
                            onMockCardAction(diagnosticCard);
                            return;
                        }

                        if (onCoachAction) {
                            onCoachAction(coachActionType, coachPayload);
                            return;
                        }

                        openHomeMentor();
                    }}
                >
                    <div className="max-w-[66%]">
                        <h3 className="home-action-card__title">{mentorLocked ? (diagnosticCard?.title || 'Diagnostic Mock') : coachHeadline}</h3>
                        <p className="home-action-card__subtitle">
                            {mentorLocked
                                ? 'Take this 40-minute baseline test to unlock Mentor and get your first weak-topic recommendation.'
                                : coachSummary}
                        </p>
                        {!mentorLocked && coach && coachWhySummary && coachWhySummary !== coachSummary ? <p className="home-action-card__subtitle mt-2 opacity-90">{coachWhySummary}</p> : null}
                        {!mentorLocked && coachWeeklyReview ? (
                            <div className="mt-3 rounded-2xl border border-white/15 bg-white/10 p-3 backdrop-blur">
                                <p className="text-[11px] font-semibold uppercase tracking-[0.22em] text-white/70">{coachWeeklyReview.headline || 'Weekly review preview'}</p>
                                <p className="home-action-card__subtitle mt-2">{coachWeeklyReview.summary}</p>
                                <div className="mt-3 flex flex-wrap gap-2">
                                    {[
                                        coachWeeklyReview.consistency_label,
                                        coachWeeklyReview.focus_label,
                                        coachWeeklyReview.readiness_band,
                                    ].filter(Boolean).map((item) => (
                                        <span key={item} className="rounded-full border border-white/15 px-3 py-1 text-[11px] font-semibold text-white/85">
                                            {item}
                                        </span>
                                    ))}
                                </div>
                            </div>
                        ) : null}
                        <span className="home-action-card__button">{mentorLocked ? (diagnosticCard?.cta_label || 'Start Diagnostic') : coachPrimaryLabel}</span>
                    </div>
                    <div className="home-action-card__visual">
                        <div className="home-action-card__panel home-action-card__panel--back" />
                        <div className="home-action-card__panel home-action-card__panel--front">
                            {mentorLocked ? <ClipboardCheck className="home-action-card__icon" /> : <Sparkles className="home-action-card__icon" />}
                        </div>
                    </div>
                </button>
            )}

            <button type="button" className="home-action-card home-action-card--mock" onClick={openHomeMock}>
                <div className="max-w-[66%]">
                    <h3 className="home-action-card__title">{freeModeEnabled ? 'Weekly Full Mock' : 'Full Mock Test'}</h3>
                    <p className="home-action-card__subtitle">
                        {freeModeEnabled
                            ? (freeMock.limit_note || '1 weekly full mock available in free mode.')
                            : '100 Qs | 90 mins'}
                    </p>
                    <span className="home-action-card__button">{freeModeEnabled ? 'Open Mock Center' : 'Start Mock'}</span>
                </div>
                <div className="home-action-card__visual">
                    <div className="home-action-card__panel home-action-card__panel--back" />
                    <div className="home-action-card__panel home-action-card__panel--front">
                        <ClipboardCheck className="home-action-card__icon" />
                    </div>
                </div>
            </button>

            <section className="home-categories">
                <div className="home-categories__header">
                    <h2 className="home-section-title">Exam Categories</h2>
                    <span className="home-section-caption">Choose your active exam space</span>
                </div>
                <div className="home-categories__grid">
                    {resolvedExamCategories.map((category, index) => {
                        const Icon = categoryIcons[index % categoryIcons.length];
                        return (
                            <button
                                key={category.id || category.title}
                                type="button"
                                className="home-category-card"
                                onClick={() => handleCategoryPress(category)}
                            >
                                <div className="home-category-card__art">
                                    <div className="home-category-card__art-tile">
                                        <Icon className="home-category-card__icon" />
                                    </div>
                                    <span className="home-category-card__art-dot" />
                                </div>
                                <p className="home-category-card__title">{category.title}</p>
                                <span className={clsx('home-category-card__status', category.active ? 'home-category-card__status--active' : 'home-category-card__status--muted')}>
                                    {category.status}
                                </span>
                            </button>
                        );
                    })}
                </div>
            </section>

            <button type="button" className="home-referral-card" onClick={() => navigate('/profile')}>
                <div>
                    <h3 className="home-referral-card__title">Refer &amp; Earn</h3>
                    <p className="home-referral-card__subtitle">Invite friends and earn AI coins + premium rewards.</p>
                </div>
                <div className="home-referral-card__visual">
                    <span className="home-referral-card__coin" />
                    <span className="home-referral-card__coin home-referral-card__coin--small" />
                    <span className="home-referral-card__button">Invite Friends</span>
                </div>
            </button>
        </div>
    );
}

function PracticePage({ bootstrap, busy, onStart, onStartDiagnostic, onOpenUpgrade, theme = 'light' }) {
    const recommendation = bootstrap.recommendation || {};
    const overview = bootstrap.overview || {};
    const mentorUi = bootstrap.ui?.mentor || {};
    const trialExperience = bootstrap.ui?.trial_experience || {};
    const freeModeExperience = bootstrap.ui?.free_mode_experience || {};
    const freeModeEnabled = Boolean(freeModeExperience?.enabled);
    const freeMentor = freeModeExperience?.mentor || {};
    const resolvedMentorHero = mentorUi.hero || {};
    const resolvedMentorMiniCards = Array.isArray(mentorUi.mini_cards) && mentorUi.mini_cards.length ? mentorUi.mini_cards : mentorMiniCards;
    const resolvedMentorSubjectCards = Array.isArray(mentorUi.subject_cards) && mentorUi.subject_cards.length ? mentorUi.subject_cards : mentorSubjectCards;
    const [selectedSubjectDetail, setSelectedSubjectDetail] = useState(null);
    const [mentorScrollY, setMentorScrollY] = useState(0);
    const isDark = theme === 'dark';
    const mentorLocked = Boolean(trialExperience?.mentor_locked);
    const diagnosticCard = trialExperience?.diagnostic_card || null;
    const mentorLock = trialExperience?.mentor_lock || {};

    const discoveryCard = resolvedMentorMiniCards.find((card) => String(card.title).toLowerCase().includes('new coverage')) || {};
    const coverageCard = resolvedMentorMiniCards.find((card) => String(card.title).toLowerCase().includes('coverage gap')) || {};
    const smartCard = resolvedMentorMiniCards.find((card) => String(card.title).toLowerCase().includes('smart')) || {};

    const heroQuestionCount = mentorQuestionCount(resolvedMentorHero.payload, resolvedMentorHero.meta, 0);
    const discoveryTopics = mentorTopicPreview(discoveryCard.payload, 'discovery').slice(0, 4);
    const coverageTopics = mentorTopicPreview(coverageCard.payload, 'coverage_gap').slice(0, 4);
    const smartCoverageCount = Number(smartCard?.payload?.mentor?.coverage_topics?.length || discoveryCard?.payload?.topic_ids?.length || 0);
    const smartWeakCount = Number(smartCard?.payload?.mentor?.weak_topics?.length || resolvedMentorHero?.payload?.topic_ids?.length || 0);
    const smartQuestionCount = mentorQuestionCount(smartCard.payload, smartCard.meta, 0);
    const coverageQuestionCount = mentorQuestionCount(coverageCard.payload, coverageCard.meta, 0);
    const showCoverageGapSuccess = coverageTopics.length === 0 && coverageQuestionCount === 0;
    const discoveryQuestionCount = mentorQuestionCount(discoveryCard.payload, discoveryCard.meta, 0);
    const discoveryUnlockedCount = Number(
        discoveryCard?.payload?.discovery?.topics?.length
        || discoveryCard?.payload?.topic_ids?.length
        || discoveryTopics.length
        || 0
    );
    const subjectSource = resolvedMentorSubjectCards.length
        ? resolvedMentorSubjectCards
        : (bootstrap.subjects || []).map((subject) => ({
            subject_id: subject.id || subject.subject_id || subject.name,
            title: subject.name || subject.title || '',
            payload: subject.payload || null,
            meta: subject.mastery || '',
        })).filter((subject) => subject.title);
    const orderedSubjectCards = buildMentorDisplaySubjectCards(subjectSource);
    const heroTitle = resolvedMentorHero.subject || resolvedMentorHero.title || recommendation.subject || recommendation.title || 'Recommended Practice';
    const heroTopic = resolvedMentorHero.topic || resolvedMentorHero.subtopic || resolvedMentorHero.name || recommendation.topic || recommendation.action_label || 'Focus Area';
    const heroTag = resolvedMentorHero.tag || 'Weakest Topic';
    const heroFocusText = resolvedMentorHero.focus_text || resolvedMentorHero.reason || resolveCoachWhySummary(bootstrap) || resolveCoachSummary(bootstrap) || 'Target your weak area with guided practice.';
    const heroProgress = Math.max(0, Math.min(100, Number(resolvedMentorHero.progress || overview.accuracy || 0)));
    const heroPayload = resolvedMentorHero.payload || smartCard.payload || discoveryCard.payload || null;
    const mentorData = {
        aiRecommended: {
            subject: heroTitle,
            topic: heroTopic,
            questions: heroQuestionCount,
            progress: heroProgress,
            focusText: heroFocusText,
            tag: heroTag,
        },
        smartPractice: {
            coverageTopics: smartCoverageCount,
            weakTopics: smartWeakCount,
            totalQuestions: smartQuestionCount,
        },
        newCoverage: {
            totalQuestions: discoveryQuestionCount,
            unlockedTopics: discoveryUnlockedCount,
            list: discoveryTopics,
        },
        coverageGap: {
            hasGap: !showCoverageGapSuccess,
            title: 'No revision gaps right now',
            subtitle: "Great job! You're all up to date.",
            totalQuestions: coverageQuestionCount,
            topicsToReview: coverageTopics.length,
        },
    };

    const openSubjectDetail = (card) => {
        setMentorScrollY(window.scrollY);
        setSelectedSubjectDetail(card);
        window.setTimeout(() => window.scrollTo({ top: 0, behavior: 'auto' }), 0);
    };
    const closeSubjectDetail = () => {
        setSelectedSubjectDetail(null);
        window.setTimeout(() => window.scrollTo({ top: mentorScrollY, behavior: 'auto' }), 0);
    };

    if (selectedSubjectDetail) {
        return <SubjectMentorScreen detail={selectedSubjectDetail} busy={busy} onBack={closeSubjectDetail} onStart={onStart} branding={bootstrap.platform?.branding || null} />;
    }

    if (freeModeEnabled) {
        return (
            <div className="w-full bg-[#f8f9fc] pb-32">
                <div className="relative mx-auto flex w-full max-w-[860px] flex-col gap-6 px-4 pt-4 sm:px-5">
                    <AppPageBannerWeb
                        title="Mentor"
                        subtitle="Premium AI guidance is locked in Free Mode"
                        branding={bootstrap.platform?.branding || null}
                        rightContent={(
                            <div className="app-page-banner__icon-wrap">
                                <Lock className="h-6 w-6" />
                            </div>
                        )}
                    />

                    <section className="rounded-[28px] border border-[#dbe4f0] bg-white p-6 shadow-[0_14px_34px_rgba(15,23,42,0.08)]">
                        <div className="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-[#ede9fe] text-[#311a8b]">
                            <Lock className="h-7 w-7" />
                        </div>
                        <h2 className="mt-5 text-center text-[28px] font-bold text-[#1e293b]">{freeMentor.title || 'AI Mentor is available in Premium'}</h2>
                        <p className="mx-auto mt-3 max-w-[620px] text-center text-[15px] leading-7 text-[#64748b]">
                            {freeMentor.subtitle || 'Upgrade to unlock weak-topic guidance, smart practice sets, coverage-gap recovery, and personalized AI recommendations.'}
                        </p>

                        <div className="mt-6 grid gap-3 sm:grid-cols-2">
                            {(freeMentor.benefits || []).map((item) => (
                                <div key={item} className="flex items-start gap-3 rounded-2xl border border-[#e7edf6] bg-[#f8fafc] px-4 py-4">
                                    <div className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#eff6ff] text-[#2563eb]">
                                        <Sparkles className="h-4 w-4" />
                                    </div>
                                    <p className="text-[14px] leading-6 text-[#1e293b]">{item}</p>
                                </div>
                            ))}
                        </div>

                        <div className="mt-7 flex flex-col gap-3 sm:flex-row">
                            <button
                                type="button"
                                onClick={() => onOpenUpgrade?.(freeModeExperience.upgrade_notice)}
                                className="inline-flex min-h-12 flex-1 items-center justify-center gap-3 rounded-xl bg-[#311a8b] px-4 py-3 text-[14px] font-semibold text-white shadow-[0_10px_18px_rgba(49,26,139,0.20)] transition hover:bg-[#27146f]"
                            >
                                <Crown className="h-5 w-5" />
                                {freeMentor.primary_cta?.label || 'Manage Plan'}
                            </button>
                            <button
                                type="button"
                                disabled={busy}
                                onClick={() => {
                                    if (freeMentor.secondary_cta?.action_type === 'practice' && freeMentor.secondary_cta?.payload) {
                                        onStart(freeMentor.secondary_cta.payload);
                                        return;
                                    }

                                    onOpenUpgrade?.(freeModeExperience.upgrade_notice);
                                }}
                                className="inline-flex min-h-12 flex-1 items-center justify-center gap-3 rounded-xl border border-[#dbe4f0] bg-white px-4 py-3 text-[14px] font-semibold text-[#1e293b] transition hover:bg-[#f8fafc] disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <Play className="h-5 w-5" />
                                {freeMentor.secondary_cta?.label || 'Go to Free Practice'}
                            </button>
                        </div>
                    </section>
                </div>
            </div>
        );
    }

    // MENTOR PAGE - TARGET DESIGN
    return (
        <div className="w-full bg-[#f8f9fc] pb-32">
            <div className="relative mx-auto flex w-full max-w-[860px] flex-col gap-6 px-4 pt-4 sm:px-5">
                <div className={clsx(mentorLocked && 'pointer-events-none select-none blur-[6px] saturate-75')}>
                <AppPageBannerWeb
                    title="Mentor"
                    subtitle="Improve your performance with AI guidance"
                    branding={bootstrap.platform?.branding || null}
                    rightContent={(
                        <div className="app-page-banner__icon-wrap">
                            <Cpu className="h-6 w-6" />
                        </div>
                    )}
                />

                <section className={clsx('rounded-2xl border p-5 shadow-[0_2px_8px_rgba(0,0,0,0.04),0_4px_16px_rgba(0,0,0,0.02)] transition hover:shadow-[0_8px_24px_rgba(0,0,0,0.08)]', isDark ? 'border-white/10 bg-slate-900' : 'border-[#e2e8f0] bg-white')}>
                    <div className="inline-flex items-center gap-2 rounded-[20px] bg-[linear-gradient(90deg,#311a8b_0%,#4c1d95_100%)] px-4 py-2.5 text-[13px] font-semibold text-[#ffffff] shadow-[0_8px_18px_rgba(49,26,139,0.24)]">
                        <Sparkles className="h-4 w-4" />
                        <span>AI Recommended</span>
                    </div>

                    <div className="mt-5 grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_320px]">
                        <div className="grid min-w-0 grid-cols-[72px_minmax(0,1fr)] gap-4 sm:grid-cols-[84px_minmax(0,1fr)] lg:grid-cols-[96px_minmax(0,1fr)] lg:gap-5">
                            <div className={clsx('flex h-[72px] w-[72px] items-center justify-center rounded-full sm:h-[84px] sm:w-[84px] lg:h-[96px] lg:w-[96px]', isDark ? 'bg-violet-500/15 text-violet-200' : 'bg-[#ede9fe] text-[#311a8b]')}>
                                <BookOpen className="h-8 w-8 sm:h-9 sm:w-9 lg:h-10 lg:w-10" />
                            </div>
                            <div className="min-w-0">
                                <h2 className={clsx('text-[18px] font-bold leading-[1.2] text-[#1e293b] sm:text-[20px] lg:text-[18px]', isDark && 'text-white')}>
                                    <span className="block">{mentorData.aiRecommended.subject}</span>
                                    <span className="mt-1 block">{mentorData.aiRecommended.topic}</span>
                                </h2>
                                <div className="mt-3 inline-flex rounded-[20px] bg-[#fce7f3] px-3 py-1.5 text-[12px] font-semibold text-[#be185d]">
                                    {mentorData.aiRecommended.tag}
                                </div>
                                <div className={clsx('mt-3 flex flex-wrap items-center gap-2 text-[12px] font-normal text-[#64748b]', isDark && 'text-slate-300')}>
                                    <span className="inline-flex items-center gap-1.5">
                                        <HelpCircle className="h-4 w-4" />
                                        {mentorData.aiRecommended.questions} Questions
                                    </span>
                                    <span className="hidden h-4 w-px bg-[#e2e8f0] sm:block" />
                                    <span>{mentorData.aiRecommended.focusText}</span>
                                </div>
                            </div>
                        </div>

                        <div className="flex justify-center lg:justify-end">
                            <MentorTargetArtWeb />
                        </div>
                    </div>

                    <div className="mt-5">
                        <div className={clsx('mb-3 flex items-center justify-between text-[14px] font-semibold text-[#1e293b]', isDark && 'text-white')}>
                            <span>Your Current Progress</span>
                            <strong className="text-[#311a8b]">{mentorData.aiRecommended.progress}%</strong>
                        </div>
                        <div className={clsx('h-2 overflow-hidden rounded-full', isDark ? 'bg-slate-800' : 'bg-[#e2e8f0]')}>
                            <div className="h-full rounded-full bg-[#311a8b]" style={{ width: `${mentorData.aiRecommended.progress}%` }} />
                        </div>
                    </div>

                    <button
                        type="button"
                        aria-label="Start practice"
                        disabled={busy || !heroPayload}
                        onClick={() => heroPayload && onStart(heroPayload)}
                        className="mt-5 inline-flex min-h-12 w-full items-center justify-center gap-3 rounded-xl bg-[#311a8b] px-4 py-3 text-[14px] font-semibold text-[#ffffff] shadow-[0_10px_18px_rgba(49,26,139,0.20)] transition hover:bg-[#27146f] disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        <Play className="h-5 w-5 fill-current text-[#ffffff]" />
                        Start Practice
                    </button>
                </section>

                <section className={clsx('rounded-2xl border p-5 shadow-[0_2px_8px_rgba(0,0,0,0.04),0_4px_16px_rgba(0,0,0,0.02)]', isDark ? 'border-white/10 bg-slate-800' : 'border-[#e2e8f0] bg-[#f7fbff]')}>
                    <div className="flex items-center justify-between gap-4">
                        <div className="flex items-center gap-3">
                            <div className={clsx('flex h-14 w-14 items-center justify-center rounded-full', isDark ? 'bg-blue-500/15 text-blue-200' : 'bg-[#eff6ff] text-[#3b82f6]')}>
                                <Brain className="h-7 w-7" />
                            </div>
                            <h3 className={clsx('text-[20px] font-bold text-[#1e293b]', isDark && 'text-white')}>Smart Practice Set</h3>
                        </div>
                        <MentorGoalBadgeWeb />
                    </div>

                    <div className="mt-5 grid grid-cols-4 gap-2 sm:gap-3">
                        <MentorMetricTileWeb isDark={isDark} icon={ClipboardList} label="Coverage Topics" value={mentorData.smartPractice.coverageTopics} />
                        <MentorMetricTileWeb isDark={isDark} icon={Target} label="Weak Topics" value={mentorData.smartPractice.weakTopics} />
                        <MentorMetricTileWeb isDark={isDark} icon={HelpCircle} label="Total Questions" value={mentorData.smartPractice.totalQuestions} />
                        <button
                            type="button"
                            aria-label="Boost score"
                            disabled={busy || !smartCard.payload}
                            onClick={() => smartCard.payload && onStart(smartCard.payload)}
                            className="flex min-h-[124px] flex-col items-center justify-center rounded-xl bg-[#3b82f6] px-2 py-3 text-center text-[14px] font-semibold leading-5 text-[#ffffff] shadow-[0_10px_18px_rgba(59,130,246,0.20)] disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            Boost
                            <br />
                            Score
                        </button>
                    </div>
                </section>

                <section className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <MentorRecommendationCardWeb
                        isDark={isDark}
                        tone="green"
                        eyebrow="Suggested by AI"
                        title="New Coverage"
                        topics={mentorData.newCoverage.list}
                        questionCount={mentorData.newCoverage.totalQuestions}
                        secondaryCount={mentorData.newCoverage.unlockedTopics}
                        secondaryLabel="New Topics Unlocked"
                        cta="Start New Topics"
                        onClick={() => discoveryCard.payload && onStart(discoveryCard.payload)}
                        disabled={busy || !discoveryCard.payload}
                        hasEmptyState={!mentorData.newCoverage.list.length}
                        emptyTitle={!mentorData.newCoverage.list.length ? 'No new topics right now' : undefined}
                        emptyText={!mentorData.newCoverage.list.length ? 'You are well covered for the moment. Check back after more activity.' : undefined}
                    />
                    <MentorRecommendationCardWeb
                        isDark={isDark}
                        tone="orange"
                        eyebrow="Suggested by AI"
                        title="Coverage Gap"
                        hasEmptyState={mentorData.coverageGap.hasGap === false}
                        emptyTitle={mentorData.coverageGap.title}
                        emptyText={mentorData.coverageGap.subtitle}
                        topics={coverageTopics}
                        questionCount={mentorData.coverageGap.totalQuestions}
                        secondaryCount={mentorData.coverageGap.topicsToReview}
                        secondaryLabel="Topics to Review"
                        cta={showCoverageGapSuccess ? 'No Gaps Yet' : 'Review Gaps'}
                        onClick={() => coverageCard.payload && onStart(coverageCard.payload)}
                        disabled={busy || !coverageCard.payload || showCoverageGapSuccess}
                    />
                </section>

                <section>
                    <h3 className={clsx('mb-4 text-[20px] font-bold text-[#1e293b]', isDark && 'text-white')}>Improve by Subject</h3>
                    <div className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3">
                        {orderedSubjectCards.map((card) => (
                            <MentorSubjectCardWeb
                                key={card.subject_id || card.title}
                                card={card}
                                isDark={isDark}
                                busy={busy}
                                onOpen={() => openSubjectDetail(card)}
                            />
                        ))}
                    </div>
                </section>
                </div>
                {mentorLocked && diagnosticCard ? (
                    <div className="absolute inset-x-4 top-28 z-20 flex justify-center sm:inset-x-5">
                        <div className="w-full max-w-[430px] rounded-[28px] border border-[#e2e8f0] bg-white/95 p-5 shadow-[0_20px_40px_rgba(15,23,42,0.16)] backdrop-blur">
                            <div className="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-[#ede9fe] text-[#311a8b]">
                                <Lock className="h-6 w-6" />
                            </div>
                            <h3 className="mt-4 text-center text-[22px] font-bold text-[#1e293b]">{mentorLock.title || 'Take Diagnostic Mock'}</h3>
                            <p className="mt-2 text-center text-[14px] leading-6 text-[#64748b]">
                                {mentorLock.subtitle || 'Mentor unlocks after your diagnostic baseline. Finish all 40 questions to activate weak-topic guidance.'}
                            </p>
                            <div className="mt-4 rounded-2xl border border-[#dbe4f0] bg-[#f8fafc] p-4">
                                <div className="flex items-center justify-between gap-3">
                                    <div>
                                        <p className="text-[16px] font-semibold text-[#1e293b]">{diagnosticCard.title}</p>
                                        <p className="mt-1 text-[13px] text-[#64748b]">{diagnosticCard.meta}</p>
                                    </div>
                                    <span className="rounded-full bg-[#fff0db] px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.14em] text-[#ef8d00]">
                                        Unlock Mentor
                                    </span>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => onStartDiagnostic?.()}
                                className="mt-5 inline-flex min-h-12 w-full items-center justify-center gap-3 rounded-xl bg-[#311a8b] px-4 py-3 text-[14px] font-semibold text-white shadow-[0_10px_18px_rgba(49,26,139,0.20)] transition hover:bg-[#27146f]"
                            >
                                <ClipboardCheck className="h-5 w-5" />
                                {mentorLock.cta || diagnosticCard.cta_label || 'Start Diagnostic'}
                            </button>
                        </div>
                    </div>
                ) : null}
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

function MentorGoalBadgeWeb() {
    return (
        <div className="relative flex h-14 w-14 items-center justify-center rounded-full bg-[#eff6ff]">
            <div className="absolute h-9 w-9 rounded-full border-[3px] border-[#3b82f6]" />
            <div className="absolute h-6 w-6 rounded-full border-[3px] border-[#93c5fd]" />
            <div className="absolute h-2.5 w-2.5 rounded-full bg-[#3b82f6]" />
            <div className="absolute right-[10px] top-[10px] h-6 w-[3px] rounded-full bg-[#3b82f6] rotate-[-38deg]" />
            <div className="absolute right-[7px] top-[8px] h-0 w-0 border-y-[6px] border-l-[9px] border-y-transparent border-l-[#3b82f6] rotate-[-38deg]" />
        </div>
    );
}

function MentorTargetArtWeb() {
    return (
        <div className="relative h-[150px] w-[150px] shrink-0 origin-top-right scale-[0.72] sm:h-[170px] sm:w-[170px] sm:scale-[0.84] lg:h-[210px] lg:w-[320px] lg:scale-100">
            <div className="absolute bottom-5 right-10 h-4 w-36 rounded-full bg-[#d8ccff]/60 blur-[5px]" />
            <div className="absolute right-4 top-4 h-[144px] w-[144px] rounded-full border-[18px] border-[#311a8b]" />
            <div className="absolute right-[26px] top-[26px] h-[100px] w-[100px] rounded-full border-[14px] border-[#7c3aed]" />
            <div className="absolute right-[52px] top-[52px] h-[48px] w-[48px] rounded-full border-[11px] border-[#311a8b]" />
            <div className="absolute right-[74px] top-[74px] h-4 w-4 rounded-full bg-[#311a8b]" />
            <div className="absolute right-[55px] top-[18px] h-[90px] w-[5px] rounded-full bg-[#241060] rotate-[-48deg]" />
            <div className="absolute right-[22px] top-[1px] h-0 w-0 border-y-[10px] border-l-[18px] border-y-transparent border-l-[#241060] rotate-[-48deg]" />
            <div className="absolute right-[81px] top-[34px] h-0 w-0 border-b-[9px] border-r-[14px] border-b-transparent border-r-[#241060] rotate-[-48deg]" />
            <div className="absolute right-[64px] top-[48px] h-0 w-0 border-t-[9px] border-r-[14px] border-t-transparent border-r-[#241060] rotate-[-48deg]" />
            <div className="absolute left-[106px] top-[64px] h-[92px] w-[68px] rounded-[18px] border-[4px] border-[#7c3aed] bg-white shadow-[0_12px_20px_rgba(93,73,235,0.18)]">
                <div className="absolute -top-3 left-4 h-5 w-10 rounded-md bg-[#a997ff]" />
                <div className="space-y-3 px-4 py-5">
                    <div className="flex items-center gap-2">
                        <span className="h-2 w-2 rounded-full bg-[#311a8b]" />
                        <span className="h-1.5 w-7 rounded-full bg-[#311a8b]" />
                    </div>
                    <div className="flex items-center gap-2">
                        <span className="h-2 w-2 rounded-full bg-[#7c3aed]" />
                        <span className="h-1.5 w-6 rounded-full bg-[#d7d9ef]" />
                    </div>
                    <div className="flex items-center gap-2">
                        <span className="h-2 w-2 rounded-full bg-[#c6c9e6]" />
                        <span className="h-1.5 w-5 rounded-full bg-[#d7d9ef]" />
                    </div>
                </div>
            </div>
        </div>
    );
}

function MentorMetricTileWeb({ isDark, icon: Icon, label, value }) {
    return (
        <div className={clsx('flex min-h-[124px] flex-col items-center justify-center rounded-xl border px-2 py-3 text-center', isDark ? 'border-white/10 bg-slate-800/80' : 'border-[#e2e8f0] bg-white')}>
            <div className={clsx('mb-3 flex h-11 w-11 items-center justify-center rounded-full', isDark ? 'bg-blue-500/15 text-blue-200' : 'bg-[#eff6ff] text-[#1666ff]')}>
                <Icon className="h-5 w-5" />
            </div>
            <div className={clsx('min-h-9 text-[12px] font-medium leading-4', isDark ? 'text-slate-300' : 'text-[#64748b]')}>{label}</div>
            <div className={clsx('mt-1.5 text-[24px] font-bold', isDark ? 'text-white' : 'text-[#1e293b]')}>{value}</div>
        </div>
    );
}

function MentorRecommendationCardWeb({ isDark, tone, eyebrow, title, topics, questionCount, secondaryCount, secondaryLabel, cta, onClick, disabled, emptyTitle, emptyText, hasEmptyState }) {
    const isGreen = tone === 'green';
    const accentColor = isGreen ? '#0D9F45' : '#FF9800';
    const accentBg = isGreen ? (isDark ? 'bg-emerald-500/15 text-emerald-200' : 'bg-[#e7f8ee] text-[#0d9f45]') : (isDark ? 'bg-orange-500/15 text-orange-200' : 'bg-[#fff0db] text-[#ff9800]');
    const borderTone = isDark ? 'border-white/10 bg-slate-900' : 'border-[#dbe4f0] bg-white';
    const badgeTone = isGreen ? (isDark ? 'bg-emerald-500/10 text-emerald-200' : 'bg-[#effcf4] text-[#0d9f45]') : (isDark ? 'bg-orange-500/10 text-orange-200' : 'bg-[#fff6e8] text-[#f08c00]');

    return (
        <article className={clsx('flex min-h-[388px] h-full flex-col rounded-[20px] border p-5 shadow-[0_8px_24px_rgba(15,23,42,0.04)]', borderTone)}>
            <div className={clsx('inline-flex w-fit items-center gap-1.5 rounded-[20px] px-3 py-2 text-[12px] font-semibold', badgeTone)}>
                <Sparkles className="h-3.5 w-3.5" />
                <span>{eyebrow}</span>
            </div>
            <div className="mt-4 flex items-center gap-3">
                <div className={clsx('flex h-14 w-14 items-center justify-center rounded-full text-2xl', accentBg)}>
                    {isGreen ? <Sparkles className="h-7 w-7" /> : <TrendingUp className="h-7 w-7" />}
                </div>
                <h3 className={clsx('text-[18px] font-bold leading-tight', isDark ? 'text-white' : 'text-[#1e293b]')}>{title}</h3>
            </div>

            {hasEmptyState ? (
                <div className="relative flex flex-1 flex-col items-center justify-center px-4 text-center">
                    <span className="absolute left-[18%] top-[36%] h-2.5 w-2.5 rounded-full bg-[#bfe9cb]" />
                    <span className="absolute right-[18%] top-[36%] h-2.5 w-2.5 rounded-full bg-[#bfe9cb]" />
                    <span className="absolute left-[21%] top-[52%] h-2.5 w-2.5 rounded-full bg-[#bfe9cb]" />
                    <span className="absolute right-[21%] top-[52%] h-2.5 w-2.5 rounded-full bg-[#bfe9cb]" />
                    <div className={clsx('mb-5 flex h-28 w-28 items-center justify-center rounded-full border-4', isDark ? 'border-emerald-400/30 bg-emerald-500/10 text-emerald-300' : 'border-[#10a247] bg-[#ecfff3] text-[#10a247]')}>
                        <Check className="h-12 w-12 stroke-[3]" />
                    </div>
                    <p className={clsx('text-[18px] font-bold', isDark ? 'text-emerald-300' : 'text-[#10a247]')}>{emptyTitle}</p>
                    <p className={clsx('mt-2 text-[14px] leading-6', isDark ? 'text-slate-300' : 'text-[#64748b]')}>{emptyText}</p>
                </div>
            ) : (
                <>
                    <div className="mt-4 space-y-3">
                        {topics.map((topic) => (
                            <div key={topic} className="flex items-start gap-3">
                                <span className="mt-[9px] h-2.5 w-2.5 rounded-full" style={{ backgroundColor: accentColor }} />
                                <span className={clsx('text-[14px] leading-6', isDark ? 'text-slate-200' : 'text-[#1e293b]')}>{topic}</span>
                            </div>
                        ))}
                    </div>
                    <div className={clsx('my-4 h-px', isDark ? 'bg-white/10' : 'bg-[#e9edf5]')} />
                    <div className={clsx('space-y-2.5 text-[14px]', isDark ? 'text-slate-200' : 'text-[#1e293b]')}>
                        <div className="flex items-center gap-2">
                            <HelpCircle className="h-4 w-4" style={{ color: accentColor }} />
                            <span>{questionCount} Questions</span>
                        </div>
                        <div className="flex items-center gap-2">
                            <ClipboardList className="h-4 w-4" style={{ color: accentColor }} />
                            <span>{secondaryCount} {secondaryLabel}</span>
                        </div>
                    </div>
                </>
            )}

            <button
                type="button"
                disabled={disabled}
                onClick={onClick}
                aria-label={cta}
                className={clsx(
                    'mt-auto min-h-12 w-full rounded-xl px-4 py-3 text-[14px] font-semibold transition',
                    disabled
                        ? 'cursor-not-allowed bg-[#d7d8df] text-[#717789]'
                        : isGreen
                            ? 'bg-[#04903b] text-white'
                            : 'bg-[#0f63f6] text-white'
                )}
            >
                <span style={{ color: disabled ? '#717789' : '#ffffff' }}>{cta}</span>
            </button>
        </article>
    );
}

function MentorSubjectCardWeb({ card, isDark, busy, onOpen }) {
    const visual = mentorSubjectVisual(card.title);
    const trendTone = card.trendDirection === 'down'
        ? (isDark ? 'border-rose-400/20 bg-rose-500/10 text-rose-200' : 'border-rose-200 bg-rose-50 text-rose-600')
        : card.trendDirection === 'up'
            ? (isDark ? 'border-emerald-400/20 bg-emerald-500/10 text-emerald-200' : 'border-emerald-200 bg-emerald-50 text-emerald-600')
            : (isDark ? 'border-slate-400/20 bg-slate-500/10 text-slate-200' : 'border-slate-200 bg-slate-50 text-slate-600');

    return (
        <article
            role="button"
            tabIndex={0}
            onClick={onOpen}
            onKeyDown={(event) => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    onOpen();
                }
            }}
            className={clsx('flex min-h-[154px] cursor-pointer flex-col rounded-[20px] border p-4 shadow-[0_8px_24px_rgba(15,23,42,0.04)] transition hover:shadow-[0_12px_28px_rgba(15,23,42,0.08)]', isDark ? 'border-white/10 bg-slate-900' : 'border-[#dbe4f0] bg-white')}
        >
            <div className="flex items-start gap-4">
                <div className={clsx('flex h-16 w-16 shrink-0 items-center justify-center rounded-full text-xl font-black', visual.iconBg)}>
                    <MentorSubjectGlyphWeb title={card.title} />
                </div>
                <div className="min-w-0 flex-1">
                    <h4 className={clsx('pt-1 text-[16px] font-semibold leading-6', isDark ? 'text-white' : 'text-[#1e293b]')}>{card.title}</h4>
                    <div className="mt-2 flex flex-wrap gap-2">
                        <span className={clsx('inline-flex items-center rounded-full border px-2.5 py-1 text-[11px] font-semibold', isDark ? 'border-white/10 bg-white/5 text-slate-100' : 'border-[#dbe4f0] bg-[#f8fafc] text-[#334155]')}>
                            {card.readiness}% Ready
                        </span>
                        <span className={clsx('inline-flex items-center rounded-full border px-2.5 py-1 text-[11px] font-semibold', trendTone)}>
                            {card.trendLabel}
                        </span>
                    </div>
                    <p className={clsx('mt-2 text-[12px] leading-5', isDark ? 'text-slate-400' : 'text-[#64748b]')}>
                        Study time: {card.studyTime}
                    </p>
                </div>
            </div>
            <div className="mt-auto pt-4">
                <button
                    type="button"
                    disabled={busy}
                    onClick={(event) => {
                        event.stopPropagation();
                        onOpen();
                    }}
                    aria-label={`Practice ${card.title}`}
                    className={clsx('inline-flex min-h-11 rounded-full border bg-transparent px-4 text-[14px] font-semibold transition', visual.buttonTone)}
                >
                    Practice
                </button>
            </div>
        </article>
    );
}

function MentorSubjectGlyphWeb({ title }) {
    const normalized = String(title || '').toLowerCase();

    if (normalized.includes('haryana')) {
        return (
            <svg viewBox="0 0 64 64" className="h-8 w-8" aria-hidden="true" fill="currentColor">
                <path d="M20 9c5 2 8 0 14 3 3 2 5 6 9 9 4 4 8 5 8 11 0 4-4 6-4 11 0 6 3 8-1 11-5 4-10-1-15-1-4 0-7 2-11 0-4-3-2-7-4-10-3-4-9-4-8-10 0-6 6-8 8-13 2-4-1-9 4-11z" />
            </svg>
        );
    }
    if (normalized.includes('awareness')) {
        return (
            <svg viewBox="0 0 64 64" className="h-8 w-8" aria-hidden="true" fill="none" stroke="currentColor" strokeWidth="3.5">
                <circle cx="32" cy="32" r="22" />
                <path d="M10 32h44M32 10c7 6 11 14 11 22s-4 16-11 22c-7-6-11-14-11-22s4-16 11-22zm-16-8c6 4 10 11 10 30s-4 26-10 30m32-60c-6 4-10 11-10 30s4 26 10 30" />
            </svg>
        );
    }
    if (normalized.includes('math')) {
        return (
            <svg viewBox="0 0 64 64" className="h-8 w-8" aria-hidden="true" fill="none" stroke="currentColor" strokeWidth="4" strokeLinecap="round">
                <path d="M18 18l10 10m0-10L18 28" />
                <path d="M40 18h12" />
                <path d="M46 12v12" />
                <path d="M40 42h12" />
                <path d="M42 50h8" />
            </svg>
        );
    }
    if (normalized.includes('reason')) {
        return (
            <svg viewBox="0 0 64 64" className="h-8 w-8" aria-hidden="true" fill="none" stroke="currentColor" strokeWidth="3.5" strokeLinecap="round" strokeLinejoin="round">
                <path d="M30 10c-9 0-16 7-16 16 0 7 4 11 7 14 1 1 2 3 2 5v3h16v-4c0-2 1-3 3-5 4-3 8-7 8-14 0-9-7-16-16-16h-4z" />
                <path d="M27 52h11M26 57h13" />
                <path d="M27 26h10M32 21v10" />
            </svg>
        );
    }
    if (normalized.includes('english')) return <span className="text-[0.88rem] font-black tracking-[0.02em]">ABC</span>;
    if (normalized.includes('hindi')) return <span className="text-[1.15rem] font-black">अ</span>;

    return <BookOpen className="h-6 w-6" />;
}

function mentorQuestionCount(payload, meta, fallback = 0) {
    const direct = Number(payload?.question_count || payload?.question_ids?.length || 0);
    if (direct > 0) return direct;

    const matched = String(meta || '').match(/(\d+)/);
    return matched ? Number(matched[1]) : fallback;
}

function mentorTopicPreview(payload, mode) {
    if (!payload) return [];
    if (mode === 'discovery') {
        return payload?.discovery?.topic_preview || payload?.discovery?.topics?.map((item) => item.topic_name).filter(Boolean) || [];
    }

    if (mode === 'coverage_gap') {
        return payload?.coverage_gap?.topic_preview || payload?.coverage_gap?.topics?.map((item) => item.topic_name).filter(Boolean) || [];
    }

    return [];
}

function mentorOrderSubjectCards(cards) {
    const order = ['haryana gk', 'general awareness', 'general science', 'mathematics', 'reasoning', 'english', 'hindi'];
    const lookup = new Map((cards || []).map((card) => [String(card.title || '').toLowerCase(), card]));

    return order.map((title) => lookup.get(title)).filter(Boolean);
}

function buildMentorDisplaySubjectCards(cards = []) {
    const filtered = (cards || []).filter((card) => String(card?.title || '').trim());
    const ordered = mentorOrderSubjectCards(filtered);
    const used = new Set(ordered.map((card) => `${card?.subject_id || card?.title || ''}`));
    const remaining = filtered.filter((card) => !used.has(`${card?.subject_id || card?.title || ''}`));

    return [...ordered, ...remaining];
}

function mentorSubjectVisual(title) {
    const normalized = String(title || '').toLowerCase();

    if (normalized.includes('haryana')) {
        return {
            iconBg: 'bg-[#e7f8ee] text-[#0d9f45]',
            buttonTone: 'border-[#66c28b] text-[#14964a]',
            emoji: '🗺️',
        };
    }
    if (normalized.includes('awareness') || normalized.includes('general')) {
        return {
            iconBg: 'bg-[#e9f1ff] text-[#1368ff]',
            buttonTone: 'border-[#7aa4ff] text-[#2b63ff]',
            emoji: '🌐',
        };
    }
    if (normalized.includes('math')) {
        return {
            iconBg: 'bg-[#f1eaff] text-[#7a43ff]',
            buttonTone: 'border-[#b196ff] text-[#7a43ff]',
            emoji: '➗',
        };
    }
    if (normalized.includes('reason')) {
        return {
            iconBg: 'bg-[#fff0de] text-[#ef8d00]',
            buttonTone: 'border-[#ffc16d] text-[#ef8d00]',
            emoji: '🧠',
        };
    }
    if (normalized.includes('english')) {
        return {
            iconBg: 'bg-[#e9f1ff] text-[#1368ff]',
            buttonTone: 'border-[#7aa4ff] text-[#2b63ff]',
            emoji: '🔤',
        };
    }
    if (normalized.includes('hindi')) {
        return {
            iconBg: 'bg-[#ffe9e9] text-[#e64141]',
            buttonTone: 'border-[#ffaaaa] text-[#e64141]',
            emoji: 'अ',
        };
    }
    if (normalized.includes('science')) {
        return {
            iconBg: 'bg-[#e9f1ff] text-[#1368ff]',
            buttonTone: 'border-[#7aa4ff] text-[#2b63ff]',
            emoji: '⚗️',
        };
    }

    return {
        iconBg: 'bg-[#e9f1ff] text-[#1368ff]',
        buttonTone: 'border-[#7aa4ff] text-[#2b63ff]',
        emoji: '📚',
    };
}

function SubjectMentorScreen({ detail, busy, onBack, onStart, branding = null }) {
    const progressOffset = 226.08 - ((detail.readiness || 58) / 100) * 226.08;
    const TrendIcon = detail.trendDirection === 'down'
        ? TrendingDown
        : detail.trendDirection === 'flat'
            ? Activity
            : TrendingUp;

    return (
        <div className="subject-mentor">
            <AppPageBannerWeb
                title={detail.title}
                subtitle="Improve this subject with AI guidance"
                icon={BookOpen}
                branding={branding}
            />

            <button type="button" onClick={onBack} className="subject-mentor__back">
                <ArrowLeft className="h-4 w-4" />
                <span>Back</span>
            </button>

            <div className="subject-mentor__insights">
                <article className="subject-mentor__insight">
                    <p className="subject-mentor__insight-title">Exam Readiness</p>
                    <div className="subject-mentor__insight-body">
                        <div className="subject-mentor__ring-wrap">
                            <svg className="subject-mentor__ring" viewBox="0 0 96 96" aria-hidden="true">
                                <circle className="subject-mentor__ring-track" cx="48" cy="48" r="36" />
                                <circle className="subject-mentor__ring-fill" cx="48" cy="48" r="36" strokeDasharray="226.08" strokeDashoffset={progressOffset} />
                            </svg>
                            <div className="subject-mentor__ring-label">{detail.readiness}%</div>
                        </div>
                        <div className="subject-mentor__insight-copy">
                            <p className="subject-mentor__subject-name">{detail.title}</p>
                            <p className="subject-mentor__insight-text">Based on recent performance</p>
                            <p className="subject-mentor__insight-meta">{detail.readinessMeta}</p>
                        </div>
                    </div>
                </article>

                <article className="subject-mentor__insight">
                    <p className="subject-mentor__insight-title">Subject Insights</p>
                    <div className="subject-mentor__stack">
                        <div className="subject-mentor__micro-card">
                            <div>
                                <p className="subject-mentor__micro-label">Performance Trend</p>
                                <span className="subject-mentor__micro-pill">
                                    {detail.trendLabel} <TrendIcon className="h-3 w-3 shrink-0" />
                                </span>
                            </div>
                            <svg className="subject-mentor__sparkline" viewBox="0 0 80 28" aria-hidden="true">
                                <path d="M4 18 C14 8, 24 8, 34 18 S54 28, 64 16 S72 4, 76 10" />
                            </svg>
                        </div>
                        <div className="subject-mentor__micro-card">
                            <div>
                                <p className="subject-mentor__micro-label">Total Study Time</p>
                                <p className="subject-mentor__micro-value">{detail.studyTime}</p>
                            </div>
                            <div className="subject-mentor__micro-icon subject-mentor__micro-icon--watch" aria-hidden="true">
                                <Clock3 className="h-4 w-4" />
                            </div>
                        </div>
                    </div>
                </article>
            </div>

            <article className="subject-mentor__hero">
                <div className="subject-mentor__hero-icon">
                    <Sparkles className="h-5 w-5" />
                </div>
                <div className="subject-mentor__hero-copy">
                    <h2 className="subject-mentor__hero-title">Recommended Practice</h2>
                    <p className="subject-mentor__hero-subtitle">Weak topic focus</p>
                    <p className="subject-mentor__hero-meta">{detail.heroMeta}</p>
                </div>
                <button
                    type="button"
                    disabled={busy}
                    onClick={() => detail.hero_payload && onStart(detail.hero_payload)}
                    className="subject-mentor__hero-button"
                >
                    Start Practice
                </button>
            </article>

            <article className="subject-mentor__action subject-mentor__action--coverage">
                <div className="subject-mentor__action-head">
                    <div>
                        <h3 className="subject-mentor__action-title">New Coverage</h3>
                        <p className="subject-mentor__action-desc">{detail.discovery_label || 'New or lightly covered topics'}</p>
                    </div>
                    <div className="subject-mentor__action-icon">
                        <Sparkles className="h-4 w-4" />
                    </div>
                </div>
                <div className="subject-mentor__action-meta">
                    <span>Suggested by AI</span>
                    <span>{detail.discovery_meta || 'Start new or lightly covered topics'}</span>
                </div>
                <p className="subject-mentor__action-note">{detail.discoverySystem || 'Start with the topics you have not covered enough yet.'}</p>
                <button
                    type="button"
                    disabled={busy || !detail.discovery_payload}
                    onClick={() => detail.discovery_payload && onStart(detail.discovery_payload)}
                    className="subject-mentor__action-button subject-mentor__action-button--coverage"
                >
                    Start New Topics
                </button>
            </article>

            <article className="subject-mentor__action subject-mentor__action--coverage">
                <div className="subject-mentor__action-head">
                    <div>
                        <h3 className="subject-mentor__action-title">Coverage Gap</h3>
                        <p className="subject-mentor__action-desc">{detail.coverage_label || 'Mixed forgotten topics'}</p>
                    </div>
                    <div className="subject-mentor__action-icon">
                        <CircleAlert className="h-4 w-4" />
                    </div>
                </div>
                <div className="subject-mentor__action-meta">
                    <span>Suggested by AI</span>
                    <span>{detail.coverage_meta || 'Why this?'}</span>
                </div>
                <p className="subject-mentor__action-note">{detail.coverageSystem}</p>
                <button
                    type="button"
                    disabled={busy || !detail.coverage_payload}
                    onClick={() => detail.coverage_payload && onStart(detail.coverage_payload)}
                    className="subject-mentor__action-button subject-mentor__action-button--coverage"
                >
                    Review Now
                </button>
            </article>

            <article className="subject-mentor__action subject-mentor__action--improvement">
                <div className="subject-mentor__action-head">
                    <div>
                        <h3 className="subject-mentor__action-title">Full Improvement</h3>
                        <p className="subject-mentor__action-desc">{detail.fullMeta}</p>
                    </div>
                    <div className="subject-mentor__action-icon">
                        <TrendingUp className="h-4 w-4" />
                    </div>
                </div>
                <div className="subject-mentor__action-meta">
                    <span>Suggested by AI</span>
                    <span>Why this?</span>
                </div>
                <p className="subject-mentor__action-note">Mix of weak and forgotten topics</p>
                <button
                    type="button"
                    disabled={busy}
                    onClick={() => detail.improvement_payload && onStart(detail.improvement_payload)}
                    className="subject-mentor__action-button subject-mentor__action-button--improvement"
                >
                    Start Practice
                </button>
            </article>
        </div>
    );
}

function MockPage({ bootstrap, busy, onStart, onResumeMock, onOpenSubmittedAttempt, onStartPractice, onOpenUpgrade, onReattemptMock }) {
    const location = useLocation();
    const navigate = useNavigate();
    const [searchTerm, setSearchTerm] = useState('');
    const [mockView, setMockView] = useState('overview');
    const [subjectFilter, setSubjectFilter] = useState('All');
    const [topicFilter, setTopicFilter] = useState('All');
    const [toast, setToast] = useState('');
    const mockUi = bootstrap.ui?.mock_center || {};
    const freeModeExperience = bootstrap.ui?.free_mode_experience || {};
    const freeModeEnabled = Boolean(freeModeExperience?.enabled);
    const freeMockExperience = freeModeExperience?.mock || {};
    const fullMocks = mockUi.full_mocks || [];
    const previousAttempts = mockUi.previous_attempts || [];
    const subjectGroups = mockUi.subject_groups || {};
    const topicGroups = mockUi.topic_groups || {};
    const pyqMocks = mockUi.pyq_mocks || [];
    const mockTypeOptions = [
        { id: 'full', label: 'Full Mock', subtitle: '100 Qs | 90 mins', icon: ClipboardCheck },
        { id: 'subject', label: 'Subject', subtitle: '30 Qs | 25 mins', icon: BookOpen },
        { id: 'topic', label: 'Topic', subtitle: '10 Qs | 8 mins', icon: Layers3 },
        { id: 'pyq', label: 'PYQ', subtitle: 'Previous year Qs', icon: History },
    ];

    useEffect(() => {
        if (!toast) return undefined;

        const timeout = window.setTimeout(() => setToast(''), 2000);
        return () => window.clearTimeout(timeout);
    }, [toast]);

    useEffect(() => {
        const params = new URLSearchParams(location.search);
        const view = params.get('view');
        if (['full', 'subject', 'topic', 'pyq'].includes(view)) {
            setMockView(view);
            return;
        }
        setMockView('overview');
    }, [location.search]);

    const isSubscreen = mockView !== 'overview';
    const lockedMockViews = freeMockExperience?.locked_views || [];
    const isLockedFreeView = freeModeEnabled && lockedMockViews.includes(mockView);
    const showSoonToast = () => setToast('Test attempt will be available soon');
    const showFreeModeLock = () => setToast(freeMockExperience.locked_message || 'This test type is locked in free mode.');
    const handleMockItemAction = (item, action = null) => {
        if (!item) {
            showSoonToast();
            return;
        }

        if (item.action_type === 'resume_mock' && item.payload?.attempt_id) {
            onResumeMock(item.payload.attempt_id);
            return;
        }

        if (item.action_type === 'mock' && item.payload?.mock_id) {
            onStart(item);
            return;
        }

        if (item.action_type === 'submitted_mock' && item.payload?.submitted_attempt_id) {
            if (action === 'reattempt') {
                onReattemptMock?.(item);
                return;
            }

            onOpenSubmittedAttempt(action === 'explanation' ? 'explanation' : 'result', item.payload.submitted_attempt_id);
            return;
        }

        if (item.action_type === 'practice' && item.payload) {
            onStartPractice(item.payload);
            return;
        }

        showSoonToast();
    };

    return (
        <div className="mock-screen relative space-y-4 pb-20">
            <AppPageBannerWeb
                title="Mock Center"
                subtitle={isSubscreen ? getMockViewLabel(mockView) : 'Pick the right test and attempt.'}
                subtitleLines={1}
                icon={ClipboardCheck}
                branding={bootstrap.platform?.branding || null}
            />

            {freeModeEnabled ? (
                <div className="mx-4 rounded-[24px] border border-[#dbe4f0] bg-white p-5 shadow-[0_10px_28px_rgba(15,23,42,0.06)]">
                    <p className="text-[11px] font-semibold uppercase tracking-[0.2em] text-[#2563eb]">Free Mode</p>
                    <h3 className="mt-2 text-[22px] font-bold text-[#1e293b]">{freeMockExperience.title || '1 weekly full mock stays active'}</h3>
                    <p className="mt-2 text-[14px] leading-6 text-[#64748b]">{freeMockExperience.subtitle}</p>
                    <div className="mt-4 flex flex-wrap gap-2">
                        <span className="rounded-full bg-[#eff6ff] px-3 py-1.5 text-[11px] font-semibold text-[#2563eb]">
                            {freeMockExperience.limit_note || '1 weekly full mock available'}
                        </span>
                        <button
                            type="button"
                            onClick={() => onOpenUpgrade?.(freeModeExperience.upgrade_notice)}
                            className="rounded-full border border-[#dbe4f0] bg-white px-3 py-1.5 text-[11px] font-semibold text-[#1e293b] transition duration-150 active:scale-[0.98]"
                        >
                            {freeMockExperience.upgrade_cta?.label || 'Manage Plan'}
                        </button>
                    </div>
                </div>
            ) : null}

            <div className="mock-search-row">
                {isSubscreen && (
                    <button
                        type="button"
                        onClick={() => {
                            setSearchTerm('');
                            navigate('/mock');
                        }}
                        className="mock-back-button"
                    >
                        <ChevronLeft className="h-4 w-4" />
                        <span>Back</span>
                    </button>
                )}
                <div className="mock-search-wrap">
                    <input
                        type="text"
                        placeholder="Search Tests..."
                        value={searchTerm}
                        onChange={(event) => setSearchTerm(event.target.value)}
                        className="mock-search-input"
                    />
                    <Search className="mock-search-icon" />
                </div>
            </div>

            {!isSubscreen && (
                <>
                    <div className="mock-live-card">
                        <div className="mock-live-card__head">
                            <h3 className="mock-live-card__title">{fullMocks[0]?.title || 'Mock Library'}</h3>
                            <span className="mock-live-card__badge">
                                {fullMocks[0]?.action_type === 'resume_mock' ? 'PAUSED' : fullMocks.length > 0 ? 'READY' : 'BUILDING'}
                            </span>
                        </div>
                        <p className="mock-live-card__meta">{fullMocks[0]?.meta || 'Active mocks from your admin library will appear here.'}</p>
                        <p className="mock-live-card__small">{fullMocks[0]?.difficulty ? `${fullMocks[0].difficulty} difficulty` : 'Real exam data is now wired here.'}</p>
                        <p className="mock-live-card__small">{fullMocks[0]?.action_type === 'resume_mock' ? 'Resume your saved mock attempt from where you paused.' : fullMocks[0]?.action_type === 'mock' ? 'Start a real mock attempt from the live library.' : 'Publish mocks from admin to activate this section.'}</p>
                        {fullMocks[0]?.action_type === 'resume_mock' && (
                            <div className="mock-live-card__status">
                                Paused • Resume Test
                            </div>
                        )}
                        {fullMocks[0]?.action_type === 'submitted_mock' ? (
                            <div className="mt-4 space-y-2">
                                <button
                                    type="button"
                                    onClick={() => handleMockItemAction(fullMocks[0], 'reattempt')}
                                    className="mock-live-card__primary"
                                >
                                    Reattempt
                                </button>
                                <div className="grid grid-cols-2 gap-2">
                                    <button type="button" onClick={() => handleMockItemAction(fullMocks[0], 'result')} className="mock-live-card__secondary">Analyse Result</button>
                                    <button type="button" onClick={() => handleMockItemAction(fullMocks[0], 'explanation')} className="mock-live-card__secondary mock-live-card__secondary--soft">Explanation</button>
                                </div>
                            </div>
                        ) : (
                            <button
                                type="button"
                                onClick={() => handleMockItemAction(fullMocks[0])}
                                className="mock-live-card__primary"
                            >
                                {fullMocks[0]?.cta_label || (fullMocks[0]?.action_type === 'resume_mock' ? 'Resume Test' : fullMocks[0]?.action_type === 'mock' ? 'Start Mock' : 'Open Library')}
                            </button>
                        )}
                    </div>

                    <div className="mock-type-grid">
                        {mockTypeOptions.map(({ id, label, subtitle, icon: Icon }) => (
                            <button
                                key={id}
                                type="button"
                                onClick={() => {
                                    if (freeModeEnabled && id !== (freeMockExperience.allowed_view || 'full')) {
                                        showFreeModeLock();
                                        return;
                                    }
                                    setSearchTerm('');
                                    navigate(`/mock?view=${id}`);
                                }}
                                className={clsx('mock-type-card', freeModeEnabled && id !== (freeMockExperience.allowed_view || 'full') && 'opacity-70')}
                            >
                                <Icon className="mb-2 h-5 w-5 text-[#7c3aed]" />
                                <p className="mock-type-card__title">{label}</p>
                                <p className="mock-type-card__subtitle">
                                    {freeModeEnabled && id !== (freeMockExperience.allowed_view || 'full')
                                        ? 'Premium only in Free Mode'
                                        : subtitle}
                                </p>
                            </button>
                        ))}
                    </div>

                    <div className="pt-3">
                        <div className="mb-3 flex items-center justify-between gap-3">
                            <h3 className="text-base font-semibold text-[#1e293b]">Previous Attempts</h3>
                            <button
                                type="button"
                                onClick={showSoonToast}
                                className="rounded-full border border-[#dbe4f0] bg-white px-3 py-1.5 text-xs font-semibold text-[#1e293b] transition duration-100 active:scale-[0.97] active:opacity-90"
                            >
                                AI Analysis
                            </button>
                        </div>
                        <div className="space-y-2.5">
                            {previousAttempts.length === 0 && (
                                <div className="rounded-xl border border-dashed border-[#dbe4f0] bg-white px-4 py-5 text-sm text-[#64748b]">
                                    No mock attempts yet. Start your first real mock from the library below.
                                </div>
                            )}
                            {previousAttempts.map((attempt) => (
                                <button
                                    type="button"
                                    key={attempt.id || attempt.title}
                                    onClick={() => handleMockItemAction(attempt)}
                                    className="flex w-full items-center justify-between rounded-xl border border-[#dbe4f0] bg-white px-3 py-3 text-left shadow-[0_8px_24px_rgba(15,23,42,0.04)] transition duration-100 active:scale-[0.97] active:opacity-90"
                                >
                                    <div className="flex items-center gap-2.5">
                                        <div className="flex h-9 w-9 items-center justify-center rounded-lg border border-[#dbe4f0] bg-[#f8fafc]">
                                            <ClipboardCheck className="h-4 w-4 text-[#1e293b]" />
                                        </div>
                                        <div className="flex flex-col">
                                            <span className="text-sm font-semibold text-[#1e293b]">{attempt.title}</span>
                                            <span className="text-xs text-[#64748b]">{attempt.date}</span>
                                        </div>
                                    </div>
                                    <div className="flex flex-col items-end">
                                        <span className="text-sm font-semibold text-[#1e293b]">{attempt.score}</span>
                                        <span className="text-xs text-[#64748b]">{attempt.trend}</span>
                                    </div>
                                </button>
                            ))}
                        </div>
                    </div>
                </>
            )}

            {isSubscreen && (
                isLockedFreeView ? (
                    <div className="px-4">
                        <div className="rounded-[24px] border border-[#dbe4f0] bg-white p-6 text-center shadow-[0_10px_28px_rgba(15,23,42,0.06)]">
                            <div className="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-[#ede9fe] text-[#311a8b]">
                                <Lock className="h-6 w-6" />
                            </div>
                            <h3 className="mt-4 text-[22px] font-bold text-[#1e293b]">This test lane is locked in Free Mode</h3>
                            <p className="mt-2 text-[14px] leading-6 text-[#64748b]">
                                {freeMockExperience.locked_message || 'Subject, topic, and PYQ tests are locked in free mode. Upgrade to unlock them.'}
                            </p>
                            <div className="mt-5 flex flex-col gap-3 sm:flex-row sm:justify-center">
                                <button
                                    type="button"
                                    onClick={() => onOpenUpgrade?.(freeModeExperience.upgrade_notice)}
                                    className="rounded-xl bg-[#311a8b] px-5 py-3 text-[14px] font-semibold text-white transition duration-150 active:scale-[0.98]"
                                >
                                    {freeMockExperience.upgrade_cta?.label || 'Manage Plan'}
                                </button>
                                <button
                                    type="button"
                                    onClick={() => navigate('/mock?view=full')}
                                    className="rounded-xl border border-[#dbe4f0] bg-white px-5 py-3 text-[14px] font-semibold text-[#1e293b] transition duration-150 active:scale-[0.98]"
                                >
                                    Open Full Mock
                                </button>
                            </div>
                        </div>
                    </div>
                ) : (
                    <MockPageContent
                        mockView={mockView}
                        searchTerm={searchTerm}
                        subjectFilter={subjectFilter}
                        setSubjectFilter={setSubjectFilter}
                        topicFilter={topicFilter}
                        setTopicFilter={setTopicFilter}
                        fullMocks={fullMocks}
                        subjectGroups={subjectGroups}
                        topicGroups={topicGroups}
                        pyqMocks={pyqMocks}
                        onStart={handleMockItemAction}
                    />
                )
            )}

            {toast && (
                <div className="pointer-events-none fixed bottom-24 left-1/2 z-50 w-[calc(100%-2rem)] max-w-sm -translate-x-1/2">
                    <div className="rounded-2xl border border-white/10 bg-slate-950/90 px-4 py-3 text-center text-sm font-medium text-white shadow-2xl shadow-black/30 backdrop-blur">
                        {toast}
                    </div>
                </div>
            )}
        </div>
    );
}

function MockPageContent({ mockView, searchTerm, subjectFilter, setSubjectFilter, topicFilter, setTopicFilter, fullMocks, subjectGroups, topicGroups, pyqMocks, onStart }) {
    const query = searchTerm.trim().toLowerCase();
    const filterItems = (items) => items.filter((item) => !query || item.title.toLowerCase().includes(query));
    const subjectTabs = ['All', ...Object.keys(subjectGroups)];
    const topicTabs = ['All', ...Object.keys(topicGroups)];

    if (mockView === 'full') {
        return (
                <div className="full-mock-list px-4">
                    <div className="space-y-2.5">
                        {filterItems(fullMocks).map((item) => (
                            <MockActionCard key={item.title} item={item} onStart={onStart} />
                        ))}
                    </div>
                </div>
            );
        }

    if (mockView === 'subject') {
        return (
            <MockGroupedContent
                tabs={subjectTabs}
                groups={subjectGroups}
                selected={subjectFilter}
                onSelect={setSubjectFilter}
                query={query}
                onStart={onStart}
            />
        );
    }

    if (mockView === 'topic') {
        return (
            <MockGroupedContent
                tabs={topicTabs}
                groups={topicGroups}
                selected={topicFilter}
                onSelect={setTopicFilter}
                query={query}
                onStart={onStart}
            />
        );
    }

    return (
        <div className="px-4">
            <div className="space-y-2.5">
                {filterItems(pyqMocks).map((item) => (
                    <MockActionCard key={item.title} item={item} onStart={onStart} />
                ))}
            </div>
        </div>
    );
}

function MockGroupedContent({ tabs, groups, selected, onSelect, query, onStart }) {
    const renderedGroups = (selected === 'All' ? Object.entries(groups) : Object.entries(groups).filter(([group]) => group === selected))
        .map(([group, items]) => [group, items.filter((item) => !query || item.title.toLowerCase().includes(query))])
        .filter(([, items]) => items.length > 0);

    return (
        <div className="px-4">
            <div className="no-scrollbar flex gap-2 overflow-x-auto pb-1">
                {tabs.map((tab) => (
                    <button
                        type="button"
                        key={tab}
                        onClick={() => onSelect(tab)}
                        className={clsx(
                            'shrink-0 rounded-full border px-3 py-2 text-xs font-semibold transition duration-100 active:scale-[0.97] active:opacity-90',
                            selected === tab
                                ? 'border-[#cfe1fb] bg-[#dbeafe] text-[#1e293b]'
                                : 'border-[#dbe4f0] bg-white text-[#64748b]'
                        )}
                    >
                        {tab}
                    </button>
                ))}
            </div>

            <div className="mt-3 space-y-3">
                {renderedGroups.length ? renderedGroups.map(([group, items]) => (
                    <div key={group} className="space-y-2.5">
                        <h3 className="text-sm font-semibold text-[#1e293b]">{group}</h3>
                        <div className="space-y-2.5">
                            {items.map((item) => (
                                <MockActionCard key={`${group}-${item.title}`} item={item} onStart={onStart} />
                            ))}
                        </div>
                    </div>
                )) : (
                    <div className="rounded-3xl border border-dashed border-[#dbe4f0] bg-white px-4 py-6 text-sm text-[#64748b]">
                        No tests found for this search.
                    </div>
                )}
            </div>
        </div>
    );
}

function MockListCard({ item, onStart }) {
    const handleStart = () => onStart(item);
    const isPaused = item?.action_type === 'resume_mock' || item?.attempt_status === 'paused';

    return (
        <div
            role="button"
            tabIndex={0}
            onClick={handleStart}
            onKeyDown={(event) => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    handleStart();
                }
            }}
            className="w-full cursor-pointer rounded-[18px] border border-[#dbe4f0] bg-white p-[14px] text-left shadow-[0_8px_24px_rgba(15,23,42,0.04)] transition duration-100 focus:outline-none focus:ring-2 focus:ring-sky-500/20 active:scale-[0.97] active:opacity-90"
        >
            <p className="text-[15px] font-semibold text-[#1e293b]">{item.title}</p>
            <p className="mt-1.5 text-sm text-[#64748b]">{item.meta}</p>
            {item.difficulty ? <p className="mt-1 text-sm text-[#94a3b8]">{item.difficulty}</p> : null}
            {isPaused ? <div className="mt-2 inline-flex rounded-full border border-sky-200 bg-sky-50 px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.18em] text-sky-700">Paused • Resume Test</div> : null}
            <div className="mt-2.5 flex justify-end">
                <button
                    type="button"
                    onClick={(event) => {
                        event.stopPropagation();
                        handleStart();
                    }}
                    className="rounded-2xl bg-orange-500 px-4 py-2 text-sm font-semibold text-white transition duration-100 hover:bg-orange-400 active:scale-[0.97] active:brightness-110"
                >
                    {item.cta_label || (isPaused ? 'Resume Test' : 'Start Test')}
                </button>
            </div>
        </div>
    );
}

function MockActionCard({ item, onStart }) {
    const isDead = Boolean(item?.is_dead);
    const handleStart = (action = null) => onStart(item, action);
    const isPaused = item?.action_type === 'resume_mock' || item?.attempt_status === 'paused';
    const isCompleted = item?.action_type === 'submitted_mock' || item?.attempt_status === 'submitted';

    if (isDead) {
        return (
            <div className="mock-card w-full rounded-[14px] border border-dashed border-white/15 bg-white/5 p-[14px] text-left opacity-85">
                <div className="flex items-start justify-between gap-3">
                    <p className="text-[15px] font-semibold text-white">{item.title}</p>
                    <span className="inline-flex rounded-full border border-amber-300/30 bg-amber-400/12 px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.18em] text-amber-100">
                        {item.dead_badge || 'Soon'}
                    </span>
                </div>
                <p className="mt-1.5 text-sm text-slate-300">{item.meta}</p>
                {item.difficulty ? <p className="mt-1 text-sm text-slate-400">{item.difficulty}</p> : null}
                <div className="mt-3 grid grid-cols-2 gap-2">
                    <button
                        type="button"
                        disabled
                        className="w-full cursor-not-allowed rounded-2xl bg-slate-700/70 px-4 py-2.5 text-sm font-semibold text-slate-200 opacity-80"
                    >
                        {item.cta_label || 'Coming Soon'}
                    </button>
                    <button
                        type="button"
                        disabled
                        className="w-full cursor-not-allowed rounded-2xl border border-slate-600 bg-slate-900/50 px-4 py-2.5 text-sm font-semibold text-slate-300 opacity-80"
                    >
                        Preview Soon
                    </button>
                </div>
            </div>
        );
    }

    return (
        <div
            role="button"
            tabIndex={0}
            onClick={() => handleStart(isCompleted ? 'result' : null)}
            onKeyDown={(event) => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    handleStart(isCompleted ? 'result' : null);
                }
            }}
            className="mock-card w-full cursor-pointer rounded-[14px] p-[14px] text-left transition duration-100 hover:bg-white/8 focus:outline-none focus:ring-2 focus:ring-orange-500/30 active:scale-[0.97] active:opacity-90"
        >
            <p className="text-[15px] font-semibold text-white">{item.title}</p>
            <p className="mt-1.5 text-sm text-slate-300">{item.meta}</p>
            {item.difficulty ? <p className="mt-1 text-sm text-slate-400">{item.difficulty}</p> : null}
            {isPaused ? <div className="mt-2 inline-flex rounded-full border border-sky-300/30 bg-sky-400/12 px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.18em] text-sky-100">Paused • Resume Test</div> : null}
            {isCompleted ? (
                <div className="mt-3 space-y-2">
                    <button
                        type="button"
                        onClick={(event) => {
                            event.stopPropagation();
                            handleStart('reattempt');
                        }}
                        className="w-full rounded-2xl bg-[#0f63f6] px-4 py-2.5 text-sm font-semibold text-white transition duration-100 active:scale-[0.97]"
                    >
                        Reattempt
                    </button>
                    <div className="grid grid-cols-2 gap-2">
                        <button
                            type="button"
                            onClick={(event) => {
                                event.stopPropagation();
                                handleStart('result');
                            }}
                            className="rounded-2xl border px-3 py-2.5 text-sm font-semibold transition duration-100 active:scale-[0.97]"
                            style={{ borderColor: '#dbe4f0', background: '#f8fafc', color: '#1e293b' }}
                        >
                            Analyse Result
                        </button>
                        <button
                            type="button"
                            onClick={(event) => {
                                event.stopPropagation();
                                handleStart('explanation');
                            }}
                            className="rounded-2xl border px-3 py-2.5 text-sm font-semibold transition duration-100 active:scale-[0.97]"
                            style={{ borderColor: 'rgba(196,181,253,0.45)', background: '#f5f3ff', color: '#4c1d95' }}
                        >
                            Explanation
                        </button>
                    </div>
                </div>
            ) : (
                <div className="mt-2.5">
                    <button
                        type="button"
                        onClick={(event) => {
                            event.stopPropagation();
                            handleStart();
                        }}
                        className="w-full rounded-2xl bg-[#0f63f6] px-4 py-2.5 text-sm font-semibold text-white transition duration-100 active:scale-[0.97]"
                    >
                        {item.cta_label || (isPaused ? 'Resume Test' : 'Start Test')}
                    </button>
                </div>
            )}
        </div>
    );
}

function FullMockCard({ item, onStart }) {
    const handleStart = (action = null) => onStart(item, action);
    const isPaused = item?.action_type === 'resume_mock' || item?.attempt_status === 'paused';
    const isCompleted = item?.action_type === 'submitted_mock' || item?.attempt_status === 'submitted';
    const title = item?.title || 'FULL MOCK 01';
    const difficulty = item?.difficulty || 'Medium';
    const questionCount = Number(item?.question_count || 0);
    const duration = Number(item?.duration || 0);

    return (
        <div className="mock-card">
            <div className="mock-header">
                <div className="mock-title">{title}</div>
                <div className="mock-badge">{difficulty}</div>
            </div>
            <div className="mock-info">
                <div className="info-item">
                    <ClipboardList className="icon" />
                    <span>{questionCount} Questions</span>
                </div>
                <div className="divider"></div>
                <div className="info-item">
                    <Clock3 className="icon" />
                    <span>{duration} mins</span>
                </div>
            </div>
            <div className="mock-actions">
                {isCompleted ? (
                    <>
                        <button type="button" className="btn primary" onClick={() => handleStart('reattempt')}>Reattempt</button>
                        <button type="button" className="btn secondary" onClick={() => handleStart('result')}>Analyse Result</button>
                        <button type="button" className="btn secondary" onClick={() => handleStart('explanation')}>Explanation</button>
                    </>
                ) : (
                    <button type="button" className="btn primary" onClick={() => handleStart()}>{item?.cta_label || (isPaused ? 'Resume Test' : 'Start Test')}</button>
                )}
            </div>
        </div>
    );
}

function renderMentorMiniIcon(title) {
    const iconProps = { className: 'h-4 w-4' };

    if (String(title).toLowerCase().includes('coverage')) {
        return <CircleAlert {...iconProps} />;
    }

    return <Sparkles {...iconProps} />;
}

function renderMentorSubjectIcon(title) {
    const normalized = String(title).toLowerCase();

    if (normalized.includes('math')) return <Target className="h-3.5 w-3.5" />;
    if (normalized.includes('reason')) return <Brain className="h-3.5 w-3.5" />;
    if (normalized.includes('history')) return <History className="h-3.5 w-3.5" />;
    if (normalized.includes('polity')) return <ClipboardCheck className="h-3.5 w-3.5" />;
    if (normalized.includes('geography')) return <Layers3 className="h-3.5 w-3.5" />;
    if (normalized.includes('computer')) return <Gauge className="h-3.5 w-3.5" />;
    if (normalized.includes('economics')) return <Wallet className="h-3.5 w-3.5" />;
    if (normalized.includes('haryana')) return <Gift className="h-3.5 w-3.5" />;

    return <BookOpen className="h-3.5 w-3.5" />;
}

function AppPageBannerWeb({ title, subtitle, icon: Icon = Sparkles, rightContent = null, className = '', subtitleLines = 2, branding = null }) {
    const logoUrl = branding?.website_logo_url || branding?.app_logo_url || null;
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
                    <div className="app-page-banner__icon-wrap">
                        <Icon className="h-6 w-6" />
                    </div>
                )}
            </div>
        </section>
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

function RevisionPage({ bootstrap, busy, onStartRevision }) {
    const questionIds = bootstrap.revision_queue.map((item) => item.question_id);

    return (
        <div className="space-y-5">
            <AppPageBannerWeb
                title="Revision"
                subtitle="Revisit the questions that need another look."
                subtitleLines={1}
                icon={RefreshCcw}
                branding={bootstrap.platform?.branding || null}
            />

            <SectionCard title="Retention Engine" icon={RefreshCcw} actionLabel={busy ? 'Starting...' : 'Start Queue'} onAction={() => questionIds.length && onStartRevision(questionIds)}>
                <div className="grid grid-cols-2 gap-3">
                    <MetricMini label="Due Today" value={bootstrap.revision_queue.length} />
                    <MetricMini label="Readiness Hint" value={bootstrap.readiness.band} />
                    <MetricMini label="Completed" value={bootstrap.revision_queue.filter((item) => item.status === 'mastered').length} />
                    <MetricMini label="Queue Time" value={`${Math.max(5, bootstrap.revision_queue.length * 4)} min`} />
                </div>
            </SectionCard>

            <div className="grid grid-cols-2 gap-3">
                {revisionCategories.map(([label, key]) => (
                    <div key={key} className="rounded-[20px] border border-[#dbe4f0] bg-white p-4 shadow-[0_8px_24px_rgba(15,23,42,0.04)]">
                        <p className="text-sm font-semibold text-[#1e293b]">{label}</p>
                        <p className="mt-2 text-2xl font-semibold text-[#0f63f6]">{bootstrap.revision_queue.filter((item) => item.source === key || item.status === key).length}</p>
                    </div>
                ))}
            </div>

            <SectionCard title="Smart Revision Queue" icon={History}>
                <div className="space-y-3">
                    {bootstrap.revision_queue.map((item) => (
                        <div key={item.id} className="rounded-2xl border border-[#dbe4f0] bg-[#f8fafc] p-4">
                            <div className="flex items-center justify-between gap-3">
                                <div>
                                    <p className="text-sm font-semibold text-[#1e293b]">{item.subject} • {item.topic}</p>
                                    <p className="mt-1 text-xs text-[#64748b]">{labelize(item.source)} • {item.estimated_time}</p>
                                </div>
                                <span className="rounded-full bg-[#dbeafe] px-3 py-1 text-[10px] uppercase tracking-[0.2em] text-[#1d4ed8]">{item.due_at || 'Ready'}</span>
                            </div>
                        </div>
                    ))}
                </div>
            </SectionCard>
        </div>
    );
}

function CommunityPage({ community, bootstrap }) {
    const loadMoreRef = useRef(null);
    const composerImageRef = useRef(null);
    const replyImageRef = useRef(null);

    const filteredTags = useMemo(() => communityTagOptions.filter((tag) => tag.toLowerCase().includes(community.composer.tagSearch.trim().toLowerCase())), [community.composer.tagSearch]);

    useEffect(() => {
        if (!loadMoreRef.current || community.thread || !community.pagination.hasMore) {
            return undefined;
        }

        const observer = new IntersectionObserver((entries) => {
            if (entries[0]?.isIntersecting) {
                community.loadMore();
            }
        }, { rootMargin: '120px' });

        observer.observe(loadMoreRef.current);

        return () => observer.disconnect();
    }, [community, community.thread, community.pagination.hasMore, community.items.length]);

    useEffect(() => {
        if (community.thread?.doubt?.id) {
            community.openThread(community.thread.doubt.id, community.threadSort);
        }
    }, [community.threadSort]);

    const onComposerImageChange = (event) => {
        const file = event.target.files?.[0];
        if (!file) return;

        community.setComposer((current) => ({
            ...current,
            image: file,
            imagePreview: URL.createObjectURL(file),
        }));
    };

    const onReplyImageChange = (event) => {
        const file = event.target.files?.[0];
        if (!file) return;

        community.setReplyDraft((current) => ({
            ...current,
            image: file,
            imagePreview: URL.createObjectURL(file),
        }));
    };

    const toggleTag = (tag) => {
        community.setComposer((current) => ({
            ...current,
            tags: current.tags.includes(tag)
                ? current.tags.filter((item) => item !== tag)
                : [...current.tags, tag],
        }));
    };

    return (
        <div className="community-screen">
            <AppPageBannerWeb
                title="Community"
                subtitle="Ask doubt and keep track of discussions."
                subtitleLines={1}
                icon={UsersRound}
                className="mb-1"
                branding={bootstrap?.platform?.branding || null}
            />

            {community.thread && (
                <div className="community-backbar">
                    <button type="button" className="community-backbar__button" onClick={community.closeThread} aria-label="Back to community feed">
                        <ArrowLeft className="h-4 w-4" />
                        <span>Back</span>
                    </button>
                </div>
            )}

            {!community.thread && (
                <div className="community-filterbar" role="tablist" aria-label="Community filters">
                    {communityFilterOptions.map(([value, label]) => (
                        <button
                            key={value}
                            type="button"
                            className={clsx('community-filterbar__chip', community.filter === value && 'community-filterbar__chip--active')}
                            onClick={() => community.setFilter(value)}
                            aria-pressed={community.filter === value}
                        >
                            {label}
                        </button>
                    ))}
                </div>
            )}

            {!community.thread ? (
                <div className="community-feed">
                    {community.loading && (
                        <div className="community-skeletons">
                            {communitySkeletonItems.map((item) => (
                                <div key={item.id} className="community-skeleton-card" />
                            ))}
                        </div>
                    )}

                    {!community.loading && community.error && (
                        <div className="community-state">
                            <p className="community-state__title">Could not load doubts</p>
                            <p className="community-state__copy">{community.error}</p>
                            <button type="button" className="community-state__button" onClick={community.retry}>Retry</button>
                        </div>
                    )}

                    {!community.loading && !community.error && !community.items.length && (
                        <div className="community-state">
                            <UsersRound className="community-state__illustration" />
                            <p className="community-state__title">No doubts yet</p>
                            <p className="community-state__copy">Start the first thread from the plus button below.</p>
                        </div>
                    )}

                    {!community.loading && !community.error && community.items.map((doubt) => (
                        <CommunityDoubtCard
                            key={doubt.id}
                            doubt={doubt}
                            onOpen={() => community.openThread(doubt.id, community.threadSort)}
                            onUpvote={() => community.toggleUpvote({ doubtId: doubt.id })}
                        />
                    ))}

                    <div ref={loadMoreRef} className="community-feed__loader">
                        {community.loadingMore && <span className="community-feed__loading">Loading more...</span>}
                    </div>
                </div>
            ) : (
                <div className="community-thread">
                    <div className="community-thread__scroll">
                        {community.threadLoading ? (
                            <div className="community-skeleton-card community-skeleton-card--thread" />
                        ) : (
                            <>
                                <CommunityDoubtCard
                                    doubt={community.thread.doubt}
                                    expanded
                                    onUpvote={() => community.toggleUpvote({ doubtId: community.thread.doubt.id })}
                                    onOpen={null}
                                    onToggleSolved={community.thread.doubt.canMarkSolved ? () => community.toggleSolvedState(community.thread.doubt.id) : null}
                                />

                                <div className="community-thread__toolbar">
                                    <div className="community-thread__sort">
                                        {['top', 'latest'].map((value) => (
                                            <button
                                                key={value}
                                                type="button"
                                                className={clsx('community-thread__sort-chip', community.threadSort === value && 'community-thread__sort-chip--active')}
                                                onClick={() => community.setThreadSort(value)}
                                            >
                                                {value === 'top' ? 'Top' : 'Latest'}
                                            </button>
                                        ))}
                                    </div>
                                </div>

                                <div className="community-thread__replies">
                                    {community.thread.replies.map((reply) => (
                                        <CommunityReplyCard
                                            key={reply.id}
                                            reply={reply}
                                            onUpvote={() => community.toggleUpvote({ replyId: reply.id })}
                                        />
                                    ))}
                                </div>
                            </>
                        )}
                    </div>

                    <div className="community-replybar">
                        <input
                            value={community.replyDraft.text}
                            onChange={(event) => community.setReplyDraft((current) => ({ ...current, text: event.target.value }))}
                            className="community-replybar__input"
                            placeholder="Write a reply"
                        />
                        <button type="button" className="community-replybar__icon" onClick={() => replyImageRef.current?.click()} aria-label="Attach image">
                            <ImagePlus className="h-5 w-5" />
                        </button>
                        <button
                            type="button"
                            className="community-replybar__send"
                            onClick={community.submitReply}
                            disabled={community.replyBusy || !community.replyDraft.text.trim()}
                        >
                            <Send className="h-4 w-4" />
                        </button>
                        <input ref={replyImageRef} type="file" accept="image/*" className="hidden" onChange={onReplyImageChange} />
                    </div>
                    {community.replyDraft.imagePreview && (
                        <div className="community-replybar__preview">
                            <img src={community.replyDraft.imagePreview} alt="Reply attachment preview" className="community-sheet__preview-image" />
                            <button type="button" className="community-sheet__remove" onClick={() => community.setReplyDraft({ text: community.replyDraft.text, image: null, imagePreview: '' })}>
                                <X className="h-4 w-4" />
                            </button>
                        </div>
                    )}
                </div>
            )}

            {!community.thread && (
                <button type="button" className="community-fab" onClick={() => community.setComposerOpen(true)} aria-label="Ask a doubt">
                    <Plus className="h-6 w-6" />
                </button>
            )}

            {community.composerOpen && (
                <div className="community-sheet">
                    <div className="community-sheet__backdrop" onClick={() => community.setComposerOpen(false)} />
                    <div className="community-sheet__panel">
                        <div className="community-sheet__topbar">
                            <span className="community-sheet__topbar-side" aria-hidden="true" />
                            <h2 className="community-sheet__title">Ask a Doubt</h2>
                            <button type="button" className="community-sheet__close" onClick={() => community.setComposerOpen(false)} aria-label="Close ask a doubt">
                                <X className="h-5 w-5" />
                            </button>
                        </div>

                        <div className="community-sheet__content">
                            <div className="community-sheet__upload" onClick={() => composerImageRef.current?.click()} role="button" tabIndex={0}>
                                {!community.composer.imagePreview ? (
                                    <div className="community-sheet__upload-placeholder">
                                        <ImagePlus className="h-5 w-5" />
                                        <span>Add image</span>
                                    </div>
                                ) : (
                                    <div className="community-sheet__preview">
                                        <img src={community.composer.imagePreview} alt="Doubt attachment preview" className="community-sheet__preview-image" />
                                        <button
                                            type="button"
                                            className="community-sheet__remove"
                                            onClick={(event) => {
                                                event.stopPropagation();
                                                community.setComposer((current) => ({ ...current, image: null, imagePreview: '' }));
                                            }}
                                        >
                                            <X className="h-4 w-4" />
                                        </button>
                                    </div>
                                )}
                            </div>
                            <input ref={composerImageRef} type="file" accept="image/*" className="hidden" onChange={onComposerImageChange} />

                            <input
                                className="community-sheet__input"
                                placeholder="Enter title"
                                maxLength={100}
                                value={community.composer.title}
                                onChange={(event) => community.setComposer((current) => ({ ...current, title: event.target.value }))}
                            />

                            <textarea
                                className="community-sheet__textarea"
                                placeholder="Describe your doubt"
                                value={community.composer.description}
                                onChange={(event) => community.setComposer((current) => ({ ...current, description: event.target.value }))}
                            />

                            <div className="community-sheet__tags">
                                <input
                                    className="community-sheet__input"
                                    placeholder="Search tags"
                                    value={community.composer.tagSearch}
                                    onChange={(event) => community.setComposer((current) => ({ ...current, tagSearch: event.target.value }))}
                                />
                                {Object.entries(communityTagGroups).map(([group, tags]) => (
                                    <div key={group} className="community-sheet__tag-group">
                                        <p className="community-sheet__tag-heading">{group}</p>
                                        <div className="community-sheet__tag-list">
                                            {tags.filter((tag) => filteredTags.includes(tag)).map((tag) => (
                                                <button
                                                    key={tag}
                                                    type="button"
                                                    className={clsx('community-sheet__tag-chip', community.composer.tags.includes(tag) && 'community-sheet__tag-chip--selected')}
                                                    onClick={() => toggleTag(tag)}
                                                >
                                                    {community.composer.tags.includes(tag) && <Check className="h-3.5 w-3.5" />}
                                                    <span>{tag}</span>
                                                </button>
                                            ))}
                                        </div>
                                    </div>
                                ))}
                            </div>

                            <button
                                type="button"
                                className="community-sheet__submit"
                                disabled={community.composerBusy || !community.composer.title.trim() || !community.composer.description.trim()}
                                onClick={community.submitDoubt}
                            >
                                {community.composerBusy ? 'Posting...' : 'Post Doubt'}
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}

function CommunityDoubtCard({ doubt, onOpen, onUpvote, onToggleSolved, expanded = false }) {
    const metaTags = Array.from(new Set([
        ...(doubt.isAdminPost ? ['Admin'] : []),
        ...(doubt.postType === 'announcement' ? ['Announcement'] : []),
        ...(doubt.pinSlot === 'admin' ? ['Pinned Update'] : []),
        ...(doubt.pinSlot === 'doubt' ? ['Pinned Doubt'] : []),
        ...doubt.tags,
    ]));

    return (
        <article className="community-card">
            <div className="community-card__header">
                <div className="community-card__user">
                    <div className="community-card__avatar">{getInitials(doubt.user?.name)}</div>
                    <div className="community-card__identity">
                        <p className="community-card__name">{doubt.user?.name}</p>
                        <p className="community-card__time">{formatRelativeTime(doubt.createdAt)}</p>
                    </div>
                </div>
                <button type="button" className="community-card__menu" aria-label="More">
                    <MoreHorizontal className="h-5 w-5" />
                </button>
            </div>

            <div className="community-card__tags">
                {metaTags.map((tag, index) => (
                    <span key={`${tag}-${index}`} className="community-card__tag">{tag}</span>
                ))}
            </div>

            <div className="community-card__body">
                <h3 className={clsx('community-card__title', !expanded && 'community-card__title--clamp')}>{doubt.title}</h3>
                <p className={clsx('community-card__description', !expanded && 'community-card__description--clamp')}>{doubt.description}</p>
                {doubt.imageUrl && (
                    <img src={doubt.imageUrl} alt={doubt.title} className="community-card__image" />
                )}
            </div>

            <div className="community-card__footer">
                <button type="button" className={clsx('community-card__action', doubt.hasUpvoted && 'community-card__action--active')} onClick={onUpvote}>
                    <TrendingUp className="community-card__action-icon" />
                    <span>{doubt.upvotesCount}</span>
                </button>
                <button type="button" className="community-card__action" onClick={onOpen} disabled={!onOpen}>
                    <MessageSquare className="community-card__action-icon" />
                    <span>{doubt.repliesCount}</span>
                </button>
                {doubt.isSolved ? (
                    <span className="community-card__solved">
                        <CheckCircle2 className="h-4 w-4" />
                        <span>Solved</span>
                    </span>
                ) : onToggleSolved ? (
                    <button type="button" className="community-card__solve-toggle" onClick={onToggleSolved}>
                        Mark as solved
                    </button>
                ) : (
                    <span className="community-card__footer-spacer" />
                )}
            </div>
        </article>
    );
}

function CommunityReplyCard({ reply, onUpvote }) {
    return (
        <article className="community-reply">
            <div className="community-reply__header">
                <div className="community-reply__avatar">{getInitials(reply.user?.name)}</div>
                <div className="community-reply__meta">
                    <p className="community-reply__name">{reply.user?.name}</p>
                    <p className="community-reply__time">{formatRelativeTime(reply.createdAt)}</p>
                </div>
            </div>
            <p className="community-reply__text">{reply.text}</p>
            {reply.imageUrl && <img src={reply.imageUrl} alt="Reply attachment" className="community-card__image" />}
            <button type="button" className={clsx('community-card__action mt-3', reply.hasUpvoted && 'community-card__action--active')} onClick={onUpvote}>
                <TrendingUp className="community-card__action-icon" />
                <span>{reply.upvotesCount}</span>
            </button>
        </article>
    );
}

function ProfilePage({ bootstrap, busy, onOpenUpgrade, onSave, onChangePassword, onLogout }) {
    const initialState = profileStateDistricts[bootstrap.user.state] ? bootstrap.user.state : '';
    const initialDistrict = initialState && profileStateDistricts[initialState]?.includes(bootstrap.user.district || '')
        ? bootstrap.user.district
        : '';
    const [activeAccordion, setActiveAccordion] = useState(null);
    const [screen, setScreen] = useState('main');
    const [notice, setNotice] = useState('');
    const [muteVoiceAssistant, setMuteVoiceAssistant] = useState(false);
    const [playbackSpeed, setPlaybackSpeed] = useState('1x');
    const [avatarFile, setAvatarFile] = useState(null);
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
    const avatarInputRef = useRef(null);
    const editAvatarInputRef = useRef(null);
    const isPremium = bootstrap.user.plan_type === 'premium';
    const examOptions = getProfileExamOptions(bootstrap);
    const districtOptions = useMemo(() => profileStateDistricts[profileForm.state] || [], [profileForm.state]);

    useEffect(() => {
        if (profileForm.district && !districtOptions.includes(profileForm.district)) {
            setProfileForm((current) => current.district ? {
                ...current,
                district: '',
            } : current);
        }
    }, [districtOptions, profileForm.district]);

    useEffect(() => {
        if (!notice) return undefined;
        const timeout = window.setTimeout(() => setNotice(''), 2200);
        return () => window.clearTimeout(timeout);
    }, [notice]);

    const onAvatarSelected = (event) => {
        const file = event.target.files?.[0];
        if (!file) return;

        setAvatarFile(file);
        setAvatarPreview(URL.createObjectURL(file));
    };

    const submitProfile = async () => {
        const payload = new FormData();
        payload.append('name', profileForm.name);
        payload.append('phone', profileForm.phone);
        payload.append('state', profileForm.state);
        payload.append('district', profileForm.district);
        payload.append('selected_exam_id', profileForm.selected_exam_id);
        payload.append('preferred_language', bootstrap.user.preferred_language || 'english');
        if (bootstrap.user.target_exam_date) {
            payload.append('target_exam_date', bootstrap.user.target_exam_date);
        }
        if (avatarFile) {
            payload.append('avatar', avatarFile);
        }

        try {
            await onSave(payload);
            setNotice('Profile updated successfully.');
            setScreen('main');
        } catch (error) {
            setNotice(error?.response?.data?.message || error?.response?.data?.errors?.name?.[0] || error?.response?.data?.errors?.preferred_language?.[0] || 'Unable to update profile.');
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

    if (screen === 'edit') {
        return (
            <ProfileSubScreen
                title="Edit Profile"
                onBack={() => setScreen('main')}
                branding={bootstrap.platform?.branding || null}
                footer={(
                    <button
                        type="button"
                        disabled={busy}
                        onClick={submitProfile}
                        className="w-full rounded-[14px] px-4 py-3 text-sm font-semibold text-white transition duration-150 active:scale-[0.98]"
                        style={{ background: 'var(--accent)' }}
                    >
                        {busy ? 'Saving...' : 'Save Changes'}
                    </button>
                )}
            >
                <div className="flex items-center gap-4 rounded-[18px] border p-4" style={{ borderColor: 'var(--border-strong)', background: 'var(--surface-soft)' }}>
                    <ProfileAvatar avatarUrl={avatarPreview} name={profileForm.name} editable onTrigger={() => editAvatarInputRef.current?.click()} />
                    <div className="min-w-0">
                        <p className="text-base font-semibold" style={{ color: 'var(--text-strong)' }}>{profileForm.name}</p>
                        <p className="mt-1 text-xs" style={{ color: 'var(--text-soft)' }}>Upload or change your profile image</p>
                    </div>
                    <input ref={editAvatarInputRef} type="file" accept="image/*" className="hidden" onChange={onAvatarSelected} />
                </div>

                <div className="space-y-3">
                    <ProfileInput label="Name" value={profileForm.name} onChange={(value) => setProfileForm((current) => ({ ...current, name: value }))} />
                    <ProfileInput label="WhatsApp Number" value={profileForm.phone} onChange={(value) => setProfileForm((current) => ({ ...current, phone: value }))} inputMode="numeric" />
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
                    <ProfileSelect label="Target Exam" value={profileForm.selected_exam_id} onChange={(value) => setProfileForm((current) => ({ ...current, selected_exam_id: value }))} options={examOptions} />
                </div>
            </ProfileSubScreen>
        );
    }

    if (screen === 'password') {
        return (
            <ProfileSubScreen
                title="Change Password"
                onBack={() => setScreen('main')}
                branding={bootstrap.platform?.branding || null}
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
                    <ProfileInput label="Old Password" type="password" value={passwordForm.old_password} onChange={(value) => setPasswordForm((current) => ({ ...current, old_password: value }))} error={passwordErrors.old_password} />
                    <ProfileInput label="New Password" type="password" value={passwordForm.new_password} onChange={(value) => setPasswordForm((current) => ({ ...current, new_password: value }))} error={passwordErrors.new_password} />
                    <ProfileInput label="Confirm Password" type="password" value={passwordForm.confirm_password} onChange={(value) => setPasswordForm((current) => ({ ...current, confirm_password: value }))} error={passwordErrors.confirm_password} />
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
        <div className="space-y-4 pb-24">
            <AppPageBannerWeb
                title="Profile"
                subtitle="Manage your account."
                subtitleLines={1}
                branding={bootstrap.platform?.branding || null}
                rightContent={(
                    <div className="rounded-full border border-white/15 bg-white/10 px-3 py-1.5 text-[11px] font-semibold uppercase tracking-[0.18em] text-white backdrop-blur">
                        {isPremium ? 'Premium' : 'Free'}
                    </div>
                )}
            />

            <ProfileSurface>
                <div className="flex items-start gap-4">
                    <ProfileAvatar avatarUrl={avatarPreview} name={bootstrap.user.name} editable onTrigger={() => avatarInputRef.current?.click()} />
                    <div className="min-w-0 flex-1">
                        <div className="flex items-start justify-between gap-3">
                            <div className="min-w-0">
                                <p className="truncate text-[19px] font-bold" style={{ color: 'var(--text-strong)' }}>{bootstrap.user.name}</p>
                                <p className="mt-1 text-[13px]" style={{ color: 'var(--text-soft)' }}>{bootstrap.user.selected_exam || 'Competitive Exam'} Aspirant</p>
                            </div>
                            {isPremium ? (
                                <span className="shrink-0 rounded-full px-3 py-1 text-[11px] font-semibold" style={{ background: 'var(--accent-soft)', color: 'var(--text-strong)' }}>
                                    Premium User
                                </span>
                            ) : (
                                <button
                                    type="button"
                                    onClick={() => onOpenUpgrade?.('Account upgrades are managed securely on the website.')}
                                    className="shrink-0 rounded-full px-3 py-1 text-[11px] font-semibold transition duration-150 active:scale-[0.98]"
                                    style={{ background: 'var(--surface-soft)', color: 'var(--text-strong)', border: '1px solid var(--border-strong)' }}
                                >
                                    Manage Plan
                                </button>
                            )}
                        </div>

                        {isPremium && (
                            <div className="mt-3 flex items-center gap-2 text-[12px]" style={{ color: 'var(--text-soft)' }}>
                                <Wallet className="h-3.5 w-3.5" />
                                <span>{bootstrap.referral.coins} Coins | Daily Usage: -5/day</span>
                            </div>
                        )}
                    </div>
                    <input ref={avatarInputRef} type="file" accept="image/*" className="hidden" onChange={onAvatarSelected} />
                </div>
            </ProfileSurface>

            <ProfileAccordion
                title="My Stats"
                icon={Activity}
                open={activeAccordion === 'stats'}
                onToggle={() => setActiveAccordion((current) => current === 'stats' ? null : 'stats')}
            >
                <div className="space-y-3">
                    <div className="grid gap-3">
                        {[
                            { icon: Flame, text: `${bootstrap.overview.streak} Day Streak` },
                            { icon: BookOpen, text: `${bootstrap.overview.attempted} Questions Solved` },
                            { icon: Target, text: `Accuracy: ${bootstrap.overview.accuracy}%` },
                        ].map((item) => (
                            <div key={item.text} className="flex items-center gap-3">
                                <item.icon className="h-4 w-4" style={{ color: 'var(--accent)' }} />
                                <span className="text-sm" style={{ color: 'var(--text-strong)' }}>{item.text}</span>
                            </div>
                        ))}
                    </div>
                    <div className="h-1.5 overflow-hidden rounded-full" style={{ background: 'var(--surface-soft)' }}>
                        <div className="h-full rounded-full" style={{ width: `${Math.min(100, bootstrap.overview.accuracy)}%`, background: 'var(--accent)' }} />
                    </div>
                </div>
            </ProfileAccordion>

            <ProfileSurface title="Account">
                <ProfileRowButton icon={Pencil} label="Edit Profile" onClick={() => setScreen('edit')} />
                <ProfileRowButton icon={Lock} label="Change Password" onClick={() => setScreen('password')} border />
            </ProfileSurface>

            <ProfileAccordion
                title="Learning Experience"
                icon={Volume2}
                open={activeAccordion === 'learning'}
                onToggle={() => setActiveAccordion((current) => current === 'learning' ? null : 'learning')}
            >
                <div className="space-y-4">
                    <div className="flex items-center justify-between gap-3">
                        <div className="flex items-center gap-3">
                            {muteVoiceAssistant ? <VolumeX className="h-4 w-4" style={{ color: 'var(--text-strong)' }} /> : <Volume2 className="h-4 w-4" style={{ color: 'var(--text-strong)' }} />}
                            <span className="text-sm" style={{ color: 'var(--text-strong)' }}>Voice Assistant</span>
                        </div>
                        <button
                            type="button"
                            onClick={() => setMuteVoiceAssistant((current) => !current)}
                            className="relative inline-flex h-7 w-12 items-center rounded-full transition duration-200 active:scale-[0.98]"
                            style={{ background: muteVoiceAssistant ? 'var(--accent)' : 'var(--surface-soft)' }}
                        >
                            <span
                                className="inline-block h-5 w-5 rounded-full transition duration-200"
                                style={{
                                    background: '#fff',
                                    transform: `translateX(${muteVoiceAssistant ? '24px' : '4px'})`,
                                }}
                            />
                        </button>
                    </div>

                    <div className="flex items-center justify-between gap-3">
                        <span className="text-sm" style={{ color: 'var(--text-strong)' }}>Playback Speed</span>
                        <div className="flex items-center gap-2">
                            {['0.75x', '1x', '1.5x'].map((speed) => (
                                <button
                                    key={speed}
                                    type="button"
                                    onClick={() => setPlaybackSpeed(speed)}
                                    className="rounded-full px-3 py-1.5 text-xs font-semibold transition duration-150 active:scale-[0.98]"
                                    style={{
                                        background: playbackSpeed === speed ? 'var(--accent-soft)' : 'var(--surface-soft)',
                                        color: 'var(--text-strong)',
                                        border: '1px solid var(--border-strong)',
                                    }}
                                >
                                    {speed}
                                </button>
                            ))}
                        </div>
                    </div>
                </div>
            </ProfileAccordion>

            <ProfileSurface title="Security">
                <ProfileRowButton icon={LogOut} label="Logout" onClick={onLogout} />
            </ProfileSurface>

            <ProfileSurface title="Support">
                <ProfileRowButton icon={MessageSquare} label="Contact Support" onClick={() => setNotice('Support contact will be available soon.')} />
                <ProfileRowButton icon={CircleAlert} label="Report Issue" onClick={() => setNotice('Issue reporting will be available soon.')} border />
                <ProfileRowButton icon={HelpCircle} label="FAQ" onClick={() => setNotice('FAQ screen will be available soon.')} border />
            </ProfileSurface>

            <ProfileSurface title="About">
                <ProfileRowButton icon={BadgeInfo} label={`Version: ${profileVersion}`} onClick={() => setNotice(`App version ${profileVersion}`)} />
                <ProfileRowButton icon={BookOpen} label="Terms & Conditions" onClick={() => setNotice('Terms & Conditions page will be available soon.')} border />
            </ProfileSurface>

            {notice && (
                <div className="pointer-events-none fixed bottom-24 left-1/2 z-50 w-[calc(100%-2rem)] max-w-sm -translate-x-1/2">
                    <div className="rounded-2xl px-4 py-3 text-center text-sm font-medium" style={{ background: 'var(--panel)', color: 'var(--text-strong)', border: '1px solid var(--border-strong)', boxShadow: 'var(--shadow)' }}>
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

function ProfileAvatar({ avatarUrl, name, editable = false, onTrigger }) {
    const hasAvatar = Boolean(avatarUrl);

    return (
        <button type="button" onClick={onTrigger} className="relative shrink-0 transition duration-150 active:scale-[0.98]">
            {hasAvatar ? (
                <img src={avatarUrl} alt={name} className="h-16 w-16 rounded-full object-cover" />
            ) : (
                <div className="flex h-16 w-16 items-center justify-center rounded-full text-lg font-semibold" style={{ background: 'var(--accent-soft)', color: 'var(--text-strong)' }}>
                    {getInitials(name)}
                </div>
            )}
            {editable && (
                <span className="absolute bottom-0 right-0 flex h-6 w-6 items-center justify-center rounded-full border" style={{ background: 'var(--panel)', borderColor: 'var(--border-strong)', color: 'var(--text-strong)' }}>
                    {hasAvatar ? <Pencil className="h-3.5 w-3.5" /> : <Plus className="h-3.5 w-3.5" />}
                </span>
            )}
        </button>
    );
}

function ProfileSubScreen({ title, onBack, children, footer, branding = null }) {
    return (
        <div className="space-y-4 pb-24">
            <AppPageBannerWeb
                title={title === 'Change Password' ? 'Security' : 'Profile'}
                subtitle="Manage your account."
                subtitleLines={1}
                icon={title === 'Change Password' ? Lock : UserRound}
                branding={branding}
            />

            <div className="flex items-center gap-3">
                <button
                    type="button"
                    onClick={onBack}
                    className="inline-flex h-10 items-center gap-2 rounded-[12px] border border-[#dbe4f0] bg-white px-3 text-sm font-medium text-[#1e293b] shadow-[0_8px_24px_rgba(15,23,42,0.04)] transition duration-150 active:scale-[0.98]"
                >
                    <ArrowLeft className="h-4 w-4" />
                    <span>Back</span>
                </button>
                <h2 className="text-[22px] font-bold text-[#1e293b]">{title}</h2>
            </div>

            <section className="space-y-4 rounded-[20px] border border-[#dbe4f0] bg-white p-4 shadow-[0_8px_24px_rgba(15,23,42,0.04)]">
                {children}
            </section>

            {footer}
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

function PracticePlayer({ session, busy, onClose, onAnswer, onComplete }) {
    const current = session.session_questions?.find((item) => item.selected_option_id === null && !item.is_skipped) || session.session_questions?.[0];
    const index = session.session_questions?.findIndex((item) => item.id === current?.id) ?? 0;
    const answered = session.answered_count + session.skipped_count;

    if (! current) return null;

    return (
        <FullscreenPlayer title="Practice Session" subtitle={`${session.mode} • ${answered}/${session.question_count}`} onClose={onClose}>
            <QuestionView
                item={current}
                index={index}
                total={session.question_count}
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
                            <button type="button" onClick={triggerAiExplain} className="rounded-full border border-fuchsia-400/30 bg-fuchsia-500/14 px-3 py-2 text-xs font-semibold text-fuchsia-100 transition duration-100 hover:bg-fuchsia-500/20 active:scale-[0.97]">
                                Explain with AI
                            </button>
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
                    <div className="rounded-xl bg-white p-4 shadow-[0_8px_24px_rgba(0,0,0,0.06)]">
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
                                <div key={label} className="mb-3 flex h-[70px] w-[48%] flex-col justify-center rounded-xl border border-[#e9edf5] bg-[#f7f9fc] px-3">
                                    <p className="text-[12px] text-[#6b7280]">{label}</p>
                                    <p className="mt-1 text-[20px] font-bold text-[#111827]">{value}</p>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className="rounded-xl bg-white p-4 shadow-[0_8px_24px_rgba(0,0,0,0.06)]">
                        <div className="flex items-center justify-between gap-2 text-[#374151]">
                            <div className="flex w-[24%] items-center gap-1"><span className="text-[#16a34a]">✔</span><span className="text-[12px]">Attempted: {resultSummary.attempted}</span></div>
                            <div className="flex w-[24%] items-center gap-1"><span className="text-[#16a34a]">✔</span><span className="text-[12px]">Correct: {resultSummary.correct}</span></div>
                            <div className="flex w-[24%] items-center gap-1"><span className="text-[#dc2626]">✖</span><span className="text-[12px]">Incorrect: {resultSummary.incorrect}</span></div>
                            <div className="flex w-[24%] items-center gap-1"><span className="text-[#6b7280]">○</span><span className="text-[12px]">Unattempted: {resultSummary.unattempted}</span></div>
                        </div>
                    </div>

                    <div className="rounded-xl bg-white p-4 shadow-[0_8px_24px_rgba(0,0,0,0.06)]">
                        <p className="text-[14px] font-semibold text-[#111827]">{resultSummary.resolvedCutoffRangeText || resultSummary.cutoffRangeText}</p>
                        <div className="relative mt-4 h-6">
                            <div className="absolute left-0 right-0 top-1/2 h-[4px] -translate-y-1/2 rounded-full bg-[#e5e7eb]"></div>
                            {resultSummary.cutoffAvailable && resultSummary.cutoffStartPercent !== null && resultSummary.cutoffEndPercent !== null ? (
                                <div className="absolute top-1/2 h-[4px] -translate-y-1/2 rounded-full bg-[#93c5fd]" style={{ left: `${resultSummary.cutoffStartPercent}%`, width: `${resultSummary.cutoffEndPercent - resultSummary.cutoffStartPercent}%` }}></div>
                            ) : null}
                            <div className="absolute top-1/2 h-3 w-3 -translate-y-1/2 rounded-full border-2 border-white bg-[#1d4ed8] shadow" style={{ left: `calc(${resultSummary.scorePercent}% - 6px)` }}></div>
                        </div>
                        <p className="mt-3 text-[14px] text-[#374151]">{resultSummary.belowText}</p>
                        <p className="mt-1 text-[14px] font-semibold text-[#111827]">{resultSummary.clearText}</p>
                    </div>

                    {resultSummary.sections.length > 0 && (
                        <div className="rounded-xl bg-white p-4 shadow-[0_8px_24px_rgba(0,0,0,0.06)]">
                            <div className="space-y-4">
                                {resultSummary.sections.map((section) => (
                                    <div key={section.name} className="space-y-2">
                                        <div className="flex items-center justify-between gap-3">
                                            <p className="text-[16px] font-semibold text-[#111827]">{section.name}</p>
                                            <p className="text-[13px] text-[#4b5563]">{section.correct} sahi • {section.wrong} galat • {section.unattempted} baki</p>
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
                        <div className="rounded-xl bg-white p-4 shadow-[0_8px_24px_rgba(0,0,0,0.06)]">
                            <p className="text-[20px] font-bold text-[#111827]">Aapke weak topics</p>
                            <div className="mt-4 space-y-3">
                                {resultSummary.weakTopics.map((topic) => (
                                    <div key={topic.topic_id} className="flex items-center justify-between rounded-xl border border-[#fee2e2] bg-[#fff7f7] px-3 py-3">
                                        <div>
                                            <p className="text-[15px] font-semibold text-[#111827]">{topic.topic_name}</p>
                                            <p className="mt-1 text-[13px] text-[#6b7280]">{topic.subject_name}</p>
                                        </div>
                                        <span className="text-[18px] text-[#dc2626]">x</span>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}

                    <div className="rounded-xl bg-white p-4 shadow-[0_8px_24px_rgba(0,0,0,0.06)]">
                        <div className="flex items-center justify-between gap-3">
                            <p className="text-[20px] font-bold text-[#111827]">AI Insights</p>
                            <button type="button" onClick={triggerResultAiExplain} className="rounded-full bg-[#dbeafe] px-3 py-2 text-[12px] font-semibold text-[#1d4ed8]">AI se pucho</button>
                        </div>
                        <div className="mt-4 space-y-3">
                            {resultSummary.insights.map((insight, index) => (
                                <div key={`${insight.text}-${index}`} className="flex items-start gap-3 rounded-xl border border-[#f1e6d7] bg-[#fffaf2] px-3 py-3">
                                    <div className="mt-1 flex h-6 w-6 items-center justify-center rounded-full bg-[#f7d9a7] text-[12px] font-bold text-[#9a5a1d]">{insight.icon}</div>
                                    <p className="text-[14px] text-[#4b5563]">{insight.text}</p>
                                </div>
                            ))}
                        </div>
                        {resultAiOpen && (
                            <div className="mt-4 rounded-2xl border border-[#dbe7f5] bg-[#f8fbff] p-4">
                                {resultAiThinking ? (
                                    <p className="text-[14px] font-medium text-[#4b5563]">AI thinking...</p>
                                ) : (
                                    <div className="max-h-[40vh] overflow-y-auto">
                                        <p className="whitespace-pre-wrap text-[14px] leading-7 text-[#374151]">{resultAiTypedText}</p>
                                    </div>
                                )}
                            </div>
                        )}
                    </div>

                    {resultSummary.nextSteps.length > 0 && (
                        <div className="rounded-xl bg-white p-4 shadow-[0_8px_24px_rgba(0,0,0,0.06)]">
                            <p className="text-[20px] font-bold text-[#111827]">Ab kya karein</p>
                            <div className="mt-4 space-y-3">
                                {resultSummary.nextSteps.map((step) => (
                                    <p key={`${step.topic_id}-${step.text}`} className="rounded-xl border border-[#dbeafe] bg-[#f8fbff] px-3 py-3 text-[14px] text-[#374151]">{step.text}</p>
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
            <QuestionView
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

function QuestionView({ item, index, total, onAnswer, onSkip, onBookmark }) {
    const question = item.question;
    return (
        <div className="space-y-4">
            <div className="rounded-full border border-white/8 bg-white/5 px-4 py-2 text-xs uppercase tracking-[0.25em] text-slate-300">
                Question {index + 1} of {total}
            </div>
            <div className="rounded-3xl border border-white/8 bg-slate-950/45 p-5">
                <p className="text-xs uppercase tracking-[0.2em] text-orange-200/70">{question.subject?.name || 'Subject'} • {question.topic?.name || 'Topic'}</p>
                <h3 className="mt-3 text-lg font-semibold leading-8 text-white">{question.question_text}</h3>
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

function FullscreenPlayer({ title, subtitle, onClose, children }) {
    return (
        <div className="fixed inset-0 z-50 overflow-y-auto px-4 py-5 backdrop-blur-xl" style={{ background: 'var(--overlay)' }}>
            <div className="mx-auto max-w-md">
                <div className="mb-4 flex items-center justify-between rounded-3xl border px-4 py-4" style={{ background: 'var(--panel-strong)', borderColor: 'var(--border-strong)', boxShadow: 'var(--shadow)' }}>
                    <div>
                        <p className="text-xs uppercase tracking-[0.25em] text-orange-200/70">{title}</p>
                        <p className="mt-1 text-sm" style={{ color: 'var(--text-strong)' }}>{subtitle}</p>
                    </div>
                    <button type="button" onClick={onClose} className="icon-badge">Close</button>
                </div>
                {children}
            </div>
        </div>
    );
}

function SectionCard({ title, icon: Icon, actionLabel, onAction, children }) {
    return (
        <section className="rounded-[24px] border border-[#dbe4f0] bg-white p-4 shadow-[0_8px_24px_rgba(15,23,42,0.04)]">
            <div className="mb-4 flex items-center justify-between gap-3">
                <div className="flex items-center gap-3">
                    <div className="flex h-9 w-9 items-center justify-center rounded-2xl bg-[#eff6ff] text-[#1666ff]">
                        <Icon className="h-4 w-4" />
                    </div>
                    <h2 className="text-base font-semibold text-[#1e293b]">{title}</h2>
                </div>
                {actionLabel && (
                    <button type="button" onClick={onAction} className="inline-flex items-center gap-2 rounded-full border border-[#dbe4f0] bg-[#f8fafc] px-3 py-2 text-xs font-medium text-[#1e293b]">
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

    const isLight = theme === 'light';

    return (
        <div className={clsx('fixed inset-0 z-50 flex items-end justify-center px-3 py-4 backdrop-blur-sm', isLight ? 'bg-slate-950/35' : 'bg-slate-950/70')} onClick={onClose}>
            <div className={clsx('flex h-[78vh] w-full max-w-md flex-col overflow-hidden rounded-[30px] shadow-2xl', isLight ? 'border border-slate-200 bg-white shadow-slate-900/20' : 'border border-white/10 bg-slate-950 shadow-black/50')} onClick={(event) => event.stopPropagation()}>
                <div className={clsx('flex items-center justify-between px-5 py-4', isLight ? 'border-b border-slate-200' : 'border-b border-white/10')}>
                    <div>
                        <p className="text-[11px] font-semibold uppercase tracking-[0.22em] text-orange-200">Vini AI</p>
                        <h3 className={clsx('mt-1 text-lg font-semibold', isLight ? 'text-slate-900' : 'text-white')}>Exam Mentor</h3>
                    </div>
                    <button type="button" onClick={onClose} className={clsx('inline-flex h-11 w-11 items-center justify-center rounded-2xl border', isLight ? 'border-slate-200 bg-slate-100 text-slate-700' : 'border-white/10 bg-white/10 text-white')}>
                        <X className="h-4 w-4" />
                    </button>
                </div>

                <div className="flex-1 space-y-3 overflow-y-auto px-4 py-4">
                    {messages.length === 0 ? (
                        <div className={clsx('rounded-3xl border p-4', isLight ? 'border-slate-200 bg-slate-50' : 'border-white/10 bg-white/5')}>
                            <p className={clsx('text-sm font-medium', isLight ? 'text-slate-900' : 'text-white')}>Poocho jo bhi exam, topic, mock analysis, formula, ya current affairs se related ho.</p>
                            {coachPrompt ? <p className={clsx('mt-2 text-xs leading-5', isLight ? 'text-slate-500' : 'text-slate-300')}>{coachPrompt}</p> : null}
                        </div>
                    ) : null}

                    {messages.map((item) => (
                        <div key={item.id} className={clsx('flex', item.role === 'user' ? 'justify-end' : 'justify-start')}>
                            <div className={clsx(
                                'max-w-[86%] rounded-3xl px-4 py-3 text-sm leading-6',
                                item.role === 'user'
                                    ? 'bg-orange-500 text-white'
                                    : isLight
                                        ? 'border border-slate-200 bg-slate-50 text-slate-900'
                                        : 'border border-white/10 bg-white/5 text-slate-100'
                            )}>
                                <p>{item.text}</p>
                                {item.role === 'assistant' && item.source ? (
                                    <span className={clsx('mt-2 inline-flex rounded-full border px-2 py-1 text-[10px] font-semibold uppercase tracking-[0.16em]', isLight ? 'border-slate-200 text-slate-500' : 'border-white/10 text-slate-300')}>
                                        {labelize(item.source)}
                                    </span>
                                ) : null}
                            </div>
                        </div>
                    ))}

                    {sending ? (
                        <div className="flex justify-start">
                            <div className={clsx('max-w-[86%] rounded-3xl border px-4 py-3 text-sm', isLight ? 'border-slate-200 bg-slate-50 text-slate-700' : 'border-white/10 bg-white/5 text-slate-200')}>
                                Vini is thinking...
                            </div>
                        </div>
                    ) : null}
                </div>

                <div className={clsx('px-4 py-4', isLight ? 'border-t border-slate-200' : 'border-t border-white/10')}>
                    <div className="flex items-end gap-3">
                        <textarea
                            rows={2}
                            value={draft}
                            onChange={(event) => onDraftChange(event.target.value)}
                            placeholder="Ask Vini about a topic, current affairs, mock mistake, ya formula..."
                            className={clsx('min-h-[52px] flex-1 resize-none rounded-2xl border px-4 py-3 text-sm outline-none', isLight ? 'border-slate-200 bg-slate-50 text-slate-900 placeholder:text-slate-400' : 'border-white/10 bg-white/5 text-white placeholder:text-slate-400')}
                        />
                        <button
                            type="button"
                            onClick={onSend}
                            disabled={sending || !draft.trim()}
                            className="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-orange-500 text-white disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <Send className="h-4 w-4" />
                        </button>
                    </div>
                </div>
            </div>
        </div>
    );
}

function BottomNav({ currentPath }) {
    const normalizedPath = currentPath === '/progress' ? '/community' : currentPath;
    return (
        <nav className="fixed bottom-3 left-1/2 z-40 w-[calc(100%-1.5rem)] max-w-md -translate-x-1/2 rounded-[26px] border border-[#e2e8f0] bg-white px-2 py-2 shadow-[0_10px_28px_rgba(15,23,42,0.10)] lg:bottom-0 lg:left-0 lg:w-full lg:max-w-none lg:translate-x-0 lg:rounded-none lg:border-x-0 lg:border-b-0 lg:border-t lg:bg-white lg:px-8 lg:py-3 lg:shadow-[0_-10px_24px_rgba(15,23,42,0.06)]">
            <div className="grid grid-cols-5 gap-1 lg:mx-auto lg:max-w-[1200px] lg:gap-4">
                {navItems.map((item) => {
                    const Icon = item.icon;
                    const active = normalizedPath === item.path;
                    return (
                        <Link
                            key={item.path}
                            to={item.path}
                            aria-label={item.label}
                            className={clsx(
                                'flex min-h-[52px] flex-col items-center justify-center rounded-[18px] px-1 py-2 text-[10px] font-semibold transition hover:bg-[#f5f3ff]',
                                active
                                    ? 'bg-[#ede9fe] text-[#311a8b] shadow-[0_6px_14px_rgba(124,58,237,0.16)] lg:bg-transparent lg:shadow-none'
                                    : 'text-[#64748b]'
                            )}
                        >
                            <Icon className="mb-1 h-4 w-4 lg:h-5 lg:w-5" />
                            <span>{item.label}</span>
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
    const { default: axios } = await import('axios');
    const { data } = await axios.get(`/api/practice-sessions/${sessionId}`);
    return data;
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

function MockIntroSheet({ mock, busy = false, errorText = '', onClose, onStart }) {
    const [agreed, setAgreed] = useState(false);
    const instructions = mock.instruction_snapshot || {};

    return (
        <div className="fixed inset-0 z-50 overflow-y-auto px-4 py-5 backdrop-blur-xl" style={{ background: 'var(--overlay)' }}>
            <div className="mx-auto max-w-md">
                <div className="rounded-[30px] border p-5 shadow-2xl" style={{ background: 'var(--panel-strong)', borderColor: 'var(--border-strong)', boxShadow: 'var(--shadow)' }}>
                    <div className="flex items-start justify-between gap-4">
                        <div>
                            <p className="text-xs uppercase tracking-[0.26em] text-orange-200/70">Exam Instructions</p>
                            <h2 className="mt-2 text-2xl font-semibold" style={{ color: 'var(--text-strong)' }}>{mock.title}</h2>
                            <p className="mt-2 text-sm" style={{ color: 'var(--text-soft)' }}>{mock.exam || 'Vertex Exam mock test'} will begin after you confirm the rules below.</p>
                        </div>
                        <button type="button" onClick={onClose} className="icon-badge">
                            <X className="h-4 w-4" />
                        </button>
                    </div>

                    <div className="mt-5 space-y-3">
                        {[
                            `This test contains ${instructions.question_count || mock.question_count || 0} questions.`,
                            `Each question can show up to ${instructions.options_per_question || 5} options.`,
                            `You have ${instructions.duration_minutes || mock.duration || 0} minutes to complete this test.`,
                            `Each correct answer carries ${instructions.mark_per_question || 4} marks.`,
                            `Every wrong answer deducts ${instructions.negative_mark || 1} marks.`,
                        ].map((line) => (
                            <div key={line} className="flex items-start gap-3 rounded-2xl border px-4 py-3" style={{ background: 'var(--surface-soft)', borderColor: 'var(--border)' }}>
                                <div className="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full border text-xs font-semibold" style={{ background: 'var(--surface-alt)', borderColor: 'var(--border-strong)', color: 'var(--text-strong)' }}>i</div>
                                <p className="text-sm leading-6" style={{ color: 'var(--text-main)' }}>{line}</p>
                            </div>
                        ))}
                    </div>

                    <label className="mt-5 flex items-start gap-3 rounded-2xl border px-4 py-4" style={{ background: 'var(--surface-soft)', borderColor: 'var(--border)' }}>
                        <input type="checkbox" checked={agreed} onChange={(event) => setAgreed(event.target.checked)} className="mt-1 h-4 w-4 accent-orange-500" />
                        <span className="text-sm leading-6" style={{ color: 'var(--text-main)' }}>I have carefully read the instructions and have understood them. I agree not to cheat or use unfair means in this exam.</span>
                    </label>

                    {errorText ? (
                        <p className="mt-4 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                            {errorText}
                        </p>
                    ) : null}

                    <div className="mt-5 grid grid-cols-2 gap-3">
                        <button type="button" onClick={onClose} disabled={busy} className="secondary-cta justify-center disabled:cursor-not-allowed disabled:opacity-50">Cancel</button>
                        <button type="button" disabled={!agreed || busy} onClick={onStart} className="primary-cta justify-center disabled:cursor-not-allowed disabled:opacity-50">Agree & Start</button>
                    </div>
                </div>
            </div>
        </div>
    );
}

function MockExamPlayer({ attempt, busy, submittedView = 'result', theme = 'light', onClose, onAnswer, onSubmit, onPause, onRegisterViolation, onReattempt }) {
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
    const [aiThinking, setAiThinking] = useState(false);
    const [aiTypedText, setAiTypedText] = useState('');
    const [resultAiOpen, setResultAiOpen] = useState(false);
    const [resultAiThinking, setResultAiThinking] = useState(false);
    const [resultAiTypedText, setResultAiTypedText] = useState('');
    const reviewScrollRef = useRef(null);
    const aiTypingTimerRef = useRef(null);
    const resultAiTimerRef = useRef(null);
    const visitedAnswerIdsRef = useRef(new Set());
    const requiresAllAnswers = Boolean(attempt?.mock_test?.meta?.force_all_answered || attempt?.mock_test?.meta?.diagnostic);

    useEffect(() => {
        setDraftSelections(Object.fromEntries((attempt.answers || []).map((item) => [item.id, item.selected_option_id ?? null])));
        setDraftSwitchCounts(Object.fromEntries((attempt.answers || []).map((item) => [item.id, Number(item.option_switch_count || 0)])));
        setDraftAnswerChanged(Object.fromEntries((attempt.answers || []).map((item) => [item.id, Boolean(item.final_answer_changed)])));
        setDraftRevisited(Object.fromEntries((attempt.answers || []).map((item) => [item.id, Boolean(item.was_revisited)])));
        setRemainingSeconds(Math.max(0, attempt.time_remaining_seconds || 0));
        localViolationCountRef.current = Number(attempt.violation_count || 0);
        setSubmittedTab(submittedView || 'result');
        setReviewFilter('all');
        setReviewAnswerId((current) => current && attempt.answers?.some((item) => item.id === current) ? current : (attempt.answers?.[0]?.id || null));
        setAiThinking(false);
        setAiTypedText('');
        setResultAiOpen(false);
        setResultAiThinking(false);
        setResultAiTypedText('');
        visitedAnswerIdsRef.current = new Set();
        if (!attempt.answers?.some((item) => item.id === currentAnswerId)) {
            const firstPending = attempt.answers?.find((item) => item.selected_option_id === null && !item.is_marked_for_review);
            setCurrentAnswerId(firstPending?.id || attempt.answers?.[0]?.id || null);
        }
    }, [attempt, currentAnswerId, submittedView]);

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
                    await onSubmit();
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
                await onSubmit();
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

    useEffect(() => {
        if (!reviewPool.length) return;
        if (!reviewPool.some((item) => item.id === reviewAnswerId)) {
            setReviewAnswerId(reviewPool[0].id);
        }
    }, [reviewAnswerId, reviewPool]);
    const triggerAiExplain = () => {
        const explanation = reviewCurrent?.question?.explanation?.trim() || 'Stored explanation is not available for this question yet.';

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
        const resultSummary = buildMockResultSummary(attempt);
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

    if (attempt.status === 'submitted' && submittedTab === 'explanation' && reviewCurrent) {
        return (
            <FullscreenPlayer title="Mock Explanation" subtitle={attempt.mock_test?.title || 'Mock review'} onClose={onClose}>
                <div className="space-y-4">
                    <div ref={reviewScrollRef} className="max-h-[calc(100vh-14rem)] space-y-4 overflow-y-auto pr-1">
                        <div className="rounded-[28px] border px-4 py-4" style={{ background: 'var(--panel-strong)', borderColor: 'var(--border-strong)' }}>
                            <div className="flex items-start justify-between gap-3">
                                <div className="flex-1">
                                    <p className="text-xs uppercase tracking-[0.22em]" style={{ color: 'var(--text-muted)' }}>Explanation Review</p>
                                    <h2 className="mt-1 text-lg font-semibold" style={{ color: 'var(--text-strong)' }}>Question {reviewIndex + 1} of {reviewPool.length}</h2>
                                </div>
                                <button type="button" onClick={() => setSubmittedTab('result')} className="secondary-cta justify-center">Analyse Result</button>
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
                                <button
                                    type="button"
                                    onClick={triggerAiExplain}
                                    className="rounded-full border px-3 py-2 text-xs font-semibold transition duration-100 hover:brightness-105 active:scale-[0.97]"
                                    style={{ background: aiExplainButtonTone.background, borderColor: aiExplainButtonTone.borderColor, color: aiExplainButtonTone.color }}
                                >
                                    Explain with AI
                                </button>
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
                                                state === 'correct' && 'border-emerald-300/70 bg-emerald-400 text-slate-950',
                                                state === 'wrong' && 'border-rose-300/70 bg-rose-400 text-slate-950',
                                                state === 'attempted' && 'border-sky-300/60 bg-sky-400 text-slate-950',
                                                state === 'fifth_option' && 'border-slate-500/40 bg-slate-700/50 text-slate-200',
                                                state === 'skipped' && 'border-orange-300/70 bg-orange-400 text-slate-950',
                                            )}
                                        >
                                            {answerIndex + 1}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    </div>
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
        const resultSummary = buildMockResultSummary(attempt);
        return (
            <FullscreenPlayer title="Mock Result" subtitle={attempt.mock_test?.title || 'Mock review'} onClose={onClose}>
                <div className="space-y-4">
                    <div className="rounded-xl bg-white p-4 shadow-[0_8px_24px_rgba(0,0,0,0.06)]">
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
                                <div key={label} className="mb-3 flex h-[70px] w-[48%] flex-col justify-center rounded-xl border border-[#e9edf5] bg-[#f7f9fc] px-3">
                                    <p className="text-[12px] text-[#6b7280]">{label}</p>
                                    <p className="mt-1 text-[20px] font-bold text-[#111827]">{value}</p>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className="rounded-xl bg-white p-4 shadow-[0_8px_24px_rgba(0,0,0,0.06)]">
                        <div className="flex items-center justify-between gap-2 text-[#374151]">
                            <div className="flex w-[24%] items-center gap-1"><span className="text-[#16a34a]">✔</span><span className="text-[12px]">Attempted: {resultSummary.attempted}</span></div>
                            <div className="flex w-[24%] items-center gap-1"><span className="text-[#16a34a]">✔</span><span className="text-[12px]">Correct: {resultSummary.correct}</span></div>
                            <div className="flex w-[24%] items-center gap-1"><span className="text-[#dc2626]">✖</span><span className="text-[12px]">Incorrect: {resultSummary.incorrect}</span></div>
                            <div className="flex w-[24%] items-center gap-1"><span className="text-[#6b7280]">○</span><span className="text-[12px]">Unattempted: {resultSummary.unattempted}</span></div>
                        </div>
                    </div>

                    <div className="rounded-xl bg-white p-4 shadow-[0_8px_24px_rgba(0,0,0,0.06)]">
                        <p className="text-[14px] font-semibold text-[#111827]">{resultSummary.resolvedCutoffRangeText || resultSummary.cutoffRangeText}</p>
                        <div className="relative mt-4 h-6">
                            <div className="absolute left-0 right-0 top-1/2 h-[4px] -translate-y-1/2 rounded-full bg-[#e5e7eb]"></div>
                            <div className="absolute top-1/2 h-[4px] -translate-y-1/2 rounded-full bg-[#93c5fd]" style={{ left: `${resultSummary.cutoffStartPercent}%`, width: `${resultSummary.cutoffEndPercent - resultSummary.cutoffStartPercent}%` }}></div>
                            <div className="absolute top-1/2 h-3 w-3 -translate-y-1/2 rounded-full border-2 border-white bg-[#1d4ed8] shadow" style={{ left: `calc(${resultSummary.scorePercent}% - 6px)` }}></div>
                        </div>
                        <p className="mt-3 text-[14px] text-[#374151]">{resultSummary.belowText}</p>
                        <p className="mt-1 text-[14px] font-semibold text-[#111827]">{resultSummary.clearText}</p>
                    </div>

                    <div className="rounded-xl bg-white p-4 shadow-[0_8px_24px_rgba(0,0,0,0.06)]">
                        <div className="space-y-4">
                            {resultSummary.sections.map((section) => (
                                <div key={section.name} className="flex items-center justify-between gap-3">
                                    <div>
                                        <p className="text-[16px] font-semibold text-[#111827]">{section.name}</p>
                                        <p className="mt-1 text-[14px] text-[#4b5563]">{section.score} / {section.total}</p>
                                    </div>
                                    <div className="w-[60%]">
                                        <div className="h-2 rounded-md bg-[#e5e7eb]">
                                            <div className="h-2 rounded-md bg-[#2563eb]" style={{ width: `${(section.score / section.total) * 100}%` }}></div>
                                        </div>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className="rounded-xl bg-white p-4 shadow-[0_8px_24px_rgba(0,0,0,0.06)]">
                        <p className="text-[20px] font-bold text-[#111827]">AI Insights</p>
                        <div className="mt-4 space-y-4">
                            {resultSummary.insights.map((insight, index) => (
                                <div key={`${insight.title}-${index}`} className="flex items-start gap-3 rounded-xl border border-[#f1e6d7] bg-[#fffaf2] px-3 py-3">
                                    <div className="mt-1 flex h-6 w-6 items-center justify-center rounded-full bg-[#f7d9a7] text-[12px] font-bold text-[#9a5a1d]">{insight.icon}</div>
                                    <div>
                                        <p className="text-[16px] font-semibold text-[#111827]">{insight.title}</p>
                                        {index === 3 ? (
                                            <button type="button" onClick={() => setSubmittedTab('explanation')} className="mt-1 text-[14px] font-semibold text-[#9a5a1d]">{insight.subtitle}</button>
                                        ) : (
                                            <p className="mt-1 text-[14px] text-[#4b5563]">{insight.subtitle}</p>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className="rounded-xl bg-white p-4 shadow-[0_8px_24px_rgba(0,0,0,0.06)]">
                        <button type="button" onClick={() => setSubmittedTab('explanation')} className="flex h-12 w-full items-center justify-center rounded-xl bg-[#1f3b73] text-[14px] font-semibold text-white">Practice Weak Areas</button>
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

    if (!current) return null;

    return (
        <div className="fixed inset-0 z-50 overflow-hidden backdrop-blur-xl" style={{ background: 'var(--overlay)' }}>
            <div className="mx-auto flex h-full max-w-md flex-col px-4 pb-4 pt-0">
                <div className="rounded-b-[28px] rounded-t-none border border-t-0 px-4 py-3" style={{ background: 'var(--panel-strong)', borderColor: 'var(--border-strong)', boxShadow: 'var(--shadow)' }}>
                    <div className="flex items-start justify-between gap-3">
                        <div className="flex items-center gap-2">
                            <button type="button" onClick={onPause} className="inline-flex h-10 items-center gap-2 rounded-2xl border px-3 text-sm font-semibold" style={{ background: 'var(--surface-soft)', borderColor: 'var(--border-strong)', color: 'var(--text-strong)' }}>
                                <PauseCircle className="h-4 w-4" />
                                Pause
                            </button>
                            <div>
                                <p className="text-xs uppercase tracking-[0.25em] text-orange-200/70">Live Exam</p>
                                <p className="mt-1 text-sm" style={{ color: 'var(--text-strong)' }}>{attempt.mock_test?.title || 'Mock Attempt'}</p>
                            </div>
                        </div>
                        <div className="text-right">
                            <p className="text-[11px] uppercase tracking-[0.22em]" style={{ color: 'var(--text-muted)' }}>Total Timer</p>
                            <p className={clsx('mt-1 text-xl font-semibold', timerTone)}>{formatExamClock(remainingSeconds)}</p>
                        </div>
                    </div>
                    {warningText && (
                        <div className="mt-3 rounded-2xl border border-red-500/30 bg-red-500/10 px-3 py-3 text-sm font-medium text-red-200">{warningText}</div>
                    )}
                    <div className="mt-3 flex items-start justify-between gap-3">
                        <div className="flex items-center gap-3">
                            <div className={clsx('flex h-11 w-11 items-center justify-center rounded-full border text-sm font-semibold', draftSelections[current.id] ? 'border-sky-300/70 bg-sky-400/15 text-sky-100 shadow-[0_0_0_5px_rgba(56,189,248,0.08)]' : '')} style={draftSelections[current.id] ? undefined : { borderColor: 'var(--border-strong)', background: 'var(--surface-soft)', color: 'var(--text-strong)' }}>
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
                        <p className="text-xs uppercase tracking-[0.25em] text-orange-200/70">Submission Summary</p>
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
                        </div>
                        <div className="mt-5 grid grid-cols-2 gap-3">
                            <button type="button" onClick={() => !summaryReason.startsWith('Time is over') && !summaryReason.includes('submitted automatically') && setSummaryOpen(false)} className="secondary-cta justify-center" disabled={summaryReason.startsWith('Time is over') || summaryReason.includes('submitted automatically')}>Back to Exam</button>
                            <button type="button" onClick={onSubmit} disabled={busy || (requiresAllAnswers && summary.unattempted > 0)} className="primary-cta justify-center disabled:cursor-not-allowed disabled:opacity-50">Submit Test</button>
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
                                <div className="mt-5 space-y-3">
                                    {current.question.options.map((option) => {
                                        const selected = (draftSelections[current.id] ?? current.selected_option_id ?? null) === option.id;
                                        return (
                                            <button key={option.id} type="button" onClick={() => handleSelectOption(option.id)} className={clsx('flex w-full items-center gap-2.5 rounded-[20px] border-0 px-4 py-2 text-left transition duration-100 active:scale-[0.98]', selected ? 'shadow-[0_0_0_4px_rgba(56,189,248,0.08)]' : 'hover:bg-white/8')} style={{ background: selected ? 'rgba(56,189,248,0.12)' : 'var(--surface)' }}>
                                                <span className={clsx('flex h-6 w-6 shrink-0 items-center justify-center rounded-full border-0 text-[11px] font-semibold', selected ? 'text-sky-100' : '')} style={{ background: selected ? 'rgba(56,189,248,0.2)' : 'var(--surface-soft)', color: selected ? undefined : 'var(--text-soft)' }}>{option.option_key}</span>
                                                <span className="flex-1 text-sm leading-5" style={{ color: selected ? 'var(--text-strong)' : 'var(--text-main)' }}>{option.option_text}</span>
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>
                        </div>
                        <div className="mt-3 grid grid-cols-3 gap-2">
                            <button type="button" disabled={busy} onClick={() => persistCurrent({ nextAnswerId: isLastQuestion ? null : attempt.answers[index + 1]?.id, markForReview: true, openSummary: isLastQuestion })} className="primary-cta justify-center">Mark & Next</button>
                            <button type="button" disabled={busy} onClick={() => persistCurrent({ clearSelection: true })} className="secondary-cta justify-center">Clear</button>
                            <button type="button" disabled={busy} onClick={() => persistCurrent({ nextAnswerId: isLastQuestion ? null : attempt.answers[index + 1]?.id, openSummary: isLastQuestion })} className="justify-center rounded-2xl bg-sky-400 px-4 py-3 text-sm font-semibold text-sky-950 transition duration-100 hover:bg-sky-300 disabled:cursor-not-allowed disabled:opacity-50 active:scale-[0.97]">{isLastQuestion ? 'Submit' : 'Save & Next'}</button>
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
                                            className={clsx('flex h-11 w-11 shrink-0 items-center justify-center rounded-full border text-sm font-semibold transition duration-150', isCurrent && 'scale-110', state === 'attempted' && 'border-sky-300/60 bg-sky-400 text-slate-950', state === 'review' && 'border-orange-300/70 bg-orange-400 text-slate-950', state === 'unattempted' && 'border-slate-500/40 bg-slate-700/50 text-slate-200')}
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

const container = document.getElementById('student-app');

if (container) {
    createRoot(container).render(<StudentApp />);
}
