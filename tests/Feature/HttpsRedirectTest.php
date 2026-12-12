<?php

namespace Tests\Feature;

use Tests\TestCase;

class HttpsRedirectTest extends TestCase
{
    public function test_plain_http_is_redirected_when_force_https_is_on(): void
    {
        config(['app.force_https' => true]);

        $this->get('http://localhost/login')->assertRedirect('https://localhost/login');
        $this->get('http://localhost/up')->assertOk();
    }

    public function test_forwarded_https_from_the_cdn_is_not_redirected(): void
    {
        config(['app.force_https' => true]);

        $this->withHeaders(['X-Forwarded-Proto' => 'https'])
            ->get('http://localhost/login')
            ->assertOk();
    }

    public function test_redirect_is_off_by_default(): void
    {
        $this->get('http://localhost/login')->assertOk();
    }
}
