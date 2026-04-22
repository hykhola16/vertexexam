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

function AppScaffold(props) {
    const location = useLocation();
    const navigate = useNavigate();
    const { bootstrap, busy, notice, setNotice, practiceSession, setPracticeSession, mockAttempt, setMockAttempt, mockSubmittedView, setMockSubmittedView, onMockAnswer, onOpenSubmittedAttempt, onAction, onRefresh, theme, onToggleTheme } = props;
    const community = useCommunityStore(setNotice);
    const [mockIntro, setMockIntro] = useState(null);
    const [viniOpen, setViniOpen] = useState(false);
    const [viniDraft, setViniDraft] = useState('');
    const [viniSending, setViniSending] = useState(false);
    const [viniMessages, setViniMessages] = useState([]);

    const unreadCount = bootstrap.notifications?.length ?? 0;
    const ThemeIcon = theme === 'light' ? Moon : Sun;

    const runCoachAction = async (actionType, payload = {}) => {
        const normalized = String(actionType || '');

        if (normalized.includes('practice_resume') && payload?.session_id) {
            await onAction(async () => setPracticeSession(await loadSession(payload.session_id)));
            navigate('/practice');
            return;
        }

        if (normalized.includes('revision')) {
            navigate('/revision');
            return;
        }

        if (normalized.includes('mock')) {
            navigate('/mock?view=full');
            return;
        }

        navigate('/practice');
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

    return (
        <div className="student-shell min-h-screen pb-28" data-theme-mode={theme}>
            <div className="mx-auto flex min-h-screen max-w-md flex-col px-4 pb-10 pt-5">
                {location.pathname === '/' && (
                    <header className="glass-panel sticky top-4 z-30 mb-5 rounded-[28px] px-4 py-4 backdrop-blur-xl">
                        <div className="flex items-center justify-between gap-4">
                            <div className="min-w-0">
                                <h1 className="text-lg font-semibold text-white">Hi, {bootstrap.user.name.split(' ')[0]} <span aria-hidden="true">{'\u{1F44B}'}</span></h1>
                                <p className="mt-1 text-xs text-slate-300">Stay focused. Your next score jump starts today.</p>
                            </div>
                            <div className="flex items-center gap-2">
                                <button type="button" className="icon-badge">
                                    <Bell className="h-4 w-4" />
                                    {unreadCount > 0 && <span className="badge-dot">{unreadCount}</span>}
                                </button>
                                <button type="button" onClick={() => navigate('/profile')} className="icon-badge">
                                    <UserRound className="h-4 w-4" />
                                </button>
                                <button type="button" onClick={onToggleTheme} className="icon-badge" aria-label={`Switch to ${theme === 'light' ? 'dark' : 'light'} theme`}>
                                    <ThemeIcon className="h-4 w-4" />
                                </button>
                            </div>
                        </div>
                    </header>
                )}

                {notice && (
                    <div className="mb-4 flex items-center justify-between rounded-2xl border border-orange-400/30 bg-orange-500/10 px-4 py-3 text-sm text-orange-100">
                        <span>{notice}</span>
                        <button type="button" onClick={() => setNotice('')} className="text-orange-200">Dismiss</button>
                    </div>
                )}

                <Routes>
                    <Route path="/" element={<HomePage bootstrap={bootstrap} navigate={navigate} onCoachAction={runCoachAction} theme={theme} onToggleTheme={onToggleTheme} />} />
                    <Route path="/practice" element={
                        <PracticePage
                            bootstrap={bootstrap}
                            busy={busy}
                            onStart={(payload) => onAction(async () => setPracticeSession(await startPractice(payload)))}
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
                    <Route path="/community" element={<CommunityPage community={community} theme={theme} />} />
                    <Route path="/progress" element={<CommunityPage community={community} theme={theme} />} />
                    <Route path="/profile" element={
                        <ProfilePage
                            bootstrap={bootstrap}
                            busy={busy}
                            onSave={async (payload) => {
                                try {
                                    await updateProfile(payload);
                                    await onRefresh();
                                } catch (error) {
                                    setNotice(error?.response?.data?.message || error?.response?.data?.errors?.old_password?.[0] || error?.response?.data?.errors?.new_password?.[0] || 'Unable to update profile.');
                                    throw error;
                                }
                            }}
                            onChangePassword={async (payload) => {
                                try {
                                    await updateStudentPassword(payload);
                                } catch (error) {
                                    setNotice(error?.response?.data?.message || error?.response?.data?.errors?.old_password?.[0] || error?.response?.data?.errors?.new_password?.[0] || 'Unable to update password.');
                                    throw error;
                                }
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

            <div className="pointer-events-none fixed bottom-[5.4rem] left-1/2 z-40 w-[calc(100%-1.5rem)] max-w-md -translate-x-1/2 px-1">
                <div className="flex justify-end">
                    <button
                        type="button"
                        onClick={() => setViniOpen(true)}
                        className="pointer-events-auto inline-flex items-center gap-2 rounded-full border border-orange-400/30 bg-orange-500 px-4 py-3 text-sm font-semibold text-white shadow-xl shadow-orange-500/30"
                    >
                        <MessageSquare className="h-4 w-4" />
                        <span>Ask Vini</span>
                    </button>
                </div>
            </div>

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
                    onClose={() => setMockIntro(null)}
                    onStart={() => onAction(async () => {
                        setMockSubmittedView('result');
                        setMockAttempt(await startMock(mockIntro.payload.mock_id));
                        setMockIntro(null);
                    })}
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

function HomePage({ bootstrap, navigate, onCoachAction }) {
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
    const resolvedHomeBanners = Array.isArray(homeUi.banners) && homeUi.banners.length
        ? homeUi.banners
        : homeBannerCards;
    const resolvedExamCategories = Array.isArray(homeUi.exam_categories) && homeUi.exam_categories.length
        ? homeUi.exam_categories
        : homeExamCategories;
    const homePerformanceCards = [
        { icon: CheckCircle2, label: 'Accuracy', value: `${overview.accuracy || 0}%` },
        { icon: Sparkles, label: 'Readiness', value: `${readiness.score || 0}%` },
        { icon: Flame, label: 'Streak', value: `${overview.streak || 0} Days` },
        { icon: Trophy, label: 'Mock Avg', value: `${overview.mock_average || 0}` },
    ];
    const categoryIcons = [Layers3, BadgeInfo, Gauge, ClipboardCheck];

    const openHomeMentor = () => {
        if (onCoachAction) {
            onCoachAction(coachActionType, resolveCoach(bootstrap)?.primary_cta?.payload || recommendation.payload || {});
            return;
        }

        navigate(derivePath(coachActionType));
    };
    const openHomeMock = () => navigate('/mock?view=full');

    const handleBannerPress = (banner) => {
        if (banner?.action_type === 'profile') {
            navigate('/profile');
            return;
        }

        if (banner?.action_type === 'practice_resume' && banner?.payload?.session_id) {
            onCoachAction?.(banner.action_type, banner.payload);
            return;
        }

        if (String(banner?.action_type || '').includes('revision')) {
            navigate('/revision');
            return;
        }

        if (banner?.action_type === 'mock_center' || banner?.action_type === 'mock') {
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

        navigate('/mock');
    };

    useEffect(() => {
        if (bannerPaused || resolvedHomeBanners.length <= 1) {
            return undefined;
        }

        const interval = window.setInterval(() => {
            setBannerIndex((current) => (current + 1) % resolvedHomeBanners.length);
        }, 3000);

        return () => window.clearInterval(interval);
    }, [bannerPaused, resolvedHomeBanners.length]);

    return (
        <div className="space-y-4 pb-12">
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
                {homePerformanceCards.map(({ icon: Icon, label, value }) => (
                    <div key={label} className="home-stat-card">
                        <span className="home-stat-card__shine" />
                        <div className="home-stat-card__icon-wrap">
                            <Icon className="home-stat-card__icon" />
                        </div>
                        <p className="home-stat-card__label">{label}</p>
                        <p className="home-stat-card__value">{value}</p>
                    </div>
                ))}
            </div>

            <button type="button" className="home-action-card home-action-card--mentor" onClick={openHomeMentor}>
                <div className="max-w-[66%]">
                    <h3 className="home-action-card__title">{coachHeadline}</h3>
                    <p className="home-action-card__subtitle">{coachSummary}</p>
                    {coach && coachWhySummary && coachWhySummary !== coachSummary ? <p className="home-action-card__subtitle mt-2 opacity-90">{coachWhySummary}</p> : null}
                    {coachWeeklyReview ? (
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
                    <span className="home-action-card__button">{coachPrimaryLabel}</span>
                </div>
                <div className="home-action-card__visual">
                    <div className="home-action-card__panel home-action-card__panel--back" />
                    <div className="home-action-card__panel home-action-card__panel--front">
                        <Sparkles className="home-action-card__icon" />
                    </div>
                </div>
            </button>

            <button type="button" className="home-action-card home-action-card--mock" onClick={openHomeMock}>
                <div className="max-w-[66%]">
                    <h3 className="home-action-card__title">Full Mock Test</h3>
                    <p className="home-action-card__subtitle">100 Qs | 90 mins</p>
                    <span className="home-action-card__button">Start Mock</span>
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

function PracticePage({ bootstrap, busy, onStart }) {
    const subjects = bootstrap.catalog.subjects || [];
    const mentorUi = bootstrap.ui?.mentor || {};
    const hero = mentorUi.hero || {};
    const miniCards = mentorUi.mini_cards || [];
    const subjectCards = mentorUi.subject_cards || [];
    const [selectedSubjectDetail, setSelectedSubjectDetail] = useState(null);
    const [mentorScrollY, setMentorScrollY] = useState(0);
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
        return <SubjectMentorScreen detail={selectedSubjectDetail} busy={busy} onBack={closeSubjectDetail} onStart={onStart} />;
    }

    return (
        <div className="mentor-page">
            <div className="mentor-page__heading">
                <h1 className="mentor-page__title">Mentor</h1>
                <p className="mentor-page__subtitle">Improve your performance with AI guidance</p>
            </div>

            <section className="mentor-page__section">
                <p className="mentor-page__section-title">Suggested Practice</p>

                <article className="mentor-hero">
                    <div className="mentor-hero__topline">
                        <span className="mentor-hero__badge">{hero.eyebrow || 'Recommended for you'}</span>
                        <button type="button" className="mentor-hero__why">Why this?</button>
                    </div>
                    <div className="mentor-hero__header">
                        <div>
                            <h2 className="mentor-hero__title">{hero.title || 'AI Recommended'}</h2>
                            <p className="mentor-hero__copy">{hero.copy || 'Based on your recent performance'}</p>
                        </div>
                        <div className="mentor-hero__heart">
                            <Heart className="h-5 w-5" />
                        </div>
                    </div>
                    <div className="mentor-hero__focus">
                        <p className="mentor-hero__subject">{hero.subject || subjects[0]?.name || 'Focused Practice'}</p>
                        <p className="mentor-hero__topic">{hero.topic || 'Next best topic'}</p>
                        <div className="mentor-hero__meta-row">
                            <span className="mentor-hero__tag">{hero.tag || 'Weak Topic'}</span>
                            <span className="mentor-hero__meta">{hero.meta || '10 Questions | 9 mins'}</span>
                        </div>
                    </div>
                    <div className="mentor-hero__progress">
                        <span className="mentor-hero__progress-fill mentor-hero__progress-fill--strong" style={{ width: `${Math.max(18, Math.min(100, hero.progress || 62))}%` }} />
                    </div>
                    <button type="button" disabled={busy || !hero.payload} onClick={() => hero.payload && onStart(hero.payload)} className="mentor-button mentor-button--primary">
                        Start Practice <ArrowRight className="h-3.5 w-3.5" />
                    </button>
                </article>

                <div className="mentor-mini-grid">
                    {miniCards.map((card) => (
                        <article key={card.title} className={clsx('mentor-mini-card', `mentor-mini-card--${card.tone}`)}>
                            <div className={clsx('mentor-mini-card__icon', `mentor-mini-card__icon--${card.tone}`)}>
                                {renderMentorMiniIcon(card.title)}
                            </div>
                            <p className="mentor-mini-card__eyebrow">{card.eyebrow}</p>
                            <h3 className="mentor-mini-card__title">{card.title}</h3>
                            <p className="mentor-mini-card__desc">{card.description}</p>
                            <p className="mentor-mini-card__meta">{card.meta}</p>
                            {card.note ? <p className="mentor-mini-card__meta">{card.note}</p> : null}
                            <button
                                type="button"
                                disabled={busy || !card.payload}
                                onClick={() => card.payload && onStart(card.payload)}
                                className={clsx('mentor-button mentor-button--secondary', `mentor-button--${card.tone}`)}
                            >
                                {card.cta}
                            </button>
                        </article>
                    ))}
                </div>
            </section>

            <section className="mentor-page__section">
                <p className="mentor-page__section-title">Improve by Subject</p>
                <div className="mentor-subject-grid">
                    {subjectCards.map((card) => (
                        <article
                            key={card.subject_id || card.title}
                            role="button"
                            tabIndex={0}
                            onClick={() => openSubjectDetail(card)}
                            onKeyDown={(event) => {
                                if (event.key === 'Enter' || event.key === ' ') {
                                    event.preventDefault();
                                    openSubjectDetail(card);
                                }
                            }}
                            className={clsx('mentor-subject-card', `mentor-subject-card--${card.tone}`)}
                        >
                            <div className="mentor-subject-card__head">
                                <span className={clsx('mentor-subject-card__dot', `mentor-subject-card__dot--${card.tone}`)} aria-hidden="true">
                                    {renderMentorSubjectIcon(card.title)}
                                </span>
                                <h3 className="mentor-subject-card__title">{card.title}</h3>
                            </div>
                            <p className="mentor-subject-card__weakness">Weakness: {card.trendLabel || 'Recovering'}</p>
                            <p className="mentor-subject-card__improvement">+{card.improvement} marks improve possible</p>
                            <button
                                type="button"
                                disabled={busy}
                                onClick={(event) => {
                                    event.stopPropagation();
                                    openSubjectDetail(card);
                                }}
                                className={clsx('mentor-button mentor-button--subject', `mentor-button--${card.tone}`)}
                            >
                                Practice <ArrowRight className="h-3.5 w-3.5" />
                            </button>
                        </article>
                    ))}
                </div>
            </section>
        </div>
    );
}

function SubjectMentorScreen({ detail, busy, onBack, onStart }) {
    const progressOffset = 226.08 - ((detail.readiness || 58) / 100) * 226.08;

    return (
        <div className="subject-mentor">
            <button type="button" onClick={onBack} className="subject-mentor__back">
                <ArrowLeft className="h-4 w-4" />
                <span>Back</span>
            </button>

            <div className="subject-mentor__heading">
                <h1 className="subject-mentor__title">{detail.title}</h1>
                <p className="subject-mentor__subtitle">Improve this subject with AI guidance</p>
            </div>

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
                                    {detail.trendLabel} <TrendingUp className="h-3 w-3 shrink-0" />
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

function MockPage({ bootstrap, onStart, onResumeMock, onOpenSubmittedAttempt, onStartPractice, onReattemptMock }) {
    const location = useLocation();
    const [searchTerm, setSearchTerm] = useState('');
    const [mockView, setMockView] = useState('overview');
    const [subjectFilter, setSubjectFilter] = useState('All');
    const [topicFilter, setTopicFilter] = useState('All');
    const [toast, setToast] = useState('');
    const mockUi = bootstrap.ui?.mock_center || {};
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
    const showSoonToast = () => setToast('No live item is available for this section yet.');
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
        <div className="relative space-y-4 pb-20">
            <div className="mb-2">
                <h2 className="text-2xl font-bold text-white">Mock Center</h2>
                {isSubscreen ? (
                    <p className="mt-1 text-[1.05rem] font-medium text-slate-400">{getMockViewLabel(mockView)}</p>
                ) : (
                    <p className="mt-1 text-sm text-slate-400">Pick the right test, track earlier attempts, and jump into the next mock.</p>
                )}
            </div>

            <div className="flex items-center gap-2">
                {isSubscreen && (
                    <button
                        type="button"
                        onClick={() => {
                            setMockView('overview');
                            setSearchTerm('');
                        }}
                        className="inline-flex h-11 items-center gap-1 rounded-2xl border border-white/10 bg-white/5 px-3 text-sm font-medium text-white transition duration-100 hover:bg-white/10 active:scale-[0.97] active:opacity-90"
                    >
                        <ChevronLeft className="h-4 w-4" />
                        <span>Back</span>
                    </button>
                )}
                <div className="relative flex-1">
                    <input
                        type="text"
                        placeholder="Search Tests..."
                        value={searchTerm}
                        onChange={(event) => setSearchTerm(event.target.value)}
                        className="w-full rounded-3xl border border-white/10 bg-white/6 px-4 py-3 text-sm text-white placeholder-slate-400 outline-none transition duration-200 hover:bg-white/8 focus:border-orange-400/60 focus:ring-2 focus:ring-orange-500/20"
                    />
                    <Search className="absolute right-4 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-500" />
                </div>
            </div>

            {!isSubscreen && (
                <>
                    <div className="rounded-[32px] bg-gradient-to-br from-orange-500 to-orange-600 p-4 shadow-2xl shadow-orange-500/20">
                        <div className="mb-3 flex items-start justify-between gap-3">
                            <h3 className="text-lg font-bold text-white">{fullMocks[0]?.title || 'Mock Library'}</h3>
                            <span className="inline-flex rounded-full border border-white/50 bg-white/25 px-3 py-1 text-xs font-semibold text-white">
                                {fullMocks[0]?.action_type === 'resume_mock' ? 'PAUSED' : fullMocks.length > 0 ? 'READY' : 'BUILDING'}
                            </span>
                        </div>
                        <p className="mb-1 text-sm text-white/90">{fullMocks[0]?.meta || 'Publish active mocks from admin to surface them here.'}</p>
                        <p className="text-xs text-white/75">{fullMocks[0]?.difficulty ? `${fullMocks[0].difficulty} difficulty` : 'Student-ready library syncs from admin data.'}</p>
                        <p className="mb-1 text-xs text-white/75">{fullMocks[0]?.action_type === 'resume_mock' ? 'Paused mock detected. Resume from your saved progress.' : fullMocks[0]?.action_type === 'mock' ? 'Based on your active mock library' : 'Real exam and topic data is wired here.'}</p>
                        {fullMocks[0]?.action_type === 'resume_mock' && (
                            <div className="mb-3 inline-flex rounded-full border border-white/35 bg-white/15 px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.2em] text-white">
                                Paused • Resume Test
                            </div>
                        )}
                        {fullMocks[0]?.action_type === 'submitted_mock' ? (
                            <div className="mt-4 space-y-2">
                                <button
                                    type="button"
                                    onClick={() => handleMockItemAction(fullMocks[0], 'reattempt')}
                                    className="w-full rounded-2xl bg-white py-3 text-sm font-semibold text-orange-600 transition duration-100 hover:bg-white/90 active:scale-[0.97] active:opacity-90"
                                >
                                    Reattempt
                                </button>
                                <div className="grid grid-cols-2 gap-2">
                                    <button type="button" onClick={() => handleMockItemAction(fullMocks[0], 'result')} className="rounded-2xl border px-3 py-2.5 text-sm font-semibold transition duration-100 active:scale-[0.97]" style={{ borderColor: 'rgba(255,255,255,0.35)', background: 'rgba(255,255,255,0.22)', color: '#ffffff' }}>Analyse Result</button>
                                    <button type="button" onClick={() => handleMockItemAction(fullMocks[0], 'explanation')} className="rounded-2xl border px-3 py-2.5 text-sm font-semibold transition duration-100 active:scale-[0.97]" style={{ borderColor: 'rgba(250,232,255,0.55)', background: 'rgba(255,255,255,0.28)', color: '#ffffff' }}>Explanation</button>
                                </div>
                            </div>
                        ) : (
                            <button
                                type="button"
                                onClick={() => handleMockItemAction(fullMocks[0])}
                                className="w-full rounded-2xl bg-white py-3 text-sm font-semibold text-orange-600 transition duration-100 hover:bg-white/90 active:scale-[0.97] active:opacity-90"
                            >
                                {fullMocks[0]?.cta_label || (fullMocks[0]?.action_type === 'resume_mock' ? 'Resume Test' : fullMocks[0]?.action_type === 'mock' ? 'Start Mock' : 'Open Library')}
                            </button>
                        )}
                    </div>

                    <div className="grid grid-cols-2 gap-3">
                        {mockTypeOptions.map(({ id, label, subtitle, icon: Icon }) => (
                            <button
                                key={id}
                                type="button"
                                onClick={() => {
                                    setMockView(id);
                                    setSearchTerm('');
                                }}
                                className="rounded-3xl border border-white/10 bg-white/5 p-3.5 text-left transition duration-100 hover:border-white/20 hover:bg-white/8 active:scale-[0.97] active:opacity-90"
                            >
                                <Icon className="mb-2 h-5 w-5 text-orange-300" />
                                <p className="text-sm font-semibold text-white">{label}</p>
                                <p className="mt-1 text-xs text-slate-400">{subtitle}</p>
                            </button>
                        ))}
                    </div>

                    <div className="px-4 pt-5">
                        <div className="mb-3 flex items-center justify-between gap-3">
                            <h3 className="text-base font-semibold text-white">Previous Attempts</h3>
                            <button
                                type="button"
                                onClick={showSoonToast}
                                className="rounded-full border border-white/10 bg-white/5 px-3 py-1.5 text-xs font-semibold text-white transition duration-100 hover:bg-white/8 active:scale-[0.97] active:opacity-90"
                            >
                                AI Analysis
                            </button>
                        </div>
                        <div className="space-y-2.5">
                            {previousAttempts.length === 0 && (
                                <div className="rounded-xl border border-dashed border-white/10 bg-white/5 px-4 py-5 text-sm text-slate-300">
                                    No mock attempts yet. Start your first real mock from the library below.
                                </div>
                            )}
                            {previousAttempts.map((attempt) => (
                                <button
                                    type="button"
                                    key={attempt.id || attempt.title}
                                    onClick={() => handleMockItemAction(attempt)}
                                    className="flex w-full items-center justify-between rounded-xl border border-white/10 bg-white/5 px-3 py-3 text-left transition duration-100 hover:bg-white/8 active:scale-[0.97] active:opacity-90"
                                >
                                    <div className="flex items-center gap-2.5">
                                        <div className="flex h-9 w-9 items-center justify-center rounded-lg border border-white/10 bg-white/6">
                                            <ClipboardCheck className="h-4 w-4 text-white" />
                                        </div>
                                        <div className="flex flex-col">
                                            <span className="text-sm font-semibold text-white">{attempt.title}</span>
                                            <span className="text-xs text-slate-400">{attempt.date}</span>
                                        </div>
                                    </div>
                                    <div className="flex flex-col items-end">
                                        <span className="text-sm font-semibold text-white">{attempt.score}</span>
                                        <span className="text-xs text-slate-400">{attempt.trend}</span>
                                    </div>
                                </button>
                            ))}
                        </div>
                    </div>
                </>
            )}

            {isSubscreen && (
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
                        <FullMockCard key={item.title} item={item} onStart={onStart} />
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
                                ? 'border-white/20 bg-white/10 text-white'
                                : 'border-white/10 bg-white/5 text-slate-300 hover:bg-white/8'
                        )}
                    >
                        {tab}
                    </button>
                ))}
            </div>

            <div className="mt-3 space-y-3">
                {renderedGroups.length ? renderedGroups.map(([group, items]) => (
                    <div key={group} className="space-y-2.5">
                        <h3 className="text-sm font-semibold text-white">{group}</h3>
                        <div className="space-y-2.5">
                            {items.map((item) => (
                                <MockActionCard key={`${group}-${item.title}`} item={item} onStart={onStart} />
                            ))}
                        </div>
                    </div>
                )) : (
                    <div className="rounded-3xl border border-dashed border-white/10 bg-white/5 px-4 py-6 text-sm text-slate-300">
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
            className="mock-card w-full cursor-pointer rounded-[14px] p-[14px] text-left transition duration-100 hover:bg-white/8 focus:outline-none focus:ring-2 focus:ring-orange-500/30 active:scale-[0.97] active:opacity-90"
        >
            <p className="text-[15px] font-semibold text-white">{item.title}</p>
            <p className="mt-1.5 text-sm text-slate-300">{item.meta}</p>
            {item.difficulty ? <p className="mt-1 text-sm text-slate-400">{item.difficulty}</p> : null}
            {isPaused ? <div className="mt-2 inline-flex rounded-full border border-sky-300/30 bg-sky-400/12 px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.18em] text-sky-100">Paused • Resume Test</div> : null}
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
    const handleStart = (action = null) => onStart(item, action);
    const isPaused = item?.action_type === 'resume_mock' || item?.attempt_status === 'paused';
    const isCompleted = item?.action_type === 'submitted_mock' || item?.attempt_status === 'submitted';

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
                        className="w-full rounded-2xl bg-orange-500 px-4 py-2.5 text-sm font-semibold text-white transition duration-100 hover:bg-orange-400 active:scale-[0.97] active:brightness-110"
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
                            style={{ borderColor: 'var(--border-strong)', background: 'var(--surface-soft)', color: 'var(--text-strong)' }}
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
                            style={{ borderColor: 'rgba(217,70,239,0.24)', background: 'rgba(217,70,239,0.12)', color: 'var(--text-strong)' }}
                        >
                            Explanation
                        </button>
                    </div>
                </div>
            ) : (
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

function getMockViewLabel(mockView) {
    if (mockView === 'full') return 'Full Mock';
    if (mockView === 'subject') return 'Subject';
    if (mockView === 'topic') return 'Topic';
    if (mockView === 'pyq') return 'PYQ';
    return '';
}

function RevisionPage({ bootstrap, busy, onStartRevision }) {
    const questionIds = bootstrap.revision_queue.map((item) => item.question_id);

    return (
        <div className="space-y-5">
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
                    <div key={key} className="mode-card">
                        <p className="text-sm font-semibold text-white">{label}</p>
                        <p className="mt-2 text-2xl font-semibold text-orange-300">{bootstrap.revision_queue.filter((item) => item.source === key || item.status === key).length}</p>
                    </div>
                ))}
            </div>

            <SectionCard title="Smart Revision Queue" icon={History}>
                <div className="space-y-3">
                    {bootstrap.revision_queue.map((item) => (
                        <div key={item.id} className="rounded-2xl border border-white/8 bg-slate-950/40 p-4">
                            <div className="flex items-center justify-between gap-3">
                                <div>
                                    <p className="text-sm font-semibold text-white">{item.subject} • {item.topic}</p>
                                    <p className="mt-1 text-xs text-slate-300">{labelize(item.source)} • {item.estimated_time}</p>
                                </div>
                                <span className="rounded-full bg-orange-500/15 px-3 py-1 text-[10px] uppercase tracking-[0.2em] text-orange-200">{item.due_at || 'Ready'}</span>
                            </div>
                        </div>
                    ))}
                </div>
            </SectionCard>
        </div>
    );
}

function CommunityPage({ community }) {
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
            <div className="community-heading">
                <h1 className="community-heading__title">Community</h1>
                <p className="community-heading__subtitle">Ask doubts, filter by subject, and keep track of solved discussions.</p>
            </div>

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

function ProfilePage({ bootstrap, busy, onSave, onChangePassword, onLogout }) {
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

        await onSave(payload);
        setNotice('Profile updated successfully.');
        setScreen('main');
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
                                    onClick={() => setNotice('Upgrade plans are available in the premium section.')}
                                    className="shrink-0 rounded-full px-3 py-1 text-[11px] font-semibold transition duration-150 active:scale-[0.98]"
                                    style={{ background: 'var(--surface-soft)', color: 'var(--text-strong)', border: '1px solid var(--border-strong)' }}
                                >
                                    Upgrade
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

function ProfileSubScreen({ title, onBack, children, footer }) {
    return (
        <div className="space-y-4 pb-24">
            <div className="flex items-center gap-3">
                <button
                    type="button"
                    onClick={onBack}
                    className="inline-flex h-10 items-center gap-2 rounded-[12px] border px-3 text-sm font-medium transition duration-150 active:scale-[0.98]"
                    style={{ background: 'var(--panel)', borderColor: 'var(--border-strong)', color: 'var(--text-strong)', boxShadow: 'var(--shadow)' }}
                >
                    <ArrowLeft className="h-4 w-4" />
                    <span>Back</span>
                </button>
                <h2 className="text-[22px] font-bold" style={{ color: 'var(--text-strong)' }}>{title}</h2>
            </div>

            <section className="space-y-4 rounded-[20px] border p-4" style={{ background: 'var(--panel)', borderColor: 'var(--border-strong)', boxShadow: 'var(--shadow)' }}>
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
        <section className="glass-panel rounded-[30px] p-4">
            <div className="mb-4 flex items-center justify-between gap-3">
                <div className="flex items-center gap-3">
                    <div className="icon-slab">
                        <Icon className="h-4 w-4" />
                    </div>
                    <h2 className="text-base font-semibold text-white">{title}</h2>
                </div>
                {actionLabel && (
                    <button type="button" onClick={onAction} className="inline-flex items-center gap-2 rounded-full border border-white/8 bg-white/5 px-3 py-2 text-xs font-medium text-slate-200">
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
        <nav className="fixed bottom-4 left-1/2 z-40 w-[calc(100%-1.5rem)] max-w-md -translate-x-1/2 rounded-[30px] border border-white/8 bg-slate-950/85 px-2 py-2 shadow-2xl shadow-black/40 backdrop-blur-xl">
            <div className="grid grid-cols-5 gap-1">
                {navItems.map((item) => {
                    const Icon = item.icon;
                    const active = normalizedPath === item.path;
                    return (
                        <Link key={item.path} to={item.path} className={clsx('flex flex-col items-center rounded-[22px] px-1 py-2 text-[9px] font-semibold', active ? 'bg-orange-500 text-white shadow-lg shadow-orange-500/25' : 'text-slate-300')}>
                            <Icon className="mb-1 h-4 w-4" />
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
    if (String(actionType).includes('revision')) return '/revision';
    if (String(actionType).includes('mock')) return '/mock';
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
        easy_mistake: '!',
        time_issue: '⏱',
        guessing: '⚡',
        skipping: '⚡',
    };
    const insights = (analysisUi.insights || []).map((insight) => ({
        icon: insightIcons[insight.type] || '•',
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
        cutoffRangeText: 'Expected Cutoff: 95 – 105',
        legacyBelowText: belowText,
        legacyClearText: clearText,
        scorePercent,
        cutoffAvailable,
        cutoffStartPercent,
        cutoffEndPercent,
        sections,
        weakTopics,
        legacyInsights: [
            { icon: '↗', title: 'Focus on: Algebra Formulas', subtitle: 'Revise →' },
        ],
        resolvedCutoffRangeText: cutoffRangeText,
        belowText,
        clearText,
        insights,
        nextSteps,
        askAiLines,
    };
}

function MockIntroSheet({ mock, onClose, onStart }) {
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

                    <div className="mt-5 grid grid-cols-2 gap-3">
                        <button type="button" onClick={onClose} className="secondary-cta justify-center">Cancel</button>
                        <button type="button" disabled={!agreed} onClick={onStart} className="primary-cta justify-center disabled:cursor-not-allowed disabled:opacity-50">Agree & Start</button>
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
                    setSummaryReason('Time is over. Review the summary and submit your test.');
                    setSummaryOpen(true);
                    return 0;
                }
                return current - 1;
            });
        }, 1000);
        return () => window.clearInterval(timer);
    }, [attempt.status, summaryOpen]);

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
                        </div>
                        <div className="mt-5 grid grid-cols-2 gap-3">
                            <button type="button" onClick={() => !summaryReason.startsWith('Time is over') && !summaryReason.includes('submitted automatically') && setSummaryOpen(false)} className="secondary-cta justify-center" disabled={summaryReason.startsWith('Time is over') || summaryReason.includes('submitted automatically')}>Back to Exam</button>
                            <button type="button" onClick={onSubmit} disabled={busy} className="primary-cta justify-center">Submit Test</button>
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
