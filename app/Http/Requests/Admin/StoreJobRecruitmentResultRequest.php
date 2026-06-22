<?php

namespace App\Http\Requests\Admin;

use App\Support\Jobs\RecruitmentLifecycleOptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreJobRecruitmentResultRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    public function rules(): array
    {
        return [
            'result_type' => ['required', Rule::in(RecruitmentLifecycleOptions::RESULT_TYPES)],
            'title' => ['required', 'string', 'max:220'],
            'stage_name' => ['nullable', 'string', 'max:180'],
            'release_date' => ['nullable', 'date'],
            'result_url' => ['nullable', 'url'],
            'scorecard_url' => ['nullable', 'url'],
            'cutoff_url' => ['nullable', 'url'],
            'merit_list_url' => ['nullable', 'url'],
            'waiting_list_url' => ['nullable', 'url'],
            'qualified_candidates_count' => ['nullable', 'string', 'max:60'],
            'next_stage' => ['nullable', 'string', 'max:180'],
            'next_stage_date' => ['nullable', 'date'],
            'instructions' => ['nullable', 'string'],
            'official_source_url' => ['nullable', 'url'],
            'verification_status' => ['required', Rule::in(RecruitmentLifecycleOptions::VERIFICATION_STATUSES)],
            'publish_status' => ['required', Rule::in(RecruitmentLifecycleOptions::PUBLISH_STATUSES)],
            'is_public' => ['nullable', 'boolean'],
            'published_at' => ['nullable', 'date'],
            'sort_order' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
