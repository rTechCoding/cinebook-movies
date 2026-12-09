<?php
declare(strict_types=1);

namespace CineBook\Services;

use CineBook\Core\Database;
use CineBook\Core\Response;
use CineBook\Core\Security;
use CineBook\Core\Validator;
use PDO;

class LibraryService
{
    public static function dashboard(int $userId): array
    {
        $pdo = Database::pdo();

        $favorites = self::listFavorites($userId);
        $watchlist = self::listWatchlist($userId);
        $readingList = self::listReadingList($userId);
        $watched = self::listWatchedMovies($userId);
        $completed = self::listCompletedBooks($userId);
        $recentlyViewed = self::listRecentlyViewed($userId, 20);
        $collections = self::listCollections($userId);
        $searchHistory = SearchService::recentSearches($userId, 15);
        $notifications = self::listNotifications($userId);

        $currentlyReading = array_values(array_filter(
            $readingList,
            static fn(array $b): bool => $b['status'] === 'currently_reading'
        ));

        return [
            'favorites' => $favorites,
            'watchlist' => $watchlist,
            'reading_list' => $readingList,
            'currently_reading' => $currentlyReading,
            'watched_movies' => $watched,
            'completed_books' => $completed,
            'recently_viewed' => $recentlyViewed,
            'collections' => $collections,
            'search_history' => $searchHistory,
            'notifications' => $notifications,
            'stats' => [
                'favorites_count' => count($favorites),
                'watchlist_count' => count($watchlist),
                'reading_list_count' => count($readingList),
                'currently_reading_count' => count($currentlyReading),
                'watched_count' => count($watched),
                'completed_books_count' => count($completed),
                'collections_count' => count($collections),
            ],
        ];
    }

    public static function userStateIndex(int $userId): array
    {
        $pdo = Database::pdo();
        $favs = $pdo->prepare('SELECT media_type, external_id FROM favorites WHERE user_id = ?');
        $favs->execute([$userId]);
        $favKeys = [];
        foreach ($favs->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $favKeys[] = $r['media_type'] . ':' . $r['external_id'];
        }

        $wl = $pdo->prepare('SELECT external_id FROM watchlists WHERE user_id = ?');
        $wl->execute([$userId]);
        $wlIds = $wl->fetchAll(PDO::FETCH_COLUMN);

        $rl = $pdo->prepare('SELECT external_id, status, progress_percent FROM reading_lists WHERE user_id = ?');
        $rl->execute([$userId]);
        $rlMap = [];
        foreach ($rl->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $rlMap[$r['external_id']] = [
                'status' => $r['status'],
                'progress_percent' => (int) $r['progress_percent'],
            ];
        }

        $wm = $pdo->prepare('SELECT external_id FROM watched_movies WHERE user_id = ?');
        $wm->execute([$userId]);
        $watchedIds = $wm->fetchAll(PDO::FETCH_COLUMN);

        $cb = $pdo->prepare('SELECT external_id FROM completed_books WHERE user_id = ?');
        $cb->execute([$userId]);
        $completedIds = $cb->fetchAll(PDO::FETCH_COLUMN);

        return [
            'favorites' => $favKeys,
            'watchlist' => array_map('strval', $wlIds),
            'reading_list' => $rlMap,
            'watched_movies' => array_map('strval', $watchedIds),
            'completed_books' => array_map('strval', $completedIds),
        ];
    }

