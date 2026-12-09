<?php
declare(strict_types=1);

namespace CineBook\Services;

use CineBook\Core\Cache;
use CineBook\Core\HttpClient;

class TmdbService
{
    private const BASE_URL = 'https://api.themoviedb.org/3';
    private const IMG_POSTER = 'https://image.tmdb.org/t/p/w500';
    private const IMG_BACKDROP = 'https://image.tmdb.org/t/p/w1280';
    private const IMG_PROFILE = 'https://image.tmdb.org/t/p/w185';

    public const GENRE_MAP = [
        28 => 'Action',
        12 => 'Adventure',
        16 => 'Animation',
        35 => 'Comedy',
        80 => 'Crime',
        99 => 'Documentary',
        18 => 'Drama',
        10751 => 'Family',
        14 => 'Fantasy',
        36 => 'History',
        27 => 'Horror',
        10402 => 'Music',
        9648 => 'Mystery',
        10749 => 'Romance',
        878 => 'Sci-Fi',
        10770 => 'TV Movie',
        53 => 'Thriller',
        10752 => 'War',
        37 => 'Western',
    ];

    public const CATEGORY_ALIASES = [
        'trending' => ['type' => 'endpoint', 'path' => '/trending/movie/week'],
        'popular' => ['type' => 'endpoint', 'path' => '/movie/popular'],
        'top_rated' => ['type' => 'endpoint', 'path' => '/movie/top_rated'],
        'upcoming' => ['type' => 'endpoint', 'path' => '/movie/upcoming'],
        'now_playing' => ['type' => 'endpoint', 'path' => '/movie/now_playing'],
        'most_watched' => ['type' => 'discover', 'params' => ['sort_by' => 'vote_count.desc', 'vote_count.gte' => 500]],
        'action' => ['type' => 'discover', 'params' => ['with_genres' => '28']],
        'adventure' => ['type' => 'discover', 'params' => ['with_genres' => '12']],
        'comedy' => ['type' => 'discover', 'params' => ['with_genres' => '35']],
        'horror' => ['type' => 'discover', 'params' => ['with_genres' => '27']],
        'romance' => ['type' => 'discover', 'params' => ['with_genres' => '10749']],
        'sci-fi' => ['type' => 'discover', 'params' => ['with_genres' => '878']],
        'scifi' => ['type' => 'discover', 'params' => ['with_genres' => '878']],
        'thriller' => ['type' => 'discover', 'params' => ['with_genres' => '53']],
        'animated' => ['type' => 'discover', 'params' => ['with_genres' => '16']],
        'animation' => ['type' => 'discover', 'params' => ['with_genres' => '16']],
    ];

    public static function isConfigured(): bool
    {
        return SettingsHelper::tmdbApiKey() !== '';
    }

