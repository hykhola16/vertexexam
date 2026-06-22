<?php

namespace App\Http\Requests\Admin;

use App\Support\Jobs\RecruitmentLifecycleOptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRecruitmentImportantLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:180'],
            'type' => ['required', Rule::in(RecruitmentLifecycleOptions::LINK_TYPES)],
            'url' => ['required', 'url'],
            'open_in_new_tab' => ['nullable', 'boolean'],
            'is_primary' => ['nullable', 'boolean'],
            'is_public' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
