<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'CineBook\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $rel = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = APP_ROOT . '/src/' . $rel . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

use CineBook\Controllers\ApiRouter;
use CineBook\Core\Response;
use CineBook\Core\Security;
use CineBook\Services\SettingsHelper;

$scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
if ($scriptDir === '/' || $scriptDir === '.') {
    $scriptDir = '';
}
$requestUriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$relPath = $scriptDir !== '' && str_starts_with($requestUriPath, $scriptDir)
    ? substr($requestUriPath, strlen($scriptDir))
    : $requestUriPath;
$relPath = '/' . ltrim((string) $relPath, '/');

if (str_starts_with($relPath, '/api/') || $relPath === '/api') {
    ini_set('display_errors', '0');
    set_exception_handler(static function (\Throwable $e): void {
        if (!is_dir(LOG_PATH)) {
            @mkdir(LOG_PATH, 0775, true);
        }
        @error_log(sprintf("[%s] %s in %s:%d\n", gmdate('c'), $e->getMessage(), $e->getFile(), $e->getLine()), 3, LOG_PATH . '/app.log');
        $msg = APP_DEBUG ? $e->getMessage() : 'An unexpected server error occurred.';
        Response::error($msg, 500, 'SERVER_ERROR');
    });

    $apiSubPath = substr($relPath, 4) ?: '/';
    ApiRouter::dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $apiSubPath);
}

