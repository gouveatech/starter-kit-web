<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\HealthCheck;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class HealthCheckTest extends TestCase
{
    public function testPassesOnlyWhenEveryCheckPasses(): void
    {
        self::assertTrue((new HealthCheck([]))->passes());
        self::assertTrue((new HealthCheck([static fn (): bool => true]))->passes());
        self::assertFalse((new HealthCheck([static fn (): bool => true, static fn (): bool => false]))->passes());
    }

    public function testFailingCheckIsUnhealthyInsteadOfAnError(): void
    {
        $check = static function (): bool {
            throw new RuntimeException('synthetic');
        };

        self::assertFalse((new HealthCheck([$check]))->passes());
    }
}
