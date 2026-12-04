-- Add deletion markers to preserve notification event keys after a user clears
-- their feed, and add a small outbox for idempotent order-event emails.
-- Apply only after backing up and rehearsing on an isolated restored database.

ALTER TABLE `store_activity_notifications`
  ADD COLUMN `deleted_at` datetime DEFAULT NULL AFTER `read_at`;

CREATE TABLE `order_event_email_outbox` (
  `event_key` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `order_group_id` bigint(20) NOT NULL,
  `customer_id` int(11) NOT NULL,
  `recipient_email` varchar(100) NOT NULL,
  `event_type` enum('shipped','delivered','cancelled','payment_completed') NOT NULL,
  `subject` varchar(160) NOT NULL,
  `body` text NOT NULL,
  `delivery_status` enum('queued','sending','sent','failed') NOT NULL DEFAULT 'queued',
  `attempt_count` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `claimed_at` datetime DEFAULT NULL,
  `next_attempt_at` datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `sent_at` datetime DEFAULT NULL,
  PRIMARY KEY (`event_key`),
  KEY `idx_order_email_retry` (`delivery_status`,`next_attempt_at`,`created_at`),
  KEY `idx_order_email_customer` (`customer_id`,`order_group_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
