# Testing

The `tools/` scripts and the workflows exist only in the repository, not in a project made by `composer create-project`.

```sh
composer check                                 # metadata, lint, PHPUnit, PHPStan max, audit
php tools/consumer-check.php /path/to/composer.phar
```

Feature tests start the real application on the built-in web server of PHP, in a temporary copy of the project,
and drive it over HTTP with cookies. All data is synthetic. `ext-curl` and `pdo_sqlite` are needed.

To run them against a server database, **dedicated to tests because its tables are dropped**:

```sh
STARTER_TEST_DB_DRIVER=mysql STARTER_TEST_DB_DATABASE=starter_test STARTER_TEST_DB_USER=... \
STARTER_TEST_DB_PASSWORD=... composer test
```

`ConcurrencyTest` starts several PHP processes that present the same single use secret at once.

With Docker, the committed files can be checked behind real web servers, as the CI does:

```sh
bash tools/apache-check.sh
bash tools/nginx-check.sh
```

`bash tools/web-smoke.sh http://host:port password` runs the same requests against any installation that has an
`owner@acme.example.test` account without a second factor. Never point it at real data.

To add a test with accounts in two tenants, extend `Tests\HttpTestCase`. Its `signedIn()` already completes the
second factor of the owners.

## JIT

CI runs with OPcache on and the JIT off (`opcache.jit=disable`), which is how PHP ships; `setup-php` would turn it on.

With the JIT on, an HTTP test on PHP 8.2.37 once answered 500 with a `TypeError` whose expected type name was empty
(`must be of type , Nyholm\Psr7\ServerRequest given`), although that class implements the required interface. This
points to a fault in the interpreter, not in the application. The JIT as the trigger is not proven: 22 repeated rounds
of the sign in, two step and recovery tests with the same settings did not fail again. Keep the JIT off in production
unless the application was tested with it.
