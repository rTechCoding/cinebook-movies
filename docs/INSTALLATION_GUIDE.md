# CineBook Installation & Deployment Guide

## Requirements

- **PHP 8.1+** (tested on PHP 8.2.12) with extensions: `pdo`, `pdo_mysql` (or `pdo_sqlite`), `curl`, `openssl`, `mbstring`, `json`, `session`
- **MySQL 8.0+** / MariaDB 10.4+ (for production / XAMPP) OR SQLite 3 (for zero-config local runtime)
- **Apache** with `mod_rewrite` enabled (XAMPP / VPS) OR PHP built-in server for local testing

---

## Option A: Local Instant Run (PHP Built-in Server)

1. Open a terminal in the `movies book app` directory.
2. Verify `.env` exists (copy `.env.example` to `.env` if needed). With `DB_DRIVER=sqlite`, CineBook automatically initializes `storage/database/cinebook.sqlite` from `database/cinebook_sqlite.sql` on first request.
3. Optional: Set `TMDB_API_KEY` in `.env` (or configure it later in Admin Panel -> API Configuration).
4. Start the server:
   ```bash
   php -S 127.0.0.1:8080 -t public public/router.php
   ```
5. Visit `http://127.0.0.1:8080`.

---

## Option B: MySQL + Apache / XAMPP Deployment

1. Import `database/cinebook_mysql.sql` into MySQL:
   ```bash
   mysql -u root -p < database/cinebook_mysql.sql
   ```
   This creates `cinebook_db` with all 19 tables (`users`, `user_profiles`, `favorites`, `watchlists`, `reading_lists`, `watched_movies`, `completed_books`, `collections`, `collection_items`, `search_history`, `reviews`, `ratings`, `user_preferences`, `notifications`, `recently_viewed`, `featured_content`, `site_settings`, `contact_messages`, `rate_limits`) and the default admin user.
2. Edit `.env`:
   ```env
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://your-domain.com
   APP_KEY=<generate-random-64-char-hex-string>

   DB_DRIVER=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_NAME=cinebook_db
   DB_USER=root
   DB_PASS=your_mysql_password

   TMDB_API_KEY=your_tmdb_v3_api_key
   GOOGLE_BOOKS_API_KEY=
   ```
3. Point your Apache VirtualHost document root to the `public/` folder (recommended) or place the folder under `htdocs/` (`.htaccess` automatically routes requests to `public/`).
4. Ensure `storage/cache/`, `storage/logs/`, and `storage/database/` are writable by the web server user.

---

## Obtaining API Keys

- **TMDB API Key (Free)**: Create an account at [themoviedb.org](https://www.themoviedb.org/settings/api), request a Developer v3 API key, and paste it into `.env` (`TMDB_API_KEY`) or **Admin Panel -> API Configuration**.
- **Google Books & Open Library**: Both work immediately out of the box without an API key. Optionally add `GOOGLE_BOOKS_API_KEY` from Google Cloud Console for higher request quotas.
