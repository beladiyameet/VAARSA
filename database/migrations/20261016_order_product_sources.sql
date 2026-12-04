ALTER TABLE orders
    DROP FOREIGN KEY orders_ibfk_1,
    ADD COLUMN product_table VARCHAR(32) NOT NULL DEFAULT 'shopping' AFTER product_id;

ALTER TABLE contact_form
    MODIFY mobile_number VARCHAR(20) DEFAULT NULL;
