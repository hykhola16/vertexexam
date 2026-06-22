<section x-show="selectedType === 'admit_card'" x-cloak class="jobs-create-card jobs-create-section">
    @include('jobs.admin.updates.partials.section-heading', [
        'iconName' => 'badge-id-card',
        'title' => '5. Admit Card Details',
        'help' => 'Release, exam schedule and download credentials for hall tickets.',
    ])
    <div class="jobs-create-formgrid-3">
        <div class="jobs-create-field"><label class="jobs-create-label">Exam Name <span class="jobs-create-required">*</span></label><input type="text" name="admit_exam_name" class="jobs-create-input" value="{{ old('admit_exam_name', data_get($fieldDefaults, 'admit_exam_name')) }}"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Admit Card Title <span class="jobs-create-required">*</span></label><input type="text" name="admit_title" class="jobs-create-input" value="{{ old('admit_title', data_get($fieldDefaults, 'admit_title')) }}"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Status</label><select name="admit_status" class="jobs-create-select">@foreach ($formOptions['admitStatuses'] as $admitStatus)<option value="{{ $admitStatus }}" @selected(old('admit_status', data_get($fieldDefaults, 'admit_status')) === $admitStatus)>{{ $admitStatus }}</option>@endforeach</select></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Release Date</label><input type="date" name="admit_release_date" class="jobs-create-input" value="{{ old('admit_release_date', data_get($fieldDefaults, 'admit_release_date')) }}"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Exam Date <span class="jobs-create-required">*</span></label><input type="date" name="admit_exam_date" class="jobs-create-input" value="{{ old('admit_exam_date', data_get($fieldDefaults, 'admit_exam_date')) }}"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Exam Start Time</label><input type="time" name="admit_exam_start_time" class="jobs-create-input" value="{{ old('admit_exam_start_time') }}"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Reporting Time</label><input type="time" name="admit_reporting_time" class="jobs-create-input" value="{{ old('admit_reporting_time', data_get($fieldDefaults, 'admit_reporting_time')) }}"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Gate Closing Time</label><input type="time" name="admit_gate_closing_time" class="jobs-create-input" value="{{ old('admit_gate_closing_time', data_get($fieldDefaults, 'admit_gate_closing_time')) }}"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Exam Duration</label><input type="text" name="admit_exam_duration" class="jobs-create-input" value="{{ old('admit_exam_duration', data_get($fieldDefaults, 'admit_exam_duration')) }}" placeholder="2 hours"></div>
    </div>
    <div class="jobs-create-formgrid-2" style="margin-top:14px;">
        <div class="jobs-create-field"><label class="jobs-create-label">Exam City Link</label><input type="url" name="admit_exam_city_link" class="jobs-create-input" value="{{ old('admit_exam_city_link', data_get($fieldDefaults, 'admit_exam_city_link')) }}" placeholder="https://"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Admit Card Download URL <span class="jobs-create-required">*</span></label><input type="url" name="admit_download_url" class="jobs-create-input" value="{{ old('admit_download_url', data_get($fieldDefaults, 'admit_download_url')) }}" placeholder="https://"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Login Requirements</label><input type="text" name="admit_login_requirements" class="jobs-create-input" value="{{ old('admit_login_requirements', data_get($fieldDefaults, 'admit_login_requirements')) }}" placeholder="Registration no + DOB"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Helpline Details</label><input type="text" name="admit_helpline_details" class="jobs-create-input" value="{{ old('admit_helpline_details', data_get($fieldDefaults, 'admit_helpline_details')) }}"></div>
    </div>
    <div class="jobs-create-formgrid-2" style="margin-top:14px;">
        <div class="jobs-create-field"><label class="jobs-create-label">Required Documents at Centre</label><textarea name="admit_required_documents" class="jobs-create-textarea">{{ old('admit_required_documents', data_get($fieldDefaults, 'admit_required_documents')) }}</textarea></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Prohibited Items / Exam Day Instructions</label><textarea name="admit_exam_day_instructions" class="jobs-create-textarea">{{ old('admit_exam_day_instructions', data_get($fieldDefaults, 'admit_exam_day_instructions')) }}</textarea></div>
    </div>
</section>
