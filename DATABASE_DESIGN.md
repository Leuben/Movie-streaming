# RwandaFlix — Database Design

Database: `RWANDAFLIX` (MariaDB 10.11, InnoDB, `utf8mb4`).
Private configuration lives at `/var/www/RwandaFlix/backend/config/database.env` (outside DocumentRoot; never committed or displayed).

## 1. Existing tables (preserved)

### `users` (existing, extended additively)
Original columns retained: `id` PK, `name`, `email` UNIQUE, `password_hash`, `role` enum('user','admin'), `created_at`.
Added by migration: `username` VARCHAR(100) UNIQUE (nullable for legacy rows), `phone`, `status` enum('active','suspended') DEFAULT 'active', `last_login_at`, `updated_at`.

### `movies` (existing, extended additively)
Original columns retained: `id` PK, `title`, `genre`, `description`, `rating`, `trailer_url`, `poster_file`, `movie_file`, `is_featured`, `created_at`, `updated_at`.
Added by migration: `release_date` DATE, `runtime_minutes` INT, `language` VARCHAR(60), `popularity` INT DEFAULT 0, `availability` enum('available','unavailable') DEFAULT 'available', `publication_status` enum('draft','published','archived') DEFAULT 'published', `archived_at`.
Existing rows remain published/available with their original poster/video files; existing files are never deleted by the migration.

## 2. New tables (all created with `CREATE TABLE IF NOT EXISTS`)

| Table | Primary key | Key relationships / constraints | Purpose |
| --- | --- | --- | --- |
| `user_profiles` | `user_id` | FK → `users(id)` ON DELETE CASCADE; `photo_file`, `photo_mime`, `bio`, `date_of_birth` | Profile details and uploaded photograph metadata. |
| `genres` | `id` | `name` UNIQUE | Admin-managed genres; seeded from distinct existing `movies.genre` values. |
| `actors` | `id` | `name` UNIQUE; `photo_file`, `bio` | Admin-managed actors. |
| `movie_cast` | `id` | FK → `movies`, `actors`; UNIQUE(`movie_id`,`actor_id`,`role`) | Cast member + role per movie. |
| `movie_images` | `id` | FK → `movies` ON DELETE CASCADE; `kind` enum('thumbnail','poster'); `file_name`, `mime`, `size_bytes`, `sort_order` | Multiple preview thumbnails, optional extra poster variants. |
| `watchlists` | `id` | FK → `users`; UNIQUE(`user_id`) | One watchlist per user. |
| `watchlist_items` | `id` | FK → `watchlists`, `movies`; UNIQUE(`watchlist_id`,`movie_id`) | Duplicate-proof saved movies. |
| `viewing_history` | `id` | FK → `users`, `movies`; index(`viewed_at`) | Simulated viewing sessions; feeds popularity and recommendations. |
| `user_preferences` | `user_id` | FK → `users`; `favourite_genres` JSON text | Favourite genres for recommendation matching. |
| `recommendation_runs` | `id` | FK → `users`; `generated_at` | One row per generation request (admin monitoring). |
| `recommendation_logs` | `id` | FK → runs/user/movie; `score`, `reason`, `displayed` | Ranked recommendations with human-readable reasons. |
| `subscription_plans` | `id` | `name` UNIQUE; `price` DECIMAL(10,2) >= 0; `duration_days`; `billing_cycle` enum('monthly','yearly'); `status` enum('active','inactive','archived') | Monthly/yearly plans with JSON features. |
| `subscriptions` | `id` | FK → `users`, `subscription_plans`; `status` enum(active,pending,expired,cancelled,suspended); dates; `previous_plan_id` self-FK | Current and historical subscription state. |
| `subscription_changes` | `id` | FK → subscriptions/users/plans; `change_type` enum(initial,renewal,upgrade,downgrade,cancel); `billing_adjustment` | Immutable change history with previous/new plan details. |
| `billing_records` | `id` | FK → users/subscriptions/plans; `reference` UNIQUE; `amount` DECIMAL >= 0; `payment_status` enum(success,pending,failed); indexes on user/date/status | Simulated payment transactions; revenue source. |
| `audit_trail` | `id` | `actor_id` FK → users SET NULL; `action`, `entity_type`, `entity_id`, `details`, `ip`, `created_at` | Append-only administrative and user action log. |

## 3. Integrity and policy rules

- All child rows use foreign keys; archived movies are **never hard-deleted** while viewing/billing/watchlist history exists.
- The public catalog queries only `publication_status = 'published' AND availability = 'available'`.
- Duplicate protection: unique email, unique username, unique watchlist item, unique billing reference, unique genre/actor names, unique subscription change idempotency where applicable.
- Revenue is computed exclusively with `SELECT SUM(amount) FROM billing_records WHERE payment_status = 'success'` — never from subscription rows.
- Subscription and payment writes use `PDO::beginTransaction()` / `commit()` / `rollBack()`.
- All queries use prepared statements with `PDO::ATTR_EMULATE_PREPARES = false`.
- Indexes: movie genre/status/date/rating, viewing history date/user/movie, billing user/date/status, subscriptions user/status/expiry, audit entity/date.

## 4. Migration and rollback

- Forward migration: `database/migrations/002_platform_extension.sql` — additive, idempotent, safe to re-run.
- It does **not** contain `DROP`, `TRUNCATE`, or `UPDATE` of existing user/movie values (except filling null legacy `username` from `name` only where the column is empty, performed in PHP-free SQL with uniqueness guard).
- Rollback instructions are in `database/migrations/ROLLBACK.md`. **Rollback is destructive by definition and must not be executed without explicit owner approval.**
- The legacy `database/schema.sql` is a dump with `DROP TABLE` statements and is retained only as historical documentation; it must never be applied to the live database.

## 5. Data-source rules

- Movies, genres, actors, cast, images, plans, subscriptions, billing, viewing activity, recommendations, analytics and audit records come from MySQL through PHP APIs.
- The only static frontend content is explanatory copy (e.g. “simulated trailer” label); no movie, plan, or analytics arrays are used as production data.
