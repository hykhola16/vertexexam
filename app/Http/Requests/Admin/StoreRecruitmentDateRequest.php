<?php

namespace App\Http\Requests\Admin;

use App\Support\Jobs\RecruitmentLifecycleOptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRecruitmentDateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    public function rules(): array
    {
        return [
            'event_type' => ['required', Rule::in(RecruitmentLifecycleOptions::DATE_EVENT_TYPES)],
            'custom_label' => ['nullable', 'string', 'max:160'],
            'start_at' => ['nullable', 'date'],
            'end_at' => ['nullable', 'date', 'after_or_equal:start_at'],
            'date_status' => ['required', Rule::in(RecruitmentLifecycleOptions::DATE_STATUSES)],
            'is_tentative' => ['nullable', 'boolean'],
            'is_public' => ['nullable', 'boolean'],
            'official_link' => ['nullable', 'url'],
            'notes' => ['nullable', 'string'],
            'sort_order' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
