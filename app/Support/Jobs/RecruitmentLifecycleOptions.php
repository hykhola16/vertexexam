<?php

namespace App\Support\Jobs;

class RecruitmentLifecycleOptions
{
    public const WORKFLOW_MODES = [
        'new_lifecycle',
        'existing_lifecycle',
        'historical_lifecycle',
    ];

    public const UPDATE_TYPES = [
        'job_vacancy',
        'application_update',
        'application_extended',
        'correction_window',
        'exam_date',
        'exam_city',
        'admit_card',
        'exam_completed',
        'answer_key',
        'revised_answer_key',
        'final_answer_key',
        'result',
        'scorecard',
        'cutoff',
        'merit_list',
        'waiting_list',
        'document_verification',
        'physical_test',
        'skill_test',
        'interview',
        'final_selection',
        'cancelled',
        'other',
    ];

    public const UPDATE_TYPE_LABELS = [
        'job_vacancy' => 'Job Vacancy',
        'application_update' => 'Application Update',
        'application_extended' => 'Application Extended',
        'correction_window' => 'Correction Window',
        'exam_date' => 'Exam Date',
        'exam_city' => 'Exam City',
        'admit_card' => 'Admit Card',
        'exam_completed' => 'Exam Completed',
        'answer_key' => 'Answer Key',
        'revised_answer_key' => 'Revised Answer Key',
        'final_answer_key' => 'Final Answer Key',
        'result' => 'Result',
        'scorecard' => 'Scorecard',
        'cutoff' => 'Cut-off',
        'merit_list' => 'Merit List',
        'waiting_list' => 'Waiting List',
        'document_verification' => 'Document Verification',
        'physical_test' => 'Physical Test',
        'skill_test' => 'Skill Test',
        'interview' => 'Interview',
        'final_selection' => 'Final Selection',
        'cancelled' => 'Cancelled',
        'other' => 'Other',
    ];

    public const VERIFICATION_STATUSES = [
        'Unverified',
        'Needs Review',
        'Verified',
        'Outdated',
    ];

    public const PUBLISH_STATUSES = [
        'Draft',
        'Scheduled',
        'Published',
        'Archived',
    ];

    public const DATE_EVENT_TYPES = [
        'Notification Date',
        'Application Start',
        'Application Last Date',
        'Fee Last Date',
        'Correction Start',
        'Correction End',
        'Exam City Date',
        'Admit Card Release',
        'Exam Date',
        'Answer Key Release',
        'Objection Start',
        'Objection End',
        'Final Answer Key',
        'Result Date',
        'Scorecard Date',
        'Cut-off Release',
        'Merit List',
        'Document Verification',
        'Physical Test',
        'Skill Test',
        'Interview',
        'Final Selection',
        'Other',
    ];

    public const DATE_STATUSES = [
        'tentative',
        'confirmed',
        'postponed',
        'cancelled',
        'to_be_announced',
    ];

    public const ANSWER_KEY_RELEASE_TYPES = [
        'Provisional',
        'Revised',
        'Final',
    ];

    public const RESULT_TYPES = [
        'Written Result',
        'Tier 1 Result',
        'Tier 2 Result',
        'Physical Test Result',
        'Skill Test Result',
        'Final Result',
        'Scorecard',
        'Cut-off',
        'Merit List',
        'Waiting List',
        'Revised Result',
        'Final Selection',
        'Other',
    ];

    public const LINK_TYPES = [
        'Official Notification',
        'Apply Online',
        'Official Website',
        'Detailed Advertisement',
        'Syllabus',
        'Previous Papers',
        'Correction Window',
        'Exam City',
        'Admit Card',
        'Answer Key',
        'Response Sheet',
        'Question Paper',
        'Objection',
        'Result',
        'Scorecard',
        'Cut-off',
        'Merit List',
        'Helpdesk',
        'Login',
        'Registration',
        'Other',
    ];

    public const DISTRIBUTION_TYPES = [
        'state',
        'district',
        'department',
        'post',
        'category',
        'gender',
        'zone',
    ];

    public static function workflowModeOptions(): array
    {
        return [
            ['value' => 'new_lifecycle', 'label' => 'New Recruitment Lifecycle', 'description' => 'Create parent recruitment and initial vacancy stage'],
            ['value' => 'existing_lifecycle', 'label' => 'Update Existing Recruitment', 'description' => 'Add admit card, answer key, result or another stage to an existing parent record'],
            ['value' => 'historical_lifecycle', 'label' => 'Historical Recruitment from Current Update', 'description' => 'Start from admit card, answer key, result or merit list when old vacancy data is partial'],
        ];
    }

    public static function updateTypeLabel(string $type): string
    {
        return self::UPDATE_TYPE_LABELS[$type] ?? ucwords(str_replace('_', ' ', $type));
    }

    public static function answerKeyDedupeKey(array $attributes): string
    {
        $parts = [
            self::normalizeKeyPart($attributes['exam_date'] ?? null),
            self::normalizeKeyPart($attributes['shift_name'] ?? ($attributes['shift'] ?? null)),
            self::normalizeKeyPart($attributes['paper_name'] ?? null),
            self::normalizeKeyPart($attributes['set_series'] ?? null),
            self::normalizeKeyPart($attributes['language'] ?? null),
        ];

        return hash('sha256', implode('|', $parts));
    }

    public static function normalizeKeyPart(mixed $value): string
    {
        $normalized = trim(mb_strtolower((string) ($value ?? ''), 'UTF-8'));

        return preg_replace('/\s+/u', ' ', $normalized) ?? '';
    }
}