    public static function listMovies(array $filters = []): array
    {
        if (!self::isConfigured()) {
            return self::unconfiguredResponse();
        }

        $category = strtolower(trim((string) ($filters['category'] ?? 'popular')));
        $genre = trim((string) ($filters['genre'] ?? ''));
        $year = trim((string) ($filters['year'] ?? ''));
        $minRating = trim((string) ($filters['min_rating'] ?? ''));
        $language = trim((string) ($filters['language'] ?? ''));
        $sort = trim((string) ($filters['sort'] ?? 'popularity.desc'));
        $page = max(1, min(500, (int) ($filters['page'] ?? 1)));

        $hasDiscoverFilters = $genre !== '' || $year !== '' || $minRating !== '' || $language !== '' || ($sort !== '' && $sort !== 'popularity.desc');

        $params = [
            'page' => $page,
            'language' => TMDB_LANGUAGE,
            'include_adult' => 'false',
        ];

        $endpoint = '/discover/movie';

        if (!$hasDiscoverFilters && isset(self::CATEGORY_ALIASES[$category]) && self::CATEGORY_ALIASES[$category]['type'] === 'endpoint') {
            $endpoint = self::CATEGORY_ALIASES[$category]['path'];
        } else {
            if (isset(self::CATEGORY_ALIASES[$category]) && self::CATEGORY_ALIASES[$category]['type'] === 'discover') {
                $params = array_merge($params, self::CATEGORY_ALIASES[$category]['params']);
            }
            if ($genre !== '') {
                $params['with_genres'] = $genre;
            }
            if ($year !== '' && preg_match('/^\d{4}$/', $year)) {
                $params['primary_release_year'] = $year;
            }
            if ($minRating !== '' && is_numeric($minRating)) {
                $params['vote_average.gte'] = max(0, min(10, (float) $minRating));
                $params['vote_count.gte'] = 50;
            }
            if ($language !== '' && preg_match('/^[a-z]{2}$/', $language)) {
                $params['with_original_language'] = $language;
            }

            $allowedSorts = [
                'popularity.desc',
                'vote_average.desc',
                'primary_release_date.desc',
                'vote_count.desc',
                'original_title.asc',
            ];
            $params['sort_by'] = in_array($sort, $allowedSorts, true) ? $sort : ($params['sort_by'] ?? 'popularity.desc');
            if ($params['sort_by'] === 'vote_average.desc' && empty($params['vote_count.gte'])) {
                $params['vote_count.gte'] = 200;
            }
        }

        $res = self::request($endpoint, $params);
        if (!$res['ok']) {
            return [
                'configured' => true,
                'ok' => false,
                'error' => $res['error'],
                'items' => [],
                'page' => $page,
                'total_pages' => 1,
                'total_results' => 0,
            ];
        }

        $data = $res['data'];
        $items = array_map([self::class, 'normalizeMovieCard'], $data['results'] ?? []);
        if ($sort === 'title_asc' || $sort === 'original_title.asc') {
            usort($items, static fn(array $a, array $b): int => strcasecmp($a['title'], $b['title']));
        }

        return [
            'configured' => true,
            'ok' => true,
            'items' => $items,
            'page' => (int) ($data['page'] ?? $page),
            'total_pages' => min(500, (int) ($data['total_pages'] ?? 1)),
            'total_results' => (int) ($data['total_results'] ?? count($items)),
        ];
    }

