<?php
declare(strict_types=1);
require __DIR__.'/prepare-tenant-foundation.php';
$statement=$pdo->prepare('INSERT IGNORE INTO offer_statuses(status_key,label,sort_order,is_active,is_final,reminder_customer_enabled,reminder_sales_enabled,created_at,updated_at) VALUES(?,?,?,1,0,0,0,NOW(),NOW())');
foreach([['draft','Entwurf',10],['created','Angelegt',20],['review','In Prüfung',23]] as $status)$statement->execute($status);
$env=$runtime.'/site/.env';$contents=file_get_contents($env);
foreach(['TENANT_OFFER_READS','TENANT_WORKSPACE_UI'] as $flag)if(!preg_match('/^'.$flag.'=1$/m',$contents))throw new RuntimeException('Local offer reads and workspace must be enabled first.');
$contents=preg_replace('/^TENANT_OFFER_STATUS_WRITES=.*\R?/m','',$contents);
file_put_contents($env,rtrim($contents)."\nTENANT_OFFER_STATUS_WRITES=1\n");chmod($env,0600);
echo "Local preparatory offer status writes ready. No tenant activated.\n";
