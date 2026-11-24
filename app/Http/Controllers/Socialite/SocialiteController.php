<?php

namespace App\Http\Controllers\Socialite;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\SocialAccount;
use App\Models\User;
use App\Support\MailTemplates;
use App\Support\SocialProviders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class SocialiteController extends Controller
{
    public function redirect(string $provider)
    {
        if ($response = $this->ensureProvider($provider)) {
            return $response;
        }

        return Socialite::driver($provider)
            ->scopes($provider === 'github' ? ['user:email'] : ['openid', 'profile', 'email'])
            ->redirect();
    }

    public function callback(Request $request, string $provider)
    {
        if ($response = $this->ensureProvider($provider)) {
            return $response;
        }

        if ($request->filled('error')) {
            return redirect()->route('login')->with('social_error', 'Sign-in was cancelled.');
        }

        try {
            $social = Socialite::driver($provider)->user();
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('login')->with('social_error', 'We could not complete sign-in with '.SocialProviders::PROVIDERS[$provider]['label'].'. Please try again.');
        }

        $email = strtolower(trim((string) $social->getEmail()));

        if ($email === '') {
            return redirect()->route('login')->with('social_error', 'The provider did not share an email address. Make it public or use email sign-in.');
        }

        $account = SocialAccount::query()
            ->where('provider', $provider)
            ->where('provider_id', (string) $social->getId())
            ->first();

        if ($account && $account->user) {
            $user = $account->user;
            $account->update([
                'nickname' => $social->getNickname() ?: $account->nickname,
                'avatar' => $social->getAvatar() ?: $account->avatar,
            ]);
            $isNew = false;
        } else {
            $user = User::query()->where('email', $email)->first();
            $isNew = false;

            if (! $user) {
                $user = User::query()->create([
                    'name' => $social->getName() ?: Str::before($email, '@'),
                    'email' => $email,
                    'password' => Hash::make(Str::random(40)),
                    'email_verified_at' => now(),
                ]);

                Project::query()->create([
                    'user_id' => $user->id,
                    'name' => Str::of($user->name)->before(' ')->append(' Production')->toString(),
                    'slug' => Str::slug($user->name).'-production',
                    'environment' => 'live',
                    'plan' => 'Free',
                    'daily_limit' => config('mira.daily_free_units', 1000),
                ]);

                MailTemplates::send('welcome', $user->email, [
                    'name' => $user->name,
                    'email' => $user->email,
                    'dashboard_url' => route('dashboard'),
                    'docs_url' => url(page_path('docs')),
                ]);

                $isNew = true;
            }

            SocialAccount::query()->create([
                'user_id' => $user->id,
                'provider' => $provider,
                'provider_id' => (string) $social->getId(),
                'nickname' => $social->getNickname(),
                'avatar' => $social->getAvatar(),
            ]);
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'))
            ->with('status', $isNew ? 'Account created with '.SocialProviders::PROVIDERS[$provider]['label'].'.' : 'Signed in with '.SocialProviders::PROVIDERS[$provider]['label'].'.');
    }

    /**
     * Validate that a provider exists and is usable. Returns a redirect with a
     * friendly message when it is not configured or has been switched off.
     */
    protected function ensureProvider(string $provider): ?RedirectResponse
    {
        abort_unless(array_key_exists($provider, SocialProviders::PROVIDERS), 404);

        $label = SocialProviders::PROVIDERS[$provider]['label'];

        if (! SocialProviders::isConfigured($provider)) {
            return redirect()->route('login')->with(
                'social_error',
                $label.' sign-in is not configured yet. Ask an administrator to add the OAuth client ID and secret in Admin → Settings → OAuth.'
            );
        }

        if (! filter_var(mira_setting("oauth.{$provider}.enabled", false), FILTER_VALIDATE_BOOL)) {
            return redirect()->route('login')->with(
                'social_error',
                $label.' sign-in is currently disabled. You can still use your email and password.'
            );
        }

        $credentials = SocialProviders::credentials($provider);
        $issues = SocialProviders::credentialIssues($provider, $credentials['client_id'], $credentials['client_secret']);

        if ($issues !== []) {
            return redirect()->route('login')->with(
                'social_error',
                $label.' sign-in is misconfigured: '.array_values($issues)[0].' Fix it in Admin → Settings → OAuth.'
            );
        }

        if ($warning = SocialProviders::redirectHostWarning($credentials['redirect'], $provider)) {
            return redirect()->route('login')->with('social_error', $warning);
        }

        SocialProviders::apply($provider);

        return null;
    }
}
