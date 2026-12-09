@extends('layouts.casebook', ['title' => 'Sign in'])

@section('content')
@php
    $inputClass = 'w-full bg-white border border-gray-300 rounded-lg p-3 text-sm text-gray-800 outline-none focus:border-blue-500';
    $oldOtp = preg_replace('/\D/', '', (string) old('otp', ''));
@endphp
<div
    class="min-h-full bg-white text-gray-800 flex items-center justify-center px-4 py-12"
    x-data="{
        mode: @js($mode),
        digits: @js(str_split(str_pad(substr($oldOtp, 0, 6), 6, ' '))),
        init() {
            this.digits = this.digits.map((d) => d === ' ' ? '' : d);
        },
        otpValue() {
            return this.digits.join('');
        },
        focusDigit(index) {
            this.$root.querySelector('[data-otp-index=\'' + index + '\']')?.focus();
        },
        onDigitInput(index, event) {
            const raw = String(event.target.value || '').replace(/\D/g, '');
            if (raw.length > 1) {
                const chars = raw.slice(0, 6 - index).split('');
                chars.forEach((char, offset) => {
                    this.digits[index + offset] = char;
                });
                event.target.value = this.digits[index] || '';
                this.$nextTick(() => this.focusDigit(Math.min(index + chars.length, 5)));
                return;
            }
            this.digits[index] = raw.slice(-1);
            event.target.value = this.digits[index] || '';
            if (raw && index < 5) {
                this.$nextTick(() => this.focusDigit(index + 1));
            }
        },
        onDigitKeydown(index, event) {
            if (event.key === 'Backspace' && !this.digits[index] && index > 0) {
                this.digits[index - 1] = '';
                this.$nextTick(() => this.focusDigit(index - 1));
            }
            if (event.key === 'ArrowLeft' && index > 0) {
                event.preventDefault();
                this.focusDigit(index - 1);
            }
            if (event.key === 'ArrowRight' && index < 5) {
                event.preventDefault();
                this.focusDigit(index + 1);
            }
        },
    }"
