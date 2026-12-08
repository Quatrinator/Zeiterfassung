-- Leave all customer IDs, existing bookings, accounts and rates untouched.
-- The column check also permits retry after a successful ALTER but before version registration.
SET @company_migration = IF(
 EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='companies' AND column_name='active'),
 'DO 0',
 'ALTER TABLE companies ADD COLUMN active BOOLEAN NOT NULL DEFAULT TRUE, ADD COLUMN version INT UNSIGNED NOT NULL DEFAULT 1'
);
PREPARE company_migration FROM @company_migration;
EXECUTE company_migration;
DEALLOCATE PREPARE company_migration;
INSERT IGNORE INTO schema_versions(version) VALUES ('003_multiple_customers');
