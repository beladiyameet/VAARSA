-- Review and rehearse on a restored staging database before applying elsewhere.
-- Preflight: orders must be InnoDB and the tables/column/index below must not
-- already exist. This migration adds empty ledgers; it does not backfill data.
-- Do not infer collection, refund, fee, or product-cost events for historical rows.

ALTER TABLE `orders`
  ADD KEY `idx_orders_order_date` (`order_date`);

CREATE TABLE `cod_collection_events` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `order_line_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `collected_at` datetime NOT NULL DEFAULT current_timestamp(),
  `recorded_by` varchar(100) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_collection_order_line` (`order_line_id`),
  KEY `idx_collection_collected_at` (`collected_at`),
  CONSTRAINT `fk_collection_order_line`
    FOREIGN KEY (`order_line_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `order_refund_entries` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `order_line_id` int(11) NOT NULL,
  `entry_type` enum('refund','reversal') NOT NULL DEFAULT 'refund',
  `reverses_entry_id` bigint(20) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `refunded_at` date NOT NULL,
  `reason` varchar(500) NOT NULL,
  `recorded_by` varchar(100) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_refund_order_line` (`order_line_id`),
  KEY `idx_refund_refunded_at` (`refunded_at`),
  KEY `idx_refund_reverses_entry` (`reverses_entry_id`),
  CONSTRAINT `fk_refund_order_line`
    FOREIGN KEY (`order_line_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_refund_reversal_entry`
    FOREIGN KEY (`reverses_entry_id`) REFERENCES `order_refund_entries` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `order_line_cost_snapshots` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `order_line_id` int(11) NOT NULL,
  `unit_cost` decimal(10,2) NOT NULL,
  `recorded_at` datetime NOT NULL DEFAULT current_timestamp(),
  `recorded_by` varchar(100) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cost_snapshot_order_line` (`order_line_id`),
  KEY `idx_cost_snapshot_recorded_at` (`recorded_at`),
  CONSTRAINT `fk_cost_snapshot_order_line`
    FOREIGN KEY (`order_line_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `order_cost_adjustments` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `order_line_id` int(11) NOT NULL,
  `unit_cost_delta` decimal(10,2) NOT NULL,
  `recorded_at` datetime NOT NULL DEFAULT current_timestamp(),
  `reason` varchar(500) NOT NULL,
  `recorded_by` varchar(100) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cost_adjustment_order_line` (`order_line_id`),
  KEY `idx_cost_adjustment_recorded_at` (`recorded_at`),
  CONSTRAINT `fk_cost_adjustment_order_line`
    FOREIGN KEY (`order_line_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `order_fee_entries` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `order_line_id` int(11) DEFAULT NULL,
  `entry_type` enum('fee','reversal') NOT NULL DEFAULT 'fee',
  `reverses_entry_id` bigint(20) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `fee_date` date NOT NULL,
  `description` varchar(500) NOT NULL,
  `recorded_by` varchar(100) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_fee_order_line` (`order_line_id`),
  KEY `idx_fee_date` (`fee_date`),
  KEY `idx_fee_reverses_entry` (`reverses_entry_id`),
  CONSTRAINT `fk_fee_order_line`
    FOREIGN KEY (`order_line_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_fee_reversal_entry`
    FOREIGN KEY (`reverses_entry_id`) REFERENCES `order_fee_entries` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Verification after applying:
-- SHOW TABLES LIKE 'cod_collection_events';
-- SHOW TABLES LIKE 'order_refund_entries';
-- SHOW TABLES LIKE 'order_line_cost_snapshots';
-- SHOW TABLES LIKE 'order_cost_adjustments';
-- SHOW TABLES LIKE 'order_fee_entries';
-- SELECT COUNT(*) FROM orders; -- must be unchanged
-- Rollback is intentionally not automated: once any accounting event is recorded,
-- dropping these ledgers would destroy audit evidence.
