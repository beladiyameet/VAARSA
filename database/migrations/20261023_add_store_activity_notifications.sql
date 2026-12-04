-- Review and apply to an isolated restored database before any other deployment.
-- No existing orders, products, or account data are changed or backfilled.

CREATE TABLE `store_activity_notifications` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `recipient_type` enum('customer','admin') NOT NULL,
  `recipient_id` int(11) NOT NULL,
  `event_key` char(32) NOT NULL,
  `event_type` enum(
    'order_placed',
    'order_status',
    'product_added',
    'product_updated',
    'product_archived',
    'product_restored'
  ) NOT NULL,
  `entity_id` bigint(20) NOT NULL,
  `title` varchar(160) NOT NULL,
  `message` varchar(300) NOT NULL,
  `target_url` varchar(255) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `read_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_store_activity_recipient_event` (`recipient_type`,`recipient_id`,`event_key`),
  KEY `idx_store_activity_unread` (`recipient_type`,`recipient_id`,`read_at`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
