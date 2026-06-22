<section x-show="selectedType === 'answer_key'" x-cloak class="jobs-create-card jobs-create-section">
    @include('jobs.admin.updates.partials.section-heading', [
        'iconName' => 'key-round',
        'title' => '6. Answer Key Details',
        'help' => 'Handle provisional/final answer keys and objection windows cleanly.',
    ])
    <div class="jobs-create-formgrid-3">
        <div class="jobs-create-field"><label class="jobs-create-label">Exam Name <span class="jobs-create-required">*</span></label><input type="text" name="answer_exam_name" class="jobs-create-input" value="{{ old('answer_exam_name', data_get($fieldDefaults, 'answer_exam_name')) }}"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Answer Key Title <span class="jobs-create-required">*</span></label><input type="text" name="answer_title" class="jobs-create-input" value="{{ old('answer_title', data_get($fieldDefaults, 'answer_title')) }}"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Answer Key Type</label><select name="answer_key_type" class="jobs-create-select">@foreach ($formOptions['answerKeyTypes'] as $answerKeyType)<option value="{{ $answerKeyType }}" @selected(old('answer_key_type', data_get($fieldDefaults, 'answer_key_type')) === $answerKeyType)>{{ $answerKeyType }}</option>@endforeach</select></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Release Date <span class="jobs-create-required">*</span></label><input type="date" name="answer_release_date" class="jobs-create-input" value="{{ old('answer_release_date', data_get($fieldDefaults, 'answer_release_date')) }}"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Answer Key URL <span class="jobs-create-required">*</span></label><input type="url" name="answer_key_url" class="jobs-create-input" value="{{ old('answer_key_url', data_get($fieldDefaults, 'answer_key_url')) }}" placeholder="https://"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Response Sheet URL</label><input type="url" name="response_sheet_url" class="jobs-create-input" value="{{ old('response_sheet_url', data_get($fieldDefaults, 'response_sheet_url')) }}" placeholder="https://"></div>
    </div>
    <div class="jobs-create-formgrid-4" style="margin-top:14px;">
        <div class="jobs-create-field"><label class="jobs-create-label">Objection Allowed</label><select name="objection_allowed" class="jobs-create-select"><option value="0" @selected(old('objection_allowed') == '0')>No</option><option value="1" @selected(old('objection_allowed', '1') == '1')>Yes</option></select></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Objection Start Date</label><input type="date" name="objection_start_date" class="jobs-create-input" value="{{ old('objection_start_date') }}"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Objection Last Date</label><input type="date" name="objection_last_date" class="jobs-create-input" value="{{ old('objection_last_date') }}"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Objection Fee</label><input type="text" name="objection_fee" class="jobs-create-input" value="{{ old('objection_fee') }}" placeholder="e.g. ₹100 per question"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Objection URL</label><input type="url" name="objection_url" class="jobs-create-input" value="{{ old('objection_url') }}" placeholder="https://"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Final Answer Key Date</label><input type="date" name="final_answer_key_date" class="jobs-create-input" value="{{ old('final_answer_key_date') }}"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Final Answer Key URL</label><input type="url" name="final_answer_key_url" class="jobs-create-input" value="{{ old('final_answer_key_url') }}" placeholder="https://"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Question Paper URL</label><input type="url" name="question_paper_url" class="jobs-create-input" value="{{ old('question_paper_url') }}" placeholder="https://"></div>
    </div>
    <div class="jobs-create-formgrid-2" style="margin-top:14px;">
        <div class="jobs-create-field"><label class="jobs-create-label">Version / Shift Details</label><textarea name="version_shift_details" class="jobs-create-textarea">{{ old('version_shift_details', data_get($fieldDefaults, 'version_shift_details')) }}</textarea></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Instructions</label><textarea name="answer_key_instructions" class="jobs-create-textarea">{{ old('answer_key_instructions', data_get($fieldDefaults, 'answer_key_instructions')) }}</textarea></div>
    </div>
</section>
