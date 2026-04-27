@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'field-control rounded-2xl shadow-sm']) }}>
