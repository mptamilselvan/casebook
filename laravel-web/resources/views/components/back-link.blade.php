@props(['href', 'label'])

<a href="{{ $href }}" {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 text-sm font-semibold text-blue-600']) }}>
    <x-icon name="chevron-left" class="w-5 h-5" />
    {{ $label }}
</a>
