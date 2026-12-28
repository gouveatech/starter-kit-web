<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Bootstrap\FrontController;
use PHPUnit\Framework\TestCase;
use Tests\TemporaryProject;

final class FrontControllerLogTest extends TestCase
{
    public function testDeprecationLogsDoNotIncludeTheirMessage(): void
    {
        $project = new TemporaryProject();
        $log = $project->root . '/deprecation.log';
        $previousLog = ini_get('error_log');
        $previousReporting = error_reporting();
        try {
            self::assertNotFalse(ini_set('error_log', $log));
            error_reporting(E_ALL);
            self::assertTrue(FrontController::handleError(E_USER_DEPRECATED, 'token=synthetic-secret', __FILE__, 123));
            $contents = (string) file_get_contents($log);
            self::assertStringContainsString('PHP deprecation', $contents);
            self::assertStringNotContainsString('synthetic-secret', $contents);
        } finally {
            ini_set('error_log', (string) $previousLog);
            error_reporting($previousReporting);
            $project->remove();
        }
    }
}
