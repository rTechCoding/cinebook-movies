<?php
declare(strict_types=1);

namespace CineBook\Services;

use CineBook\Core\Cache;
use CineBook\Core\HttpClient;

class BooksService
{
    private const GOOGLE_BOOKS_URL = 'https://www.googleapis.com/books/v1/volumes';
    private const OPEN_LIBRARY_SEARCH = 'https://openlibrary.org/search.json';
    private const OPEN_LIBRARY_TRENDING = 'https://openlibrary.org/trending/daily.json';

    public const CATEGORY_QUERIES = [
        'trending' => ['source' => 'openlibrary_trending', 'q' => 'subject:fiction'],
        'popular' => ['q' => 'bestselling award winning books'],
        'best_sellers' => ['q' => 'new york times bestseller'],
        'new_releases' => ['q' => 'subject:fiction', 'orderBy' => 'newest'],
        'fiction' => ['q' => 'subject:fiction'],
        'non_fiction' => ['q' => 'subject:nonfiction'],
        'science' => ['q' => 'subject:science'],
        'technology' => ['q' => 'subject:technology OR subject:computers'],
        'business' => ['q' => 'subject:business & economics'],
        'history' => ['q' => 'subject:history'],
        'fantasy' => ['q' => 'subject:fantasy'],
        'mystery' => ['q' => 'subject:mystery'],
        'romance' => ['q' => 'subject:romance'],
        'self_development' => ['q' => 'subject:self-help OR personal growth'],
        'educational' => ['q' => 'subject:education OR textbook'],
    ];

    public static function listBooks(array $filters = []): array
    {
        $category = strtolower(trim((string) ($filters['category'] ?? 'popular')));
        $query = trim((string) ($filters['q'] ?? ''));
        $author = trim((string) ($filters['author'] ?? ''));
        $genre = trim((string) ($filters['genre'] ?? ''));
        $language = trim((string) ($filters['language'] ?? ''));
        $year = trim((string) ($filters['year'] ?? ''));
        $minRating = trim((string) ($filters['min_rating'] ?? ''));
        $availability = trim((string) ($filters['availability'] ?? ''));
        $sort = trim((string) ($filters['sort'] ?? 'relevance'));
        $page = max(1, min(50, (int) ($filters['page'] ?? 1)));
        $limit = max(6, min(40, (int) ($filters['limit'] ?? 20)));

        $hasCustomFilter = $query !== '' || $author !== '' || $genre !== '' || $language !== '' || $year !== '' || $availability !== '';

        // Use Open Library daily trending when category is trending and no overriding filters
        if ($category === 'trending' && !$hasCustomFilter && $page === 1) {
            $olTrending = self::fetchOpenLibraryTrending($limit);
            if ($olTrending['ok'] && !empty($olTrending['items'])) {
                $items = $olTrending['items'];
                $items = self::applyPostFilters($items, $minRating, $year, $sort);
                return [
                    'ok' => true,
                    'source' => 'open_library',
                    'items' => $items,
                    'page' => 1,
                    'total_pages' => 5,
                    'total_results' => count($items),
                ];
            }
        }

        // Build Google Books query string
        $qParts = [];
        if ($query !== '') {
            $qParts[] = $query;
        } elseif (isset(self::CATEGORY_QUERIES[$category])) {
            $qParts[] = self::CATEGORY_QUERIES[$category]['q'];
        } else {
            $qParts[] = 'subject:fiction';
        }

        if ($author !== '') {
            $qParts[] = 'inauthor:' . $author;
        }
        if ($genre !== '') {
            $qParts[] = 'subject:' . $genre;
        }

        $gbParams = [
            'q' => implode(' ', $qParts),
            'startIndex' => ($page - 1) * $limit,
            'maxResults' => min(40, $limit),
            'printType' => 'books',
        ];

        if ($sort === 'newest' || (($category === 'new_releases') && $sort === 'relevance')) {
            $gbParams['orderBy'] = 'newest';
        } else {
            $gbParams['orderBy'] = 'relevance';
        }

        if ($language !== '' && preg_match('/^[a-z]{2}$/', $language)) {
            $gbParams['langRestrict'] = $language;
        }
        if (in_array($availability, ['free-ebooks', 'paid-ebooks', 'ebooks', 'partial', 'full'], true)) {
            $gbParams['filter'] = $availability;
        }

        $gbRes = self::googleBooksRequest($gbParams);
        $items = [];
        $totalItems = 0;

        if ($gbRes['ok'] && !empty($gbRes['data']['items'])) {
            foreach ($gbRes['data']['items'] as $vol) {
                $items[] = self::normalizeGoogleVolume($vol);
            }
            $totalItems = (int) ($gbRes['data']['totalItems'] ?? count($items));
        } else {
            // Fallback seamlessly to Open Library Search API (always free, no key needed)
            $olRes = self::searchOpenLibrary(implode(' ', $qParts), $page, $limit, $language);
            if ($olRes['ok']) {
                $items = $olRes['items'];
                $totalItems = $olRes['total_results'];
            } else {
                return [
                    'ok' => false,
                    'error' => $gbRes['error'] ?? $olRes['error'] ?? 'Unable to fetch books right now.',
                    'items' => [],
                    'page' => $page,
                    'total_pages' => 1,
                    'total_results' => 0,
                ];
            }
        }

        $items = self::applyPostFilters($items, $minRating, $year, $sort);
        $totalPages = max(1, min(40, (int) ceil($totalItems / $limit)));

        return [
            'ok' => true,
            'source' => 'google_books',
            'items' => $items,
            'page' => $page,
            'total_pages' => $totalPages,
            'total_results' => $totalItems,
        ];
    }

