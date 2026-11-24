<?php

namespace App\Support;

class SocialProviders
{
    public const PROVIDERS = [
        'google' => ['label' => 'Google', 'icon' => 'google'],
        'github' => ['label' => 'GitHub', 'icon' => 'github'],
    ];

    /**
     * Merge admin-managed credentials with the services.php environment fallback.
     *
     * @return array{client_id: string, client_secret: string, redirect: string}
     */
    public static function credentials(string $provider): array
    {
        $clientId = (string) mira_setting("oauth.{$provider}.client_id", config("services.{$provider}.client_id", ''));
        $secret = (string) mira_setting("oauth.{$provider}.client_secret", config("services.{$provider}.client_secret", ''));

        return [
            'client_id' => trim($clientId),
            'client_secret' => trim($secret),
            'redirect' => route('social.callback', $provider),
        ];
    }

    public static function isConfigured(string $provider): bool
    {
        if (! array_key_exists($provider, self::PROVIDERS)) {
            return false;
        }

        $credentials = self::credentials($provider);

        return $credentials['client_id'] !== '' && $credentials['client_secret'] !== '';
    }

    public static function isEnabled(string $provider): bool
    {
        return self::isConfigured($provider) && filter_var(mira_setting("oauth.{$provider}.enabled", false), FILTER_VALIDATE_BOOL);
    }

    /**
     * Catch the credential copy/paste mistakes that otherwise become opaque
     * provider errors such as "invalid_client" or "redirect_uri_mismatch".
     *
     * @return array<string, string> field suffix => message
     */
    public static function credentialIssues(string $provider, string $clientId, string $clientSecret): array
    {
        $id = trim($clientId);
        $secret = trim($clientSecret);

        if ($id !== '' && $secret !== '' && $id === $secret) {
            return [
                'client_id' => 'The client ID and client secret are identical. Copy each value from its own field in the provider console.',
            ];
        }

        $issues = [];

        if ($provider === 'google') {
            if ($id !== '' && str_starts_with($id, 'GOCSPX-')) {
                $issues['client_id'] = 'This is a Google client secret, not a client ID. Client IDs end with .apps.googleusercontent.com.';
            } elseif ($id !== '' && ! str_ends_with($id, '.apps.googleusercontent.com')) {
                $issues['client_id'] = 'Google client IDs end with .apps.googleusercontent.com. Copy the Client ID from the Web application credentials, not the secret.';
            }

            if ($secret !== '' && str_ends_with($secret, '.apps.googleusercontent.com')) {
                $issues['client_secret'] = 'This is a Google client ID, not a client secret. Client secrets start with GOCSPX-.';
            }
        }

        if ($provider === 'github' && $id !== '' && (str_starts_with($id, 'GOCSPX-') || str_ends_with($id, '.apps.googleusercontent.com'))) {
            $issues['client_id'] = 'This looks like a Google credential. Copy the Client ID from the GitHub OAuth App instead.';
        }

        return $issues;
    }

    /**
     * Google rejects plain HTTP for public hosts and rejects *.localhost and
     * *.test names entirely. Return an actionable warning before the visitor
     * is sent to the provider, where the error page is hard to interpret.
     */
    public static function redirectHostWarning(string $callbackUrl, string $provider = 'google'): ?string
    {
        if ($provider !== 'google') {
            return null;
        }

        $scheme = strtolower((string) parse_url($callbackUrl, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($callbackUrl, PHP_URL_HOST));

        if ($host === '') {
            return null;
        }

        $loopback = in_array($host, ['localhost', '127.0.0.1', '::1'], true);

        if ($scheme === 'http' && $loopback) {
            return null;
        }

        if (str_ends_with($host, '.localhost') || str_ends_with($host, '.test')) {
            return 'Google does not accept '.$host.' as an OAuth redirect host. For local testing, browse the site at http://localhost or http://127.0.0.1, set APP_URL to that exact URL, and register the matching callback.';
        }

        if ($scheme === 'http') {
            return 'Google requires HTTPS for public redirect hosts. This callback uses http://'.$host.'. Enable HTTPS or test locally on http://localhost / http://127.0.0.1.';
        }

        return null;
    }

    /**
     * Every supported provider, keyed by slug.
     *
     * The sign-in buttons are always rendered so visitors can discover the
     * feature. Clicking one before it is configured returns a friendly notice
     * instead of hiding the option from the page.
     *
     * @return array<string, array{label: string, icon: string}>
     */
    public static function all(): array
    {
        return self::PROVIDERS;
    }

    /**
     * Enabled providers that have credentials, keyed by provider slug.
     *
     * @return array<string, array{label: string, icon: string}>
     */
    public static function enabled(): array
    {
        return array_filter(
            self::PROVIDERS,
            fn (array $meta, string $provider) => self::isEnabled($provider),
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * Push credentials into the Socialite service configuration for this request.
     */
    public static function apply(string $provider): bool
    {
        if (! self::isConfigured($provider)) {
            return false;
        }

        $credentials = self::credentials($provider);

        config([
            "services.{$provider}.client_id" => $credentials['client_id'],
            "services.{$provider}.client_secret" => $credentials['client_secret'],
            "services.{$provider}.redirect" => $credentials['redirect'],
        ]);

        return true;
    }
}
