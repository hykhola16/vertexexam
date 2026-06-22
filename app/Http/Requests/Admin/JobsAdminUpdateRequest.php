<?php

namespace App\Http\Requests\Admin;

use App\Models\JobRecruitment;
use App\Support\Jobs\RecruitmentLifecycleOptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class JobsAdminUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    public function rules(): array
    {
        $intent = (string) $this->input('intent', 'draft');
        $isPublish = $intent === 'publish';
        $type = (string) $this->input('update_type');
        $recruitment = $this->route('recruitment');
        $recruitmentId = $recruitment instanceof JobRecruitment
            ? $recruitment->id
            : ($this->integer('recruitment_id') > 0 ? $this->integer('recruitment_id') : null);

        $common = [
            'intent' => ['required', Rule::in(['draft', 'publish'])],
            'workflow_mode' => ['required', Rule::in(RecruitmentLifecycleOptions::WORKFLOW_MODES)],
            'recruitment_id' => ['required_if:workflow_mode,existing_lifecycle', 'nullable', 'integer', 'exists:job_recruitments,id'],
            'update_type' => ['required', Rule::in(RecruitmentLifecycleOptions::UPDATE_TYPES)],
            'title' => [$isPublish ? 'required' : 'nullable', 'string', 'max:160'],
            'slug' => [
                $isPublish ? 'required' : 'nullable',
                'string',
                'max:180',
                Rule::unique('job_recruitments', 'slug')->ignore($recruitmentId),
            ],
            'organization' => ['nullable', 'string', 'max:160'],
            'organization_create_name' => ['nullable', 'string', 'max:180'],
            'organization_create_scope_type' => ['nullable', Rule::in(['central', 'state'])],
            'organization_create_state_name' => ['nullable', 'string', 'max:120'],
            'department' => ['nullable', 'string', 'max:160'],
            'department_create_name' => ['nullable', 'string', 'max:180'],
            'department_create_scope_type' => ['nullable', Rule::in(['central', 'state'])],
            'department_create_state_name' => ['nullable', 'string', 'max:120'],
            'short_description' => [$isPublish ? 'required' : 'nullable', 'string', 'max:320'],
            'full_content' => [$isPublish ? 'required' : 'nullable', 'string'],
            'status' => ['required', Rule::in(RecruitmentLifecycleOptions::PUBLISH_STATUSES)],
            'verification_status' => ['nullable', Rule::in(RecruitmentLifecycleOptions::VERIFICATION_STATUSES)],
            'official_source_checked' => ['nullable', 'boolean'],
            'official_source_url' => ['nullable', 'url'],
            'featured_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'og_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'important_links' => ['nullable', 'array'],
            'important_links.*.url' => ['nullable', 'url'],
            'related_update_ids' => ['nullable', 'array'],
            'related_update_ids.*' => ['integer', 'exists:job_recruitments,id'],
            'publish_date' => ['nullable', 'date'],
            'publish_time' => ['nullable', 'date_format:H:i'],
            'archive_date' => ['nullable', 'date'],
        ];

        if ($isPublish) {
            $common['verification_last_verified_date'] = ['required_if:verification_status,Verified', 'nullable', 'date'];
            $common['verified_by'] = ['required_if:verification_status,Verified', 'nullable', 'string', 'max:120'];
            $common['official_source_url'][] = 'required_if:verification_status,Verified';
        } else {
            $common['title'][0] = 'required';
        }

        return array_merge($common, match ($type) {
            'job_vacancy' => $this->jobVacancyRules($isPublish),
            'result' => $this->resultRules($isPublish),
            'admit_card' => $this->admitCardRules($isPublish),
            'answer_key' => $this->answerKeyRules($isPublish),
            default => $this->genericLifecycleRules($isPublish),
        });
    }

    public function messages(): array
    {
        return [
            'official_source_url.required_if' => 'Official source URL is required before a verified or published update can be submitted.',
            'verification_last_verified_date.required_if' => 'Last verified date is required when verification status is Verified.',
            'verified_by.required_if' => 'Verified by is required when verification status is Verified.',
            'recruitment_id.required_if' => 'Please select an existing recruitment before adding a new lifecycle update.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->route('recruitment') instanceof JobRecruitment && ! $this->filled('recruitment_id')) {
            $this->merge(['recruitment_id' => $this->route('recruitment')->id]);
        }
    }

    private function jobVacancyRules(bool $isPublish): array
    {
        return [
            'total_vacancies' => [$isPublish ? 'required_without_all:distribution_state,distribution_district,distribution_department,distribution_post,distribution_category,distribution_gender,distribution_zone' : 'nullable', 'string', 'max:50'],
            'qualification' => [$isPublish ? 'required' : 'nullable', 'string', 'max:255'],
            'application_last_date' => [$isPublish ? 'required_without:application_last_date_status' : 'nullable', 'date'],
            'application_last_date_status' => ['nullable', 'string', 'max:50'],
            'selection_stages' => ['nullable', 'array'],
            'fee_rules' => ['nullable', 'array'],
        ];
    }

    private function resultRules(bool $isPublish): array
    {
        return [
            'result_exam_name' => [$isPublish ? 'required' : 'nullable', 'string', 'max:160'],
            'result_title' => [$isPublish ? 'required' : 'nullable', 'string', 'max:180'],
            'result_date' => [$isPublish ? 'required' : 'nullable', 'date'],
            'result_url' => [$isPublish ? 'required' : 'nullable', 'url'],
        ];
    }

    private function admitCardRules(bool $isPublish): array
    {
        return [
            'admit_exam_name' => [$isPublish ? 'required' : 'nullable', 'string', 'max:160'],
            'admit_title' => [$isPublish ? 'required' : 'nullable', 'string', 'max:180'],
            'admit_exam_date' => [$isPublish ? 'required' : 'nullable', 'date'],
            'admit_download_url' => [$isPublish ? 'required' : 'nullable', 'url'],
        ];
    }

    private function answerKeyRules(bool $isPublish): array
    {
        return [
            'answer_exam_name' => [$isPublish ? 'required' : 'nullable', 'string', 'max:160'],
            'answer_title' => [$isPublish ? 'required' : 'nullable', 'string', 'max:180'],
            'answer_release_date' => [$isPublish ? 'required' : 'nullable', 'date'],
            'answer_key_url' => [$isPublish ? 'required' : 'nullable', 'url'],
        ];
    }

    private function genericLifecycleRules(bool $isPublish): array
    {
        return [
            'official_source_url' => [$isPublish ? 'required' : 'nullable', 'url'],
        ];
    }
}
