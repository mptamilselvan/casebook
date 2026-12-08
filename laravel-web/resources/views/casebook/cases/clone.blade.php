@extends('layouts.casebook', ['title' => 'Clone case'])

@section('content')
@include('casebook.partials.frame-open')
@php
    $inputClass = 'w-full bg-white border border-gray-300 rounded-lg p-3 text-sm';
@endphp
<div class="bg-white text-gray-800">
    <div class="p-6 max-w-xl">
        <x-back-link :href="route('cases.index')" label="Cases" />
        <h1 class="text-2xl font-bold mt-2">Clone case</h1>
        <p class="mt-2 text-sm text-gray-500">Enter a case unique id to request approval from the case creator. After approval, the case and documents are copied to your joined office.</p>

        @if (session('status'))
            <p class="mt-6 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm px-4 py-3">{{ session('status') }}</p>
        @endif

        <form method="POST" action="{{ route('cases.clone.store') }}" class="mt-8 space-y-3">
            @csrf
            <div>
                <label for="case-unique-id" class="block text-xs font-semibold text-gray-500 mb-1">Case unique id</label>
                <input
                    id="case-unique-id"
                    name="case_unique_id"
                    type="text"
                    value="{{ old('case_unique_id') }}"
                    required
                    autocomplete="off"
                    class="{{ $inputClass }}"
                    placeholder="Enter case unique id"
                >
            </div>
            @if ($errors->any())
                <p class="text-sm text-red-500">{{ $errors->first() }}</p>
            @endif
            <button type="submit" class="bg-blue-600 hover:bg-blue-500 text-white rounded-lg px-4 py-2.5 text-sm font-semibold">Send approval</button>
        </form>
    </div>
</div>
@include('casebook.partials.frame-close')
@endsection
