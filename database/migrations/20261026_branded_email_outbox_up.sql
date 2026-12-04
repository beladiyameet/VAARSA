-- Migration: 20261026_branded_email_outbox_up.sql
-- Adds html_body column to order_event_email_outbox and adds 'order_confirmed' to event_type enum.

ALTER TABLE `order_event_email_outbox`
    MODIFY COLUMN `event_type` ENUM('order_confirmed','shipped','delivered','cancelled','payment_completed') NOT NULL,
    ADD COLUMN `html_body` MEDIUMTEXT NULL AFTER `body`;