Security::startSession();
$csrfToken = Security::csrfToken();
$publicSettings = SettingsHelper::publicSettings();
$siteName = htmlspecialchars((string) ($publicSettings['site_name'] ?? 'CineBook'), ENT_QUOTES, 'UTF-8');
$siteTagline = htmlspecialchars((string) ($publicSettings['site_tagline'] ?? 'Movies, Books & Smart 5D Discovery Platform'), ENT_QUOTES, 'UTF-8');
$baseAttr = htmlspecialchars($scriptDir, ENT_QUOTES, 'UTF-8');
$assetBase = $baseAttr . '/assets';
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $siteName ?> — Movies, Books &amp; Smart 5D Discovery </title>
  <meta name="description" content="CineBook combines real-time movie discovery, an online book discovery library, and smart universal search in a 5D cinematic experience.">
  <meta name="theme-color" content="#f2f5fc">
  <link rel="icon" type="image/svg+xml" href="<?= $assetBase ?>/img/logo.svg">

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,600;0,700;1,600&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">

  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.css">
  <link rel="stylesheet" href="<?= $assetBase ?>/css/tokens.css">
  <link rel="stylesheet" href="<?= $assetBase ?>/css/animations.css">
  <link rel="stylesheet" href="<?= $assetBase ?>/css/main.css">

  <script>
    window.__CINEBOOK_CONFIG__ = <?= json_encode([
        'basePath' => $scriptDir,
        'csrfToken' => $csrfToken,
        'siteName' => $publicSettings['site_name'],
        'siteTagline' => $publicSettings['site_tagline'],
        'heroAutoplayMs' => $publicSettings['hero_autoplay_ms'],
        'googleClientId' => $publicSettings['google_client_id'],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
  </script>
</head>
<body>
  <!-- 5D Depth Ambient Canvas & Interactive Cursor Spotlight -->
  <canvas id="bg-5d-canvas" aria-hidden="true"></canvas>
  <div id="cursor-spotlight" aria-hidden="true"></div>
  <div class="ambient-orbs" aria-hidden="true">
    <span class="orb orb-1"></span>
    <span class="orb orb-2"></span>
    <span class="orb orb-3"></span>
  </div>

  <!-- Cinematic Initial Loader -->
  <div id="cine-loader" class="cine-loader" aria-hidden="true">
    <div class="cine-loader-inner">
      <img src="<?= $assetBase ?>/img/rtechcoding-logo-light.jpg" alt="rTechCoding" class="cine-loader-logo brand-logo-light" style="width:140px;height:auto;border-radius:10px;">
      <img src="<?= $assetBase ?>/img/rtechcoding-logo-dark.jpg" alt="rTechCoding" class="cine-loader-logo brand-logo-dark" style="width:140px;height:auto;border-radius:10px;">
      <div class="cine-loader-ring"></div>
      <?php /* <span class="cine-loader-label"><?= $siteName ?> 5D</span> */ ?>
    </div>
  </div>

  <!-- Sticky Glassmorphic Header -->
  <header id="site-header" class="cb-header">
    <div class="cb-header-inner">
      <div class="cb-header-left">
        <button id="mobile-menu-btn" class="icon-btn mobile-only" aria-label="Open navigation menu" aria-expanded="false">
          <svg viewBox="0 0 24 24" width="22" height="22" stroke="currentColor" fill="none" stroke-width="2"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
        </button>
        <a href="<?= $baseAttr ?>/" class="cb-brand" data-link aria-label="rTechCoding Home">
          <span class="brand-logo-wrap">
            <img src="<?= $assetBase ?>/img/rtechcoding-logo-light.jpg" alt="rTechCoding" class="brand-logo-img brand-logo-light">
            <img src="<?= $assetBase ?>/img/rtechcoding-logo-dark.jpg" alt="rTechCoding" class="brand-logo-img brand-logo-dark">
          </span>
          <?php /*
          <span class="cb-brand-text">
            <strong><?= $siteName ?></strong>
            <small>5D DISCOVERY</small>
          </span>
          */ ?>
        </a>
      </div>

      <nav class="cb-nav-center desktop-only" aria-label="Primary navigation">
        <a href="<?= $baseAttr ?>/" class="nav-pill" data-link data-route="/">Home</a>
        <a href="<?= $baseAttr ?>/movies" class="nav-pill" data-link data-route="/movies">Movies</a>
        <a href="<?= $baseAttr ?>/books" class="nav-pill" data-link data-route="/books">Books</a>
        <a href="<?= $baseAttr ?>/explore" class="nav-pill" data-link data-route="/explore">Explore</a>
        <a href="<?= $baseAttr ?>/trending" class="nav-pill" data-link data-route="/trending">Trending</a>
        <a href="<?= $baseAttr ?>/library" class="nav-pill" data-link data-route="/library">My Library</a>
      </nav>

      <div class="cb-header-right">
        <div class="header-search-wrap">
          <button id="global-search-trigger" class="search-trigger-pill" type="button" aria-label="Search movies, books, authors, actors">
            <svg viewBox="0 0 24 24" width="16" height="16" stroke="currentColor" fill="none" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
            <span class="search-placeholder">Search movies, books, people...</span>
            <kbd class="desktop-only">/</kbd>
          </button>
        </div>

        <button id="theme-toggle-btn" class="icon-btn" type="button" title="Toggle Dark/Light Theme" aria-label="Toggle theme">
          <svg class="icon-sun" viewBox="0 0 24 24" width="19" height="19" stroke="currentColor" fill="none" stroke-width="2"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
          <svg class="icon-moon" viewBox="0 0 24 24" width="19" height="19" stroke="currentColor" fill="none" stroke-width="2"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>
        </button>

        <div id="notifications-wrapper" class="dropdown-wrap hidden">
          <button id="notif-btn" class="icon-btn" type="button" aria-label="Notifications">
            <svg viewBox="0 0 24 24" width="19" height="19" stroke="currentColor" fill="none" stroke-width="2"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
            <span id="notif-badge" class="notif-dot hidden"></span>
          </button>
          <div id="notif-panel" class="glass-dropdown notif-dropdown hidden"></div>
        </div>

        <div id="auth-header-actions"></div>
      </div>
    </div>
  </header>

  <!-- Mobile Navigation Drawer -->
  <div id="mobile-drawer" class="mobile-drawer hidden" aria-hidden="true">
    <div class="mobile-drawer-backdrop" id="mobile-drawer-backdrop"></div>
    <aside class="mobile-drawer-panel">
      <div class="mobile-drawer-head">
        <a href="<?= $baseAttr ?>/" class="cb-brand" data-link aria-label="rTechCoding Home">
          <span class="brand-logo-wrap">
            <img src="<?= $assetBase ?>/img/rtechcoding-logo-light.jpg" alt="rTechCoding" class="brand-logo-img brand-logo-light">
            <img src="<?= $assetBase ?>/img/rtechcoding-logo-dark.jpg" alt="rTechCoding" class="brand-logo-img brand-logo-dark">
          </span>
          <?php /* <strong><?= $siteName ?></strong> */ ?>
        </a>
        <button id="mobile-drawer-close" class="icon-btn" aria-label="Close menu">&times;</button>
      </div>
      <div class="mobile-drawer-links">
        <a href="<?= $baseAttr ?>/" data-link>Home</a>
        <a href="<?= $baseAttr ?>/movies" data-link>Movies</a>
        <a href="<?= $baseAttr ?>/books" data-link>Books</a>
        <a href="<?= $baseAttr ?>/explore" data-link>Explore</a>
        <a href="<?= $baseAttr ?>/trending" data-link>Trending</a>
        <a href="<?= $baseAttr ?>/library" data-link>My Library</a>
        <a href="<?= $baseAttr ?>/favorites" data-link>Favorites</a>
        <a href="<?= $baseAttr ?>/watchlist" data-link>Watchlist</a>
        <a href="<?= $baseAttr ?>/reading-list" data-link>Reading List</a>
        <a href="<?= $baseAttr ?>/about" data-link>About Us</a>
        <a href="<?= $baseAttr ?>/contact" data-link>Contact Us</a>
      </div>
    </aside>
  </div>

  <!-- Global Smart Search Command Overlay -->
  <div id="search-overlay" class="search-overlay hidden" role="dialog" aria-modal="true" aria-label="Smart Universal Search">
    <div class="search-overlay-backdrop" id="search-overlay-backdrop"></div>
    <div class="search-overlay-panel glass-panel">
      <form id="global-search-form" class="search-overlay-form">
        <svg viewBox="0 0 24 24" width="22" height="22" stroke="currentColor" fill="none" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
        <input id="global-search-input" type="search" placeholder="Search movies, books, actors, directors, authors, TV shows, genres..." autocomplete="off">
        <button id="voice-search-btn" type="button" class="icon-btn" title="Voice Search" aria-label="Voice search">
          <svg viewBox="0 0 24 24" width="19" height="19" stroke="currentColor" fill="none" stroke-width="2"><path d="M12 2a3 3 0 0 0-3 3v7a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3Z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><line x1="12" x2="12" y1="19" y2="22"/></svg>
        </button>
        <button id="clear-search-btn" type="button" class="icon-btn hidden" title="Clear" aria-label="Clear search">&times;</button>
        <button type="submit" class="btn btn-primary btn-sm">Search</button>
      </form>
      <div class="search-category-chips" id="search-overlay-cats">
        <button type="button" class="chip active" data-scat="all">All</button>
        <button type="button" class="chip" data-scat="movies">Movies</button>
        <button type="button" class="chip" data-scat="books">Books</button>
        <button type="button" class="chip" data-scat="actors">Actors</button>
        <button type="button" class="chip" data-scat="directors">Directors</button>
        <button type="button" class="chip" data-scat="authors">Authors</button>
        <button type="button" class="chip" data-scat="tv">TV Shows</button>
        <button type="button" class="chip" data-scat="genres">Genres</button>
      </div>
      <div id="search-suggestions-body" class="search-suggestions-body"></div>
    </div>
  </div>

  <!-- Main Application Viewport -->
  <main id="app-main" class="app-main" tabindex="-1"></main>

  <!-- Mobile Bottom Navigation -->
  <nav class="mobile-bottom-nav mobile-only" aria-label="Mobile quick navigation">
    <a href="<?= $baseAttr ?>/" data-link data-route="/" class="mb-nav-item">
      <svg viewBox="0 0 24 24" width="20" height="20" stroke="currentColor" fill="none" stroke-width="2"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>
      <span>Home</span>
    </a>
    <a href="<?= $baseAttr ?>/movies" data-link data-route="/movies" class="mb-nav-item">
      <svg viewBox="0 0 24 24" width="20" height="20" stroke="currentColor" fill="none" stroke-width="2"><rect width="18" height="18" x="3" y="3" rx="2"/><path d="M7 3v18M17 3v18M3 7.5h4M3 12h18M3 16.5h4M17 7.5h4M17 16.5h4"/></svg>
      <span>Movies</span>
    </a>
    <a href="<?= $baseAttr ?>/books" data-link data-route="/books" class="mb-nav-item">
      <svg viewBox="0 0 24 24" width="20" height="20" stroke="currentColor" fill="none" stroke-width="2"><path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20"/></svg>
      <span>Books</span>
    </a>
    <a href="<?= $baseAttr ?>/search" data-link data-route="/search" class="mb-nav-item">
      <svg viewBox="0 0 24 24" width="20" height="20" stroke="currentColor" fill="none" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
      <span>Search</span>
    </a>
    <a href="<?= $baseAttr ?>/library" data-link data-route="/library" class="mb-nav-item">
      <svg viewBox="0 0 24 24" width="20" height="20" stroke="currentColor" fill="none" stroke-width="2"><path d="m19 21-7-4-7 4V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16z"/></svg>
      <span>Library</span>
    </a>
  </nav>

  <!-- Premium Footer -->
  <footer class="cb-footer">
    <div class="cb-container footer-grid">
      <div class="footer-brand-col">
        <a href="<?= $baseAttr ?>/" class="cb-brand" data-link aria-label="rTechCoding Home">
          <span class="brand-logo-wrap">
            <img src="<?= $assetBase ?>/img/rtechcoding-logo-light.jpg" alt="rTechCoding" class="brand-logo-img brand-logo-light">
            <img src="<?= $assetBase ?>/img/rtechcoding-logo-dark.jpg" alt="rTechCoding" class="brand-logo-img brand-logo-dark">
          </span>
          <?php /*
          <span class="cb-brand-text">
            <strong><?= $siteName ?></strong>
            <small>THINK. CODE. BUILD.</small>
          </span>
          */ ?>
        </a>
        <p class="footer-desc"><?= $siteTagline ?>. Real-time discovery powered by TMDB, Google Books, and Open Library.</p>
        <div class="footer-socials">
          <a href="https://github.com" target="_blank" rel="noopener noreferrer" aria-label="GitHub">GH</a>
          <a href="https://x.com" target="_blank" rel="noopener noreferrer" aria-label="X">X</a>
          <a href="https://youtube.com" target="_blank" rel="noopener noreferrer" aria-label="YouTube">YT</a>
        </div>
      </div>

      <div>
        <h4>Quick Links</h4>
        <ul>
          <li><a href="<?= $baseAttr ?>/" data-link>Home</a></li>
          <li><a href="<?= $baseAttr ?>/explore" data-link>Explore</a></li>
          <li><a href="<?= $baseAttr ?>/trending" data-link>Trending</a></li>
          <li><a href="<?= $baseAttr ?>/library" data-link>My Library</a></li>
          <li><a href="<?= $baseAttr ?>/about" data-link>About Us</a></li>
          <li><a href="<?= $baseAttr ?>/contact" data-link>Contact Us</a></li>
        </ul>
      </div>

      <div>
        <h4>Movie Categories</h4>
        <ul>
          <li><a href="<?= $baseAttr ?>/movies?category=trending" data-link>Trending Movies</a></li>
          <li><a href="<?= $baseAttr ?>/movies?category=top_rated" data-link>Top Rated</a></li>
          <li><a href="<?= $baseAttr ?>/movies?category=action" data-link>Action &amp; Adventure</a></li>
          <li><a href="<?= $baseAttr ?>/movies?category=sci-fi" data-link>Sci-Fi</a></li>
          <li><a href="<?= $baseAttr ?>/movies?category=thriller" data-link>Thriller &amp; Mystery</a></li>
          <li><a href="<?= $baseAttr ?>/movies?category=animated" data-link>Animated</a></li>
        </ul>
      </div>

      <div>
        <h4>Book Categories</h4>
        <ul>
          <li><a href="<?= $baseAttr ?>/books?category=trending" data-link>Trending Books</a></li>
          <li><a href="<?= $baseAttr ?>/books?category=best_sellers" data-link>Best Sellers</a></li>
          <li><a href="<?= $baseAttr ?>/books?category=fiction" data-link>Fiction &amp; Fantasy</a></li>
          <li><a href="<?= $baseAttr ?>/books?category=technology" data-link>Science &amp; Tech</a></li>
          <li><a href="<?= $baseAttr ?>/books?category=business" data-link>Business</a></li>
          <li><a href="<?= $baseAttr ?>/books?category=self_development" data-link>Self-Development</a></li>
        </ul>
      </div>

      <div>
        <h4>Legal &amp; Support</h4>
        <ul>
          <li><a href="<?= $baseAttr ?>/privacy" data-link>Privacy Policy</a></li>
          <li><a href="<?= $baseAttr ?>/terms" data-link>Terms &amp; Conditions</a></li>
          <li><a href="<?= $baseAttr ?>/settings" data-link>Account Settings</a></li>
          <li><a href="<?= $baseAttr ?>/admin" data-link>Admin Panel</a></li>
          <li><span class="footer-contact-note"><?= htmlspecialchars((string) $publicSettings['contact_email']) ?></span></li>
        </ul>
      </div>
    </div>
    <div class="cb-container footer-bottom">
      <p>&copy; <?= date('Y') ?> <?= $siteName ?>. All rights reserved.</p>
      <p class="footer-attribution">Movie metadata via TMDB API &middot; Book discovery via Google Books &amp; Open Library APIs.</p>
    </div>
  </footer>

  <!-- Reusable Global Modal -->
  <div id="cb-modal" class="cb-modal hidden" role="dialog" aria-modal="true">
    <div class="cb-modal-backdrop" id="cb-modal-backdrop"></div>
    <div class="cb-modal-dialog glass-panel">
      <button id="cb-modal-close" class="icon-btn cb-modal-close" aria-label="Close dialog">&times;</button>
      <div id="cb-modal-content"></div>
    </div>
  </div>

  <!-- Toast Notifications -->
  <div id="toast-container" class="toast-container" aria-live="polite"></div>

  <script src="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/gsap.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/ScrollTrigger.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/three@0.169.0/build/three.min.js"></script>
  <script type="module" src="<?= $assetBase ?>/js/app.js"></script>
</body>
</html>
