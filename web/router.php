<?php

declare(strict_types=1);

// Clean-URL router for the local PHP development server.
// Start with: php -S 127.0.0.1:8080 -t web web/router.php

$documentRoot = __DIR__;
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$path = rawurldecode((string) parse_url($requestUri, PHP_URL_PATH));
$query = (string) (parse_url($requestUri, PHP_URL_QUERY) ?? '');

if ($path === '/index.html' || $path === '/index') {
    header('Location: /'.($query !== '' ? '?'.$query : ''), true, 301);
    exit;
}

if ($path === '' || $path === '/') {
    header('Content-Type: text/html; charset=UTF-8');
    readfile($documentRoot.'/index.html');
    exit;
}

if ($path === '/gsm/dashboard') {
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store, private');
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Content-Type-Options: nosniff');
    readfile($documentRoot.'/gsm/register.html');
    exit;
}

if (preg_match('#^/(.+)/index(?:\.html)?$#i', $path, $matches) === 1) {
    header('Location: /'.trim($matches[1], '/').($query !== '' ? '?'.$query : ''), true, 301);
    exit;
}

if (str_ends_with($path, '/') && $path !== '/') {
    header('Location: '.rtrim($path, '/').($query !== '' ? '?'.$query : ''), true, 301);
    exit;
}

if (preg_match('/^\/(.+)\.html$/i', $path, $matches) === 1) {
    header('Location: /'.$matches[1].($query !== '' ? '?'.$query : ''), true, 301);
    exit;
}

$resolved = realpath($documentRoot.$path);
if ($resolved !== false && str_starts_with($resolved, $documentRoot.DIRECTORY_SEPARATOR) && is_file($resolved)) {
    return false;
}

$htmlFile = realpath($documentRoot.$path.'.html');
if ($htmlFile !== false && str_starts_with($htmlFile, $documentRoot.DIRECTORY_SEPARATOR) && is_file($htmlFile)) {
    $privatePage = $path === '/student' || $path === '/admin' || str_ends_with($path, '-admin') || str_contains($path, '-dev');
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    if ($privatePage) {
        header('Cache-Control: no-store, private');
        header('X-Robots-Tag: noindex, nofollow');
    }
    readfile($htmlFile);
    exit;
}

$directoryIndex = realpath($documentRoot.$path.'/index.html');
if ($directoryIndex !== false && str_starts_with($directoryIndex, $documentRoot.DIRECTORY_SEPARATOR) && is_file($directoryIndex)) {
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    readfile($directoryIndex);
    exit;
}

http_response_code(404);
header('Content-Type: text/plain; charset=UTF-8');
echo '404 Not Found';
