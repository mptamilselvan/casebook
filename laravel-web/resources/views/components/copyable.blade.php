@props([
    'value',
    'class' => 'text-sm font-semibold text-gray-500',
])

@php($text = (string) $value)

<div
    {{ $attributes->class(['inline-flex max-w-full items-center gap-1.5']) }}
    data-copyable
    x-data="{
        copied: false,
        value: @js($text),
        async copy() {
            let ok = false;
            try {
                if (navigator.clipboard && window.isSecureContext) {
                    await navigator.clipboard.writeText(this.value);
                    ok = true;
                }
            } catch (e) {}
            if (!ok) {
                const input = document.createElement('textarea');
                input.value = this.value;
                input.setAttribute('readonly', '');
                input.style.position = 'fixed';
                input.style.top = '-9999px';
                input.style.opacity = '0';
                document.body.appendChild(input);
                input.focus();
                input.select();
                try {
                    ok = document.execCommand('copy');
                } catch (e) {
                    ok = false;
                }
                document.body.removeChild(input);
            }
            if (!ok) {
                return;
            }
            this.copied = true;
            setTimeout(() => { this.copied = false }, 1500);
        }
    }"
    @click.stop
>
    <span class="min-w-0 break-all {{ $class }}">{{ $text }}</span>
    <button
        type="button"
        title="Copy"
        aria-label="Copy"
        @click.stop.prevent="copy()"
        class="inline-flex shrink-0 items-center justify-center rounded-md p-1 text-gray-500 hover:bg-gray-100 hover:text-gray-800"
    >
        <span x-show="!copied">
            <x-icon name="copy" class="w-3.5 h-3.5" />
        </span>
        <span x-show="copied" x-cloak class="text-[10px] font-bold uppercase tracking-wide text-emerald-600">Copied</span>
    </button>
</div>
