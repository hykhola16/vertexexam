<div
    class="jobs-create-page"
    x-data="jobsAdminUpdateForm(@js($formState + ['activeTab' => $activeTab, 'departments' => $formOptions['departments'], 'districts' => $formOptions['districts'], 'recruitments' => $formOptions['recruitments']]))"
>
    <section class="jobs-create-card jobs-create-header">
        <div>
            <p class="jobs-create-eyebrow">Jobs Management</p>
            <h1 class="jobs-create-title">{{ $mode === 'edit' ? 'Edit Recruitment Lifecycle' : 'Create New Update' }}</h1>
            <p class="jobs-create-subtitle">{{ $mode === 'edit' ? 'Manage vacancy details, admit cards, answer keys, results and every stage of this recruitment from one record.' : 'Create a new recruitment lifecycle, update an existing recruitment, or backfill a historical stage from the current update.' }}</p>
        </div>

        <div class="jobs-create-header-actions">
            @if ($mode === 'edit' && $recruitment)
                <a href="{{ route('jobs.show', $recruitment->slug) }}" class="jobs-create-backbtn" target="_blank" rel="noopener noreferrer">
                    {!! $icon('external-link') !!}
                    <span>View Public Page</span>
                </a>
            @endif
            <a href="{{ route('jobs.admin.dashboard') }}" class="jobs-create-backbtn">
                {!! $icon('arrow-left') !!}
                <span>Back to Dashboard</span>
            </a>
            <button type="button" class="jobs-create-previewbtn" :disabled="!previewReady()">
                {!! $icon('eye') !!}
                <span>Preview Draft</span>
            </button>
        </div>
    </section>

    @if ($mode === 'edit' && $timeline)
        @include('jobs.admin.updates.partials.lifecycle-timeline')
    @endif

    @if ($mode === 'edit' && $recruitment)
        @include('jobs.admin.updates.partials.edit-console')
    @else
        <form method="POST" action="{{ route('jobs.admin.store') }}" enctype="multipart/form-data" class="jobs-create-layout" @submit="handleSubmit" @input="markDirty" @change="markDirty">
            @csrf

            <div class="jobs-create-main">
                @if (session('status'))
                    <div class="jobs-create-card jobs-create-section" style="border-color:#DCCFFF;background:#FBF8FF;color:#5B21B6;font-size:12px;font-weight:600;">
                        {{ session('status') }}
                    </div>
                @endif

                @include('jobs.admin.updates.partials.workflow-selector')
                @include('jobs.admin.updates.partials.type-selector')
                @include('jobs.admin.updates.partials.basic-information')
                @include('jobs.admin.updates.partials.location-classification')
                @include('jobs.admin.updates.partials.job-vacancy-fields')
                @include('jobs.admin.updates.partials.result-fields')
                @include('jobs.admin.updates.partials.admit-card-fields')
                @include('jobs.admin.updates.partials.answer-key-fields')
                @include('jobs.admin.updates.partials.important-links')
                @include('jobs.admin.updates.partials.related-updates')
                @include('jobs.admin.updates.partials.seo-social')
            </div>

            <aside class="jobs-create-sidebar">
                @include('jobs.admin.updates.partials.publish-panel')
            </aside>
        </form>
    @endif
</div>
