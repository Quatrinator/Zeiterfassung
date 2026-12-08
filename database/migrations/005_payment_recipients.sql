-- Existing payments remain unassigned. The check makes the DDL safe to retry.
SET @payment_migration = IF(
 EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='customer_payments' AND column_name='recipient_user_id'),
 'DO 0',
 'ALTER TABLE customer_payments ADD COLUMN recipient_user_id BIGINT UNSIGNED NULL, ADD CONSTRAINT payment_recipient_fk FOREIGN KEY (recipient_user_id) REFERENCES users(id)'
);
PREPARE payment_migration FROM @payment_migration;
EXECUTE payment_migration;
DEALLOCATE PREPARE payment_migration;
INSERT IGNORE INTO schema_versions(version) VALUES ('005_payment_recipients');
