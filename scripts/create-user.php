<?php

declare(strict_types=1);

/*
 * php scripts/create-user.php --tenant=acme --tenant-name="Acme" --email=ana@acme.example --name="Ana" --role=owner
 *
 * The password comes from the APP_USER_PASSWORD variable, never from an argument, which other users of the
 * machine could read. Without it, a random one is generated and printed once. For a role that requires two step
 * verification, APP_2FA_SETUP_CODE may supply the setup code (12 characters or more); otherwise one is generated.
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
// Checked before anything is written: a refused code must not leave a half set up account behind.
$suppliedSetup = getenv('APP_2FA_SETUP_CODE');
$generatedSetup = !is_string($suppliedSetup) || trim($suppliedSetup) === '';
if (!$generatedSetup && !App\Auth\TwoFactor\TwoFactor::acceptsEnrollmentCode((string) $suppliedSetup)) {
    throw new InvalidArgumentException('APP_2FA_SETUP_CODE must contain at least 12 printable characters.');
}
$project = App\Console\Project::open(dirname(__DIR__));
$accounts = $project->accounts();
$tenant = $accounts->tenant($value('tenant'), $value('tenant-name') !== '' ? $value('tenant-name') : $value('tenant'));
$userId = $accounts->createUser($tenant, $value('name'), $value('email'), (string) $password, $value('role'));
if ($project->policy()->requires($value('role'))) {
    $setupCode = $project->twoFactor()->issueEnrollmentCode($userId, $generatedSetup ? null : $suppliedSetup);
    fwrite(STDOUT, "Account created.\n");
    if ($generated) {
        fwrite(STDOUT, "Password (shown only now): {$password}\n");
    }
    if ($generatedSetup) {
        fwrite(STDOUT, "Two-factor setup code (shown only now): {$setupCode}\n");
    }
    exit(0);
}
fwrite(STDOUT, "Account created.\n");
if ($generated) {
    fwrite(STDOUT, "Password (shown only now): {$password}\n");
}
