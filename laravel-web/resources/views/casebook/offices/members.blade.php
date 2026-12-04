@extends('layouts.casebook', ['title' => 'Office members'])

@section('content')
@include('casebook.partials.frame-open')
<div class="bg-white text-gray-800">
    <div class="p-6 max-w-6xl">
        <x-back-link :href="route('offices.show', $office)" :label="$office->name" />
        <h1 class="text-2xl font-bold mt-2">Office members</h1>

        <div class="mt-8 border border-gray-200 rounded-xl overflow-hidden">
            @forelse ($members as $member)
                @php
                    $memberName = trim((string) $member['name']);
                    $memberLabel = $memberName !== '' ? $memberName.' ('.$member['email'].')' : $member['email'];
                    $memberLetter = strtoupper(substr($memberName !== '' ? $memberName : $member['email'], 0, 1));
                @endphp
                <div class="px-4 py-3 flex items-center gap-3 {{ $loop->last ? '' : 'border-b border-gray-200' }}">
                    @if ($memberPhoto = \App\Models\User::photoUrl($member['photo'] ?? null))
                        <img src="{{ $memberPhoto }}" alt="" style="width:2.5rem;height:2.5rem;border-radius:999px;object-fit:cover;flex-shrink:0">
                    @else
                        <span style="width:2.5rem;height:2.5rem;border-radius:999px;background:#F4F0FC;color:#6523ee;display:flex;align-items:center;justify-content:center;font-weight:700;flex-shrink:0">{{ $memberLetter }}</span>
                    @endif
                    <div>
                        <p class="text-sm font-semibold">{{ $memberLabel }}</p>
                        <p class="text-xs text-gray-500">{{ $member['role'] }}</p>
                    </div>
                </div>
            @empty
                <p class="px-4 py-3 text-sm text-gray-500">No members yet.</p>
            @endforelse
        </div>
    </div>
</div>
@include('casebook.partials.frame-close')
@endsection
