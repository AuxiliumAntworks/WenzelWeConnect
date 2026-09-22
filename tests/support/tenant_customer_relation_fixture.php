<?php
// Minimal relationship fixture for existing object-level tests; the full migration has its own test.
$pdo->exec("CREATE TABLE customer_tenant_relations(tenant_id INT UNSIGNED NOT NULL,customer_id INT UNSIGNED NOT NULL,status VARCHAR(20) DEFAULT 'active',PRIMARY KEY(tenant_id,customer_id))");
$pdo->exec('INSERT INTO customer_tenant_relations(tenant_id,customer_id) SELECT tenant_id,id FROM customers WHERE tenant_id IS NOT NULL');
