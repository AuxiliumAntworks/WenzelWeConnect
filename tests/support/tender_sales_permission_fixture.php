<?php
declare(strict_types=1);
function tenderSalesPermissionFixture(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,status TEXT)');
    $pdo->exec("INSERT INTO users VALUES(7,'active'),(8,'active'),(9,'active'),(10,'active'),(11,'active')");
    $pdo->exec('CREATE TABLE roles(id INTEGER PRIMARY KEY,code TEXT UNIQUE,name TEXT,description TEXT,is_system INTEGER,created_at TEXT,updated_at TEXT)');
    $pdo->exec("INSERT INTO roles(id,code,name) VALUES(1,'sales_external','Kundenbetreuer'),(2,'sales_internal','Innendienst'),(3,'superadmin','Superadmin'),(4,'sysadmin','Sysadmin')");
    $pdo->exec('CREATE TABLE permissions(id INTEGER PRIMARY KEY,code TEXT UNIQUE,name TEXT,description TEXT,category TEXT,created_at TEXT,updated_at TEXT)');
    $pdo->exec('CREATE TABLE role_permissions(role_id INTEGER,permission_id INTEGER,PRIMARY KEY(role_id,permission_id))');
    $pdo->exec('CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER)');
    $pdo->exec('INSERT INTO user_roles VALUES(7,1),(8,2),(9,3),(10,4)');
    $migration=file_get_contents(__DIR__.'/../../_database/migrations/339_tender_sales_potential_permission.sql');
    $pdo->exec($migration);$pdo->exec($migration);
    $pdo->exec("INSERT INTO user_roles SELECT 11,id FROM roles WHERE code='tender_sales_potential'");
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    $pdo->exec("INSERT INTO permissions(code) VALUES('tenders.view'),('tenders.edit')");
    $pdo->exec("INSERT INTO role_permissions SELECT 1,id FROM permissions WHERE code IN ('tenders.view','tenders.edit')");
    $_SESSION=['user_id'=>7];
}
