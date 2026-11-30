<?php
declare(strict_types=1);
// GM-5 (29.11.2026, Nutzerentscheidung Paket 2): a tenant's document without company uses the tenant's identity company (never
// the global default); its letterhead comes only from that company (legacy owner via migration 570); a configured but missing
// company letterhead fails as before; documents without tenant keep the previous fallback. Isolated synthetic MariaDB only.
require dirname(__DIR__).'/app/bootstrap.php';
function dlAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$uid = posix_geteuid(); $runtime = '/private/tmp/weconnect-mariadb-'.$uid;
dlAssert(trim((string)@file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db = 'weconnect_doc_company_'.bin2hex(random_bytes(5)); $pdo->exec('CREATE DATABASE `'.$db.'`');
$files = sys_get_temp_dir().'/doclh_'.bin2hex(random_bytes(4)); mkdir($files);
try {
    $pdo->exec('USE `'.$db.'`'); $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach (App\Database\MigrationRunner::splitStatements((string)file_get_contents(__DIR__.'/support/gm5_document_company_schema.sql')) as $sql) $pdo->exec($sql);
    $pdo->exec('CREATE TABLE offers(id INT UNSIGNED PRIMARY KEY,offer_number VARCHAR(40) NULL,offer_company_id INT UNSIGNED NULL)');
    $pdo->exec("SET SESSION sql_mode=''");
    foreach (['first.pdf','following.pdf','legacy.pdf'] as $name) file_put_contents($files.'/'.$name, "%PDF-1.4\n");
    $pdo->prepare("INSERT INTO offer_companies(id,name,number_prefix,is_default,is_active,document_letterhead_path,document_following_letterhead_path) VALUES(1,'Wenzel','WEL',1,1,?,?),(4,'Global Mind','GM',0,1,NULL,NULL)")->execute([$files.'/first.pdf', $files.'/following.pdf']);
    $pdo->exec('INSERT INTO tenant_operation_primary VALUES(1,1)');
    $pdo->exec('INSERT INTO tenant_company_identity_assignments(company_id,tenant_id) VALUES(1,1),(4,2)');
    $pdo->prepare("INSERT INTO offer_settings(setting_key,setting_value,is_active) VALUES('customer_document_letterhead_path',?,1)")->execute([$files.'/legacy.pdf']);
    (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
    $C = App\Services\OfferCompanyService::class; $D = App\Services\CustomerDocumentService::class;
    dlAssert((int)$C::companyForDocument($pdo, ['tenant_id'=>2,'offer_company_id'=>0])['id'] === 4, 'Further tenant without company uses its identity company, not the global default');
    dlAssert((int)$C::companyForDocument($pdo, ['tenant_id'=>1])['id'] === 1, 'Legacy owner without company: its identity company (= previous default)');
    dlAssert((int)$C::companyForDocument($pdo, ['offer_company_id'=>0])['id'] === 1, 'Document without tenant keeps the global default');
    dlAssert($C::companyForDocument($pdo, ['tenant_id'=>9]) === null, 'Tenant without identity company: no company');
    dlAssert(realpath($D::letterheadPath($pdo, ['tenant_id'=>1])) === realpath($files.'/first.pdf'), 'Legacy owner letterhead from its company');
    dlAssert(realpath((string)$D::followingPageLetterheadPath($pdo, ['tenant_id'=>1])) === realpath($files.'/following.pdf'), 'Legacy owner following page from its company');
    dlAssert($D::letterheadPath($pdo, ['tenant_id'=>2]) === '' && $D::followingPageLetterheadPath($pdo, ['tenant_id'=>2]) === null, 'Further tenant without company letterhead: none, no Wenzel fallback');
    dlAssert(realpath($D::letterheadPath($pdo, ['offer_company_id'=>4])) === realpath($files.'/legacy.pdf'), 'Document without tenant keeps the configured fallback');
    unlink($files.'/first.pdf');
    try { $D::letterheadPath($pdo, ['tenant_id'=>1]); dlAssert(false, 'Missing configured company letterhead must fail'); } catch (RuntimeException $e) { dlAssert(str_contains($e->getMessage(), 'kein gültiges PDF-Briefpapier'), 'Previous error message kept'); }
    echo "customer_document_company_letterhead_mariadb_test: OK\n";
} finally { $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`'); array_map('unlink', glob($files.'/*') ?: []); @rmdir($files); }
