<?php

namespace App\Http\Requests\Jobs;

use Illuminate\Foundation\Http\FormRequest;

class PauseJobNotificationsRequest extends FormRequest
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
        ];
    }
}
