<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\MailTemplates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

class PasswordResetController extends Controller
{
    public function request()
    {
        return view('auth.forgot-password');
    }

    public function email(Request $request)
    {
        $request->validate(['email' => ['required', 'email']]);

        $email = strtolower((string) $request->input('email'));
        $user = User::query()->where('email', $email)->first();

        if ($user) {
            $token = Password::broker()->createToken($user);

            $sent = MailTemplates::send('password-reset', $user->email, [
                'name' => $user->name,
                'email' => $user->email,
                'reset_url' => route('password.reset', ['token' => $token, 'email' => $user->email]),
                'expires_in' => config('auth.passwords.users.expire', 60).' minutes',
                'ip_address' => (string) $request->ip(),
            ]);

            if (! $sent) {
                Password::sendResetLink($request->only('email'));
            }
        }

        return back()->with('status', 'If an account exists for that address, a reset link is on its way.');
    }

    public function reset(Request $request, string $token)
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email'),
        ]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'password.confirmed' => 'Passwords do not match.',
        ]);

        $resetUser = null;

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, $password) use (&$resetUser) {
                $user->forceFill(['password' => $password])->save();
                $resetUser = $user;
            }
        );

        if ($status === Password::PASSWORD_RESET && $resetUser) {
            MailTemplates::send('password-changed', $resetUser->email, [
                'name' => $resetUser->name,
                'email' => $resetUser->email,
                'date' => now()->toDayDateTimeString(),
                'action_url' => route('dashboard'),
                'ip_address' => (string) $request->ip(),
            ]);
        }

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', 'Password updated. You can sign in now.')
            : back()->withErrors(['email' => __($status)]);
    }
}
