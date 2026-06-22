<section x-show="selectedType === 'result'" x-cloak class="jobs-create-card jobs-create-section">
    @include('jobs.admin.updates.partials.section-heading', [
        'iconName' => 'trophy',
        'title' => '4. Result Details',
        'help' => 'Only result-specific fields appear here.',
    ])
    <div class="jobs-create-formgrid-3">
        <div class="jobs-create-field"><label class="jobs-create-label">Exam Name <span class="jobs-create-required">*</span></label><input type="text" name="result_exam_name" class="jobs-create-input" value="{{ old('result_exam_name', data_get($fieldDefaults, 'result_exam_name')) }}"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Result Title <span class="jobs-create-required">*</span></label><input type="text" name="result_title" class="jobs-create-input" value="{{ old('result_title', data_get($fieldDefaults, 'result_title')) }}"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Result Date <span class="jobs-create-required">*</span></label><input type="date" name="result_date" class="jobs-create-input" value="{{ old('result_date', data_get($fieldDefaults, 'result_date')) }}"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Result Status</label><select name="result_status" class="jobs-create-select">@foreach ($formOptions['resultStatuses'] as $resultStatus)<option value="{{ $resultStatus }}" @selected(old('result_status', data_get($fieldDefaults, 'result_status')) === $resultStatus)>{{ $resultStatus }}</option>@endforeach</select></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Result Type</label><select name="result_type" class="jobs-create-select">@foreach ($formOptions['resultTypes'] as $resultType)<option value="{{ $resultType }}" @selected(old('result_type', data_get($fieldDefaults, 'result_type')) === $resultType)>{{ $resultType }}</option>@endforeach</select></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Qualified Candidates Count</label><input type="text" name="qualified_candidates_count" class="jobs-create-input" value="{{ old('qualified_candidates_count', data_get($fieldDefaults, 'qualified_candidates_count')) }}"></div>
    </div>
    <div class="jobs-create-formgrid-2" style="margin-top:14px;">
        <div class="jobs-create-field"><label class="jobs-create-label">Result URL <span class="jobs-create-required">*</span></label><input type="url" name="result_url" class="jobs-create-input" value="{{ old('result_url', data_get($fieldDefaults, 'result_url')) }}" placeholder="https://"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Scorecard URL</label><input type="url" name="scorecard_url" class="jobs-create-input" value="{{ old('scorecard_url', data_get($fieldDefaults, 'scorecard_url')) }}" placeholder="https://"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Cut-off URL</label><input type="url" name="cutoff_url" class="jobs-create-input" value="{{ old('cutoff_url', data_get($fieldDefaults, 'cutoff_url')) }}" placeholder="https://"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Merit List URL</label><input type="url" name="merit_list_url" class="jobs-create-input" value="{{ old('merit_list_url', data_get($fieldDefaults, 'merit_list_url')) }}" placeholder="https://"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Roll Number Search URL</label><input type="url" name="roll_number_search_url" class="jobs-create-input" value="{{ old('roll_number_search_url') }}" placeholder="https://"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Next Stage Date</label><input type="date" name="result_next_stage_date" class="jobs-create-input" value="{{ old('result_next_stage_date', data_get($fieldDefaults, 'result_next_stage_date')) }}"></div>
    </div>
    <div class="jobs-create-formgrid-2" style="margin-top:14px;">
        <div class="jobs-create-field"><label class="jobs-create-label">Result Summary</label><textarea name="result_summary" class="jobs-create-textarea">{{ old('result_summary') }}</textarea></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Instructions for Candidates</label><textarea name="result_instructions" class="jobs-create-textarea">{{ old('result_instructions', data_get($fieldDefaults, 'result_instructions')) }}</textarea></div>
    </div>
</section>
