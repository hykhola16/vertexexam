<?php

declare(strict_types=1);

require_once __DIR__.'/vendor/autoload.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'Larastan\\Larastan\\';

    if (! str_starts_with($class, $prefix)) {
        return;
    }

    $relativePath = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix)));
    $path = __DIR__.'/vendor/larastan/larastan/src/'.$relativePath.'.php';

    if (is_file($path)) {
        require_once $path;
    }
});
