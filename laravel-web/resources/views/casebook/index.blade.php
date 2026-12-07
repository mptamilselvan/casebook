@extends('layouts.casebook')

@section('content')
@php
    $sideOne = $active ? $active->caseParties->where('side', 1)->values() : collect();
    $sideTwo = $active ? $active->caseParties->where('side', 2)->values() : collect();
    $inputClass = 'w-full bg-gray-50 dark:bg-[#16181D] border border-gray-300 dark:border-[#2A2D39] rounded-lg p-3 text-sm text-gray-800 dark:text-gray-200 outline-none focus:border-blue-500';
    $menuClass = 'bg-white dark:bg-[#1A1C23] border border-gray-200 dark:border-[#262833] rounded-md shadow-xl z-50 py-1';
    $menuItemClass = 'w-full text-left px-4 py-2 flex items-center gap-2 hover:bg-gray-100 dark:hover:bg-[#20222B]';
    $oldOfficeIds = collect(old('office_id', []))->map(fn ($id) => (int) $id)->filter()->values()->all();
    $alpine = [
        'tab' => $tab,
        'today' => $today,
        'locations' => $locations,
        'offices' => $offices->map(fn ($office) => [
            'id' => $office->id,
            'name' => $office->name,
            'city' => $office->city,
            'address' => $office->address,
            'label' => filled($office->city) ? $office->name.' ('.$office->city.')' : $office->name,
        ])->values(),
        'shareOffices' => $shareOffices->map(fn ($office) => [
            'id' => $office->id,
            'name' => $office->name,
            'city' => $office->city,
            'address' => $office->address,
            'label' => collect([$office->name, $office->city, $office->address])->filter()->implode(' · '),
        ])->values(),
        'caseTypes' => $caseTypes->map(fn ($type) => [
            'id' => $type->id,
            'label' => $type->label(),
            'court_type' => $type->court_type,
        ])->values(),
        'modal' => session('modal'),
        'modalStep' => (int) session('modal_step', 1),
        'templateId' => $activeTemplate?->id,
        'edit' => session('edit_case'),
        'eventHaystacks' => $active && $can['TIMELINE']['view'] ? $active->events->map(fn ($event) => strtolower($event->title.' '.$event->description))->values() : [],
        'documentHaystacks' => $active && $can['DOCUMENT']['view'] ? $active->documents->map(fn ($document) => strtolower($document->name.' '.$document->folder))->values() : [],
        'event' => session('modal') === 'event' ? [
            'id' => old('event_id', ''),
            'date' => old('event_date', $today),
            'title' => old('title', ''),
            'description' => old('description', ''),
            'isHearing' => (bool) old('is_hearing'),
            'fileLabel' => 'No file',
        ] : null,
        'old' => [
            'state' => old('state', ''),
            'district' => old('district', ''),
            'area' => old('area', ''),
            'court' => old('court', ''),
            'case_number' => old('case_number', ''),
            'case_year' => old('case_year', now()->year),
            'case_type_id' => old('case_type_id', ''),
            'case_type_other' => old('case_type_other', ''),
            'court_type' => old('court_type', ''),
            'office_ids' => $oldOfficeIds,
            'p1' => old('party1_role', $active?->party1_role ?? 'Petitioner'),
            'p2' => old('party2_role', $active?->party2_role ?? 'Respondent'),
            'petitioners' => array_values(is_array(old('petitioners')) ? old('petitioners') : ['']),
            'respondents' => array_values(is_array(old('respondents')) ? old('respondents') : ['']),
            'counsel' => array_values(is_array(old('counsel')) ? old('counsel') : []),
            'doc_name' => session('modal') === 'document' ? old('name', '') : '',
            'doc_folder' => session('modal') === 'document' ? old('folder', 'Pleadings') : 'Pleadings',
            'template_title' => session('modal') === 'template' ? old('title', '') : '',
        ],
        'shareOpen' => (bool) session('share_case'),
        'requiresJoinedOffice' => \App\Enums\CaseMode::current() === \App\Enums\CaseMode::Office,
        'joinedOfficeId' => auth()->user()?->joined_office_id,
        'shareOfficeIds' => session('share_case') ? $oldOfficeIds : ($active ? $active->officeIds() : []),
        'side1Parties' => $sideOne
            ->filter(fn ($party) => filled(trim((string) $party->name)))
            ->map(fn ($party) => [
                'name' => (string) $party->name,
                'phone' => (string) ($party->phone ?? ''),
            ])->values()->all(),
        'side2Parties' => $sideTwo
            ->filter(fn ($party) => filled(trim((string) $party->name)))
            ->map(fn ($party) => [
                'name' => (string) $party->name,
                'phone' => (string) ($party->phone ?? ''),
            ])->values()->all(),
    ];
@endphp

<div x-data="casebookPage(@js($alpine))" x-init="const params = new URLSearchParams(window.location.search); if (params.get('new') === '1' && @js($can['CASE']['create'])) openNewCase(); if (params.get('settings') === '1') settingsOpen = true" @click="topMenuOpen = false; centerMenuOpen = false; notificationsOpen = false; sidebarMenu = null; eventMenu = null" class="flex h-screen w-full bg-white text-gray-800 font-sans overflow-hidden">
    @include('casebook.partials.sidebar')
    @include('casebook.partials.main')
    @include('casebook.partials.modals')

    @if (session('status'))
        <div x-data x-init="setTimeout(() => $el.remove(), 2400)" class="fixed bottom-4 right-4 z-50 bg-emerald-600 text-white px-4 py-2 rounded-lg shadow-lg text-sm">
            {{ session('status') }}
        </div>
    @endif
</div>
@endsection
