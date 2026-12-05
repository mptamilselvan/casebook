@props([
    'value',
    'class' => 'text-sm font-semibold text-gray-500',
])

@php($text = (string) $value)

<div
    {{ $attributes->class(['inline-flex max-w-full items-center gap-1.5']) }}
    x-data="{ copied: false }"
>
    <span class="min-w-0 break-all {{ $class }}">{{ $text }}</span>
    <button
        type="button"
        title="Copy"
        aria-label="Copy"
        @click.stop="navigator.clipboard.writeText(@js($text)).then(() => { copied = true; setTimeout(() => copied = false, 1500) })"
        class="inline-flex shrink-0 items-center justify-center rounded-md p-1 text-gray-500 hover:bg-gray-100 hover:text-gray-800"
    >
        <span x-show="!copied">
            <x-icon name="copy" class="w-3.5 h-3.5" />
        </span>
        <span x-show="copied" x-cloak class="text-[10px] font-bold uppercase tracking-wide text-emerald-600">Copied</span>
    </button>
</div>
