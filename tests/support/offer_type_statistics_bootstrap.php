<?php
declare(strict_types=1);
require __DIR__.'/commercial_status_analysis_bootstrap.php';
require_once __DIR__.'/../../app/Helpers/admin.php';
$pdo->exec('PRAGMA query_only=OFF');
$pdo->exec("DELETE FROM offers;
    UPDATE customers SET zip='01234',city='Graz & Umgebung' WHERE id=1;
    ALTER TABLE offers ADD COLUMN sent_at TEXT;
    ALTER TABLE offers ADD COLUMN valid_until TEXT;
    ALTER TABLE offers ADD COLUMN offer_number TEXT;
    ALTER TABLE offers ADD COLUMN title TEXT;
    ALTER TABLE offers ADD COLUMN created_by INTEGER;
    ALTER TABLE offers ADD COLUMN rejection_reason_id INTEGER;
    ALTER TABLE offers ADD COLUMN rejection_reason_label TEXT;
    CREATE TABLE users(id INTEGER PRIMARY KEY,name TEXT);
    INSERT INTO users VALUES(1,'Max <Test>'),(2,'Eva');
    CREATE TABLE offer_rejection_reasons(id INTEGER PRIMARY KEY,label TEXT,is_active INTEGER);
    INSERT INTO offer_rejection_reasons VALUES(1,'Keine Rückmeldung',0),(2,'Zu teuer',1);
    CREATE TABLE offer_blocks(id INTEGER PRIMARY KEY,code TEXT,name TEXT,block_type TEXT,config_json TEXT,group_code TEXT);
    INSERT INTO offer_blocks VALUES(1,'custom','See','text','{\"editor\":\"sea_freight\"}',NULL);
    CREATE TABLE offer_block_instances(id INTEGER PRIMARY KEY,offer_id INTEGER,block_id INTEGER,block_code TEXT,title TEXT,group_code TEXT,is_enabled INTEGER);
    INSERT INTO offers(id,customer_id,created_by,status,offer_date,sent_at,rejection_reason_id,rejection_reason_label,hidden_at,accepted_at) VALUES
    (1,1,1,'accepted','2026-01-01','2026-01-02',NULL,NULL,NULL,'2026-05-01'),
    (2,1,1,'rejected','2026-01-31','2026-01-31',1,NULL,NULL,NULL),
    (3,2,2,'sent','2026-01-20',NULL,NULL,NULL,NULL,NULL),
    (4,2,2,'expired','2026-02-01','2026-02-01',NULL,NULL,NULL,NULL),
    (5,2,2,'cancelled','2026-03-31','2026-03-31',NULL,NULL,NULL,NULL),
    (6,1,1,'archived','2026-03-10',NULL,NULL,NULL,NULL,NULL),
    (7,1,1,'angenommen','2026-03-15',NULL,NULL,NULL,NULL,NULL),
    (8,1,1,'rejected','2026-03-31 23:59:59','2026-03-31',2,'Historisch <Grund>',NULL,NULL),
    (9,1,1,'accepted','2026-04-01',NULL,NULL,NULL,NULL,NULL),
    (10,1,1,'accepted','2026-01-01',NULL,NULL,NULL,'2026-01-02',NULL),
    (11,1,1,'accepted',NULL,NULL,NULL,NULL,NULL,NULL),
    (12,999,1,'sonderstatus','2026-03-10',NULL,NULL,NULL,NULL,NULL),
    (13,1,1,'rejected','2026-01-03',NULL,999,NULL,NULL,NULL);
    INSERT INTO offer_block_instances VALUES
    (1,1,1,'custom',NULL,NULL,1),(2,1,NULL,'intermodal.route',NULL,NULL,1),(3,1,1,'custom',NULL,NULL,1),(4,1,NULL,'freight.spot',NULL,NULL,0),
    (5,2,NULL,'freight.spot',NULL,NULL,1),(6,3,NULL,'scale',NULL,NULL,1),
    (7,4,NULL,'warehouse.logistics',NULL,NULL,1),(8,5,NULL,'intermodal.delivery',NULL,NULL,1),
    (9,7,NULL,'sea.freight',NULL,NULL,1),(10,8,NULL,'freight.spot',NULL,NULL,1),
    (11,9,NULL,'freight.spot',NULL,NULL,1),(12,10,NULL,'freight.spot',NULL,NULL,1),
    (13,11,NULL,'freight.spot',NULL,NULL,1),(14,12,NULL,'freight.spot',NULL,NULL,0),
    (15,13,NULL,'freight.spot',NULL,NULL,1),(16,1,NULL,'scale',NULL,NULL,1);");
$pdo->exec("UPDATE offers SET valid_until='2026-12-31' WHERE id=1; UPDATE offers SET valid_until='0000-00-00' WHERE id=7;");
$pdo->exec('PRAGMA query_only=ON');
