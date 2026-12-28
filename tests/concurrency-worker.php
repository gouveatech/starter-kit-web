<?php

declare(strict_types=1);

/*
 * One competing request of ConcurrencyTest, in its own process and database connection:
 * php tests/concurrency-worker.php <project root> <operation> <argument> <user id> <start time>
 * Ends its output with won=1 when it won and won=0 when it was refused.
 */
require dirname(__DIR__) . '/vendor/autoload.php';

$arguments = array_values(array_filter((array) ($_SERVER['argv'] ?? []), is_string(...)));
if (count($arguments) !== 6) {
    exit(2);
}
[, $root, $operation, $argument, $userId, $start] = $arguments;
$project = App\Console\Project::open($root, new GouveaTech\Core\Environment\Environment(array_filter(
    getenv(),
    static fn (string $name): bool => preg_match('/\A(?:APP|DB|AUTH)_/', $name) === 1,
    ARRAY_FILTER_USE_KEY,
)));
$twoFactor = $project->twoFactor();
$tokens = new App\Auth\Recovery\DatabaseResetTokenStore($project->database());
$limiter = new App\Auth\DatabaseRateLimiter($project->database(), 3, 900);

// All processes start the operation at the same moment.
while (microtime(true) < (float) $start) {
    usleep(500);
}
$won = match ($operation) {
    'code' => $twoFactor->verify((int) $userId, $argument) !== null,
    'reset' => $tokens->consume($argument, time(), 'app') !== null,
    'limit' => $limiter->acquire($argument),
    default => throw new InvalidArgumentException('Unknown operation.'),
};
// Marked: a PHP installation may print its own start up warnings on the same stream.
fwrite(STDOUT, 'won=' . ($won ? '1' : '0'));
