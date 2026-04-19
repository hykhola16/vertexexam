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
    loadBootstrap,
    loadDoubtThread,
    loadDoubts,
    startMock,
    startPractice,
    submitMock,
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

const homeBannerCards = [
    {
        eyebrow: 'New Mock Test Live',
        title: 'New Mock Test Live!',
        subtitle: 'Fresh exam-pattern practice with exam-like pressure and tighter analysis.',
        cta: 'Start Now',
        tone: 'blue',
    },
    {
        eyebrow: 'Boost Accuracy',
        title: 'Sharpen your weak topics',
        subtitle: 'Get faster improvement with guided practice and topic-first revision.',
        cta: 'Improve Score',
        tone: 'orange',
    },
    {
        eyebrow: 'Weekly Sprint',
        title: '7-day rank booster',
        subtitle: 'Follow a compact schedule built around mock, mentor, and revision.',
        cta: 'Join Sprint',
        tone: 'violet',
    },
    {
        eyebrow: 'Referral Bonus',
        title: 'Invite friends, earn rewards',
        subtitle: 'Unlock AI coins and premium days by growing your study circle.',
        cta: 'Invite Now',
        tone: 'green',
    },
];

const homeExamCategories = [
    { title: 'HSSC Group D', status: 'Active', icon: ClipboardCheck, active: true },
    { title: 'HSSC Group C', status: 'Coming Soon', icon: BookOpen, active: false },
    { title: 'HTET', status: 'Coming Soon', icon: Trophy, active: false },
    { title: 'SSC', status: 'Coming Soon', icon: Target, active: false },
];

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

const mockOverviewAttempts = [
    { title: 'Mock #12', date: '12 Apr 2026', score: '68%', trend: 'Improving' },
    { title: 'Signal Test', date: '10 Apr 2026', score: '75%', trend: 'Improving' },
    { title: 'Network Mock 2', date: '08 Apr 2026', score: '82%', trend: 'Stable' },
];

const fullMockCards = [
    { title: 'Telecom Full Mock 1', meta: '100 Qs | 90 mins', difficulty: 'Medium' },
    { title: 'Telecom Full Mock 2', meta: '100 Qs | 90 mins', difficulty: 'Hard' },
    { title: 'Telecom Full Mock 3', meta: '100 Qs | 90 mins', difficulty: 'Medium' },
    { title: 'Telecom Full Mock 4', meta: '100 Qs | 90 mins', difficulty: 'Easy' },
];

const mockFilterTabs = ['All', 'English', 'Mathematics', 'Reasoning', 'History', 'Polity', 'Geography', 'Haryana GK', 'Hindi', 'Computer'];

const subjectMockGroups = {
    English: [
        { title: 'English Mock 1', meta: '30 Qs | 25 mins', difficulty: 'Medium' },
        { title: 'English Mock 2', meta: '30 Qs | 25 mins', difficulty: 'Medium' },
    ],
    Mathematics: [
        { title: 'Math Mock 1', meta: '30 Qs | 25 mins', difficulty: 'Medium' },
        { title: 'Math Mock 2', meta: '30 Qs | 25 mins', difficulty: 'Medium' },
    ],
    Reasoning: [
        { title: 'Reasoning Mock 1', meta: '30 Qs | 25 mins', difficulty: 'Medium' },
        { title: 'Reasoning Mock 2', meta: '30 Qs | 25 mins', difficulty: 'Medium' },
    ],
};

const topicMockGroups = {
    English: [
        { title: 'Idioms & Phrases', meta: '10 Qs | 8 mins', difficulty: 'Medium' },
        { title: 'Tense', meta: '10 Qs | 8 mins', difficulty: 'Medium' },
        { title: 'Error Detection', meta: '10 Qs | 8 mins', difficulty: 'Medium' },
    ],
    Mathematics: [
        { title: 'Profit & Loss', meta: '10 Qs | 8 mins', difficulty: 'Medium' },
        { title: 'Percentage', meta: '10 Qs | 8 mins', difficulty: 'Medium' },
        { title: 'Trigonometry', meta: '10 Qs | 8 mins', difficulty: 'Medium' },
    ],
    Reasoning: [
        { title: 'Seating Arrangement', meta: '10 Qs | 8 mins', difficulty: 'Medium' },
        { title: 'Blood Relation', meta: '10 Qs | 8 mins', difficulty: 'Medium' },
        { title: 'Coding-Decoding', meta: '10 Qs | 8 mins', difficulty: 'Medium' },
    ],
};

