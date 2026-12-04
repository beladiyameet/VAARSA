ALTER TABLE orders
    ADD COLUMN checkout_id BIGINT UNSIGNED DEFAULT NULL AFTER quantity,
    ADD KEY orders_checkout_id_idx (checkout_id);

CREATE TABLE payment_transactions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT(11) NOT NULL,
    gateway VARCHAR(20) NOT NULL,
    gateway_order_id VARCHAR(100) NOT NULL,
    gateway_payment_id VARCHAR(100) DEFAULT NULL,
    amount_paise BIGINT UNSIGNED NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'INR',
    status VARCHAR(24) NOT NULL DEFAULT 'created',
    address TEXT NOT NULL,
    phone VARCHAR(20) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY payment_transactions_gateway_order_uq (gateway_order_id),
    UNIQUE KEY payment_transactions_gateway_payment_uq (gateway_payment_id),
    KEY payment_transactions_user_idx (user_id),
    CONSTRAINT payment_transactions_user_fk
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
