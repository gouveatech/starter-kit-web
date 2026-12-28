<?php

declare(strict_types=1);

/*
 * php scripts/send-mail.php          sends what is queued and ends (run it from cron or the task scheduler)
 * php scripts/send-mail.php --watch  keeps running and sends every 5 seconds
 */
require __DIR__ . '/bootstrap.php';

$project = App\Console\Project::open(dirname(__DIR__));
$settings = $project->mail();
if (!$settings->enabled()) {
    fwrite(STDOUT, "E-mail is turned off (MAIL_TRANSPORT=none).\n");
    exit(0);
}
$logs = App\Bootstrap\LogFactory::create($project->configuration);
$mailer = new GouveaTech\Mailer\Mailer($settings->createTransport());
do {
    $result = $project->outbox()->send($mailer, $settings->from, $logs->channel());
    if ($result['sent'] + $result['failed'] > 0) {
        fwrite(STDOUT, "Sent: {$result['sent']}. Failed: {$result['failed']}.\n");
    }
    $watch = ($argv[1] ?? '') === '--watch';
    if ($watch) {
        sleep(5);
    }
} while ($watch);
