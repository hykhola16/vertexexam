<?php

namespace App\Http\Requests\Jobs;

use App\Support\Jobs\JobAlertOptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateJobNotificationPreferencesRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->route('publicId') && ! $this->filled('public_id')) {
            $this->merge([
                'public_id' => (string) $this->route('publicId'),
            ]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'public_id' => ['required', 'string', 'max:40'],
            'device_secret' => ['required', 'string', 'max:255'],
            'all_jobs' => ['nullable', 'boolean'],
            'recruitment_ids' => ['nullable', 'array'],
            'recruitment_ids.*' => ['integer', 'exists:job_recruitments,id'],
            'organizations' => ['nullable', 'array'],
            'organizations.*' => ['string', 'max:180'],
            'departments' => ['nullable', 'array'],
            'departments.*' => ['string', 'max:180'],
            'states' => ['nullable', 'array'],
            'states.*' => ['string', 'max:120'],
            'districts' => ['nullable', 'array'],
            'districts.*' => ['string', 'max:120'],
            'categories' => ['nullable', 'array'],
            'categories.*' => ['string', 'max:120'],
            'exams' => ['nullable', 'array'],
            'exams.*' => ['string', 'max:180'],
            'event_types' => ['nullable', 'array'],
            'event_types.*' => ['string', Rule::in(JobAlertOptions::eventTypes())],
        ];
    }
}
