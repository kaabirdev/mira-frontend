<?php

namespace Tests\Feature;

use App\Support\TlsTrust;
use Tests\TestCase;

class TlsTrustTest extends TestCase
{
    public function test_bundled_ca_certificate_is_available(): void
    {
        $bundle = resource_path('certs'.DIRECTORY_SEPARATOR.'cacert.pem');

        $this->assertFileExists($bundle);
        $this->assertStringContainsString('BEGIN CERTIFICATE', (string) file_get_contents($bundle));
        $this->assertNotNull(TlsTrust::caBundlePath());
        $this->assertFileIsReadable(TlsTrust::caBundlePath());
    }

    public function test_configured_ca_bundle_takes_precedence(): void
    {
        $temp = tempnam(sys_get_temp_dir(), 'mira-ca-');
        $this->assertNotFalse($temp);

        try {
            file_put_contents($temp, "-----BEGIN CERTIFICATE-----\n");
            config(['mira.http.ca_bundle' => $temp]);

            $this->assertSame($temp, TlsTrust::caBundlePath());
        } finally {
            @unlink($temp);
            config(['mira.http.ca_bundle' => null]);
        }
    }
}
