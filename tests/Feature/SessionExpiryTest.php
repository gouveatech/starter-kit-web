<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\HttpTestCase;

final class SessionExpiryTest extends HttpTestCase
{
    protected function settings(): array
    {
        // Wide enough for a slow runner: the clock counts whole seconds and the first request must still be signed in.
        return ['SESSION_IDLE_SECONDS' => '6', 'SESSION_LIFETIME_SECONDS' => '3600'];
    }

    public function testAnIdleSessionExpires(): void
    {
        $browser = $this->signedIn('owner@aurora.example.test');
        self::assertSame(200, $browser->get('/admin')->status);

        sleep(8);

        self::assertSame('/login', $browser->get('/admin')->header('Location'));
    }
}
