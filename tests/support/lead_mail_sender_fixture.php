<?php
// Add only synthetic mailbox columns and the shared, deliberately empty grant table.
$pdo->exec('ALTER TABLE user_m365_connections ADD is_default_mail TINYINT DEFAULT 0');
$pdo->exec('ALTER TABLE user_m365_mailboxes ADD graph_mailbox_id VARCHAR(190),ADD can_send TINYINT DEFAULT 1,ADD is_default_sender TINYINT DEFAULT 0,ADD reply_to_address VARCHAR(190)');
$pdo->exec('CREATE TABLE user_m365_mail_preferences(user_id INT PRIMARY KEY,last_sender_mailbox_id BIGINT,default_sender_mailbox_id BIGINT,created_at DATETIME,updated_at DATETIME)');
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/383_tenant_m365_sender_grants.sql'))as$sql)$pdo->exec($sql);
