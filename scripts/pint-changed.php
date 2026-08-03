<?php

declare(strict_types=1);

function runCommand(string $command, ?int &$exitCode = null): string
{
    $output = [];
    exec($command, $output, $exitCode);

    return trim(implode(PHP_EOL, $output));
}

function resolveDiffBase(): ?string
{
    $explicit = trim((string) getenv('PINT_DIFF_BASE'));
    if ($explicit !== '') {
        return $explicit;
    }

    $githubBaseRef = trim((string) getenv('GITHUB_BASE_REF'));
    if ($githubBaseRef !== '') {
        $candidate = 'origin/'.$githubBaseRef;
        runCommand(sprintf('git rev-parse --verify %s 2>&1', escapeshellarg($candidate)), $exitCode);

        if ($exitCode === 0) {
            return $candidate;
        }
    }

    runCommand('git rev-parse --verify HEAD~1 2>&1', $exitCode);

    return $exitCode === 0 ? 'HEAD~1' : null;
}

function phpPathFilter(string $path): bool
{
    if (! str_ends_with($path, '.php')) {
        return false;
    }

    foreach (['app/', 'bootstrap/', 'config/', 'database/', 'routes/', 'tests/', 'scripts/'] as $prefix) {
        if (str_starts_with(str_replace('\\', '/', $path), $prefix)) {
            return true;
        }
    }

    return false;
}

$base = resolveDiffBase();
$diffCommand = $base
    ? sprintf('git diff --name-only --diff-filter=ACMRTUXB %s...HEAD', escapeshellarg($base))
    : 'git status --porcelain --untracked-files=all';

$raw = runCommand($diffCommand, $exitCode);

if ($exitCode !== 0) {
    fwrite(STDERR, 'Unable to determine changed files for Pint.'.PHP_EOL);
    exit(1);
}

$paths = array_values(array_filter(array_map(
    static function (string $line): string {
        $normalized = trim($line);

        if ($normalized === '') {
            return '';
        }

        if (preg_match('/^[A-Z? ]{2}\s+(.+)$/', $normalized, $matches) === 1) {
            return trim($matches[1]);
        }

        return $normalized;
    },
    preg_split('/\R/', $raw) ?: []
), 'phpPathFilter'));

if ($paths === []) {
    echo 'No changed PHP files detected for Pint.'.PHP_EOL;
    exit(0);
}

$escapedPaths = array_map(
    static fn (string $path): string => escapeshellarg($path),
    $paths
);
$args = $argc > 1 ? ' '.implode(' ', array_slice($argv, 1)) : '';
$binary = DIRECTORY_SEPARATOR === '\\'
    ? 'vendor\\bin\\pint.bat'
    : 'vendor/bin/pint';
$command = sprintf('%s%s %s', $binary, $args, implode(' ', $escapedPaths));
passthru($command, $pintExitCode);
exit($pintExitCode);
