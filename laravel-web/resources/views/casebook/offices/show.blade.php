@extends('layouts.casebook', ['title' => $office->name])

@section('content')
@include('casebook.partials.frame-open')
<div class="bg-white text-gray-800" x-data="{ joinOpen: @js((bool) session('join_open') || $errors->has('email')) }">
    <div class="p-6 max-w-6xl">
        <x-back-link :href="route('offices.index')" label="Offices" />
        <div class="flex items-start justify-between gap-3 mt-2">
            <div class="min-w-0">
                <h1 class="text-2xl font-bold">{{ $office->name }}</h1>
                @if (filled($office->office_unique_id))
                    <p class="mt-2 text-sm font-semibold text-gray-500 break-all">{{ $office->office_unique_id }}</p>
                @endif
                @if (filled($office->city) || filled($office->address))
                    <p class="mt-1 text-sm text-gray-500">{{ collect([$office->city, $office->address])->filter()->implode(', ') }}</p>
                @endif
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('offices.edit', $office) }}" class="text-sm font-semibold px-3 py-1.5 rounded-md hover:bg-gray-100" style="color:#0F766E">Edit</a>
                <button type="button" @click="joinOpen = true" class="flex items-center gap-1 px-2 py-1.5 rounded-md border border-gray-300 text-sm font-semibold">
                    <x-icon name="users" class="w-4 h-4" />
                    Join office
                </button>
            </div>
        </div>

        @if (session('status'))
            <p class="mt-6 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm px-4 py-3">{{ session('status') }}</p>
        @endif

        <div class="mt-6" style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:1rem">
            <div class="rounded-2xl border border-gray-200 bg-white p-6">
                <p class="text-sm text-gray-500">Total cases</p>
                <p class="text-3xl font-bold mt-2">{{ $caseCount }}</p>
            </div>
            <div class="rounded-2xl border border-gray-200 bg-white p-6">
                <p class="text-sm text-gray-500">Total members</p>
                <p class="text-3xl font-bold mt-2">{{ $memberCount }}</p>
            </div>
        </div>

    </div>

    <div id="office-join-popup" x-show="joinOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" style="background:rgba(0,0,0,.45)" @click.self="joinOpen = false">
        <div class="bg-white rounded-2xl w-full max-w-lg p-6 shadow-xl" @click.stop>
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-bold">Join office</h2>
                <button type="button" @click="joinOpen = false" class="text-gray-500 p-1.5 rounded-md hover:bg-gray-100" aria-label="Close">
                    <x-icon name="x" class="w-5 h-5" />
                </button>
            </div>
            <form method="POST" action="{{ route('offices.join', $office) }}" class="space-y-3">
                @csrf
                <div>
                    <label for="office-join-email" class="block text-xs font-semibold text-gray-500 mb-1">Email</label>
                    <input id="office-join-email" name="email" type="email" value="{{ old('email') }}" required class="w-full bg-white border border-gray-300 rounded-lg p-3 text-sm">
                </div>
                @error('email')
                    <p class="text-sm text-red-500">{{ $message }}</p>
                @enderror
                <button type="submit" class="w-full bg-blue-600 hover:bg-blue-500 text-white rounded-lg py-2.5 text-sm font-semibold">Join</button>
            </form>
        </div>
    </div>
</div>
@include('casebook.partials.frame-close')
@endsection