    public static function getMovieDetails(int $movieId): array
    {
        if (!self::isConfigured()) {
            return self::unconfiguredResponse();
        }
        if ($movieId <= 0) {
            return ['configured' => true, 'ok' => false, 'error' => 'Invalid movie ID.'];
        }

        $res = self::request("/movie/{$movieId}", [
            'language' => TMDB_LANGUAGE,
            'append_to_response' => 'credits,videos,similar,recommendations,reviews,external_ids',
        ], 1800);

        if (!$res['ok']) {
            return ['configured' => true, 'ok' => false, 'error' => $res['error']];
        }

        $m = $res['data'];
        $credits = $m['credits'] ?? [];
        $cast = [];
        foreach (array_slice($credits['cast'] ?? [], 0, 18) as $person) {
            $cast[] = [
                'id' => (int) ($person['id'] ?? 0),
                'name' => (string) ($person['name'] ?? ''),
                'character' => (string) ($person['character'] ?? ''),
                'profile_url' => !empty($person['profile_path']) ? self::IMG_PROFILE . $person['profile_path'] : null,
            ];
        }

        $directors = [];
        $keyCrew = [];
        foreach ($credits['crew'] ?? [] as $crewMember) {
            $job = (string) ($crewMember['job'] ?? '');
            if ($job === 'Director') {
                $directors[] = [
                    'id' => (int) ($crewMember['id'] ?? 0),
                    'name' => (string) ($crewMember['name'] ?? ''),
                    'profile_url' => !empty($crewMember['profile_path']) ? self::IMG_PROFILE . $crewMember['profile_path'] : null,
                ];
            }
            if (in_array($job, ['Director', 'Screenplay', 'Writer', 'Producer', 'Director of Photography', 'Original Music Composer'], true) && count($keyCrew) < 10) {
                $keyCrew[] = [
                    'id' => (int) ($crewMember['id'] ?? 0),
                    'name' => (string) ($crewMember['name'] ?? ''),
                    'job' => $job,
                ];
            }
        }

        $videos = [];
        foreach ($m['videos']['results'] ?? [] as $vid) {
            if (($vid['site'] ?? '') === 'YouTube' && !empty($vid['key'])) {
                $videos[] = [
                    'id' => (string) ($vid['id'] ?? $vid['key']),
                    'name' => (string) ($vid['name'] ?? 'Trailer'),
                    'type' => (string) ($vid['type'] ?? 'Trailer'),
                    'official' => (bool) ($vid['official'] ?? false),
                    'key' => (string) $vid['key'],
                    'embed_url' => 'https://www.youtube-nocookie.com/embed/' . rawurlencode((string) $vid['key']) . '?autoplay=1&rel=0',
                    'watch_url' => 'https://www.youtube.com/watch?v=' . rawurlencode((string) $vid['key']),
                ];
            }
        }
        usort($videos, static function (array $a, array $b): int {
            $scoreA = ($a['type'] === 'Trailer' ? 10 : 0) + ($a['official'] ? 5 : 0);
            $scoreB = ($b['type'] === 'Trailer' ? 10 : 0) + ($b['official'] ? 5 : 0);
            return $scoreB <=> $scoreA;
        });

        $companies = [];
        foreach (array_slice($m['production_companies'] ?? [], 0, 8) as $comp) {
            $companies[] = [
                'id' => (int) ($comp['id'] ?? 0),
                'name' => (string) ($comp['name'] ?? ''),
                'origin_country' => (string) ($comp['origin_country'] ?? ''),
                'logo_url' => !empty($comp['logo_path']) ? self::IMG_PROFILE . $comp['logo_path'] : null,
            ];
        }

        $tmdbReviews = [];
        foreach (array_slice($m['reviews']['results'] ?? [], 0, 8) as $rev) {
            $tmdbReviews[] = [
                'id' => (string) ($rev['id'] ?? ''),
                'author' => (string) ($rev['author'] ?? 'TMDB User'),
                'rating' => $rev['author_details']['rating'] ?? null,
                'content' => (string) ($rev['content'] ?? ''),
                'created_at' => (string) ($rev['created_at'] ?? ''),
                'url' => (string) ($rev['url'] ?? ''),
                'source' => 'TMDB',
            ];
        }

        $genres = array_map(static fn(array $g): array => [
            'id' => (int) ($g['id'] ?? 0),
            'name' => (string) ($g['name'] ?? ''),
        ], $m['genres'] ?? []);

        return [
            'configured' => true,
            'ok' => true,
            'movie' => [
                'id' => (string) ($m['id'] ?? $movieId),
                'media_type' => 'movie',
                'title' => (string) ($m['title'] ?? ''),
                'original_title' => (string) ($m['original_title'] ?? ''),
                'tagline' => (string) ($m['tagline'] ?? ''),
                'overview' => (string) ($m['overview'] ?? ''),
                'release_date' => (string) ($m['release_date'] ?? ''),
                'release_year' => !empty($m['release_date']) ? substr((string) $m['release_date'], 0, 4) : '',
                'runtime' => isset($m['runtime']) ? (int) $m['runtime'] : null,
                'status' => (string) ($m['status'] ?? ''),
                'original_language' => (string) ($m['original_language'] ?? ''),
                'tmdb_rating' => isset($m['vote_average']) ? round((float) $m['vote_average'], 1) : null,
                'vote_count' => (int) ($m['vote_count'] ?? 0),
                'popularity' => isset($m['popularity']) ? round((float) $m['popularity'], 1) : 0,
                'imdb_id' => $m['external_ids']['imdb_id'] ?? ($m['imdb_id'] ?? null),
                'imdb_url' => !empty($m['external_ids']['imdb_id'] ?? $m['imdb_id'] ?? null)
                    ? 'https://www.imdb.com/title/' . rawurlencode((string) ($m['external_ids']['imdb_id'] ?? $m['imdb_id'])) . '/'
                    : null,
                'homepage' => SecuritySafeUrl($m['homepage'] ?? null),
                'poster_url' => !empty($m['poster_path']) ? self::IMG_POSTER . $m['poster_path'] : null,
                'backdrop_url' => !empty($m['backdrop_path']) ? self::IMG_BACKDROP . $m['backdrop_path'] : null,
                'genres' => $genres,
                'genre_names' => array_column($genres, 'name'),
                'directors' => $directors,
                'cast' => $cast,
                'crew' => $keyCrew,
                'production_companies' => $companies,
                'videos' => $videos,
                'primary_trailer' => $videos[0] ?? null,
                'similar' => array_map([self::class, 'normalizeMovieCard'], array_slice($m['similar']['results'] ?? [], 0, 12)),
                'recommendations' => array_map([self::class, 'normalizeMovieCard'], array_slice($m['recommendations']['results'] ?? [], 0, 12)),
                'tmdb_reviews' => $tmdbReviews,
            ],
        ];
    }

