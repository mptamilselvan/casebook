@extends('layouts.casebook', ['title' => 'Office members'])

@section('content')
@include('casebook.partials.frame-open')
@php
    $fieldClass = 'w-full bg-white border border-teal-200 rounded-lg p-3 text-sm outline-none focus:border-teal-600';
    $currentUserId = (int) auth()->id();
@endphp
<div
    class="bg-white text-gray-800"
    x-data="{
        promoteOpen: false,
        promoteUserId: '',
        promoteName: '',
        promoteRole: '',
        openPromote(id, name, role) {
            this.promoteUserId = String(id);
            this.promoteName = name;
            this.promoteRole = role || '';
            this.promoteOpen = true;
        },
        closePromote() {
            this.promoteOpen = false;
            this.promoteUserId = '';
            this.promoteName = '';
            this.promoteRole = '';
        },
    }"
>
    <div class="p-6 max-w-6xl">
        <x-back-link :href="route('offices.show', $office)" :label="$office->name" />
        <h1 class="text-2xl font-bold mt-2">Office members</h1>

        @if (session('status'))
            <p class="mt-6 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm px-4 py-3">{{ session('status') }}</p>
        @endif

        <div class="mt-8 border border-gray-200 rounded-xl overflow-hidden">
            @forelse ($members as $member)
                @php
                    $memberName = trim((string) $member['name']);
                    $memberLabel = $memberName !== '' ? $memberName.' ('.$member['email'].')' : $member['email'];
                    $memberLetter = strtoupper(substr($memberName !== '' ? $memberName : $member['email'], 0, 1));
                    $memberId = (int) ($member['id'] ?? 0);
                    $memberRoleSlug = (string) ($member['joined_office_role'] ?? '');
                    $showPromote = $canPromote && $memberId > 0 && $memberId !== $currentUserId;
                @endphp
                <div class="px-4 py-3 flex items-center gap-3 {{ $loop->last ? '' : 'border-b border-gray-200' }}">
                    @if ($memberPhoto = \App\Models\User::photoUrl($member['photo'] ?? null))
                        <img src="{{ $memberPhoto }}" alt="" style="width:2.5rem;height:2.5rem;border-radius:999px;object-fit:cover;flex-shrink:0">
                    @else
                        <span style="width:2.5rem;height:2.5rem;border-radius:999px;background:#F4F0FC;color:#6523ee;display:flex;align-items:center;justify-content:center;font-weight:700;flex-shrink:0">{{ $memberLetter }}</span>
                    @endif
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold">{{ $memberLabel }}</p>
                        <p class="text-xs text-gray-500">{{ $member['role'] }}</p>
                    </div>
                    @if ($showPromote)
                        <div class="relative shrink-0" x-data="{ open: false }" @click.outside="open = false">
                            <button
                                type="button"
                                @click="open = !open"
                                class="p-1.5 rounded-md hover:bg-gray-100 text-gray-500"
                                aria-label="Member actions"
                            >
                                <x-icon name="ellipsis-vertical" class="w-5 h-5" />
                            </button>
                            <div
                                x-show="open"
                                x-cloak
                                class="absolute right-0 top-9 z-20 min-w-[9rem] rounded-md border border-gray-200 bg-white shadow-lg py-1"
                            >
                                <button
                                    type="button"
                                    class="w-full text-left px-3 py-2 text-sm font-semibold hover:bg-gray-50"
                                    style="color:#0F766E"
                                    @click="open = false; openPromote({{ $memberId }}, @js($memberLabel), @js($memberRoleSlug))"
                                >
                                    Promote
                                </button>
                            </div>
                        </div>
                    @endif
                </div>
            @empty
                <p class="px-4 py-3 text-sm text-gray-500">No members yet.</p>
            @endforelse
        </div>
    </div>

    <div
        x-show="promoteOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-4"
        style="background:rgba(0,0,0,.45)"
        @keydown.escape.window="closePromote()"
        @click.self="closePromote()"
    >
        <div class="bg-white rounded-2xl w-full max-w-md p-6 shadow-xl" @click.stop>
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="text-lg font-bold" style="color:#0F766E">Promote user</h2>
                    <p class="text-xs text-gray-500 mt-0.5" x-text="promoteName"></p>
                </div>
                <button type="button" @click="closePromote()" class="text-gray-500 p-1.5 rounded-md hover:bg-gray-100" aria-label="Close">
                    <x-icon name="x" class="w-5 h-5" />
                </button>
            </div>
            <form method="POST" action="{{ route('offices.promote', $office) }}" class="space-y-4">
                @csrf
                <input type="hidden" name="redirect_to" value="members">
                <input type="hidden" name="user_id" :value="promoteUserId">
                <div>
                    <label for="member-promote-role" class="block text-xs font-semibold mb-1" style="color:#0F766E">Role</label>
                    <select id="member-promote-role" name="role" required class="{{ $fieldClass }}" x-model="promoteRole">
                        <option value="">Select role</option>
                        @foreach ($promoteRoles as $slug => $label)
                            <option value="{{ $slug }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="w-full inline-flex items-center justify-center gap-2 rounded-lg px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90" style="background:linear-gradient(145deg,#14B8A6,#0F766E)">
                    <x-icon name="check" class="w-4 h-4" />
                    Promote
                </button>
            </form>
        </div>
    </div>
</div>
@include('casebook.partials.frame-close')
@endsection
