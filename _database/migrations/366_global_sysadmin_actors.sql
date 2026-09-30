-- Global Sysadmins may act without tenant memberships. Keep immutable offer/tenant
-- references and global user foreign keys; no grants, memberships or data changes.
-- Optional workflow tables may not be installed yet; rerun after installing them.

SET @wc_global_fk = (
    SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
    WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='tenant_offer_creators'
      AND COLUMN_NAME='user_id' AND REFERENCED_TABLE_NAME='user_tenant_memberships'
    LIMIT 1
);
SET @wc_global_sql = IF(@wc_global_fk IS NULL, 'SET @wc_global_noop=1',
    CONCAT('ALTER TABLE `tenant_offer_creators` DROP FOREIGN KEY `', REPLACE(@wc_global_fk,'`','``'),
        '`, ADD CONSTRAINT `fk_global_creators_user_id` FOREIGN KEY (`user_id`) REFERENCES users(id) ON DELETE RESTRICT'));
PREPARE wc_global_stmt FROM @wc_global_sql;
EXECUTE wc_global_stmt;
DEALLOCATE PREPARE wc_global_stmt;

SET @wc_global_fk = (
    SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
    WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='tenant_offer_internal_deliveries'
      AND COLUMN_NAME='actor_id' AND REFERENCED_TABLE_NAME='user_tenant_memberships'
    LIMIT 1
);
SET @wc_global_sql = IF(@wc_global_fk IS NULL, 'SET @wc_global_noop=1',
    CONCAT('ALTER TABLE `tenant_offer_internal_deliveries` DROP FOREIGN KEY `', REPLACE(@wc_global_fk,'`','``'),
        '`, ADD CONSTRAINT `fk_global_internal_deliveries_actor_id` FOREIGN KEY (`actor_id`) REFERENCES users(id) ON DELETE RESTRICT'));
PREPARE wc_global_stmt FROM @wc_global_sql;
EXECUTE wc_global_stmt;
DEALLOCATE PREPARE wc_global_stmt;

SET @wc_global_fk = (
    SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
    WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='tenant_offer_internal_deliveries'
      AND COLUMN_NAME='reconciled_by' AND REFERENCED_TABLE_NAME='user_tenant_memberships'
    LIMIT 1
);
SET @wc_global_sql = IF(@wc_global_fk IS NULL, 'SET @wc_global_noop=1',
    CONCAT('ALTER TABLE `tenant_offer_internal_deliveries` DROP FOREIGN KEY `', REPLACE(@wc_global_fk,'`','``'),
        '`, ADD CONSTRAINT `fk_global_internal_deliveries_reconciled_by` FOREIGN KEY (`reconciled_by`) REFERENCES users(id) ON DELETE RESTRICT'));
PREPARE wc_global_stmt FROM @wc_global_sql;
EXECUTE wc_global_stmt;
DEALLOCATE PREPARE wc_global_stmt;

SET @wc_global_fk = (
    SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
    WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='tenant_offer_approval_notifications'
      AND COLUMN_NAME='actor_id' AND REFERENCED_TABLE_NAME='user_tenant_memberships'
    LIMIT 1
);
SET @wc_global_sql = IF(@wc_global_fk IS NULL, 'SET @wc_global_noop=1',
    CONCAT('ALTER TABLE `tenant_offer_approval_notifications` DROP FOREIGN KEY `', REPLACE(@wc_global_fk,'`','``'),
        '`, ADD CONSTRAINT `fk_global_approval_notifications_actor_id` FOREIGN KEY (`actor_id`) REFERENCES users(id) ON DELETE RESTRICT'));
PREPARE wc_global_stmt FROM @wc_global_sql;
EXECUTE wc_global_stmt;
DEALLOCATE PREPARE wc_global_stmt;

SET @wc_global_fk = (
    SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
    WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='tenant_offer_sent_notifications'
      AND COLUMN_NAME='actor_id' AND REFERENCED_TABLE_NAME='user_tenant_memberships'
    LIMIT 1
);
SET @wc_global_sql = IF(@wc_global_fk IS NULL, 'SET @wc_global_noop=1',
    CONCAT('ALTER TABLE `tenant_offer_sent_notifications` DROP FOREIGN KEY `', REPLACE(@wc_global_fk,'`','``'),
        '`, ADD CONSTRAINT `fk_global_sent_notifications_actor_id` FOREIGN KEY (`actor_id`) REFERENCES users(id) ON DELETE RESTRICT'));
PREPARE wc_global_stmt FROM @wc_global_sql;
EXECUTE wc_global_stmt;
DEALLOCATE PREPARE wc_global_stmt;
