@extends('layouts.casebook', ['title' => 'Offices'])

@section('content')
@include('casebook.partials.frame-open')
<div
    class="bg-white text-gray-800"
    x-data="{
        joinOfficeOpen: @js((bool) session('join_office_open') || $errors->has('office_unique_id') || $errors->has('email')),
        searchOffices: '',
        matchesOffice(haystack) {
            const query = this.searchOffices.trim().toLowerCase();
            return query === '' || String(haystack || '').toLowerCase().includes(query);
        },
        hasVisibleOffices() {
            return Array.from(this.$root.querySelectorAll('[data-office-row]')).some((row) => this.matchesOffice(row.dataset.hay));
        },
    }"
>
    <div class="p-6 max-w-3xl">
        <div class="flex items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <img src="{{ asset('images/casebook-logo.png') }}" alt="" class="w-9 h-9 object-contain">
                <h1 class="text-2xl font-bold">Offices</h1>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" @click="joinOfficeOpen = true" class="flex items-center gap-1 px-2 py-1.5 rounded-md text-white text-sm font-semibold hover:opacity-90" style="background:#0F766E">
                    <x-icon name="plus" class="w-4 h-4" />
                    Join office
                </button>
                <a href="{{ route('offices.create') }}" class="flex items-center gap-1 px-2 py-1.5 rounded-md bg-blue-600 hover:bg-blue-500 text-white text-sm font-semibold">
                    <x-icon name="plus" class="w-4 h-4" />
                    Create office
                </a>
            </div>
        </div>

        @if (session('status'))
            <p class="mt-6 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm px-4 py-3">{{ session('status') }}</p>
        @endif

        @if ($offices->isEmpty())
            <p class="mt-8 text-sm text-gray-500">No offices yet.</p>
        @else
            <div class="mt-6 relative max-w-xl">
                <x-icon name="search" class="w-4 h-4 absolute left-3 top-2.5 text-gray-500" />
                <input
                    type="text"
                    x-model="searchOffices"
                    placeholder="Search by name, city, or address..."
                    class="w-full bg-white border border-gray-300 rounded-md py-1.5 pl-9 pr-3 text-sm outline-none focus:border-blue-500"
                >
            </div>
            <div class="mt-4 border border-gray-200 rounded-xl overflow-hidden">
                @foreach ($offices as $office)
                    @php
                        $viewer = auth()->user();
                        $isJoined = (int) $viewer?->joined_office_id === (int) $office->id;
                        $isOwner = (int) $viewer?->id === (int) $office->owner_id;
                        $canOpen = $isJoined || $isOwner;
                        $joinPending = ! $isJoined
                            && $viewer
                            && $office->isListedMember($viewer)
                            && ! $office->hasMember($viewer);
                        $haystack = strtolower(collect([
                            $office->name,
                            $office->city,
                            $office->address,
                            $office->office_unique_id,
                        ])->filter()->implode(' '));
                    @endphp
                    <div
                        data-office-row
                        data-hay="{{ $haystack }}"
                        x-show="matchesOffice($el.dataset.hay)"
                        class="flex items-center gap-3 px-4 py-3 {{ $loop->last ? '' : 'border-b border-gray-200' }}"
                    >
                        <x-icon name="building" class="w-5 h-5 text-blue-500 shrink-0" />
                        @if ($canOpen)
                            <a href="{{ route('offices.show', $office) }}" class="min-w-0 flex-1">
                                <p class="text-sm font-semibold">{{ $office->name }}</p>
                                @if ($isJoined)
                                    <p class="text-xs font-semibold mt-0.5" style="color:#0F766E">You joined this office</p>
                                @elseif ($joinPending)
                                    <p class="text-xs font-semibold mt-0.5 text-amber-700">Join request sent</p>
                                @endif
                                @if (filled($office->office_unique_id))
                                    <p class="text-xs font-semibold text-gray-500 mt-0.5 break-all">{{ $office->office_unique_id }}</p>
                                @endif
                                @if (filled($office->city) || filled($office->address))
                                    <p class="text-xs text-gray-500 mt-0.5">{{ collect([$office->city, $office->address])->filter()->implode(', ') }}</p>
                                @endif
                            </a>
                        @else
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold">{{ $office->name }}</p>
                                @if ($joinPending)
                                    <p class="text-xs font-semibold mt-0.5 text-amber-700">Join request sent</p>
                                @endif
                                @if (filled($office->office_unique_id))
                                    <p class="text-xs font-semibold text-gray-500 mt-0.5 break-all">{{ $office->office_unique_id }}</p>
                                @endif
                                @if (filled($office->city) || filled($office->address))
                                    <p class="text-xs text-gray-500 mt-0.5">{{ collect([$office->city, $office->address])->filter()->implode(', ') }}</p>
                                @endif
                            </div>
                        @endif
                        @if ($isJoined)
                            <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-white shadow-sm" style="background:linear-gradient(145deg,#14B8A6,#0F766E)" title="You joined this office" aria-label="You joined this office">
                                <x-icon name="check" class="w-5 h-5" stroke-width="2.75" />
                            </span>
                        @elseif (filled($office->office_unique_id))
                            <form method="POST" action="{{ route('offices.requestJoin') }}" class="shrink-0">
                                @csrf
                                <input type="hidden" name="email" value="{{ $viewer->email }}">
                                <input type="hidden" name="office_unique_id" value="{{ $office->office_unique_id }}">
                                @if ($joinPending)
                                    <button type="submit" class="inline-flex items-center gap-1 text-sm font-semibold px-3 py-1.5 rounded-md text-white hover:opacity-90" style="background:#D97706">
                                        Resend
                                    </button>
                                @else
                                    <button type="submit" class="inline-flex items-center gap-1 text-sm font-semibold px-3 py-1.5 rounded-md text-white hover:opacity-90" style="background:#0F766E">
                                        <x-icon name="plus" class="w-4 h-4" />
                                        Join office
                                    </button>
                                @endif
                            </form>
                        @endif
                        @if ($office->belongsToAccount($viewer))
                            <a href="{{ route('offices.edit', $office) }}" class="text-sm font-semibold px-3 py-1.5 rounded-md hover:bg-gray-100" style="color:#0F766E">Edit</a>
                        @endif
                    </div>
                @endforeach
            </div>
            <p x-show="searchOffices.trim() !== '' && !hasVisibleOffices()" x-cloak class="mt-4 text-sm text-gray-500">No offices match your search.</p>
        @endif
    </div>

    <div x-show="joinOfficeOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" style="background:rgba(0,0,0,.45)" @click.self="joinOfficeOpen = false">
        <div class="bg-white rounded-2xl w-full max-w-lg p-6 shadow-xl" @click.stop>
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-bold">Join office</h2>
                <button type="button" @click="joinOfficeOpen = false" class="text-gray-500 p-1.5 rounded-md hover:bg-gray-100" aria-label="Close">
                    <x-icon name="x" class="w-5 h-5" />
                </button>
            </div>
            <form method="POST" action="{{ route('offices.requestJoin') }}" class="space-y-3">
                @csrf
                <div>
                    <label for="join-office-email" class="block text-xs font-semibold text-gray-500 mb-1">Email</label>
                    <input id="join-office-email" name="email" type="email" value="{{ old('email', auth()->user()->email) }}" required readonly class="w-full bg-gray-50 border border-gray-300 rounded-lg p-3 text-sm">
                </div>
                <div>
                    <label for="join-office-unique-id" class="block text-xs font-semibold text-gray-500 mb-1">Office unique id</label>
                    <input id="join-office-unique-id" name="office_unique_id" type="text" value="{{ old('office_unique_id') }}" required placeholder="e.g. AB12CD34EF" class="w-full bg-white border border-gray-300 rounded-lg p-3 text-sm outline-none focus:border-blue-500">
                </div>
                @error('email')
                    <p class="text-sm text-red-500">{{ $message }}</p>
                @enderror
                @error('office_unique_id')
                    <p class="text-sm text-red-500">{{ $message }}</p>
                @enderror
                <button type="submit" class="w-full bg-blue-600 hover:bg-blue-500 text-white rounded-lg py-2.5 text-sm font-semibold">Send</button>
            </form>
        </div>
    </div>
</div>
@include('casebook.partials.frame-close')
@endsection
