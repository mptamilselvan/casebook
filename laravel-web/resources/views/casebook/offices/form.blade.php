@extends('layouts.casebook', ['title' => $office ? 'Edit office' : 'Create office'])

@section('content')
@include('casebook.partials.frame-open')
@php
    $officeInput = 'w-full bg-white border border-gray-300 rounded-lg p-3 text-sm';
@endphp
<div class="bg-white text-gray-800">
    <div class="p-6 max-w-xl">
        @php
            $canOpenOffice = $office
                && (
                    (int) auth()->user()?->joined_office_id === (int) $office->id
                    || (int) auth()->user()?->id === (int) $office->owner_id
                );
        @endphp
        <x-back-link
            :href="$canOpenOffice ? route('offices.show', $office) : route('offices.index')"
            :label="$canOpenOffice ? $office->name : 'Offices'"
        />
        <h1 class="text-2xl font-bold mt-2">{{ $office ? 'Edit office' : 'Create office' }}</h1>

        <form method="POST" action="{{ $office ? route('offices.update', $office) : route('offices.store') }}" class="mt-8 space-y-3">
            @csrf
            @if ($office)
                @method('PUT')
            @endif
            @if ($office && filled($office->office_unique_id))
                <div>
                    <label class="block text-xs font-semibold text-gray-500 mb-1">Office unique id</label>
                    <p class="w-full bg-gray-50 border border-gray-200 rounded-lg p-3 text-sm font-semibold break-all">{{ $office->office_unique_id }}</p>
                </div>
            @endif
            <div>
                <label for="office-name" class="block text-xs font-semibold text-gray-500 mb-1">Office name</label>
                <input id="office-name" name="name" type="text" value="{{ old('name', $office->name ?? '') }}" required class="{{ $officeInput }}">
            </div>
            <div>
                <label for="office-city" class="block text-xs font-semibold text-gray-500 mb-1">City</label>
                <input id="office-city" name="city" type="text" value="{{ old('city', $office->city ?? '') }}" class="{{ $officeInput }}">
            </div>
            <div>
                <label for="office-address" class="block text-xs font-semibold text-gray-500 mb-1">Address</label>
                <input id="office-address" name="address" type="text" value="{{ old('address', $office->address ?? '') }}" class="{{ $officeInput }}">
            </div>
            @if ($errors->any())
                <p class="text-sm text-red-500">{{ $errors->first() }}</p>
            @endif
            <button type="submit" class="bg-blue-600 hover:bg-blue-500 text-white rounded-lg px-4 py-2.5 text-sm font-semibold">Save</button>
        </form>
    </div>
</div>
@include('casebook.partials.frame-close')
@endsection
