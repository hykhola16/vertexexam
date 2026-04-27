<button {{ $attributes->merge(['type' => 'button', 'class' => 'secondary-cta justify-center rounded-2xl px-4 py-3 text-xs uppercase tracking-widest shadow-sm focus:outline-none disabled:opacity-25']) }}>
    {{ $slot }}
</button>
