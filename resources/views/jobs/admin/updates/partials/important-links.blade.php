<section class="jobs-create-card jobs-create-section">
    @include('jobs.admin.updates.partials.section-heading', [
        'iconName' => 'external-link',
        'title' => '11. Important Links',
        'help' => 'Add official notification, apply, result, answer key and support links.',
    ])

    <div class="jobs-create-repeater">
        <template x-for="(link, index) in importantLinks" :key="'link-' + index">
            <div class="jobs-create-repeatcard">
                <div class="jobs-create-repeathead">
                    <p class="jobs-create-repeattitle">Link Row <span x-text="index + 1"></span></p>
                    <button type="button" class="jobs-create-dangerbtn" @click="removeRow('importantLinks', index)">{!! $icon('trash') !!}<span>Delete</span></button>
                </div>
                <div class="jobs-create-links-grid">
                    <div class="jobs-create-field"><label class="jobs-create-label">Link Label</label><input class="jobs-create-input" :name="'important_links[' + index + '][label]'" x-model="link.label" placeholder="Official Notification"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Link Type</label><select class="jobs-create-select" :name="'important_links[' + index + '][type]'" x-model="link.type">@foreach ($formOptions['linkTypes'] as $linkType)<option value="{{ $linkType }}">{{ $linkType }}</option>@endforeach</select></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">URL</label><input class="jobs-create-input" :name="'important_links[' + index + '][url]'" x-model="link.url" placeholder="https://vertexexam.in/..."></div>
                </div>
                <div class="jobs-create-links-grid">
                    <div class="jobs-create-field"><label class="jobs-create-label">Open in New Tab</label><select class="jobs-create-select" :name="'important_links[' + index + '][new_tab]'" x-model="link.new_tab"><option value="1">Yes</option><option value="0">No</option></select></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Primary Link</label><select class="jobs-create-select" :name="'important_links[' + index + '][primary]'" x-model="link.primary"><option value="1">Primary</option><option value="0">Secondary</option></select></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Sort Order</label><input class="jobs-create-input" :name="'important_links[' + index + '][sort]'" x-model="link.sort" placeholder="1"></div>
                </div>
            </div>
        </template>
        <div class="jobs-create-links-footer">
            <button type="button" class="jobs-create-addbtn jobs-create-addbtn--wide" @click="addRow('importantLinks', { label: '', type: 'Official Notification', url: '', new_tab: true, primary: false, sort: importantLinks.length + 1 })">{!! $icon('plus') !!}<span>Add Important Link</span></button>
        </div>
    </div>
</section>
