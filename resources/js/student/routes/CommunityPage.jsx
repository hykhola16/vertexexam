import React, { useEffect, useMemo, useRef, useState } from 'react';
import clsx from 'clsx';
import { useNavigate } from 'react-router-dom';
import { Activity, Bell, Check, CheckCircle2, Filter, ImagePlus, MessageSquare, MoreHorizontal, Moon, Pencil, Search, Sparkles, Sun, TrendingDown, TrendingUp, UsersRound, X } from 'lucide-react';
import {
  HeaderAvatarBadge,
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
  getCommunityStatus,
  getCommunityTextPreview,
  getCommunityTitle,
  getCommunityVisibleTags,
  getInitials,
  isMeaningfulCommunityPost,
} from '../app/StudentAppRoot';

function CommunityPage({ community, bootstrap, theme = 'light', onToggleTheme, onOpenUpgrade, onOpenNotifications, notificationUnreadCount = 0 }) {
    const navigate = useNavigate();
    const loadMoreRef = useRef(null);
    const composerImageRef = useRef(null);
    const replyImageRef = useRef(null);
    const filterBarRef = useRef(null);
    const [viewerImageUrl, setViewerImageUrl] = useState('');
    const [writeLockOpen, setWriteLockOpen] = useState(false);
    const ThemeIcon = theme === 'light' ? Moon : Sun;
    const branding = bootstrap?.platform?.branding || null;
    const logoUrl = branding?.app_logo_url || branding?.website_logo_url || null;
    const brandInitial = branding?.brand_initial || getInitials(bootstrap?.user?.name || 'Vertex Exam').slice(0, 1);
    const unreadCount = Number(notificationUnreadCount || bootstrap?.notifications_meta?.unread_count || countUnreadNotifications(bootstrap?.notifications || []));
    const firstName = bootstrap?.user?.name?.split(' ')?.[0] || 'Student';
    const canWriteCommunity = `${bootstrap?.user?.plan_type || ''}`.trim().toLowerCase() === 'premium';

    const filteredTags = useMemo(() => communityTagOptions.filter((tag) => tag.toLowerCase().includes(community.composer.tagSearch.trim().toLowerCase())), [community.composer.tagSearch]);
    const visibleCommunityItems = useMemo(() => community.items.filter(isMeaningfulCommunityPost), [community.items]);
    const communityFilters = useMemo(() => buildCommunityFilterOptions(visibleCommunityItems, community.filter), [visibleCommunityItems, community.filter]);
    const communityInsights = useMemo(() => buildCommunityInsights(visibleCommunityItems), [visibleCommunityItems]);
    const topTags = communityInsights.topTags.slice(0, 6);
    const topContributors = communityInsights.topContributors;
    const hasVisibleFeed = visibleCommunityItems.length > 0;
    const showDesktopInsights = communityInsights.totalPosts > 0;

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
            removeImage: false,
        }));
    };

    const onReplyImageChange = (event) => {
        const file = event.target.files?.[0];
        if (!file) return;

        community.setReplyDraft((current) => ({
            ...current,
            image: file,
            imagePreview: URL.createObjectURL(file),
            removeImage: false,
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
    const requestCommunityWriteAccess = () => setWriteLockOpen(true);
    const handleManageCommunityPlan = () => {
        setWriteLockOpen(false);
        onOpenUpgrade?.('Upgrade your plan to use this feature.');
    };

    return (
        <div className="ve-community-page">
            {community.thread ? (
                <StudentDetailHeader
                    tone="community"
                    title="Community"
                    subtitle="Discussion thread"
                    onBack={community.closeThread}
                    rightContent={(
                        <StudentHeaderIconButton label="Toggle theme" onClick={() => onToggleTheme?.()}>
                            <ThemeIcon className="h-5 w-5" />
                        </StudentHeaderIconButton>
                    )}
                />
            ) : (
                <StudentMainHeader
                    tone="community"
                    branding={branding}
                    title="Community"
                    subtitle="Ask doubts, share knowledge & grow together."
                    searchContent={(
                        <div className="student-header-search">
                            <Search className="student-header-search__icon" />
                            <input
                                type="text"
                                value={community.query}
                                onChange={(event) => community.setQuery(event.target.value)}
                                className="student-header-search__input"
                                placeholder="Search questions, topics or users..."
                            />
                            <button
                                type="button"
                                className="student-header-search__filter"
                                onClick={() => filterBarRef.current?.scrollIntoView({ behavior: 'smooth', block: 'center' })}
                                aria-label="Scroll to community filters"
                            >
                                <Filter className="h-4 w-4" />
                                <span>Filters</span>
                            </button>
                        </div>
                    )}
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
                                label={`Profile for ${firstName}`}
                                onClick={() => navigate('/profile')}
                                className="student-header__desktop-action"
                            >
                                <HeaderAvatarBadge avatarUrl={bootstrap.user.avatar_url || ''} name={firstName} />
                            </StudentHeaderIconButton>
                        </>
                    )}
                />
            )}

            {!community.thread ? (
                <div className="ve-community-shell">
                    <div ref={filterBarRef} className="ve-community-filters" role="tablist" aria-label="Community filters">
                        {communityFilters.map((option) => (
                            <button
                                key={option.value}
                                type="button"
                                className={clsx('ve-community-filter-chip', community.filter === option.value && 'is-active')}
                                onClick={() => community.setFilter(option.value)}
                                aria-pressed={community.filter === option.value}
                            >
                                {option.label}
                            </button>
                        ))}
                    </div>

                    <div className="ve-community-layout">
                        <main className="ve-community-main">
                            <section className="ve-community-ask-banner">
                                <div className="ve-community-ask-banner__icon">
                                    <Pencil className="h-6 w-6" />
                                </div>
                                <div className="ve-community-ask-banner__copy">
                                    <h2 className="ve-community-ask-banner__title">Have a doubt? Ask the community</h2>
                                    <p className="ve-community-ask-banner__subtitle">Get answers from students &amp; experts and clear your concepts.</p>
                                </div>
                                <button type="button" className="ve-community-ask-banner__button" onClick={canWriteCommunity ? () => community.setComposerOpen(true) : requestCommunityWriteAccess}>
                                    <Pencil className="h-4 w-4" />
                                    <span>Ask Doubt</span>
                                </button>
                            </section>

                            <section className="ve-community-feed">
                                {community.loading && (
                                    <div className="ve-community-feed__skeletons">
                                        {communitySkeletonItems.map((item) => (
                                            <div key={item.id} className="ve-community-skeleton-card" />
                                        ))}
                                    </div>
                                )}

                                {!community.loading && community.error && (
                                    <div className="ve-community-state">
                                        <p className="ve-community-state__title">Could not load doubts</p>
                                        <p className="ve-community-state__copy">{community.error}</p>
                                        <button type="button" className="ve-community-state__button" onClick={community.retry}>Retry</button>
                                    </div>
                                )}

                                {!community.loading && !community.error && !hasVisibleFeed && (
                                    <div className="ve-community-state">
                                        <UsersRound className="ve-community-state__illustration" />
                                        <p className="ve-community-state__title">No doubts yet</p>
                                        <p className="ve-community-state__copy">Ask the community and get help.</p>
                                        <button type="button" className="ve-community-state__button" onClick={canWriteCommunity ? () => community.setComposerOpen(true) : requestCommunityWriteAccess}>Ask Doubt</button>
                                    </div>
                                )}

                                {!community.loading && !community.error && hasVisibleFeed && visibleCommunityItems.map((doubt) => (
                                    <CommunityDoubtCard
                                        key={doubt.id}
                                        doubt={doubt}
                                        onOpen={() => community.openThread(doubt.id, community.threadSort)}
                                        onUpvote={() => community.toggleUpvote({ doubtId: doubt.id })}
                                        onDownvote={() => community.toggleDownvote({ doubtId: doubt.id })}
                                        onEdit={doubt.canEdit ? () => community.startEditDoubt(doubt) : null}
                                        onDelete={doubt.canDelete ? () => community.removeDoubt(doubt.id) : null}
                                        onToggleSolved={doubt.canMarkSolved ? () => community.toggleSolvedState(doubt.id) : null}
                                        onOpenImage={setViewerImageUrl}
                                    />
                                ))}

                                <div ref={loadMoreRef} className="ve-community-feed__loader">
                                    {community.loadingMore ? (
                                        <span className="ve-community-feed__loading">Loading more...</span>
                                    ) : community.pagination.hasMore && hasVisibleFeed ? (
                                        <button type="button" className="ve-community-feed__load-button" onClick={community.loadMore}>Load More</button>
                                    ) : null}
                                </div>
                            </section>
                        </main>

                        <aside className="ve-community-side">
                            <section className="ve-community-side-card ve-community-side-card--composer">
                                <div className="ve-community-side-card__icon">
                                    <Sparkles className="h-5 w-5" />
                                </div>
                                <h3 className="ve-community-side-card__title">Ask your doubt</h3>
                                <p className="ve-community-side-card__copy">Post a clear question with tags and optional image to get faster answers.</p>
                                <button type="button" className="ve-community-side-card__cta" onClick={canWriteCommunity ? () => community.setComposerOpen(true) : requestCommunityWriteAccess}>Ask Doubt</button>
                            </section>

                            {showDesktopInsights ? (
                                <section className="ve-community-side-card">
                                    <h3 className="ve-community-side-card__title">Community Stats</h3>
                                    <div className="ve-community-stats-grid">
                                        <div className="ve-community-stat">
                                            <UsersRound className="ve-community-stat__icon" />
                                            <strong>{communityInsights.totalPosts}</strong>
                                            <span>Total Questions</span>
                                        </div>
                                        <div className="ve-community-stat">
                                            <MessageSquare className="ve-community-stat__icon" />
                                            <strong>{communityInsights.totalAnswers}</strong>
                                            <span>Total Answers</span>
                                        </div>
                                        <div className="ve-community-stat">
                                            <CheckCircle2 className="ve-community-stat__icon" />
                                            <strong>{communityInsights.solvedCount}</strong>
                                            <span>Solved Questions</span>
                                        </div>
                                        <div className="ve-community-stat">
                                            <Activity className="ve-community-stat__icon" />
                                            <strong>{communityInsights.activeToday}</strong>
                                            <span>Active Today</span>
                                        </div>
                                    </div>
                                </section>
                            ) : null}

                            {topTags.length ? (
                                <section className="ve-community-side-card">
                                    <div className="ve-community-side-card__row">
                                        <h3 className="ve-community-side-card__title">Popular Topics</h3>
                                    </div>
                                    <div className="ve-community-topic-list">
                                        {topTags.map((tag) => (
                                            <span key={tag.label} className="ve-community-topic-pill">
                                                <strong>{tag.label}</strong>
                                                <span>{tag.count}</span>
                                            </span>
                                        ))}
                                    </div>
                                </section>
                            ) : null}

                            {topContributors.length > 1 ? (
                                <section className="ve-community-side-card">
                                    <div className="ve-community-side-card__row">
                                        <h3 className="ve-community-side-card__title">Top Contributors</h3>
                                    </div>
                                    <div className="ve-community-contributor-list">
                                        {topContributors.map((contributor, index) => (
                                            <div key={contributor.id} className="ve-community-contributor">
                                                <span className="ve-community-contributor__rank">{index + 1}</span>
                                                <div className="ve-community-contributor__avatar">{contributor.initials}</div>
                                                <div className="ve-community-contributor__copy">
                                                    <strong>{contributor.name}</strong>
                                                    <span>{contributor.answers} answers</span>
                                                </div>
                                                <span className="ve-community-contributor__score">+{contributor.score}</span>
                                            </div>
                                        ))}
                                    </div>
                                </section>
                            ) : null}
                        </aside>
                    </div>
                </div>
            ) : (
                <div className="ve-community-shell ve-community-shell--thread">
                    <div className="ve-community-thread">
                        <div className="ve-community-thread__scroll">
                            {community.threadLoading ? (
                                <div className="ve-community-skeleton-card ve-community-skeleton-card--thread" />
                            ) : (
                                <>
                                    <CommunityDoubtCard
                                        doubt={community.thread.doubt}
                                        expanded
                                        onUpvote={() => community.toggleUpvote({ doubtId: community.thread.doubt.id })}
                                        onDownvote={() => community.toggleDownvote({ doubtId: community.thread.doubt.id })}
                                        onOpen={null}
                                        onEdit={community.thread.doubt.canEdit ? () => community.startEditDoubt(community.thread.doubt) : null}
                                        onDelete={community.thread.doubt.canDelete ? () => community.removeDoubt(community.thread.doubt.id) : null}
                                        onToggleSolved={community.thread.doubt.canMarkSolved ? () => community.toggleSolvedState(community.thread.doubt.id) : null}
                                        onOpenImage={setViewerImageUrl}
                                    />

                                    <div className="ve-community-thread__toolbar">
                                        <div className="ve-community-thread__sort">
                                            {['top', 'latest'].map((value) => (
                                                <button
                                                    key={value}
                                                    type="button"
                                                    className={clsx('ve-community-thread__sort-chip', community.threadSort === value && 'is-active')}
                                                    onClick={() => community.setThreadSort(value)}
                                                >
                                                    {value === 'top' ? 'Top' : 'Latest'}
                                                </button>
                                            ))}
                                        </div>
                                    </div>

                                    <div className="ve-community-thread__replies">
                                        {community.thread.replies.length ? community.thread.replies.map((reply) => (
                                            <CommunityReplyCard
                                                key={reply.id}
                                                reply={reply}
                                                onUpvote={() => community.toggleUpvote({ replyId: reply.id })}
                                                onDownvote={() => community.toggleDownvote({ replyId: reply.id })}
                                                onEdit={reply.canEdit ? () => community.startEditReply(reply) : null}
                                                onDelete={reply.canDelete ? () => community.removeReply(reply.id) : null}
                                                onOpenImage={setViewerImageUrl}
                                            />
                                        )) : (
                                            <div className="ve-community-thread__empty">No replies yet. Be the first one to help.</div>
                                        )}
                                    </div>
                                </>
                            )}
                        </div>

                        {canWriteCommunity ? (
                            <div className="community-replybar">
                                <input
                                    value={community.replyDraft.text}
                                    onChange={(event) => community.setReplyDraft((current) => ({ ...current, text: event.target.value }))}
                                    className="community-replybar__input"
                                    aria-label={community.editingReplyId ? 'Edit your reply' : 'Write a reply'}
                                    placeholder={community.editingReplyId ? 'Edit your reply' : 'Write a reply'}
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
                                    <span>{community.replyBusy ? (community.editingReplyId ? 'Saving...' : 'Sending...') : (community.editingReplyId ? 'Save' : 'Reply')}</span>
                                </button>
                                {community.editingReplyId ? (
                                    <button type="button" className="community-replybar__cancel" onClick={community.cancelReplyEdit}>
                                        <span>Cancel</span>
                                    </button>
                                ) : null}
                                <input ref={replyImageRef} type="file" accept="image/*" className="hidden" onChange={onReplyImageChange} />
                            </div>
                        ) : (
                            <div className="community-replybar community-replybar--locked">
                                <button type="button" className="community-replybar__gate" onClick={requestCommunityWriteAccess}>Answer</button>
                            </div>
                        )}
                        {canWriteCommunity && community.replyDraft.imagePreview && (
                            <div className="community-replybar__preview">
                                <img src={community.replyDraft.imagePreview} alt="Reply attachment preview" className="community-sheet__preview-image" />
                                <button
                                    type="button"
                                    className="community-sheet__remove"
                                    onClick={() => community.setReplyDraft((current) => ({
                                        ...current,
                                        image: null,
                                        imagePreview: '',
                                        existingImageUrl: '',
                                        removeImage: true,
                                    }))}
                                >
                                    <X className="h-4 w-4" />
                                </button>
                            </div>
                        )}
                    </div>
                </div>
            )}

            {community.composerOpen && canWriteCommunity && (
                <div className="community-sheet" role="dialog" aria-modal="true" aria-labelledby="community-composer-title">
                    <div className="community-sheet__backdrop" onClick={community.closeComposer} aria-hidden="true" />
                    <div className="community-sheet__panel">
                        <div className="community-sheet__topbar">
                            <span className="community-sheet__topbar-side" aria-hidden="true" />
                            <h2 id="community-composer-title" className="community-sheet__title">{community.editingDoubtId ? 'Edit Post' : 'Ask a Doubt'}</h2>
                            <button type="button" className="community-sheet__close" onClick={community.closeComposer} aria-label="Close ask a doubt">
                                <X className="h-5 w-5" />
                            </button>
                        </div>

                        <div className="community-sheet__content">
                            <div
                                className="community-sheet__upload"
                                onClick={() => composerImageRef.current?.click()}
                                onKeyDown={(event) => {
                                    if (event.key === 'Enter' || event.key === ' ') {
                                        event.preventDefault();
                                        composerImageRef.current?.click();
                                    }
                                }}
                                role="button"
                                tabIndex={0}
                                aria-label="Add an image to this community post"
                            >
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
                                                community.setComposer((current) => ({
                                                    ...current,
                                                    image: null,
                                                    imagePreview: '',
                                                    existingImageUrl: '',
                                                    removeImage: true,
                                                }));
                                            }}
                                        >
                                            <X className="h-4 w-4" />
                                        </button>
                                    </div>
                                )}
                            </div>
                            <input ref={composerImageRef} type="file" accept="image/*" className="hidden" aria-label="Choose community post image" onChange={onComposerImageChange} />

                            <input
                                className="community-sheet__input"
                                aria-label="Community post title"
                                placeholder="Enter title"
                                maxLength={100}
                                value={community.composer.title}
                                onChange={(event) => community.setComposer((current) => ({ ...current, title: event.target.value }))}
                            />

                            <textarea
                                className="community-sheet__textarea"
                                aria-label="Community post description"
                                placeholder="Describe your doubt"
                                value={community.composer.description}
                                onChange={(event) => community.setComposer((current) => ({ ...current, description: event.target.value }))}
                            />

                            <div className="community-sheet__tags">
                                <input
                                    className="community-sheet__input"
                                    aria-label="Search community tags"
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
                                                    aria-pressed={community.composer.tags.includes(tag)}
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
                                {community.composerBusy ? (community.editingDoubtId ? 'Saving...' : 'Posting...') : (community.editingDoubtId ? 'Save Changes' : 'Post Doubt')}
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {viewerImageUrl && (
                <div className="ve-community-image-viewer" role="dialog" aria-modal="true" aria-label="Community image preview">
                    <button type="button" className="ve-community-image-viewer__backdrop" onClick={() => setViewerImageUrl('')} aria-label="Close image preview" />
                    <div className="ve-community-image-viewer__panel">
                        <button type="button" className="ve-community-image-viewer__close" onClick={() => setViewerImageUrl('')} aria-label="Close image preview">
                            <X className="h-5 w-5" />
                        </button>
                        <img src={viewerImageUrl} alt="Community attachment" className="ve-community-image-viewer__image" />
                    </div>
                </div>
            )}

            {writeLockOpen && (
                <div className="ve-profile-modal" role="dialog" aria-modal="true" aria-label="Upgrade plan required">
                    <div className="ve-profile-modal__backdrop" onClick={() => setWriteLockOpen(false)} aria-hidden="true" />
                    <div className="ve-profile-modal__panel">
                        <h3 className="ve-profile-modal__title">Upgrade Plan</h3>
                        <p className="ve-profile-modal__copy">Upgrade your plan to use this feature.</p>
                        <div className="ve-profile-modal__actions">
                            <button type="button" className="ve-profile-modal__button is-cancel" onClick={() => setWriteLockOpen(false)}>
                                Not now
                            </button>
                            <button type="button" className="ve-profile-modal__button is-primary" onClick={handleManageCommunityPlan}>
                                Upgrade Plan
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}

function CommunityDoubtCard({ doubt, onOpen, onUpvote, onDownvote, onToggleSolved, onOpenImage, onEdit, onDelete, expanded = false }) {
    const metaTags = getCommunityVisibleTags(doubt, expanded ? 6 : 3);
    const status = getCommunityStatus(doubt);
    const title = getCommunityTitle(doubt);
    const description = getCommunityTextPreview(doubt);
    const feedLabel = String(doubt?.category || doubt?.subject || metaTags[0] || 'General').trim();
    const voteCount = Number(doubt?.upvotesCount || 0);
    const replyCount = Number(doubt?.repliesCount || 0);
    const userName = doubt?.user?.name || 'Community Member';
    const [menuOpen, setMenuOpen] = useState(false);
    const hasMenu = Boolean(onEdit || onDelete || onToggleSolved);

    return (
        <article className={clsx('ve-community-card', doubt.imageUrl && !expanded && 'has-thumb', expanded && 'is-expanded')}>
            <div className="ve-community-card__header">
                <div className="ve-community-card__user">
                    <div className="ve-community-card__avatar">{getInitials(userName)}</div>
                    <div className="ve-community-card__identity">
                        <p className="ve-community-card__name">{userName}</p>
                        <p className="ve-community-card__meta">{formatRelativeTime(doubt.createdAt)} • Community • {feedLabel}</p>
                    </div>
                </div>
                <div className="ve-community-card__header-actions">
                    <span className={clsx('ve-community-card__status', `is-${status.tone}`)}>{status.label}</span>
                    {hasMenu ? (
                        <div className="ve-community-card__menu-wrap">
                            <button
                                type="button"
                                className="ve-community-card__menu"
                                aria-label="More"
                                onClick={(event) => {
                                    event.stopPropagation();
                                    setMenuOpen((current) => !current);
                                }}
                            >
                                <MoreHorizontal className="h-5 w-5" />
                            </button>
                            {menuOpen ? (
                                <div className="ve-community-card__menu-popover" onClick={(event) => event.stopPropagation()}>
                                    {onEdit ? <button type="button" className="ve-community-card__menu-item" onClick={() => { setMenuOpen(false); onEdit(); }}>Edit</button> : null}
                                    {onToggleSolved ? <button type="button" className="ve-community-card__menu-item" onClick={() => { setMenuOpen(false); onToggleSolved(); }}>{doubt.isSolved ? 'Mark Unsolved' : 'Mark Solved'}</button> : null}
                                    {onDelete ? <button type="button" className="ve-community-card__menu-item is-danger" onClick={() => { setMenuOpen(false); onDelete(); }}>Delete</button> : null}
                                </div>
                            ) : null}
                        </div>
                    ) : null}
                </div>
            </div>

            <div className="ve-community-card__body">
                <div className="ve-community-card__copy">
                    <h3 className={clsx('ve-community-card__title', !expanded && 'is-clamped')}>{title}</h3>
                    {description ? (
                        <p className={clsx('ve-community-card__description', !expanded && 'is-clamped')}>{description}</p>
                    ) : null}
                    {metaTags.length ? (
                        <div className="ve-community-card__tags">
                            {metaTags.map((tag, index) => (
                                <span key={`${tag}-${index}`} className="ve-community-card__tag">{tag}</span>
                            ))}
                        </div>
                    ) : null}
                </div>

                {!expanded && doubt.imageUrl ? (
                    <div className="ve-community-card__thumb-wrap">
                        <button
                            type="button"
                            className="ve-community-card__image-button ve-community-card__image-button--thumb"
                            onClick={(event) => {
                                event.stopPropagation();
                                onOpenImage?.(doubt.imageUrl);
                            }}
                            aria-label="Open image preview"
                        >
                            <img src={doubt.imageUrl} alt={title} className="ve-community-card__thumb" />
                        </button>
                    </div>
                ) : null}

                {expanded && doubt.imageUrl ? (
                    <button
                        type="button"
                        className="ve-community-card__image-button"
                        onClick={(event) => {
                            event.stopPropagation();
                            onOpenImage?.(doubt.imageUrl);
                        }}
                        aria-label="Open image preview"
                    >
                        <img src={doubt.imageUrl} alt={title} className="ve-community-card__image" />
                    </button>
                ) : null}
            </div>

            <div className="ve-community-card__footer">
                <button type="button" className={clsx('ve-community-card__metric', doubt.hasUpvoted && 'is-active')} onClick={onUpvote}>
                    <TrendingUp className="ve-community-card__metric-icon" />
                    <span>{voteCount}</span>
                </button>
                <button type="button" className={clsx('ve-community-card__metric', doubt.hasDownvoted && 'is-active')} onClick={onDownvote}>
                    <TrendingDown className="ve-community-card__metric-icon" />
                </button>
                <span className="ve-community-card__metric ve-community-card__metric--passive">
                    <MessageSquare className="ve-community-card__metric-icon" />
                    <span>{replyCount} Answers</span>
                </span>

                <span className="ve-community-card__footer-spacer" />

                {onToggleSolved ? (
                    <button type="button" className="ve-community-card__open-button ve-community-card__open-button--ghost" onClick={onToggleSolved}>
                        {doubt.isSolved ? 'Mark Unsolved' : 'Mark Solved'}
                    </button>
                ) : null}

                {onOpen ? (
                    <button type="button" className="ve-community-card__open-button" onClick={onOpen}>
                        Open
                    </button>
                ) : null}
            </div>
        </article>
    );
}

function CommunityReplyCard({ reply, onUpvote, onDownvote, onOpenImage, onEdit, onDelete }) {
    const userName = reply?.user?.name || 'Community Member';
    const [menuOpen, setMenuOpen] = useState(false);
    const hasMenu = Boolean(onEdit || onDelete);

    return (
        <article className="ve-community-reply">
            <div className="ve-community-reply__header">
                <div className="ve-community-reply__header-main">
                    <div className="ve-community-reply__avatar">{getInitials(userName)}</div>
                    <div className="ve-community-reply__meta">
                        <p className="ve-community-reply__name">{userName}</p>
                        <p className="ve-community-reply__time">{formatRelativeTime(reply.createdAt)}</p>
                    </div>
                </div>
                {hasMenu ? (
                    <div className="ve-community-card__menu-wrap">
                        <button
                            type="button"
                            className="ve-community-card__menu"
                            aria-label="Reply actions"
                            onClick={() => setMenuOpen((current) => !current)}
                        >
                            <MoreHorizontal className="h-5 w-5" />
                        </button>
                        {menuOpen ? (
                            <div className="ve-community-card__menu-popover ve-community-card__menu-popover--reply">
                                {onEdit ? <button type="button" className="ve-community-card__menu-item" onClick={() => { setMenuOpen(false); onEdit(); }}>Edit</button> : null}
                                {onDelete ? <button type="button" className="ve-community-card__menu-item is-danger" onClick={() => { setMenuOpen(false); onDelete(); }}>Delete</button> : null}
                            </div>
                        ) : null}
                    </div>
                ) : null}
            </div>

            <p className="ve-community-reply__text">{reply.text}</p>
            {reply.imageUrl ? (
                <button
                    type="button"
                    className="ve-community-card__image-button"
                    onClick={() => onOpenImage?.(reply.imageUrl)}
                    aria-label="Open image preview"
                >
                    <img src={reply.imageUrl} alt="Reply attachment" className="ve-community-card__image" />
                </button>
            ) : null}

            <button type="button" className={clsx('ve-community-card__metric mt-3', reply.hasUpvoted && 'is-active')} onClick={onUpvote}>
                <TrendingUp className="ve-community-card__metric-icon" />
                <span>{Number(reply?.upvotesCount || 0)}</span>
            </button>
            <button type="button" className={clsx('ve-community-card__metric mt-3', reply.hasDownvoted && 'is-active')} onClick={onDownvote}>
                <TrendingDown className="ve-community-card__metric-icon" />
            </button>
        </article>
    );
}

export default CommunityPage;
