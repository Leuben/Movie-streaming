# RwandaFlix — Initial Project Audit

**Audit date:** 2026-12-01
**Auditor role:** Full-stack architecture / security / QA review
**Scope:** Existing source at `/var/www/RwandaFlix`, deployed frontend at `/var/www/html/RwandaFlix`, Apache/PHP-FPM config, MariaDB database `RWANDAFLIX`.

> No database credentials, secrets, or private configuration values are reproduced in this document.

## 1. Project layout

| Location | Contents |
| --- | --- |
| `/var/www/RwandaFlix/src` | React 18 + Vite source (JSX, SCSS) |
| `/var/www/RwandaFlix/backend/config` | Private PDO configuration (`database.php`, `database.env`) — outside DocumentRoot |
| `/var/www/RwandaFlix/backend/src` | CLI account creation helpers and shared PHP API code |
| `/var/www/RwandaFlix/api` | **Staging copy** of deployed PHP endpoints (also present under `/var/www/html/RwandaFlix/api`) |
| `/var/www/html/RwandaFlix` | Apache DocumentRoot: built React bundle (`index.html`, `assets/`) + live `api/`, legacy `posters/` |
| `/var/www/RwandaFlix/storage` | Private media storage (`posters/`, `movies/`), outside DocumentRoot |
| `/var/www/RwandaFlix/database` | `schema.sql` (destructive dump, not a migration) |
| `/var/www/RwandaFlix/admin-upgrade-staging`, `backups` | Earlier upgrade overlay and backups (preserved, not active source) |

Apache rewrites unknown frontend paths to `/RwandaFlix/index.html` but explicitly excludes `/RwandaFlix/api/*`, so direct URL navigation to React routes works.

## 2. Frontend audit

- **Stack present:** React 18, React Router 6, MUI 5, Emotion, Recharts 2, SCSS (`sass-embedded`), Vite 5. All required major frontend technologies are already installed; no new framework is needed.
- **Missing from `package.json`:** `react-toastify` and `@mui/icons-material`. An equivalent notification system can be built with MUI `Snackbar`/`Alert` (already installed) — no unnecessary dependency.
- **Working:** `ThemeProvider` with persisted light/dark preference; protected routes wait for PHP session verification; movie cards and details dialog; MUI-based login form; MUI pagination in catalog; DB-driven movie list.
- **Broken / incomplete:**
  - There is **no registration route or page**, yet `/subscription` links to `/register`; the catch-all redirects it to Home.
  - Login always navigates to `/dashboard`; non-admin users are bounced back to Home by the admin-only guard.
  - Watchlist and subscription state in `DataContent.jsx` are browser-only arrays (`watchlist: []`, `subscription: null`) and reset on reload — explicitly commented as temporary.
  - Profile page shows a hardcoded “Member since 2024”, browser-only watchlist, and no editing, photo upload, or password change.
  - Subscription page uses hardcoded `plans` array and frontend `subscribe(plan.name)`; no pricing, dates, billing, or backend call.
  - Movie catalog supports only query, genre, min-rating and two sort modes; no sort by release date/popularity, no year/availability filters, no real MUI DataGrid (Cards are permitted), no DB-provided popularity/stats.
  - Movie details dialog lacks release date, runtime, language, cast/roles, thumbnails, popularity, viewing statistics, and a clearly labelled simulated trailer.
  - Dashboard has 4 basic cards and one Recharts bar chart of movie ratings; required subscription/user/genre/revenue/trend analytics are absent.
  - No admin pages for genres, actors, subscription plans, users, reports, billing monitoring; no dedicated Watchlist, Recommendations, My Subscription, Billing History, Genres, Actors, Users, Reports routes.
  - Validation helper only checks min 6-character passwords and 2 MB JPG/PNG; inconsistent with backend and assessment.
  - No notification system at all.

## 3. Backend audit

