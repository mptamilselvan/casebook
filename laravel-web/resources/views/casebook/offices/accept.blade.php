@extends('layouts.casebook', ['title' => 'Join office'])

@section('content')
<div class="bg-white text-gray-800">
    <div class="p-6 max-w-xl">
        <h1 class="text-2xl font-bold">Join {{ $office->name }}</h1>
        <p class="mt-4 text-sm text-gray-500">This invitation was sent to {{ $email }}. Sign in with that email, then open the invitation again.</p>
        <a href="{{ route('login') }}" class="inline-block mt-6 bg-blue-600 hover:bg-blue-500 text-white rounded-lg px-4 py-2.5 text-sm font-semibold">Sign in</a>
    </div>
</div>
@endsection
