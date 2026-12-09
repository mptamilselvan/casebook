@extends('layouts.casebook', ['title' => 'Update profile'])

@section('content')
@include('casebook.partials.frame-open')
@php
    $profileInput = 'w-full bg-white border border-gray-300 rounded-lg p-3 text-sm';
    $profileName = trim((string) $account->name);
    $profileLetter = strtoupper(substr($profileName !== '' ? $profileName : $account->email, 0, 1));
@endphp
<div class="bg-white text-gray-800">
    <div class="p-6 max-w-xl">
        <x-back-link :href="route('cases.index')" label="Cases" />
        <h1 class="text-2xl font-bold mt-2">Update profile</h1>

        <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="mt-8 space-y-4">
            @csrf
            <div>
                <label for="profile-photo" class="block text-xs font-semibold text-gray-500 mb-2">Photo</label>
                <div class="flex items-center gap-4">
                    @php $profilePhoto = \App\Models\User::photoUrl($account->photo); @endphp
                    <span style="position:relative;width:6rem;height:6rem;border-radius:999px;overflow:hidden;background:#F4F0FC;color:#6523ee;display:flex;align-items:center;justify-content:center;font-size:1.75rem;font-weight:700;flex-shrink:0">
                        <img id="profile-photo-preview" src="{{ $profilePhoto }}" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;{{ $profilePhoto ? '' : 'display:none' }}">
                        <span id="profile-photo-letter" style="{{ $profilePhoto ? 'display:none' : '' }}">{{ $profileLetter }}</span>
                    </span>
                    <input id="profile-photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="text-sm">
                </div>
                <p class="text-xs text-gray-500 mt-2">Maximum 2 MB.</p>
            </div>
            <div>
                <label for="profile-name" class="block text-xs font-semibold text-gray-500 mb-1">Name</label>
                <input id="profile-name" name="name" type="text" value="{{ old('name', $account->name) }}" required class="{{ $profileInput }}">
            </div>
            <div>
                <label for="profile-mobile" class="block text-xs font-semibold text-gray-500 mb-1">Mobile</label>
                <input id="profile-mobile" name="mobile" type="text" value="{{ old('mobile', $account->mobile) }}" maxlength="20" class="{{ $profileInput }}">
            </div>
            <div>
                <label for="profile-password" class="block text-xs font-semibold text-gray-500 mb-1">New password</label>
                <input id="profile-password" name="password" type="password" minlength="8" autocomplete="new-password" class="{{ $profileInput }}" placeholder="Leave blank to keep current password">
                @error('password')
                    <p class="mt-1 text-sm text-red-500">{{ $message }}</p>
                @enderror
            </div>
            @if ($errors->any())
                <p class="text-sm text-red-500">{{ $errors->first() }}</p>
            @endif
            @if (session('status'))
                <p class="text-sm font-semibold" style="color:#6523ee">{{ session('status') }}</p>
            @endif
            <button type="submit" class="bg-blue-600 hover:bg-blue-500 text-white rounded-lg px-4 py-2.5 text-sm font-semibold">Save</button>
        </form>
    </div>
</div>
<script>
    document.getElementById('profile-photo').addEventListener('change', function () {
        const file = this.files && this.files[0];
        const preview = document.getElementById('profile-photo-preview');
        const letter = document.getElementById('profile-photo-letter');
        if (!file) {
            return;
        }
        if (file.size > 2 * 1024 * 1024) {
            this.value = '';
            window.alert('The photo must be 2 MB or smaller.');
            return;
        }
        preview.src = URL.createObjectURL(file);
        preview.style.display = 'block';
        letter.style.display = 'none';
    });
</script>
@include('casebook.partials.frame-close')
@endsection
