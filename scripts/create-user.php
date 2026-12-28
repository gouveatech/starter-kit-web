<?php

declare(strict_types=1);

/*
 * php scripts/create-user.php --tenant=acme --tenant-name="Acme" --email=ana@acme.example --name="Ana" --role=owner
 *
 * The password comes from the APP_USER_PASSWORD variable, never from an argument, which other users of the
 * machine could read. Without it, a random one is generated and printed once.
 */
require __DIR__ . '/bootstrap.php';

$options = getopt('', ['tenant:', 'tenant-name:', 'email:', 'name:', 'role:']);
$value = static fn (string $key): string => is_array($options) && is_string($options[$key] ?? null) ? $options[$key] : '';
foreach (['tenant', 'email', 'name', 'role'] as $required) {
    if ($value($required) === '') {
        throw new InvalidArgumentException("The option --{$required}= is required.");
    }
}
$password = getenv('APP_USER_PASSWORD');
$generated = !is_string($password) || $password === '';
if ($generated) {
    $password = bin2hex(random_bytes(12));
}
$accounts = App\Console\Project::open(dirname(__DIR__))->accounts();
$tenant = $accounts->tenant($value('tenant'), $value('tenant-name') !== '' ? $value('tenant-name') : $value('tenant'));
$accounts->createUser($tenant, $value('name'), $value('email'), (string) $password, $value('role'));
fwrite(STDOUT, "Account created.\n");
if ($generated) {
    fwrite(STDOUT, "Password (shown only now): {$password}\n");
}