    public static function searchBooks(string $query, int $page = 1, int $limit = 16, array $filters = []): array
    {
        $filters['q'] = $query;
        $filters['page'] = $page;
        $filters['limit'] = $limit;
        return self::listBooks($filters);
    }

    public static function getBookDetails(string $rawId): array
    {
        $rawId = trim($rawId);
        if ($rawId === '') {
            return ['ok' => false, 'error' => 'Invalid book ID.'];
        }

        if (str_starts_with($rawId, 'ol_')) {
            return self::getOpenLibraryDetails(substr($rawId, 3));
        }

        $googleId = str_starts_with($rawId, 'gb_') ? substr($rawId, 3) : $rawId;
        $cacheKey = 'gb:volume:' . $googleId;
        $cached = Cache::get($cacheKey);

        if ($cached !== null) {
            $vol = $cached;
        } else {
            $url = self::GOOGLE_BOOKS_URL . '/' . rawurlencode($googleId);
            $apiKey = SettingsHelper::googleBooksApiKey();
            if ($apiKey !== '') {
                $url .= '?key=' . urlencode($apiKey);
            }
            $res = HttpClient::getJson($url);
            if (!$res['ok'] || !is_array($res['data'])) {
                return ['ok' => false, 'error' => $res['error'] ?? 'Book not found.'];
            }
            $vol = $res['data'];
            Cache::set($cacheKey, $vol, 1800);
        }

        $book = self::normalizeGoogleVolume($vol, true);

        // Fetch similar books by primary category or author
        $similar = [];
        $relatedAuthorBooks = [];
        $primaryAuthor = $book['authors'][0] ?? '';
        $primaryCat = $book['categories'][0] ?? '';

        if ($primaryCat !== '') {
            $simRes = self::listBooks(['genre' => $primaryCat, 'limit' => 10]);
            if ($simRes['ok']) {
                $similar = array_values(array_filter($simRes['items'], static fn(array $b): bool => $b['id'] !== $book['id']));
            }
        }
        if ($primaryAuthor !== '') {
            $authRes = self::listBooks(['author' => $primaryAuthor, 'limit' => 8]);
            if ($authRes['ok']) {
                $relatedAuthorBooks = array_values(array_filter($authRes['items'], static fn(array $b): bool => $b['id'] !== $book['id']));
            }
        }

        $book['similar'] = array_slice($similar, 0, 8);
        $book['more_by_author'] = array_slice($relatedAuthorBooks, 0, 6);

        return [
            'ok' => true,
            'book' => $book,
        ];
    }

