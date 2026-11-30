@extends('admin.layout', ['title' => 'Settings'])

@section('admin')
<div>
    <h2 class="text-2xl font-bold">Settings</h2>
    <p class="mt-1 text-sm text-gray-500">Cases currently use {{ $storageUsed }}. Leave the limit empty for no maximum.</p>
</div>

@if (session('status'))
    <p class="mt-4 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm px-4 py-3">{{ session('status') }}</p>
@endif

<form method="POST" action="{{ route('admin.settings.update') }}" class="mt-6 max-w-md border border-gray-200 rounded-2xl p-5">
    @csrf
    @method('PUT')
    <label class="block text-xs font-semibold text-gray-500" for="max-storage-gb">Maximum storage (GB)</label>
    <input id="max-storage-gb" type="number" min="0" max="1000000" name="max_storage_gb" value="{{ old('max_storage_gb', $maxStorageGb) }}" class="mt-1 w-full bg-white border border-gray-300 rounded-lg p-3 text-sm outline-none focus:border-blue-500">
    @error('max_storage_gb')
        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
    @enderror
    <button type="submit" class="mt-4 bg-blue-600 hover:bg-blue-500 text-white rounded-lg px-4 py-2.5 text-sm font-semibold">Save</button>
</form>
@endsection
