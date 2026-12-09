<?php
declare(strict_types=1);

namespace CineBook\Controllers;

use CineBook\Core\Cache;
use CineBook\Core\Database;
use CineBook\Core\Response;
use CineBook\Core\Security;
use CineBook\Core\Validator;
use CineBook\Services\AdminService;
use CineBook\Services\AuthService;
use CineBook\Services\BooksService;
use CineBook\Services\LibraryService;
use CineBook\Services\RecommendationService;
use CineBook\Services\ReviewService;
use CineBook\Services\SearchService;
use CineBook\Services\SettingsHelper;
use CineBook\Services\TmdbService;

class ApiRouter
{
    public static function dispatch(string $method, string $apiPath): never
    {
        Security::startSession();
        Security::enforceRateLimit('api');

        $method = strtoupper($method);
        $path = '/' . trim($apiPath, '/');
        $body = self::readJsonBody();

        // Enforce CSRF on all state-changing requests
        if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            Security::verifyCsrf($body['_csrf'] ?? null);
        }

        // 1. Bootstrap & Home
        if ($method === 'GET' && $path === '/bootstrap') {
            $user = AuthService::currentUser();
            $userId = $user ? (int) $user['id'] : null;
            Response::ok([
                'csrf_token' => Security::csrfToken(),
                'user' => $user,
                'settings' => SettingsHelper::publicSettings(),
                'library_index' => $userId ? LibraryService::userStateIndex($userId) : null,
                'notifications' => $userId ? LibraryService::listNotifications($userId) : [],
            ]);
        }

        if ($method === 'GET' && $path === '/home') {
            $userId = AuthService::currentUserId();
            $trendingMovies = TmdbService::listMovies(['category' => 'trending', 'page' => 1]);
            $topRatedMovies = TmdbService::listMovies(['category' => 'top_rated', 'page' => 1]);
            $trendingBooks = BooksService::listBooks(['category' => 'trending', 'limit' => 12]);
            $popularBooks = BooksService::listBooks(['category' => 'popular', 'limit' => 12]);
            $featured = self::buildHeroSlides($trendingMovies['items'] ?? [], $popularBooks['items'] ?? ($trendingBooks['items'] ?? []));
            $popularIds = array_column($popularBooks['items'] ?? [], 'id');
            $trendingUnique = array_values(array_filter(
                $trendingBooks['items'] ?? [],
                static fn(array $b): bool => !in_array($b['id'], $popularIds, true)
            ));
            $guestRecBooks = count($trendingUnique) >= 5
                ? array_slice($trendingUnique, 5, 10)
                : array_slice($popularBooks['items'] ?? [], 5, 10);
            if (empty($guestRecBooks)) {
                $guestRecBooks = array_slice($popularBooks['items'] ?? [], 0, 10);
            }
            $recs = $userId !== null
                ? RecommendationService::forUser($userId)
                : [
                    'personalized' => false,
                    'reasons' => [
                        'movies' => 'Sign in and save favorites to personalize your movie feed',
                        'books' => 'Sign in and track books to unlock personalized recommendations',
                    ],
                    'movies' => array_slice($topRatedMovies['items'] ?? [], 0, 10),
                    'books' => $guestRecBooks,
                ];

            Response::ok([
                'hero_slides' => $featured,
                'tmdb_configured' => TmdbService::isConfigured(),
                'trending_movies' => $trendingMovies['items'] ?? [],
                'popular_movies' => $trendingMovies['items'] ?? [],
                'top_rated_movies' => $topRatedMovies['items'] ?? [],
                'trending_books' => $trendingBooks['items'] ?? [],
                'popular_books' => $popularBooks['items'] ?? [],
                'recommendations' => $recs,
            ]);
        }

