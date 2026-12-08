@extends('layouts.casebook', ['title' => 'Approve clone'])

@section('content')
@include('casebook.partials.frame-open')
<div class="bg-white text-gray-800">
    <div class="p-6 max-w-xl">
        <h1 class="text-2xl font-bold">Approve case clone</h1>
        <p class="mt-4 text-sm text-gray-600">{{ $error ?? 'Unable to approve this clone request.' }}</p>
    </div>
</div>
@include('casebook.partials.frame-close')
@endsection
