<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center justify-center rounded-2xl border border-transparent px-4 py-3 text-xs font-semibold uppercase tracking-widest text-white transition ease-in-out duration-150 focus:outline-none']) }} style="background: var(--danger);">
    {{ $slot }}
</button>
