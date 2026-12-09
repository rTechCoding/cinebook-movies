# CineBook Admin Setup & Operations Guide

## Default Administrator Credentials

Both `database/cinebook_mysql.sql` and `database/cinebook_sqlite.sql` seed an initial administrator account:

- **Login URL**: `/login` (then open `/admin`)
- **Email**: `admin@cinebook.app`
- **Username**: `cinebook_admin`
- **Password**: `Admin@CineBook2026!`

> **Important Security Notice**: Sign in immediately and change this password under **Settings -> Security & Password** before deploying to any public server.

---

## Admin Panel Capabilities (`/admin`)

1. **Analytics Overview**: Total users, reviews (with pending queue count), favorites, watchlists, reading lists, search volume, top search queries, and API connection status.
2. **User Management**: Search users, update roles (`user`, `moderator`, `admin`), and manage account status (`active`, `suspended`, `banned`). Self-demotion and self-suspension are blocked for safety.
3. **Review Moderation**: Filter community reviews, approve or reject pending reviews, or delete inappropriate content.
4. **Featured Content**: Pin custom featured movies (TMDB ID) or books (`gb_...` / `ol_...`) to the Homepage Hero Carousel.
5. **API Configuration**: Save or rotate `TMDB_API_KEY` and `GOOGLE_BOOKS_API_KEY` directly from the UI (stored AES-256-CBC encrypted in `site_settings`) and clear cached API responses.
6. **Site Settings & Inbox**: Configure site name, tagline, hero autoplay interval, registration toggle, review moderation toggle, contact email, and review/resolve Contact Us submissions.
