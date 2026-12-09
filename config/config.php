<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';

define('APP_ROOT', dirname(__DIR__));
loadEnv(APP_ROOT . '/.env');

define('APP_NAME', (string) envValue('APP_NAME', 'CineBook'));
define('APP_ENV', (string) envValue('APP_ENV', 'local'));
define('APP_DEBUG', filter_var(envValue('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN));
define('APP_URL', rtrim((string) envValue('APP_URL', 'http://127.0.0.1:8080'), '/'));
define('APP_KEY', (string) envValue('APP_KEY', 'cinebook-default-dev-key-change-me'));

define('DB_DRIVER', strtolower((string) envValue('DB_DRIVER', 'sqlite')));
define('DB_HOST', (string) envValue('DB_HOST', '127.0.0.1'));
define('DB_PORT', (string) envValue('DB_PORT', '3306'));
define('DB_NAME', (string) envValue('DB_NAME', 'cinebook_db'));
define('DB_USER', (string) envValue('DB_USER', 'root'));
define('DB_PASS', (string) envValue('DB_PASS', ''));
define('DB_SQLITE_PATH', APP_ROOT . '/' . ltrim((string) envValue('DB_SQLITE_PATH', 'storage/database/cinebook.sqlite'), '/'));

define('TMDB_API_KEY', (string) envValue('TMDB_API_KEY', ''));
define('TMDB_LANGUAGE', (string) envValue('TMDB_LANGUAGE', 'en-US'));
define('GOOGLE_BOOKS_API_KEY', (string) envValue('GOOGLE_BOOKS_API_KEY', ''));
define('GOOGLE_CLIENT_ID', (string) envValue('GOOGLE_CLIENT_ID', ''));

define('API_CACHE_TTL', max(60, (int) envValue('API_CACHE_TTL', 900)));
define('SESSION_LIFETIME', max(1800, (int) envValue('SESSION_LIFETIME', 604800)));
define('RATE_LIMIT_MAX', max(20, (int) envValue('RATE_LIMIT_MAX', 180)));
define('RATE_LIMIT_WINDOW', max(10, (int) envValue('RATE_LIMIT_WINDOW', 60)));

define('STORAGE_PATH', APP_ROOT . '/storage');
define('CACHE_PATH', STORAGE_PATH . '/cache');
define('LOG_PATH', STORAGE_PATH . '/logs');
