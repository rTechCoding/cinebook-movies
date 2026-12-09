<?php
declare(strict_types=1);

/**
 * Router script for PHP built-in development server:
 * php -S 127.0.0.1:8080 -t public public/router.php
 */
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$publicFile = __DIR__ . $uriPath;

if ($uriPath !== '/' && is_file($publicFile)) {
    return false;
}

require __DIR__ . '/index.php';