        // 2. Authentication & Profile
        if ($method === 'POST' && $path === '/auth/register') {
            Response::created(AuthService::register($body), 'Account created successfully.');
        }
        if ($method === 'POST' && $path === '/auth/login') {
            Response::ok(AuthService::login($body), 'Welcome back to CineBook!');
        }
        if ($method === 'POST' && $path === '/auth/google') {
            Response::ok(AuthService::googleSignIn($body), 'Signed in with Google.');
        }
        if ($method === 'POST' && $path === '/auth/logout') {
            AuthService::logout();
            Response::ok([
                'logged_out' => true,
                'csrf_token' => Security::csrfToken(),
            ], 'Logged out successfully.');
        }
        if ($method === 'POST' && $path === '/auth/verify-email') {
            AuthService::verifyEmail((string) ($body['token'] ?? ''));
            Response::ok(['verified' => true], 'Email verified successfully.');
        }
        if ($method === 'POST' && $path === '/auth/forgot-password') {
            Response::ok(AuthService::requestPasswordReset((string) ($body['email'] ?? '')), 'If that email exists, recovery instructions have been prepared.');
        }
        if ($method === 'POST' && $path === '/auth/reset-password') {
            AuthService::resetPassword((string) ($body['token'] ?? ''), (string) ($body['password'] ?? ''));
            Response::ok(['reset' => true], 'Password updated. You may now log in.');
        }
        if ($method === 'PUT' && $path === '/profile') {
            $user = AuthService::requireUser();
            Response::ok(AuthService::updateProfile((int) $user['id'], $body), 'Profile updated.');
        }
        if ($method === 'PUT' && $path === '/preferences') {
            $user = AuthService::requireUser();
            Response::ok(AuthService::updatePreferences((int) $user['id'], $body), 'Preferences saved.');
        }
        if ($method === 'PUT' && $path === '/password') {
            $user = AuthService::requireUser();
            AuthService::changePassword((int) $user['id'], (string) ($body['current_password'] ?? ''), (string) ($body['new_password'] ?? ''));
            Response::ok(['updated' => true], 'Password updated successfully.');
        }

        // 3. Movies & Books Discovery
        if ($method === 'GET' && $path === '/movies') {
            Response::ok(TmdbService::listMovies($_GET));
        }

        if ($method === 'GET' && preg_match('#^/movies/(\d+)$#', $path, $m)) {
            $movieId = (int) $m[1];
            $res = TmdbService::getMovieDetails($movieId);
            if (!$res['ok']) {
                $status = ($res['code'] ?? '') === 'TMDB_KEY_MISSING' ? 200 : 404;
                if ($status === 200) {
                    Response::ok($res);
                }
                Response::error($res['error'] ?? 'Movie not found.', $status, 'MOVIE_NOT_FOUND');
            }
            $userId = AuthService::currentUserId();
            if ($userId !== null && !empty($res['movie'])) {
                $mv = $res['movie'];
                LibraryService::recordRecentlyViewed($userId, [
                    'media_type' => 'movie',
                    'external_id' => $mv['id'],
                    'title' => $mv['title'],
                    'subtitle' => $mv['release_year'],
                    'poster_url' => $mv['poster_url'],
                    'genres' => implode(', ', $mv['genre_names'] ?? []),
                ]);
            }
            $community = ReviewService::getForMedia('movie', (string) $movieId, $userId);
            $res['community'] = $community;
            Response::ok($res);
        }

        if ($method === 'GET' && $path === '/books') {
            Response::ok(BooksService::listBooks($_GET));
        }

        if ($method === 'GET' && preg_match('#^/books/([a-zA-Z0-9_\-]+)$#', $path, $m)) {
            $bookId = $m[1];
            $res = BooksService::getBookDetails($bookId);
            if (!$res['ok']) {
                Response::error($res['error'] ?? 'Book not found.', 404, 'BOOK_NOT_FOUND');
            }
            $userId = AuthService::currentUserId();
            if ($userId !== null && !empty($res['book'])) {
                $bk = $res['book'];
                LibraryService::recordRecentlyViewed($userId, [
                    'media_type' => 'book',
                    'external_id' => $bk['id'],
                    'title' => $bk['title'],
                    'subtitle' => implode(', ', array_slice($bk['authors'] ?? [], 0, 2)),
                    'poster_url' => $bk['cover_url'],
                    'genres' => implode(', ', array_slice($bk['categories'] ?? [], 0, 3)),
                ]);
            }
            $community = ReviewService::getForMedia('book', $bookId, $userId);
            $res['community'] = $community;
            Response::ok($res);
        }

