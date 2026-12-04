@extends('layouts.casebook', ['title' => 'Approve share'])

@section('content')
<div class="bg-white text-gray-800">
    <div class="p-6 max-w-xl">
        <h1 class="text-2xl font-bold">Approve shared case</h1>
        <p class="mt-4 text-sm text-gray-500">This share was sent to {{ $email }}. Sign in with that email, then open the approve link again.</p>
        @if (filled($caseFile->case_unique_id))
            <p class="mt-4 text-sm font-semibold break-all">{{ $caseFile->case_unique_id }}</p>
        @endif
        <a href="{{ route('login') }}" class="inline-block mt-6 bg-blue-600 hover:bg-blue-500 text-white rounded-lg px-4 py-2.5 text-sm font-semibold">Sign in</a>
    </div>
</div>
@endsection
