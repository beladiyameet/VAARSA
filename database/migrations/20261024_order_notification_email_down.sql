-- Roll back only after confirming the outbox contains no email delivery
-- history that must be retained. This does not restore deleted_at state.

DROP TABLE `order_event_email_outbox`;

ALTER TABLE `store_activity_notifications`
  DROP COLUMN `deleted_at`;
