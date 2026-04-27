@props(['status'])

@if ($status)
    <div {{ $attributes->merge(['class' => 'rounded-2xl border px-4 py-3 text-sm font-medium']) }} style="border-color: color-mix(in srgb, var(--success) 22%, transparent); background: var(--success-soft); color: var(--success);">
        {{ $status }}
    </div>
@endif