    public static function searchMovies(string $query, int $page = 1, string $year = ''): array
    {
        if (!self::isConfigured()) {
            return self::unconfiguredResponse();
        }
        $params = [
            'query' => $query,
            'page' => max(1, $page),
            'language' => TMDB_LANGUAGE,
            'include_adult' => 'false',
        ];
        if ($year !== '' && preg_match('/^\d{4}$/', $year)) {
            $params['primary_release_year'] = $year;
        }
        $res = self::request('/search/movie', $params, 300);
        if (!$res['ok']) {
            return ['configured' => true, 'ok' => false, 'error' => $res['error'], 'items' => []];
        }
        $data = $res['data'];
        return [
            'configured' => true,
            'ok' => true,
            'items' => array_map([self::class, 'normalizeMovieCard'], $data['results'] ?? []),
            'page' => (int) ($data['page'] ?? $page),
            'total_pages' => (int) ($data['total_pages'] ?? 1),
            'total_results' => (int) ($data['total_results'] ?? 0),
        ];
    }

    public static function searchTvShows(string $query, int $page = 1): array
    {
        if (!self::isConfigured()) {
            return self::unconfiguredResponse();
        }
        $res = self::request('/search/tv', [
            'query' => $query,
            'page' => max(1, $page),
            'language' => TMDB_LANGUAGE,
            'include_adult' => 'false',
        ], 300);

        if (!$res['ok']) {
            return ['configured' => true, 'ok' => false, 'error' => $res['error'], 'items' => []];
        }

        $items = [];
        foreach ($res['data']['results'] ?? [] as $tv) {
            $items[] = [
                'id' => (string) ($tv['id'] ?? ''),
                'media_type' => 'tv',
                'title' => (string) ($tv['name'] ?? ''),
                'overview' => (string) ($tv['overview'] ?? ''),
                'release_date' => (string) ($tv['first_air_date'] ?? ''),
                'release_year' => !empty($tv['first_air_date']) ? substr((string) $tv['first_air_date'], 0, 4) : '',
                'rating' => isset($tv['vote_average']) ? round((float) $tv['vote_average'], 1) : null,
                'poster_url' => !empty($tv['poster_path']) ? self::IMG_POSTER . $tv['poster_path'] : null,
                'backdrop_url' => !empty($tv['backdrop_path']) ? self::IMG_BACKDROP . $tv['backdrop_path'] : null,
                'genres' => [],
            ];
        }

        return [
            'configured' => true,
            'ok' => true,
            'items' => $items,
            'page' => (int) ($res['data']['page'] ?? $page),
            'total_pages' => (int) ($res['data']['total_pages'] ?? 1),
            'total_results' => (int) ($res['data']['total_results'] ?? count($items)),
        ];
    }

