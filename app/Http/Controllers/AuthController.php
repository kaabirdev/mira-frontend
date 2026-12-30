<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\User;
use App\Support\AdminArea;
use App\Support\MailTemplates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function showLogin()
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $throttleKey = 'login:'.$request->ip().'|'.strtolower($credentials['email']);

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => "Too many sign-in attempts. Try again in {$seconds} seconds.",
            ]);
        }

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages([
                'email' => 'These credentials do not match our records.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();

        // Never follow an intended URL that belongs to the admin panel; the
        // customer guard cannot satisfy it and the browser would bounce.
        $intended = $request->session()->pull('url.intended');

        if (is_string($intended) && $intended !== '' && ! AdminArea::isAdminUrl($intended)) {
            return redirect()->to($intended);
        }

        return redirect()->route('dashboard');
    }

    public function showRegister()
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.register');
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'terms' => ['accepted'],
        ], [
            'password.confirmed' => 'Passwords do not match.',
        ]);

        $user = User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
        ]);

        Project::query()->create([
            'user_id' => $user->id,
            'name' => str($user->name)->before(' ')->append(' Production')->toString(),
            'slug' => str($user->name)->slug().'-production',
            'environment' => 'live',
            'plan' => 'Free',
            'daily_limit' => config('mira.daily_free_units', 1000),
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        MailTemplates::send('welcome', $user->email, [
            'name' => $user->name,
            'email' => $user->email,
            'limit' => number_format((int) config('mira.daily_free_units', 1000)),
            'dashboard_url' => route('dashboard'),
            'docs_url' => url(page_path('docs')),
        ]);

        return redirect()->route('dashboard');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
