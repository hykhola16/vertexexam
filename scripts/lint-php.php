<?php

declare(strict_types=1);

$roots = [
    __DIR__.'/../app',
    __DIR__.'/../bootstrap',
    __DIR__.'/../config',
    __DIR__.'/../database',
    __DIR__.'/../routes',
    __DIR__.'/../tests',
];

$files = [];

foreach ($roots as $root) {
    if (! is_dir($root)) {
        continue;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $file) {
        if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
            continue;
        }

        $files[] = $file->getPathname();
    }
}

sort($files);

$phpBinary = PHP_BINARY ?: 'php';
$failures = [];

foreach ($files as $file) {
    $command = sprintf('"%s" -l %s', $phpBinary, escapeshellarg($file));
    exec($command, $output, $exitCode);

    foreach ($output as $line) {
        echo $line.PHP_EOL;
    }

    if ($exitCode !== 0) {
        $failures[] = $file;
    }

    $output = [];
}

if ($failures !== []) {
    fwrite(STDERR, 'PHP syntax check failed for '.count($failures).' file(s).'.PHP_EOL);
    exit(1);
}

echo 'PHP syntax check passed for '.count($files).' file(s).'.PHP_EOL;
