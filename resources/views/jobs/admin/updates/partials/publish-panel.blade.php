<section class="jobs-create-card jobs-create-stickycard">
    @include('jobs.admin.updates.partials.section-heading', [
        'iconName' => 'send',
        'title' => 'Publish & Status',
        'help' => 'Control publish status, dates and visibility.',
    ])

    <div class="jobs-create-field">
        <label class="jobs-create-label">Status <span class="jobs-create-required">*</span></label>
        <select name="status" class="jobs-create-select" x-model="publishStatus">
            @foreach ($formOptions['publishStatuses'] as $publishStatus)
                <option value="{{ $publishStatus }}" @selected(old('status', data_get($fieldDefaults, 'status', 'Draft')) === $publishStatus)>{{ $publishStatus }}</option>
            @endforeach
        </select>
        @error('status')<p class="jobs-create-error">{{ $message }}</p>@enderror
    </div>

    <div class="jobs-create-formgrid-2">
        <div class="jobs-create-field"><label class="jobs-create-label">Publish Date</label><input type="date" name="publish_date" class="jobs-create-input" value="{{ old('publish_date', data_get($fieldDefaults, 'publish_date')) }}"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Publish Time</label><input type="time" name="publish_time" class="jobs-create-input" value="{{ old('publish_time', data_get($fieldDefaults, 'publish_time', '12:00')) }}"></div>
    </div>

    <div class="jobs-create-field">
        <label class="jobs-create-label">Expiry / Archive Date</label>
        <input type="date" name="archive_date" class="jobs-create-input" value="{{ old('archive_date', data_get($fieldDefaults, 'archive_date')) }}">
    </div>

    <div class="jobs-create-togglelist">
        @foreach ([
            ['name' => 'featured', 'label' => 'Featured Update', 'default' => false],
            ['name' => 'pin_to_top', 'label' => 'Pin to Top', 'default' => false],
            ['name' => 'send_notification', 'label' => 'Send Notification', 'default' => true],
            ['name' => 'include_in_sitemap', 'label' => 'Include in Sitemap', 'default' => true],
        ] as $toggle)
            <div class="jobs-create-toggle">
                <span>{{ $toggle['label'] }}</span>
                <label>
                    <input type="checkbox" name="{{ $toggle['name'] }}" value="1" @checked(old($toggle['name'], data_get($fieldDefaults, $toggle['name'], $toggle['default']))) hidden>
                    <span class="jobs-create-switch {{ old($toggle['name'], data_get($fieldDefaults, $toggle['name'], $toggle['default'])) ? 'jobs-create-switch--on' : '' }}"></span>
                </label>
            </div>
        @endforeach
    </div>

    <div class="jobs-create-actionrow">
        <button type="submit" name="intent" value="draft" class="jobs-create-action" @click="publishStatus = 'Draft'">{!! $icon('save') !!}<span>Save Draft</span></button>
        <button type="button" class="jobs-create-action jobs-create-action--soft" :disabled="!previewReady()">{!! $icon('eye') !!}<span>Preview</span></button>
    </div>
    <button type="submit" name="intent" value="publish" class="jobs-create-action jobs-create-action--primary" @click="publishStatus = 'Published'">
        {!! $icon('send') !!}
        <span x-text="publishLabel()"></span>
    </button>
    <div class="jobs-create-statusline" x-text="saveStatus"></div>
</section>

