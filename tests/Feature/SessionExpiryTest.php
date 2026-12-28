<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\HttpTestCase;

final class SessionExpiryTest extends HttpTestCase
{
    protected function settings(): array
    {
        return ['SESSION_IDLE_SECONDS' => '2', 'SESSION_LIFETIME_SECONDS' => '3600'];
    }

    public function testAnIdleSessionExpires(): void
    {
        $browser = $this->signedIn('owner@aurora.example.test');
        self::assertSame(200, $browser->get('/admin')->status);

        sleep(4);

        self::assertSame('/login', $browser->get('/admin')->header('Location'));
    }
}
