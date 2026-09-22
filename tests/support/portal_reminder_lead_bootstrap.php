<?php
declare(strict_types=1);
require_once __DIR__.'/offer_communication_bootstrap.php';
date_default_timezone_set('Europe/Vienna');
function branding_asset_path(string $key): ?string { return null; }
function current_user_id(): ?int { return null; }
function db_table_exists(PDO $pdo,string $table): bool { return App\Core\DatabaseSchema::tableExists($pdo,$table); }
function db_column_exists(string $table,string $column): bool { return App\Core\DatabaseSchema::hasColumn(App\Core\Database::pdo(),$table,$column); }
function db_table_columns(PDO $pdo,string $table): array { return App\Core\DatabaseSchema::columns($pdo,$table); }
function wenzel_public_base_url(): string { return 'https://example.test'; }
function wenzel_offer_admin_url(int $id): string { return 'https://example.test/system/offers/show?id='.$id; }
function wenzel_absolute_admin_url(string $path): string { return 'https://example.test'.$path; }
function wenzel_lead_attendees_load(PDO $pdo,int $id): array { return []; }
// The mail-import schema remains the integration boundary of package 16.
function wenzel_lead_email_import_schema_ensure(PDO $pdo): void { App\Services\LeadSchemaService::ensureDocuments($pdo); }
function domainFixture(): MailTestPdo {
    $pdo=communicationFixture();
    foreach (['phone','main_customer_number'] as $column) { $pdo->exec('ALTER TABLE customers ADD COLUMN '.$column.' TEXT'); }
    foreach (['customer_id','position','department','phone','mobile'] as $column) { $pdo->exec('ALTER TABLE customer_contacts ADD COLUMN '.$column.' TEXT'); }
    foreach (['phone','mobile','is_sales'] as $column) { $pdo->exec('ALTER TABLE wenzel_contacts ADD COLUMN '.$column.' TEXT'); }
    foreach (['public_access_token','public_access_created_at','customer_response_status','customer_response_reason','customer_response_at','accepted_at','downloaded_at'] as $column) { $pdo->exec('ALTER TABLE offers ADD COLUMN '.$column.' TEXT'); }
    $pdo->exec('ALTER TABLE offers ADD COLUMN public_access_enabled INTEGER DEFAULT 1');
    $pdo->exec('CREATE UNIQUE INDEX portal_token ON offers(public_access_token)');
    foreach (['sales','customer'] as $type) {
        foreach (['days','due_at','sent_at','last_error'] as $suffix) { $pdo->exec('ALTER TABLE offers ADD COLUMN '.$type.'_reminder_'.$suffix.' TEXT'); }
    }
    $pdo->exec('CREATE TABLE offer_customer_actions (id INTEGER PRIMARY KEY AUTOINCREMENT,offer_id INTEGER,action_type TEXT,reason TEXT,customer_name TEXT,customer_email TEXT,ip_address TEXT,user_agent TEXT,created_at TEXT)');
    $pdo->exec('CREATE TABLE offer_public_pdf_access_log (id INTEGER PRIMARY KEY AUTOINCREMENT,offer_id INTEGER,customer_id INTEGER,customer_contact_id INTEGER,client_ip TEXT,proxy_ip TEXT,user_agent TEXT,accept_language TEXT,referrer TEXT,request_method TEXT,request_path TEXT,cf_ray TEXT,cf_country TEXT,filename TEXT,file_size INTEGER,status_before TEXT,status_after TEXT,metadata_json TEXT,created_at TEXT)');
    $pdo->exec("UPDATE wenzel_contacts SET phone='',mobile='',is_sales=1");
    $pdo->exec("INSERT INTO offer_contact_assignments VALUES (21,11,'sales'),(22,12,'sales')");
    $pdo->exec('CREATE TABLE offer_statuses (status_key TEXT PRIMARY KEY,label TEXT,sort_order INTEGER,is_active INTEGER,is_final INTEGER,reminder_customer_enabled INTEGER,reminder_sales_enabled INTEGER,created_at TEXT,updated_at TEXT)');
    App\Services\LeadSchemaService::ensure($pdo);
    $pdo->exec("INSERT INTO leads (id,customer_id,offer_id,responsible_user_id,created_by,lead_type_code,status_code,subject,created_at,updated_at) VALUES (31,1,21,8,7,'phone','open','Rückfrage Größe',NOW(),NOW()),(32,999,22,8,7,'request','completed','Kunde fehlt',NOW(),NOW())");
    return $pdo;
}
