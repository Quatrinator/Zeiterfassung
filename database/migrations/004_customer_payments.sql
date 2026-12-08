CREATE TABLE IF NOT EXISTS customer_payments (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 company_id BIGINT UNSIGNED NOT NULL,
 received_on DATE NOT NULL,
 amount_cents BIGINT UNSIGNED NOT NULL CHECK (amount_cents > 0),
 note VARCHAR(500) NOT NULL,
 created_by BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 voided_at DATETIME NULL,
 FOREIGN KEY(company_id) REFERENCES companies(id),
 FOREIGN KEY(created_by) REFERENCES users(id),
 INDEX (company_id,received_on,id)
) ENGINE=InnoDB;
INSERT IGNORE INTO schema_versions(version) VALUES ('004_customer_payments');
