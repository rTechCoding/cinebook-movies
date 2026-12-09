<?php
declare(strict_types=1);

namespace CineBook\Services;

use CineBook\Core\Database;
use CineBook\Core\Security;
use PDO;

class SearchService
{
    public static function universalSearch(string $query, string $category = 'all', int $page = 1, array $filters = [], ?int $userId = null): array
    {
        $query = Security::cleanText($query, 180);
        $category = strtolower(trim($category ?: 'all'));
        $page = max(1, $page);

        if ($query === '') {
            return [
                'query' => '',
                'category' => $category,
                'movies' => [],
                'books' => [],
                'tv_shows' => [],
                'actors' => [],
                'directors' => [],
                'authors' => [],
                'genres' => [],
                'tmdb_configured' => TmdbService::isConfigured(),
                'total_results' => 0,
            ];
        }

        $results = [
            'query' => $query,
            'category' => $category,
            'page' => $page,
            'movies' => [],
            'books' => [],
            'tv_shows' => [],
            'actors' => [],
            'directors' => [],
            'authors' => [],
            'genres' => self::matchGenres($query),
            'tmdb_configured' => TmdbService::isConfigured(),
            'total_results' => 0,
        ];

        $year = (string) ($filters['year'] ?? '');
        $language = (string) ($filters['language'] ?? '');

        if (in_array($category, ['all', 'movies', 'genres'], true) && TmdbService::isConfigured()) {
            $mRes = TmdbService::searchMovies($query, $page, $year);
            if ($mRes['ok']) {
                $results['movies'] = $mRes['items'];
            }
        }

        if (in_array($category, ['all', 'books', 'genres'], true)) {
            $bRes = BooksService::searchBooks($query, $page, $category === 'all' ? 12 : 20, [
                'language' => $language,
                'year' => $year,
            ]);
            if ($bRes['ok']) {
                $results['books'] = $bRes['items'];
            }
        }

        if (in_array($category, ['all', 'authors'], true)) {
            $aRes = BooksService::listBooks(['author' => $query, 'page' => $page, 'limit' => 12]);
            if ($aRes['ok']) {
                $results['authors'] = $aRes['items'];
            }
        }

        if (in_array($category, ['all', 'tv'], true) && TmdbService::isConfigured()) {
            $tvRes = TmdbService::searchTvShows($query, $page);
            if ($tvRes['ok']) {
                $results['tv_shows'] = $tvRes['items'];
            }
        }

        if (in_array($category, ['all', 'actors'], true) && TmdbService::isConfigured()) {
            $actRes = TmdbService::searchPeople($query, $page, 'Acting');
            if ($actRes['ok']) {
                $results['actors'] = $actRes['items'];
            }
        }

        if (in_array($category, ['all', 'directors'], true) && TmdbService::isConfigured()) {
            $dirRes = TmdbService::searchPeople($query, $page, 'Directing');
            if ($dirRes['ok']) {
                $results['directors'] = $dirRes['items'];
            }
        }

        $total = count($results['movies'])
            + count($results['books'])
            + count($results['tv_shows'])
            + count($results['actors'])
            + count($results['directors'])
            + count($results['authors']);

        $results['total_results'] = $total;

        if ($page === 1) {
            self::recordSearch($userId, $query, $category, $total);
        }

        return $results;
    }

