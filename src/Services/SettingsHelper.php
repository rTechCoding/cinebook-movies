<?php
declare(strict_types=1);

namespace CineBook\Services;

use CineBook\Core\Database;
use CineBook\Core\Security;
use PDO;

class SettingsHelper
{
    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $pdo = Database::pdo();
        $rows = $pdo->query('SELECT setting_key, setting_value, is_secret FROM site_settings')->fetchAll(PDO::FETCH_ASSOC);
        $settings = [];
        foreach ($rows as $row) {
            $val = (string) ($row['setting_value'] ?? '');
            if ((int) $row['is_secret'] === 1 && $val !== '') {
                $val = Security::decryptSecret($val);
            }
            $settings[$row['setting_key']] = $val;
        }
        self::$cache = $settings;
        return $settings;
    }

    public static function get(string $key, string $default = ''): string
    {
        $all = self::all();
        return isset($all[$key]) && $all[$key] !== '' ? (string) $all[$key] : $default;
    }

    public static function set(string $key, string $value, bool $isSecret = false): void
    {
        $pdo = Database::pdo();
        $stored = $isSecret && $value !== '' ? Security::encryptSecret($value) : $value;
        $now = Database::nowUtc();

        if (Database::driver() === 'mysql') {
            $stmt = $pdo->prepare('INSERT INTO site_settings (setting_key, setting_value, is_secret, updated_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), is_secret = VALUES(is_secret), updated_at = VALUES(updated_at)');
            $stmt->execute([$key, $stored, $isSecret ? 1 : 0, $now]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO site_settings (setting_key, setting_value, is_secret, updated_at) VALUES (?, ?, ?, ?) ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value, is_secret = excluded.is_secret, updated_at = excluded.updated_at');
            $stmt->execute([$key, $stored, $isSecret ? 1 : 0, $now]);
        }
        self::$cache = null;
    }

    public static function tmdbApiKey(): string
    {
        $dbKey = self::get('tmdb_api_key', '');
        return $dbKey !== '' ? $dbKey : TMDB_API_KEY;
    }

    public static function googleBooksApiKey(): string
    {
        $dbKey = self::get('google_books_api_key', '');
        return $dbKey !== '' ? $dbKey : GOOGLE_BOOKS_API_KEY;
    }

    public static function publicSettings(): array
    {
        return [
            'site_name' => self::get('site_name', APP_NAME),
            'site_tagline' => self::get('site_tagline', 'Movies, Books & Smart 5D Discovery Platform'),
            'hero_autoplay_ms' => (int) self::get('hero_autoplay_ms', '7000'),
            'enable_registration' => self::get('enable_registration', '1') === '1',
            'contact_email' => self::get('contact_email', 'support@cinebook.app'),
            'tmdb_configured' => self::tmdbApiKey() !== '',
            'google_books_key_configured' => self::googleBooksApiKey() !== '',
            'google_oauth_enabled' => GOOGLE_CLIENT_ID !== '',
            'google_client_id' => GOOGLE_CLIENT_ID,
        ];
    }
}