    private static function getOpenLibraryDetails(string $workId): array
    {
        $cleanId = preg_replace('/[^a-zA-Z0-9]/', '', $workId);
        if ($cleanId === '') {
            return ['ok' => false, 'error' => 'Invalid Open Library work ID.'];
        }
        $cacheKey = 'ol:work:' . $cleanId;
        $work = Cache::get($cacheKey);
        if ($work === null) {
            $res = HttpClient::getJson("https://openlibrary.org/works/{$cleanId}.json");
            if (!$res['ok']) {
                return ['ok' => false, 'error' => $res['error'] ?? 'Open Library book not found.'];
            }
            $work = $res['data'];
            Cache::set($cacheKey, $work, 1800);
        }

        $title = (string) ($work['title'] ?? 'Untitled');
        $desc = '';
        if (isset($work['description'])) {
            $desc = is_array($work['description'])
                ? (string) ($work['description']['value'] ?? '')
                : (string) $work['description'];
        }

        $covers = $work['covers'] ?? [];
        $coverUrl = !empty($covers[0]) ? 'https://covers.openlibrary.org/b/id/' . (int) $covers[0] . '-L.jpg' : null;
        $subjects = array_slice(array_map('strval', $work['subjects'] ?? []), 0, 6);

        // Resolve author names if keys present
        $authors = [];
        foreach (array_slice($work['authors'] ?? [], 0, 3) as $aRef) {
            $aKey = $aRef['author']['key'] ?? null;
            if (is_string($aKey) && str_starts_with($aKey, '/authors/')) {
                $aRes = Cache::get('ol:' . $aKey);
                if ($aRes === null) {
                    $fetched = HttpClient::getJson('https://openlibrary.org' . $aKey . '.json');
                    if ($fetched['ok']) {
                        $aRes = $fetched['data'];
                        Cache::set('ol:' . $aKey, $aRes, 3600);
                    }
                }
                if (is_array($aRes) && !empty($aRes['name'])) {
                    $authors[] = (string) $aRes['name'];
                }
            }
        }

        // Cross-check Google Books for ISBN, preview link, purchase options if available
        $gbMatch = self::listBooks(['q' => $title . (!empty($authors[0]) ? ' ' . $authors[0] : ''), 'limit' => 3]);
        $firstGb = $gbMatch['ok'] && !empty($gbMatch['items'][0]) ? $gbMatch['items'][0] : null;

        $book = [
            'id' => 'ol_' . $cleanId,
            'media_type' => 'book',
            'source' => 'Open Library',
            'title' => $title,
            'subtitle' => (string) ($work['subtitle'] ?? ''),
            'authors' => !empty($authors) ? $authors : ($firstGb['authors'] ?? ['Unknown Author']),
            'description' => $desc !== '' ? $desc : ($firstGb['description'] ?? 'No official description available from Open Library.'),
            'publisher' => $firstGb['publisher'] ?? '',
            'published_date' => (string) ($work['first_publish_date'] ?? $firstGb['published_date'] ?? ''),
            'published_year' => $firstGb['published_year'] ?? '',
            'isbn_10' => $firstGb['isbn_10'] ?? null,
            'isbn_13' => $firstGb['isbn_13'] ?? null,
            'page_count' => $firstGb['page_count'] ?? null,
            'language' => $firstGb['language'] ?? 'en',
            'categories' => !empty($subjects) ? $subjects : ($firstGb['categories'] ?? []),
            'rating' => $firstGb['rating'] ?? null,
            'ratings_count' => $firstGb['ratings_count'] ?? 0,
            'cover_url' => $coverUrl ?? ($firstGb['cover_url'] ?? null),
            'read_preview_url' => $firstGb['read_preview_url'] ?? ('https://openlibrary.org/works/' . $cleanId),
            'purchase_url' => $firstGb['purchase_url'] ?? null,
            'info_url' => 'https://openlibrary.org/works/' . $cleanId,
            'preview_available' => true,
            'similar' => $gbMatch['ok'] ? array_slice($gbMatch['items'], 1, 6) : [],
            'more_by_author' => [],
        ];

        return ['ok' => true, 'book' => $book];
    }

