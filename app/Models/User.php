<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'phone_country_code',
        'state',
        'district',
        'avatar_url',
        'role',
        'is_super_admin',
        'status',
        'selected_exam_id',
        'preferred_language',
        'target_exam_date',
        'plan_type',
        'trial_started_at',
        'trial_ends_at',
        'premium_ends_at',
        'referral_code',
        'referred_by_code',
        'last_seen_at',
        'onboarding_completed_at',
        'community_terms_version',
        'community_terms_accepted_at',
        'vini_credits',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'student_active_login_uuid',
        'student_active_login_platform',
        'student_active_login_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'target_exam_date' => 'date',
            'is_super_admin' => 'boolean',
            'trial_started_at' => 'datetime',
            'trial_ends_at' => 'datetime',
            'premium_ends_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'onboarding_completed_at' => 'datetime',
            'community_terms_accepted_at' => 'datetime',
            'student_active_login_at' => 'datetime',
            'vini_credits' => 'integer',
            'password' => 'hashed',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(TaxonomyExam::class, 'selected_exam_id');
    }

    public function practiceSessions(): HasMany
    {
        return $this->hasMany(PracticeSession::class);
    }

    public function taxonomyPracticeSessions(): HasMany
    {
        return $this->hasMany(TaxonomyPracticeSession::class);
    }

    public function mockAttempts(): HasMany
    {
        return $this->hasMany(MockAttempt::class);
    }

    public function taxonomyMockAttempts(): HasMany
    {
        return $this->hasMany(TaxonomyMockAttempt::class);
    }

    public function revisionItems(): HasMany
    {
        return $this->hasMany(RevisionItem::class);
    }

    public function taxonomyRevisionItems(): HasMany
    {
        return $this->hasMany(TaxonomyRevisionItem::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function paymentOrders(): HasMany
    {
        return $this->hasMany(PaymentOrder::class);
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(Referral::class, 'referrer_id');
    }

    public function walletTransactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }

    public function aiCoinBalance(): HasOne
    {
        return $this->hasOne(AiCoinBalance::class);
    }

    public function moderationProfile(): HasOne
    {
        return $this->hasOne(UserModerationProfile::class);
    }

    public function paymentTransactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    public function viniLogs(): HasMany
    {
        return $this->hasMany(ViniLog::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(UserActivityLog::class);
    }

    public function adminStudentActionLogs(): HasMany
    {
        return $this->hasMany(AdminStudentActionLog::class, 'student_id');
    }

    public function adminStudentNotes(): HasMany
    {
        return $this->hasMany(AdminStudentNote::class, 'student_id');
    }

    public function adminImpersonationLogs(): HasMany
    {
        return $this->hasMany(AdminImpersonationLog::class, 'student_id');
    }

    public function purchaseTransactions(): HasMany
    {
        return $this->hasMany(PurchaseTransaction::class);
    }

    public function aiCoinTransactions(): HasMany
    {
        return $this->hasMany(AiCoinTransaction::class);
    }

    public function upgradeLoginTokens(): HasMany
    {
        return $this->hasMany(UpgradeLoginToken::class);
    }

    public function notificationsFeed(): HasMany
    {
        return $this->hasMany(AppNotification::class);
    }

    public function jobNotificationEvents(): HasMany
    {
        return $this->hasMany(JobNotificationEvent::class, 'created_by');
    }

    public function jobNotificationCampaignsCreated(): HasMany
    {
        return $this->hasMany(JobNotificationCampaign::class, 'created_by');
    }

    public function jobNotificationCampaignsApproved(): HasMany
    {
        return $this->hasMany(JobNotificationCampaign::class, 'approved_by');
    }

    public function mobileAppErrorReports(): HasMany
    {
        return $this->hasMany(MobileAppErrorReport::class);
    }

    public function accountDeletionRequests(): HasMany
    {
        return $this->hasMany(AccountDeletionRequest::class);
    }

    public function profileUpdateVerifications(): HasMany
    {
        return $this->hasMany(ProfileUpdateVerification::class);
    }

    public function doubts(): HasMany
    {
        return $this->hasMany(Doubt::class);
    }

    public function doubtReplies(): HasMany
    {
        return $this->hasMany(DoubtReply::class);
    }

    public function communityUpvotes(): HasMany
    {
        return $this->hasMany(CommunityUpvote::class);
    }

    public function readinessSnapshots(): HasMany
    {
        return $this->hasMany(ReadinessSnapshot::class);
    }

    public function studentDashboardSnapshots(): HasMany
    {
        return $this->hasMany(StudentDashboardSnapshot::class);
    }

    public function recommendationSnapshots(): HasMany
    {
        return $this->hasMany(RecommendationSnapshot::class);
    }

    public function topicPerformances(): HasMany
    {
        return $this->hasMany(TopicPerformance::class);
    }

    public function topicGlobalWeaknesses(): HasMany
    {
        return $this->hasMany(UserTopicGlobalWeakness::class);
    }

    public function taxonomyCategoryGlobalWeaknesses(): HasMany
    {
        return $this->hasMany(TaxonomyUserCategoryGlobalWeakness::class);
    }

    public function taxonomyMasterTopicWeaknesses(): HasMany
    {
        return $this->hasMany(TaxonomyUserMasterTopicWeakness::class);
    }

    public function taxonomyCategoryProgresses(): HasMany
    {
        return $this->hasMany(TaxonomyUserCategoryProgress::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isSuperAdmin(): bool
    {
        return $this->isAdmin() && (bool) $this->is_super_admin;
    }
}
