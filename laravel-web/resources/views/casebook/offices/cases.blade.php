@extends('layouts.casebook', ['title' => 'Office cases'])

@section('content')
@include('casebook.partials.frame-open')
<div class="bg-white text-gray-800">
    <div class="p-6 max-w-6xl">
        <x-back-link :href="route('offices.show', $office)" :label="$office->name" />
        <h1 class="text-2xl font-bold mt-2">Office cases</h1>
        @if (session('status'))
            <p class="mt-6 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm px-4 py-3">{{ session('status') }}</p>
        @endif

        <div class="mt-8 border border-gray-200 rounded-xl overflow-hidden">
            @forelse ($cases as $case)
                <a href="{{ route('cases.index', ['case' => $case['id']]) }}" class="flex items-center gap-3 px-4 py-3 {{ $loop->last ? '' : 'border-b border-gray-200' }} hover:bg-gray-100">
                    <x-icon name="scale" class="w-5 h-5 text-blue-500 shrink-0" />
                    <div class="min-w-0">
                        <p class="text-sm font-bold truncate leading-5">
                            @if (! empty($case['case_type']['code']))
                                <span class="font-semibold text-gray-500">{{ $case['case_type']['code'] }}</span>
                            @endif{{ $case['title'] ?: 'Case' }}
                        </p>
                        @if (filled($case['court']))
                            <p class="text-xs text-gray-500 mt-1 truncate">{{ $case['court'] }}</p>
                        @endif
                    </div>
                </a>
            @empty
                <p class="px-4 py-3 text-sm text-gray-500">No cases yet.</p>
            @endforelse
        </div>
    </div>
</div>
@include('casebook.partials.frame-close')
@endsection
