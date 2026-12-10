<?php

namespace App\Support;

use App\Mail\VerifyOtp;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EmailLogin
{
    public const RULES = ['required', 'regex:/^[^@\s]+@[^@\s]+\.[^@\s]+$/', 'email', 'max:255'];

    public const MESSAGES = [
        'email.regex' => 'Enter an email with a dot after the @.',
    ];

    public const PASSWORD_RULES = ['required', 'string', 'min:8', 'max:100', 'confirmed'];

    public const PASSWORD_MESSAGES = [
        'password.min' => 'Password must be at least 8 characters.',
        'password.confirmed' => 'Password confirmation does not match.',
    ];

    /**
     * @return array{user: User, needs_otp: bool}
     */
    public static function attempt(string $email, string $password): array
    {
        $email = Str::lower(trim($email));
        $user = User::query()->where('email', $email)->first();

        if ($user === null || ! Hash::check($password, (string) $user->getAuthPassword())) {
            throw ValidationException::withMessages([
                'email' => 'These credentials do not match our records.',
            ]);
        }

        if (! $user->is_enabled) {
            throw ValidationException::withMessages([
                'email' => 'This account is disabled.',
            ]);
        }

        if ($user->isSuperAdmin()) {
            throw ValidationException::withMessages([
                'email' => 'Superadmin accounts sign in from the admin page.',
            ]);
        }

        if (! $user->hasVerifiedEmail()) {
            self::sendOtp($user);

            return ['user' => $user, 'needs_otp' => true];
        }

        return ['user' => $user, 'needs_otp' => false];
    }

    /**
     * @return array{user: User, otp_sent: true}
     */
    public static function register(string $email, string $password): array
    {
        $email = Str::lower(trim($email));
        $user = User::query()->where('email', $email)->first();

        if ($user && $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages([
                'email' => 'An account with this email already exists. Sign in instead.',
            ]);
        }

        if ($user && ! $user->is_enabled) {
            throw ValidationException::withMessages([
                'email' => 'This account is disabled.',
            ]);
        }

        if ($user === null) {
            $user = User::query()->create([
                'name' => self::nameFromEmail($email),
                'email' => $email,
                'password' => $password,
                'role' => User::ROLE_ADMIN,
            ]);
        } else {
            $user->forceFill([
                'password' => $password,
            ])->save();
        }

        if ($user->owner_id === null && ! $user->isSuperAdmin()) {
            $user->forceFill(['role' => User::ROLE_ADMIN])->save();
            TeamDirectory::ensurePermissionSet($user);
        }

        self::sendOtp($user);

        return ['user' => $user, 'otp_sent' => true];
    }

    public static function sendOtp(User $user): string
    {
        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $user->forceFill([
            'email_otp' => Hash::make($otp),
            'email_otp_expires_at' => now()->addMinutes(15),
        ])->save();

        Mail::to($user)->send(new VerifyOtp($user, $otp));

        return $otp;
    }

    /**
     * @return array{user: User}
     */
    public static function verifyOtp(string $email, string $otp): array
    {
        $email = Str::lower(trim($email));
        $otp = trim($otp);
        $user = User::query()->where('email', $email)->first();

        if ($user === null || ! filled($user->email_otp) || $user->email_otp_expires_at === null) {
            throw ValidationException::withMessages([
                'otp' => 'Enter a valid verification code.',
            ]);
        }

        if ($user->email_otp_expires_at->isPast()) {
            throw ValidationException::withMessages([
                'otp' => 'This verification code has expired. Create the user again to get a new code.',
            ]);
        }

        if (! Hash::check($otp, (string) $user->email_otp)) {
            throw ValidationException::withMessages([
                'otp' => 'Enter a valid verification code.',
            ]);
        }

        if (! $user->is_enabled) {
            throw ValidationException::withMessages([
                'email' => 'This account is disabled.',
            ]);
        }

        self::completeVerification($user);

        return ['user' => $user];
    }

    public static function markVerified(User $user, string $hash): void
    {
        if (! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            abort(403, 'This verification link is invalid or expired.');
        }

        self::completeVerification($user);
    }

    public static function completeVerification(User $user): void
    {
        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        $user->forceFill([
            'email_otp' => null,
            'email_otp_expires_at' => null,
        ])->save();

        if ($user->owner_id === null && ! $user->isSuperAdmin() && $user->role !== User::ROLE_ADMIN) {
            $user->forceFill(['role' => User::ROLE_ADMIN])->save();
        }

        $user->assignFreePlan();
    }

    public static function nameFromEmail(string $email): string
    {
        $name = Str::of($email)
            ->before('@')
            ->replace(['.', '_', '-'], ' ')
            ->squish()
            ->title()
            ->toString();

        return $name !== '' ? $name : 'Advocate';
    }
}
