<section class="jobs-create-card jobs-create-section">
    @include('jobs.admin.updates.partials.section-heading', [
        'iconName' => 'map-pin',
        'title' => '3. Location & Classification',
        'help' => 'Select location, scope and job classification details.',
    ])

    <div class="jobs-create-formgrid-4">
        <div class="jobs-create-field">
            <label class="jobs-create-label">Scope <span class="jobs-create-required">*</span></label>
            <select name="scope" class="jobs-create-select">
                @foreach ($formOptions['scopes'] as $scope)
                    <option value="{{ $scope }}" @selected(old('scope', data_get($fieldDefaults, 'scope', 'All India')) === $scope)>{{ $scope }}</option>
                @endforeach
            </select>
        </div>
        <div class="jobs-create-field">
            <label class="jobs-create-label">Country <span class="jobs-create-required">*</span></label>
            <select name="country" class="jobs-create-select">
                @foreach ($formOptions['countries'] as $country)
                    <option value="{{ $country }}" @selected(old('country', data_get($fieldDefaults, 'country', 'India')) === $country)>{{ $country }}</option>
                @endforeach
            </select>
        </div>
        <div class="jobs-create-field">
            <label class="jobs-create-label">State</label>
            <select name="state" class="jobs-create-select">
                <option value="">Select state</option>
                @foreach ($formOptions['states'] as $state)
                    <option value="{{ $state }}" @selected(old('state', data_get($fieldDefaults, 'state')) === $state)>{{ $state }}</option>
                @endforeach
            </select>
        </div>
        <div class="jobs-create-field">
            <label class="jobs-create-label">District</label>
            <select name="district" class="jobs-create-select">
                <option value="">Select district</option>
                @foreach (collect($formOptions['districts'])->flatten()->unique()->values() as $district)
                    <option value="{{ $district }}" @selected(old('district', data_get($fieldDefaults, 'district')) === $district)>{{ $district }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="jobs-create-formgrid-3" style="margin-top:14px;">
        <div class="jobs-create-field">
            <label class="jobs-create-label">City / Region</label>
            <input type="text" name="city_region" class="jobs-create-input" value="{{ old('city_region', data_get($fieldDefaults, 'city_region')) }}" placeholder="Enter city or region">
        </div>
        <div class="jobs-create-field">
            <label class="jobs-create-label">Job Category</label>
            <select name="job_category" class="jobs-create-select">
                <option value="">Select job category</option>
                @foreach ($formOptions['jobCategories'] as $category)
                    <option value="{{ $category }}" @selected(old('job_category', data_get($fieldDefaults, 'job_category')) === $category)>{{ $category }}</option>
                @endforeach
            </select>
        </div>
        <div class="jobs-create-field">
            <label class="jobs-create-label">Job Type</label>
            <select name="job_type" class="jobs-create-select">
                <option value="">Select job type</option>
                @foreach ($formOptions['jobTypes'] as $jobType)
                    <option value="{{ $jobType }}" @selected(old('job_type', data_get($fieldDefaults, 'job_type')) === $jobType)>{{ $jobType }}</option>
                @endforeach
            </select>
        </div>
        <div class="jobs-create-field">
            <label class="jobs-create-label">Employment Type</label>
            <select name="employment_type" class="jobs-create-select">
                <option value="">Select employment type</option>
                @foreach ($formOptions['employmentTypes'] as $employmentType)
                    <option value="{{ $employmentType }}" @selected(old('employment_type', data_get($fieldDefaults, 'employment_type')) === $employmentType)>{{ $employmentType }}</option>
                @endforeach
            </select>
        </div>
        <div class="jobs-create-field">
            <label class="jobs-create-label">Application Mode</label>
            <select name="application_mode" class="jobs-create-select">
                <option value="">Select application mode</option>
                @foreach ($formOptions['applicationModes'] as $applicationMode)
                    <option value="{{ $applicationMode }}" @selected(old('application_mode', data_get($fieldDefaults, 'application_mode')) === $applicationMode)>{{ $applicationMode }}</option>
                @endforeach
            </select>
        </div>
        <div class="jobs-create-field">
            <label class="jobs-create-label">Exam Mode</label>
            <select name="exam_mode" class="jobs-create-select">
                <option value="">Select exam mode</option>
                @foreach ($formOptions['examModes'] as $examMode)
                    <option value="{{ $examMode }}" @selected(old('exam_mode', data_get($fieldDefaults, 'exam_mode')) === $examMode)>{{ $examMode }}</option>
                @endforeach
            </select>
        </div>
    </div>
</section>
