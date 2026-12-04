ALTER TABLE orders
    ADD COLUMN customer_deleted_at DATETIME DEFAULT NULL AFTER order_date;
