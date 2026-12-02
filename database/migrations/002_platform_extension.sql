-- ============================================================
-- RwandaFlix additive platform migration (idempotent)
-- Target: existing RWANDAFLIX MariaDB database
-- Safe: no DROP, no TRUNCATE, no deletion/overwrite of existing rows
--       or uploaded media files.
-- Apply once: mariadb RWANDAFLIX < 002_platform_extension.sql
-- ============================================================

-- ---------- Extend existing users table ----------
ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `username` VARCHAR(100) NULL AFTER `name`,
  ADD COLUMN IF NOT EXISTS `phone` VARCHAR(30) NULL AFTER `email`,
  ADD COLUMN IF NOT EXISTS `status` ENUM('active','suspended') NOT NULL DEFAULT 'active' AFTER `role`,
  ADD COLUMN IF NOT EXISTS `last_login_at` DATETIME NULL AFTER `created_at`,
  ADD COLUMN IF NOT EXISTS `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `last_login_at`,
  ADD UNIQUE KEY IF NOT EXISTS `uq_users_username` (`username`),
  ADD KEY IF NOT EXISTS `idx_users_status` (`status`);

-- Populate only the newly added column for legacy rows (no existing values changed).
UPDATE `users` SET `username` = CONCAT('user_', `id`)
  WHERE `username` IS NULL OR `username` = '';

-- ---------- Extend existing movies table ----------
ALTER TABLE `movies`
  ADD COLUMN IF NOT EXISTS `release_date` DATE NULL AFTER `rating`,
  ADD COLUMN IF NOT EXISTS `runtime_minutes` INT UNSIGNED NULL AFTER `release_date`,
  ADD COLUMN IF NOT EXISTS `language` VARCHAR(60) NOT NULL DEFAULT 'English' AFTER `runtime_minutes`,
  ADD COLUMN IF NOT EXISTS `popularity` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `is_featured`,
  ADD COLUMN IF NOT EXISTS `availability` ENUM('available','unavailable') NOT NULL DEFAULT 'available' AFTER `popularity`,
  ADD COLUMN IF NOT EXISTS `publication_status` ENUM('draft','published','archived') NOT NULL DEFAULT 'published' AFTER `availability`,
  ADD COLUMN IF NOT EXISTS `archived_at` DATETIME NULL AFTER `publication_status`,
  ADD KEY IF NOT EXISTS `idx_movies_publication` (`publication_status`, `availability`),
  ADD KEY IF NOT EXISTS `idx_movies_release` (`release_date`),
  ADD KEY IF NOT EXISTS `idx_movies_popularity` (`popularity`);

-- ---------- Profile ----------
CREATE TABLE IF NOT EXISTS `user_profiles` (
  `user_id` BIGINT UNSIGNED NOT NULL,
  `photo_file` VARCHAR(120) NULL,
  `photo_mime` VARCHAR(60) NULL,
  `photo_size` INT UNSIGNED NULL DEFAULT 0,
  `bio` TEXT NULL,
  `date_of_birth` DATE NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  CONSTRAINT `fk_profiles_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Genres and actors ----------
CREATE TABLE IF NOT EXISTS `genres` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(80) NOT NULL,
  `description` VARCHAR(255) NOT NULL DEFAULT '',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_genres_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `actors` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `bio` TEXT NULL,
  `photo_file` VARCHAR(120) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_actors_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed genres from movies already in the database (insert-only).
INSERT INTO `genres` (`name`, `description`)
  SELECT DISTINCT `genre`, 'Imported from existing movie catalogue'
  FROM `movies`
  WHERE `genre` IS NOT NULL AND `genre` <> ''
  ON DUPLICATE KEY UPDATE `name` = `genres`.`name`;

INSERT IGNORE INTO `genres` (`name`, `description`) VALUES
  ('Action', 'High-energy adventure films'),
  ('Drama', 'Character-driven stories'),
  ('Sci-Fi', 'Science fiction and speculative films'),
  ('Comedy', 'Light-hearted entertainment'),
  ('Thriller', 'Suspense and intrigue'),
  ('Documentary', 'Factual storytelling'),
  ('Romance', 'Love and relationships'),
  ('Horror', 'Suspense and fear'),
  ('Animation', 'Animated features'),
  ('Other', 'Other genres');

