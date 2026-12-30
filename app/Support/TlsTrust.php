<?php

namespace App\Support;

/**
 * Resolve a trustworthy CA bundle for outbound HTTPS requests.
 *
 * Windows PHP builds often ship without curl.cainfo / openssl.cafile configured,
 * which makes libcurl fail every TLS request with "unable to get local issuer
 * certificate". We keep normal certificate verification enabled and point
 * Guzzle at an explicit CA bundle instead.
 */
class TlsTrust
{
    /**
     * Explicit configuration and PHP runtime settings first, then common
     * operating-system / web-stack trust stores, and finally the CA bundle
     * shipped with Mira as a last resort.
     *
     * @return array<int, string|null>
     */
    protected static function candidates(): array
    {
        $phpDir = dirname(PHP_BINARY);

        return [
            config('mira.http.ca_bundle'),
            ini_get('curl.cainfo') ?: null,
            ini_get('openssl.cafile') ?: null,
            $phpDir.DIRECTORY_SEPARATOR.'extras'.DIRECTORY_SEPARATOR.'ssl'.DIRECTORY_SEPARATOR.'cacert.pem',
            'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt',
            'C:\\xampp\\php\\extras\\ssl\\cacert.pem',
            'C:\\Program Files\\Git\\usr\\ssl\\certs\\ca-bundle.crt',
            'C:\\Program Files\\Git\\mingw64\\etc\\ssl\\certs\\ca-bundle.crt',
            'C:\\Program Files (x86)\\Git\\usr\\ssl\\certs\\ca-bundle.crt',
            'C:\\Windows\\System32\\curl-ca-bundle.crt',
            '/etc/ssl/certs/ca-certificates.crt',
            '/etc/pki/tls/certs/ca-bundle.crt',
            '/etc/ssl/ca-bundle.pem',
            '/etc/ssl/cert.pem',
            '/etc/pki/tls/cacert.pem',
            '/opt/homebrew/etc/openssl@3/cert.pem',
            '/usr/local/etc/openssl@3/cert.pem',
            resource_path('certs'.DIRECTORY_SEPARATOR.'cacert.pem'),
        ];
    }

    public static function caBundlePath(): ?string
    {
        foreach (self::candidates() as $candidate) {
            if (! is_string($candidate)) {
                continue;
            }

            $candidate = trim($candidate);
            if ($candidate !== '' && @is_file($candidate) && @is_readable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
