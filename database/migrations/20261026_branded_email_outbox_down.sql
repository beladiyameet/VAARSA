-- Migration: 20261026_branded_email_outbox_down.sql

ALTER TABLE `order_event_email_outbox`
    DROP COLUMN `html_body`,
    MODIFY COLUMN `event_type` ENUM('shipped','delivered','cancelled','payment_completed') NOT NULL;
