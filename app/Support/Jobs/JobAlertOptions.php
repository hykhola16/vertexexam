<?php

namespace App\Support\Jobs;

class JobAlertOptions
{
    public const CHANNEL_WEB_PUSH = 'web_push';
    public const CHANNEL_MOBILE_PUSH = 'mobile_push';
    public const CHANNEL_BOTH = 'both';

    public const PROVIDER_WEB_PUSH = 'web_push';
    public const PROVIDER_ONESIGNAL = 'onesignal';

    public const PLATFORM_WEB = 'web';
    public const PLATFORM_ANDROID = 'android';
    public const PLATFORM_IOS = 'ios';

    public const PERMISSION_DEFAULT = 'default';
    public const PERMISSION_GRANTED = 'granted';
    public const PERMISSION_DENIED = 'denied';
    public const PERMISSION_REVOKED = 'revoked';
    public const PERMISSION_UNSUPPORTED = 'unsupported';

    public const PREFERENCE_ALL_JOBS = 'all_jobs';
    public const PREFERENCE_RECRUITMENT = 'recruitment';
    public const PREFERENCE_EXAM = 'exam';
    public const PREFERENCE_ORGANIZATION = 'organization';
    public const PREFERENCE_DEPARTMENT = 'department';
    public const PREFERENCE_STATE = 'state';
    public const PREFERENCE_DISTRICT = 'district';
    public const PREFERENCE_CATEGORY = 'category';
    public const PREFERENCE_EVENT_TYPE = 'event_type';

    public const EVENT_JOB_VACANCY = 'job_vacancy';
    public const EVENT_APPLICATION_UPDATE = 'application_update';
    public const EVENT_APPLICATION_EXTENDED = 'application_extended';
    public const EVENT_CORRECTION_WINDOW = 'correction_window';
    public const EVENT_EXAM_DATE = 'exam_date';
    public const EVENT_EXAM_CITY = 'exam_city';
    public const EVENT_ADMIT_CARD = 'admit_card';
    public const EVENT_ANSWER_KEY = 'answer_key';
    public const EVENT_REVISED_ANSWER_KEY = 'revised_answer_key';
    public const EVENT_FINAL_ANSWER_KEY = 'final_answer_key';
    public const EVENT_RESULT = 'result';
    public const EVENT_SCORECARD = 'scorecard';
    public const EVENT_CUTOFF = 'cutoff';
    public const EVENT_MERIT_LIST = 'merit_list';
    public const EVENT_FINAL_SELECTION = 'final_selection';
    public const EVENT_CANCELLED = 'cancelled';

    public const ACTION_PUBLISHED = 'published';
    public const ACTION_UPDATED = 'updated';
    public const ACTION_REVISED = 'revised';
    public const ACTION_CANCELLED = 'cancelled';
    public const ACTION_EXTENDED = 'extended';

    public const AUDIENCE_ALL_SUBSCRIBERS = 'all_subscribers';
    public const AUDIENCE_RECRUITMENT_FOLLOWERS = 'recruitment_followers';
    public const AUDIENCE_EXAM_FOLLOWERS = 'exam_followers';
    public const AUDIENCE_ORGANIZATION_FOLLOWERS = 'organization_followers';
    public const AUDIENCE_DEPARTMENT_FOLLOWERS = 'department_followers';
    public const AUDIENCE_STATE_FOLLOWERS = 'state_followers';
    public const AUDIENCE_CATEGORY_FOLLOWERS = 'category_followers';
    public const AUDIENCE_CUSTOM_COMBINATION = 'custom_combination';

    public const CAMPAIGN_DRAFT = 'draft';
    public const CAMPAIGN_SCHEDULED = 'scheduled';
    public const CAMPAIGN_QUEUED = 'queued';
    public const CAMPAIGN_PROCESSING = 'processing';
    public const CAMPAIGN_COMPLETED = 'completed';
    public const CAMPAIGN_PARTIALLY_FAILED = 'partially_failed';
    public const CAMPAIGN_FAILED = 'failed';
    public const CAMPAIGN_CANCELLED = 'cancelled';

    public const DELIVERY_PENDING = 'pending';
    public const DELIVERY_QUEUED = 'queued';
    public const DELIVERY_SENDING = 'sending';
    public const DELIVERY_SENT = 'sent';
    public const DELIVERY_DELIVERED = 'delivered';
    public const DELIVERY_FAILED = 'failed';
    public const DELIVERY_SKIPPED = 'skipped';
    public const DELIVERY_INVALID_SUBSCRIPTION = 'invalid_subscription';
    public const DELIVERY_EXPIRED_TOKEN = 'expired_token';
    public const DELIVERY_UNSUBSCRIBED = 'unsubscribed';

    public static function channels(): array
    {
        return [
            self::CHANNEL_WEB_PUSH,
            self::CHANNEL_MOBILE_PUSH,
        ];
    }

    public static function campaignChannels(): array
    {
        return [
            self::CHANNEL_WEB_PUSH,
            self::CHANNEL_MOBILE_PUSH,
            self::CHANNEL_BOTH,
        ];
    }

