<section class="jobs-create-card jobs-create-section">
    @include('jobs.admin.updates.partials.section-heading', [
        'iconName' => 'copy',
        'title' => '12. Related Updates',
        'help' => 'Link other vacancies, results, admit cards and answer keys without exposing self-reference.',
    ])

    <div class="jobs-create-formgrid-2">
        <div class="jobs-create-field">
            <label class="jobs-create-label">Searchable Related Updates</label>
            <select name="related_update_ids[]" class="jobs-create-select" multiple size="8" style="height:auto;padding:10px;">
                @foreach ($formOptions['relatedUpdates'] as $relatedUpdate)
                    <option value="{{ $relatedUpdate['id'] }}" @selected(in_array($relatedUpdate['id'], old('related_update_ids', []), true))>
                        {{ $relatedUpdate['title'] }} - {{ $relatedUpdate['organization'] }}
                    </option>
                @endforeach
            </select>
            <div class="jobs-create-help">Hold Ctrl / Cmd to select multiple updates. Suggested matches already come from the existing jobs dataset.</div>
        </div>
        <div class="jobs-create-field">
            <label class="jobs-create-label">Selected Preview</label>
            <div class="jobs-create-related">
                @foreach ($formOptions['relatedUpdates'] as $relatedUpdate)
                    @if (in_array($relatedUpdate['id'], old('related_update_ids', []), true))
                        <div class="jobs-create-relatedcard">
                            <div>
                                <strong style="font-size:13px;color:#0F172A;">{{ $relatedUpdate['title'] }}</strong>
                                <div class="jobs-create-relatedmeta">
                                    <span class="jobs-create-badge" style="background:#F3E8FF;color:#7C3AED;">{{ $relatedUpdate['type'] }}</span>
                                    <span class="jobs-create-badge" style="background:#ECFDF5;color:#16A34A;">{{ $relatedUpdate['status'] }}</span>
                                </div>
                            </div>
                            <button type="button" class="jobs-create-dangerbtn">{!! $icon('trash') !!}<span>Remove</span></button>
                        </div>
                    @endif
                @endforeach
                @if (! count(old('related_update_ids', [])))
                    <div class="jobs-create-help">No related updates selected yet.</div>
                @endif
            </div>
        </div>
    </div>
</section>
