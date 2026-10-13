<?php
declare(strict_types=1);
function customerOriginalSchema(PDO $pdo):void
{
 $pdo->exec('CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20)) ENGINE=InnoDB');
 $pdo->exec('CREATE TABLE customers(id INT UNSIGNED PRIMARY KEY,name VARCHAR(100)) ENGINE=InnoDB');
 require __DIR__.'/tenant_administration_global_roles.php';
 $pdo->exec("INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'active'),(4,'locked'),(5,'active')");
 $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'superadmin','Superadmin');INSERT INTO user_roles VALUES(1,1),(5,2)");
 $pdo->exec("INSERT INTO customers VALUES(1,'Synthetic customer'),(2,'Other customer')");
 foreach(['tenant-foundation.sql','tenant-permissions.sql'] as $file)foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/'.$file)) as $sql)$pdo->exec($sql);
 $pdo->exec('UPDATE app_tenants SET access_enabled=1');
 $pdo->exec('CREATE TABLE tenant_workspace_releases(tenant_id INT UNSIGNED PRIMARY KEY,is_ready TINYINT)');
 $pdo->exec('INSERT INTO tenant_workspace_releases VALUES(1,1),(2,1),(3,1)');
 $pdo->exec("INSERT INTO tenant_permission_scopes VALUES(1,'documents',1),(2,'documents',1),(3,'documents',1)");
 $pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(2,1,'active'),(3,1,'active'),(4,1,'active')");
 $pdo->exec("INSERT INTO tenant_roles VALUES(1,1,'writer','Writer'),(2,1,'reader','Reader');INSERT INTO tenant_user_roles VALUES(2,1,1),(3,1,2),(4,1,1);INSERT INTO tenant_role_permissions VALUES(1,1,'documents',3),(1,2,'documents',2)");
 $migration=file_get_contents(dirname(__DIR__,2).'/_database/migrations/410_customer_tender_originals.sql');$pdo->exec($migration);
}
