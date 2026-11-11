# Laravel tests

The feature tests use **SQLite in memory**, `CACHE_STORE=array`, and `QUEUE_CONNECTION=sync`.
Requires composer-installed Laravel 12, Sanctum 4, PHPUnit 11 and PHP extensions:
`pdo_sqlite, pdo_mysql, mbstring, openssl, fileinfo, xml, dom, tokenizer`.

Commands from backend/: `composer install && php artisan test`.
The generated ZIP does not include `vendor/` or a `composer.lock`; dependency resolution must be verified online before production deployment.

The static verification script at project root checks file presence, PHP lint, JSON and privileged API routes without vendor dependencies; it is NOT a replacement for `php artisan test`.