    public static function suggest(string $query, ?int $userId = null): array
    {
        $query = Security::cleanText($query, 100);
        if (mb_strlen($query) < 2) {
            return [
                'suggestions' => [],
                'recent' => self::recentSearches($userId, 6),
                'trending' => self::trendingSearches(8),
            ];
        }

        $suggestions = [];

        if (TmdbService::isConfigured()) {
            $mRes = TmdbService::searchMovies($query, 1);
            if ($mRes['ok']) {
                foreach (array_slice($mRes['items'], 0, 4) as $m) {
                    $suggestions[] = [
                        'id' => $m['id'],
                        'type' => 'movie',
                        'title' => $m['title'],
                        'subtitle' => $m['release_year'] ?: 'Movie',
                        'image' => $m['poster_url'],
                        'url' => '/movie/' . $m['id'],
                    ];
                }
            }
        }

        $bRes = BooksService::searchBooks($query, 1, 5);
        if ($bRes['ok']) {
            foreach (array_slice($bRes['items'], 0, 4) as $b) {
                $suggestions[] = [
                    'id' => $b['id'],
                    'type' => 'book',
                    'title' => $b['title'],
                    'subtitle' => !empty($b['authors']) ? implode(', ', array_slice($b['authors'], 0, 2)) : 'Book',
                    'image' => $b['cover_url'],
                    'url' => '/book/' . $b['id'],
                ];
            }
        }

        foreach (self::matchGenres($query) as $g) {
            $suggestions[] = [
                'id' => (string) $g['slug'],
                'type' => 'genre',
                'title' => $g['name'],
                'subtitle' => 'Genre / Category',
                'image' => null,
                'url' => $g['url'],
            ];
        }

        return [
            'suggestions' => array_slice($suggestions, 0, 10),
            'recent' => self::recentSearches($userId, 5),
            'trending' => self::trendingSearches(6),
        ];
    }

    public static function recentSearches(?int $userId, int $limit = 10): array
    {
        if ($userId === null) {
            return [];
        }
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('
            SELECT query, category, MAX(created_at) AS last_searched, MAX(results_count) AS results_count
            FROM search_history
            WHERE user_id = ?
            GROUP BY query, category
            ORDER BY last_searched DESC
            LIMIT ?
        ');
        $stmt->execute([$userId, $limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function trendingSearches(int $limit = 10): array
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('
            SELECT query, COUNT(*) AS hits
            FROM search_history
            GROUP BY query
            ORDER BY hits DESC
            LIMIT ?
        ');
        $stmt->execute([$limit]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($rows)) {
            return [
                ['query' => 'Dune', 'hits' => 1],
                ['query' => 'Interstellar', 'hits' => 1],
                ['query' => 'Atomic Habits', 'hits' => 1],
                ['query' => 'Christopher Nolan', 'hits' => 1],
                ['query' => 'Sci-Fi', 'hits' => 1],
                ['query' => 'The Hobbit', 'hits' => 1],
            ];
        }
        return $rows;
    }

    public static function clearHistory(int $userId): void
    {
        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM search_history WHERE user_id = ?')->execute([$userId]);
    }

    private static function recordSearch(?int $userId, string $query, string $category, int $count): void
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('INSERT INTO search_history (user_id, query, category, results_count, created_at) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$userId, $query, $category, $count, Database::nowUtc()]);
    }

    private static function matchGenres(string $query): array
    {
        $q = strtolower($query);
        $matched = [];
        foreach (TmdbService::GENRE_MAP as $gid => $gname) {
            if (str_contains(strtolower($gname), $q)) {
                $matched[] = [
                    'name' => $gname . ' Movies',
                    'slug' => 'movie-genre-' . $gid,
                    'url' => '/movies?genre=' . $gid,
                ];
            }
        }
        $bookCats = [
            'fiction' => 'Fiction Books',
            'non_fiction' => 'Non-Fiction Books',
            'science' => 'Science Books',
            'technology' => 'Technology Books',
            'business' => 'Business Books',
            'history' => 'History Books',
            'fantasy' => 'Fantasy Books',
            'mystery' => 'Mystery Books',
            'romance' => 'Romance Books',
            'self_development' => 'Self-Development Books',
            'educational' => 'Educational Books',
        ];
        foreach ($bookCats as $slug => $label) {
            if (str_contains(strtolower($label), $q)) {
                $matched[] = [
                    'name' => $label,
                    'slug' => 'book-cat-' . $slug,
                    'url' => '/books?category=' . $slug,
                ];
            }
        }
        return array_slice($matched, 0, 5);
    }
}
