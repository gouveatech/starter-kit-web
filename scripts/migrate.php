<?php

declare(strict_types=1);

// php scripts/migrate.php            apply what is pending
// php scripts/migrate.php --rollback undo the last batch (destroys its data)
require __DIR__ . '/bootstrap.php';

$project = App\Console\Project::open(dirname(__DIR__));
$rollback = ($argv[1] ?? '') === '--rollback';
$ids = $rollback ? $project->rollback() : $project->migrate();
foreach ($ids as $id) {
    fwrite(STDOUT, ($rollback ? 'Rolled back ' : 'Applied ') . $id . "\n");
}
fwrite(STDOUT, $ids === [] ? "Nothing to do.\n" : "Done.\n");
