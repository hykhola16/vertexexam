import React, { useEffect, useMemo, useState } from 'react';
import clsx from 'clsx';
import { useLocation, useNavigate } from 'react-router-dom';
import { ArrowRight, Bell, BookOpen, Brain, CheckCircle2, ChevronDown, ChevronLeft, ChevronRight, CircleAlert, ClipboardCheck, ClipboardList, Clock3, Crown, Filter, Gauge, Gift, History, Home, Layers3, Lock, Minus, Moon, PauseCircle, Search, Sparkles, Sun, Target, TrendingDown, TrendingUp, Trophy, UsersRound, Wallet } from 'lucide-react';
import { HeaderAvatarBadge, StudentDetailHeader, StudentHeaderIconButton, StudentMainHeader, clampPercent, countUnreadNotifications, getAttemptScorePercent, getAttemptStatusLabel, getBackendAttemptStatusLabel, getInitials, getMockViewLabel, toFiniteNumber } from '../app/StudentAppRoot';
import { loadMockCenter } from '../../services/student-api';

function MockPage({ bootstrap, busy, aiMockGenerating = false, theme = 'light', onToggleTheme, onStart, onResumeMock, onOpenSubmittedAttempt, onStartPractice, onOpenUpgrade, onReattemptMock, onGenerateAiMock, onOpenNotifications, notificationUnreadCount = 0 }) {
    const location = useLocation();
    const navigate = useNavigate();
    const [searchTerm, setSearchTerm] = useState('');
    const [mockView, setMockView] = useState('overview');
    const [subjectFilter, setSubjectFilter] = useState('All');
    const [topicFilter, setTopicFilter] = useState('All');
    const [showTypeFilters, setShowTypeFilters] = useState(false);
    const [toast, setToast] = useState('');
    const [mockCenterData, setMockCenterData] = useState(() => bootstrap.ui?.mock_center || {});
    const [attemptHistory, setAttemptHistory] = useState(() => Array.isArray(bootstrap.ui?.mock_center?.previous_attempts) ? bootstrap.ui.mock_center.previous_attempts : []);
    const [attemptHistoryPagination, setAttemptHistoryPagination] = useState(() => ({
        hasMore: Boolean(bootstrap.ui?.mock_center?.previous_attempts_pagination?.has_more),
        nextCursor: bootstrap.ui?.mock_center?.previous_attempts_pagination?.next_cursor || null,
        limit: Number(bootstrap.ui?.mock_center?.previous_attempts_pagination?.limit || 10),
    }));
    const [loadingMoreAttempts, setLoadingMoreAttempts] = useState(false);
    const mockUi = mockCenterData || {};
    const freeModeExperience = bootstrap.ui?.free_mode_experience || {};
    const freeModeEnabled = Boolean(freeModeExperience?.enabled);
    const freeMockExperience = freeModeExperience?.mock || {};
    const fullMocks = useMemo(() => sortMocksByDisplaySequence(mockUi.full_mocks || []), [mockUi.full_mocks]);
    const aiMockCard = mockUi.ai_mock || null;
    const aiSubjectCard = mockUi.ai_subject_mock || null;
    const aiTopicCard = mockUi.ai_topic_mock || null;
    const previousAttempts = attemptHistory;
    const subjectGroups = mockUi.subject_groups || {};
    const topicGroups = mockUi.topic_groups || {};
    const catalogSubjects = mockUi.catalog_subjects || bootstrap.catalog?.subjects || [];
    const pyqMocks = useMemo(() => sortMocksByDisplaySequence(mockUi.pyq_mocks || []), [mockUi.pyq_mocks]);
    const branding = bootstrap.platform?.branding || null;
    const logoUrl = branding?.app_logo_url || branding?.website_logo_url || null;
    const brandInitial = branding?.brand_initial || getInitials(bootstrap.user?.name || 'Vertex Exam').slice(0, 1);
    const unreadCount = Number(notificationUnreadCount || bootstrap.notifications_meta?.unread_count || countUnreadNotifications(bootstrap.notifications || []));
    const firstName = bootstrap.user?.name?.split(' ')?.[0] || 'Student';
    const ThemeIcon = theme === 'light' ? Moon : Sun;
    const query = searchTerm.trim().toLowerCase();
    const lockedMockViews = freeMockExperience?.locked_views || [];

    useEffect(() => {
        if (!toast) return undefined;

        const timeout = window.setTimeout(() => setToast(''), 2000);
        return () => window.clearTimeout(timeout);
    }, [toast]);

    useEffect(() => {
        const controller = new AbortController();

        loadMockCenter({
            signal: controller.signal,
            historyLimit: attemptHistoryPagination.limit,
        }).then((data) => {
            if (controller.signal.aborted) {
                return;
            }

            const nextMockCenter = data?.mock_center || {};
            setMockCenterData(nextMockCenter);
            setAttemptHistory(Array.isArray(nextMockCenter.previous_attempts) ? nextMockCenter.previous_attempts : []);
            setAttemptHistoryPagination({
                hasMore: Boolean(nextMockCenter.previous_attempts_pagination?.has_more),
                nextCursor: nextMockCenter.previous_attempts_pagination?.next_cursor || null,
                limit: Number(nextMockCenter.previous_attempts_pagination?.limit || 10),
            });
        }).catch((error) => {
            if (error?.code !== 'ERR_CANCELED') {
                setToast(error?.response?.data?.message || error?.message || 'Mock history could not be refreshed right now.');
            }
        });

        return () => controller.abort();
    }, []);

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
    const isLockedFreeView = freeModeEnabled && lockedMockViews.includes(mockView);
    const showSoonToast = () => setToast('Test attempt will be available soon');
    const showFreeModeLock = () => setToast(freeMockExperience.locked_message || 'This test type is locked in free mode.');
    const filterBySearch = (item) => {
        if (!query) {
            return true;
        }

        return `${item?.title || ''} ${item?.meta || ''} ${item?.subject_name || ''} ${item?.difficulty || ''}`.toLowerCase().includes(query);
    };
    const resolvedMockAttempts = useMemo(() => buildResolvedMockAttempts(previousAttempts), [previousAttempts]);
    const resolvedAllMockItems = useMemo(
        () => buildResolvedMockLibrary({ fullMocks, subjectGroups, topicGroups, pyqMocks }),
        [fullMocks, subjectGroups, topicGroups, pyqMocks]
    );
    const resolvedFullMockLibraryItems = useMemo(
        () => resolvedAllMockItems.filter((item) => item.typeKey === 'full'),
        [resolvedAllMockItems]
    );
    const listFeaturedMock = useMemo(
        () => resolvedFullMockLibraryItems.find((item) => item.statusFilterKey === 'progress' || item.statusFilterKey === 'paused')
            || resolvedFullMockLibraryItems[0]
            || null,
        [resolvedFullMockLibraryItems]
    );
    const filteredFullMocks = useMemo(() => fullMocks.filter(filterBySearch), [fullMocks, query]);
    const filteredMockAttempts = useMemo(() => resolvedMockAttempts.filter(filterBySearch), [resolvedMockAttempts, query]);
    const visibleMainAttempts = filteredMockAttempts;
    const latestSubmittedFullMock = filteredFullMocks.find((item) => item?.action_type === 'submitted_mock')
        || fullMocks.find((item) => item?.action_type === 'submitted_mock')
        || null;
    const pausedMock = useMemo(
        () => filteredFullMocks.find((item) => item?.action_type === 'resume_mock' || item?.attempt_status === 'paused')
            || fullMocks.find((item) => item?.action_type === 'resume_mock' || item?.attempt_status === 'paused')
            || null,
        [filteredFullMocks, fullMocks]
    );
    const featuredMock = pausedMock || latestSubmittedFullMock || filteredFullMocks[0] || fullMocks[0] || null;
    const featuredMockStatus = getMockOverviewStatus(featuredMock);
    const analysisSummary = useMemo(() => buildMockAnalysisSummary(resolvedMockAttempts), [resolvedMockAttempts]);
    const fullMockMeta = fullMocks[0]?.meta || `${fullMocks.length || '--'} live tests`;
    const firstSubjectMock = Object.values(subjectGroups).flat().find(Boolean) || null;
    const firstTopicMock = Object.values(topicGroups).flat().find(Boolean) || null;
    const mockTypeOptions = [
        { id: 'full', label: 'Full Mock', subtitle: fullMockMeta, count: fullMocks.length, icon: ClipboardCheck, tone: 'purple' },
        { id: 'subject', label: 'Subject Test', subtitle: firstSubjectMock?.meta || `${Object.values(subjectGroups).flat().length || '--'} live tests`, count: Object.values(subjectGroups).flat().length, icon: BookOpen, tone: 'blue' },
        { id: 'topic', label: 'Topic Test', subtitle: firstTopicMock?.meta || `${Object.values(topicGroups).flat().length || '--'} live tests`, count: Object.values(topicGroups).flat().length, icon: Layers3, tone: 'green' },
        { id: 'pyq', label: 'PYQ Test', subtitle: pyqMocks[0]?.meta || (pyqMocks.length ? `${pyqMocks.length} live tests` : 'Previous year questions'), count: pyqMocks.length, icon: History, tone: 'orange' },
    ];
    const closeMockSubscreen = () => {
        setSearchTerm('');
        setShowTypeFilters(false);
        navigate('/mock');
    };
    const mockHeaderActions = (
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
                label={`Profile for ${firstName}`}
                onClick={() => navigate('/profile')}
                className="student-header__desktop-action"
            >
                <HeaderAvatarBadge avatarUrl={bootstrap.user.avatar_url || ''} name={firstName} />
            </StudentHeaderIconButton>
        </>
    );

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
                if (item.can_reattempt === false) {
                    setToast('This mock already has 2 submitted attempts.');
                    return;
                }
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

    const navigateToMockLane = (view) => {
        if (!view || view === 'overview') {
            navigate('/mock');
            return;
        }

        if (freeModeEnabled && view !== (freeMockExperience.allowed_view || 'full') && lockedMockViews.includes(view)) {
            showFreeModeLock();
            return;
        }

        setShowTypeFilters(false);
        navigate(`/mock?view=${view}`);
    };

    const featuredAction = () => {
        if (!featuredMock) {
            showSoonToast();
            return;
        }

        if (featuredMock?.action_type === 'submitted_mock') {
            handleMockItemAction(featuredMock, 'result');
            return;
        }

        handleMockItemAction(featuredMock);
    };

    const loadMoreAttemptHistory = async () => {
        if (!attemptHistoryPagination.hasMore || !attemptHistoryPagination.nextCursor || loadingMoreAttempts) {
            return;
        }

        setLoadingMoreAttempts(true);

        try {
            const data = await loadMockCenter({
                historyCursor: attemptHistoryPagination.nextCursor,
                historyLimit: attemptHistoryPagination.limit,
            });
            const nextMockCenter = data?.mock_center || {};
            const nextAttempts = Array.isArray(nextMockCenter.previous_attempts) ? nextMockCenter.previous_attempts : [];
            let mergedAttempts = [];

            setAttemptHistory((current) => {
                mergedAttempts = [...current, ...nextAttempts];
                return mergedAttempts;
            });
            setMockCenterData((current) => ({
                ...(current || {}),
                ...nextMockCenter,
                previous_attempts: mergedAttempts,
            }));
            setAttemptHistoryPagination({
                hasMore: Boolean(nextMockCenter.previous_attempts_pagination?.has_more),
                nextCursor: nextMockCenter.previous_attempts_pagination?.next_cursor || null,
                limit: Number(nextMockCenter.previous_attempts_pagination?.limit || attemptHistoryPagination.limit || 10),
            });
        } catch (error) {
            setToast(error?.response?.data?.message || error?.message || 'More attempts could not be loaded.');
        } finally {
            setLoadingMoreAttempts(false);
        }
    };

    return (
        <div className="ve-mock-page">
            {isSubscreen ? (
                <StudentDetailHeader
                    tone="mock"
                    title={getMockViewLabel(mockView)}
                    subtitle="Practice mocks with live library data."
                    onBack={closeMockSubscreen}
                    rightContent={<div className="student-main-header__actions">{mockHeaderActions}</div>}
                />
            ) : (
                <StudentMainHeader
                    tone="mock"
                    branding={branding}
                    title="Mock Test"
                    subtitle="Practice mocks. Track performance. Improve every day."
                    actions={mockHeaderActions}
                />
            )}

            <div className="ve-mock-shell">
                <div className={clsx('ve-mock-search-row', isSubscreen && 've-mock-search-row--subscreen')}>
                    <div className="ve-mock-searchbar">
                        <Search className="ve-mock-searchbar__icon" />
                        <input
                            type="text"
                            placeholder="Search tests by name, subject or topic..."
                            value={searchTerm}
                            onChange={(event) => setSearchTerm(event.target.value)}
                            className="ve-mock-searchbar__input"
                        />
                        <button
                            type="button"
                            className="ve-mock-searchbar__filter"
                            onClick={() => setShowTypeFilters((current) => !current)}
                            aria-label="Toggle mock filters"
                        >
                            <Filter className="h-4.5 w-4.5" />
                        </button>
                    </div>
                </div>

                {showTypeFilters ? (
                    <div className="ve-mock-filter-pills">
                        <button type="button" className={clsx('ve-mock-filter-pill', mockView === 'overview' && 'is-active')} onClick={() => navigateToMockLane('overview')}>
                            All
                        </button>
                        {mockTypeOptions.map((option) => (
                            <button
                                key={option.id}
                                type="button"
                                className={clsx('ve-mock-filter-pill', mockView === option.id && 'is-active')}
                                onClick={() => navigateToMockLane(option.id)}
                            >
                                {option.label}
                            </button>
                        ))}
                    </div>
                ) : null}

                {!isSubscreen ? (
                    <div className="ve-mock-layout">
                        <main className="ve-mock-main">
                            <section className="ve-mock-hero">
                                <div className="ve-mock-hero__top">
                                    <div className="ve-mock-hero__icon-box">
                                        <ClipboardList className="h-7 w-7" />
                                        {featuredMockStatus.tone === 'warning' ? <PauseCircle className="ve-mock-hero__mini-icon" /> : null}
                                    </div>
                                    <div className="ve-mock-hero__copy">
                                        <div className="ve-mock-hero__title-row">
                                            <h2 className="ve-mock-hero__title">{featuredMock?.title || 'Mock Library'}</h2>
                                            <span className={clsx('ve-mock-hero__badge', `is-${featuredMockStatus.tone}`)}>
                                                {featuredMockStatus.label}
                                            </span>
                                        </div>
                                        <div className="ve-mock-hero__meta-row">
                                            <span><ClipboardCheck className="h-3.5 w-3.5" /> {featuredMock?.question_count ? `${featuredMock.question_count} Questions` : '-- Questions'}</span>
                                            <span><Clock3 className="h-3.5 w-3.5" /> {featuredMock?.duration ? `${featuredMock.duration} Minutes` : featuredMock?.meta || '--'}</span>
                                            <span><Layers3 className="h-3.5 w-3.5" /> {featuredMock?.difficulty || featuredMock?.category_label || 'Adaptive'}</span>
                                        </div>
                                        <p className="ve-mock-hero__description">
                                            {featuredMock?.action_type === 'resume_mock'
                                                ? 'Resume your saved mock attempt from where you paused and continue in the real exam flow.'
                                                : featuredMock?.action_type === 'submitted_mock'
                                                    ? 'Open your latest submitted mock result and review the performance snapshot.'
                                                    : featuredMock?.action_type === 'mock'
                                                        ? 'Start a live mock attempt from your real admin library with full timing and scoring.'
                                                        : 'Live mock cards will appear here as soon as the library is ready.'}
                                        </p>
                                    </div>
                                    <div className="ve-mock-hero__art">
                                        <MockHeroArtWeb />
                                    </div>
                                </div>
                                <button type="button" className="ve-mock-hero__cta" onClick={featuredAction} disabled={busy}>
                                    <span>{getMockPrimaryCtaLabel(featuredMock)}</span>
                                    <ArrowRight className="h-4 w-4" />
                                </button>
                            </section>

                            <section className="ve-mock-type-strip">
                                {mockTypeOptions.map(({ id, label, subtitle, count, icon: Icon, tone }) => (
                                    <button
                                        key={id}
                                        type="button"
                                        onClick={() => navigateToMockLane(id)}
                                        className={clsx('ve-mock-type-card', `is-${tone}`, freeModeEnabled && id !== (freeMockExperience.allowed_view || 'full') && lockedMockViews.includes(id) && 'is-locked')}
                                    >
                                        <div className="ve-mock-type-card__icon-box">
                                            <Icon className="h-[17px] w-[17px]" />
                                        </div>
                                        <div className="ve-mock-type-card__copy">
                                            <p className="ve-mock-type-card__title">{label}</p>
                                            <p className="ve-mock-type-card__subtitle">
                                                {freeModeEnabled && id !== (freeMockExperience.allowed_view || 'full') && lockedMockViews.includes(id)
                                                    ? 'Premium only in Free Mode'
                                                    : subtitle}
                                            </p>
                                            <p className="ve-mock-type-card__count">{count ? `${count} live` : 'Open lane'}</p>
                                        </div>
                                        <span className="ve-mock-type-card__arrow">
                                            <ArrowRight className="h-4 w-4" />
                                        </span>
                                    </button>
                                ))}
                            </section>

                            <section className="ve-mock-attempts-card">
                                <div className="ve-mock-attempts-card__header">
                                    <h3 className="ve-mock-attempts-card__title">Previous Attempts</h3>
                                    <button type="button" onClick={showSoonToast} className="ve-mock-attempts-card__analysis">
                                        <Brain className="h-3.5 w-3.5" />
                                        <span>AI Analysis</span>
                                    </button>
                                </div>

                                {visibleMainAttempts.length ? (
                                    <>
                                        <div className="ve-mock-attempts-list">
                                            {visibleMainAttempts.map((attempt) => (
                                                <button
                                                    key={attempt.uniqueKey}
                                                    type="button"
                                                    onClick={() => handleMockItemAction(attempt, attempt.action_type === 'submitted_mock' ? 'result' : null)}
                                                    className="ve-mock-attempt-row"
                                                >
                                                    <div className="ve-mock-attempt-row__lead">
                                                        <div className="ve-mock-attempt-row__icon">
                                                            <ClipboardCheck className="h-[18px] w-[18px]" />
                                                        </div>
                                                        <div className="ve-mock-attempt-row__copy">
                                                            <p className="ve-mock-attempt-row__title">
                                                                {attempt.title}
                                                                {attempt.attemptLabel ? <span className="ml-2 text-[11px] font-semibold uppercase tracking-[0.16em] text-slate-400">{attempt.attemptLabel}</span> : null}
                                                            </p>
                                                            <p className="ve-mock-attempt-row__meta">{attempt.mobileMeta}</p>
                                                        </div>
                                                    </div>
                                                    <div className="ve-mock-attempt-row__score-block">
                                                        <div className={clsx('ve-mock-attempt-row__score', `is-${attempt.statusTone}`)}>
                                                            <span>{attempt.scoreLabel}</span>
                                                            <MockAttemptTrendIcon tone={attempt.statusTone} icon={attempt.statusIcon} />
                                                        </div>
                                                        <span className={clsx('ve-mock-attempt-row__status', `is-${attempt.statusTone}`)}>{attempt.statusLabel}</span>
                                                    </div>
                                                </button>
                                            ))}
                                        </div>

                                        <div className="ve-mock-attempts-table">
                                            <div className="ve-mock-attempts-table__head">
                                                <span>Test Name</span>
                                                <span>Type</span>
                                                <span>Date</span>
                                                <span>Score</span>
                                                <span>Trend</span>
                                                <span>Action</span>
                                            </div>
                                            {visibleMainAttempts.map((attempt) => (
                                                    <div key={`table-${attempt.uniqueKey}`} className="ve-mock-attempts-table__row">
                                                    <div className="ve-mock-attempts-table__title-cell">
                                                        <span className="ve-mock-attempts-table__title">
                                                            {attempt.title}
                                                            {attempt.attemptLabel ? <span className="ml-2 text-[11px] font-semibold uppercase tracking-[0.16em] text-slate-400">{attempt.attemptLabel}</span> : null}
                                                        </span>
                                                        <span className="ve-mock-attempts-table__subtitle">{attempt.desktopSubtitle}</span>
                                                    </div>
                                                    <div><span className="ve-mock-attempts-table__chip">{attempt.typeLabel}</span></div>
                                                    <div className="ve-mock-attempts-table__date">{attempt.dateLabel}</div>
                                                    <div className={clsx('ve-mock-attempts-table__score', `is-${attempt.statusTone}`)}>{attempt.scoreLabel}</div>
                                                    <div className="ve-mock-attempts-table__trend">
                                                        <MockAttemptTrendIcon tone={attempt.statusTone} icon={attempt.statusIcon} />
                                                        <span>{attempt.statusLabel}</span>
                                                    </div>
                                                    <div>
                                                        <button
                                                            type="button"
                                                            className="ve-mock-attempts-table__action"
                                                            onClick={() => handleMockItemAction(attempt, attempt.action_type === 'submitted_mock' ? 'result' : null)}
                                                        >
                                                            {attempt.actionLabel}
                                                        </button>
                                                    </div>
                                                </div>
                                            ))}
                                        </div>

                                        {attemptHistoryPagination.hasMore ? (
                                            <div className="mt-4 flex justify-center">
                                                <button
                                                    type="button"
                                                    onClick={loadMoreAttemptHistory}
                                                    disabled={loadingMoreAttempts}
                                                    className="rounded-2xl border px-4 py-2 text-sm font-semibold transition duration-100 active:scale-[0.97] disabled:cursor-not-allowed disabled:opacity-50"
                                                    style={{ borderColor: 'var(--border-strong)', background: 'var(--surface-soft)', color: 'var(--text-strong)' }}
                                                >
                                                    {loadingMoreAttempts ? 'Loading...' : 'Load More Attempts'}
                                                </button>
                                            </div>
                                        ) : null}
                                    </>
                                ) : (
                                    <div className="ve-mock-empty-card">
                                        No mock attempts yet. Start your first live test from the library above.
                                    </div>
                                )}
                            </section>
                        </main>

                        <aside className="ve-mock-side">
                            {analysisSummary ? (
                                <section className="ve-mock-analysis-card">
                                    <div className="ve-mock-analysis-card__header">
                                        <span className="ve-mock-analysis-card__badge">AI</span>
                                        <h3 className="ve-mock-analysis-card__title">AI Analysis Overview</h3>
                                    </div>
                                    <div className="ve-mock-analysis-card__body">
                                        <MockAnalysisGaugeWeb value={analysisSummary.averageScore} />
                                        <div className="ve-mock-analysis-card__legend">
                                            {analysisSummary.bands.map((band) => (
                                                <div key={band.label} className="ve-mock-analysis-card__legend-item">
                                                    <span className={clsx('ve-mock-analysis-card__legend-dot', `is-${band.tone}`)} />
                                                    <span>{band.label}</span>
                                                    <strong>{band.count}</strong>
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                </section>
                            ) : null}

                            {pausedMock ? (
                                <section className="ve-mock-progress-card">
                                    <h3 className="ve-mock-progress-card__title">Resume Your Progress</h3>
                                    <div className="ve-mock-progress-card__inner">
                                        <p className="ve-mock-progress-card__name">{pausedMock.title}</p>
                                        <p className="ve-mock-progress-card__meta">Paused • {pausedMock.duration ? `${pausedMock.duration} min total` : pausedMock.meta || '--'}</p>
                                        <div className="ve-mock-progress-card__bar">
                                            <span style={{ width: `${clampPercent(pausedMock.progress_percent || 0)}%` }} />
                                        </div>
                                        <div className="ve-mock-progress-card__footer">
                                            <strong>{clampPercent(pausedMock.progress_percent || 0)}%</strong>
                                            <button type="button" className="ve-mock-progress-card__button" onClick={() => handleMockItemAction(pausedMock)}>
                                                Resume Test
                                            </button>
                                        </div>
                                    </div>
                                </section>
                            ) : null}

                            {mockTypeOptions.some((item) => item.count > 0) ? (
                                <section className="ve-mock-quick-card">
                                    <h3 className="ve-mock-quick-card__title">Quick Actions</h3>
                                    <div className="ve-mock-quick-card__list">
                                        {mockTypeOptions.map(({ id, label, count, icon: Icon }) => (
                                            <button key={`quick-${id}`} type="button" className="ve-mock-quick-card__item" onClick={() => navigateToMockLane(id)}>
                                                <span className="ve-mock-quick-card__item-icon"><Icon className="h-4 w-4" /></span>
                                                <span className="ve-mock-quick-card__item-copy">
                                                    <strong>{label}</strong>
                                                    <small>{count ? `${count} live tests` : 'Open lane'}</small>
                                                </span>
                                                <ArrowRight className="h-4 w-4" />
                                            </button>
                                        ))}
                                    </div>
                                </section>
                            ) : null}
                        </aside>
                    </div>
                ) : isLockedFreeView ? (
                    <div className="px-4">
                        <div
                            className="rounded-[24px] border p-6 text-center"
                            style={{ borderColor: 'var(--border-strong)', background: 'var(--panel-strong)', boxShadow: 'var(--shadow)' }}
                        >
                            <div
                                className="mx-auto flex h-14 w-14 items-center justify-center rounded-full"
                                style={{ background: 'var(--info-soft)', color: 'var(--info)' }}
                            >
                                <Lock className="h-6 w-6" />
                            </div>
                            <h3 className="mt-4 text-[22px] font-bold" style={{ color: 'var(--text-strong)' }}>This test lane is locked in Free Mode</h3>
                            <p className="mt-2 text-[14px] leading-6" style={{ color: 'var(--text-soft)' }}>
                                {freeMockExperience.locked_message || 'Subject, topic, and PYQ tests are locked in free mode. Upgrade to unlock them.'}
                            </p>
                            <div className="mt-5 flex flex-col gap-3 sm:flex-row sm:justify-center">
                                <button
                                    type="button"
                                    onClick={() => onOpenUpgrade?.(freeModeExperience.upgrade_notice)}
                                    className="rounded-xl px-5 py-3 text-[14px] font-semibold text-white transition duration-150 active:scale-[0.98]"
                                    style={{ background: 'var(--info)' }}
                                >
                                    {freeMockExperience.upgrade_cta?.label || 'Upgrade Plan'}
                                </button>
                                <button
                                    type="button"
                                    onClick={() => navigate('/mock?view=full')}
                                    className="rounded-xl border px-5 py-3 text-[14px] font-semibold transition duration-150 active:scale-[0.98]"
                                    style={{ borderColor: 'var(--border-strong)', background: 'var(--surface-soft)', color: 'var(--text-strong)' }}
                                >
                                    Open Full Mock
                                </button>
                            </div>
                        </div>
                    </div>
                ) : (
                    mockView === 'full' ? (
                        <MockLibraryPage
                            busy={busy}
                            aiMockGenerating={aiMockGenerating}
                            searchTerm={searchTerm}
                            items={resolvedAllMockItems}
                            attempts={resolvedMockAttempts}
                            featuredMock={listFeaturedMock}
                            mockTypeOptions={mockTypeOptions}
                            aiMockCard={aiMockCard}
                            onSelectLane={navigateToMockLane}
                            onOpenItem={handleMockItemAction}
                            onShowNotice={setToast}
                            onReattempt={onReattemptMock}
                            onGenerateAiMock={onGenerateAiMock}
                            onOpenUpgrade={onOpenUpgrade}
                        />
                    ) : (
                        <MockPageContent
                            mockView={mockView}
                            busy={busy}
                            aiMockGenerating={aiMockGenerating}
                            searchTerm={searchTerm}
                            subjectFilter={subjectFilter}
                            setSubjectFilter={setSubjectFilter}
                            topicFilter={topicFilter}
                            setTopicFilter={setTopicFilter}
                            fullMocks={fullMocks}
                            subjectGroups={subjectGroups}
                            topicGroups={topicGroups}
                            catalogSubjects={catalogSubjects}
                            pyqMocks={pyqMocks}
                            aiSubjectCard={aiSubjectCard}
                            aiTopicCard={aiTopicCard}
                            onStart={handleMockItemAction}
                            onGenerateAiMock={onGenerateAiMock}
                            onOpenUpgrade={onOpenUpgrade}
                        />
                    )
                )}
            </div>

            {toast && (
                <div className="pointer-events-none fixed bottom-24 left-1/2 z-50 w-[calc(100%-2rem)] max-w-sm -translate-x-1/2">
                    <div
                        className="rounded-2xl border px-4 py-3 text-center text-sm font-semibold backdrop-blur-xl"
                        style={{ borderColor: 'var(--border-strong)', background: 'color-mix(in srgb, var(--panel-strong) 92%, transparent)', color: 'var(--text-strong)', boxShadow: 'var(--shadow)' }}
                    >
                        {toast}
                    </div>
                </div>
            )}
        </div>
    );
}

function MockLibraryPage({ busy, aiMockGenerating = false, searchTerm, items, attempts, featuredMock, mockTypeOptions, aiMockCard, onSelectLane, onOpenItem, onShowNotice, onReattempt, onGenerateAiMock, onOpenUpgrade }) {
    const [filterKey, setFilterKey] = useState('all');
    const [expandedKeys, setExpandedKeys] = useState([]);
    const query = searchTerm.trim().toLowerCase();

    useEffect(() => {
        setExpandedKeys((current) => {
            return current.filter((key) => items.some((item) => item.uniqueKey === key));
        });
    }, [items]);

    const filterChips = [
        { key: 'all', label: 'All' },
        { key: 'ready', label: 'Ready' },
        { key: 'progress', label: 'In Progress' },
        { key: 'paused', label: 'Paused' },
        { key: 'completed', label: 'Completed' },
        { key: 'full', label: 'Full Mock' },
        { key: 'subject', label: 'Subject' },
        { key: 'topic', label: 'Topic' },
        { key: 'pyq', label: 'PYQ' },
    ];

    const filteredItems = useMemo(() => items.filter((item) => {
        const matchesQuery = !query || `${item.title || ''} ${item.metaLine || ''}`.toLowerCase().includes(query);
        const matchesFilter = filterKey === 'all'
            || item.statusFilterKey === filterKey
            || item.typeKey === filterKey;
        return matchesQuery && matchesFilter;
    }), [items, query, filterKey]);
    const showAiGeneratorCard = Boolean(aiMockCard?.visible) && !['subject', 'topic', 'pyq'].includes(filterKey);

    const summaryCounts = useMemo(() => ({
        full: items.filter((item) => item.typeKey === 'full').length,
        subject: items.filter((item) => item.typeKey === 'subject').length,
        topic: items.filter((item) => item.typeKey === 'topic').length,
        pyq: items.filter((item) => item.typeKey === 'pyq').length,
    }), [items]);

    const performanceSummary = useMemo(() => buildMockAnalysisSummary(attempts), [attempts]);
    const featuredStatus = getMockLibraryStatus(featuredMock);
    const featuredProgress = clampPercent(featuredMock?.progress_percent || featuredMock?.scorePercent || 0);
    const featuredProgressText = featuredMock?.last_question_index
        ? `You left off at Question ${featuredMock.last_question_index}`
        : featuredMock?.statusFilterKey === 'completed'
            ? 'Latest completed attempt with real result data.'
            : featuredMock?.metaLine || 'Real mock progress will appear here.';

    const handleFeaturedPrimary = () => {
        if (!featuredMock) {
            onShowNotice?.('No mock is available right now');
            return;
        }

        if (featuredMock.statusFilterKey === 'completed') {
            onOpenItem(featuredMock, 'result');
            return;
        }

        onOpenItem(featuredMock);
    };

    const handleFeaturedSecondary = () => {
        if (!featuredMock) {
            onShowNotice?.('No mock is available right now');
            return;
        }

        if (featuredMock.statusFilterKey === 'completed') {
            onReattempt?.(featuredMock);
            return;
        }

        onOpenItem(featuredMock);
    };

    return (
        <div className="ve-mock-library">
            <div className="ve-mock-library__layout">
                <main className="ve-mock-library__main">
                    <section className="ve-mock-library__hero">
                        <div className="ve-mock-library__hero-art">
                            <MockHeroArtWeb />
                        </div>
                        <div className="ve-mock-library__hero-copy">
                            <div className="ve-mock-library__hero-top">
                                <span className={clsx('ve-mock-library__hero-badge', `is-${featuredStatus.tone}`)}>{featuredStatus.label}</span>
                                <h2 className="ve-mock-library__hero-title">{featuredMock?.title || 'Mock Library'}</h2>
                                <p className="ve-mock-library__hero-meta">{featuredMock?.metaLine || '--'}</p>
                                <p className="ve-mock-library__hero-progress-text">{featuredProgressText}</p>
                            </div>
                            <div className="ve-mock-library__hero-progress">
                                <div className="ve-mock-library__hero-progress-bar">
                                    <span style={{ width: `${featuredProgress}%` }} />
                                </div>
                                <span className="ve-mock-library__hero-progress-pill">{featuredProgress}%</span>
                            </div>
                            <div className="ve-mock-library__hero-actions">
                                <button type="button" className="ve-mock-library__hero-button is-primary" onClick={handleFeaturedPrimary} disabled={busy}>
                                    {featuredStatus.filterKey === 'completed' ? 'Analyse Result' : featuredStatus.filterKey === 'paused' || featuredStatus.filterKey === 'progress' ? 'Resume Test' : featuredStatus.filterKey === 'locked' ? 'Upgrade' : 'Start Test'}
                                </button>
                                <button type="button" className="ve-mock-library__hero-button is-secondary" onClick={handleFeaturedSecondary} disabled={busy}>
                                    {featuredStatus.filterKey === 'completed' ? 'Reattempt' : 'View Details'}
                                </button>
                            </div>
                        </div>
                    </section>

                    <div className="ve-mock-library__chips">
                        {filterChips.map((chip) => (
                            <button
                                key={chip.key}
                                type="button"
                                className={clsx('ve-mock-library__chip', filterKey === chip.key && 'is-active')}
                                onClick={() => setFilterKey(chip.key)}
                            >
                                {chip.label}
                            </button>
                        ))}
                    </div>

                    <section className="ve-mock-library__tests">
                        <div className="ve-mock-library__tests-header">
                            <h3 className="ve-mock-library__tests-title">Available Tests</h3>
                            <span className="ve-mock-library__tests-count">{filteredItems.length} tests</span>
                        </div>

                        {showAiGeneratorCard ? (
                            <div
                                className="mb-4 rounded-[24px] border p-5"
                                style={{ borderColor: 'var(--border-strong)', background: 'var(--panel-strong)', boxShadow: 'var(--shadow)' }}
                            >
                                <div className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                                    <div className="min-w-0 flex-1">
                                        <div
                                            className="inline-flex items-center gap-2 rounded-full px-3 py-1 text-[11px] font-black uppercase tracking-[0.18em]"
                                            style={{ background: 'var(--accent-soft)', color: 'var(--accent)' }}
                                        >
                                            <Sparkles className="h-3.5 w-3.5" />
                                            AI Mock
                                        </div>
                                        <h4 className="mt-3 text-[20px] font-black" style={{ color: 'var(--text-strong)' }}>{aiMockCard.title || 'Generate AI Mock'}</h4>
                                        <p className="mt-2 w-full max-w-none text-[14px] leading-6" style={{ color: 'var(--text-soft)' }}>
                                            {aiMockCard.description || 'Create a fresh full-length mock from the active HSSC CET Group D question pool.'}
                                        </p>
                                        {aiMockCard.disabled_reason ? (
                                            <p className="mt-2 text-[13px] font-semibold" style={{ color: 'var(--info)' }}>{aiMockCard.disabled_reason}</p>
                                        ) : null}
                                    </div>
                                    <div className="shrink-0 lg:pt-1">
                                        <button
                                            type="button"
                                            disabled={busy || aiMockGenerating || (!aiMockCard.locked && !aiMockCard.can_generate)}
                                            onClick={() => {
                                                if (aiMockCard.locked) {
                                                    onOpenUpgrade?.(aiMockCard.upgrade_notice);
                                                    return;
                                                }

                                                onGenerateAiMock?.();
                                            }}
                                            className={clsx(
                                                'inline-flex h-12 items-center justify-center rounded-2xl px-5 text-[14px] font-black transition duration-150 active:scale-[0.98]',
                                                (aiMockGenerating || (!aiMockCard.locked && !aiMockCard.can_generate)) && 'cursor-not-allowed'
                                            )}
                                            style={{
                                                background: aiMockCard.locked || (aiMockCard.can_generate && !aiMockGenerating) ? 'var(--info)' : 'var(--border-strong)',
                                                color: aiMockCard.locked || (aiMockCard.can_generate && !aiMockGenerating) ? '#ffffff' : 'var(--text-soft)',
                                            }}
                                        >
                                            <span style={{ color: aiMockCard.locked || (aiMockCard.can_generate && !aiMockGenerating) ? '#ffffff' : 'var(--text-soft)' }}>
                                                {aiMockGenerating ? 'Generating AI Mock...' : (aiMockCard.cta_label || 'Generate AI Mock')}
                                            </span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        ) : null}

                        {filteredItems.length ? (
                            <div className="ve-mock-library__list">
                                {filteredItems.map((item) => {
                                    const showAttemptCards = item.typeKey === 'full' && Array.isArray(item.attempt_cards) && item.attempt_cards.length > 0;
                                    const expandable = showAttemptCards || item.statusFilterKey === 'completed';
                                    const isExpanded = expandedKeys.includes(item.uniqueKey) && expandable;
                                    const Icon = item.typeKey === 'subject'
                                        ? BookOpen
                                        : item.typeKey === 'topic'
                                            ? Layers3
                                            : item.typeKey === 'pyq'
                                                ? History
                                                : ClipboardCheck;

                                    return (
                                        <div key={item.uniqueKey} className={clsx('ve-mock-library__item', isExpanded && 'is-expanded')}>
                                            <button
                                                type="button"
                                                className="ve-mock-library__item-row"
                                                onClick={() => {
                                                    if (expandable) {
                                                        setExpandedKeys((current) => current.includes(item.uniqueKey)
                                                            ? current.filter((key) => key !== item.uniqueKey)
                                                            : [...current, item.uniqueKey]);
                                                        return;
                                                    }

                                                    onOpenItem(item, item.action_type === 'submitted_mock' ? 'result' : null);
                                                }}
                                            >
                                                <div className={clsx('ve-mock-library__item-icon', `is-${item.typeKey}`)}>
                                                    <Icon className="h-5 w-5" />
                                                </div>
                                                <div className="ve-mock-library__item-copy">
                                                    <p className="ve-mock-library__item-title">{item.title}</p>
                                                    <p className="ve-mock-library__item-meta">{item.metaLine}</p>
                                                </div>
                                                <div className="ve-mock-library__item-right">
                                                    <span className={clsx('ve-mock-library__item-status', `is-${item.statusTone}`)}>{item.statusLabel}</span>
                                                    {expandable
                                                        ? <ChevronDown className={clsx('h-[18px] w-[18px] transition-transform duration-300 ease-out', !isExpanded && '-rotate-90')} />
                                                        : <ChevronRight className="h-[18px] w-[18px]" />}
                                                </div>
                                            </button>

                                            {expandable ? (
                                                <div
                                                    className={clsx('overflow-hidden transition-[max-height,opacity] duration-300 ease-out', !isExpanded && 'pointer-events-none opacity-0')}
                                                    style={{ maxHeight: isExpanded ? '420px' : '0px', opacity: isExpanded ? 1 : 0 }}
                                                >
                                                    {showAttemptCards ? (
                                                        <FullMockAttemptCards item={item} onOpenItem={onOpenItem} />
                                                    ) : (
                                                        <div className="ve-mock-library__item-stats">
                                                            <div className="ve-mock-library__item-stat">
                                                                <Trophy className="h-[15px] w-[15px]" />
                                                                <strong>{item.rank ? `${item.rank}/${item.total_candidates || item.rank}` : '--'}</strong>
                                                                <span>Attempt rank</span>
                                                            </div>
                                                            <div className="ve-mock-library__item-stat">
                                                                <Gauge className="h-[15px] w-[15px]" />
                                                                <strong>{item.scorePercent === null ? '--' : `${item.scorePercent}%`}</strong>
                                                                <span>Score</span>
                                                            </div>
                                                            <div className="ve-mock-library__item-stat">
                                                                <CheckCircle2 className="h-[15px] w-[15px]" />
                                                                <strong>{item.marksObtained ?? '--'}</strong>
                                                                <span>Marks Obtained</span>
                                                            </div>
                                                            <div className="ve-mock-library__item-stat">
                                                                <ClipboardList className="h-[15px] w-[15px]" />
                                                                <strong>{item.totalMarks ?? '--'}</strong>
                                                                <span>Total Marks</span>
                                                            </div>
                                                            <div className="ve-mock-library__item-stat">
                                                                <span className={clsx('ve-mock-library__performance', `is-${item.performance.tone}`)}>{item.performance.label}</span>
                                                                <span>Performance</span>
                                                            </div>
                                                        </div>
                                                    )}
                                                </div>
                                            ) : null}
                                        </div>
                                    );
                                })}
                            </div>
                        ) : (
                            <div className="ve-mock-library__empty">No live tests matched this search or filter.</div>
                        )}

                        <button
                            type="button"
                            className="ve-mock-library__view-all"
                            onClick={() => {
                                if (filterKey !== 'all') {
                                    setFilterKey('all');
                                    return;
                                }
                                onShowNotice?.('All live tests are already visible');
                            }}
                        >
                            View All Tests
                            <ArrowRight className="h-4 w-4" />
                        </button>
                    </section>
                </main>

                <aside className="ve-mock-library__side">
                    <section className="ve-mock-library__side-card">
                        <h3 className="ve-mock-library__side-title">Test Categories</h3>
                        <div className="ve-mock-library__category-grid">
                            {mockTypeOptions.map((option) => {
                                const Icon = option.icon;
                                return (
                                <button key={option.id} type="button" className="ve-mock-library__category-card" onClick={() => onSelectLane(option.id)}>
                                    <div className={clsx('ve-mock-library__category-icon', `is-${option.tone}`)}>
                                        <Icon className="h-5 w-5" />
                                    </div>
                                    <div className="ve-mock-library__category-copy">
                                        <strong>{option.label}</strong>
                                        <span>{option.count} Tests</span>
                                    </div>
                                </button>
                            );})}
                        </div>
                    </section>

                    {performanceSummary ? (
                        <section className="ve-mock-library__side-card">
                            <div className="ve-mock-library__side-head">
                                <h3 className="ve-mock-library__side-title">Performance Summary</h3>
                                <span className="ve-mock-library__side-pill">All Time</span>
                            </div>
                            <div className="ve-mock-library__summary-body">
                                <MockAnalysisGaugeWeb value={performanceSummary.averageScore} />
                                <div className="ve-mock-library__summary-legend">
                                    {performanceSummary.bands.map((band) => (
                                        <div key={band.label} className="ve-mock-library__summary-row">
                                            <span className={clsx('ve-mock-library__summary-dot', `is-${band.tone}`)} />
                                            <span>{band.label}</span>
                                            <strong>{band.count}</strong>
                                        </div>
                                    ))}
                                </div>
                            </div>
                            <div className="ve-mock-library__summary-footer">
                                <span>Total Tests Attempted</span>
                                <strong>{attempts.length}</strong>
                            </div>
                        </section>
                    ) : null}

                    {featuredMock && (featuredStatus.filterKey === 'paused' || featuredStatus.filterKey === 'progress') ? (
                        <section className="ve-mock-library__side-card is-progress">
                            <h3 className="ve-mock-library__side-title">Resume Your Progress</h3>
                            <div className="ve-mock-library__resume-card">
                                <p className="ve-mock-library__resume-title">{featuredMock.title}</p>
                                <p className="ve-mock-library__resume-meta">{featuredStatus.label} • {featuredMock.duration ? `${featuredMock.duration} mins` : '--'}</p>
                                <div className="ve-mock-library__resume-bar">
                                    <span style={{ width: `${featuredProgress}%` }} />
                                </div>
                                <div className="ve-mock-library__resume-foot">
                                    <strong>{featuredProgress}%</strong>
                                    <button type="button" onClick={handleFeaturedPrimary}>Resume Test</button>
                                </div>
                            </div>
                        </section>
                    ) : null}

                    <section className="ve-mock-library__side-card">
                        <h3 className="ve-mock-library__side-title">Quick Actions</h3>
                        <div className="ve-mock-library__quick-grid">
                            {mockTypeOptions.map((option) => {
                                const Icon = option.icon;
                                return (
                                <button key={`quick-${option.id}`} type="button" className="ve-mock-library__quick-item" onClick={() => onSelectLane(option.id)}>
                                    <Icon className="h-5 w-5" />
                                    <span>{option.label}</span>
                                </button>
                            );})}
                        </div>
                    </section>
                </aside>
            </div>
        </div>
    );
}

function getDefaultMockExpandedKeys(items) {
    const attemptedFullMockKeys = items
        .filter((item) => item.typeKey === 'full' && Array.isArray(item.attempt_cards) && item.attempt_cards.length > 0)
        .map((item) => item.uniqueKey);

    if (attemptedFullMockKeys.length) {
        return attemptedFullMockKeys;
    }

    const firstCompleted = items.find((item) => item.statusFilterKey === 'completed');
    return firstCompleted ? [firstCompleted.uniqueKey] : [];
}

function FullMockAttemptCards({ item, onOpenItem }) {
    return (
        <div className="space-y-2.5 border-t border-[#eef2f7] px-4 pb-4 pt-3">
            {item.attempt_cards.map((attempt) => (
                <FullMockAttemptCard key={`${item.uniqueKey}-${attempt.id || attempt.attempt_number}`} attempt={attempt} onOpenItem={onOpenItem} />
            ))}
        </div>
    );
}

function FullMockAttemptCard({ attempt, onOpenItem }) {
    const isResume = attempt?.status === 'resume' || attempt?.action_type === 'resume_mock';
    const progressPercent = clampPercent(attempt?.progress_percent || 0);
    const completedStats = getMockCompletedStats(attempt);
    const performance = getPerformance(completedStats.percentage);

    return (
        <button
            type="button"
            onClick={() => onOpenItem(attempt, isResume ? null : 'result')}
            className="ve-mock-library__attempt-card w-full text-left transition duration-100 hover:bg-[#f8fafc] focus:outline-none focus:ring-2 focus:ring-sky-500/20 active:scale-[0.98]"
        >
            <div className="ve-mock-library__attempt-card-top">
                <span className="ve-mock-library__attempt-card-label">{attempt.attempt_label || 'Attempt'}</span>
                <span className={clsx('ve-mock-library__attempt-card-status', isResume ? 'is-resume' : 'is-completed')}>
                    {isResume ? 'Resume' : 'Completed'}
                </span>
            </div>
            <div className="ve-mock-library__attempt-card-row">
                <div className="ve-mock-library__attempt-card-cell">
                    <strong>{isResume ? (attempt.last_question_index ? `Q ${attempt.last_question_index}` : '--') : (completedStats.rank ? `${formatCompactNumber(completedStats.rank)}/${formatCompactNumber(completedStats.totalCandidates || completedStats.rank)}` : '--')}</strong>
                    <span>{isResume ? 'Continue' : 'Rank'}</span>
                </div>
                <div className="ve-mock-library__attempt-card-cell">
                    <strong>
                        {isResume
                            ? `${progressPercent}%`
                            : (completedStats.totalMarks > 0
                                ? `${formatCompactNumber(completedStats.score)} / ${formatCompactNumber(completedStats.totalMarks)}`
                                : formatCompactNumber(completedStats.score))}
                    </strong>
                    <span>{isResume ? 'Progress' : 'Score'}</span>
                </div>
                <div className="ve-mock-library__attempt-card-cell">
                    {isResume
                        ? <span className="ve-mock-library__performance is-good is-plain">Resume</span>
                        : <span className={clsx('ve-mock-library__performance is-plain', performance.tone === 'excellent' ? 'is-excellent' : performance.tone === 'good' ? 'is-good' : performance.tone === 'average' ? 'is-average' : 'is-poor')}>{performance.label}</span>}
                    <span>{isResume ? 'Action' : 'Performance'}</span>
                </div>
            </div>
        </button>
    );
}

function MockPageContent({
    mockView,
    busy,
    aiMockGenerating = false,
    searchTerm,
    subjectFilter,
    setSubjectFilter,
    topicFilter,
    setTopicFilter,
    fullMocks,
    subjectGroups,
    topicGroups,
    catalogSubjects,
    pyqMocks,
    aiSubjectCard,
    aiTopicCard,
    onStart,
    onGenerateAiMock,
    onOpenUpgrade,
}) {
    const query = searchTerm.trim().toLowerCase();
    const filterItems = (items) => items.filter((item) => !query || item.title.toLowerCase().includes(query));
    const subjectTabs = ['All', ...Object.keys(subjectGroups)];
    const topicTabs = ['All', ...Object.keys(topicGroups)];
    const availableSubjects = Array.isArray(catalogSubjects) ? catalogSubjects.filter((item) => Number(item?.id) > 0) : [];
    const subjectOptions = availableSubjects.map((subject) => ({
        id: Number(subject.id),
        name: String(subject.name || 'Subject'),
    }));
    const topicSubjectOptions = availableSubjects
        .map((subject) => ({
            id: Number(subject.id),
            name: String(subject.name || 'Subject'),
            topics: Array.isArray(subject.topics) ? subject.topics.filter((topic) => Number(topic?.id) > 0) : [],
        }))
        .filter((subject) => subject.topics.length > 0);
    const [selectedAiSubjectId, setSelectedAiSubjectId] = useState(() => subjectOptions[0]?.id ? String(subjectOptions[0].id) : '');
    const [selectedAiTopicSubjectId, setSelectedAiTopicSubjectId] = useState(() => topicSubjectOptions[0]?.id ? String(topicSubjectOptions[0].id) : '');

    useEffect(() => {
        if (!subjectOptions.length) {
            setSelectedAiSubjectId('');
            return;
        }

        const exists = subjectOptions.some((subject) => String(subject.id) === String(selectedAiSubjectId));
        if (!exists) {
            setSelectedAiSubjectId(String(subjectOptions[0].id));
        }
    }, [subjectOptions, selectedAiSubjectId]);

    useEffect(() => {
        if (!topicSubjectOptions.length) {
            setSelectedAiTopicSubjectId('');
            return;
        }

        const exists = topicSubjectOptions.some((subject) => String(subject.id) === String(selectedAiTopicSubjectId));
        if (!exists) {
            setSelectedAiTopicSubjectId(String(topicSubjectOptions[0].id));
        }
    }, [topicSubjectOptions, selectedAiTopicSubjectId]);

    const selectedTopicSubject = topicSubjectOptions.find((subject) => String(subject.id) === String(selectedAiTopicSubjectId)) || null;
    const topicOptions = selectedTopicSubject?.topics || [];
    const [selectedAiTopicId, setSelectedAiTopicId] = useState(() => topicOptions[0]?.id ? String(topicOptions[0].id) : '');

    useEffect(() => {
        if (!topicOptions.length) {
            setSelectedAiTopicId('');
            return;
        }

        const exists = topicOptions.some((topic) => String(topic.id) === String(selectedAiTopicId));
        if (!exists) {
            setSelectedAiTopicId(String(topicOptions[0].id));
        }
    }, [topicOptions, selectedAiTopicId]);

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
            <div className="space-y-4 px-4">
                <ScopedAiGeneratorPanel
                    card={aiSubjectCard}
                    busy={busy}
                    aiMockGenerating={aiMockGenerating}
                    titleFallback="Generate Subject AI Mock"
                    descriptionFallback="Choose one subject and generate a fresh 30-question AI subject mock."
                    iconLabel="AI Subject"
                    selectionLabel="Choose Subject"
                    selections={[{
                        value: selectedAiSubjectId,
                        onChange: setSelectedAiSubjectId,
                        options: subjectOptions.map((subject) => ({ value: String(subject.id), label: subject.name })),
                        placeholder: 'Select Subject',
                    }]}
                    metaLine="30 Questions | 30 Minutes"
                    disabled={!aiSubjectCard?.locked && (!aiSubjectCard?.can_generate || !selectedAiSubjectId)}
                    onGenerate={() => onGenerateAiMock?.({
                        mode: 'subject',
                        subject_id: Number(selectedAiSubjectId),
                    })}
                    onOpenUpgrade={onOpenUpgrade}
                />
                <MockGroupedContent
                    tabs={subjectTabs}
                    groups={subjectGroups}
                    selected={subjectFilter}
                    onSelect={setSubjectFilter}
                    query={query}
                    onStart={onStart}
                />
            </div>
        );
    }

    if (mockView === 'topic') {
        return (
            <div className="space-y-4 px-4">
                <ScopedAiGeneratorPanel
                    card={aiTopicCard}
                    busy={busy}
                    aiMockGenerating={aiMockGenerating}
                    titleFallback="Generate Topic AI Mock"
                    descriptionFallback="Choose one subject and one topic to generate a focused 10-question AI topic mock."
                    iconLabel="AI Topic"
                    selectionLabel="Choose Topic"
                    selections={[
                        {
                            value: selectedAiTopicSubjectId,
                            onChange: setSelectedAiTopicSubjectId,
                            options: topicSubjectOptions.map((subject) => ({ value: String(subject.id), label: subject.name })),
                            placeholder: 'Select Subject',
                        },
                        {
                            value: selectedAiTopicId,
                            onChange: setSelectedAiTopicId,
                            options: topicOptions.map((topic) => ({ value: String(topic.id), label: String(topic.name || 'Topic') })),
                            placeholder: 'Select Topic',
                        },
                    ]}
                    metaLine="10 Questions | 10 Minutes"
                    disabled={!aiTopicCard?.locked && (!aiTopicCard?.can_generate || !selectedAiTopicSubjectId || !selectedAiTopicId)}
                    onGenerate={() => onGenerateAiMock?.({
                        mode: 'topic',
                        subject_id: Number(selectedAiTopicSubjectId),
                        master_topic_id: Number(selectedAiTopicId),
                    })}
                    onOpenUpgrade={onOpenUpgrade}
                />
                <MockGroupedContent
                    tabs={topicTabs}
                    groups={topicGroups}
                    selected={topicFilter}
                    onSelect={setTopicFilter}
                    query={query}
                    onStart={onStart}
                />
            </div>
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

function ScopedAiGeneratorPanel({
    card,
    busy,
    aiMockGenerating = false,
    titleFallback,
    descriptionFallback,
    iconLabel,
    selections,
    metaLine,
    disabled,
    onGenerate,
    onOpenUpgrade,
}) {
    if (!card?.visible) {
        return null;
    }

    return (
        <div
            className="rounded-[24px] border p-5"
            style={{ borderColor: 'var(--border-strong)', background: 'var(--panel-strong)', boxShadow: 'var(--shadow)' }}
        >
            <div className="flex flex-col gap-4">
                <div className="min-w-0">
                    <div
                        className="inline-flex items-center gap-2 rounded-full px-3 py-1 text-[11px] font-black uppercase tracking-[0.18em]"
                        style={{ background: 'var(--accent-soft)', color: 'var(--accent)' }}
                    >
                        <Sparkles className="h-3.5 w-3.5" />
                        {iconLabel}
                    </div>
                    <h4 className="mt-3 text-[20px] font-black" style={{ color: 'var(--text-strong)' }}>{card.title || titleFallback}</h4>
                    <p className="mt-2 text-[14px] leading-6" style={{ color: 'var(--text-soft)' }}>
                        {card.description || descriptionFallback}
                    </p>
                    <p className="mt-2 text-[13px] font-semibold" style={{ color: 'var(--text-soft)' }}>{metaLine}</p>
                    {card.disabled_reason ? (
                        <p className="mt-2 text-[13px] font-semibold" style={{ color: 'var(--info)' }}>{card.disabled_reason}</p>
                    ) : null}
                </div>

                <div className="grid gap-3 md:grid-cols-2">
                    {selections.map((selection, index) => (
                        <label key={`selection-${index}`} className="flex flex-col gap-2">
                            <span className="text-[12px] font-bold uppercase tracking-[0.16em]" style={{ color: 'var(--text-soft)' }}>
                                {selection.placeholder}
                            </span>
                            <select
                                value={selection.value}
                                onChange={(event) => selection.onChange(event.target.value)}
                                disabled={aiMockGenerating}
                                className="rounded-2xl border px-4 py-3 text-[14px] font-semibold outline-none"
                                style={{ borderColor: 'var(--border-strong)', background: 'var(--surface-soft)', color: 'var(--text-strong)' }}
                            >
                                {!selection.options.length ? <option value="">{selection.placeholder}</option> : null}
                                {selection.options.map((option) => (
                                    <option key={option.value} value={option.value}>{option.label}</option>
                                ))}
                            </select>
                        </label>
                    ))}
                </div>

                <div className="flex flex-wrap gap-3">
                    <button
                        type="button"
                        disabled={busy || aiMockGenerating || (!card.locked && disabled)}
                        onClick={() => {
                            if (card.locked) {
                                onOpenUpgrade?.(card.upgrade_notice);
                                return;
                            }

                            onGenerate?.();
                        }}
                        className={clsx(
                            'inline-flex h-12 items-center justify-center rounded-2xl px-5 text-[14px] font-black transition duration-150 active:scale-[0.98]',
                            (aiMockGenerating || (!card.locked && disabled)) && 'cursor-not-allowed'
                        )}
                        style={{
                            background: card.locked || (!disabled && !aiMockGenerating) ? 'var(--info)' : 'var(--border-strong)',
                            color: card.locked || (!disabled && !aiMockGenerating) ? '#ffffff' : 'var(--text-soft)',
                        }}
                    >
                        {aiMockGenerating ? 'Generating...' : (card.cta_label || 'Generate with AI')}
                    </button>
                </div>
            </div>
        </div>
    );
}

function buildResolvedMockAttempts(previousAttempts) {
    const ordered = [...(previousAttempts || [])].sort((left, right) => {
        const leftTime = getAttemptTimestamp(left)?.getTime() || 0;
        const rightTime = getAttemptTimestamp(right)?.getTime() || 0;
        return rightTime - leftTime;
    });

    return ordered.map((attempt, index) => {
        const scorePercent = getAttemptScorePercent(attempt);
        const nextScore = ordered.slice(index + 1).map(getAttemptScorePercent).find((value) => value !== null);
        const delta = scorePercent !== null && nextScore !== undefined ? scorePercent - nextScore : 0;
        const status = getBackendAttemptStatusLabel(attempt?.trend, attempt?.trend_payload) || getAttemptStatusLabel(scorePercent, delta);
        const typeLabel = getMockAttemptTypeLabel(attempt);
        const dateLabel = attempt?.date || 'Recent attempt';
        const attemptLabel = `${attempt?.attempt_label || ''}`.trim();

        return {
            ...attempt,
            uniqueKey: String(attempt?.id || getMockAttemptUniqueKey(attempt)),
            scorePercent,
            scoreLabel: scorePercent === null ? '--' : `${scorePercent}%`,
            statusLabel: status.label,
            statusTone: status.tone,
            statusIcon: status.icon,
            typeLabel,
            dateLabel,
            attemptLabel,
            mobileMeta: attempt?.meta || `Recent attempt • ${typeLabel}`,
            desktopSubtitle: attempt?.meta || `Recent attempt • ${typeLabel}`,
            actionLabel: attempt?.action_type === 'resume_mock' ? 'Continue' : 'View Result',
        };
    });
}

function getAttemptTimestamp(attempt) {
    const candidates = [
        attempt?.submitted_at,
        attempt?.completed_at,
        attempt?.updated_at,
        attempt?.paused_at,
        attempt?.started_at,
        attempt?.created_at,
        attempt?.attempted_at,
        attempt?.date,
    ];

    for (const candidate of candidates) {
        if (!candidate) continue;
        const parsed = new Date(candidate);
        if (!Number.isNaN(parsed.getTime())) {
            return parsed;
        }
    }

    return null;
}

function getMarksObtained(item) {
    return toFiniteNumber(item?.marks_obtained ?? item?.obtained_marks ?? item?.score, null);
}

function getTotalMarks(item) {
    return toFiniteNumber(item?.total_marks ?? item?.max_marks, null);
}

function getScorePercent(item) {
    const directCandidates = [
        item?.percentage,
        item?.score_percent,
        item?.result_percentage,
    ];

    for (const candidate of directCandidates) {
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

    const obtained = getMarksObtained(item);
    const total = getTotalMarks(item);

    if (obtained !== null && total && total > 0) {
        return clampPercent((obtained / total) * 100);
    }

    return null;
}

function getPerformance(scorePercent) {
    if (scorePercent === null) return { label: '--', tone: 'neutral' };
    if (scorePercent >= 80) return { label: 'Excellent', tone: 'excellent' };
    if (scorePercent >= 60) return { label: 'Good', tone: 'good' };
    if (scorePercent >= 40) return { label: 'Average', tone: 'average' };
    return { label: 'Poor', tone: 'poor' };
}

function formatCompactNumber(value) {
    if (value === null || typeof value === 'undefined' || value === '') return '--';
    const numeric = Number(value);
    if (! Number.isFinite(numeric)) return '--';
    return numeric.toLocaleString('en-IN');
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

    return {
        score,
        totalMarks,
        percentage: clampPercent(percentage),
        rank: item?.rank,
        totalCandidates: item?.total_candidates,
    };
}

function getMockLibraryStatus(item) {
    if (item?.is_dead) {
        return { label: 'Locked', tone: 'locked', filterKey: 'locked' };
    }

    if (item?.action_type === 'submitted_mock' || item?.attempt_status === 'submitted') {
        return { label: 'Completed', tone: 'completed', filterKey: 'completed' };
    }

    if (item?.action_type === 'resume_mock') {
        if (String(item?.attempt_status || '').toLowerCase() === 'paused') {
            return { label: 'Paused', tone: 'paused', filterKey: 'paused' };
        }

        return { label: 'In Progress', tone: 'progress', filterKey: 'progress' };
    }

    return { label: 'Ready', tone: 'ready', filterKey: 'ready' };
}

function getMockLibraryType(item) {
    const directType = String(item?.generated_type || item?.category || '').toLowerCase();

    if (directType === 'subject') return { key: 'subject', label: 'Subject' };
    if (directType === 'topic') return { key: 'topic', label: 'Topic' };
    if (directType === 'pyq' || item?.is_pyq) return { key: 'pyq', label: 'PYQ' };
    if (String(item?.title || '').toLowerCase().includes('pyq')) return { key: 'pyq', label: 'PYQ' };
    if (String(item?.title || '').toLowerCase().includes('topic')) return { key: 'topic', label: 'Topic' };
    if (String(item?.title || '').toLowerCase().includes('subject')) return { key: 'subject', label: 'Subject' };
    return { key: 'full', label: 'Full Mock' };
}

function getMockDisplaySequenceNumber(item) {
    const match = String(item?.title || '').trim().match(/(\d+)(?!.*\d)/);

    if (!match) {
        return null;
    }

    return Math.max(0, Number(match[1] || 0));
}

function sortMocksByDisplaySequence(items = []) {
    return [...(items || [])].sort((left, right) => {
        const leftLane = getMockDisplayLane(left);
        const rightLane = getMockDisplayLane(right);
        const leftSequence = getMockSortableSequence(left);
        const rightSequence = getMockSortableSequence(right);
        const leftMissing = leftSequence === null ? 1 : 0;
        const rightMissing = rightSequence === null ? 1 : 0;

        if (leftLane !== rightLane) {
            return leftLane - rightLane;
        }

        if (leftMissing !== rightMissing) {
            return leftMissing - rightMissing;
        }

        if ((leftSequence ?? Number.MAX_SAFE_INTEGER) !== (rightSequence ?? Number.MAX_SAFE_INTEGER)) {
            return (leftSequence ?? Number.MAX_SAFE_INTEGER) - (rightSequence ?? Number.MAX_SAFE_INTEGER);
        }

        const leftOrder = Number(left?.library_order || left?.id || Number.MAX_SAFE_INTEGER);
        const rightOrder = Number(right?.library_order || right?.id || Number.MAX_SAFE_INTEGER);

        if (leftOrder !== rightOrder) {
            return leftOrder - rightOrder;
        }

        return String(left?.title || '').localeCompare(String(right?.title || ''));
    });
}

function getMockDisplayLane(item = {}) {
    const type = String(item?.generated_type || item?.category || '').toLowerCase();
    if (type !== 'full') {
        return 1;
    }

    if (!item?.is_ai_generated) {
        return 1;
    }

    const submitted = item?.action_type === 'submitted_mock' || item?.attempt_status === 'submitted';
    return submitted ? 2 : 0;
}

function getMockSortableSequence(item = {}) {
    if (item?.is_ai_generated && Number.isFinite(Number(item?.ai_mock_sequence))) {
        return Number(item.ai_mock_sequence);
    }

    return getMockDisplaySequenceNumber(item);
}

function buildResolvedMockLibrary({ fullMocks, subjectGroups, topicGroups, pyqMocks }) {
    const allItems = [
        ...(fullMocks || []),
        ...Object.values(subjectGroups || {}).flat(),
        ...Object.values(topicGroups || {}).flat(),
        ...(pyqMocks || []),
    ];
    const seen = new Set();

    return allItems.reduce((acc, item) => {
        const uniqueKey = String(
            item?.payload?.mock_id
            ?? item?.id
            ?? item?.mock_id
            ?? item?.title
            ?? `library-${acc.length}`
        ).toLowerCase();

        if (seen.has(uniqueKey)) {
            return acc;
        }

        seen.add(uniqueKey);

        const type = getMockLibraryType(item);
        const status = getMockLibraryStatus(item);
        const marksObtained = getMarksObtained(item);
        const totalMarks = getTotalMarks(item);
        const scorePercent = getScorePercent(item);
        const performance = getPerformance(scorePercent);

        acc.push({
            ...item,
            uniqueKey,
            typeKey: type.key,
            typeLabel: type.label,
            statusLabel: status.label,
            statusTone: status.tone,
            statusFilterKey: status.filterKey,
            scorePercent,
            marksObtained,
            totalMarks,
            performance,
            metaLine: item?.meta || `${item?.question_count || '--'} Qs | ${item?.duration || '--'} mins | ${type.label}`,
        });

        return acc;
    }, []);
}

function getMockAttemptUniqueKey(attempt) {
    return String(
        attempt?.test_id
        ?? attempt?.mock_test_id
        ?? attempt?.mock_id
        ?? attempt?.payload?.mock_id
        ?? attempt?.title
        ?? attempt?.id
        ?? 'mock-attempt'
    ).toLowerCase();
}

function getMockAttemptTypeLabel(attempt) {
    const directType = String(attempt?.generated_type || attempt?.category || '').toLowerCase();

    if (directType === 'subject') return 'Subject';
    if (directType === 'topic') return 'Topic';
    if (directType === 'pyq') return 'PYQ';
    if (String(attempt?.category_label || '').trim()) return attempt.category_label;
    if (String(attempt?.title || '').toLowerCase().includes('pyq')) return 'PYQ';
    if (String(attempt?.title || '').toLowerCase().includes('topic')) return 'Topic';
    if (String(attempt?.title || '').toLowerCase().includes('subject')) return 'Subject';
    return 'Full Mock';
}

function getMockOverviewStatus(item) {
    if (!item) return { label: 'Ready', tone: 'neutral' };
    if (item?.is_dead) return { label: 'Locked', tone: 'locked' };
    if (item?.action_type === 'resume_mock' || item?.attempt_status === 'paused') return { label: 'Paused', tone: 'warning' };
    if (item?.action_type === 'submitted_mock' || item?.attempt_status === 'submitted') return { label: 'Completed', tone: 'completed' };
    if (item?.action_type === 'mock') return { label: 'Ready', tone: 'success' };
    return { label: 'Ready', tone: 'neutral' };
}

function getMockPrimaryCtaLabel(item) {
    if (!item) return 'Open Library';
    if (item?.is_dead) return 'Locked';
    if (item?.action_type === 'resume_mock' || item?.attempt_status === 'paused') return 'Resume Test';
    if (item?.action_type === 'submitted_mock' || item?.attempt_status === 'submitted') return 'Analyse Result';
    if (item?.action_type === 'mock') return 'Start Test';
    return item?.cta_label || 'Open Library';
}

function buildMockAnalysisSummary(attempts) {
    const scoredAttempts = (attempts || []).filter((attempt) => attempt.scorePercent !== null);

    if (!scoredAttempts.length) {
        return null;
    }

    const averageScore = clampPercent(
        scoredAttempts.reduce((sum, attempt) => sum + (attempt.scorePercent || 0), 0) / Math.max(1, scoredAttempts.length)
    );

    return {
        averageScore,
        bands: [
            { label: 'Excellent (80-100%)', count: scoredAttempts.filter((attempt) => (attempt.scorePercent || 0) >= 80).length, tone: 'success' },
            { label: 'Good (60-79%)', count: scoredAttempts.filter((attempt) => (attempt.scorePercent || 0) >= 60 && (attempt.scorePercent || 0) < 80).length, tone: 'good' },
            { label: 'Average (40-59%)', count: scoredAttempts.filter((attempt) => (attempt.scorePercent || 0) >= 40 && (attempt.scorePercent || 0) < 60).length, tone: 'warning' },
            { label: 'Needs Work (<40%)', count: scoredAttempts.filter((attempt) => (attempt.scorePercent || 0) < 40).length, tone: 'danger' },
        ],
    };
}

function MockHeroArtWeb() {
    return (
        <div className="ve-mock-hero-art">
            <div className="ve-mock-hero-art__sheet">
                <div />
                <div />
                <div />
            </div>
            <div className="ve-mock-hero-art__clock">
                <span />
                <span />
            </div>
            <span className="ve-mock-hero-art__spark ve-mock-hero-art__spark--one" />
            <span className="ve-mock-hero-art__spark ve-mock-hero-art__spark--two" />
        </div>
    );
}

function MockAnalysisGaugeWeb({ value }) {
    return (
        <div className="ve-mock-gauge">
            <div className="ve-mock-gauge__ring" style={{ '--mock-progress': `${clampPercent(value)}%` }}>
                <div className="ve-mock-gauge__inner">
                    <strong>{clampPercent(value)}%</strong>
                    <span>Average Score</span>
                </div>
            </div>
        </div>
    );
}

function MockAttemptTrendIcon({ tone, icon }) {
    if (icon === 'trending-up-outline') {
        return <TrendingUp className="h-[14px] w-[14px]" />;
    }

    if (icon === 'trending-down-outline') {
        return <TrendingDown className="h-[14px] w-[14px]" />;
    }

    if (icon === 'checkmark-circle-outline') {
        return <CheckCircle2 className="h-[14px] w-[14px]" />;
    }

    if (icon === 'remove-outline') {
        return <Minus className="h-[14px] w-[14px]" />;
    }

    if (tone === 'success') {
        return <TrendingUp className="h-[14px] w-[14px]" />;
    }

    if (tone === 'danger') {
        return <TrendingDown className="h-[14px] w-[14px]" />;
    }

    return <ArrowRight className="h-[14px] w-[14px]" />;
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
                        className="shrink-0 rounded-full border px-3 py-2 text-xs font-semibold transition duration-100 active:scale-[0.97] active:opacity-90"
                        style={
                            selected === tab
                                ? { borderColor: 'var(--accent-soft)', background: 'var(--accent-soft)', color: 'var(--accent)' }
                                : { borderColor: 'var(--border-strong)', background: 'var(--panel-strong)', color: 'var(--text-soft)' }
                        }
                    >
                        {tab}
                    </button>
                ))}
            </div>

            <div className="mt-3 space-y-3">
                {renderedGroups.length ? renderedGroups.map(([group, items]) => (
                    <div key={group} className="space-y-2.5">
                        <h3 className="text-sm font-semibold" style={{ color: 'var(--text-strong)' }}>{group}</h3>
                        <div className="space-y-2.5">
                            {items.map((item) => (
                                <MockActionCard key={`${group}-${item.title}`} item={item} onStart={onStart} />
                            ))}
                        </div>
                    </div>
                )) : (
                    <div
                        className="rounded-3xl border border-dashed px-4 py-6 text-sm"
                        style={{ borderColor: 'var(--border-strong)', background: 'var(--panel-strong)', color: 'var(--text-soft)' }}
                    >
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
            className="w-full cursor-pointer rounded-[18px] border p-[14px] text-left transition duration-100 focus:outline-none focus:ring-2 focus:ring-sky-500/20 active:scale-[0.97] active:opacity-90"
            style={{ borderColor: 'var(--border-strong)', background: 'var(--panel-strong)', boxShadow: 'var(--shadow)' }}
        >
            <p className="text-[15px] font-semibold" style={{ color: 'var(--text-strong)' }}>{item.title}</p>
            <p className="mt-1.5 text-sm" style={{ color: 'var(--text-soft)' }}>{item.meta}</p>
            {item.difficulty ? <p className="mt-1 text-sm" style={{ color: 'var(--text-muted)' }}>{item.difficulty}</p> : null}
            {isPaused ? <div className="mt-2 inline-flex rounded-full border px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.18em]" style={{ borderColor: 'var(--info)', background: 'var(--info-soft)', color: 'var(--info)' }}>Paused • Resume Test</div> : null}
            <div className="mt-2.5 flex justify-end">
                <button
                    type="button"
                    onClick={(event) => {
                        event.stopPropagation();
                        handleStart();
                    }}
                    className="rounded-2xl px-4 py-2 text-sm font-semibold text-white transition duration-100 active:scale-[0.97] active:brightness-110"
                    style={{ background: 'var(--action-primary)' }}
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
    const showAttemptCards = Array.isArray(item?.attempt_cards) && item?.attempt_cards.length > 0;
    const [expanded, setExpanded] = useState(false);
    const reattemptDisabled = Boolean(isCompleted && item?.can_reattempt === false);

    useEffect(() => {
        setExpanded(false);
    }, [item?.id, showAttemptCards]);

    if (isDead) {
        return (
            <div
                className="mock-card w-full rounded-[14px] border border-dashed p-[14px] text-left opacity-85"
                style={{ borderColor: 'var(--border-strong)', background: 'var(--surface)', color: 'var(--text-main)' }}
            >
                <div className="flex items-start justify-between gap-3">
                    <p className="text-[15px] font-semibold" style={{ color: 'var(--text-strong)' }}>{item.title}</p>
                    <span className="inline-flex rounded-full border px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.18em]" style={{ borderColor: 'var(--warning)', background: 'var(--warning-soft)', color: 'var(--warning)' }}>
                        {item.dead_badge || 'Soon'}
                    </span>
                </div>
                <p className="mt-1.5 text-sm" style={{ color: 'var(--text-soft)' }}>{item.meta}</p>
                {item.difficulty ? <p className="mt-1 text-sm" style={{ color: 'var(--text-muted)' }}>{item.difficulty}</p> : null}
                <div className="mt-3 grid grid-cols-2 gap-2">
                    <button
                        type="button"
                        disabled
                        className="w-full cursor-not-allowed rounded-2xl px-4 py-2.5 text-sm font-semibold opacity-80"
                        style={{ background: 'var(--surface-alt)', color: 'var(--text-soft)' }}
                    >
                        {item.cta_label || 'Coming Soon'}
                    </button>
                    <button
                        type="button"
                        disabled
                        className="w-full cursor-not-allowed rounded-2xl border px-4 py-2.5 text-sm font-semibold opacity-80"
                        style={{ borderColor: 'var(--border-strong)', background: 'var(--surface)', color: 'var(--text-soft)' }}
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
            onClick={() => {
                if (showAttemptCards) {
                    setExpanded((current) => !current);
                    return;
                }

                handleStart(isCompleted ? 'result' : null);
            }}
            onKeyDown={(event) => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    if (showAttemptCards) {
                        setExpanded((current) => !current);
                        return;
                    }

                    handleStart(isCompleted ? 'result' : null);
                }
            }}
            className="mock-card w-full cursor-pointer rounded-[14px] p-[14px] text-left transition duration-100 focus:outline-none focus:ring-2 focus:ring-orange-500/30 active:scale-[0.97] active:opacity-90"
        >
            <div className="flex items-start justify-between gap-3">
                <div>
                    <p className="text-[15px] font-semibold" style={{ color: 'var(--text-strong)' }}>{item.title}</p>
                    <p className="mt-1.5 text-sm" style={{ color: 'var(--text-soft)' }}>{item.meta}</p>
                </div>
                {showAttemptCards ? (
                    <ChevronDown className={clsx('mt-0.5 h-[18px] w-[18px] transition-transform duration-300 ease-out', !expanded && '-rotate-90')} style={{ color: 'var(--text-soft)' }} />
                ) : null}
            </div>
            {item.difficulty ? <p className="mt-1 text-sm" style={{ color: 'var(--text-muted)' }}>{item.difficulty}</p> : null}
            {isPaused ? <div className="mt-2 inline-flex rounded-full border px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.18em]" style={{ borderColor: 'var(--info)', background: 'var(--info-soft)', color: 'var(--info)' }}>Paused • Resume Test</div> : null}
            {showAttemptCards ? (
                <div
                    className={clsx('overflow-hidden transition-[max-height,opacity] duration-300 ease-out', !expanded && 'pointer-events-none opacity-0')}
                    style={{ maxHeight: expanded ? '320px' : '0px', opacity: expanded ? 1 : 0 }}
                >
                    <div className="mt-3 rounded-[12px] py-2" style={{ background: 'var(--surface-soft)' }}>
                        <FullMockAttemptCards item={item} onOpenItem={onStart} />
                    </div>
                </div>
            ) : isCompleted ? (
                <div className="mt-3 space-y-2">
                    <button
                        type="button"
                        onClick={(event) => {
                            event.stopPropagation();
                            handleStart('reattempt');
                        }}
                        disabled={reattemptDisabled}
                        className="w-full rounded-2xl px-4 py-2.5 text-sm font-semibold text-white transition duration-100 active:scale-[0.97] disabled:cursor-not-allowed disabled:opacity-50"
                        style={{ background: 'var(--info)' }}
                    >
                        {reattemptDisabled ? 'Max Attempts Used' : 'Reattempt'}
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
                            style={{ borderColor: 'var(--accent-soft)', background: 'color-mix(in srgb, var(--accent-soft) 86%, var(--panel-strong))', color: 'var(--accent)' }}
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
                        className="w-full rounded-2xl px-4 py-2.5 text-sm font-semibold text-white transition duration-100 active:scale-[0.97]"
                        style={{ background: 'var(--info)' }}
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
    const reattemptDisabled = Boolean(isCompleted && item?.can_reattempt === false);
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
                        <button type="button" className="btn primary" onClick={() => handleStart('reattempt')} disabled={reattemptDisabled}>
                            {reattemptDisabled ? 'Max Attempts Used' : 'Reattempt'}
                        </button>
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


export default MockPage;
