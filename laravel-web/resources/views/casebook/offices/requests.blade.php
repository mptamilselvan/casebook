@extends('layouts.casebook', ['title' => 'Joining requests'])

@section('content')
@include('casebook.partials.frame-open')
<div class="bg-white text-gray-800">
    <div class="p-6 max-w-6xl">
        <x-back-link :href="route('offices.show', $office)" :label="$office->name" />
        <h1 class="text-2xl font-bold mt-2">Joining requests</h1>

        <div class="mt-8 border border-gray-200 rounded-xl overflow-hidden">
            @forelse ($requests as $request)
                @php
                    $requestName = trim((string) ($request['name'] ?? ''));
                    $requestEmail = $request['email'] ?? '';
                    $requestLetter = strtoupper(substr($requestName !== '' ? $requestName : $requestEmail, 0, 1));
                @endphp
                <div class="px-4 py-3 flex items-center gap-3 {{ $loop->last ? '' : 'border-b border-gray-200' }}">
                    @if ($requestPhoto = \App\Models\User::photoUrl($request['photo'] ?? null))
                        <img src="{{ $requestPhoto }}" alt="" style="width:2.5rem;height:2.5rem;border-radius:999px;object-fit:cover;flex-shrink:0">
                    @else
                        <span style="width:2.5rem;height:2.5rem;border-radius:999px;background:#F4F0FC;color:#6523ee;display:flex;align-items:center;justify-content:center;font-weight:700;flex-shrink:0">{{ $requestLetter !== '' ? $requestLetter : '?' }}</span>
                    @endif
                    <div>
                        @if ($requestName !== '')
                            <p class="text-sm font-semibold">{{ $requestName }} ({{ $requestEmail }})</p>
                        @else
                            <p class="text-sm font-semibold">{{ $requestEmail }}</p>
                        @endif
                    </div>
                </div>
            @empty
                <p class="px-4 py-3 text-sm text-gray-500">No joining requests yet.</p>
            @endforelse
        </div>
    </div>
</div>
@include('casebook.partials.frame-close')
@endsection
