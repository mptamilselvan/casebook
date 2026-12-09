@extends('layouts.casebook', ['title' => 'Approve clone'])

@section('content')
@include('casebook.partials.frame-open')
<div class="bg-white text-gray-800">
    <div class="p-6 max-w-xl">
        <h1 class="text-2xl font-bold">Approve case clone</h1>

        @if (! empty($error))
            <p class="mt-4 text-sm text-red-500">{{ $error }}</p>
        @elseif (! empty($alreadyApproved))
            <p class="mt-4 text-sm text-gray-600">This clone request was already approved.</p>
            <a href="{{ route('cases.index', ['filter' => 'All']) }}" class="inline-block mt-6 bg-blue-600 hover:bg-blue-500 text-white rounded-lg px-4 py-2.5 text-sm font-semibold">Back to cases</a>
        @elseif (! empty($wrongUser))
            <p class="mt-4 text-sm text-gray-600">Sign in as the case creator to approve this clone request.</p>
            <a href="{{ route('login') }}" class="inline-block mt-6 bg-blue-600 hover:bg-blue-500 text-white rounded-lg px-4 py-2.5 text-sm font-semibold">Sign in</a>
        @else
            <p class="mt-4 text-sm text-gray-600">
                {{ $requesterName }} asked to clone
                <span class="font-semibold">{{ $caseTitle }}</span>
                into their office. Approving copies the case details and documents for them.
            </p>
            @if (filled($caseUniqueId))
                <p class="mt-2 text-sm font-semibold break-all text-gray-500">{{ $caseUniqueId }}</p>
            @endif
            <form method="POST" action="{{ route('cases.approveClonePost', $invite) }}" class="mt-6">
                @csrf
                <button type="submit" class="bg-blue-600 hover:bg-blue-500 text-white rounded-lg px-4 py-2.5 text-sm font-semibold">Approve</button>
            </form>
        @endif
    </div>
</div>
@include('casebook.partials.frame-close')
@endsection
