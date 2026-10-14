<?php
declare(strict_types=1);
require_once __DIR__.'/offer_contact_bootstrap.php';

$contactPdo->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY, default_processor_contact_id INTEGER, default_sales_contact_id INTEGER)');
$contactPdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, wenzel_contact_id INTEGER, email TEXT, first_name TEXT, last_name TEXT, name TEXT, username TEXT, signature_text TEXT)');
$contactPdo->exec('CREATE TABLE roles (id INTEGER PRIMARY KEY, code TEXT, name TEXT)');
$contactPdo->exec('CREATE TABLE user_roles (user_id INTEGER, role_id INTEGER)');
$contactPdo->exec('CREATE TABLE offers (id INTEGER PRIMARY KEY, created_by INTEGER, customer_id INTEGER)');
$contactPdo->exec('CREATE TABLE audit_logs (id INTEGER PRIMARY KEY, user_id INTEGER, event_type TEXT, entity_type TEXT, entity_id TEXT, ip_address TEXT, user_agent TEXT, message TEXT, new_data TEXT, created_at TEXT)');
$contactPdo->exec("INSERT INTO customers VALUES (10,8,2),(11,7,1),(12,NULL,NULL)");
$contactPdo->exec("INSERT INTO roles VALUES (1,'sales_internal','Innendienst'),(2,'sales_external','Kundenbetreuer'),(3,'viewer','Viewer')");
$contactPdo->exec("INSERT INTO users (id,wenzel_contact_id,email,first_name,last_name,name,signature_text) VALUES
    (101,1,'contact1@example.test','Author','One','Author One','Author signature'),
    (102,2,'contact2@example.test','Sales','Two','Sales Two',''),
    (103,8,'contact8@example.test','Viewer','Three','Viewer Three',''),
    (104,NULL,' CONTACT8@EXAMPLE.TEST ','Email','Four','Email Four',''),
    (105,2,'contact2@example.test','Wrong','Role','Wrong Role',''),
    (106,NULL,'unknown@example.test','No','Contact','No Contact','Fallback signature')");
$contactPdo->exec('INSERT INTO user_roles VALUES (101,1),(102,2),(103,3),(104,1),(105,1),(106,1)');
$contactPdo->exec('INSERT INTO offers VALUES (10,101,10),(11,101,10),(12,101,10),(13,106,12),(14,104,12),(15,101,12)');
$_SESSION = [];

function contactRoleAssert(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
}

function contactAssignmentRows(int $offerId): array {
    $stmt = App\Core\Database::pdo()->prepare('SELECT contact_id,assignment_role,show_on_pdf,show_on_offer,sort_order FROM offer_contact_assignments WHERE offer_id=? ORDER BY sort_order,assignment_role,contact_id');
    $stmt->execute([$offerId]);
    return $stmt->fetchAll();
}
