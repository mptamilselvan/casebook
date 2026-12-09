<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\EmailLogin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(Request $request): View
    {
        $mode = 'login';
        if ($request->boolean('otp') || $request->session()->has('otp_email')) {
            $mode = 'otp';
        } elseif ($request->boolean('register')) {
            $mode = 'register';
        }

        return view('auth.login', [
            'mode' => $mode,
            'otpEmail' => old('email', $request->query('email', $request->session()->get('otp_email'))),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => EmailLogin::RULES,
            'password' => ['required', 'string'],
        ], EmailLogin::MESSAGES);

        try {
            $result = EmailLogin::attempt($validated['email'], $validated['password']);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors())->withInput($request->only('email'));
        }

        if ($result['needs_otp']) {
            return redirect()
                ->route('login', ['otp' => 1, 'email' => $result['user']->email])
                ->with('otp_email', $result['user']->email)
                ->with('status', 'We sent a verification code to '.$result['user']->email.'.');
        }

        Auth::login($result['user']);
        $request->session()->regenerate();
        $request->session()->forget(['case_mode', 'otp_email']);

        return redirect()->intended(route('cases.index'));
    }

    public function register(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => EmailLogin::RULES,
            'password' => EmailLogin::PASSWORD_RULES,
            'password_confirmation' => ['required', 'string'],
        ], array_merge(EmailLogin::MESSAGES, EmailLogin::PASSWORD_MESSAGES));

        try {
            $result = EmailLogin::register($validated['email'], $validated['password']);
        } catch (ValidationException $exception) {
            return redirect()
                ->route('login', ['register' => 1])
                ->withErrors($exception->errors())
                ->withInput($request->only('email'));
        }

        return redirect()
            ->route('login', ['otp' => 1, 'email' => $result['user']->email])
            ->with('otp_email', $result['user']->email)
            ->with('status', 'We sent a verification code to '.$result['user']->email.'.');
    }

    public function verifyOtp(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => EmailLogin::RULES,
            'otp' => ['required', 'string', 'size:6'],
        ], EmailLogin::MESSAGES);

        try {
            $result = EmailLogin::verifyOtp($validated['email'], $validated['otp']);
        } catch (ValidationException $exception) {
            return redirect()
                ->route('login', ['otp' => 1, 'email' => $validated['email']])
                ->withErrors($exception->errors())
                ->withInput($request->only('email'))
                ->with('otp_email', $validated['email']);
        }

        Auth::login($result['user']);
        $request->session()->regenerate();
        $request->session()->forget(['case_mode', 'otp_email']);

        return redirect()->intended(route('cases.index'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