    public static function searchPeople(string $query, int $page = 1, ?string $departmentFilter = null): array
    {
        if (!self::isConfigured()) {
            return self::unconfiguredResponse();
        }
        $res = self::request('/search/person', [
            'query' => $query,
            'page' => max(1, $page),
            'language' => TMDB_LANGUAGE,
            'include_adult' => 'false',
        ], 300);

        if (!$res['ok']) {
            return ['configured' => true, 'ok' => false, 'error' => $res['error'], 'items' => []];
        }

        $items = [];
        foreach ($res['data']['results'] ?? [] as $person) {
            $dept = (string) ($person['known_for_department'] ?? '');
            if ($departmentFilter !== null && strcasecmp($dept, $departmentFilter) !== 0) {
                continue;
            }
            $knownFor = [];
            foreach ($person['known_for'] ?? [] as $kf) {
                $knownFor[] = [
                    'id' => (string) ($kf['id'] ?? ''),
                    'media_type' => (string) ($kf['media_type'] ?? 'movie'),
                    'title' => (string) ($kf['title'] ?? $kf['name'] ?? ''),
                ];
            }
            $items[] = [
                'id' => (string) ($person['id'] ?? ''),
                'media_type' => 'person',
                'name' => (string) ($person['name'] ?? ''),
                'department' => $dept,
                'popularity' => round((float) ($person['popularity'] ?? 0), 1),
                'profile_url' => !empty($person['profile_path']) ? self::IMG_PROFILE . $person['profile_path'] : null,
                'known_for' => $knownFor,
            ];
        }

        return [
            'configured' => true,
            'ok' => true,
            'items' => $items,
            'page' => (int) ($res['data']['page'] ?? $page),
            'total_pages' => (int) ($res['data']['total_pages'] ?? 1),
            'total_results' => count($items),
        ];
    }

    public static function normalizeMovieCard(array $m): array
    {
        $genreIds = $m['genre_ids'] ?? [];
        $genres = [];
        foreach ($genreIds as $gid) {
            if (isset(self::GENRE_MAP[(int) $gid])) {
                $genres[] = self::GENRE_MAP[(int) $gid];
            }
        }
        $releaseDate = (string) ($m['release_date'] ?? '');

        return [
            'id' => (string) ($m['id'] ?? ''),
            'media_type' => 'movie',
            'title' => (string) ($m['title'] ?? $m['original_title'] ?? 'Untitled'),
            'overview' => (string) ($m['overview'] ?? ''),
            'release_date' => $releaseDate,
            'release_year' => $releaseDate !== '' ? substr($releaseDate, 0, 4) : '',
            'rating' => isset($m['vote_average']) ? round((float) $m['vote_average'], 1) : null,
            'vote_count' => (int) ($m['vote_count'] ?? 0),
            'popularity' => isset($m['popularity']) ? round((float) $m['popularity'], 1) : 0,
            'language' => (string) ($m['original_language'] ?? ''),
            'genres' => $genres,
            'genre_ids' => $genreIds,
            'poster_url' => !empty($m['poster_path']) ? self::IMG_POSTER . $m['poster_path'] : null,
            'backdrop_url' => !empty($m['backdrop_path']) ? self::IMG_BACKDROP . $m['backdrop_path'] : null,
        ];
    }

    private static function request(string $endpoint, array $params = [], int $ttl = API_CACHE_TTL): array
    {
        $apiKey = SettingsHelper::tmdbApiKey();
        $params['api_key'] = $apiKey;
        $cacheKey = 'tmdb:' . $endpoint . ':' . http_build_query($params);

        $cached = Cache::get($cacheKey);
        if ($cached !== null) {
            return ['ok' => true, 'data' => $cached];
        }

        $url = self::BASE_URL . $endpoint . '?' . http_build_query($params);
        $res = HttpClient::getJson($url);
        if ($res['ok'] && is_array($res['data'])) {
            Cache::set($cacheKey, $res['data'], $ttl);
            return ['ok' => true, 'data' => $res['data']];
        }
        return ['ok' => false, 'error' => $res['error'] ?? 'TMDB request failed'];
    }

    private static function unconfiguredResponse(): array
    {
        return [
            'configured' => false,
            'ok' => false,
            'code' => 'TMDB_KEY_MISSING',
            'error' => 'TMDB API key is not configured yet. Add TMDB_API_KEY in .env or Admin Dashboard -> API Configuration to enable live movie discovery, ratings, cast, and trailers.',
            'items' => [],
            'page' => 1,
            'total_pages' => 1,
            'total_results' => 0,
        ];
    }
}

function SecuritySafeUrl(?string $url): ?string
{
    return \CineBook\Core\Security::sanitizeUrl($url);
}
