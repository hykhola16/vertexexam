import React from 'react';
import { History, RefreshCcw } from 'lucide-react';
import { MetricMini, SectionCard, StudentMainHeader, labelize, revisionCategories } from '../app/StudentAppRoot';

function RevisionPage({ bootstrap, busy, onStartRevision }) {
    const revisionQueue = Array.isArray(bootstrap.revision_queue) ? bootstrap.revision_queue : [];
    const questionIds = revisionQueue.map((item) => item.question_id).filter(Boolean);
    const hasRevisionQuestions = questionIds.length > 0;

    return (
        <div className="student-page student-page--revision">
            <StudentMainHeader
                tone="revision"
                branding={bootstrap.platform?.branding || null}
                title="Revision"
                subtitle="Revisit the questions that need another look."
            />

            <div className="student-page__content student-page__content--reading">
                <SectionCard
                    title="Retention Engine"
                    icon={RefreshCcw}
                    actionLabel={busy ? 'Starting...' : (hasRevisionQuestions ? 'Start Queue' : 'Queue Empty')}
                    actionDisabled={busy || !hasRevisionQuestions}
                    onAction={() => onStartRevision(questionIds)}
                >
                    <div className="revision-metrics-grid">
                        <MetricMini label="Due Today" value={revisionQueue.length} />
                        <MetricMini label="Readiness Hint" value={bootstrap.readiness?.band || 'Building'} />
                        <MetricMini label="Completed" value={revisionQueue.filter((item) => item.status === 'mastered').length} />
                        <MetricMini label="Queue Time" value={hasRevisionQuestions ? `${Math.max(5, revisionQueue.length * 4)} min` : '0 min'} />
                    </div>
                </SectionCard>

                <div className="revision-category-grid">
                    {revisionCategories.map(([label, key]) => (
                        <div key={key} className="student-card student-card--compact">
                            <p className="student-card__label">{label}</p>
                            <p className="student-card__metric">{revisionQueue.filter((item) => item.source === key || item.status === key).length}</p>
                        </div>
                    ))}
                </div>

                <SectionCard title="Smart Revision Queue" icon={History}>
                    {hasRevisionQuestions ? (
                        <div className="space-y-3">
                            {revisionQueue.map((item) => (
                                <div key={item.id} className="student-soft-card">
                                    <div className="flex items-center justify-between gap-3">
                                        <div className="min-w-0">
                                            <p className="student-soft-card__title">{item.subject} • {item.topic}</p>
                                            <p className="student-soft-card__meta">{labelize(item.source)} • {item.estimated_time}</p>
                                        </div>
                                        <span className="student-badge revision-queue-badge">{item.due_at || 'Ready'}</span>
                                    </div>
                                </div>
                            ))}
                        </div>
                    ) : (
                        <div className="student-empty-state">
                            <History className="student-empty-state__icon" />
                            <p className="student-empty-state__title">No revision questions due.</p>
                            <p className="student-empty-state__text">Complete practice or mock tests and your revision queue will appear here.</p>
                        </div>
                    )}
                </SectionCard>
            </div>
        </div>
    );
}

export default RevisionPage;
