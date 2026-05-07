<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
            ],
            'phone' => ['required', 'string', 'max:25'],
            'state' => ['nullable', 'string', 'max:120'],
            'district' => ['nullable', 'string', 'max:120'],
            'selected_exam_id' => ['nullable', 'exists:taxonomy_exams,id'],
            'preferred_language' => ['nullable', 'string', 'max:30'],
            'target_exam_date' => ['nullable', 'date'],
            'avatar' => ['nullable', 'file', 'max:12288'],
        ];
    }
}
