import React, { useEffect, useState } from 'react';
import clsx from 'clsx';
import { useNavigate } from 'react-router-dom';
import { Activity, ArrowRight, Bell, BookOpen, CheckCircle2, ChevronRight, ClipboardList, Clock3, Crown, Flame, Gift, HelpCircle, Lock, MessageSquare, Moon, Play, Search, Sparkles, Sun, Target, TrendingDown, TrendingUp, Trophy } from 'lucide-react';
import { HeaderAvatarBadge, StudentDetailHeader, StudentHeaderIconButton, StudentMainHeader, countUnreadNotifications, getInitials, resolveCoachSummary, resolveCoachWhySummary } from '../app/StudentAppRoot';

const mentorMiniCards = [];
const mentorSubjectCards = [];

function PracticePage({ bootstrap, busy, onStart, onStartDiagnostic, onOpenUpgrade, onOpenVini, onToggleTheme, theme = 'light', onOpenNotifications, notificationUnreadCount = 0 }) {
    const navigate = useNavigate();
    const recommendation = bootstrap.recommendation || {};
    const overview = bootstrap.overview || {};
    const mentorUi = bootstrap.ui?.mentor || {};
    const branding = bootstrap.platform?.branding || null;
    const trialExperience = bootstrap.ui?.trial_experience || {};
    const freeModeExperience = bootstrap.ui?.free_mode_experience || {};
    const freeModeEnabled = Boolean(freeModeExperience?.enabled);
    const freeMentor = freeModeExperience?.mentor || {};
    const resolvedMentorHero = mentorUi.hero || {};
    const resolvedMentorHeroCards = Array.isArray(mentorUi.hero_cards) && mentorUi.hero_cards.length ? mentorUi.hero_cards : [];
    const resolvedMentorMiniCards = Array.isArray(mentorUi.mini_cards) && mentorUi.mini_cards.length ? mentorUi.mini_cards : mentorMiniCards;
    const resolvedMentorSubjectCards = Array.isArray(mentorUi.subject_cards) && mentorUi.subject_cards.length ? mentorUi.subject_cards : mentorSubjectCards;
    const [selectedSubjectDetail, setSelectedSubjectDetail] = useState(null);
    const [mentorScrollY, setMentorScrollY] = useState(0);
    const [mentorHeroIndex, setMentorHeroIndex] = useState(0);
    const [mentorHeroPaused, setMentorHeroPaused] = useState(false);
    const mentorLocked = Boolean(trialExperience?.mentor_locked);
    const diagnosticCard = trialExperience?.diagnostic_card || null;
    const mentorLock = trialExperience?.mentor_lock || {};
    const showMentorDiagnosticLock = mentorLocked;
    const showFreeMentorWall = freeModeEnabled && !showMentorDiagnosticLock;
    const logoUrl = branding?.app_logo_url || branding?.website_logo_url || null;
    const brandInitial = branding?.brand_initial || getInitials(bootstrap.user?.name || 'Vertex Exam').slice(0, 1);
    const firstName = bootstrap.user?.name?.split(' ')?.[0] || 'Student';
    const unreadCount = Number(notificationUnreadCount || bootstrap.notifications_meta?.unread_count || countUnreadNotifications(bootstrap.notifications || []));
    const ThemeIcon = theme === 'light' ? Moon : Sun;
    const mentorHeader = (
        <StudentMainHeader
            tone="mentor"
            branding={branding}
            title="Mentor"
            subtitle="Smart guidance for your success"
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
                        className="student-header__desktop-action student-header__action--notification"
                    >
                        <Bell className="h-5 w-5" />
                        {unreadCount > 0 ? <span className="student-header__dot">{Math.min(99, unreadCount)}</span> : null}
                    </StudentHeaderIconButton>

                    <StudentHeaderIconButton
                        label="Profile"
                        onClick={() => navigate('/profile')}
                        className="student-header__desktop-action"
                    >
                        <HeaderAvatarBadge avatarUrl={bootstrap.user.avatar_url || ''} name={firstName} />
                    </StudentHeaderIconButton>
                </>
            )}
        />
    );

    const discoveryCard = resolvedMentorMiniCards.find((card) => String(card.title).toLowerCase().includes('new coverage')) || {};
    const coverageCard = resolvedMentorMiniCards.find((card) => isRevisionGapLabel(card?.title)) || {};
    const smartCard = resolvedMentorMiniCards.find((card) => String(card.title).toLowerCase().includes('smart')) || {};
    const smartMeta = smartCard?.payload?.smart_practice || {};

    const heroQuestionCount = mentorQuestionCount(resolvedMentorHero.payload, resolvedMentorHero.meta, 0);
    const discoveryTopics = mentorTopicPreview(discoveryCard.payload, 'discovery').slice(0, 4);
    const coverageTopics = mentorTopicPreview(coverageCard.payload, 'coverage_gap').slice(0, 4);
    const smartCoverageCount = Number(smartMeta?.coverage_topic_count || smartCard?.payload?.mentor?.coverage_topics?.length || discoveryCard?.payload?.topic_ids?.length || 0);
    const smartWeakCount = Number(smartMeta?.weak_topic_count || smartCard?.payload?.mentor?.weak_topics?.length || resolvedMentorHero?.payload?.topic_ids?.length || 0);
    const smartQuestionCount = mentorQuestionCount(smartCard.payload, smartCard.meta, 0);
    const smartDisplayMeta = formatTopicDisplayText(`${smartCard?.meta || smartMeta?.display_meta || 'How it works'}`.trim() || 'How it works');
    const smartDescription = formatTopicDisplayText(`${smartCard?.description || smartMeta?.description || 'Focused practice on what matters most right now.'}`.trim());
    const smartCta = `${smartCard?.cta || smartMeta?.cta || 'Start Practice'}`.trim() || 'Start Practice';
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
    const heroTag = resolvedMentorHero?.payload?.mentor?.master_topic_name
        || resolvedMentorHero.topic
        || resolvedMentorHero.subtopic
        || resolvedMentorHero.name
        || resolvedMentorHero.tag
        || recommendation.topic
        || recommendation.action_label
        || 'Next Weak Area';
    const heroFocusText = formatTopicDisplayText(resolvedMentorHero.focus_text || resolvedMentorHero.reason || resolveCoachWhySummary(bootstrap) || resolveCoachSummary(bootstrap) || 'Target your weak area with guided practice.');
    const heroProgress = Math.max(0, Math.min(100, Number(resolvedMentorHero.progress || overview.accuracy || 0)));
    const heroPayload = resolvedMentorHero.payload || smartCard.payload || discoveryCard.payload || null;
    const heroSubtitle = resolvedMentorHero.series || resolvedMentorHero.subtitle || resolvedMentorHero.meta_label || heroTopic || 'Series';
    const focusPill = heroTag || 'Next Weak Area';
    const questionPill = heroQuestionCount > 0 ? `${heroQuestionCount} Questions` : null;
    const mentorHeroCards = resolvedMentorHeroCards.length
        ? resolvedMentorHeroCards
        : [{
            id: 'mentor-hero-primary',
            eyebrow: 'AI Recommended',
            subject: heroTitle,
            topic: heroTopic,
            tag: heroTag,
            meta: resolvedMentorHero.meta || '',
            progress: heroProgress,
            progress_display: `${heroProgress}%`,
            reason: heroFocusText,
            payload: heroPayload,
        }];
    const mentorResumeHeroIndex = findResumeHeroCardIndex(mentorHeroCards);
    const mentorQuickStats = [
        { id: 'progress', icon: Target, value: `${heroProgress}%`, label: 'Overall Progress', tone: 'green' },
        { id: 'readiness', icon: TrendingUp, value: `${Math.round(Number(bootstrap.readiness?.score || 0))}%`, label: 'Readiness Score', tone: 'blue' },
        { id: 'streak', icon: Flame, value: `${Math.max(0, Number(overview.streak || 0))}`, label: 'Daily Streak', tone: 'danger' },
        { id: 'tests', icon: Trophy, value: `${Array.isArray(bootstrap.mock_attempt_history) ? bootstrap.mock_attempt_history.length : 0}`, label: 'Tests Completed', tone: 'warning' },
    ].filter((item) => item.value !== '0' || item.id !== 'tests');
    const mentorData = {
        aiRecommended: {
            subject: heroTitle,
            subtitle: heroSubtitle,
            questions: heroQuestionCount,
            progress: heroProgress,
            focusText: heroFocusText,
            tag: focusPill,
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
            title: 'No gaps found 🎉',
            subtitle: "You're fully covered right now.",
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
    const openMentorAction = (payload, fallbackNotice = 'This mentor action is not available right now.') => {
        if (payload) {
            onStart(payload);
            return;
        }

        onOpenUpgrade?.(fallbackNotice);
    };

    useEffect(() => {
        setMentorHeroIndex(mentorResumeHeroIndex >= 0 ? mentorResumeHeroIndex : 0);
        setMentorHeroPaused(false);
    }, [mentorHeroCards.length, mentorResumeHeroIndex]);

    useEffect(() => {
        if (mentorHeroCards.length <= 1 || mentorHeroPaused || mentorResumeHeroIndex >= 0) {
            return undefined;
        }

        const timer = window.setInterval(() => {
            setMentorHeroIndex((current) => (current + 1) % mentorHeroCards.length);
        }, 3400);

        return () => window.clearInterval(timer);
    }, [mentorHeroCards.length, mentorHeroPaused, mentorResumeHeroIndex]);

    if (selectedSubjectDetail) {
        return <SubjectMentorScreen detail={selectedSubjectDetail} busy={busy} onBack={closeSubjectDetail} onStart={onStart} branding={branding} />;
    }

    if (showFreeMentorWall) {
        return (
            <div className="ve-mentor-page">
                <div className="ve-mentor-shell">
                    {mentorHeader}

                    <section className="ve-mentor-free-card">
                        <span className="ve-mentor-free-card__icon">
                            <Lock className="h-6 w-6" />
                        </span>
                        <h2 className="ve-mentor-free-card__title">{freeMentor.title || 'AI Mentor is available in Premium'}</h2>
                        <p className="ve-mentor-free-card__subtitle">
                            {freeMentor.subtitle || 'Upgrade to unlock weak-topic guidance, smart practice sets, coverage-gap recovery, and personalized AI recommendations.'}
                        </p>

                        {(freeMentor.benefits || []).length ? (
                            <div className="ve-mentor-free-card__benefits">
                                {(freeMentor.benefits || []).map((item) => (
                                    <div key={item} className="ve-mentor-free-card__benefit">
                                        <span className="ve-mentor-free-card__benefit-icon">
                                            <Sparkles className="h-3.5 w-3.5" />
                                        </span>
                                        <span>{item}</span>
                                    </div>
                                ))}
                            </div>
                        ) : null}

                        <div className="ve-mentor-free-card__actions">
                            <button
                                type="button"
                                className="ve-mentor-free-card__button ve-mentor-free-card__button--primary"
                                onClick={() => onOpenUpgrade?.(freeModeExperience.upgrade_notice)}
                            >
                                <Crown className="h-4 w-4" />
                                {freeMentor.primary_cta?.label || 'Upgrade Plan'}
                            </button>
                            <button
                                type="button"
                                className="ve-mentor-free-card__button ve-mentor-free-card__button--secondary"
                                disabled={busy}
                                onClick={() => {
                                    if (freeMentor.secondary_cta?.action_type === 'practice' && freeMentor.secondary_cta?.payload) {
                                        onStart(freeMentor.secondary_cta.payload);
                                        return;
                                    }

                                    onOpenUpgrade?.(freeModeExperience.upgrade_notice);
                                }}
                            >
                                <Play className="h-4 w-4" />
                                {freeMentor.secondary_cta?.label || 'Go to Free Practice'}
                            </button>
                        </div>
                    </section>
                </div>
            </div>
        );
    }

    return (
        <div className="ve-mentor-page">
            <div className="ve-mentor-shell">
                {mentorHeader}

                <div className="ve-mentor-shell__content">
                    <div className={clsx('ve-mentor-layout', mentorLocked && 've-mentor-shell__content--locked')}>
                        <div className="ve-mentor-main">
                            <section className="ve-mentor-hero-shell">
                                <div
                                    className="ve-mentor-hero-viewport"
                                    onMouseEnter={() => setMentorHeroPaused(true)}
                                    onMouseLeave={() => setMentorHeroPaused(false)}
                                    onTouchStart={() => setMentorHeroPaused(true)}
                                    onTouchEnd={() => setMentorHeroPaused(false)}
                                >
                                    <div
                                        className="ve-mentor-hero-track"
                                        style={{
                                            width: `${mentorHeroCards.length * 100}%`,
                                            transform: `translateX(-${mentorHeroIndex * (100 / mentorHeroCards.length)}%)`,
                                            transition: 'transform 420ms ease',
                                        }}
                                    >
                                        {mentorHeroCards.map((card, index) => {
                                            const cardTopic = card?.payload?.mentor?.master_topic_name || card?.topic || card?.subtopic || card?.name || '';
                                            const cardSubject = card?.subject || card?.title || heroTitle;
                                            const cardTag = card?.payload?.mentor?.master_topic_name || cardTopic || card?.tag || 'Next Weak Area';
                                            const cardQuestionCount = mentorQuestionCount(card?.payload, card?.meta, heroQuestionCount);
                                            const cardQuestionPill = cardQuestionCount > 0 ? `${cardQuestionCount} Questions` : null;
                                            const cardProgress = Math.max(0, Math.min(100, Number(card?.progress ?? heroProgress ?? 0)));
                                            const cardPayload = card?.payload || null;
                                            const cardReason = formatTopicDisplayText(card?.reason || heroFocusText);
                                            const cardCta = `${card?.progress_state || card?.state || ''}` === 'in_progress_session' ? 'Resume Practice' : 'Start Practice';

                                            return (
                                                <div
                                                    key={card?.id || `${cardSubject}-${index}`}
                                                    className="ve-mentor-hero-slide"
                                                    style={{ width: `${100 / mentorHeroCards.length}%` }}
                                                >
                                                    <section className="ve-mentor-hero">
                                                        <div className="ve-mentor-hero__top">
                                                            <div className="ve-mentor-hero__content">
                                                                <div className="ve-mentor-hero__title-row">
                                                                    <span className="ve-mentor-hero__icon-box">
                                                                        <BookOpen className="h-5 w-5" />
                                                                    </span>
                                                                    <div className="ve-mentor-hero__titles">
                                                                        <h2 className="ve-mentor-hero__title">{cardSubject}</h2>
                                                                        <p className="ve-mentor-hero__subtitle">{cardTopic || cardSubject}</p>
                                                                    </div>
                                                                </div>

                                                                <div className="ve-mentor-hero__meta-row">
                                                                    <span className="ve-mentor-hero__pill ve-mentor-hero__pill--weak">{cardTag}</span>
                                                                    {cardQuestionPill ? (
                                                                        <span className="ve-mentor-hero__pill ve-mentor-hero__pill--count">{cardQuestionPill}</span>
                                                                    ) : null}
                                                                </div>

                                                                <p className="ve-mentor-hero__description">{cardReason}</p>
                                                            </div>

                                                            <div className="ve-mentor-hero__side">
                                                                <span className="ve-mentor-hero__ai-badge">
                                                                    <Sparkles className="h-3.5 w-3.5" />
                                                                    {card?.eyebrow || 'AI Recommended'}
                                                                </span>
                                                                <div className="ve-mentor-hero__art">
                                                                    <MentorTargetArtWeb tone="green" />
                                                                </div>
                                                            </div>
                                                        </div>

                                                        <div className="ve-mentor-hero__progress-head">
                                                            <span className="ve-mentor-hero__progress-label">Current Progress</span>
                                                            <span className="ve-mentor-hero__progress-value">{card?.progress_display || `${cardProgress}%`}</span>
                                                        </div>
                                                        <div className="ve-mentor-hero__progress-track">
                                                            <div className="ve-mentor-hero__progress-fill" style={{ width: `${cardProgress}%` }} />
                                                        </div>

                                                        <button
                                                            type="button"
                                                            className="ve-mentor-hero__cta"
                                                            disabled={busy || !cardPayload}
                                                            onClick={() => openMentorAction(cardPayload, 'No guided practice is available right now.')}
                                                        >
                                                            {cardCta}
                                                            <ArrowRight className="h-4 w-4" />
                                                        </button>
                                                    </section>
                                                </div>
                                            );
                                        })}
                                    </div>
                                </div>

                                {mentorHeroCards.length > 1 ? (
                                    <div className="ve-mentor-hero-dots">
                                        {mentorHeroCards.map((card, index) => (
                                            <button
                                                key={card?.id || `mentor-hero-dot-${index}`}
                                                type="button"
                                                className={clsx('ve-mentor-hero-dot', index === mentorHeroIndex && 'is-active')}
                                                onClick={() => setMentorHeroIndex(index)}
                                                aria-label={`Go to mentor recommendation ${index + 1}`}
                                            />
                                        ))}
                                    </div>
                                ) : null}
                            </section>

                            <section className="ve-mentor-smart-card">
                                <div className="ve-mentor-smart-card__header">
                                    <h3 className="ve-mentor-smart-card__title">Smart Practice Set</h3>
                                    <span className="ve-mentor-smart-card__chip">{smartDisplayMeta}</span>
                                </div>
                                <p className="ve-mentor-smart-card__subtitle">{smartDescription}</p>

                                <div className="ve-mentor-smart-card__metrics">
                                    <MentorMetricTileWeb icon={ClipboardList} label="Coverage Topics" value={mentorData.smartPractice.coverageTopics} subtext="Mapped for recovery" />
                                    <MentorMetricTileWeb icon={Target} label="Weak Topics" value={mentorData.smartPractice.weakTopics} subtext="Needs attention" />
                                    <MentorMetricTileWeb icon={HelpCircle} label="Total Questions" value={mentorData.smartPractice.totalQuestions} subtext="Practice set size" />
                                    <button
                                        type="button"
                                        className="ve-mentor-boost-card"
                                        disabled={busy || !smartCard.payload}
                                        onClick={() => openMentorAction(smartCard.payload, 'Boost score set is not ready yet.')}
                                    >
                                        <TrendingUp className="h-[18px] w-[18px] self-center" />
                                        <span>{smartCta}</span>
                                    </button>
                                </div>
                            </section>

                            <div className="ve-mentor-coverage-row ve-mentor-mobile-tablet-only">
                                <MentorRecommendationCardWeb
                                    tone="green"
                                    eyebrow="Suggested by AI"
                                    title="New Coverage"
                                    topics={mentorData.newCoverage.list.slice(0, 2)}
                                    questionCount={mentorData.newCoverage.totalQuestions}
                                    secondaryCount={mentorData.newCoverage.unlockedTopics}
                                    secondaryLabel="Topics"
                                    cta="Start New Topics"
                                    onClick={() => openMentorAction(discoveryCard.payload, 'No discovery topics are available right now.')}
                                    disabled={busy || !discoveryCard.payload}
                                    hasEmptyState={!mentorData.newCoverage.list.length}
                                    emptyTitle="No new coverage yet"
                                    emptyText="You are well covered for the moment."
                                />
                                <MentorRecommendationCardWeb
                                    tone="orange"
                                    eyebrow="Suggested by AI"
                                    title="Revision Gaps"
                                    topics={coverageTopics.slice(0, 2)}
                                    questionCount={mentorData.coverageGap.totalQuestions}
                                    secondaryCount={mentorData.coverageGap.topicsToReview}
                                    secondaryLabel="Topics"
                                    cta={showCoverageGapSuccess ? '' : 'Revision Gaps'}
                                    onClick={() => openMentorAction(coverageCard.payload, 'No revision gaps are available right now.')}
                                    disabled={busy || !coverageCard.payload || showCoverageGapSuccess}
                                    hasEmptyState={showCoverageGapSuccess}
                                    emptyTitle={mentorData.coverageGap.title}
                                    emptyText={mentorData.coverageGap.subtitle}
                                />
                            </div>

                            <section className="ve-mentor-subjects">
                                <div className="ve-mentor-subjects__header">
                                    <h3 className="ve-mentor-subjects__title">Improve by Subject</h3>
                                </div>
                                <div className="ve-mentor-subjects__grid">
                                    {orderedSubjectCards.map((card) => (
                                        <MentorSubjectCardWeb
                                            key={card.subject_id || card.title}
                                            card={card}
                                            busy={busy}
                                            onOpen={() => openSubjectDetail(card)}
                                        />
                                    ))}
                                </div>
                            </section>
                        </div>

                        <aside className="ve-mentor-side">
                            <div className="ve-mentor-coverage-row ve-mentor-desktop-only">
                                <MentorRecommendationCardWeb
                                    tone="green"
                                    eyebrow="Suggested by AI"
                                    title="New Coverage"
                                    topics={mentorData.newCoverage.list.slice(0, 3)}
                                    questionCount={mentorData.newCoverage.totalQuestions}
                                    secondaryCount={mentorData.newCoverage.unlockedTopics}
                                    secondaryLabel="Topics"
                                    cta="Start New Topics"
                                    onClick={() => openMentorAction(discoveryCard.payload, 'No discovery topics are available right now.')}
                                    disabled={busy || !discoveryCard.payload}
                                    hasEmptyState={!mentorData.newCoverage.list.length}
                                    emptyTitle="No new coverage yet"
                                    emptyText="You are well covered for the moment."
                                />
                                <MentorRecommendationCardWeb
                                    tone="orange"
                                    eyebrow="Suggested by AI"
                                    title="Revision Gaps"
                                    topics={coverageTopics.slice(0, 3)}
                                    questionCount={mentorData.coverageGap.totalQuestions}
                                    secondaryCount={mentorData.coverageGap.topicsToReview}
                                    secondaryLabel="Topics to Review"
                                    cta={showCoverageGapSuccess ? '' : 'Revision Gaps'}
                                    onClick={() => openMentorAction(coverageCard.payload, 'No revision gaps are available right now.')}
                                    disabled={busy || !coverageCard.payload || showCoverageGapSuccess}
                                    hasEmptyState={showCoverageGapSuccess}
                                    emptyTitle={mentorData.coverageGap.title}
                                    emptyText={mentorData.coverageGap.subtitle}
                                />
                            </div>

                            {onOpenVini ? (
                                <section className="ve-mentor-vini-card">
                                <div className="flex items-start justify-between gap-4">
                                    <div className="ve-mentor-vini-card__copy">
                                        <p className="ve-mentor-vini-card__eyebrow">AI Coach - Vini</p>
                                        <h3 className="ve-mentor-vini-card__title">Hi! I&apos;m Vini</h3>
                                        <p className="ve-mentor-vini-card__subtitle">
                                            {resolveCoachWhySummary(bootstrap) || 'Your AI study buddy is ready to help you today.'}
                                        </p>
                                    </div>
                                    <div className="ve-mentor-vini-card__art">
                                        <MentorRobotIconWeb className="h-20 w-20" />
                                    </div>
                                </div>
                                <button type="button" className="ve-mentor-vini-card__button" onClick={() => onOpenVini?.()}>
                                    Ask Vini Anything
                                    <ArrowRight className="h-4 w-4" />
                                </button>
                                </section>
                            ) : null}

                            {mentorQuickStats.length ? (
                                <section className="ve-mentor-quick-card">
                                    <h3 className="ve-mentor-quick-card__title">Quick Stats</h3>
                                    <div className="ve-mentor-quick-card__grid">
                                        {mentorQuickStats.map((item) => {
                                            const Icon = item.icon;
                                            return (
                                                <div key={item.id} className="ve-mentor-quick-card__item">
                                                    <span className={clsx('ve-mentor-quick-card__icon', `is-${item.tone}`)}>
                                                        <Icon className="h-4 w-4" />
                                                    </span>
                                                    <span className="ve-mentor-quick-card__value">{item.value}</span>
                                                    <span className="ve-mentor-quick-card__label">{item.label}</span>
                                                </div>
                                            );
                                        })}
                                    </div>
                                </section>
                            ) : null}
                        </aside>
                    </div>

                    {showMentorDiagnosticLock ? (
                        <div className="ve-mentor-lock-overlay">
                            <section className="ve-mentor-lock-card">
                                <span className="ve-mentor-lock-card__icon">
                                    <Lock className="h-6 w-6" />
                                </span>
                                <h3 className="ve-mentor-lock-card__title">{mentorLock.title || 'Complete 1 Mock to Unlock Mentor'}</h3>
                                <p className="ve-mentor-lock-card__subtitle">
                                    {mentorLock.subtitle || 'Mentor unlocks after you complete 1 Full, Expert, or PYQ mock.'}
                                </p>
                                {diagnosticCard ? (
                                    <div className="ve-mentor-lock-card__meta">
                                        <p>{diagnosticCard.title}</p>
                                        <span>{diagnosticCard.meta}</span>
                                    </div>
                                ) : null}
                                <button type="button" className="ve-mentor-lock-card__button" onClick={() => onStartDiagnostic?.()}>
                                    {mentorLock.cta || diagnosticCard?.cta_label || 'Open Mock'}
                                </button>
                            </section>
                        </div>
                    ) : null}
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
                <linearGradient id="homeTargetPurple" x1="0%" y1="0%" x2="100%" y2="100%">
                    <stop offset="0%" stopColor="#4c1d95" />
                    <stop offset="100%" stopColor="#7c3aed" />
                </linearGradient>
            </defs>
            <circle cx="82" cy="82" r="52" fill="none" stroke="url(#homeTargetPurple)" strokeWidth="10" />
            <circle cx="82" cy="82" r="34" fill="none" stroke="#8b5cf6" strokeWidth="10" />
            <circle cx="82" cy="82" r="16" fill="none" stroke="#2563eb" strokeWidth="10" />
            <circle cx="82" cy="82" r="6" fill="#2563eb" />
            <path d="M108 56l28-28" fill="none" stroke="#2563eb" strokeWidth="8" strokeLinecap="round" />
            <path d="M130 28l10 2-2 10-8-8z" fill="#2563eb" />
            <path d="M121 21l21 1 1 21-10-10z" fill="none" stroke="#4c1d95" strokeWidth="6" strokeLinejoin="round" />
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

function MentorTargetArtWeb({ tone = 'purple' }) {
    const isGreen = tone === 'green';
    const dark = isGreen ? '#047857' : '#311a8b';
    const mid = isGreen ? '#10b981' : '#7c3aed';
    const light = isGreen ? '#bbf7d0' : '#d8ccff';

    return (
        <div className="relative h-[150px] w-[150px] shrink-0 origin-top-right scale-[0.72] sm:h-[170px] sm:w-[170px] sm:scale-[0.84] lg:h-[210px] lg:w-[320px] lg:scale-100">
            <div className="absolute bottom-5 right-10 h-4 w-36 rounded-full blur-[5px]" style={{ backgroundColor: `${light}99` }} />
            <div className="absolute right-4 top-4 h-[144px] w-[144px] rounded-full border-[18px]" style={{ borderColor: dark }} />
            <div className="absolute right-[26px] top-[26px] h-[100px] w-[100px] rounded-full border-[14px]" style={{ borderColor: mid }} />
            <div className="absolute right-[52px] top-[52px] h-[48px] w-[48px] rounded-full border-[11px]" style={{ borderColor: dark }} />
            <div className="absolute right-[74px] top-[74px] h-4 w-4 rounded-full" style={{ backgroundColor: dark }} />
            <div className="absolute right-[55px] top-[18px] h-[90px] w-[5px] rounded-full rotate-[-48deg]" style={{ backgroundColor: dark }} />
            <div className="absolute right-[22px] top-[1px] h-0 w-0 border-y-[10px] border-l-[18px] border-y-transparent rotate-[-48deg]" style={{ borderLeftColor: dark }} />
            <div className="absolute right-[81px] top-[34px] h-0 w-0 border-b-[9px] border-r-[14px] border-b-transparent rotate-[-48deg]" style={{ borderRightColor: dark }} />
            <div className="absolute right-[64px] top-[48px] h-0 w-0 border-t-[9px] border-r-[14px] border-t-transparent rotate-[-48deg]" style={{ borderRightColor: dark }} />
            <div className="absolute left-[106px] top-[64px] h-[92px] w-[68px] rounded-[18px] border-[4px] bg-white shadow-[0_12px_20px_rgba(93,73,235,0.18)]" style={{ borderColor: mid }}>
                <div className="absolute -top-3 left-4 h-5 w-10 rounded-md" style={{ backgroundColor: light }} />
                <div className="space-y-3 px-4 py-5">
                    <div className="flex items-center gap-2">
                        <span className="h-2 w-2 rounded-full" style={{ backgroundColor: dark }} />
                        <span className="h-1.5 w-7 rounded-full" style={{ backgroundColor: dark }} />
                    </div>
                    <div className="flex items-center gap-2">
                        <span className="h-2 w-2 rounded-full" style={{ backgroundColor: mid }} />
                        <span className="h-1.5 w-6 rounded-full bg-[#d7d9ef]" />
                    </div>
                    <div className="flex items-center gap-2">
                        <span className="h-2 w-2 rounded-full" style={{ backgroundColor: light }} />
                        <span className="h-1.5 w-5 rounded-full bg-[#d7d9ef]" />
                    </div>
                </div>
            </div>
        </div>
    );
}

function MentorMetricTileWeb({ icon: Icon, label, value, subtext = '' }) {
    return (
        <div className="ve-mentor-metric-card">
            <span className="ve-mentor-metric-card__icon">
                <Icon className="h-5 w-5" />
            </span>
            <span className="ve-mentor-metric-card__label">{label}</span>
            <span className="ve-mentor-metric-card__value">{value}</span>
            {subtext ? <span className="ve-mentor-metric-card__subtext">{subtext}</span> : null}
        </div>
    );
}

function MentorRecommendationCardWeb({ tone, eyebrow, title, topics, questionCount, secondaryCount, secondaryLabel, cta, onClick, disabled, emptyTitle, emptyText, hasEmptyState }) {
    const isGreen = tone === 'green';
    return (
        <article className={clsx('ve-mentor-recommend-card', isGreen ? 'is-green' : 'is-orange', hasEmptyState && 'is-empty')}>
            <div className="ve-mentor-recommend-card__header">
                <span className="ve-mentor-recommend-card__eyebrow">{eyebrow}</span>
                <span className="ve-mentor-recommend-card__glyph">
                    {isGreen ? <Sparkles className="h-4 w-4" /> : <Activity className="h-4 w-4" />}
                </span>
            </div>
            <h3 className="ve-mentor-recommend-card__title">{title}</h3>

            {hasEmptyState ? (
                <div className="ve-mentor-recommend-card__empty">
                    <p className="ve-mentor-recommend-card__empty-title">{emptyTitle}</p>
                    <p className="ve-mentor-recommend-card__empty-text">{emptyText}</p>
                </div>
            ) : (
                <>
                    {topics.length ? (
                        <ul className="ve-mentor-recommend-card__topics">
                            {topics.map((topic) => (
                                <li key={topic}>{topic}</li>
                            ))}
                        </ul>
                    ) : null}
                    <p className="ve-mentor-recommend-card__meta">{questionCount} Qs • {secondaryCount} {secondaryLabel}</p>
                </>
            )}

            {cta ? (
                <button
                    type="button"
                    disabled={disabled}
                    onClick={onClick}
                    aria-label={cta}
                    className="ve-mentor-recommend-card__button"
                >
                    {cta}
                    <ArrowRight className="h-4 w-4" />
                </button>
            ) : null}
        </article>
    );
}

function MentorSubjectCardWeb({ card, busy, onOpen }) {
    const visual = mentorSubjectVisual(card.title);

    return (
        <button
            role="button"
            tabIndex={0}
            onClick={onOpen}
            onKeyDown={(event) => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    onOpen();
                }
            }}
            type="button"
            className="ve-mentor-subject-card"
        >
            <div className="ve-mentor-subject-card__head">
                <span className={clsx('ve-mentor-subject-card__icon', visual.iconBg)}>
                    <MentorSubjectGlyphWeb title={card.title} />
                </span>
                <span className="ve-mentor-subject-card__percent">{card.readiness}%</span>
            </div>
            <p className="ve-mentor-subject-card__title">{card.title}</p>
            <div className="ve-mentor-subject-card__footer">
                <button
                    type="button"
                    disabled={busy}
                    onClick={(event) => {
                        event.stopPropagation();
                        onOpen();
                    }}
                    className={clsx('ve-mentor-subject-card__button', visual.buttonTone)}
                >
                    Practice
                </button>
            </div>
        </button>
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
    const direct = Number(payload?.question_count || payload?.taxonomy_question_ids?.length || payload?.question_ids?.length || 0);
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

function isRevisionGapLabel(text = '') {
    const normalized = String(text || '').trim().toLowerCase();
    return normalized.includes('coverage gap') || normalized.includes('review gaps') || normalized.includes('revision gaps');
}

function formatRevisionGapLabel(text = '', fallback = 'Revision Gaps') {
    const raw = String(text || '').trim();

    if (!raw) {
        return fallback;
    }

    return raw
        .replace(/coverage gap/gi, 'Revision Gaps')
        .replace(/review gaps/gi, 'Revision Gaps');
}

function formatTopicDisplayText(text = '') {
    return String(text || '')
        .replace(/Master Topics/g, 'Topics')
        .replace(/master topics/g, 'topics')
        .replace(/Master Topic/g, 'Topic')
        .replace(/master topic/g, 'topic')
        .replace(/master-topic/g, 'topic');
}

function buildSubjectMentorHeroConfig(detail = {}) {
    const improvementMeta = detail?.improvement_payload?.smart_practice || {};
    const subjectName = String(detail?.title || 'Recommended Practice').trim() || 'Recommended Practice';
    const focusTopic = String(detail?.hero_payload?.mentor?.master_topic_name || detail?.topic_name || '').trim();
    const baseProgress = Math.max(0, Math.min(100, Number(detail?.readiness || 0)));
    const progressDisplay = `${baseProgress}%`;
    const progressCaption = [detail?.trendLabel, detail?.studyTime].filter(Boolean).join(' • ') || 'Keep improving in this subject';
    const heroQuestionCount = mentorQuestionCount(detail?.hero_payload, detail?.heroMeta, 0);
    const improvementQuestionCount = mentorQuestionCount(detail?.improvement_payload, detail?.fullMeta || improvementMeta?.display_meta, 0);
    const discoveryQuestionCount = mentorQuestionCount(detail?.discovery_payload, detail?.discovery_meta, 0);
    const coverageQuestionCount = mentorQuestionCount(detail?.coverage_payload, detail?.coverage_meta, 0);

    const candidates = [
        detail?.hero_payload ? {
            key: 'weak_focus',
            payload: detail.hero_payload,
            title: subjectName,
            subtitle: formatTopicDisplayText(focusTopic || 'Weak topic focus'),
            tag: 'Weak topic focus',
            questionLabel: heroQuestionCount > 0 ? `${heroQuestionCount} Questions` : formatTopicDisplayText(detail?.heroMeta || ''),
            description: `This is the strongest next practice step inside ${subjectName} right now.`,
            cta: 'Start Practice',
        } : null,
        detail?.improvement_payload ? {
            key: 'improvement_mix',
            payload: detail.improvement_payload,
            title: subjectName,
            subtitle: improvementMeta?.variant ? 'Smart Practice Set' : 'Improvement mix',
            tag: 'Improvement mix',
            questionLabel: improvementQuestionCount > 0 ? `${improvementQuestionCount} Questions` : formatTopicDisplayText(detail?.fullMeta || improvementMeta?.display_meta || ''),
            description: formatTopicDisplayText(String(improvementMeta?.description || detail?.fullMeta || 'Focused practice on what matters most right now.').trim()),
            cta: String(improvementMeta?.cta || 'Start Practice').trim() || 'Start Practice',
        } : null,
        detail?.discovery_payload ? {
            key: 'new_coverage',
            payload: detail.discovery_payload,
            title: subjectName,
            subtitle: formatTopicDisplayText(String(detail?.discovery_label || 'New coverage').trim()),
            tag: 'New coverage',
            questionLabel: discoveryQuestionCount > 0 ? `${discoveryQuestionCount} Questions` : formatTopicDisplayText(detail?.discovery_meta || ''),
            description: formatTopicDisplayText(String(detail?.discoverySystem || 'Start with the topics you have not covered enough yet.').trim()),
            cta: 'Start New Topics',
        } : null,
        detail?.coverage_payload ? {
            key: 'coverage_gap',
            payload: detail.coverage_payload,
            title: subjectName,
            subtitle: formatRevisionGapLabel(detail?.coverage_label, 'Revision Gaps'),
            tag: 'Revision Gaps',
            questionLabel: coverageQuestionCount > 0 ? `${coverageQuestionCount} Questions` : formatTopicDisplayText(detail?.coverage_meta || ''),
            description: formatTopicDisplayText(String(detail?.coverageSystem || 'Review the topics where your coverage is still incomplete.').trim()),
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
        questionLabel: formatTopicDisplayText(String(selected.questionLabel || '').trim()),
        description: formatTopicDisplayText(selected.description),
        progressValue: baseProgress,
        progressDisplay,
        progressCaption,
        cta: selected.cta,
        payload: selected.payload,
    };
}

function buildSubjectMentorHeroCards(detail = {}) {
    const resolvedSubjectName = String(detail?.title || 'Recommended Practice').trim() || 'Recommended Practice';
    const rawCards = Array.isArray(detail?.hero_cards) && detail.hero_cards.length
        ? detail.hero_cards
        : [{
            id: 'subject-hero-fallback',
            eyebrow: 'AI Recommended',
            subject: resolvedSubjectName,
            subject_name: resolvedSubjectName,
            topic: formatTopicDisplayText(detail?.topic_name || 'Focused practice'),
            topic_name: formatTopicDisplayText(detail?.topic_name || 'Focused practice'),
            tag: 'Next Best Step',
            meta: formatTopicDisplayText(detail?.heroMeta || 'Not enough data yet'),
            progress: detail?.hero_progress ?? detail?.readiness ?? 0,
            progress_display: detail?.hero_progress_display || `${Math.max(0, Math.min(100, Number(detail?.hero_progress ?? detail?.readiness ?? 0)))}%`,
            progress_caption: detail?.hero_progress_caption || 'Not enough data',
            reason: 'Take a guided practice burst to build your first mentor signal.',
            payload: detail?.hero_payload || null,
        }];

    return rawCards.map((card, index) => {
        const cardTopic = formatTopicDisplayText(card?.payload?.mentor?.master_topic_name || card?.topic || card?.topic_name || detail?.topic_name || 'Focused practice');
        const cardSubject = card?.subject || card?.subject_name || card?.title || resolvedSubjectName;
        const cardQuestionCount = mentorQuestionCount(card?.payload, card?.meta, 0);
        const cardProgress = Math.max(0, Math.min(100, Number(card?.progress ?? detail?.hero_progress ?? detail?.readiness ?? 0)));

        return {
            id: card?.id || `subject-hero-${index}`,
            eyebrow: card?.eyebrow || (index === 0 ? 'AI Recommended' : 'Next Weak Area'),
            title: cardSubject,
            subtitle: cardTopic,
            tag: formatTopicDisplayText(card?.payload?.mentor?.master_topic_name || cardTopic || card?.tag || 'Next Weak Area'),
            questionLabel: cardQuestionCount > 0 ? `${cardQuestionCount} Questions` : '',
            description: formatTopicDisplayText(card?.reason || 'Target your weak area with guided practice.'),
            progressValue: cardProgress,
            progressDisplay: card?.progress_display || `${cardProgress}%`,
            progressCaption: formatTopicDisplayText(card?.progress_caption || 'Start your recovery'),
            progressState: card?.progress_state || card?.state || 'identified',
            cta: (card?.progress_state || card?.state) === 'in_progress_session' ? 'Resume Practice' : 'Start Practice',
            payload: card?.payload || null,
        };
    });

    const primary = buildSubjectMentorHeroConfig(detail);
    const improvementMeta = detail?.improvement_payload?.smart_practice || {};
    const subjectName = String(detail?.title || 'Recommended Practice').trim() || 'Recommended Practice';
    const discoveryQuestionCount = mentorQuestionCount(detail?.discovery_payload, detail?.discovery_meta, 0);
    const coverageQuestionCount = mentorQuestionCount(detail?.coverage_payload, detail?.coverage_meta, 0);
    const improvementQuestionCount = mentorQuestionCount(detail?.improvement_payload, detail?.fullMeta || improvementMeta?.display_meta, 0);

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
            questionLabel: improvementQuestionCount > 0 ? `${improvementQuestionCount} Questions` : String(detail?.fullMeta || improvementMeta?.display_meta || '').trim(),
            description: String(improvementMeta?.description || detail?.fullMeta || 'Focused practice on what matters most right now.').trim(),
            progressValue: primary.progressValue,
            progressDisplay: primary.progressDisplay,
            progressCaption: primary.progressCaption,
            trendLabel: detail?.trendLabel || 'Building',
            studyTime: detail?.studyTime || '0 hrs',
            cta: String(improvementMeta?.cta || 'Start Practice').trim() || 'Start Practice',
            payload: detail.improvement_payload,
        } : null,
        detail?.discovery_payload ? {
            id: 'new_coverage',
            eyebrow: 'Coverage Boost',
            title: subjectName,
            subtitle: String(detail?.discovery_label || 'New coverage').trim(),
            tag: 'New coverage',
            questionLabel: discoveryQuestionCount > 0 ? `${discoveryQuestionCount} Questions` : String(detail?.discovery_meta || '').trim(),
            description: String(detail?.discoverySystem || 'Start with the topics you have not covered enough yet.').trim(),
            progressValue: primary.progressValue,
            progressDisplay: primary.progressDisplay,
            progressCaption: primary.progressCaption,
            trendLabel: detail?.trendLabel || 'Building',
            studyTime: detail?.studyTime || '0 hrs',
            cta: 'Start New Topics',
            payload: detail.discovery_payload,
        } : null,
        detail?.coverage_payload ? {
            id: 'coverage_gap',
            eyebrow: 'Gap Review',
            title: subjectName,
            subtitle: formatRevisionGapLabel(detail?.coverage_label, 'Revision Gaps'),
            tag: 'Revision Gaps',
            questionLabel: coverageQuestionCount > 0 ? `${coverageQuestionCount} Questions` : String(detail?.coverage_meta || '').trim(),
            description: String(detail?.coverageSystem || 'Review the topics where your coverage is still incomplete.').trim(),
            progressValue: primary.progressValue,
            progressDisplay: primary.progressDisplay,
            progressCaption: primary.progressCaption,
            trendLabel: detail?.trendLabel || 'Building',
            studyTime: detail?.studyTime || '0 hrs',
            cta: 'Revision Gaps',
            payload: detail.coverage_payload,
        } : null,
    ].filter(Boolean);

    return cards.length ? cards : [{ id: 'fallback', eyebrow: 'AI Recommended', ...primary }];
}

function findResumeHeroCardIndex(cards = []) {
    return cards.findIndex((card) => `${card?.progressState || card?.progress_state || card?.state || ''}` === 'in_progress_session');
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
    const readinessValue = Math.max(0, Math.min(100, Number(detail?.readiness ?? 0)));
    const progressOffset = 226.08 - (readinessValue / 100) * 226.08;
    const TrendIcon = detail.trendDirection === 'down'
        ? TrendingDown
        : detail.trendDirection === 'flat'
            ? Activity
            : TrendingUp;
    const subjectHeroCards = buildSubjectMentorHeroCards(detail);
    const subjectResumeHeroIndex = findResumeHeroCardIndex(subjectHeroCards);
    const [subjectHeroIndex, setSubjectHeroIndex] = useState(0);
    const [subjectHeroPaused, setSubjectHeroPaused] = useState(false);
    const improvementMeta = detail.improvement_payload?.smart_practice || {};
    const improvementTitle = improvementMeta?.variant ? 'Smart Practice Set' : 'Full Improvement';
    const improvementDesc = formatTopicDisplayText(detail.fullMeta || improvementMeta?.display_meta || 'Focused practice on what matters most right now.');
    const improvementMetaLine = improvementMeta?.lane_breakdown_label || 'Why this?';
    const improvementNote = formatTopicDisplayText(improvementMeta?.description || 'Mix of weak and forgotten topics');
    const improvementCta = improvementMeta?.cta || 'Start Practice';

    useEffect(() => {
        setSubjectHeroIndex(subjectResumeHeroIndex >= 0 ? subjectResumeHeroIndex : 0);
        setSubjectHeroPaused(false);
    }, [subjectHeroCards.length, detail?.title, subjectResumeHeroIndex]);

    useEffect(() => {
        if (subjectHeroCards.length <= 1 || subjectHeroPaused || subjectResumeHeroIndex >= 0) {
            return undefined;
        }

        const timer = window.setInterval(() => {
            setSubjectHeroIndex((current) => (current + 1) % subjectHeroCards.length);
        }, 3400);

        return () => window.clearInterval(timer);
    }, [subjectHeroCards.length, subjectHeroPaused, subjectResumeHeroIndex]);

    return (
        <div className="subject-mentor">
            <StudentDetailHeader
                tone="mentor"
                title={detail.title}
                subtitle="Improve this subject with AI guidance"
                onBack={onBack}
                rightContent={(
                    <span className="student-detail-header__icon" aria-hidden="true">
                        <BookOpen className="h-5 w-5" />
                    </span>
                )}
            />

            <div className="subject-mentor__insights">
                <article className="subject-mentor__insight">
                    <p className="subject-mentor__insight-title">Exam Readiness</p>
                    <div className="subject-mentor__insight-body">
                        <div className="subject-mentor__ring-wrap">
                            <svg className="subject-mentor__ring" viewBox="0 0 96 96" aria-hidden="true">
                                <circle className="subject-mentor__ring-track" cx="48" cy="48" r="36" />
                                <circle className="subject-mentor__ring-fill" cx="48" cy="48" r="36" strokeDasharray="226.08" strokeDashoffset={progressOffset} />
                            </svg>
                            <div className="subject-mentor__ring-label">{readinessValue}%</div>
                        </div>
                        <div className="subject-mentor__insight-copy">
                            <p className="subject-mentor__subject-name">{detail.title}</p>
                            <p className="subject-mentor__insight-text">Built from submitted mocks, subject coverage, revision and recent study</p>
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

            <section className="ve-mentor-hero-shell subject-mentor__hero-shell">
                <div
                    className="ve-mentor-hero-viewport"
                    onMouseEnter={() => setSubjectHeroPaused(true)}
                    onMouseLeave={() => setSubjectHeroPaused(false)}
                    onTouchStart={() => setSubjectHeroPaused(true)}
                    onTouchEnd={() => setSubjectHeroPaused(false)}
                >
                    <div
                        className="ve-mentor-hero-track"
                        style={{
                            width: `${subjectHeroCards.length * 100}%`,
                            transform: `translateX(-${subjectHeroIndex * (100 / subjectHeroCards.length)}%)`,
                            transition: 'transform 420ms ease',
                        }}
                    >
                        {subjectHeroCards.map((subjectHero, index) => (
                            <div
                                key={subjectHero.id || `subject-hero-${index}`}
                                className="ve-mentor-hero-slide"
                                style={{ width: `${100 / subjectHeroCards.length}%` }}
                            >
                                <section className="ve-mentor-hero subject-mentor__hero-card">
                                    <div className="ve-mentor-hero__top">
                                        <div className="ve-mentor-hero__content">
                                            <div className="ve-mentor-hero__title-row">
                                                <span className="ve-mentor-hero__icon-box">
                                                    <BookOpen className="h-5 w-5" />
                                                </span>
                                                <div className="ve-mentor-hero__titles">
                                                    <h2 className="ve-mentor-hero__title">{subjectHero.title}</h2>
                                                    <p className="ve-mentor-hero__subtitle">{subjectHero.subtitle || subjectHero.title}</p>
                                                </div>
                                            </div>

                                            <div className="ve-mentor-hero__meta-row">
                                                <span className="ve-mentor-hero__pill ve-mentor-hero__pill--weak">{subjectHero.tag}</span>
                                                {subjectHero.questionLabel ? (
                                                    <span className="ve-mentor-hero__pill ve-mentor-hero__pill--count">{subjectHero.questionLabel}</span>
                                                ) : null}
                                            </div>

                                        </div>

                                        <div className="ve-mentor-hero__side">
                                            <span className="ve-mentor-hero__ai-badge">
                                                <Sparkles className="h-3.5 w-3.5" />
                                                {subjectHero.eyebrow}
                                            </span>
                                            <div className="ve-mentor-hero__art">
                                                <MentorTargetArtWeb tone="green" />
                                            </div>
                                        </div>
                                    </div>

                                    <div className="ve-mentor-hero__progress-head">
                                        <span className="ve-mentor-hero__progress-label">Current Progress</span>
                                        <span className="ve-mentor-hero__progress-value">{subjectHero.progressDisplay}</span>
                                    </div>
                                    <div className="ve-mentor-hero__progress-track">
                                        <div className="ve-mentor-hero__progress-fill" style={{ width: `${subjectHero.progressValue}%` }} />
                                    </div>

                                    <button
                                        type="button"
                                        disabled={busy || !subjectHero.payload}
                                        onClick={() => subjectHero.payload && onStart(subjectHero.payload)}
                                        className="ve-mentor-hero__cta"
                                    >
                                        {subjectHero.cta}
                                        <ArrowRight className="h-4 w-4" />
                                    </button>
                                </section>
                            </div>
                        ))}
                    </div>
                </div>

                {subjectHeroCards.length > 1 ? (
                    <div className="ve-mentor-hero-dots">
                        {subjectHeroCards.map((subjectHero, index) => (
                            <button
                                key={subjectHero.id || `subject-hero-dot-${index}`}
                                type="button"
                                className={clsx('ve-mentor-hero-dot', index === subjectHeroIndex && 'is-active')}
                                onClick={() => setSubjectHeroIndex(index)}
                                aria-label={`Go to subject recommendation ${index + 1}`}
                            />
                        ))}
                    </div>
                ) : null}
            </section>

            <article className="subject-mentor__action subject-mentor__action--coverage">
                <div className="subject-mentor__action-head">
                    <div>
                        <h3 className="subject-mentor__action-title">New Coverage</h3>
                    </div>
                    <div className="subject-mentor__action-icon">
                        <Sparkles className="h-4 w-4" />
                    </div>
                </div>
                <div className="subject-mentor__action-meta">
                    <span>Suggested by AI</span>
                    <span>{detail.discovery_meta || 'Start new or lightly covered topics'}</span>
                </div>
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
                        <h3 className="subject-mentor__action-title">Revision Gaps</h3>
                    </div>
                    <div className="subject-mentor__action-icon">
                        <CircleAlert className="h-4 w-4" />
                    </div>
                </div>
                <div className="subject-mentor__action-meta">
                    <span>Suggested by AI</span>
                    <span>{detail.coverage_meta || 'Why this?'}</span>
                </div>
                <button
                    type="button"
                    disabled={busy || !detail.coverage_payload}
                    onClick={() => detail.coverage_payload && onStart(detail.coverage_payload)}
                    className="subject-mentor__action-button subject-mentor__action-button--coverage"
                >
                    Revision Gaps
                </button>
            </article>

            <article className="subject-mentor__action subject-mentor__action--improvement">
                <div className="subject-mentor__action-head">
                    <div>
                        <h3 className="subject-mentor__action-title">{improvementTitle}</h3>
                    </div>
                    <div className="subject-mentor__action-icon">
                        <TrendingUp className="h-4 w-4" />
                    </div>
                </div>
                <div className="subject-mentor__action-meta">
                    <span>Suggested by AI</span>
                    <span>{improvementMetaLine}</span>
                </div>
                <button
                    type="button"
                    disabled={busy}
                    onClick={() => detail.improvement_payload && onStart(detail.improvement_payload)}
                    className="subject-mentor__action-button subject-mentor__action-button--improvement"
                >
                    {improvementCta}
                </button>
            </article>
        </div>
    );
}


export default PracticePage;
