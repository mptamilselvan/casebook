@extends('layouts.casebook', ['title' => 'Offices'])

@section('content')
@include('casebook.partials.frame-open')
<div class="bg-white text-gray-800">
    <div class="p-6 max-w-3xl">
        <div class="flex items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <img src="{{ asset('images/casebook-logo.png') }}" alt="" class="w-9 h-9 object-contain">
                <h1 class="text-2xl font-bold">Offices</h1>
            </div>
            <a href="{{ route('offices.create') }}" class="flex items-center gap-1 px-2 py-1.5 rounded-md bg-blue-600 hover:bg-blue-500 text-white text-sm font-semibold">
                <x-icon name="plus" class="w-4 h-4" />
                Create office
            </a>
        </div>

        @if (session('status'))
            <p class="mt-6 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm px-4 py-3">{{ session('status') }}</p>
        @endif

        @if ($offices->isEmpty())
            <p class="mt-8 text-sm text-gray-500">No offices yet.</p>
        @else
            <div class="mt-8 border border-gray-200 rounded-xl overflow-hidden">
                @foreach ($offices as $office)
                    <div class="flex items-center gap-3 px-4 py-3 {{ $loop->last ? '' : 'border-b border-gray-200' }}">
                        <a href="{{ route('offices.show', $office) }}" class="min-w-0 flex-1">
                            <p class="text-sm font-semibold">{{ $office->name }}</p>
                            @if (filled($office->office_unique_id))
                                <p class="text-xs font-semibold text-gray-500 mt-0.5 break-all">{{ $office->office_unique_id }}</p>
                            @endif
                            @if (filled($office->city) || filled($office->address))
                                <p class="text-xs text-gray-500 mt-0.5">{{ collect([$office->city, $office->address])->filter()->implode(', ') }}</p>
                            @endif
                        </a>
                        <a href="{{ route('offices.edit', $office) }}" class="text-sm font-semibold px-3 py-1.5 rounded-md hover:bg-gray-100" style="color:#0F766E">Edit</a>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
@include('casebook.partials.frame-close')
@endsection
