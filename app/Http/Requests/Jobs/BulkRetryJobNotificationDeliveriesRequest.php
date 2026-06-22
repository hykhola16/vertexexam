<?php

namespace App\Http\Requests\Jobs;

use Illuminate\Foundation\Http\FormRequest;

class BulkRetryJobNotificationDeliveriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    public function rules(): array
    {
        return [
            'chunk' => ['nullable', 'integer', 'min:1', 'max:500'],
        ];
    }
}