    private static function fetchOpenLibraryTrending(int $limit = 20): array
    {
        $cacheKey = 'ol:trending:' . $limit;
        $cached = Cache::get($cacheKey);
        if ($cached !== null) {
            return ['ok' => true, 'items' => $cached];
        }

        $res = HttpClient::getJson(self::OPEN_LIBRARY_TRENDING . '?limit=' . $limit);
        if (!$res['ok'] || empty($res['data']['works'])) {
            return ['ok' => false, 'error' => $res['error'] ?? 'Open Library trending unavailable', 'items' => []];
        }

        $items = [];
        foreach ($res['data']['works'] as $w) {
            $key = (string) ($w['key'] ?? '');
            $id = str_replace('/works/', '', $key);
            if ($id === '') {
                continue;
            }
            $coverId = $w['cover_i'] ?? null;
            $items[] = [
                'id' => 'ol_' . $id,
                'media_type' => 'book',
                'source' => 'Open Library',
                'title' => (string) ($w['title'] ?? 'Untitled'),
                'authors' => array_map('strval', $w['author_name'] ?? ['Unknown Author']),
                'description' => !empty($w['first_sentence']) ? (is_array($w['first_sentence']) ? implode(' ', $w['first_sentence']) : (string) $w['first_sentence']) : '',
                'published_date' => !empty($w['first_publish_year']) ? (string) $w['first_publish_year'] : '',
                'published_year' => !empty($w['first_publish_year']) ? (string) $w['first_publish_year'] : '',
                'rating' => null,
                'ratings_count' => 0,
                'categories' => self::cleanSubjects($w['subject'] ?? ['Trending']),
                'language' => !empty($w['language'][0]) ? (string) $w['language'][0] : 'en',
                'cover_url' => $coverId ? "https://covers.openlibrary.org/b/id/{$coverId}-M.jpg?default=false" : null,
                'hero_cover_url' => $coverId ? "https://covers.openlibrary.org/b/id/{$coverId}-L.jpg?default=false" : null,
                'read_preview_url' => !empty($w['ia'][0]) ? 'https://archive.org/details/' . rawurlencode((string) $w['ia'][0]) : ('https://openlibrary.org' . $key),
                'purchase_url' => null,
                'info_url' => 'https://openlibrary.org' . $key,
            ];
        }

        Cache::set($cacheKey, $items, API_CACHE_TTL);
        return ['ok' => true, 'items' => $items];
    }