        // 4. Universal Smart Search
        if ($method === 'GET' && $path === '/search') {
            $userId = AuthService::currentUserId();
            $query = (string) ($_GET['q'] ?? '');
            $category = (string) ($_GET['category'] ?? 'all');
            $page = (int) ($_GET['page'] ?? 1);
            Response::ok(SearchService::universalSearch($query, $category, $page, $_GET, $userId));
        }
        if ($method === 'GET' && $path === '/search/suggest') {
            $userId = AuthService::currentUserId();
            Response::ok(SearchService::suggest((string) ($_GET['q'] ?? ''), $userId));
        }
        if ($method === 'DELETE' && $path === '/search/history') {
            $user = AuthService::requireUser();
            SearchService::clearHistory((int) $user['id']);
            Response::ok(['cleared' => true], 'Search history cleared.');
        }

        // 5. Recommendations
        if ($method === 'GET' && $path === '/recommendations') {
            Response::ok(RecommendationService::forUser(AuthService::currentUserId()));
        }

        // 6. Personal Library
        if ($method === 'GET' && $path === '/library') {
            $user = AuthService::requireUser();
            $uid = (int) $user['id'];
            $dash = LibraryService::dashboard($uid);
            $dash['recommendations'] = RecommendationService::forUser($uid);
            Response::ok($dash);
        }
        if ($method === 'POST' && $path === '/library/favorites/toggle') {
            $user = AuthService::requireUser();
            Response::ok(LibraryService::toggleFavorite((int) $user['id'], $body));
        }
        if ($method === 'POST' && $path === '/library/watchlist/toggle') {
            $user = AuthService::requireUser();
            Response::ok(LibraryService::toggleWatchlist((int) $user['id'], $body));
        }
        if ($method === 'POST' && $path === '/library/reading-list') {
            $user = AuthService::requireUser();
            Response::ok(LibraryService::upsertReadingList((int) $user['id'], $body));
        }
        if ($method === 'POST' && $path === '/library/watched/toggle') {
            $user = AuthService::requireUser();
            Response::ok(LibraryService::toggleWatchedMovie((int) $user['id'], $body));
        }
        if ($method === 'POST' && $path === '/library/completed/toggle') {
            $user = AuthService::requireUser();
            Response::ok(LibraryService::toggleCompletedBook((int) $user['id'], $body));
        }
        if ($method === 'POST' && $path === '/library/collections') {
            $user = AuthService::requireUser();
            Response::created(LibraryService::createCollection((int) $user['id'], $body), 'Collection created.');
        }
        if ($method === 'DELETE' && preg_match('#^/library/collections/(\d+)$#', $path, $m)) {
            $user = AuthService::requireUser();
            LibraryService::deleteCollection((int) $user['id'], (int) $m[1]);
            Response::ok(['deleted' => true]);
        }
        if ($method === 'POST' && preg_match('#^/library/collections/(\d+)/items$#', $path, $m)) {
            $user = AuthService::requireUser();
            Response::ok(LibraryService::addCollectionItem((int) $user['id'], (int) $m[1], $body), 'Added to collection.');
        }
        if ($method === 'DELETE' && preg_match('#^/library/collections/(\d+)/items/(\d+)$#', $path, $m)) {
            $user = AuthService::requireUser();
            LibraryService::removeCollectionItem((int) $user['id'], (int) $m[1], (int) $m[2]);
            Response::ok(['removed' => true]);
        }
        if ($method === 'POST' && $path === '/notifications/read') {
            $user = AuthService::requireUser();
            LibraryService::markNotificationsRead((int) $user['id']);
            Response::ok(['read' => true]);
        }

