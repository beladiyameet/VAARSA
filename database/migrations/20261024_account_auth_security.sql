-- Phase 2 account security migration.
-- Back up the database and rehearse on a restored isolated copy first.
-- Preflight duplicate username/email groups using the database collation before
-- adding the unique keys. Existing accounts remain usable by default; only new
-- registrations and changed email addresses require verification.
-- This migration is additive; it does not change passwords or customer records.

ALTER TABLE `users`
  ADD COLUMN `email_verified` TINYINT(1) NOT NULL DEFAULT 1 AFTER `password`,
  ADD UNIQUE KEY `uq_users_username` (`username`),
  ADD UNIQUE KEY `uq_users_email` (`email`);

CREATE TABLE `account_security_tokens` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `purpose` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `token_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `expires_at` datetime NOT NULL,
  `consumed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_account_security_tokens_hash` (`token_hash`),
  KEY `idx_account_security_tokens_user_purpose` (`user_id`, `purpose`, `consumed_at`),
  KEY `idx_account_security_tokens_expiry` (`expires_at`),
  CONSTRAINT `fk_account_security_tokens_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `login_rate_limits` (
  `scope` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `bucket_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `attempts` int(10) unsigned NOT NULL DEFAULT 0,
  `window_started_at` datetime NOT NULL,
  PRIMARY KEY (`scope`, `bucket_hash`),
  KEY `idx_login_rate_limits_window` (`window_started_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Verify duplicate groups, unique indexes, and the new tables after migration:
-- SELECT LOWER(TRIM(username)),COUNT(*) FROM users GROUP BY LOWER(TRIM(username)) HAVING COUNT(*)>1;
-- SELECT LOWER(TRIM(email)),COUNT(*) FROM users GROUP BY LOWER(TRIM(email)) HAVING COUNT(*)>1;
-- SHOW INDEX FROM users;
-- SHOW TABLES LIKE 'account_security_tokens';
-- SHOW TABLES LIKE 'login_rate_limits';