    private static function searchOpenLibrary(string $query, int $page, int $limit, string $language = ''): array
    {
        $params = [
            'q' => $query,
            'page' => $page,
            'limit' => $limit,
            'fields' => 'key,title,author_name,first_publish_year,cover_i,ratings_average,ratings_count,subject,language,ia',
        ];
        if ($language !== '') {
            $params['language'] = $language;
        }
        $cacheKey = 'ol:search:' . http_build_query($params);
        $cached = Cache::get($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        $res = HttpClient::getJson(self::OPEN_LIBRARY_SEARCH . '?' . http_build_query($params));
        if (!$res['ok']) {
            return ['ok' => false, 'error' => $res['error'], 'items' => [], 'total_results' => 0];
        }

        $items = [];
        foreach ($res['data']['docs'] ?? [] as $doc) {
            $key = (string) ($doc['key'] ?? '');
            $id = str_replace('/works/', '', $key);
            if ($id === '') {
                continue;
            }
            $coverId = $doc['cover_i'] ?? null;
            $items[] = [
                'id' => 'ol_' . $id,
                'media_type' => 'book',
                'source' => 'Open Library',
                'title' => (string) ($doc['title'] ?? 'Untitled'),
                'authors' => array_map('strval', $doc['author_name'] ?? ['Unknown Author']),
                'description' => '',
                'published_date' => !empty($doc['first_publish_year']) ? (string) $doc['first_publish_year'] : '',
                'published_year' => !empty($doc['first_publish_year']) ? (string) $doc['first_publish_year'] : '',
                'rating' => isset($doc['ratings_average']) ? round((float) $doc['ratings_average'], 1) : null,
                'ratings_count' => (int) ($doc['ratings_count'] ?? 0),
                'categories' => self::cleanSubjects($doc['subject'] ?? []),
                'language' => !empty($doc['language'][0]) ? (string) $doc['language'][0] : 'en',
                'cover_url' => $coverId ? "https://covers.openlibrary.org/b/id/{$coverId}-M.jpg?default=false" : null,
                'hero_cover_url' => $coverId ? "https://covers.openlibrary.org/b/id/{$coverId}-L.jpg?default=false" : null,
                'read_preview_url' => !empty($doc['ia'][0]) ? 'https://archive.org/details/' . rawurlencode((string) $doc['ia'][0]) : ('https://openlibrary.org' . $key),
                'purchase_url' => null,
                'info_url' => 'https://openlibrary.org' . $key,
            ];
        }

        $out = [
            'ok' => true,
            'items' => $items,
            'total_results' => (int) ($res['data']['numFound'] ?? count($items)),
        ];
        Cache::set($cacheKey, $out, 600);
        return $out;
    }

    private static function cleanSubjects(array $raw): array
    {
        $clean = [];
        foreach ($raw as $s) {
            $str = trim((string) $s);
            if ($str === '' || str_contains($str, '=') || str_starts_with(strtolower($str), 'nyt:') || str_starts_with(strtolower($str), 'accessible book') || str_starts_with(strtolower($str), 'protected daisy') || str_starts_with(strtolower($str), 'in library')) {
                continue;
            }
            if (mb_strlen($str) > 36) {
                continue;
            }
            $clean[] = $str;
            if (count($clean) >= 3) {
                break;
            }
        }
        return !empty($clean) ? $clean : ['Featured Book'];
    }

    private static function googleBooksRequest(array $params): array
    {
        $apiKey = SettingsHelper::googleBooksApiKey();
        if ($apiKey !== '') {
            $params['key'] = $apiKey;
        } else {
            if (Cache::get('gb:cooldown') !== null) {
                return ['ok' => false, 'error' => 'Google Books rate-limit cooldown active; using Open Library.'];
            }
        }
        $cacheKey = 'gb:list:' . http_build_query($params);
        $cached = Cache::get($cacheKey);
        if ($cached !== null) {
            return ['ok' => true, 'data' => $cached];
        }

        $timeout = $apiKey !== '' ? 8 : 2;
        $res = HttpClient::getJson(self::GOOGLE_BOOKS_URL . '?' . http_build_query($params), [], $timeout);
        if ($res['ok'] && is_array($res['data'])) {
            Cache::set($cacheKey, $res['data'], API_CACHE_TTL);
            return ['ok' => true, 'data' => $res['data']];
        }
        if ($apiKey === '') {
            Cache::set('gb:cooldown', true, 600);
        }
        return ['ok' => false, 'error' => $res['error'] ?? 'Google Books API request failed'];
    }

    private static function normalizeGoogleVolume(array $vol, bool $full = false): array
    {
        $info = $vol['volumeInfo'] ?? [];
        $access = $vol['accessInfo'] ?? [];
        $sale = $vol['saleInfo'] ?? [];

        $images = $info['imageLinks'] ?? [];
        $rawCover = $images['extraLarge']
            ?? $images['large']
            ?? $images['medium']
            ?? $images['thumbnail']
            ?? $images['smallThumbnail']
            ?? null;

        if (is_string($rawCover)) {
            $rawCover = str_replace('http://', 'https://', $rawCover);
            $rawCover = preg_replace('/&edge=curl/i', '', $rawCover);
        }

        $isbn10 = null;
        $isbn13 = null;
        foreach ($info['industryIdentifiers'] ?? [] as $ident) {
            if (($ident['type'] ?? '') === 'ISBN_13') {
                $isbn13 = (string) $ident['identifier'];
            } elseif (($ident['type'] ?? '') === 'ISBN_10') {
                $isbn10 = (string) $ident['identifier'];
            }
        }

        $pubDate = (string) ($info['publishedDate'] ?? '');
        $pubYear = preg_match('/\b(\d{4})\b/', $pubDate, $m) ? $m[1] : '';

        $desc = (string) ($info['description'] ?? ($vol['searchInfo']['textSnippet'] ?? ''));
        if (!$full) {
            $desc = trim(strip_tags($desc));
        }

        $viewability = (string) ($access['viewability'] ?? 'NO_PAGES');
        $previewAllowed = in_array($viewability, ['PARTIAL', 'ALL_PAGES'], true);
        $previewUrl = $previewAllowed ? ($info['previewLink'] ?? $access['webReaderLink'] ?? null) : null;
        $purchaseUrl = $sale['buyLink'] ?? $info['infoLink'] ?? null;

        $base = [
            'id' => 'gb_' . (string) ($vol['id'] ?? ''),
            'media_type' => 'book',
            'source' => 'Google Books',
            'title' => (string) ($info['title'] ?? 'Untitled'),
            'subtitle' => (string) ($info['subtitle'] ?? ''),
            'authors' => array_map('strval', $info['authors'] ?? ['Unknown Author']),
            'description' => $desc,
            'publisher' => (string) ($info['publisher'] ?? ''),
            'published_date' => $pubDate,
            'published_year' => $pubYear,
            'isbn_10' => $isbn10,
            'isbn_13' => $isbn13,
            'page_count' => isset($info['pageCount']) ? (int) $info['pageCount'] : null,
            'language' => (string) ($info['language'] ?? 'en'),
            'categories' => array_map('strval', $info['categories'] ?? []),
            'rating' => isset($info['averageRating']) ? round((float) $info['averageRating'], 1) : null,
            'ratings_count' => (int) ($info['ratingsCount'] ?? 0),
            'cover_url' => $rawCover,
            'read_preview_url' => $previewUrl,
            'preview_available' => $previewAllowed,
            'viewability' => $viewability,
            'purchase_url' => $purchaseUrl,
            'info_url' => $info['infoLink'] ?? null,
            'saleability' => (string) ($sale['saleability'] ?? 'NOT_FOR_SALE'),
            'list_price' => $sale['listPrice'] ?? ($sale['retailPrice'] ?? null),
        ];

        return $base;
    }

    private static function applyPostFilters(array $items, string $minRating, string $year, string $sort): array
    {
        if ($minRating !== '' && is_numeric($minRating)) {
            $minR = (float) $minRating;
            $items = array_values(array_filter($items, static fn(array $b): bool => ($b['rating'] ?? 0) >= $minR));
        }
        if ($year !== '' && preg_match('/^\d{4}$/', $year)) {
            $items = array_values(array_filter($items, static fn(array $b): bool => ($b['published_year'] ?? '') === $year));
        }
        if ($sort === 'title_asc') {
            usort($items, static fn(array $a, array $b): int => strcasecmp($a['title'], $b['title']));
        } elseif ($sort === 'rating_desc') {
            usort($items, static fn(array $a, array $b): int => ($b['rating'] ?? 0) <=> ($a['rating'] ?? 0));
        }
        return $items;
    }
}