    public static function providers(): array
    {
        return [
            self::PROVIDER_WEB_PUSH,
            self::PROVIDER_ONESIGNAL,
        ];
    }

    public static function platforms(): array
    {
        return [
            self::PLATFORM_WEB,
            self::PLATFORM_ANDROID,
            self::PLATFORM_IOS,
        ];
    }

    public static function permissionStatuses(): array
    {
        return [
            self::PERMISSION_DEFAULT,
            self::PERMISSION_GRANTED,
            self::PERMISSION_DENIED,
            self::PERMISSION_REVOKED,
            self::PERMISSION_UNSUPPORTED,
        ];
    }

    public static function preferenceTypes(): array
    {
        return [
            self::PREFERENCE_ALL_JOBS,
            self::PREFERENCE_RECRUITMENT,
            self::PREFERENCE_EXAM,
            self::PREFERENCE_ORGANIZATION,
            self::PREFERENCE_DEPARTMENT,
            self::PREFERENCE_STATE,
            self::PREFERENCE_DISTRICT,
            self::PREFERENCE_CATEGORY,
            self::PREFERENCE_EVENT_TYPE,
        ];
    }

    public static function eventTypes(): array
    {
        return [
            self::EVENT_JOB_VACANCY,
            self::EVENT_APPLICATION_UPDATE,
            self::EVENT_APPLICATION_EXTENDED,
            self::EVENT_CORRECTION_WINDOW,
            self::EVENT_EXAM_DATE,
            self::EVENT_EXAM_CITY,
            self::EVENT_ADMIT_CARD,
            self::EVENT_ANSWER_KEY,
            self::EVENT_REVISED_ANSWER_KEY,
            self::EVENT_FINAL_ANSWER_KEY,
            self::EVENT_RESULT,
            self::EVENT_SCORECARD,
            self::EVENT_CUTOFF,
            self::EVENT_MERIT_LIST,
            self::EVENT_FINAL_SELECTION,
            self::EVENT_CANCELLED,
        ];
    }

    public static function eventTypeLabels(): array
    {
        return [
            self::EVENT_JOB_VACANCY => 'New Vacancy',
            self::EVENT_APPLICATION_UPDATE => 'Application Update',
            self::EVENT_APPLICATION_EXTENDED => 'Application Extended',
            self::EVENT_CORRECTION_WINDOW => 'Correction Window',
            self::EVENT_EXAM_DATE => 'Exam Date',
            self::EVENT_EXAM_CITY => 'Exam City',
            self::EVENT_ADMIT_CARD => 'Admit Card',
            self::EVENT_ANSWER_KEY => 'Answer Key',
            self::EVENT_REVISED_ANSWER_KEY => 'Revised Answer Key',
            self::EVENT_FINAL_ANSWER_KEY => 'Final Answer Key',
            self::EVENT_RESULT => 'Result',
            self::EVENT_SCORECARD => 'Scorecard',
            self::EVENT_CUTOFF => 'Cut-off',
            self::EVENT_MERIT_LIST => 'Merit List',
            self::EVENT_FINAL_SELECTION => 'Final Selection',
            self::EVENT_CANCELLED => 'Cancelled',
        ];
    }

    public static function eventActions(): array
    {
        return [
            self::ACTION_PUBLISHED,
            self::ACTION_UPDATED,
            self::ACTION_REVISED,
            self::ACTION_CANCELLED,
            self::ACTION_EXTENDED,
        ];
    }

    public static function audienceTypes(): array
    {
        return [
            self::AUDIENCE_ALL_SUBSCRIBERS,
            self::AUDIENCE_RECRUITMENT_FOLLOWERS,
            self::AUDIENCE_EXAM_FOLLOWERS,
            self::AUDIENCE_ORGANIZATION_FOLLOWERS,
            self::AUDIENCE_DEPARTMENT_FOLLOWERS,
            self::AUDIENCE_STATE_FOLLOWERS,
            self::AUDIENCE_CATEGORY_FOLLOWERS,
            self::AUDIENCE_CUSTOM_COMBINATION,
        ];
    }

    public static function campaignStatuses(): array
    {
        return [
            self::CAMPAIGN_DRAFT,
            self::CAMPAIGN_SCHEDULED,
            self::CAMPAIGN_QUEUED,
            self::CAMPAIGN_PROCESSING,
            self::CAMPAIGN_COMPLETED,
            self::CAMPAIGN_PARTIALLY_FAILED,
            self::CAMPAIGN_FAILED,
            self::CAMPAIGN_CANCELLED,
        ];
    }

    public static function deliveryStatuses(): array
    {
        return [
            self::DELIVERY_PENDING,
            self::DELIVERY_QUEUED,
            self::DELIVERY_SENDING,
            self::DELIVERY_SENT,
            self::DELIVERY_DELIVERED,
            self::DELIVERY_FAILED,
            self::DELIVERY_SKIPPED,
            self::DELIVERY_INVALID_SUBSCRIPTION,
            self::DELIVERY_EXPIRED_TOKEN,
            self::DELIVERY_UNSUBSCRIBED,
        ];
    }
}