- **Live endpoints** (`/var/www/html/RwandaFlix/api`): `health.php`, `login.php`, `session.php`, `logout.php`, `movies.php`, `admin_movie.php`, `admin_csrf.php`, `admin_stats.php`, `media.php`.
- **Working and worth preserving:** PDO with emulated prepares disabled; `password_hash()` / `password_verify()`; strict session cookie settings; session regeneration on login; DB role re-check on every admin request; admin CSRF token plus Origin/Sec-Fetch-Site checks; private media storage with byte-range streaming; finfo-based MIME validation; generic 500 responses with errors only in logs.
- **Missing endpoints:** registration, profile read/update, profile photo upload, password change, genres, actors, cast, movie images, movie details, watchlist, viewing history, recommendations, preferences, subscription plans, subscriptions/upgrade/downgrade/cancel/renew, billing history, payment simulation, analytics, audit trail, user administration, general CSRF.
- **Problems found:**
  - `admin_movie.php` performs a **hard delete** of movie rows and files, and `schema.sql` contains `DROP TABLE IF EXISTS` for both existing tables. These are destructive and must not be used as-is.
  - Movie schema has no release date, runtime, language, cast, thumbnails, publication status, availability, or popularity.
  - No column for a username; registration requirement cannot be met.
  - No session inactivity enforcement/expiration metadata.
  - Hardcoded genre list in `admin_movie.php` and `MovieForm.jsx` instead of a genre table.
  - `mysqli`/SQL injection risk is low (prepared statements used), but no centralized validation/authorization layer exists for future endpoints.

## 4. Database audit

Live database `RWANDAFLIX` (MariaDB 10.11), inspected read-only:

| Table | Rows | Notes |
| --- | --- | --- |
| `users` | 2 | `id`, `name`, `email` (unique), `password_hash`, `role` enum(user, admin), `created_at`. One admin, one user. |
| `movies` | 1 | `id`, `title`, `genre`, `description`, `rating`, `trailer_url`, `poster_file`, `movie_file`, `is_featured`, timestamps. |
| **All 15+ assessment tables** | — | Absent (`user_profiles`, `genres`, `actors`, `movie_cast`, `movie_images`, `watchlists`, `watchlist_items`, `viewing_history`, `recommendation_logs`, `subscription_plans`, `subscriptions`, `billing_records`, `user_preferences`, etc.). |

`database/schema.sql` is a mysqldump containing `DROP TABLE` statements; it must be treated as documentation only. A new incremental migration is required. Existing records and uploaded files will be preserved.

## 5. Deployment / configuration

- PHP 8.4, Apache + PHP-FPM running; `GET /RwandaFlix/api/health.php` returns HTTP 200.
- `vite.config.js` uses `base: '/RwandaFlix/'`; deployment requires `npm run build` then copying `dist/` into the DocumentRoot without touching `/api`.
- Private config (`database.env`) is correctly outside the DocumentRoot; keep it that way.
- Storage directories exist and are writable; uploaded files are referenced only by random hashed filenames through `media.php`.

## 6. Risk register

| Risk | Severity | Mitigation |
| --- | --- | --- |
| Destructive SQL (`schema.sql`, hard delete movie action) | High | Replace with additive migrations, soft archive, approval required for any drop. |
| Hardcoded browser-only watchlist/subscription | High | Move ownership, pricing, dates, and payment outcomes to PHP + MySQL. |
| Missing registration | High | Add validated API + page with duplicate checks. |
| Frontend-only authorization | High | Middleware re-checks DB role/session on every protected endpoint. |
| Inconsistent validation / password policy | Medium | Shared server-side validators, stronger client hints. |
| No audit trail | Medium | Add append-only `audit_trail` table written by API mutations. |
| No tests | High | Add API smoke/security tests and record actual results. |

## 7. Initial status summary

- **COMPLETE:** stack selection, secure DB config, login/logout/session, private media serving, basic movie CRUD, theme, protected admin routes, basic catalog.
- **PARTIALLY COMPLETE:** movie form (fields/validation/images), dashboard (one chart), catalog (some filters), navigation (missing areas), profile (view only).
- **NOT IMPLEMENTED:** registration, profile editing/photo/password, genres/actors/cast tables and dialogs, thumbnails, publication/availability, watchlist persistence, recommendations, viewing history, subscriptions/billing/simulated payments, analytics, audit trail, notifications, tests.
- **BROKEN:** `/register` link, post-login redirect for non-admins, browser-only state that disappears on reload, destructive delete/schema script.

See `REQUIREMENTS_TRACEABILITY.md` for the item-by-item matrix and `DEVELOPMENT_ROADMAP.md` for the implementation phases.
