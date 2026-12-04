-- Add explicit storefront placement without changing existing Home sections.
-- Back up the relevant catalog and business tables before applying.
-- DDL implicitly commits on MariaDB; this migration is not transactionally reversible.
-- Existing mapped products retain their current Home and Shopping visibility.
-- Unmapped products remain Home-only until an admin explicitly selects Shopping.

ALTER TABLE `products`
  ADD COLUMN `display_location` ENUM('home', 'shopping', 'both') NOT NULL DEFAULT 'home'
  AFTER `home_section`;

UPDATE `products` p
JOIN `catalog_product_map` m ON m.`product_id` = p.`id`
SET p.`display_location` = 'both';

-- Verify placement and ensure no catalog, price, or historical data changed:
-- SELECT p.id,p.display_location,m.shopping_id
--   FROM products p LEFT JOIN catalog_product_map m ON m.product_id=p.id ORDER BY p.id;
-- Compare product price values, product/mapping row counts, orders, COD, and customers
-- with the separately captured read-only preflight.
--
-- Rollback before any new placement is entered:
-- ALTER TABLE `products` DROP COLUMN `display_location`;