        // 7. Reviews & Ratings
        if ($method === 'GET' && $path === '/reviews') {
            Response::ok(ReviewService::getForMedia(
                (string) ($_GET['media_type'] ?? ''),
                (string) ($_GET['external_id'] ?? ''),
                AuthService::currentUserId()
            ));
        }
        if ($method === 'POST' && $path === '/reviews') {
            $user = AuthService::requireUser();
            Response::created(ReviewService::createReview((int) $user['id'], $body), 'Review submitted.');
        }
        if ($method === 'PUT' && preg_match('#^/reviews/(\d+)$#', $path, $m)) {
            $user = AuthService::requireUser();
            Response::ok(ReviewService::updateReview((int) $user['id'], (int) $m[1], $body), 'Review updated.');
        }
        if ($method === 'DELETE' && preg_match('#^/reviews/(\d+)$#', $path, $m)) {
            $user = AuthService::requireUser();
            ReviewService::deleteReview((int) $user['id'], (int) $m[1], $user['role'] === 'admin');
            Response::ok(['deleted' => true], 'Review deleted.');
        }
        if ($method === 'POST' && $path === '/ratings') {
            $user = AuthService::requireUser();
            Response::ok(ReviewService::rateMedia((int) $user['id'], $body), 'Rating saved.');
        }

