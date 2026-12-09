<?php
declare(strict_types=1);

namespace CineBook\Core;

class Cache
{
    public static function get(string $key): mixed
    {
        $file = self::pathFor($key);
        if (!is_file($file)) {
            return null;
        }
        $raw = @file_get_contents($file);
        if ($raw === false) {
            return null;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !isset($decoded['expires_at']) || !array_key_exists('payload', $decoded)) {
            @unlink($file);
            return null;
        }
        if (time() > (int) $decoded['expires_at']) {
            @unlink($file);
            return null;
        }
        return $decoded['payload'];
    }

    public static function set(string $key, mixed $payload, int $ttl = API_CACHE_TTL): void
    {
        if (!is_dir(CACHE_PATH)) {
            @mkdir(CACHE_PATH, 0775, true);
        }
        $file = self::pathFor($key);
        $data = json_encode([
            'expires_at' => time() + $ttl,
            'payload' => $payload,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($data !== false) {
            @file_put_contents($file, $data, LOCK_EX);
        }
    }

    public static function clearAll(): int
    {
        if (!is_dir(CACHE_PATH)) {
            return 0;
        }
        $files = glob(CACHE_PATH . '/*.json') ?: [];
        $count = 0;
        foreach ($files as $file) {
            if (@unlink($file)) {
                $count++;
            }
        }
        return $count;
    }

    private static function pathFor(string $key): string
    {
        return CACHE_PATH . '/' . hash('sha256', $key) . '.json';
    }
}
