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