    public static function listFavorites(int $userId): array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM favorites WHERE user_id = ? ORDER BY created_at DESC');
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function toggleFavorite(int $userId, array $input): array
    {
        $type = (string) ($input['media_type'] ?? '');
        $extId = (string) ($input['external_id'] ?? '');
        $title = Security::cleanText((string) ($input['title'] ?? ''), 255);
        if (!Validator::mediaType($type) || !Validator::externalId($extId) || $title === '') {
            Response::error('Invalid favorite item payload.', 422, 'VALIDATION_ERROR');
        }

        $pdo = Database::pdo();
        $chk = $pdo->prepare('SELECT id FROM favorites WHERE user_id = ? AND media_type = ? AND external_id = ?');
        $chk->execute([$userId, $type, $extId]);
        $existing = $chk->fetchColumn();

        if ($existing) {
            $pdo->prepare('DELETE FROM favorites WHERE id = ?')->execute([(int) $existing]);
            return ['active' => false];
        }

        $ins = $pdo->prepare('INSERT INTO favorites (user_id, media_type, external_id, title, subtitle, poster_url, release_year, rating, genres, notes, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $ins->execute([
            $userId,
            $type,
            $extId,
            $title,
            Security::cleanText((string) ($input['subtitle'] ?? ''), 255),
            Security::sanitizeUrl($input['poster_url'] ?? null),
            Security::cleanText((string) ($input['release_year'] ?? ''), 16),
            isset($input['rating']) && is_numeric($input['rating']) ? (float) $input['rating'] : null,
            Security::cleanText((string) ($input['genres'] ?? ''), 255),
            Security::cleanText((string) ($input['notes'] ?? ''), 1000),
            Database::nowUtc(),
        ]);

