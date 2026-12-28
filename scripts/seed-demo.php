<?php

declare(strict_types=1);

/* Two synthetic tenants to try the application. Local environment only; passwords are random and printed once. */
require __DIR__ . '/bootstrap.php';

$project = App\Console\Project::open(dirname(__DIR__));
if ($project->configuration->string('app.environment') !== 'local') {
    throw new InvalidArgumentException('The demonstration data is only for APP_ENV=local.');
}
$project->migrate();
$accounts = $project->accounts();
$database = $project->database();

foreach (['aurora' => 'Aurora (demonstração)', 'boreal' => 'Boreal (demonstração)'] as $slug => $name) {
    $tenant = $accounts->tenant($slug, $name);
    foreach (['owner', 'editor', 'viewer'] as $role) {
        $email = "{$role}@{$slug}.example.test";
        $password = bin2hex(random_bytes(12));
        try {
            $accounts->createUser($tenant, ucfirst($role) . ' ' . ucfirst($slug), $email, $password, $role);
        } catch (InvalidArgumentException) {
            fwrite(STDOUT, "{$email} already exists.\n");
            continue;
        }
        fwrite(STDOUT, "{$email}  {$password}\n");
    }
    $connection = $database->connection();
    if ($connection->fetchOne('SELECT id FROM projects WHERE tenant_id = ?', [$tenant]) === null) {
        foreach (['Site institucional' => 'active', 'Aplicativo interno' => 'archived'] as $title => $status) {
            $connection->table('projects')
                ->insert(['tenant_id' => $tenant, 'name' => $title . ' ' . ucfirst($slug), 'status' => $status]);
        }
    }
}
