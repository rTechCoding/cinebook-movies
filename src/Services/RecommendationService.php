<?php
declare(strict_types=1);

namespace CineBook\Services;

use CineBook\Core\Database;
use PDO;

class RecommendationService
{
    public static function forUser(?int $userId): array
    {
        $movies = [];
        $books = [];
        $reasons = [];

        if ($userId !== null) {
            $user = AuthService::getUserById($userId);
            $pdo = Database::pdo();

            // 1. Gather signals: preferences, favorites, watched, reading, searches
            $movieGenres = $user['favorite_movie_genres'] ?? [];
            $bookCats = $user['favorite_book_categories'] ?? [];
            $favAuthors = $user['favorite_authors'] ?? [];

            $favRows = $pdo->prepare('SELECT media_type, external_id, title, subtitle, genres FROM favorites WHERE user_id = ? ORDER BY created_at DESC LIMIT 8');
            $favRows->execute([$userId]);
            $favorites = $favRows->fetchAll(PDO::FETCH_ASSOC);

            $watchedRows = $pdo->prepare('SELECT external_id, title, genres FROM watched_movies WHERE user_id = ? ORDER BY watched_at DESC LIMIT 6');
            $watchedRows->execute([$userId]);
            $watched = $watchedRows->fetchAll(PDO::FETCH_ASSOC);

            $bookRows = $pdo->prepare('SELECT external_id, title, author, category FROM reading_lists WHERE user_id = ? ORDER BY updated_at DESC LIMIT 6');
            $bookRows->execute([$userId]);
            $reading = $bookRows->fetchAll(PDO::FETCH_ASSOC);

            $recentSearches = SearchService::recentSearches($userId, 5);

            // Movie Recommendations
            if (TmdbService::isConfigured()) {
                $genreNamesToIds = array_flip(array_map('strtolower', TmdbService::GENRE_MAP));
                $seedGenreIds = [];
                foreach ($movieGenres as $gName) {
                    $key = strtolower(trim($gName));
                    if (isset($genreNamesToIds[$key])) {
                        $seedGenreIds[] = $genreNamesToIds[$key];
                    } elseif (is_numeric($gName)) {
                        $seedGenreIds[] = (int) $gName;
                    }
                }

                // Extract genres from favorites & watched movies
                foreach (array_merge($favorites, $watched) as $item) {
                    if (($item['media_type'] ?? 'movie') === 'movie' && !empty($item['genres'])) {
                        foreach (explode(',', (string) $item['genres']) as $gPart) {
                            $k = strtolower(trim($gPart));
                            if (isset($genreNamesToIds[$k])) {
                                $seedGenreIds[] = $genreNamesToIds[$k];
                            }
                        }
                    }
                }

                $seedGenreIds = array_values(array_unique($seedGenreIds));
                if (!empty($seedGenreIds)) {
                    $mRes = TmdbService::listMovies([
                        'genre' => implode(',', array_slice($seedGenreIds, 0, 2)),
                        'sort' => 'vote_average.desc',
                        'min_rating' => '7.0',
                    ]);
                    if ($mRes['ok']) {
                        $movies = array_slice($mRes['items'], 0, 10);
                        $labelNames = array_map(static fn($id) => TmdbService::GENRE_MAP[$id] ?? '', array_slice($seedGenreIds, 0, 2));
                        $reasons['movies'] = 'Curated from your favorite genres: ' . implode(' & ', array_filter($labelNames));
                    }
                }

                if (empty($movies) && !empty($recentSearches[0]['query'])) {
                    $q = (string) $recentSearches[0]['query'];
                    $sRes = TmdbService::searchMovies($q, 1);
                    if ($sRes['ok'] && !empty($sRes['items'])) {
                        $movies = array_slice($sRes['items'], 0, 10);
                        $reasons['movies'] = 'Inspired by your recent search "' . $q . '"';
                    }
                }
            }

            // Book Recommendations
            $bookQuery = '';
            if (!empty($favAuthors)) {
                $bookQuery = 'inauthor:' . $favAuthors[0];
                $reasons['books'] = 'From your favorite author ' . $favAuthors[0];
            } elseif (!empty($bookCats)) {
                $bookQuery = 'subject:' . $bookCats[0];
                $reasons['books'] = 'Based on your interest in ' . $bookCats[0];
            } elseif (!empty($reading[0]['category'])) {
                $bookQuery = 'subject:' . $reading[0]['category'];
                $reasons['books'] = 'Because you are reading "' . $reading[0]['title'] . '"';
            } elseif (!empty($reading[0]['author'])) {
                $bookQuery = 'inauthor:' . $reading[0]['author'];
                $reasons['books'] = 'More like "' . $reading[0]['title'] . '" by ' . $reading[0]['author'];
            } elseif (!empty($recentSearches[0]['query'])) {
                $bookQuery = (string) $recentSearches[0]['query'];
                $reasons['books'] = 'Inspired by your recent search "' . $bookQuery . '"';
            }

            if ($bookQuery !== '') {
                $bRes = BooksService::listBooks(['q' => $bookQuery, 'limit' => 12]);
                if ($bRes['ok']) {
                    $books = array_slice($bRes['items'], 0, 10);
                }
            }
        }

        // General discovery fallback (always real APIs, never dummy data)
        if (empty($movies) && TmdbService::isConfigured()) {
            $mRes = TmdbService::listMovies(['category' => 'top_rated', 'page' => 1]);
            if ($mRes['ok']) {
                $movies = array_slice($mRes['items'], 0, 10);
                $reasons['movies'] = $userId ? 'Critically acclaimed picks to start your taste profile' : 'Sign in and save favorites to personalize your movie feed';
            }
        }

        if (empty($books)) {
            $bRes = BooksService::listBooks(['category' => 'popular', 'limit' => 10]);
            if ($bRes['ok']) {
                $books = array_slice($bRes['items'], 0, 10);
                $reasons['books'] = $userId ? 'Popular acclaimed books to kickstart your reading profile' : 'Sign in and track books to unlock personalized recommendations';
            }
        }

        return [
            'personalized' => $userId !== null,
            'reasons' => $reasons,
            'movies' => $movies,
            'books' => $books,
        ];
    }
}
