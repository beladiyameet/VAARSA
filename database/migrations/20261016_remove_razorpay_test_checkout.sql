DROP TABLE payment_transactions;

ALTER TABLE orders
    DROP INDEX orders_checkout_id_idx,
    DROP COLUMN checkout_id;
