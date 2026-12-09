<?php
declare(strict_types=1);

namespace CineBook\Services;

use CineBook\Core\Cache;
use CineBook\Core\Database;
use CineBook\Core\Response;
use CineBook\Core\Security;
use CineBook\Core\Validator;
use PDO;

class AdminService
{
    public static function overview(): array
    {
        $pdo = Database::pdo();
        $counts = [
            'users' => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
            'active_users' => (int) $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'active'")->fetchColumn(),
            'reviews' => (int) $pdo->query('SELECT COUNT(*) FROM reviews')->fetchColumn(),
            'pending_reviews' => (int) $pdo->query("SELECT COUNT(*) FROM reviews WHERE status = 'pending'")->fetchColumn(),
            'ratings' => (int) $pdo->query('SELECT COUNT(*) FROM ratings')->fetchColumn(),
            'favorites' => (int) $pdo->query('SELECT COUNT(*) FROM favorites')->fetchColumn(),
            'watchlists' => (int) $pdo->query('SELECT COUNT(*) FROM watchlists')->fetchColumn(),
            'reading_lists' => (int) $pdo->query('SELECT COUNT(*) FROM reading_lists')->fetchColumn(),
            'searches' => (int) $pdo->query('SELECT COUNT(*) FROM search_history')->fetchColumn(),
            'open_messages' => (int) $pdo->query("SELECT COUNT(*) FROM contact_messages WHERE status = 'open'")->fetchColumn(),
        ];

        $recentUsers = $pdo->query('
            SELECT u.id, u.username, u.email, u.role, u.status, u.email_verified, u.created_at, u.last_login_at, p.full_name
            FROM users u
            LEFT JOIN user_profiles p ON p.user_id = u.id
            ORDER BY u.created_at DESC LIMIT 12
        ')->fetchAll(PDO::FETCH_ASSOC);

        $topSearches = $pdo->query('
            SELECT query, COUNT(*) AS hits, MAX(created_at) AS last_at
            FROM search_history
            GROUP BY query
            ORDER BY hits DESC
            LIMIT 10
        ')->fetchAll(PDO::FETCH_ASSOC);

        return [
            'counts' => $counts,
            'recent_users' => $recentUsers,
            'top_searches' => $topSearches,
            'api_status' => [
                'tmdb_configured' => TmdbService::isConfigured(),
                'tmdb_key_masked' => Security::maskSecret(SettingsHelper::tmdbApiKey()),
                'google_books_key_masked' => Security::maskSecret(SettingsHelper::googleBooksApiKey()),
                'db_driver' => Database::driver(),
            ],
        ];
    }

    public static function listUsers(string $search = ''): array
    {
        $pdo = Database::pdo();
        if ($search !== '') {
            $like = '%' . $search . '%';
            $stmt = $pdo->prepare('
                SELECT u.id, u.username, u.email, u.role, u.status, u.email_verified, u.created_at, u.last_login_at, p.full_name
                FROM users u LEFT JOIN user_profiles p ON p.user_id = u.id
                WHERE u.username LIKE ? OR u.email LIKE ? OR p.full_name LIKE ?
                ORDER BY u.created_at DESC LIMIT 100
            ');
            $stmt->execute([$like, $like, $like]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        return $pdo->query('
            SELECT u.id, u.username, u.email, u.role, u.status, u.email_verified, u.created_at, u.last_login_at, p.full_name
            FROM users u LEFT JOIN user_profiles p ON p.user_id = u.id
            ORDER BY u.created_at DESC LIMIT 100
        ')->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function updateUser(int $adminId, int $targetUserId, array $input): void
    {
        $pdo = Database::pdo();
        $role = $input['role'] ?? null;
        $status = $input['status'] ?? null;

        if ($targetUserId === $adminId && ($status === 'suspended' || $status === 'banned' || $role === 'user')) {
            Response::error('You cannot suspend or demote your own active admin account.', 400, 'SELF_LOCKOUT');
        }

        $sets = [];
        $params = [];
        if ($role !== null && in_array($role, ['user', 'moderator', 'admin'], true)) {
            $sets[] = 'role = ?';
            $params[] = $role;
        }
        if ($status !== null && in_array($status, ['active', 'suspended', 'banned'], true)) {
            $sets[] = 'status = ?';
            $params[] = $status;
        }

        if (empty($sets)) {
            Response::error('No valid user update fields supplied.', 422, 'VALIDATION_ERROR');
        }
        $sets[] = 'updated_at = ?';
        $params[] = Database::nowUtc();
        $params[] = $targetUserId;

        $pdo->prepare('UPDATE users SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($params);
    }

    public static function listReviews(string $status = 'all'): array
    {
        $pdo = Database::pdo();
        $sql = '
            SELECT r.*, u.username, u.email
            FROM reviews r
            JOIN users u ON u.id = r.user_id
        ';
        $params = [];
        if (in_array($status, ['approved', 'pending', 'rejected'], true)) {
            $sql .= ' WHERE r.status = ?';
            $params[] = $status;
        }
        $sql .= ' ORDER BY r.created_at DESC LIMIT 100';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function moderateReview(int $reviewId, string $status, string $note = ''): void
    {
        if (!in_array($status, ['approved', 'pending', 'rejected'], true)) {
            Response::error('Invalid review status.', 422, 'VALIDATION_ERROR');
        }
        Database::pdo()->prepare('UPDATE reviews SET status = ?, moderation_note = ?, updated_at = ? WHERE id = ?')
            ->execute([$status, Security::cleanText($note, 255), Database::nowUtc(), $reviewId]);
    }

    public static function listFeatured(?string $type = null): array
    {
        $pdo = Database::pdo();
        if ($type !== null && Validator::mediaType($type)) {
            $stmt = $pdo->prepare('SELECT * FROM featured_content WHERE media_type = ? ORDER BY sort_order ASC, created_at DESC');
            $stmt->execute([$type]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        return $pdo->query('SELECT * FROM featured_content ORDER BY sort_order ASC, created_at DESC')->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function upsertFeatured(int $adminId, array $input): array
    {
        $type = (string) ($input['media_type'] ?? '');
        $extId = (string) ($input['external_id'] ?? '');
        $title = Security::cleanText((string) ($input['title'] ?? ''), 255);
        if (!Validator::mediaType($type) || !Validator::externalId($extId) || $title === '') {
            Response::error('Valid media_type, external_id, and title are required.', 422, 'VALIDATION_ERROR');
        }

        $subtitle = Security::cleanText((string) ($input['subtitle'] ?? ''), 255);
        $desc = Security::cleanText((string) ($input['description'] ?? ''), 1500);
        $backdrop = Security::sanitizeUrl($input['backdrop_url'] ?? null);
        $poster = Security::sanitizeUrl($input['poster_url'] ?? null);
        $badge = Security::cleanText((string) ($input['badge'] ?? 'Editor\'s Pick'), 64);
        $order = (int) ($input['sort_order'] ?? 0);
        $active = isset($input['is_active']) ? (!empty($input['is_active']) ? 1 : 0) : 1;
        $now = Database::nowUtc();

        $pdo = Database::pdo();
        if (Database::driver() === 'mysql') {
            $stmt = $pdo->prepare('INSERT INTO featured_content (media_type, external_id, title, subtitle, description, backdrop_url, poster_url, badge, sort_order, is_active, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE title = VALUES(title), subtitle = VALUES(subtitle), description = VALUES(description), backdrop_url = VALUES(backdrop_url), poster_url = VALUES(poster_url), badge = VALUES(badge), sort_order = VALUES(sort_order), is_active = VALUES(is_active)');
        } else {
            $stmt = $pdo->prepare('INSERT INTO featured_content (media_type, external_id, title, subtitle, description, backdrop_url, poster_url, badge, sort_order, is_active, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT(media_type, external_id) DO UPDATE SET title = excluded.title, subtitle = excluded.subtitle, description = excluded.description, backdrop_url = excluded.backdrop_url, poster_url = excluded.poster_url, badge = excluded.badge, sort_order = excluded.sort_order, is_active = excluded.is_active');
        }
        $stmt->execute([$type, $extId, $title, $subtitle, $desc, $backdrop, $poster, $badge, $order, $active, $adminId, $now]);

        return self::listFeatured();
    }

    public static function deleteFeatured(int $id): void
    {
        Database::pdo()->prepare('DELETE FROM featured_content WHERE id = ?')->execute([$id]);
    }

    public static function getSettingsForAdmin(): array
    {
        $all = SettingsHelper::all();
        $tmdb = SettingsHelper::tmdbApiKey();
        $gb = SettingsHelper::googleBooksApiKey();

        return [
            'site_name' => $all['site_name'] ?? APP_NAME,
            'site_tagline' => $all['site_tagline'] ?? 'Movies, Books & Smart 5D Discovery Platform',
            'hero_autoplay_ms' => (int) ($all['hero_autoplay_ms'] ?? 7000),
            'enable_registration' => ($all['enable_registration'] ?? '1') === '1',
            'enable_reviews_moderation' => ($all['enable_reviews_moderation'] ?? '0') === '1',
            'contact_email' => $all['contact_email'] ?? 'support@cinebook.app',
            'tmdb_configured' => $tmdb !== '',
            'tmdb_key_masked' => Security::maskSecret($tmdb),
            'google_books_key_configured' => $gb !== '',
            'google_books_key_masked' => Security::maskSecret($gb),
        ];
    }

    public static function updateSettings(array $input): array
    {
        if (isset($input['site_name'])) {
            SettingsHelper::set('site_name', Security::cleanText((string) $input['site_name'], 100), false);
        }
        if (isset($input['site_tagline'])) {
            SettingsHelper::set('site_tagline', Security::cleanText((string) $input['site_tagline'], 200), false);
        }
        if (isset($input['hero_autoplay_ms'])) {
            $ms = Validator::intRange($input['hero_autoplay_ms'], 3000, 20000, 7000);
            SettingsHelper::set('hero_autoplay_ms', (string) $ms, false);
        }
        if (isset($input['enable_registration'])) {
            SettingsHelper::set('enable_registration', !empty($input['enable_registration']) ? '1' : '0', false);
        }
        if (isset($input['enable_reviews_moderation'])) {
            SettingsHelper::set('enable_reviews_moderation', !empty($input['enable_reviews_moderation']) ? '1' : '0', false);
        }
        if (isset($input['contact_email']) && Validator::email((string) $input['contact_email'])) {
            SettingsHelper::set('contact_email', strtolower(trim((string) $input['contact_email'])), false);
        }

        if (isset($input['tmdb_api_key']) && trim((string) $input['tmdb_api_key']) !== '') {
            SettingsHelper::set('tmdb_api_key', trim((string) $input['tmdb_api_key']), true);
            Cache::clearAll();
        }
        if (isset($input['google_books_api_key']) && trim((string) $input['google_books_api_key']) !== '') {
            SettingsHelper::set('google_books_api_key', trim((string) $input['google_books_api_key']), true);
            Cache::clearAll();
        }

        return self::getSettingsForAdmin();
    }

    public static function listContactMessages(): array
    {
        return Database::pdo()->query('SELECT * FROM contact_messages ORDER BY created_at DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function updateContactStatus(int $id, string $status): void
    {
        if (!in_array($status, ['open', 'reviewed', 'resolved'], true)) {
            Response::error('Invalid contact status.', 422, 'VALIDATION_ERROR');
        }
        Database::pdo()->prepare('UPDATE contact_messages SET status = ? WHERE id = ?')->execute([$status, $id]);
    }
}
