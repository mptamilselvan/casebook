@extends('layouts.casebook', ['title' => 'Approve join'])

@section('content')
@include('casebook.partials.frame-open')
<div class="bg-white text-gray-800">
    <div class="p-6 max-w-xl">
        <h1 class="text-2xl font-bold">Approve office join</h1>
        <p class="mt-4 text-sm text-gray-600">Sign in as {{ $email ?: 'the admin' }} to approve {{ $requester->name }} for {{ $office->name }}.</p>
        @if (filled($office->office_unique_id))
            <p class="mt-2 text-sm font-semibold break-all">{{ $office->office_unique_id }}</p>
        @endif
    </div>
</div>
@include('casebook.partials.frame-close')
@endsection