        // 8. Contact Form
        if ($method === 'POST' && $path === '/contact') {
            $missing = Validator::requireFields($body, ['name', 'email', 'subject', 'message']);
            if (!empty($missing)) {
                Response::error('Please complete all fields.', 422, 'VALIDATION_ERROR');
            }
            $email = strtolower(trim((string) $body['email']));
            if (!Validator::email($email)) {
                Response::error('Please enter a valid email address.', 422, 'INVALID_EMAIL');
            }
            $pdo = Database::pdo();
            $pdo->prepare('INSERT INTO contact_messages (user_id, name, email, subject, message, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([
                    AuthService::currentUserId(),
                    Security::cleanText((string) $body['name'], 120),
                    $email,
                    Security::cleanText((string) $body['subject'], 200),
                    Security::cleanText((string) $body['message'], 3000),
                    'open',
                    Database::nowUtc(),
                ]);
            Response::created(['sent' => true], 'Your message has been received. Our team will respond shortly.');
        }

        // 9. Admin Panel APIs
        if (str_starts_with($path, '/admin')) {
            $admin = AuthService::requireAdmin();
            $adminId = (int) $admin['id'];

            if ($method === 'GET' && $path === '/admin/overview') {
                Response::ok(AdminService::overview());
            }
            if ($method === 'GET' && $path === '/admin/users') {
                Response::ok(AdminService::listUsers((string) ($_GET['q'] ?? '')));
            }
            if ($method === 'PUT' && preg_match('#^/admin/users/(\d+)$#', $path, $m)) {
                AdminService::updateUser($adminId, (int) $m[1], $body);
                Response::ok(['updated' => true], 'User updated.');
            }
            if ($method === 'GET' && $path === '/admin/reviews') {
                Response::ok(AdminService::listReviews((string) ($_GET['status'] ?? 'all')));
            }
            if ($method === 'PUT' && preg_match('#^/admin/reviews/(\d+)$#', $path, $m)) {
                AdminService::moderateReview((int) $m[1], (string) ($body['status'] ?? 'approved'), (string) ($body['moderation_note'] ?? ''));
                Response::ok(['updated' => true], 'Review status updated.');
            }
            if ($method === 'DELETE' && preg_match('#^/admin/reviews/(\d+)$#', $path, $m)) {
                ReviewService::deleteReview($adminId, (int) $m[1], true);
                Response::ok(['deleted' => true], 'Review deleted.');
            }
            if ($method === 'GET' && $path === '/admin/featured') {
                Response::ok(AdminService::listFeatured($_GET['type'] ?? null));
            }
            if ($method === 'POST' && $path === '/admin/featured') {
                Response::created(AdminService::upsertFeatured($adminId, $body), 'Featured content saved.');
            }
            if ($method === 'DELETE' && preg_match('#^/admin/featured/(\d+)$#', $path, $m)) {
                AdminService::deleteFeatured((int) $m[1]);
                Response::ok(['deleted' => true], 'Featured entry removed.');
            }
            if ($method === 'GET' && $path === '/admin/settings') {
                Response::ok(AdminService::getSettingsForAdmin());
            }
            if ($method === 'PUT' && $path === '/admin/settings') {
                Response::ok(AdminService::updateSettings($body), 'Settings updated.');
            }
            if ($method === 'POST' && $path === '/admin/cache/clear') {
                $cleared = Cache::clearAll();
                Response::ok(['cleared_files' => $cleared], "Cleared {$cleared} cached API files.");
            }
            if ($method === 'GET' && $path === '/admin/messages') {
                Response::ok(AdminService::listContactMessages());
            }
            if ($method === 'PUT' && preg_match('#^/admin/messages/(\d+)$#', $path, $m)) {
                AdminService::updateContactStatus((int) $m[1], (string) ($body['status'] ?? 'reviewed'));
                Response::ok(['updated' => true]);
            }
        }

        Response::error('API endpoint not found: ' . $path, 404, 'ENDPOINT_NOT_FOUND');
    }

    private static function buildHeroSlides(array $movieItems = [], array $bookItems = []): array
    {
        $slides = [];

        // 1. Admin curated active featured items
        $curated = AdminService::listFeatured();
        foreach ($curated as $fc) {
            if ((int) ($fc['is_active'] ?? 1) !== 1) {
                continue;
            }
            $slides[] = [
                'id' => $fc['external_id'],
                'media_type' => $fc['media_type'],
                'title' => $fc['title'],
                'subtitle' => $fc['subtitle'] ?: ($fc['media_type'] === 'movie' ? 'Featured Movie' : 'Featured Book'),
                'description' => $fc['description'],
                'backdrop_url' => $fc['backdrop_url'] ?: $fc['poster_url'],
                'poster_url' => $fc['poster_url'],
                'badge' => $fc['badge'] ?: 'Featured Pick',
                'rating' => null,
                'year' => '',
                'genres' => [],
            ];
        }

        // 2. Live TMDB trending movies
        foreach (array_slice($movieItems, 0, 4) as $m) {
            $slides[] = [
                'id' => $m['id'],
                'media_type' => 'movie',
                'title' => $m['title'],
                'subtitle' => 'Trending Movie',
                'description' => $m['overview'],
                'backdrop_url' => $m['backdrop_url'] ?: $m['poster_url'],
                'poster_url' => $m['poster_url'],
                'badge' => 'Trending Cinema',
                'rating' => $m['rating'],
                'year' => $m['release_year'],
                'genres' => $m['genres'],
            ];
        }

        // 3. Live Book picks (Google Books / Open Library)
        foreach (array_slice($bookItems, 0, 3) as $b) {
            $cover = $b['hero_cover_url'] ?? $b['cover_url'];
            $slides[] = [
                'id' => $b['id'],
                'media_type' => 'book',
                'title' => $b['title'],
                'subtitle' => !empty($b['authors']) ? implode(', ', array_slice($b['authors'], 0, 2)) : 'Featured Book',
                'description' => $b['description'] ?: 'Explore this acclaimed title in the CineBook digital reading library.',
                'backdrop_url' => $cover,
                'poster_url' => $cover,
                'badge' => 'Featured Book',
                'rating' => $b['rating'],
                'year' => $b['published_year'],
                'genres' => $b['categories'],
            ];
        }

        return array_slice($slides, 0, 7);
    }

    private static function readJsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return $_POST ?: [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : ($_POST ?: []);
    }
}
