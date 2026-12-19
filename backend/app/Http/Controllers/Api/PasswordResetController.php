<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\PasswordChanged;
use App\Notifications\PasswordLink;
use App\Services\Emails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

/**
 * "Forgot password": a link by email, then a new password.
 */
class PasswordResetController extends Controller
{
    /**
     * The answer is the same whether or not the email has an account, so it
     * can't be used to find out who does.
     */
    public function send(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);

        if (! Emails::on()) {
            return response()->json([
                'message' => 'This computer can\'t send emails yet. Ask an administrator to set a new password for you on the Accounts page.',
            ], 503);
        }

        Password::sendResetLink(
            ['email' => $data['email'], 'is_active' => true],
            fn (User $user, string $token) => Emails::later(fn () => $user->notify(new PasswordLink($token))),
        );

        return response()->json(['message' => 'If that email has an account, we sent a link to set a new password. Check your inbox and spam folder.']);
    }

    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
        ], [
            'password.min' => 'Use at least 8 characters.',
            'password.confirmed' => 'The two passwords don\'t match.',
        ]);

        $status = Password::reset([...$data, 'is_active' => true], function (User $user, string $password) {
            $user->update(['password' => $password]);
            $user->signOutEverywhere();
            Emails::later(fn () => $user->notify(new PasswordChanged));
        });

        return $status === Password::PASSWORD_RESET
            ? response()->json(['message' => 'Password changed. Log in with your new password.'])
            : response()->json(['message' => 'This link has expired or was already used. Ask for a new one.'], 422);
    }
}
