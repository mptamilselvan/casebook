<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\EmailLogin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfileController extends Controller
{
    public function photo(string $file): StreamedResponse
    {
        $path = 'profiles/'.basename($file);
        abort_unless(Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path);
    }

    public function edit(): View
    {
        return view('casebook.profile', [
            'account' => $this->user(),
        ]);
    }

    public function update(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'mobile' => ['nullable', 'string', 'max:20'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:2048'],
            'password' => ['nullable', 'string', 'min:8', 'max:100'],
        ], [
            'photo.max' => 'The photo must be 2 MB or smaller.',
            'photo.image' => 'The photo must be an image.',
            'password.min' => EmailLogin::PASSWORD_MESSAGES['password.min'],
        ]);

        $user = $request->user();
        $user->name = $validated['name'];
        $mobile = trim((string) ($validated['mobile'] ?? ''));
        $user->mobile = $mobile === '' ? null : $mobile;

        if ($request->hasFile('photo')) {
            $this->deleteStoredPhoto($user->photo);
            $path = $request->file('photo')->store('profiles', 'public');
            $user->photo = User::photoUrl('/storage/'.$path);
        }

        $password = (string) ($validated['password'] ?? '');
        if ($password !== '') {
            $user->password = Hash::make($password);
        }

        $user->save();

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'Profile saved.',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'mobile' => $user->mobile,
                    'photo' => User::photoUrl($user->photo),
                ],
            ]);
        }

        return redirect()->route('profile.edit')->with('status', 'Profile saved.');
    }

    private function deleteStoredPhoto(?string $url): void
    {
        $path = parse_url((string) $url, PHP_URL_PATH) ?: '';
        $marker = '/storage/profiles/';
        $position = strpos($path, $marker);

        if ($position === false) {
            return;
        }

        Storage::disk('public')->delete(ltrim(substr($path, $position + strlen('/storage/')), '/'));
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
};
