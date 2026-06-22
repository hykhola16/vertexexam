<?php

namespace App\Http\Requests\Admin;

use App\Support\Jobs\RecruitmentLifecycleOptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAdmitCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:220'],
            'stage_name' => ['nullable', 'string', 'max:180'],
            'release_date' => ['nullable', 'date'],
            'exam_date' => ['nullable', 'date'],
            'shift_name' => ['nullable', 'string', 'max:120'],
            'reporting_time' => ['nullable', 'date_format:H:i'],
            'gate_closing_time' => ['nullable', 'date_format:H:i'],
            'exam_duration' => ['nullable', 'string', 'max:80'],
            'region' => ['nullable', 'string', 'max:120'],
            'state_name' => ['nullable', 'string', 'max:120'],
            'district_name' => ['nullable', 'string', 'max:120'],
            'admit_card_url' => ['nullable', 'url'],
            'exam_city_url' => ['nullable', 'url'],
            'login_requirements' => ['nullable', 'string', 'max:255'],
            'registration_number_required' => ['nullable', 'boolean'],
            'date_of_birth_required' => ['nullable', 'boolean'],
            'required_documents' => ['nullable', 'string'],
            'exam_day_instructions' => ['nullable', 'string'],
            'helpline_details' => ['nullable', 'string'],
            'official_source_url' => ['nullable', 'url'],
            'verification_status' => ['required', Rule::in(RecruitmentLifecycleOptions::VERIFICATION_STATUSES)],
            'publish_status' => ['required', Rule::in(RecruitmentLifecycleOptions::PUBLISH_STATUSES)],
            'is_public' => ['nullable', 'boolean'],
            'published_at' => ['nullable', 'date'],
            'sort_order' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