const pyqMockCards = [
    { title: 'HSSC Group D 2021 - 22 Aug Morning', meta: 'Based on real exam' },
    { title: 'HSSC Group D 2021 - 22 Aug Evening', meta: 'Based on real exam' },
    { title: 'HSSC Group D 2022 - 23 Aug Morning', meta: 'Based on real exam' },
    { title: 'HSSC Group D 2022 - 23 Aug Evening', meta: 'Based on real exam' },
];

const mentorMiniCards = [
    {
        eyebrow: 'Suggested by AI',
        title: 'Coverage Gap',
        description: 'Reviewing missed topics',
        meta: '10 Questions | 8 mins',
        cta: 'Review Gaps',
        tone: 'blue',
        icon: CircleAlert,
        subjectHints: ['English'],
        topicHints: ['Error Detection'],
        mode: 'topic',
    },
    {
        eyebrow: 'Suggested by AI',
        title: 'Smart Practice Set',
        description: 'Improve overall score',
        meta: '50 Questions | 45 mins',
        cta: 'Boost Score',
        tone: 'violet',
        icon: Sparkles,
        subjectHints: ['Mathematics', 'Reasoning'],
        topicHints: [],
        mode: 'mixed',
    },
];

const mentorSubjectCards = [
    { title: 'English', improvement: 2, tone: 'blue', icon: BookOpen, subjectHints: ['English'], topicHints: ['Error Detection'] },
    { title: 'Mathematics', improvement: 4, tone: 'orange', icon: Target, subjectHints: ['Mathematics', 'Math'], topicHints: ['Profit & Loss'] },
    { title: 'Reasoning', improvement: 3, tone: 'green', icon: Brain, subjectHints: ['Reasoning'], topicHints: ['Coding-Decoding'] },
    { title: 'Indian History', improvement: 3, tone: 'violet', icon: Crown, subjectHints: ['History', 'General Awareness', 'General Knowledge'], topicHints: [] },
    { title: 'Polity', improvement: 2, tone: 'blue', icon: ClipboardCheck, subjectHints: ['Polity', 'General Awareness', 'General Knowledge'], topicHints: [] },
    { title: 'Geography', improvement: 2, tone: 'orange', icon: History, subjectHints: ['Geography', 'General Awareness', 'General Knowledge'], topicHints: [] },
    { title: 'Economics', improvement: 2, tone: 'green', icon: Wallet, subjectHints: ['Economics', 'General Awareness', 'General Knowledge'], topicHints: [] },
    { title: 'Hindi', improvement: 2, tone: 'violet', icon: BookOpen, subjectHints: ['Hindi'], topicHints: [] },
    { title: 'Computer', improvement: 3, tone: 'blue', icon: Gauge, subjectHints: ['Computer', 'General Awareness', 'General Knowledge'], topicHints: [] },
    { title: 'Haryana GK', improvement: 4, tone: 'orange', icon: Gift, subjectHints: ['Haryana GK', 'General Awareness', 'General Knowledge'], topicHints: [] },
];

const mentorSubjectDetailMap = {
    English: {
        readiness: 58,
        readinessMeta: '10 Questions | 8 mins',
        trendLabel: 'Improving',
        studyTime: '14 hrs',
        heroMeta: '10 Questions | 8 mins',
        coverageSystem: 'System detected low revision',
        fullMeta: '20 Questions | 20 mins',
    },
    Mathematics: {
        readiness: 63,
        readinessMeta: '12 Questions | 10 mins',
        trendLabel: 'Improving',
        studyTime: '18 hrs',
        heroMeta: '12 Questions | 10 mins',
        coverageSystem: 'Repeated gaps found in revision',
        fullMeta: '20 Questions | 20 mins',
    },
    Reasoning: {
        readiness: 61,
        readinessMeta: '10 Questions | 9 mins',
        trendLabel: 'Improving',
        studyTime: '15 hrs',
        heroMeta: '10 Questions | 9 mins',
        coverageSystem: 'Concept retention needs a quick sprint',
        fullMeta: '20 Questions | 20 mins',
    },
    default: {
        readiness: 56,
        readinessMeta: '10 Questions | 8 mins',
        trendLabel: 'Improving',
        studyTime: '12 hrs',
        heroMeta: '10 Questions | 8 mins',
        coverageSystem: 'System detected low revision',
        fullMeta: '20 Questions | 20 mins',
    },
};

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

