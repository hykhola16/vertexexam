<?php

namespace App\Http\Requests\Admin;

use App\Support\Jobs\RecruitmentLifecycleOptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAnswerKeyReleaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    public function rules(): array
    {
        return [
            'release_type' => ['required', Rule::in(RecruitmentLifecycleOptions::ANSWER_KEY_RELEASE_TYPES)],
            'release_title' => ['required', 'string', 'max:220'],
            'release_date' => ['nullable', 'date'],
            'official_notice_url' => ['nullable', 'url'],
            'general_answer_key_url' => ['nullable', 'url'],
            'response_sheet_url' => ['nullable', 'url'],
            'objection_allowed' => ['nullable', 'boolean'],
            'objection_start_at' => ['nullable', 'date'],
            'objection_end_at' => ['nullable', 'date', 'after_or_equal:objection_start_at'],
            'objection_fee' => ['nullable', 'string', 'max:120'],
            'general_objection_url' => ['nullable', 'url'],
            'instructions' => ['nullable', 'string'],
            'verification_status' => ['required', Rule::in(RecruitmentLifecycleOptions::VERIFICATION_STATUSES)],
            'publish_status' => ['required', Rule::in(RecruitmentLifecycleOptions::PUBLISH_STATUSES)],
            'is_public' => ['nullable', 'boolean'],
            'published_at' => ['nullable', 'date'],
            'sort_order' => ['nullable', 'integer', 'min:1'],
            'items' => ['nullable', 'array'],
            'items.*.exam_date' => ['nullable', 'date'],
            'items.*.shift_name' => ['nullable', 'string', 'max:120'],
            'items.*.session_label' => ['nullable', 'string', 'max:120'],
            'items.*.start_time' => ['nullable', 'date_format:H:i'],
            'items.*.end_time' => ['nullable', 'date_format:H:i'],
            'items.*.paper_name' => ['nullable', 'string', 'max:180'],
            'items.*.subject_name' => ['nullable', 'string', 'max:180'],
            'items.*.post_name' => ['nullable', 'string', 'max:180'],
            'items.*.set_series' => ['nullable', 'string', 'max:120'],
            'items.*.language' => ['nullable', 'string', 'max:80'],
            'items.*.answer_key_url' => ['nullable', 'url'],
            'items.*.response_sheet_url' => ['nullable', 'url'],
            'items.*.question_paper_url' => ['nullable', 'url'],
            'items.*.objection_url' => ['nullable', 'url'],
            'items.*.pdf_path' => ['nullable', 'string', 'max:255'],
            'items.*.notes' => ['nullable', 'string'],
            'items.*.is_published' => ['nullable', 'boolean'],
            'items.*.sort_order' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
