<?php

namespace App\Http\Requests\Admin;

use App\Support\Jobs\RecruitmentLifecycleOptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PublishLifecycleRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    public function rules(): array
    {
        return [
            'publish_status' => ['required', Rule::in(RecruitmentLifecycleOptions::PUBLISH_STATUSES)],
            'published_at' => ['nullable', 'date'],
            'verification_status' => ['nullable', Rule::in(RecruitmentLifecycleOptions::VERIFICATION_STATUSES)],
        ];
    }
}
