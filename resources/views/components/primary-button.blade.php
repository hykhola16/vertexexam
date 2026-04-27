<button {{ $attributes->merge(['type' => 'submit', 'class' => 'primary-cta justify-center rounded-2xl px-4 py-3 text-xs uppercase tracking-widest focus:outline-none']) }}>
    {{ $slot }}
</button>
