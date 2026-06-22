<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreAnswerKeyItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    public function rules(): array
    {
        return [
            'exam_date' => ['nullable', 'date'],
            'shift_name' => ['nullable', 'string', 'max:120'],
            'session_label' => ['nullable', 'string', 'max:120'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'paper_name' => ['nullable', 'string', 'max:180'],
            'subject_name' => ['nullable', 'string', 'max:180'],
            'post_name' => ['nullable', 'string', 'max:180'],
            'set_series' => ['nullable', 'string', 'max:120'],
            'language' => ['nullable', 'string', 'max:80'],
            'answer_key_url' => ['nullable', 'url'],
            'response_sheet_url' => ['nullable', 'url'],
            'question_paper_url' => ['nullable', 'url'],
            'objection_url' => ['nullable', 'url'],
            'pdf_path' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            'is_published' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