>
    <div class="w-full max-w-md bg-white border border-gray-200 rounded-2xl shadow-sm p-8">
        <div class="flex items-center gap-3 mb-8">
            <img src="{{ asset('images/casebook-logo.png') }}" alt="" class="w-10 h-10 object-contain">
            <div>
                <h1 class="text-xl font-bold leading-tight">Case Book</h1>
                <p class="text-sm text-gray-500" x-text="mode === 'register' ? 'Create your account' : (mode === 'otp' ? 'Enter verification code' : 'Sign in with email and password')"></p>
            </div>
        </div>

        @if (session('status'))
            <p class="mb-5 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm px-4 py-3">
                {{ session('status') }}
            </p>
        @endif

        <div x-show="mode === 'login'" x-cloak class="space-y-4">
            <form method="POST" action="{{ route('login.store') }}" class="space-y-4">
                @csrf
                <div>
                    <label for="login-email" class="block text-xs font-semibold text-gray-500 mb-1">Email</label>
                    <input id="login-email" type="email" name="email" value="{{ old('email', $otpEmail) }}" required autofocus autocomplete="email" placeholder="you@firm.com" pattern="^[^@\s]+@[^@\s]+\.[^@\s]+$" title="Enter an email with a dot after the @." class="{{ $inputClass }}">
                    @error('email')
                        <p class="mt-2 text-sm text-red-600" x-show="mode === 'login'">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="login-password" class="block text-xs font-semibold text-gray-500 mb-1">Password</label>
                    <input id="login-password" type="password" name="password" required autocomplete="current-password" class="{{ $inputClass }}">
                    @error('password')
                        <p class="mt-2 text-sm text-red-600" x-show="mode === 'login'">{{ $message }}</p>
                    @enderror
                </div>
                <button type="submit" class="w-full bg-blue-600 hover:bg-blue-500 text-white rounded-lg py-2.5 font-semibold text-sm">
                    Sign in
                </button>
            </form>
            <p class="text-sm text-gray-500 text-center">
                New here?
                <button type="button" class="font-semibold text-blue-600 hover:text-blue-500" @click="mode = 'register'">Create user</button>
            </p>
        </div>

        <div x-show="mode === 'register'" x-cloak class="space-y-4">
            <form method="POST" action="{{ route('register.store') }}" class="space-y-4">
                @csrf
                <div>
                    <label for="register-email" class="block text-xs font-semibold text-gray-500 mb-1">Email</label>
                    <input id="register-email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email" placeholder="you@firm.com" pattern="^[^@\s]+@[^@\s]+\.[^@\s]+$" title="Enter an email with a dot after the @." class="{{ $inputClass }}">
                    @error('email')
                        <p class="mt-2 text-sm text-red-600" x-show="mode === 'register'">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="register-password" class="block text-xs font-semibold text-gray-500 mb-1">Password</label>
                    <input id="register-password" type="password" name="password" required minlength="8" autocomplete="new-password" class="{{ $inputClass }}">
                    @error('password')
                        <p class="mt-2 text-sm text-red-600" x-show="mode === 'register'">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="register-password-confirmation" class="block text-xs font-semibold text-gray-500 mb-1">Confirm password</label>
                    <input id="register-password-confirmation" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password" class="{{ $inputClass }}">
                    @error('password_confirmation')
                        <p class="mt-2 text-sm text-red-600" x-show="mode === 'register'">{{ $message }}</p>
                    @enderror
                </div>
                <button type="submit" class="w-full bg-blue-600 hover:bg-blue-500 text-white rounded-lg py-2.5 font-semibold text-sm">
                    Sign up
                </button>
            </form>
            <p class="text-sm text-gray-500 text-center">
                Already have an account?
                <button type="button" class="font-semibold text-blue-600 hover:text-blue-500" @click="mode = 'login'">Sign in</button>
            </p>
        </div>

        <div x-show="mode === 'otp'" x-cloak>
            <section class="rounded-2xl border border-teal-200 overflow-hidden shadow-sm" style="background:linear-gradient(165deg,#F0FDFA 0%,#FFFFFF 55%)">
                <div class="px-5 py-4 flex items-center gap-3">
                    <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl text-white shadow-sm" style="background:linear-gradient(145deg,#14B8A6,#0F766E)">
                        <x-icon name="mail" class="w-5 h-5" />
                    </span>
                    <div>
                        <h2 class="text-lg font-bold" style="color:#0F766E">OTP verification</h2>
                        <p class="text-xs text-teal-800/70 mt-0.5">Enter the 6-digit code sent to your email.</p>
                    </div>
                </div>
                <form method="POST" action="{{ route('login.verifyOtp') }}" class="px-5 pb-5 space-y-4" @submit="if (otpValue().length !== 6) { $event.preventDefault() }">
                    @csrf
                    <input type="hidden" name="email" value="{{ old('email', $otpEmail) }}">
                    <input type="hidden" name="otp" :value="otpValue()">
                    <div>
                        <label class="block text-xs font-semibold mb-1" style="color:#0F766E">Email</label>
                        <p class="w-full rounded-lg p-3 text-sm font-semibold break-all border border-teal-100 bg-white/80" style="color:#134E4A">{{ old('email', $otpEmail) }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-2" style="color:#0F766E">Verification code</label>
                        <div class="flex items-center justify-center gap-1.5">
                            <template x-for="(digit, index) in digits" :key="index">
                                <input
                                    type="text"
                                    inputmode="numeric"
                                    maxlength="6"
                                    autocomplete="one-time-code"
                                    class="w-9 h-10 rounded-lg border border-teal-200 bg-white text-center text-base font-semibold text-gray-800 outline-none focus:border-teal-600 focus:ring-1 focus:ring-teal-100"
                                    :data-otp-index="index"
                                    :value="digits[index]"
                                    @input="onDigitInput(index, $event)"
                                    @keydown="onDigitKeydown(index, $event)"
                                    x-init="if (index === 0 && mode === 'otp') { $nextTick(() => $el.focus()) }"
                                >
                            </template>
                        </div>
                        @error('otp')
                            <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    <button type="submit" class="w-full inline-flex items-center justify-center gap-2 rounded-lg px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90" style="background:linear-gradient(145deg,#14B8A6,#0F766E)">
                        Verify and continue
                    </button>
                </form>
            </section>
            <p class="mt-4 text-sm text-gray-500 text-center">
                <button type="button" class="font-semibold text-blue-600 hover:text-blue-500" @click="mode = 'login'">Back to sign in</button>
            </p>
        </div>
    </div>
</div>
@endsection
