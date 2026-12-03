@extends('layouts.casebook', ['title' => 'Joining requests'])

@section('content')
@include('casebook.partials.frame-open')
<div class="bg-white text-gray-800">
    <div class="p-6 max-w-6xl">
        <x-back-link :href="route('offices.show', $office)" :label="$office->name" />
        <h1 class="text-2xl font-bold mt-2">Joining requests</h1>

        <div class="mt-8 border border-gray-200 rounded-xl overflow-hidden">
            @forelse ($requests as $email)
                <div class="px-4 py-3 {{ $loop->last ? '' : 'border-b border-gray-200' }}">
                    <p class="text-sm font-semibold">{{ $email }}</p>
                </div>
            @empty
                <p class="px-4 py-3 text-sm text-gray-500">No joining requests yet.</p>
            @endforelse
        </div>
    </div>
</div>
@include('casebook.partials.frame-close')
@endsection