<section class="jobs-create-card jobs-create-stickycard">
    @include('jobs.admin.updates.partials.section-heading', [
        'iconName' => 'badge-check',
        'title' => 'Verification',
        'help' => 'Verified status needs source data and reviewer trace.',
    ])

    <div class="jobs-create-field">
        <label class="jobs-create-label">Verification Status</label>
        <select name="verification_status" class="jobs-create-select" x-model="verificationStatus">
            @foreach ($formOptions['verificationStatuses'] as $verificationStatus)
                <option value="{{ $verificationStatus }}" @selected(old('verification_status', data_get($fieldDefaults, 'verification_status', 'Unverified')) === $verificationStatus)>{{ $verificationStatus }}</option>
            @endforeach
        </select>
    </div>

    <div class="jobs-create-toggle">
        <span>Official Source Checked</span>
        <label>
            <input type="checkbox" name="official_source_checked" value="1" @checked(old('official_source_checked', data_get($fieldDefaults, 'official_source_checked'))) hidden>
            <span class="jobs-create-switch {{ old('official_source_checked', data_get($fieldDefaults, 'official_source_checked')) ? 'jobs-create-switch--on' : '' }}"></span>
        </label>
    </div>

    <div class="jobs-create-field"><label class="jobs-create-label">Official Source URL</label><input type="url" name="official_source_url" class="jobs-create-input" value="{{ old('official_source_url', data_get($fieldDefaults, 'official_source_url')) }}" placeholder="https://"></div>
    <div class="jobs-create-field"><label class="jobs-create-label">Last Verified Date</label><input type="date" name="verification_last_verified_date" class="jobs-create-input" value="{{ old('verification_last_verified_date', data_get($fieldDefaults, 'verification_last_verified_date')) }}"></div>
    <div class="jobs-create-field"><label class="jobs-create-label">Verified By</label><select name="verified_by" class="jobs-create-select"><option value="">Select admin</option>@foreach ($formOptions['verificationAdmins'] as $verificationAdmin)<option value="{{ $verificationAdmin }}" @selected(old('verified_by', data_get($fieldDefaults, 'verified_by')) === $verificationAdmin)>{{ $verificationAdmin }}</option>@endforeach</select></div>
    <div class="jobs-create-field"><label class="jobs-create-label">Source Notes</label><textarea name="source_notes" class="jobs-create-textarea" style="min-height:90px;">{{ old('source_notes', data_get($fieldDefaults, 'source_notes')) }}</textarea></div>
</section>

<section class="jobs-create-card jobs-create-stickycard">
    @include('jobs.admin.updates.partials.section-heading', [
        'iconName' => 'search-check',
        'title' => 'Content Quality',
        'help' => 'Informational readiness indicators update live while the form changes.',
    ])

    <div class="jobs-create-readiness">
        <div class="jobs-create-readinessring" :style="'--progress:' + readinessPercent()">
            <span x-text="readinessPercent() + '%'"></span>
        </div>
        <div>
            <strong style="display:block;font-size:13px;color:#0F172A;">Content readiness</strong>
            <span class="jobs-create-statusline" x-text="readinessPercent() + '% complete'"></span>
        </div>
    </div>

    <div class="jobs-create-quality">
        <div class="jobs-create-qualityrow" :class="title ? 'jobs-create-qualityrow--ok' : 'jobs-create-qualityrow--warn'">{!! $icon('check-circle') !!}<span>Title added</span></div>
        <div class="jobs-create-qualityrow" :class="slug ? 'jobs-create-qualityrow--ok' : 'jobs-create-qualityrow--warn'">{!! $icon('check-circle') !!}<span>Slug valid</span></div>
        <div class="jobs-create-qualityrow" :class="shortDescription ? 'jobs-create-qualityrow--ok' : 'jobs-create-qualityrow--warn'">{!! $icon('check-circle') !!}<span>Short description added</span></div>
        <div class="jobs-create-qualityrow" :class="previewReady() ? 'jobs-create-qualityrow--ok' : 'jobs-create-qualityrow--warn'">{!! $icon('check-circle') !!}<span>Type-specific required fields tracked</span></div>
        <div class="jobs-create-qualityrow">{!! $icon('circle') !!}<span>Featured image ready</span></div>
        <div class="jobs-create-qualityrow">{!! $icon('circle') !!}<span>SEO title ready</span></div>
        <div class="jobs-create-qualityrow">{!! $icon('circle') !!}<span>Meta description ready</span></div>
    </div>
</section>

@if ($mode === 'edit')
    <section class="jobs-create-card jobs-create-stickycard jobs-create-dangerzone">
        @include('jobs.admin.updates.partials.section-heading', [
            'iconName' => 'shield-alert',
            'title' => 'Danger Zone',
            'help' => 'Archive or permanently delete this update only after review.',
        ])
        <div class="jobs-create-actionrow">
            <button type="button" class="jobs-create-action" style="border-color:#FCA5A5;color:#DC2626;background:#FFF7F7;">Archive Update</button>
            <button type="button" class="jobs-create-action" style="border-color:#FCA5A5;color:#FFFFFF;background:linear-gradient(135deg,#EF4444 0%,#F87171 100%);">Delete Permanently</button>
        </div>
    </section>
@endif
