-- REVIEW BEFORE DEPLOYMENT. Do not run against a live database without a verified
-- backup and a successful rehearsal on a restored copy of this exact database.
-- DDL implicitly commits on MariaDB; this script is not transactionally reversible.
-- It deliberately retains product, product_2, shopping, and historical order keys.
--
-- Preconditions:
--   * MariaDB 10.4+; product, product_2, shopping, orders, cod are InnoDB.
--   * products, product_legacy_map, and catalog_product_map do not already exist.
--   * orders.unified_product_id, product_name_snapshot, and product_image_snapshot
--     do not already exist.
--   * Review all preflight counts and the orphan-reference query at the bottom first.
--   * No Shop mappings are inserted: SKU/package identity remains unverified.
--
-- Suggested preflight:
-- SELECT VERSION();
-- SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
--   WHERE TABLE_SCHEMA=DATABASE()
--   AND TABLE_NAME IN ('product','product_2','shopping','orders','cod');
-- SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS
--   WHERE TABLE_SCHEMA=DATABASE()
--   AND TABLE_NAME IN ('products','product_legacy_map','catalog_product_map','orders')
--   AND COLUMN_NAME IN ('product_table','unified_product_id','product_name_snapshot','product_image_snapshot');
-- SELECT 'product' AS source_table,COUNT(*) AS row_count FROM product
-- UNION ALL SELECT 'product_2',COUNT(*) FROM product_2;
-- SELECT product_table,COUNT(*) AS order_count,COUNT(DISTINCT product_id) AS distinct_ids
--   FROM orders GROUP BY product_table;
-- SELECT o.product_table,o.product_id,COUNT(*) AS order_count
--   FROM orders o
--   LEFT JOIN product p ON o.product_table='product' AND p.id=o.product_id
--   LEFT JOIN product_2 p2 ON o.product_table='product_2' AND p2.id=o.product_id
--   WHERE (o.product_table='product' AND p.id IS NULL)
--      OR (o.product_table='product_2' AND p2.id IS NULL)
--   GROUP BY o.product_table,o.product_id;
--
-- Stop if any precondition differs. The only current category distinction is the
-- original Home collection (product vs product_2); it is retained as home_section.
-- No historical product names/images are backfilled into order snapshots.

CREATE TABLE `products` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `legacy_table` enum('product','product_2') DEFAULT NULL,
  `legacy_id` int(11) DEFAULT NULL,
  `home_section` enum('product','product_2') NOT NULL,
  `product_img` varchar(100) NOT NULL,
  `name` varchar(255) DEFAULT NULL,
  `price` decimal(10,2) DEFAULT NULL,
  `real_price` decimal(10,2) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_products_legacy_identity` (`legacy_table`,`legacy_id`),
  KEY `idx_products_home_section_active` (`home_section`,`is_active`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `products` (`legacy_table`,`legacy_id`,`home_section`,`product_img`,`name`,`price`,`real_price`)
SELECT 'product',`id`,'product',`product_img`,`name`,`price`,`real_price` FROM `product`
UNION ALL
SELECT 'product_2',`id`,'product_2',`product_img`,`name`,`price`,`real_price` FROM `product_2`;

CREATE TABLE `product_legacy_map` (
  `old_table` enum('product','product_2') NOT NULL,
  `old_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  PRIMARY KEY (`old_table`,`old_id`),
  UNIQUE KEY `uq_product_legacy_map_product` (`product_id`),
  CONSTRAINT `fk_product_legacy_map_product`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `product_legacy_map` (`old_table`,`old_id`,`product_id`)
SELECT `legacy_table`,`legacy_id`,`id` FROM `products`;

CREATE TABLE `catalog_product_map` (
  `shopping_id` int(100) NOT NULL,
  `product_id` int(11) NOT NULL,
  PRIMARY KEY (`shopping_id`),
  UNIQUE KEY `uq_catalog_product_map_product` (`product_id`),
  CONSTRAINT `fk_catalog_product_map_shopping`
    FOREIGN KEY (`shopping_id`) REFERENCES `shopping` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_catalog_product_map_product`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `orders`
  ADD COLUMN `unified_product_id` int(11) DEFAULT NULL AFTER `product_table`,
  ADD COLUMN `product_name_snapshot` varchar(255) DEFAULT NULL AFTER `quantity`,
  ADD COLUMN `product_image_snapshot` varchar(255) DEFAULT NULL AFTER `product_name_snapshot`,
  ADD KEY `idx_orders_unified_product_id` (`unified_product_id`);

-- Backfill only exact legacy-source identities that still exist in the mapping.
-- Keep product_table/product_id unchanged; legacy shopping orders remain as-is.
UPDATE `orders` o
JOIN `product_legacy_map` m
  ON m.`old_table`=o.`product_table` AND m.`old_id`=o.`product_id`
SET o.`unified_product_id`=m.`product_id`
WHERE o.`unified_product_id` IS NULL;

ALTER TABLE `orders`
  ADD CONSTRAINT `fk_orders_unified_product`
    FOREIGN KEY (`unified_product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT;

-- Post-migration checks; compare the two source counts/values with products and map.
-- SELECT (SELECT COUNT(*) FROM product)+(SELECT COUNT(*) FROM product_2) AS source_rows,
--        COUNT(*) AS unified_rows FROM products;
-- SELECT m.old_table,m.old_id,p.id,p.home_section,p.name,p.product_img,p.price,p.real_price
--   FROM product_legacy_map m JOIN products p ON p.id=m.product_id
--   ORDER BY m.old_table,m.old_id;
-- SELECT COUNT(*) AS source_value_mismatches FROM (
--   SELECT p.id FROM product p
--   LEFT JOIN product_legacy_map m ON m.old_table='product' AND m.old_id=p.id
--   LEFT JOIN products u ON u.id=m.product_id
--   WHERE u.id IS NULL OR NOT (u.name<=>p.name) OR u.product_img<>p.product_img
--      OR NOT (u.price<=>p.price) OR NOT (u.real_price<=>p.real_price)
--   UNION ALL
--   SELECT p2.id FROM product_2 p2
--   LEFT JOIN product_legacy_map m ON m.old_table='product_2' AND m.old_id=p2.id
--   LEFT JOIN products u ON u.id=m.product_id
--   WHERE u.id IS NULL OR NOT (u.name<=>p2.name) OR u.product_img<>p2.product_img
--      OR NOT (u.price<=>p2.price) OR NOT (u.real_price<=>p2.real_price)
-- ) AS source_mismatches;
-- SELECT COUNT(*) AS missing_legacy_map_rows
--   FROM products p LEFT JOIN product_legacy_map m ON m.product_id=p.id
--   WHERE m.product_id IS NULL;
-- SELECT product_table,product_id,unified_product_id,total_price,quantity
--   FROM orders ORDER BY id;
-- SELECT COUNT(*) AS unmapped_legacy_order_rows
--   FROM orders
--   WHERE product_table IN ('product','product_2') AND unified_product_id IS NULL;
-- Compare pre/post order count, SUM(total_price*quantity), quantity totals, and COD
-- row count from the recorded staging preflight. No historical order amounts or
-- COD rows are updated by this migration.
--
-- Never drop either legacy catalog table as part of this migration. Keep them
-- read-only until a separately approved cleanup after deployment validation.
