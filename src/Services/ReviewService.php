<?php
declare(strict_types=1);

namespace CineBook\Services;

use CineBook\Core\Database;
use CineBook\Core\Response;
use CineBook\Core\Security;
use CineBook\Core\Validator;
use PDO;

class ReviewService
{
    public static function getForMedia(string $mediaType, string $externalId, ?int $currentUserId = null): array
    {
        if (!Validator::mediaType($mediaType) || !Validator::externalId($externalId)) {
            Response::error('Invalid media target.', 422, 'VALIDATION_ERROR');
        }

        $pdo = Database::pdo();
        $stmt = $pdo->prepare("
            SELECT r.id, r.user_id, r.media_type, r.external_id, r.item_title, r.title, r.content,
                   r.spoiler_warning, r.status, r.created_at, r.updated_at,
                   u.username, p.full_name, p.avatar_url,
                   rt.score AS user_rating
            FROM reviews r
            JOIN users u ON u.id = r.user_id
            LEFT JOIN user_profiles p ON p.user_id = u.id
            LEFT JOIN ratings rt ON rt.user_id = r.user_id AND rt.media_type = r.media_type AND rt.external_id = r.external_id
            WHERE r.media_type = ? AND r.external_id = ?
              AND (r.status = 'approved' OR r.user_id = ?)
            ORDER BY r.created_at DESC
        ");
        $stmt->execute([$mediaType, $externalId, $currentUserId ?? -1]);
        $reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($reviews as &$rev) {
            $rev['id'] = (int) $rev['id'];
            $rev['user_id'] = (int) $rev['user_id'];
            $rev['spoiler_warning'] = (bool) $rev['spoiler_warning'];
            $rev['user_rating'] = $rev['user_rating'] !== null ? (int) $rev['user_rating'] : null;
            $rev['is_owner'] = $currentUserId !== null && (int) $rev['user_id'] === $currentUserId;
        }

        $aggStmt = $pdo->prepare('SELECT COUNT(*) AS count, AVG(score) AS avg_score FROM ratings WHERE media_type = ? AND external_id = ?');
        $aggStmt->execute([$mediaType, $externalId]);
        $agg = $aggStmt->fetch(PDO::FETCH_ASSOC);

        $myRating = null;
        if ($currentUserId !== null) {
            $mr = $pdo->prepare('SELECT score FROM ratings WHERE user_id = ? AND media_type = ? AND external_id = ?');
            $mr->execute([$currentUserId, $mediaType, $externalId]);
            $val = $mr->fetchColumn();
            if ($val !== false) {
                $myRating = (int) $val;
            }
        }

        return [
            'reviews' => $reviews,
            'community_rating' => [
                'average' => $agg && $agg['avg_score'] !== null ? round((float) $agg['avg_score'], 1) : null,
                'count' => (int) ($agg['count'] ?? 0),
                'my_rating' => $myRating,
            ],
        ];
    }

    public static function rateMedia(int $userId, array $input): array
    {
        $type = (string) ($input['media_type'] ?? '');
        $extId = (string) ($input['external_id'] ?? '');
        $score = (int) ($input['score'] ?? 0);

        if (!Validator::mediaType($type) || !Validator::externalId($extId) || $score < 1 || $score > 10) {
            Response::error('Rating score must be between 1 and 10.', 422, 'VALIDATION_ERROR');
        }

        $pdo = Database::pdo();
        $now = Database::nowUtc();

        if (Database::driver() === 'mysql') {
            $stmt = $pdo->prepare('INSERT INTO ratings (user_id, media_type, external_id, score, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE score = VALUES(score), updated_at = VALUES(updated_at)');
        } else {
            $stmt = $pdo->prepare('INSERT INTO ratings (user_id, media_type, external_id, score, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?) ON CONFLICT(user_id, media_type, external_id) DO UPDATE SET score = excluded.score, updated_at = excluded.updated_at');
        }
        $stmt->execute([$userId, $type, $extId, $score, $now, $now]);

        return self::getForMedia($type, $extId, $userId)['community_rating'];
    }

    public static function createReview(int $userId, array $input): array
    {
        $type = (string) ($input['media_type'] ?? '');
        $extId = (string) ($input['external_id'] ?? '');
        $itemTitle = Security::cleanText((string) ($input['item_title'] ?? ''), 255);
        $title = Security::cleanText((string) ($input['title'] ?? ''), 180);
        $content = Security::cleanText((string) ($input['content'] ?? ''), 4000);
        $spoiler = !empty($input['spoiler_warning']) ? 1 : 0;

        if (!Validator::mediaType($type) || !Validator::externalId($extId) || $itemTitle === '' || mb_strlen($content) < 8) {
            Response::error('Please write at least 8 characters for your review.', 422, 'VALIDATION_ERROR');
        }

        $pdo = Database::pdo();
        $chk = $pdo->prepare('SELECT id FROM reviews WHERE user_id = ? AND media_type = ? AND external_id = ?');
        $chk->execute([$userId, $type, $extId]);
        if ($chk->fetch()) {
            Response::error('You have already reviewed this title. Edit your existing review instead.', 409, 'DUPLICATE_REVIEW');
        }

        $moderationRequired = SettingsHelper::get('enable_reviews_moderation', '0') === '1';
        $status = $moderationRequired ? 'pending' : 'approved';
        $now = Database::nowUtc();

        $pdo->prepare('INSERT INTO reviews (user_id, media_type, external_id, item_title, title, content, spoiler_warning, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$userId, $type, $extId, $itemTitle, $title, $content, $spoiler, $status, $now, $now]);

        if (isset($input['score']) && is_numeric($input['score'])) {
            $score = (int) $input['score'];
            if ($score >= 1 && $score <= 10) {
                self::rateMedia($userId, [
                    'media_type' => $type,
                    'external_id' => $extId,
                    'score' => $score,
                ]);
            }
        }

        return self::getForMedia($type, $extId, $userId);
    }

    public static function updateReview(int $userId, int $reviewId, array $input): array
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT * FROM reviews WHERE id = ? AND user_id = ?');
        $stmt->execute([$reviewId, $userId]);
        $rev = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$rev) {
            Response::error('Review not found or permission denied.', 404, 'NOT_FOUND');
        }

        $title = Security::cleanText((string) ($input['title'] ?? $rev['title']), 180);
        $content = Security::cleanText((string) ($input['content'] ?? ''), 4000);
        $spoiler = isset($input['spoiler_warning']) ? (!empty($input['spoiler_warning']) ? 1 : 0) : (int) $rev['spoiler_warning'];

        if (mb_strlen($content) < 8) {
            Response::error('Review content must be at least 8 characters.', 422, 'VALIDATION_ERROR');
        }

        $moderationRequired = SettingsHelper::get('enable_reviews_moderation', '0') === '1';
        $status = $moderationRequired ? 'pending' : 'approved';

        $pdo->prepare('UPDATE reviews SET title = ?, content = ?, spoiler_warning = ?, status = ?, updated_at = ? WHERE id = ?')
            ->execute([$title, $content, $spoiler, $status, Database::nowUtc(), $reviewId]);

        if (isset($input['score']) && is_numeric($input['score'])) {
            $score = (int) $input['score'];
            if ($score >= 1 && $score <= 10) {
                self::rateMedia($userId, [
                    'media_type' => $rev['media_type'],
                    'external_id' => $rev['external_id'],
                    'score' => $score,
                ]);
            }
        }

        return self::getForMedia($rev['media_type'], $rev['external_id'], $userId);
    }

    public static function deleteReview(int $userId, int $reviewId, bool $isAdmin = false): void
    {
        $pdo = Database::pdo();
        if ($isAdmin) {
            $pdo->prepare('DELETE FROM reviews WHERE id = ?')->execute([$reviewId]);
            return;
        }
        $stmt = $pdo->prepare('DELETE FROM reviews WHERE id = ? AND user_id = ?');
        $stmt->execute([$reviewId, $userId]);
        if ($stmt->rowCount() === 0) {
            Response::error('Review not found or permission denied.', 404, 'NOT_FOUND');
        }
    }
}
