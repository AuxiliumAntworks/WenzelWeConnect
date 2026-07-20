-- TASK-021, Schritt 1: offers.customer_id -> customers.id
-- Vorher ausführen: php tools/foreign-key-integrity-scan.php [--remote]
-- Die Migration verändert oder löscht keine Waisen. Bei Waisen bricht sie vor
-- dem ALTER TABLE absichtlich mit einem Fehler ab; zuerst fachlich bereinigen.

SET @task021_db := DATABASE();
SET @task021_orphans := (
    SELECT COUNT(*)
    FROM offers o
    LEFT JOIN customers c ON c.id = o.customer_id
    WHERE o.customer_id IS NOT NULL AND c.id IS NULL
);

SET @task021_sql := IF(
    @task021_orphans = 0,
    'SELECT 1',
    'SELECT task_021_fk_offers_customer_aborted_due_to_orphans FROM task_021_manual_cleanup_required'
);
PREPARE task021_stmt FROM @task021_sql;
EXECUTE task021_stmt;
DEALLOCATE PREPARE task021_stmt;

SET @task021_fk_exists := (
    SELECT COUNT(*)
    FROM information_schema.KEY_COLUMN_USAGE
    WHERE CONSTRAINT_SCHEMA = @task021_db
      AND TABLE_NAME = 'offers'
      AND COLUMN_NAME = 'customer_id'
      AND REFERENCED_TABLE_NAME = 'customers'
      AND REFERENCED_COLUMN_NAME = 'id'
);

SET @task021_sql := IF(
    @task021_fk_exists = 0,
    'ALTER TABLE offers ADD CONSTRAINT fk_offers_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT',
    'SELECT 1'
);
PREPARE task021_stmt FROM @task021_sql;
EXECUTE task021_stmt;
DEALLOCATE PREPARE task021_stmt;

SELECT @task021_orphans AS orphan_count_before,
       (SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
        WHERE CONSTRAINT_SCHEMA = @task021_db
          AND TABLE_NAME = 'offers'
          AND COLUMN_NAME = 'customer_id'
          AND REFERENCED_TABLE_NAME = 'customers'
          AND REFERENCED_COLUMN_NAME = 'id') AS foreign_key_count_after;
