<?php
declare(strict_types=1);

namespace CineBook\Core;

use PDO;

class Security
{
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? '') === '443');

        $sessionDir = STORAGE_PATH . DIRECTORY_SEPARATOR . 'sessions';
        if (!is_dir($sessionDir)) {
            @mkdir($sessionDir, 0775, true);
        }
        if (is_dir($sessionDir)) {
            session_save_path($sessionDir);
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.gc_maxlifetime', (string) SESSION_LIFETIME);

        session_name('CINEBOOK_SESSID');
        session_set_cookie_params([
            'lifetime' => SESSION_LIFETIME,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();

        if (!isset($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
    }

    public static function csrfToken(): string
    {
        self::startSession();
        if (empty($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf_token'];
    }

    public static function verifyCsrf(?string $provided = null): void
    {
        self::startSession();
        $token = $provided
            ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)
            ?? ($_POST['_csrf'] ?? null);

        $expected = $_SESSION['_csrf_token'] ?? '';
        if (!is_string($token) || $token === '' || !hash_equals($expected, $token)) {
            Response::error('Invalid or missing CSRF security token. Please refresh and try again.', 419, 'CSRF_INVALID');
        }
    }

    public static function clientIp(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    }

    public static function enforceRateLimit(string $scope = 'api', int $maxHits = RATE_LIMIT_MAX, int $windowSec = RATE_LIMIT_WINDOW): void
    {
        $pdo = Database::pdo();
        $now = time();
        $ip = self::clientIp();
        $bucket = $scope . ':' . hash('sha256', $ip);

        // Periodic cleanup (1% chance)
        if (random_int(1, 100) === 1) {
            $cutoff = $now - ($windowSec * 2);
            $del = $pdo->prepare('DELETE FROM rate_limits WHERE window_start < ?');
            $del->execute([$cutoff]);
        }

        $stmt = $pdo->prepare('SELECT hits, window_start FROM rate_limits WHERE bucket_key = ?');
        $stmt->execute([$bucket]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row || ($now - (int) $row['window_start']) >= $windowSec) {
            if (Database::driver() === 'mysql') {
                $up = $pdo->prepare('INSERT INTO rate_limits (bucket_key, hits, window_start) VALUES (?, 1, ?) ON DUPLICATE KEY UPDATE hits = 1, window_start = VALUES(window_start)');
                $up->execute([$bucket, $now]);
            } else {
                $up = $pdo->prepare('INSERT INTO rate_limits (bucket_key, hits, window_start) VALUES (?, 1, ?) ON CONFLICT(bucket_key) DO UPDATE SET hits = 1, window_start = excluded.window_start');
                $up->execute([$bucket, $now]);
            }
            return;
        }

        $hits = (int) $row['hits'] + 1;
        if ($hits > $maxHits) {
            Response::error('Rate limit exceeded. Please wait a moment before trying again.', 429, 'RATE_LIMITED');
        }

        $upd = $pdo->prepare('UPDATE rate_limits SET hits = ? WHERE bucket_key = ?');
        $upd->execute([$hits, $bucket]);
    }

    public static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 11]);
    }

    public static function verifyPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public static function cleanText(?string $value, int $maxLength = 5000): string
    {
        if ($value === null) {
            return '';
        }
        $stripped = trim(strip_tags($value));
        return mb_substr($stripped, 0, $maxLength, 'UTF-8');
    }

    public static function sanitizeUrl(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }
        $trimmed = trim($url);
        if ($trimmed === '') {
            return null;
        }
        if (!filter_var($trimmed, FILTER_VALIDATE_URL)) {
            return null;
        }
        $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return null;
        }
        return $trimmed;
    }

    public static function encryptSecret(string $plaintext): string
    {
        if ($plaintext === '') {
            return '';
        }
        $key = hash('sha256', APP_KEY, true);
        $iv = random_bytes(16);
        $cipher = openssl_encrypt($plaintext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) {
            return '';
        }
        $hmac = hash_hmac('sha256', $iv . $cipher, $key, true);
        return 'enc:' . base64_encode($iv . $hmac . $cipher);
    }

    public static function decryptSecret(string $stored): string
    {
        if ($stored === '') {
            return '';
        }
        if (!str_starts_with($stored, 'enc:')) {
            return $stored;
        }
        $raw = base64_decode(substr($stored, 4), true);
        if ($raw === false || strlen($raw) < 49) {
            return '';
        }
        $key = hash('sha256', APP_KEY, true);
        $iv = substr($raw, 0, 16);
        $hmac = substr($raw, 16, 32);
        $cipher = substr($raw, 48);
        $calc = hash_hmac('sha256', $iv . $cipher, $key, true);
        if (!hash_equals($hmac, $calc)) {
            return '';
        }
        $plain = openssl_decrypt($cipher, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        return $plain === false ? '' : $plain;
    }

    public static function maskSecret(string $secret): string
    {
        $len = strlen($secret);
        if ($len === 0) {
            return '';
        }
        if ($len <= 6) {
            return str_repeat('*', $len);
        }
        return substr($secret, 0, 3) . str_repeat('*', max(4, $len - 7)) . substr($secret, -4);
    }
}
