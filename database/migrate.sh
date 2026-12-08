#!/bin/sh
set -eu
export MYSQL_PWD="$(cat /run/secrets/db_root_password)"
for migration in 002_activity_templates 003_multiple_customers 004_customer_payments 005_payment_recipients; do
  version="$(mysql --user=root --batch --skip-column-names zeitwerk -e "SELECT COUNT(*) FROM schema_versions WHERE version='$migration'")"
  if [ "$version" = "0" ]; then
    mysql --user=root --default-character-set=utf8mb4 zeitwerk < "/opt/zeitwerk/migrations/$migration.sql"
    echo "Migration $migration angewendet."
  else
    echo "Migration $migration bereits vorhanden."
  fi
done
mysql --user=root zeitwerk -e "GRANT SELECT, INSERT, DELETE ON zeitwerk.activity_templates TO 'zeitwerk'@'%'"
mysql --user=root zeitwerk -e "GRANT SELECT, INSERT, UPDATE (voided_at) ON zeitwerk.customer_payments TO 'zeitwerk'@'%'"
