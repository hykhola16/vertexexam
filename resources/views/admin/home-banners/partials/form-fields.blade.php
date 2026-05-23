@php
    $banner = $banner ?? null;
    $isImageOnly = (bool) old('image_only', $banner['image_only'] ?? false);
@endphp

<div x-data="{ imageOnly: @js($isImageOnly) }" class="space-y-4">
    <div class="grid gap-4" :class="imageOnly ? 'md:grid-cols-1' : 'md:grid-cols-2'">
        <label class="admin-filter-field">
            <span x-text="imageOnly ? 'Title (Optional Internal Name)' : 'Title'">Title</span>
            <input class="admin-input" type="text" name="title" value="{{ old('title', $banner['title'] ?? '') }}">
            <p x-show="imageOnly" class="mt-2 text-xs text-slate-400">Students won't see this title in image-only mode. You can use it just to identify the banner in admin.</p>
        </label>
        <label class="admin-filter-field" x-show="!imageOnly">
            <span>Slug</span>
            <input class="admin-input" type="text" name="slug" value="{{ old('slug', $banner['slug'] ?? '') }}" placeholder="auto-if-empty">
        </label>
    </div>

    <label class="rounded-2xl border border-white/8 bg-white/5 px-4 py-3 text-sm text-slate-200">
        <input type="checkbox" name="image_only" value="1" x-model="imageOnly" @checked(old('image_only', $banner['image_only'] ?? false))>
        <span class="ml-2">Image-only advertisement banner</span>
        <span class="mt-2 block text-xs text-slate-400">Shows only the uploaded image on the home card. Text, badges, artwork, and CTA button stay hidden for students on web and app.</span>
    </label>

    <div x-show="imageOnly" class="rounded-2xl border border-emerald-400/20 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-100">
        Image-only mode mein sirf image, display timing, targeting, order, aur active status wale options kaam aate hain. Text aur button wale fields yahan hide kar diye gaye hain.
    </div>

    <div x-show="!imageOnly" class="space-y-4">
        <label class="admin-filter-field">
            <span>Subtitle</span>
            <textarea class="admin-input" name="subtitle" rows="3">{{ old('subtitle', $banner['subtitle'] ?? '') }}</textarea>
        </label>

        <div class="grid gap-4 md:grid-cols-3">
            <label class="admin-filter-field">
                <span>Eyebrow</span>
                <input class="admin-input" type="text" name="eyebrow" value="{{ old('eyebrow', $banner['eyebrow'] ?? '') }}">
            </label>
            <label class="admin-filter-field">
                <span>CTA Label</span>
                <input class="admin-input" type="text" name="cta_label" value="{{ old('cta_label', $banner['cta_label'] ?? 'Explore') }}">
            </label>
            <label class="admin-filter-field">
                <span>Action Type</span>
                <input class="admin-input" type="text" name="action_type" value="{{ old('action_type', $banner['action_type'] ?? 'mock_center') }}" placeholder="practice / mock / mock_center / profile">
            </label>
        </div>

        <label class="admin-filter-field">
            <span>Action Payload (JSON)</span>
            <textarea class="admin-input" name="action_payload" rows="5" placeholder='{"mock_id": 1}'>{{ old('action_payload', $banner['action_payload'] ?? '') }}</textarea>
        </label>

        <div class="grid gap-4 md:grid-cols-2">
            <label class="admin-filter-field">
                <span>Focus Label</span>
                <input class="admin-input" type="text" name="focus_value" value="{{ old('focus_value', $banner['focus_value'] ?? '') }}">
            </label>
            <label class="admin-filter-field">
                <span>Trend Label</span>
                <input class="admin-input" type="text" name="trend_value" value="{{ old('trend_value', $banner['trend_value'] ?? '') }}">
            </label>
        </div>
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        <label class="admin-filter-field">
            <span>Priority</span>
            <input class="admin-input" type="number" name="priority" value="{{ old('priority', $banner['priority'] ?? 0) }}">
        </label>
        <label class="admin-filter-field">
            <span>Display Order</span>
            <input class="admin-input" type="number" name="display_order" value="{{ old('display_order', $banner['display_order'] ?? 999) }}">
        </label>
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        <label class="admin-filter-field">
            <span>Starts At</span>
            <input class="admin-input" type="datetime-local" name="starts_at" value="{{ old('starts_at', $banner['starts_at'] ?? '') }}">
        </label>
        <label class="admin-filter-field">
            <span>Ends At</span>
            <input class="admin-input" type="datetime-local" name="ends_at" value="{{ old('ends_at', $banner['ends_at'] ?? '') }}">
        </label>
    </div>

    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
        <p class="text-sm font-semibold text-white">Target Platforms</p>
        <div class="mt-3 grid gap-2 md:grid-cols-2">
            @foreach ($platforms as $value => $label)
                <label class="rounded-2xl border border-white/8 bg-slate-950/25 px-4 py-3 text-sm text-slate-200">
                    <input type="checkbox" name="platforms[]" value="{{ $value }}" @checked(collect(old('platforms', $banner['platforms'] ?? []))->contains($value))>
                    <span class="ml-2">{{ $label }}</span>
                </label>
            @endforeach
        </div>
    </div>

    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
        <p class="text-sm font-semibold text-white">Target Plans</p>
        <div class="mt-3 grid gap-2 md:grid-cols-3">
            @foreach ($planTypes as $value => $label)
                <label class="rounded-2xl border border-white/8 bg-slate-950/25 px-4 py-3 text-sm text-slate-200">
                    <input type="checkbox" name="plan_types[]" value="{{ $value }}" @checked(collect(old('plan_types', $banner['plan_types'] ?? []))->contains($value))>
                    <span class="ml-2">{{ $label }}</span>
                </label>
            @endforeach
        </div>
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
            <p class="text-sm font-semibold text-white">Required States</p>
            <div class="mt-3 grid gap-2">
                @foreach ($userStates as $value => $label)
                    <label class="rounded-2xl border border-white/8 bg-slate-950/25 px-4 py-3 text-sm text-slate-200">
                        <input type="checkbox" name="required_states[]" value="{{ $value }}" @checked(collect(old('required_states', $banner['required_states'] ?? []))->contains($value))>
                        <span class="ml-2">{{ $label }}</span>
                    </label>
                @endforeach
            </div>
        </div>
        <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
            <p class="text-sm font-semibold text-white">Excluded States</p>
            <div class="mt-3 grid gap-2">
                @foreach ($userStates as $value => $label)
                    <label class="rounded-2xl border border-white/8 bg-slate-950/25 px-4 py-3 text-sm text-slate-200">
                        <input type="checkbox" name="excluded_states[]" value="{{ $value }}" @checked(collect(old('excluded_states', $banner['excluded_states'] ?? []))->contains($value))>
                        <span class="ml-2">{{ $label }}</span>
                    </label>
                @endforeach
            </div>
        </div>
    </div>

    <label class="admin-filter-field">
        <span>Target Exams</span>
        <select class="admin-input" name="exam_ids[]" multiple size="6">
            @foreach ($exams as $exam)
                <option value="{{ $exam->id }}" @selected(collect(old('exam_ids', $banner['exam_ids'] ?? []))->contains($exam->id))>{{ $exam->name }}</option>
            @endforeach
        </select>
    </label>

    <div class="grid gap-4 md:grid-cols-2">
        <label class="admin-filter-field">
            <span>Banner Image</span>
            <input class="admin-input" type="file" name="image" accept="image/png,image/jpeg,image/webp">
        </label>
        <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4 text-sm text-slate-300">
            <p>Any banner image size can be uploaded. Student UI keeps a fixed hero frame and fits the image dynamically inside it.</p>
            @if (!empty($banner['image_url']))
                <label class="mt-3 block text-slate-200">
                    <input type="checkbox" name="remove_image" value="1">
                    <span class="ml-2">Remove current image</span>
                </label>
            @endif
        </div>
    </div>

    <label class="rounded-2xl border border-white/8 bg-white/5 px-4 py-3 text-sm text-slate-200">
        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $banner['is_active'] ?? true))>
        <span class="ml-2">Active banner</span>
    </label>
</div>