        return ['active' => true];
    }

    public static function listWatchlist(int $userId): array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM watchlists WHERE user_id = ? ORDER BY created_at DESC');
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function toggleWatchlist(int $userId, array $input): array
    {
        $extId = (string) ($input['external_id'] ?? '');
        $title = Security::cleanText((string) ($input['title'] ?? ''), 255);
        if (!Validator::externalId($extId) || $title === '') {
            Response::error('Invalid watchlist movie payload.', 422, 'VALIDATION_ERROR');
        }

        $pdo = Database::pdo();
        $chk = $pdo->prepare('SELECT id FROM watchlists WHERE user_id = ? AND external_id = ?');
        $chk->execute([$userId, $extId]);
        $existing = $chk->fetchColumn();

        if ($existing && empty($input['force_update'])) {
            $pdo->prepare('DELETE FROM watchlists WHERE id = ?')->execute([(int) $existing]);
            return ['active' => false];
        }

        $rawPriority = $input['priority'] ?? 'medium';
        $priority = in_array($rawPriority, ['low', 'medium', 'high'], true) ? $rawPriority : 'medium';
        $notes = Security::cleanText((string) ($input['notes'] ?? ''), 1000);
        $now = Database::nowUtc();

        if ($existing) {
            $pdo->prepare('UPDATE watchlists SET priority = ?, notes = ?, updated_at = ? WHERE id = ?')
                ->execute([$priority, $notes, $now, (int) $existing]);
            return ['active' => true];
        }

        $pdo->prepare('INSERT INTO watchlists (user_id, external_id, title, poster_url, release_year, rating, genres, priority, notes, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([
                $userId,
                $extId,
                $title,
                Security::sanitizeUrl($input['poster_url'] ?? null),
                Security::cleanText((string) ($input['release_year'] ?? ''), 16),
                isset($input['rating']) && is_numeric($input['rating']) ? (float) $input['rating'] : null,
                Security::cleanText((string) ($input['genres'] ?? ''), 255),
                $priority,
                $notes,
                $now,
                $now,
            ]);
        return ['active' => true];
    }

    public static function listReadingList(int $userId): array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM reading_lists WHERE user_id = ? ORDER BY updated_at DESC');
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function upsertReadingList(int $userId, array $input): array
    {
        $extId = (string) ($input['external_id'] ?? '');
        $title = Security::cleanText((string) ($input['title'] ?? ''), 255);
        if (!Validator::externalId($extId)) {
            Response::error('Invalid book identifier.', 422, 'VALIDATION_ERROR');
        }

        $pdo = Database::pdo();
        $chk = $pdo->prepare('SELECT * FROM reading_lists WHERE user_id = ? AND external_id = ?');
        $chk->execute([$userId, $extId]);
        $existing = $chk->fetch(PDO::FETCH_ASSOC);

        if (!empty($input['remove']) && $existing) {
            $pdo->prepare('DELETE FROM reading_lists WHERE id = ?')->execute([(int) $existing['id']]);
            return ['active' => false];
        }

        if ($existing && empty($input['force_update']) && !isset($input['status']) && !isset($input['current_page']) && !isset($input['notes'])) {
            $pdo->prepare('DELETE FROM reading_lists WHERE id = ?')->execute([(int) $existing['id']]);
            return ['active' => false];
        }

        $status = in_array(($input['status'] ?? ($existing['status'] ?? 'want_to_read')), ['want_to_read', 'currently_reading', 'paused'], true)
            ? ($input['status'] ?? ($existing['status'] ?? 'want_to_read'))
            : 'want_to_read';

        $totalPages = max(0, (int) ($input['total_pages'] ?? ($existing['total_pages'] ?? 0)));
        $currentPage = max(0, (int) ($input['current_page'] ?? ($existing['current_page'] ?? 0)));
        if ($totalPages > 0 && $currentPage > $totalPages) {
            $currentPage = $totalPages;
        }
        $progress = $totalPages > 0
            ? (int) min(100, round(($currentPage / $totalPages) * 100))
            : Validator::intRange($input['progress_percent'] ?? ($existing['progress_percent'] ?? 0), 0, 100, 0);

        $notes = isset($input['notes'])
            ? Security::cleanText((string) $input['notes'], 1500)
            : (string) ($existing['notes'] ?? '');
        $now = Database::nowUtc();

        if ($existing) {
            $pdo->prepare('UPDATE reading_lists SET status = ?, current_page = ?, total_pages = ?, progress_percent = ?, notes = ?, updated_at = ? WHERE id = ?')
                ->execute([$status, $currentPage, $totalPages, $progress, $notes, $now, (int) $existing['id']]);
            return ['active' => true, 'status' => $status, 'progress_percent' => $progress];
        }

        if ($title === '') {
            Response::error('Book title is required.', 422, 'VALIDATION_ERROR');
        }

        $pdo->prepare('INSERT INTO reading_lists (user_id, external_id, title, author, cover_url, published_year, rating, category, status, current_page, total_pages, progress_percent, notes, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([
                $userId,
                $extId,
                $title,
                Security::cleanText((string) ($input['author'] ?? ''), 255),
                Security::sanitizeUrl($input['cover_url'] ?? null),
                Security::cleanText((string) ($input['published_year'] ?? ''), 16),
                isset($input['rating']) && is_numeric($input['rating']) ? (float) $input['rating'] : null,
                Security::cleanText((string) ($input['category'] ?? ''), 120),
                $status,
                $currentPage,
                $totalPages,
                $progress,
                $notes,
                $now,
                $now,
            ]);

        return ['active' => true, 'status' => $status, 'progress_percent' => $progress];
    }

    public static function listWatchedMovies(int $userId): array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM watched_movies WHERE user_id = ? ORDER BY watched_at DESC');
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function toggleWatchedMovie(int $userId, array $input): array
    {
        $extId = (string) ($input['external_id'] ?? '');
        $title = Security::cleanText((string) ($input['title'] ?? ''), 255);
        if (!Validator::externalId($extId) || $title === '') {
            Response::error('Invalid watched movie payload.', 422, 'VALIDATION_ERROR');
        }
        $pdo = Database::pdo();
        $chk = $pdo->prepare('SELECT id FROM watched_movies WHERE user_id = ? AND external_id = ?');
        $chk->execute([$userId, $extId]);
        $existing = $chk->fetchColumn();
        if ($existing && empty($input['force_update'])) {
            $pdo->prepare('DELETE FROM watched_movies WHERE id = ?')->execute([(int) $existing]);
            return ['watched' => false];
        }
        $notes = Security::cleanText((string) ($input['personal_notes'] ?? ''), 1000);
        if ($existing) {
            $pdo->prepare('UPDATE watched_movies SET personal_notes = ? WHERE id = ?')->execute([$notes, (int) $existing]);
            return ['watched' => true];
        }
        $pdo->prepare('INSERT INTO watched_movies (user_id, external_id, title, poster_url, release_year, genres, personal_notes, watched_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([
                $userId,
                $extId,
                $title,
                Security::sanitizeUrl($input['poster_url'] ?? null),
                Security::cleanText((string) ($input['release_year'] ?? ''), 16),
                Security::cleanText((string) ($input['genres'] ?? ''), 255),
                $notes,
                Database::nowUtc(),
            ]);
        return ['watched' => true];
    }

    public static function listCompletedBooks(int $userId): array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM completed_books WHERE user_id = ? ORDER BY completed_at DESC');
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function toggleCompletedBook(int $userId, array $input): array
    {
        $extId = (string) ($input['external_id'] ?? '');
        $title = Security::cleanText((string) ($input['title'] ?? ''), 255);
        if (!Validator::externalId($extId) || $title === '') {
            Response::error('Invalid completed book payload.', 422, 'VALIDATION_ERROR');
        }
        $pdo = Database::pdo();
        $chk = $pdo->prepare('SELECT id FROM completed_books WHERE user_id = ? AND external_id = ?');
        $chk->execute([$userId, $extId]);
        $existing = $chk->fetchColumn();
        if ($existing && empty($input['force_update'])) {
            $pdo->prepare('DELETE FROM completed_books WHERE id = ?')->execute([(int) $existing]);
            return ['completed' => false];
        }
        $notes = Security::cleanText((string) ($input['personal_notes'] ?? ''), 1000);
        if ($existing) {
            $pdo->prepare('UPDATE completed_books SET personal_notes = ? WHERE id = ?')->execute([$notes, (int) $existing]);
            return ['completed' => true];
        }
        $pdo->prepare('INSERT INTO completed_books (user_id, external_id, title, author, cover_url, category, personal_notes, completed_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([
                $userId,
                $extId,
                $title,
                Security::cleanText((string) ($input['author'] ?? ''), 255),
                Security::sanitizeUrl($input['cover_url'] ?? null),
                Security::cleanText((string) ($input['category'] ?? ''), 120),
                $notes,
                Database::nowUtc(),
            ]);
        return ['completed' => true];
    }

    public static function listCollections(int $userId): array
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT * FROM collections WHERE user_id = ? ORDER BY created_at DESC');
        $stmt->execute([$userId]);
        $collections = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($collections as &$col) {
            $itemsStmt = $pdo->prepare('SELECT * FROM collection_items WHERE collection_id = ? ORDER BY added_at DESC');
            $itemsStmt->execute([(int) $col['id']]);
            $col['items'] = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);
        }
        return $collections;
    }

    public static function createCollection(int $userId, array $input): array
    {
        $name = Security::cleanText((string) ($input['name'] ?? ''), 120);
        if ($name === '') {
            Response::error('Collection name is required.', 422, 'VALIDATION_ERROR');
        }
        $desc = Security::cleanText((string) ($input['description'] ?? ''), 500);
        $rawScope = $input['media_scope'] ?? 'mixed';
        $scope = in_array($rawScope, ['mixed', 'movie', 'book'], true) ? $rawScope : 'mixed';
        $isPublic = !empty($input['is_public']) ? 1 : 0;
        $now = Database::nowUtc();

        $pdo = Database::pdo();
        $chk = $pdo->prepare('SELECT id FROM collections WHERE user_id = ? AND LOWER(name) = LOWER(?)');
        $chk->execute([$userId, $name]);
        if ($chk->fetch()) {
            Response::error('You already have a collection with this name.', 409, 'DUPLICATE_COLLECTION');
        }

        $pdo->prepare('INSERT INTO collections (user_id, name, description, media_scope, is_public, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$userId, $name, $desc, $scope, $isPublic, $now, $now]);
        $id = (int) $pdo->lastInsertId();

        return ['id' => $id, 'name' => $name, 'description' => $desc, 'media_scope' => $scope, 'items' => []];
    }

    public static function addCollectionItem(int $userId, int $collectionId, array $input): array
    {
        $pdo = Database::pdo();
        $own = $pdo->prepare('SELECT id FROM collections WHERE id = ? AND user_id = ?');
        $own->execute([$collectionId, $userId]);
        if (!$own->fetch()) {
            Response::error('Collection not found.', 404, 'NOT_FOUND');
        }

        $type = (string) ($input['media_type'] ?? '');
        $extId = (string) ($input['external_id'] ?? '');
        $title = Security::cleanText((string) ($input['title'] ?? ''), 255);
        if (!Validator::mediaType($type) || !Validator::externalId($extId) || $title === '') {
            Response::error('Invalid item for collection.', 422, 'VALIDATION_ERROR');
        }

        $insertIgnore = Database::insertIgnoreClause();
        $stmt = $pdo->prepare("{$insertIgnore} INTO collection_items (collection_id, media_type, external_id, title, subtitle, poster_url, note, added_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $collectionId,
            $type,
            $extId,
            $title,
            Security::cleanText((string) ($input['subtitle'] ?? ''), 255),
            Security::sanitizeUrl($input['poster_url'] ?? null),
            Security::cleanText((string) ($input['note'] ?? ''), 500),
            Database::nowUtc(),
        ]);

        return ['added' => true];
    }

    public static function removeCollectionItem(int $userId, int $collectionId, int $itemId): void
    {
        $pdo = Database::pdo();
        $own = $pdo->prepare('SELECT id FROM collections WHERE id = ? AND user_id = ?');
        $own->execute([$collectionId, $userId]);
        if (!$own->fetch()) {
            Response::error('Collection not found.', 404, 'NOT_FOUND');
        }
        $pdo->prepare('DELETE FROM collection_items WHERE id = ? AND collection_id = ?')->execute([$itemId, $collectionId]);
    }

    public static function deleteCollection(int $userId, int $collectionId): void
    {
        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM collections WHERE id = ? AND user_id = ?')->execute([$collectionId, $userId]);
    }

    public static function recordRecentlyViewed(int $userId, array $input): void
    {
        $type = (string) ($input['media_type'] ?? '');
        $extId = (string) ($input['external_id'] ?? '');
        $title = Security::cleanText((string) ($input['title'] ?? ''), 255);
        if (!Validator::mediaType($type) || !Validator::externalId($extId) || $title === '') {
            return;
        }
        $pdo = Database::pdo();
        $now = Database::nowUtc();
        $sub = Security::cleanText((string) ($input['subtitle'] ?? ''), 255);
        $poster = Security::sanitizeUrl($input['poster_url'] ?? null);
        $genres = Security::cleanText((string) ($input['genres'] ?? ''), 255);

        if (Database::driver() === 'mysql') {
            $stmt = $pdo->prepare('INSERT INTO recently_viewed (user_id, media_type, external_id, title, subtitle, poster_url, genres, viewed_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE title = VALUES(title), poster_url = VALUES(poster_url), genres = VALUES(genres), viewed_at = VALUES(viewed_at)');
        } else {
            $stmt = $pdo->prepare('INSERT INTO recently_viewed (user_id, media_type, external_id, title, subtitle, poster_url, genres, viewed_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT(user_id, media_type, external_id) DO UPDATE SET title = excluded.title, poster_url = excluded.poster_url, genres = excluded.genres, viewed_at = excluded.viewed_at');
        }
        $stmt->execute([$userId, $type, $extId, $title, $sub, $poster, $genres, $now]);
    }

    public static function listRecentlyViewed(int $userId, int $limit = 16): array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM recently_viewed WHERE user_id = ? ORDER BY viewed_at DESC LIMIT ?');
        $stmt->execute([$userId, $limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function listNotifications(int $userId): array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 20');
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function markNotificationsRead(int $userId): void
    {
        Database::pdo()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?')->execute([$userId]);
    }
}
