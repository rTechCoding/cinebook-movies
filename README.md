# CineBook — Movies, Books & Smart 5D Discovery Platform

CineBook is a full-stack web application uniting **TMDB movie discovery**, **Google Books & Open Library digital book discovery**, **universal multi-category search**, **personalized recommendations**, **user library tracking**, and a **role-protected Admin Dashboard** inside a 5D glassmorphic interface.

---

## Key Features

- **5D Cinematic UI & Animations**: Three.js particle depth canvas, interactive cursor spotlight, 3D mouse-tilt cards with specular glare, 3D card flipping, floating book covers, animated conic-gradient borders, GSAP scroll-triggered reveals, Swiper.js hero carousel, dark/light theme toggle, and full `prefers-reduced-motion` support.
- **Real API Integration**:
  - **Movies & TV / Cast / Trailers**: TMDB v3 API (`TmdbService.php`) with server-side caching and environment/encrypted DB key storage.
  - **Books**: Google Books API + Open Library API (`BooksService.php`) with ISBNs, legal preview links, and purchase links (no unauthorized copyrighted downloads).
- **Smart Universal Search**: Search across Movies, Books, Actors, Directors, Authors, TV Shows, and Genres with debounced instant suggestions, search history, trending searches, and Web Speech API voice search.
- **Personal Library Dashboard**: Favorites, Watchlist, Reading List (with page/percentage progress tracker and personal notes), Watched Movies, Completed Books, Custom Collections, Recently Viewed, Search History, and Personalized Recommendations ("Recommended For You").
- **Community Reviews & Ratings**: 1–10 community ratings, write/edit/delete own reviews, duplicate prevention, spoiler flags, and optional admin moderation.
- **Admin Dashboard (`/admin`)**: Platform analytics, user management, review moderation, hero featured content curation, encrypted API key configuration, cache management, site settings, and contact inbox.
- **Security**: Prepared PDO statements, bcrypt password hashing, hardened HTTP-only/SameSite sessions, CSRF protection (`X-CSRF-Token`), DB-backed rate limiting, AES-256-CBC secret encryption, and XSS output escaping.

---

## Project Structure

```
movies book app/
├── .env.example
├── .env
├── .htaccess
├── README.md
├── config/
│   ├── config.php
│   └── env.php
├── database/
│   ├── cinebook_mysql.sql
│   └── cinebook_sqlite.sql
├── docs/
│   ├── ADMIN_SETUP.md
│   └── INSTALLATION_GUIDE.md
├── public/
│   ├── index.php
│   ├── router.php
│   ├── .htaccess
│   └── assets/
│       ├── css/ (tokens.css, animations.css, main.css)
│       ├── img/ (logo.svg)
│       └── js/  (api.js, state.js, effects.js, router.js, components.js, pages.js, pages_reviews.js, pages_user.js, pages_admin.js, app.js)
├── src/
│   ├── Controllers/ApiRouter.php
│   ├── Core/ (Database.php, Response.php, Security.php, Validator.php, Cache.php, HttpClient.php)
│   └── Services/ (AuthService.php, TmdbService.php, BooksService.php, SearchService.php, LibraryService.php, ReviewService.php, RecommendationService.php, AdminService.php, SettingsHelper.php)
└── storage/
    ├── cache/
    ├── database/
    └── logs/
```

---

## Quick Start (Local PHP 8.2+)

1. Configure `.env` (already pre-configured for instant zero-setup SQLite mode, or switch `DB_DRIVER=mysql` and import `database/cinebook_mysql.sql`).
2. Add your free TMDB v3 API key to `.env` (`TMDB_API_KEY=...`) or configure it inside **Admin Panel -> API Configuration**.
3. Start the PHP server from inside `movies book app`:
   ```powershell
   php -S 127.0.0.1:8080 -t public public/router.php
   ```
4. Open `http://127.0.0.1:8080` in your browser.

See [docs/INSTALLATION_GUIDE.md](docs/INSTALLATION_GUIDE.md) and [docs/ADMIN_SETUP.md](docs/ADMIN_SETUP.md) for full details.
