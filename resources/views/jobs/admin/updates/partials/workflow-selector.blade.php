<section class="jobs-create-card jobs-create-section">
    @include('jobs.admin.updates.partials.section-heading', [
        'iconName' => 'layers',
        'title' => 'What Do You Want To Create?',
        'help' => 'Choose whether this is a new lifecycle, a new stage on an existing recruitment, or a historical recruitment created from the current stage.',
    ])

    <input type="hidden" name="workflow_mode" x-model="workflowMode">
    <input type="hidden" name="recruitment_id" :value="selectedRecruitmentId">

    <div class="jobs-create-workflowgrid">
        @foreach ($formOptions['workflowModes'] as $workflowMode)
            <button
                type="button"
                class="jobs-create-workflowtile"
                :style="workflowMode === '{{ $workflowMode['value'] }}' ? 'border:2px solid #7C3AED;background:#FBF8FF;box-shadow:0 14px 30px rgba(124,58,237,0.08);' : ''"
                @click="workflowMode = '{{ $workflowMode['value'] }}'"
            >
                <p class="jobs-create-workflowtitle">{{ $workflowMode['label'] }}</p>
                <p class="jobs-create-workflowdesc">{{ $workflowMode['description'] }}</p>
                <span class="jobs-create-typecheck" x-show="workflowMode === '{{ $workflowMode['value'] }}'" style="color:#7C3AED;">
                    {!! $icon('check-circle') !!}
                </span>
            </button>
        @endforeach
    </div>

    <div x-show="workflowMode !== 'new_lifecycle'" x-cloak class="jobs-create-summarycard">
        <div class="jobs-create-formgrid-2">
            <div class="jobs-create-field">
                <label class="jobs-create-label">Existing Recruitment Selector</label>
                <select class="jobs-create-select" x-model="selectedRecruitmentId" name="recruitment_selector" @change="applySelectedRecruitment()">
                    <option value="">Select recruitment by title or public ID</option>
                    @foreach ($formOptions['recruitments'] as $recruitmentOption)
                        <option value="{{ $recruitmentOption['id'] }}">
                            {{ \Illuminate\Support\Str::limit($recruitmentOption['title'], 38) }} | {{ $recruitmentOption['public_id'] }}
                        </option>
                    @endforeach
                </select>
                @error('recruitment_id')<p class="jobs-create-error">{{ $message }}</p>@enderror
            </div>

            <div class="jobs-create-field">
                <label class="jobs-create-label">Advanced Lifecycle Stage</label>
                <select class="jobs-create-select" name="advanced_update_type" @change="if ($event.target.value) { selectedType = $event.target.value; }">
                    <option value="">Keep current stage selection</option>
                    @foreach ($formOptions['advancedLifecycleTypes'] as $advancedType)
                        <option value="{{ $advancedType }}" @selected(old('update_type') === $advancedType)>{{ ucwords(str_replace('_', ' ', $advancedType)) }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <template x-if="selectedRecruitment()">
            <div>
                <div class="jobs-create-summarygrid">
                    <div class="jobs-create-summaryitem">
                        <p class="jobs-create-summarylabel">Recruitment</p>
                        <p class="jobs-create-summaryvalue" x-text="selectedRecruitment().title"></p>
                        <p class="jobs-create-summarymeta" x-text="selectedRecruitment().organization"></p>
                    </div>
                    <div class="jobs-create-summaryitem">
                        <p class="jobs-create-summarylabel">Lifecycle Status</p>
                        <p class="jobs-create-summaryvalue" x-text="selectedRecruitment().current_stage || 'Not set'"></p>
                        <p class="jobs-create-summarymeta" x-text="'Overall: ' + (selectedRecruitment().overall_status || 'Draft')"></p>
                    </div>
                    <div class="jobs-create-summaryitem">
                        <p class="jobs-create-summarylabel">Public URL</p>
                        <p class="jobs-create-summaryvalue" x-text="selectedRecruitment().public_id"></p>
                        <p class="jobs-create-summarymeta" x-text="selectedRecruitment().url"></p>
                    </div>
                </div>
                <div class="jobs-create-summarybar">
                    <span>Published: <strong x-text="selectedRecruitment().published_at || 'Not published yet'"></strong></span>
                    <span>Existing stages: <strong x-text="selectedRecruitment().lifecycle_stages || 'No stages recorded yet'"></strong></span>
                </div>
            </div>
        </template>
    </div>
</section>