CREATE TABLE IF NOT EXISTS `movie_cast` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `movie_id` BIGINT UNSIGNED NOT NULL,
  `actor_id` BIGINT UNSIGNED NOT NULL,
  `role_name` VARCHAR(120) NOT NULL DEFAULT 'Cast',
  `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_movie_cast` (`movie_id`, `actor_id`, `role_name`),
  KEY `idx_cast_actor` (`actor_id`),
  CONSTRAINT `fk_cast_movie` FOREIGN KEY (`movie_id`) REFERENCES `movies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cast_actor` FOREIGN KEY (`actor_id`) REFERENCES `actors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `movie_images` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `movie_id` BIGINT UNSIGNED NOT NULL,
  `kind` ENUM('thumbnail','poster') NOT NULL DEFAULT 'thumbnail',
  `file_name` VARCHAR(120) NOT NULL,
  `mime` VARCHAR(60) NOT NULL,
  `size_bytes` INT UNSIGNED NOT NULL DEFAULT 0,
  `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
  `uploaded_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_images_movie` (`movie_id`, `kind`),
  CONSTRAINT `fk_images_movie` FOREIGN KEY (`movie_id`) REFERENCES `movies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Watchlist ----------
CREATE TABLE IF NOT EXISTS `watchlists` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_watchlist_user` (`user_id`),
  CONSTRAINT `fk_watchlists_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `watchlist_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `watchlist_id` BIGINT UNSIGNED NOT NULL,
  `movie_id` BIGINT UNSIGNED NOT NULL,
  `added_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_watchlist_item` (`watchlist_id`, `movie_id`),
  KEY `idx_watchlist_items_movie` (`movie_id`),
  CONSTRAINT `fk_items_watchlist` FOREIGN KEY (`watchlist_id`) REFERENCES `watchlists` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_items_movie` FOREIGN KEY (`movie_id`) REFERENCES `movies` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Viewing and preferences ----------
CREATE TABLE IF NOT EXISTS `viewing_history` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `movie_id` BIGINT UNSIGNED NOT NULL,
  `viewed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `simulated_duration_seconds` INT UNSIGNED NOT NULL DEFAULT 0,
  `device` VARCHAR(60) NOT NULL DEFAULT 'browser',
  `completed` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_viewing_user_date` (`user_id`, `viewed_at`),
  KEY `idx_viewing_movie` (`movie_id`),
  KEY `idx_viewing_date` (`viewed_at`),
  CONSTRAINT `fk_viewing_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_viewing_movie` FOREIGN KEY (`movie_id`) REFERENCES `movies` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_preferences` (
  `user_id` BIGINT UNSIGNED NOT NULL,
  `favourite_genres` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  CONSTRAINT `fk_preferences_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Recommendations ----------
CREATE TABLE IF NOT EXISTS `recommendation_runs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `generated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `algorithm_version` VARCHAR(20) NOT NULL DEFAULT 'v1',
  PRIMARY KEY (`id`),
  KEY `idx_rec_runs_user` (`user_id`, `generated_at`),
  CONSTRAINT `fk_rec_runs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `recommendation_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `run_id` BIGINT UNSIGNED NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `movie_id` BIGINT UNSIGNED NOT NULL,
  `score` INT UNSIGNED NOT NULL DEFAULT 0,
  `reason` VARCHAR(255) NOT NULL DEFAULT '',
  `displayed` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rec_logs_user` (`user_id`, `created_at`),
  UNIQUE KEY `uq_rec_run_movie` (`run_id`, `movie_id`),
  CONSTRAINT `fk_rec_logs_run` FOREIGN KEY (`run_id`) REFERENCES `recommendation_runs` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rec_logs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rec_logs_movie` FOREIGN KEY (`movie_id`) REFERENCES `movies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Subscriptions and billing ----------
CREATE TABLE IF NOT EXISTS `subscription_plans` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `description` TEXT NOT NULL DEFAULT '',
  `price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `duration_days` INT UNSIGNED NOT NULL DEFAULT 30,
  `billing_cycle` ENUM('monthly','yearly') NOT NULL DEFAULT 'monthly',
  `features` TEXT NULL,
  `status` ENUM('active','inactive','archived') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_plan_name` (`name`),
  KEY `idx_plan_status` (`status`),
  CONSTRAINT `chk_plan_price` CHECK (`price` >= 0),
  CONSTRAINT `chk_plan_duration` CHECK (`duration_days` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert-only starter plans; existing plans are never modified.
INSERT IGNORE INTO `subscription_plans`
  (`name`, `description`, `price`, `duration_days`, `billing_cycle`, `features`, `status`) VALUES
  ('Basic Monthly', 'Standard catalogue access on one device.', 5.00, 30, 'monthly',
   '["Standard catalogue","1 device","Email support"]', 'active'),
  ('Premium Monthly', 'Full catalogue access on four devices.', 12.00, 30, 'monthly',
   '["Full catalogue","4 devices","Priority support"]', 'active'),
  ('Basic Yearly', 'Standard catalogue access, billed annually.', 50.00, 365, 'yearly',
   '["Standard catalogue","1 device","2 months free"]', 'active'),
  ('Premium Yearly', 'Full catalogue access, billed annually.', 120.00, 365, 'yearly',
   '["Full catalogue","4 devices","2 months free","Priority support"]', 'active');

CREATE TABLE IF NOT EXISTS `subscriptions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `plan_id` BIGINT UNSIGNED NOT NULL,
  `previous_plan_id` BIGINT UNSIGNED NULL,
  `status` ENUM('active','pending','expired','cancelled','suspended') NOT NULL DEFAULT 'pending',
  `start_date` DATETIME NULL,
  `expiry_date` DATETIME NULL,
  `renewal_date` DATETIME NULL,
  `effective_date` DATETIME NULL,
  `cancelled_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_subscriptions_user_status` (`user_id`, `status`),
  KEY `idx_subscriptions_expiry` (`expiry_date`),
  CONSTRAINT `fk_subscriptions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_subscriptions_plan` FOREIGN KEY (`plan_id`) REFERENCES `subscription_plans` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_subscriptions_prev_plan` FOREIGN KEY (`previous_plan_id`) REFERENCES `subscription_plans` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `subscription_changes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` BIGINT UNSIGNED NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `previous_plan_id` BIGINT UNSIGNED NULL,
  `new_plan_id` BIGINT UNSIGNED NOT NULL,
  `change_type` ENUM('initial','renewal','upgrade','downgrade','cancel','status') NOT NULL,
  `effective_date` DATETIME NULL,
  `billing_adjustment` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `details` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sub_changes_user` (`user_id`, `created_at`),
  CONSTRAINT `fk_changes_subscription` FOREIGN KEY (`subscription_id`) REFERENCES `subscriptions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_changes_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_changes_new_plan` FOREIGN KEY (`new_plan_id`) REFERENCES `subscription_plans` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_changes_prev_plan` FOREIGN KEY (`previous_plan_id`) REFERENCES `subscription_plans` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `billing_records` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `subscription_id` BIGINT UNSIGNED NOT NULL,
  `plan_id` BIGINT UNSIGNED NOT NULL,
  `reference` VARCHAR(80) NOT NULL,
  `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `currency` CHAR(3) NOT NULL DEFAULT 'USD',
  `payment_status` ENUM('success','pending','failed') NOT NULL DEFAULT 'pending',
  `payment_method` VARCHAR(40) NOT NULL DEFAULT 'simulated',
  `transaction_type` ENUM('initial','renewal','upgrade','downgrade') NOT NULL DEFAULT 'initial',
  `details` TEXT NULL,
  `idempotency_key` VARCHAR(120) NULL,
  `paid_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_billing_reference` (`reference`),
  UNIQUE KEY `uq_billing_idempotency` (`idempotency_key`),
  KEY `idx_billing_user_date` (`user_id`, `created_at`),
  KEY `idx_billing_status_date` (`payment_status`, `created_at`),
  KEY `idx_billing_subscription` (`subscription_id`),
  CONSTRAINT `chk_billing_amount` CHECK (`amount` >= 0),
  CONSTRAINT `fk_billing_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_billing_subscription` FOREIGN KEY (`subscription_id`) REFERENCES `subscriptions` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_billing_plan` FOREIGN KEY (`plan_id`) REFERENCES `subscription_plans` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Audit trail (append-only by convention) ----------
CREATE TABLE IF NOT EXISTS `audit_trail` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `actor_id` BIGINT UNSIGNED NULL,
  `action` VARCHAR(100) NOT NULL,
  `entity_type` VARCHAR(60) NOT NULL,
  `entity_id` VARCHAR(60) NULL,
  `details` TEXT NULL,
  `ip` VARCHAR(45) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_actor_date` (`actor_id`, `created_at`),
  KEY `idx_audit_entity` (`entity_type`, `entity_id`),
  CONSTRAINT `fk_audit_actor` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Migration marker (insert-only).
CREATE TABLE IF NOT EXISTS `schema_migrations` (
  `version` VARCHAR(40) NOT NULL,
  `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `schema_migrations` (`version`) VALUES ('002_platform_extension');
