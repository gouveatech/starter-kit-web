<?php

declare(strict_types=1);

namespace App\Bootstrap;

use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Logging\Formatter\JsonFormatter;
use GouveaTech\Logging\Handler\DailyFileHandler;
use GouveaTech\Logging\Handler\LogDirectory;
use GouveaTech\Logging\Handler\StderrHandler;
use GouveaTech\Logging\Level;
use GouveaTech\Logging\Logger;
use GouveaTech\Logging\LogManager;
use Psr\Log\InvalidArgumentException;

final class LogFactory
{
    public static function create(ConfigRepository $configuration): LogManager
    {
        try {
            $level = Level::fromPsr(Settings::requireString($configuration, 'logging.level'));
        } catch (InvalidArgumentException $failure) {
            throw new BootstrapException("Configuration key 'logging.level' must be a PSR-3 log level.", previous: $failure);
        }
        $handler = match (Settings::requireString($configuration, 'logging.channel')) {
            'file' => new DailyFileHandler(
                LogDirectory::at(Settings::requireString($configuration, 'paths.storage') . '/logs', create: true),
                'app',
                Settings::requireInteger($configuration, 'logging.retention_days', 1, 3650),
                level: $level,
                formatter: new JsonFormatter(),
            ),
            'stderr' => new StderrHandler($level, new JsonFormatter()),
            default => throw new BootstrapException("Configuration key 'logging.channel' must be file or stderr."),
        };

        return new LogManager(['app' => new Logger('app', [$handler])], 'app');
    }
}
