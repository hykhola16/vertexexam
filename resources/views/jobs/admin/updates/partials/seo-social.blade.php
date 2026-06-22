<section class="jobs-create-card jobs-create-section">
    @include('jobs.admin.updates.partials.section-heading', [
        'iconName' => 'search-check',
        'title' => '13. SEO & Social Preview',
        'help' => 'Prepare title, description, canonical and social metadata with readiness feedback.',
    ])

    <div class="jobs-create-formgrid-2">
        <div class="jobs-create-field"><label class="jobs-create-label">Meta Title</label><input type="text" name="meta_title" class="jobs-create-input" value="{{ old('meta_title', data_get($fieldDefaults, 'meta_title')) }}" placeholder="Max 60 characters"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Canonical URL</label><input type="url" name="canonical_url" class="jobs-create-input" value="{{ old('canonical_url', data_get($fieldDefaults, 'canonical_url')) }}" placeholder="https://vertexexam.in/jobs/..."></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Meta Description</label><textarea name="meta_description" class="jobs-create-textarea" placeholder="150-160 characters recommended">{{ old('meta_description', data_get($fieldDefaults, 'meta_description')) }}</textarea></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Focus Keyword</label><input type="text" name="focus_keyword" class="jobs-create-input" value="{{ old('focus_keyword', data_get($fieldDefaults, 'focus_keyword')) }}" placeholder="SSC CGL Recruitment 2026"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Secondary Keywords</label><input type="text" name="secondary_keywords" class="jobs-create-input" value="{{ old('secondary_keywords', data_get($fieldDefaults, 'secondary_keywords')) }}" placeholder="Comma separated keywords"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">Robots</label><div class="jobs-create-formgrid-2"><select name="robots_index" class="jobs-create-select"><option value="index" @selected(old('robots_index', data_get($fieldDefaults, 'robots_index', 'index')) === 'index')>Index</option><option value="noindex" @selected(old('robots_index', data_get($fieldDefaults, 'robots_index', 'index')) === 'noindex')>No Index</option></select><select name="robots_follow" class="jobs-create-select"><option value="follow" @selected(old('robots_follow', data_get($fieldDefaults, 'robots_follow', 'follow')) === 'follow')>Follow</option><option value="nofollow" @selected(old('robots_follow', data_get($fieldDefaults, 'robots_follow', 'follow')) === 'nofollow')>No Follow</option></select></div></div>
        <div class="jobs-create-field"><label class="jobs-create-label">OpenGraph Title</label><input type="text" name="og_title" class="jobs-create-input" value="{{ old('og_title', data_get($fieldDefaults, 'og_title')) }}"></div>
        <div class="jobs-create-field"><label class="jobs-create-label">OpenGraph Description</label><textarea name="og_description" class="jobs-create-textarea">{{ old('og_description', data_get($fieldDefaults, 'og_description')) }}</textarea></div>
        <div class="jobs-create-field"><label class="jobs-create-label">OpenGraph Image</label><input type="file" name="og_image" class="jobs-create-input" style="padding:10px;height:auto;"></div>
    </div>

    <div class="jobs-create-formgrid-2" style="margin-top:16px;">
        <div class="jobs-create-previewsearch">
            <div class="jobs-create-previewsearch-url">vertexexam.in › jobs › <span x-text="slug || 'update-slug-here'"></span></div>
            <div class="jobs-create-previewsearch-title" x-text="title || 'Create New Update Preview Title'"></div>
            <div class="jobs-create-previewsearch-desc" x-text="shortDescription || 'Meta description preview will appear here once you add the short description or meta description.'"></div>
        </div>

        <div class="jobs-create-previewsocial">
            <div class="jobs-create-previewsocial-card">
                <div class="jobs-create-previewsocial-thumb"></div>
                <div>
                    <p class="jobs-create-sectiontitle" style="font-size:14px;" x-text="title || 'OpenGraph preview title'"></p>
                    <p class="jobs-create-sectionhelp" x-text="shortDescription || 'OpenGraph preview description will be generated from the short description if not set.'"></p>
                </div>
            </div>
        </div>
    </div>

    <div class="jobs-create-summarybar" style="margin-top:16px;">
        <span>Schema readiness: <strong x-text="schemaReadiness()"></strong></span>
        <span>Slug preview: <strong x-text="slug || 'update-slug-here'"></strong></span>
    </div>
</section>
