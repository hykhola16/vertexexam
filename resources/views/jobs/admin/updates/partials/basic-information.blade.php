<section class="jobs-create-card jobs-create-section">
    @include('jobs.admin.updates.partials.section-heading', [
        'iconName' => 'file-text',
        'title' => '2. Basic Information',
        'help' => 'Provide basic details about this update.',
    ])

    <div class="jobs-create-formgrid-2">
        <div class="jobs-create-field" style="grid-column:1 / -1;">
            <label class="jobs-create-label">Title <span class="jobs-create-required">*</span></label>
            <input type="text" name="title" class="jobs-create-input" maxlength="160" value="{{ old('title', data_get($fieldDefaults, 'title')) }}" x-model="title" placeholder="Enter update title here...">
            <div class="jobs-create-charcount"><span x-text="title.length"></span>/160</div>
            @error('title')<p class="jobs-create-error">{{ $message }}</p>@enderror
        </div>

        <div class="jobs-create-field" style="grid-column:1 / -1;">
            <label class="jobs-create-label">Slug <span class="jobs-create-required">*</span></label>
            <div class="jobs-create-slugrow">
                <div>
                    <input type="text" name="slug" class="jobs-create-input" value="{{ old('slug', data_get($fieldDefaults, 'slug')) }}" x-model="slug" placeholder="update-slug-here">
                    <div class="jobs-create-help">vertexexam.in/jobs/<span x-text="slug || 'update-slug-here'"></span></div>
                    @error('slug')<p class="jobs-create-error">{{ $message }}</p>@enderror
                </div>
                <div class="jobs-create-inlineactions">
                    <button type="button" class="jobs-create-inlinebtn" @click="generateSlug()">{!! $icon('copy') !!}<span>Generate</span></button>
                    <button type="button" class="jobs-create-inlinebtn" @click="copySlug()">{!! $icon('external-link') !!}<span>Copy</span></button>
                </div>
            </div>
        </div>

        <div class="jobs-create-field" x-data="{ organizationSelection: @js(old('organization', data_get($fieldDefaults, 'organization', ''))), organizationCreateScope: @js(old('organization_create_scope_type', 'central')) }">
            <label class="jobs-create-label">Organization / Recruitment Body</label>
            <select name="organization" class="jobs-create-select" x-model="organizationSelection">
                <option value="">Select organization (optional)</option>
                @foreach ($formOptions['organizations'] as $organization)
                    <option value="{{ $organization['value'] }}">{{ $organization['label'] }}</option>
                @endforeach
                <option value="__create__">+ Create new organization</option>
            </select>
            <div class="jobs-create-help">Optional. Choose an existing organization or create one inline.</div>
            <div x-cloak x-show="organizationSelection === '__create__'" class="jobs-create-mini-master">
                <div class="jobs-create-mini-master__head">
                    <div>
                        <p class="jobs-create-mini-master__title">Create organization</p>
                        <p class="jobs-create-mini-master__sub">Leave these fields empty if you do not want to create a new organization.</p>
                    </div>
                </div>
                <div class="jobs-create-formgrid-2">
                    <div class="jobs-create-field jobs-create-mini-master__full">
                        <label class="jobs-create-label">Name</label>
                        <input type="text" name="organization_create_name" class="jobs-create-input" value="{{ old('organization_create_name') }}" :disabled="organizationSelection !== '__create__'" placeholder="Haryana Staff Selection Commission">
                    </div>
                    <div class="jobs-create-field">
                        <label class="jobs-create-label">Type</label>
                        <select name="organization_create_scope_type" class="jobs-create-select" x-model="organizationCreateScope" :disabled="organizationSelection !== '__create__'">
                            <option value="central">Central</option>
                            <option value="state">State</option>
                        </select>
                    </div>
                    <div class="jobs-create-field" x-show="organizationCreateScope === 'state'">
                        <label class="jobs-create-label">State</label>
                        <input type="text" name="organization_create_state_name" class="jobs-create-input" value="{{ old('organization_create_state_name') }}" :disabled="organizationSelection !== '__create__' || organizationCreateScope !== 'state'" placeholder="Haryana">
                    </div>
                </div>
            </div>
            @error('organization')<p class="jobs-create-error">{{ $message }}</p>@enderror
        </div>

        <div class="jobs-create-field" x-data="{ departmentSelection: @js(old('department', data_get($fieldDefaults, 'department', ''))), departmentCreateScope: @js(old('department_create_scope_type', 'central')) }">
            <label class="jobs-create-label">Department</label>
            <select name="department" class="jobs-create-select" x-model="departmentSelection">
                <option value="">Select department (optional)</option>
                @foreach ($formOptions['departments'] as $department)
                    <option value="{{ $department['value'] }}">{{ $department['label'] }}</option>
                @endforeach
                <option value="__create__">+ Create new department</option>
            </select>
            <div class="jobs-create-help">Optional. Choose an existing department or create one inline.</div>
            <div x-cloak x-show="departmentSelection === '__create__'" class="jobs-create-mini-master">
                <div class="jobs-create-mini-master__head">
                    <div>
                        <p class="jobs-create-mini-master__title">Create department</p>
                        <p class="jobs-create-mini-master__sub">Leave these fields empty if you do not want to create a new department.</p>
                    </div>
                </div>
                <div class="jobs-create-formgrid-2">
                    <div class="jobs-create-field jobs-create-mini-master__full">
                        <label class="jobs-create-label">Name</label>
                        <input type="text" name="department_create_name" class="jobs-create-input" value="{{ old('department_create_name') }}" :disabled="departmentSelection !== '__create__'" placeholder="Recruitment Cell">
                    </div>
                    <div class="jobs-create-field">
                        <label class="jobs-create-label">Type</label>
                        <select name="department_create_scope_type" class="jobs-create-select" x-model="departmentCreateScope" :disabled="departmentSelection !== '__create__'">
                            <option value="central">Central</option>
                            <option value="state">State</option>
                        </select>
                    </div>
                    <div class="jobs-create-field" x-show="departmentCreateScope === 'state'">
                        <label class="jobs-create-label">State</label>
                        <input type="text" name="department_create_state_name" class="jobs-create-input" value="{{ old('department_create_state_name') }}" :disabled="departmentSelection !== '__create__' || departmentCreateScope !== 'state'" placeholder="Haryana">
                    </div>
                </div>
            </div>
        </div>

        <div class="jobs-create-field">
            <label class="jobs-create-label">Exam Name</label>
            <input type="text" name="exam_name" class="jobs-create-input" value="{{ old('exam_name', data_get($fieldDefaults, 'exam_name')) }}" placeholder="Enter exam name">
        </div>

        <div class="jobs-create-field">
            <label class="jobs-create-label">Internal Reference ID</label>
            <input type="text" name="internal_reference_id" class="jobs-create-input" value="{{ old('internal_reference_id', data_get($fieldDefaults, 'internal_reference_id')) }}" placeholder="Optional internal tracking ID">
        </div>

        <div class="jobs-create-field" style="grid-column:1 / -1;">
            <label class="jobs-create-label">Short Description <span class="jobs-create-required">*</span></label>
            <textarea name="short_description" class="jobs-create-textarea" maxlength="300" x-model="shortDescription" placeholder="Brief description for cards and meta...">{{ old('short_description', data_get($fieldDefaults, 'short_description')) }}</textarea>
            <div class="jobs-create-charcount"><span x-text="shortDescription.length"></span>/300</div>
            @error('short_description')<p class="jobs-create-error">{{ $message }}</p>@enderror
        </div>

        <div class="jobs-create-field">
            <label class="jobs-create-label">Content Language</label>
            <select name="content_language" class="jobs-create-select">
                @foreach ($formOptions['languages'] as $language)
                    <option value="{{ $language }}" @selected(old('content_language', data_get($fieldDefaults, 'content_language', 'English')) === $language)>{{ $language }}</option>
                @endforeach
            </select>
        </div>

        <div class="jobs-create-field">
            <label class="jobs-create-label">Tags</label>
            <input type="text" name="tags" class="jobs-create-input" value="{{ old('tags', data_get($fieldDefaults, 'tags')) }}" placeholder="Enter tags and press comma...">
            <div class="jobs-create-help">Examples: SSC, Haryana Jobs, Group D, Government Jobs</div>
        </div>

        <div class="jobs-create-field">
            <label class="jobs-create-label">Featured Image</label>
            <div class="jobs-create-upload">
                <div>
                    <div class="jobs-create-uploadthumb">{!! $icon('image') !!}</div>
                    <p class="jobs-create-help" style="margin-top:10px;">Drag & drop image here or click to browse</p>
                    <p class="jobs-create-help">JPG, PNG, WEBP (Max 2MB)</p>
                </div>
            </div>
            <input type="file" name="featured_image" class="jobs-create-input" style="margin-top:10px;padding:10px;height:auto;">
            @error('featured_image')<p class="jobs-create-error">{{ $message }}</p>@enderror
        </div>

        <div class="jobs-create-field" style="grid-column: span 1;">
            <label class="jobs-create-label">Full Content / Detailed Description <span class="jobs-create-required">*</span></label>
            <div class="jobs-create-richtoolbar">
                <span class="jobs-create-tool">P</span>
                <span class="jobs-create-tool">B</span>
                <span class="jobs-create-tool">I</span>
                <span class="jobs-create-tool">U</span>
                <span class="jobs-create-tool">•</span>
                <span class="jobs-create-tool">1.</span>
                <span class="jobs-create-tool">{!! $icon('external-link') !!}</span>
                <span class="jobs-create-tool">{!! $icon('image') !!}</span>
            </div>
            <textarea name="full_content" class="jobs-create-textarea jobs-create-editor" placeholder="Write detailed content here...">{{ old('full_content', data_get($fieldDefaults, 'full_content')) }}</textarea>
            @error('full_content')<p class="jobs-create-error">{{ $message }}</p>@enderror
        </div>
    </div>
</section>
