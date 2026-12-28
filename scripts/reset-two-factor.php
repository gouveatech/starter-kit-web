<?php

declare(strict_types=1);

/*
 * php scripts/reset-two-factor.php --email=ana@acme.example
 *
 * The recovery procedure for a person who lost the authenticator and every recovery code. Run it only after
 * confirming who asks. It removes the second factor and ends the sessions of the account; a role that requires
 * it has to configure it again at the next sign in.
 */
require __DIR__ . '/bootstrap.php';

$options = getopt('', ['email:']);
$email = is_array($options) && is_string($options['email'] ?? null) ? $options['email'] : '';
if ($email === '') {
    throw new InvalidArgumentException('The option --email= is required.');
}
$project = App\Console\Project::open(dirname(__DIR__));
$setupCode = $project->resetSecondFactorWithSetupCode($email);
if ($setupCode === null) {
    throw new InvalidArgumentException('There is no account with this e-mail address.');
}
App\Bootstrap\LogFactory::create($project->configuration)->channel()
    ->warning('Second factor removed by an operator.');
fwrite(STDOUT, "Second factor removed and sessions ended.\n");
fwrite(STDOUT, "Two-factor setup code (shown only now): {$setupCode}\n");
