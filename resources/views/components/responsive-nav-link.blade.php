@props(['active'])

@php
$classes = ($active ?? false)
            ? 'block w-full border-l-4 bg-[var(--accent-soft)] py-2 ps-3 pe-4 text-start text-base font-medium text-[var(--accent)] transition duration-150 ease-in-out focus:outline-none'
            : 'block w-full border-l-4 border-transparent py-2 ps-3 pe-4 text-start text-base font-medium text-[var(--text-soft)] transition duration-150 ease-in-out hover:border-[var(--border-strong)] hover:bg-[var(--surface-soft)] hover:text-[var(--text-strong)] focus:outline-none focus:border-[var(--border-strong)] focus:bg-[var(--surface-soft)] focus:text-[var(--text-strong)]';
@endphp

<a {{ $attributes->merge(['class' => $classes, 'style' => ($active ?? false) ? 'border-color: var(--accent);' : null]) }}>
    {{ $slot }}
</a>
