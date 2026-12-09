<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\CasebookData;
use App\Support\EmailLogin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => EmailLogin::RULES,
            'password' => ['required', 'string'],
        ], EmailLogin::MESSAGES);

        try {
            $result = EmailLogin::attempt($validated['email'], $validated['password']);
        } catch (ValidationException $exception) {
            throw $exception;
        }

        if ($result['needs_otp']) {
            return response()->json([
                'status' => 'otp_sent',
                'message' => 'We sent a verification code to '.$result['user']->email.'.',
                'email' => $result['user']->email,
            ]);
        }

        return response()->json(CasebookData::token($result['user']));
    }

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => EmailLogin::RULES,
            'password' => EmailLogin::PASSWORD_RULES,
            'password_confirmation' => ['required', 'string'],
        ], array_merge(EmailLogin::MESSAGES, EmailLogin::PASSWORD_MESSAGES));

        $result = EmailLogin::register($validated['email'], $validated['password']);

        return response()->json([
            'status' => 'otp_sent',
            'message' => 'We sent a verification code to '.$result['user']->email.'.',
            'email' => $result['user']->email,
        ]);
    }

    public function verifyOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => EmailLogin::RULES,
            'otp' => ['required', 'string', 'size:6'],
        ], EmailLogin::MESSAGES);

        $result = EmailLogin::verifyOtp($validated['email'], $validated['otp']);

        if (! $result['user']->is_enabled) {
            return response()->json([
                'message' => 'This account is disabled.',
            ], 403);
        }

        return response()->json(CasebookData::token($result['user']));
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(CasebookData::user($request->user()));
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['status' => 'logged_out']);
    }
}