function StudentApp() {
    const [bootstrap, setBootstrap] = useState(null);
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState('');
    const [practiceSession, setPracticeSession] = useState(null);
    const [mockAttempt, setMockAttempt] = useState(null);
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

function AppScaffold(props) {
    const location = useLocation();
    const navigate = useNavigate();
    const { bootstrap, busy, notice, setNotice, practiceSession, setPracticeSession, mockAttempt, setMockAttempt, onAction, onRefresh, theme, onToggleTheme } = props;
    const community = useCommunityStore(setNotice);

    const unreadCount = bootstrap.notifications?.length ?? 0;
    const ThemeIcon = theme === 'light' ? Moon : Sun;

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
                    <Route path="/" element={<HomePage bootstrap={bootstrap} navigate={navigate} theme={theme} onToggleTheme={() => setTheme((current) => current === 'light' ? 'dark' : 'light')} />} />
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
                            onStart={(mockId) => onAction(async () => setMockAttempt(await startMock(mockId)))}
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
                                setBusy(true);
                                try {
                                    await updateProfile(payload);
                                    await refreshBootstrap();
                                } catch (error) {
                                    setNotice(error?.response?.data?.message || error?.response?.data?.errors?.old_password?.[0] || error?.response?.data?.errors?.new_password?.[0] || 'Unable to update profile.');
                                    throw error;
                                } finally {
                                    setBusy(false);
                                }
                            }}
                            onChangePassword={async (payload) => {
                                setBusy(true);
                                try {
                                    await updateStudentPassword(payload);
                                } catch (error) {
                                    setNotice(error?.response?.data?.message || error?.response?.data?.errors?.old_password?.[0] || error?.response?.data?.errors?.new_password?.[0] || 'Unable to update password.');
                                    throw error;
                                } finally {
                                    setBusy(false);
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
                <MockPlayer
                    attempt={mockAttempt}
                    busy={busy}
                    onClose={() => setMockAttempt(null)}
                    onAnswer={(payload) => onAction(async () => setMockAttempt(await answerMock(mockAttempt.id, payload)))}
                    onSubmit={() => onAction(async () => setMockAttempt(await submitMock(mockAttempt.id)))}
                    onRefresh={onRefresh}
                />
            )}
        </div>
    );
}

