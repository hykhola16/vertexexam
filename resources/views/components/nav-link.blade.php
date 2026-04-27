@props(['active'])

@php
$classes = ($active ?? false)
            ? 'inline-flex items-center px-1 pt-1 border-b-2 text-sm font-medium leading-5 text-[var(--accent)] focus:outline-none transition duration-150 ease-in-out'
            : 'inline-flex items-center px-1 pt-1 border-b-2 border-transparent text-sm font-medium leading-5 text-[var(--text-soft)] transition duration-150 ease-in-out hover:text-[var(--text-strong)] hover:border-[var(--border-strong)] focus:outline-none focus:text-[var(--text-strong)] focus:border-[var(--border-strong)]';
@endphp

<a {{ $attributes->merge(['class' => $classes, 'style' => ($active ?? false) ? 'border-color: var(--accent);' : null]) }}>
    {{ $slot }}
</a>
