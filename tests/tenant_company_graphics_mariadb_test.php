<?php
declare(strict_types=1);
// Grafiken am Ende des Bausteins „Unternehmen“ (Nutzerauftrag 12.11.2026): Migration 503, Speichern
// über die Firmendaten (Revision, Rechte, Audit, Rollback), Mandantentrennung und PDF-Datenbereitstellung.
// Verbindet sich ausschließlich mit dem Socket der synthetischen lokalen Instanz.
require dirname(__DIR__).'/vendor/autoload.php';
require_once dirname(__DIR__).'/app/Helpers/helpers.php';

use App\Database\MigrationRunner;
use App\Services\OfferPdfCompanyGraphics as Graphics;
use App\Tenancy\TenantCompanyGraphics;

function graphicsDbAssert(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
graphicsDbAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership mismatch');
graphicsDbAssert(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT VERSION() version, @@datadir datadir, @@skip_networking socket_only')->fetch();
graphicsDbAssert(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1 && str_starts_with($server['version'], '10.11.'), 'Server is not the isolated local MariaDB 10.11 instance');
$database = 'weconnect_company_graphics_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users (id INT UNSIGNED PRIMARY KEY,status VARCHAR(20) NOT NULL) ENGINE=InnoDB");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO users VALUES (1,'active'),(2,'active')");
    foreach (['tenant-foundation.sql','tenant-registry-administration.sql','tenant-domains.sql','tenant-shared-entry-domains.sql'] as $file) {
        foreach (MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql) $pdo->exec($sql);
    }
    $pdo->exec('INSERT INTO tenant_registry_administrators VALUES(1)');
    $pdo->exec('CREATE TABLE offer_settings(setting_key VARCHAR(190) PRIMARY KEY,setting_value TEXT,is_active INT)');
    $columns = implode(',', array_map(static fn($key) => 'signature_'.$key.' TEXT', App\Tenancy\TenantCompanyContacts::SIGNATURE));
    $pdo->exec('CREATE TABLE offer_companies(id INT UNSIGNED PRIMARY KEY,name VARCHAR(190),number_prefix VARCHAR(20),is_active INT,sender_address TEXT,'.$columns.')');
    $pdo->exec('CREATE TABLE offers(id INT PRIMARY KEY,tenant_id INT,offer_company_id INT)');
    $pdo->exec('INSERT INTO offers VALUES(10,1,0),(20,2,0)');
    foreach (MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/349_tenant_company_contacts.sql')) as $sql) $pdo->exec($sql);
    $service = new App\Tenancy\TenantCompanyContacts($pdo);
    $graphics = new TenantCompanyGraphics($pdo);
    $fails = static function (callable $fn, string $type, string $contains = ''): void {
        try { $fn(); } catch (Throwable $e) { if ($e instanceof $type && ($contains === '' || str_contains($e->getMessage(), $contains))) return; throw $e; }
        throw new RuntimeException('Expected '.$type);
    };
    $input = ['central'=>['company_name'=>'Grafik GmbH'],'branches'=>[],'pdf_title'=>'Firmenkontakt','page_break_mode'=>'none'];
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 20"><rect width="100" height="20" fill="#dde"/></svg>';
    $paper = new Mpdf\Mpdf(['format'=>[100,30],'margin_left'=>0,'margin_right'=>0,'margin_top'=>0,'margin_bottom'=>0]); $paper->WriteHTML('<p>PDF-Grafik</p>'); $pdfBytes = $paper->Output('', 'S');
    $svgUpload = TenantCompanyGraphics::upload('C:\\Daten\\logo.svg', $svg);
    $pdfUpload = TenantCompanyGraphics::upload("zerti\x01fikat.pdf", $pdfBytes);
    graphicsDbAssert($svgUpload['file_name'] === 'logo.svg' && $pdfUpload['file_name'] === 'zertifikat.pdf', 'Upload file names not normalized');

    // Ohne Migration: Formular und PDF bleiben unverändert, Grafikänderungen werden abgelehnt.
    App\Core\DatabaseSchema::forget($pdo);
    graphicsDbAssert(!$graphics->ready() && $graphics->list(2) === [] && $graphics->forPdf(2) === [], 'Graphics active without migration');
    $fails(fn() => $service->save(1, 2, 0, $input, [$svgUpload]), DomainException::class, '503_tenant_company_contact_graphics.sql');
    $service->save(1, 2, 0, $input);
    graphicsDbAssert($service->load(2)['revision'] === 1, 'Save without graphics failed');

    $migration = file_get_contents(dirname(__DIR__).'/_database/migrations/503_tenant_company_contact_graphics.sql');
    $migrate = static function () use ($pdo, $migration): void { foreach (MigrationRunner::splitStatements($migration) as $sql) $pdo->exec($sql); App\Core\DatabaseSchema::forget($pdo); };
    $migrate(); $migrate();
    graphicsDbAssert($graphics->ready() && $graphics->list(2) === [], 'Migration not repeatable or not empty');

    // Hochladen (Reihenfolge = Upload-Reihenfolge, Breite 100 %), Revision und Audit ohne Dateiinhalt.
    $service->save(1, 2, 1, $input, [$svgUpload, $pdfUpload]);
    $list = $graphics->list(2);
    graphicsDbAssert(count($list) === 2 && $list[0]['file_name'] === 'logo.svg' && $list[1]['mime_type'] === Graphics::MIME_PDF && $list[0]['width_percent'] === 100 && $list[1]['width_percent'] === 100, 'Uploads not stored in order with 100 %');
    graphicsDbAssert($list[1]['sha256'] === hash('sha256', $pdfBytes) && $list[1]['file_size'] === strlen($pdfBytes), 'PDF bytes changed');
    graphicsDbAssert($service->load(2)['revision'] === 2, 'Revision not incremented');
    $audit = $pdo->query('SELECT before_values,after_values FROM tenant_company_contact_audit WHERE tenant_id=2 ORDER BY id DESC LIMIT 1')->fetch();
    $after = json_decode($audit['after_values'], true); $before = json_decode($audit['before_values'], true);
    graphicsDbAssert(($before['graphics'] ?? null) === [] && count($after['graphics'] ?? []) === 2 && !str_contains($audit['after_values'], base64_encode($pdfBytes)) && !str_contains($audit['after_values'], 'content'), 'Audit missing graphics metadata or contains file content');

    // PDF-Daten: Mandantentrennung, Reihenfolge, Fingerabdruck.
    graphicsDbAssert($graphics->forPdf(1) === [] && count($graphics->forPdf(2)) === 2 && $graphics->forPdf(2)[0]['mime_type'] === Graphics::MIME_SVG, 'PDF graphics not tenant-bound');
    (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
    $company = App\Services\OfferContactPresentationService::company(20);
    graphicsDbAssert(count($company['graphics']) === 2 && $company['central']['company_name'] === 'Grafik GmbH', 'Wenzel path did not load offer tenant graphics');
    graphicsDbAssert(App\Services\OfferContactPresentationService::company(10)['graphics'] === [], 'Foreign tenant graphics loaded in Wenzel path');

    // Breite ändern, entfernen, fremde Kennung, Grenzen, Konflikt.
    $ids = array_column($list, 'id');
    $fails(fn() => $service->save(1, 2, 1, $input + ['graphics'=>[$ids[0]=>['width'=>'50']]]), App\Tenancy\PermissionConflict::class);
    $fails(fn() => $service->save(1, 2, 2, $input + ['graphics'=>[$ids[0]=>['width'=>'5']]]), InvalidArgumentException::class, 'zwischen');
    $fails(fn() => $service->save(1, 2, 2, $input + ['graphics'=>[$ids[0]=>['width'=>'50','remove'=>'yes']]]), InvalidArgumentException::class);
    $fails(fn() => $service->save(1, 2, 2, $input + ['graphics'=>[$ids[0]=>['width'=>'50','path'=>'/tmp']]]), InvalidArgumentException::class);
    $fails(fn() => $service->save(2, 2, 2, $input + ['graphics'=>[$ids[0]=>['width'=>'50']]]), DomainException::class);
    $wenzelRevision = $service->load(1)['revision'];
    $fails(fn() => $service->save(1, 1, $wenzelRevision, $input + ['graphics'=>[$ids[0]=>['width'=>'50']]]), DomainException::class, 'gehört nicht');
    graphicsDbAssert($graphics->list(2)[0]['width_percent'] === 100, 'Foreign tenant changed graphic');
    $service->save(1, 2, 2, $input + ['graphics'=>[$ids[0]=>['width'=>'45'], $ids[1]=>['width'=>'100','remove'=>'1']]], [$pdfUpload]);
    $list = $graphics->list(2);
    graphicsDbAssert(count($list) === 2 && $list[0]['id'] === $ids[0] && $list[0]['width_percent'] === 45 && $list[1]['id'] !== $ids[1] && $list[1]['sort_order'] > $list[0]['sort_order'], 'Width/remove/append not applied');
    $fails(fn() => $service->save(1, 2, 3, $input, array_fill(0, Graphics::MAX_COUNT - 1, $svgUpload)), InvalidArgumentException::class, 'höchstens');
    graphicsDbAssert(count($graphics->list(2)) === 2 && $service->load(2)['revision'] === 3, 'Rejected count limit changed data');

    // Audit-Fehler rollt Grafikänderungen vollständig zurück.
    $pdo->exec("CREATE TRIGGER graphics_audit_failure BEFORE INSERT ON tenant_company_contact_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Test audit failure'");
    $fails(fn() => $service->save(1, 2, 3, $input + ['graphics'=>[$ids[0]=>['width'=>'60','remove'=>'1']]], [$svgUpload]), PDOException::class);
    $pdo->exec('DROP TRIGGER graphics_audit_failure');
    $list = $graphics->list(2);
    graphicsDbAssert(count($list) === 2 && $list[0]['width_percent'] === 45 && $service->load(2)['revision'] === 3, 'Audit failure did not roll back graphics');

    // Beschädigter Inhalt wird beim PDF nicht ausgegeben, sondern abgelehnt.
    $pdo->prepare('UPDATE tenant_company_contact_graphics SET content=? WHERE id=?')->execute(['x', $list[1]['id']]);
    $fails(fn() => $graphics->forPdf(2), DomainException::class, 'beschädigt');

    // Produktionsverbindung AuditedPDO (aktives SQL-Audit): Schreiben ohne HY093, keine Dateibytes im generischen Audit.
    $audited = new App\Core\AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
    graphicsDbAssert($audited->auditEnabled(), 'Audit not active');
    $pdo->prepare('DELETE FROM tenant_company_contact_graphics WHERE id=?')->execute([$list[1]['id']]);
    $auditedService = new App\Tenancy\TenantCompanyContacts($audited);
    $auditedService->save(1, 2, 3, $input + ['graphics'=>[$ids[0]=>['width'=>'55']]], [$pdfUpload]);
    $list = (new TenantCompanyGraphics($audited))->list(2);
    graphicsDbAssert(count($list) === 2 && $list[0]['width_percent'] === 55 && $list[1]['sha256'] === hash('sha256', $pdfBytes) && $auditedService->load(2)['revision'] === 4, 'AuditedPDO save failed');
    $auditedService->save(1, 2, 4, $input + ['graphics'=>[$list[1]['id']=>['width'=>'100','remove'=>'1']]]);
    graphicsDbAssert(count((new TenantCompanyGraphics($audited))->list(2)) === 1, 'AuditedPDO remove failed');
    $ids = [$list[0]['id']];

    // Rechteentzug wirkt beim Schreiben.
    $pdo->exec('DELETE FROM tenant_registry_administrators WHERE user_id=1');
    $fails(fn() => $service->save(1, 2, 5, $input + ['graphics'=>[$ids[0]=>['width'=>'70']]]), DomainException::class);
    echo "Tenant company graphics (MariaDB): migration 503 repeatable, inert without migration, upload order, width/remove, tenant isolation, limits, conflicts, audit rollback, AuditedPDO writes and Wenzel PDF data passed.\n";
} finally {
    (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, null);
    if ($pdo->inTransaction()) $pdo->rollBack();
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