function HomePage({ bootstrap, navigate, theme, onToggleTheme }) {
    const firstName = bootstrap.user.name.split(' ')[0] || 'Student';
    const readinessScore = Math.round(bootstrap.readiness.score || 0);
    const accuracy = bootstrap.overview.accuracy || 0;
    const streak = bootstrap.overview.streak || 0;
    const studyHours = bootstrap.overview.study_hours || 0;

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
                        <h2 className="home-improve-card__title">Improve with a focused session</h2>
                        <p className="home-improve-card__text">{bootstrap.recommendation?.reason || 'Focus on the topic that will move your score fastest.'}</p>
                    </div>
                    <button onClick={() => navigate(bootstrap.recommendation ? derivePath(bootstrap.recommendation.action_type) : '/practice')} className="home-improve-card__cta">Improve Now</button>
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

function PracticePage({ bootstrap, busy, onStart }) {
    const subjects = bootstrap.catalog.subjects || [];
    const [selectedSubjectDetail, setSelectedSubjectDetail] = useState(null);
    const [mentorScrollY, setMentorScrollY] = useState(0);
    const findSubject = (hints = []) => subjects.find((subject) => hints.some((hint) => subject.name.toLowerCase().includes(hint.toLowerCase())));
    const findTopic = (subject, hints = []) => (subject?.topics || []).find((topic) => hints.some((hint) => topic.name.toLowerCase().includes(hint.toLowerCase())));
    const buildPayload = ({ subjectHints = [], topicHints = [], mode = 'subject', questionCount = 10 }) => {
        const subject = findSubject(subjectHints) || subjects[0];
        const topic = findTopic(subject, topicHints);

        return {
            exam_id: bootstrap.catalog.exam_id,
            subject_id: subject?.id,
            topic_id: topic?.id,
            mode: topic ? 'topic' : mode,
            question_count: bootstrap.user.plan_type === 'free' ? Math.min(questionCount, 10) : Math.min(questionCount, 15),
            difficulty: bootstrap.user.plan_type === 'trial' ? 'hard' : 'medium',
            timed: false,
            language: bootstrap.user.preferred_language || 'english',
            explanation_mode: 'smart',
        };
    };
    const heroPayload = buildPayload({ subjectHints: ['Mathematics', 'Math'], topicHints: ['Profit & Loss'], mode: 'topic', questionCount: 10 });
    const openSubjectDetail = (card) => {
        setMentorScrollY(window.scrollY);
        setSelectedSubjectDetail(resolveSubjectMentorDetail(card));
        window.setTimeout(() => window.scrollTo({ top: 0, behavior: 'auto' }), 0);
    };
    const closeSubjectDetail = () => {
        setSelectedSubjectDetail(null);
        window.setTimeout(() => window.scrollTo({ top: mentorScrollY, behavior: 'auto' }), 0);
    };

    if (selectedSubjectDetail) {
        return <SubjectMentorScreen detail={selectedSubjectDetail} busy={busy} onBack={closeSubjectDetail} onStart={onStart} buildPayload={buildPayload} />;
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
                        <span className="mentor-hero__badge">Recommended for you</span>
                        <button type="button" className="mentor-hero__why">Why this?</button>
                    </div>
                    <div className="mentor-hero__header">
                        <div>
                            <h2 className="mentor-hero__title">AI Recommended</h2>
                            <p className="mentor-hero__copy">Based on your recent performance</p>
                        </div>
                        <div className="mentor-hero__heart">
                            <Heart className="h-5 w-5" />
                        </div>
                    </div>
                    <div className="mentor-hero__focus">
                        <p className="mentor-hero__subject">Mathematics</p>
                        <p className="mentor-hero__topic">Profit &amp; Loss</p>
                        <div className="mentor-hero__meta-row">
                            <span className="mentor-hero__tag">Weak Topic</span>
                            <span className="mentor-hero__meta">10 Questions | 9 mins</span>
                        </div>
                    </div>
                    <div className="mentor-hero__progress">
                        <span className="mentor-hero__progress-fill mentor-hero__progress-fill--strong" />
                    </div>
                    <button type="button" disabled={busy} onClick={() => onStart(heroPayload)} className="mentor-button mentor-button--primary">
                        Start Practice <ArrowRight className="h-3.5 w-3.5" />
                    </button>
                </article>

                <div className="mentor-mini-grid">
                    {mentorMiniCards.map((card) => (
                        <article key={card.title} className={clsx('mentor-mini-card', `mentor-mini-card--${card.tone}`)}>
                            <div className={clsx('mentor-mini-card__icon', `mentor-mini-card__icon--${card.tone}`)}>
                                <card.icon className="h-4 w-4" />
                            </div>
                            <p className="mentor-mini-card__eyebrow">{card.eyebrow}</p>
                            <h3 className="mentor-mini-card__title">{card.title}</h3>
                            <p className="mentor-mini-card__desc">{card.description}</p>
                            <p className="mentor-mini-card__meta">{card.meta}</p>
                            <button
                                type="button"
                                disabled={busy}
                                onClick={() => onStart(buildPayload({ subjectHints: card.subjectHints, topicHints: card.topicHints, mode: card.mode, questionCount: 10 }))}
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
                    {mentorSubjectCards.map((card) => (
                        <article
                            key={card.title}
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
                                    <card.icon className="h-3.5 w-3.5" />
                                </span>
                                <h3 className="mentor-subject-card__title">{card.title}</h3>
                            </div>
                            <p className="mentor-subject-card__weakness">Weakness: Medium</p>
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

function SubjectMentorScreen({ detail, busy, onBack, onStart, buildPayload }) {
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
                    onClick={() => onStart(buildPayload({ subjectHints: detail.subjectHints, topicHints: detail.topicHints, mode: 'topic', questionCount: 10 }))}
                    className="subject-mentor__hero-button"
                >
                    Start Practice
                </button>
            </article>

            <article className="subject-mentor__action subject-mentor__action--coverage">
                <div className="subject-mentor__action-head">
                    <div>
                        <h3 className="subject-mentor__action-title">Coverage Gap</h3>
                        <p className="subject-mentor__action-desc">Mixed forgotten topics</p>
                    </div>
                    <div className="subject-mentor__action-icon">
                        <CircleAlert className="h-4 w-4" />
                    </div>
                </div>
                <div className="subject-mentor__action-meta">
                    <span>Suggested by AI</span>
                    <span>Why this?</span>
                </div>
                <p className="subject-mentor__action-note">{detail.coverageSystem}</p>
                <button
                    type="button"
                    disabled={busy}
                    onClick={() => onStart(buildPayload({ subjectHints: detail.subjectHints, topicHints: detail.topicHints, mode: 'topic', questionCount: 10 }))}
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
                    onClick={() => onStart(buildPayload({ subjectHints: detail.subjectHints, topicHints: detail.topicHints, mode: 'mixed', questionCount: 20 }))}
                    className="subject-mentor__action-button subject-mentor__action-button--improvement"
                >
                    Start Practice
                </button>
            </article>
        </div>
    );
}

function resolveSubjectMentorDetail(card) {
    const detail = mentorSubjectDetailMap[card.title] || mentorSubjectDetailMap.default;
    return {
        ...card,
        ...detail,
    };
}

function MockPage() {
    const location = useLocation();
    const [searchTerm, setSearchTerm] = useState('');
    const [mockView, setMockView] = useState('overview');
    const [subjectFilter, setSubjectFilter] = useState('All');
    const [topicFilter, setTopicFilter] = useState('All');
    const [toast, setToast] = useState('');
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
    const showSoonToast = () => setToast('Test attempt will be available soon');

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
                            <h3 className="text-lg font-bold text-white">Live Test</h3>
                            <span className="inline-flex rounded-full border border-white/50 bg-white/25 px-3 py-1 text-xs font-semibold text-white">
                                LIVE SOON
                            </span>
                        </div>
                        <p className="mb-1 text-sm text-white/90">In 3 Days, Sunday 28 Apr 10:00 AM</p>
                        <p className="text-xs text-white/75">12,000+ students registered</p>
                        <p className="mb-3 text-xs text-white/75">Based on real exam pattern</p>
                        <button
                            type="button"
                            onClick={showSoonToast}
                            className="w-full rounded-2xl bg-white py-3 text-sm font-semibold text-orange-600 transition duration-100 hover:bg-white/90 active:scale-[0.97] active:opacity-90"
                        >
                            Register Now
                        </button>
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
                            {mockOverviewAttempts.map((attempt) => (
                                <button
                                    type="button"
                                    key={attempt.title}
                                    onClick={showSoonToast}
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
                    onStart={showSoonToast}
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

function MockPageContent({ mockView, searchTerm, subjectFilter, setSubjectFilter, topicFilter, setTopicFilter, onStart }) {
    const query = searchTerm.trim().toLowerCase();
    const filterItems = (items) => items.filter((item) => !query || item.title.toLowerCase().includes(query));

    if (mockView === 'full') {
        return (
            <div className="px-4">
                <div className="space-y-2.5">
                    {filterItems(fullMockCards).map((item) => (
                        <MockListCard key={item.title} item={item} onStart={onStart} />
                    ))}
                </div>
            </div>
        );
    }

    if (mockView === 'subject') {
        return (
            <MockGroupedContent
                tabs={mockFilterTabs}
                groups={subjectMockGroups}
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
                tabs={mockFilterTabs}
                groups={topicMockGroups}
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
                {filterItems(pyqMockCards).map((item) => (
                    <MockListCard key={item.title} item={item} onStart={onStart} />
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
                                <MockListCard key={`${group}-${item.title}`} item={item} onStart={onStart} />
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
    return (
        <div
            role="button"
            tabIndex={0}
            onClick={onStart}
            onKeyDown={(event) => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    onStart();
                }
            }}
            className="mock-card w-full cursor-pointer rounded-[14px] p-[14px] text-left transition duration-100 hover:bg-white/8 focus:outline-none focus:ring-2 focus:ring-orange-500/30 active:scale-[0.97] active:opacity-90"
        >
            <p className="text-[15px] font-semibold text-white">{item.title}</p>
            <p className="mt-1.5 text-sm text-slate-300">{item.meta}</p>
            {item.difficulty ? <p className="mt-1 text-sm text-slate-400">{item.difficulty}</p> : null}
            <div className="mt-2.5 flex justify-end">
                <button
                    type="button"
                    onClick={(event) => {
                        event.stopPropagation();
                        onStart();
                    }}
                    className="rounded-2xl bg-orange-500 px-4 py-2 text-sm font-semibold text-white transition duration-100 hover:bg-orange-400 active:scale-[0.97] active:brightness-110"
                >
                    Start Test
                </button>
            </div>
        </div>
    );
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
    if (attempt.status === 'submitted') {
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
        <div className="fixed inset-0 z-50 overflow-y-auto bg-slate-950/95 px-4 py-5 backdrop-blur-xl">
            <div className="mx-auto max-w-md">
                <div className="mb-4 flex items-center justify-between rounded-3xl border border-white/8 bg-white/5 px-4 py-4">
                    <div>
                        <p className="text-xs uppercase tracking-[0.25em] text-orange-200/70">{title}</p>
                        <p className="mt-1 text-sm text-white">{subtitle}</p>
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
        <div className="rounded-2xl border border-white/8 bg-slate-950/40 px-4 py-3">
            <p className="text-xs uppercase tracking-[0.2em] text-slate-400">{label}</p>
            <p className="mt-2 text-lg font-semibold text-white">{value}</p>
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

const container = document.getElementById('student-app');

if (container) {
    createRoot(container).render(<StudentApp />);
}
