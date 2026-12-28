# Testing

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
