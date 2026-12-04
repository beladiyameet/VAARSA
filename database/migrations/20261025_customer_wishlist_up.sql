-- Phase 2 customer wishlist migration.
-- Staging-first schema migration for authenticated user wishlist persistence.
-- Creates the customer_wishlist table linking users to catalog products.
-- Cascades deletion when a user or product is deleted.
--
-- Preconditions:
--   * MariaDB 10.4+; users and products tables are InnoDB.
--   * customer_wishlist does not already exist.

CREATE TABLE IF NOT EXISTS `customer_wishlist` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_customer_wishlist_user_product` (`user_id`, `product_id`),
  KEY `idx_customer_wishlist_user` (`user_id`),
  KEY `idx_customer_wishlist_product` (`product_id`),
  CONSTRAINT `fk_customer_wishlist_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_customer_wishlist_product`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
