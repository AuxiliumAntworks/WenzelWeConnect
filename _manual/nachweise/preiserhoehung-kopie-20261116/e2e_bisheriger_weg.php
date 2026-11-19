<?php
declare(strict_types=1);
// Nachweis 16.11.2026: Preiserhöhung mit vorheriger Kopie über den ECHTEN Weg „Duplizieren“ (OfferCloneService, bisheriger Weg)
// gegen das Produktivschema (nur Struktur, gelesen 16.11.2026) in der isolierten MariaDB. Synthetische Daten. PDF-Erzeugung ersetzt.
$root = $argv[1];
require $root.'/app/bootstrap.php';

use App\Core\AuditedPDO;
use App\Core\Database;
use App\Services\OfferPriceIncreaseService as Increase;
use App\Services\OfferSwapFeeService as Swap;
use App\Tenancy\TenantOfferContentSnapshot;

function check(bool $ok, string $m): void { if (!$ok) { throw new RuntimeException('FEHLER: '.$m); } echo "ok  $m\n"; }

$uid = posix_geteuid();
$sock = '/private/tmp/weconnect-mariadb-'.$uid.'/mysql.sock';
$pdo = new AuditedPDO('mysql:unix_socket='.$sock.';charset=utf8mb4', posix_getpwuid($uid)['name'], '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
check((int)$pdo->query('SELECT @@skip_networking')->fetchColumn() === 1, 'isolierte Instanz');
$db = 'wc_pi_e2e_'.bin2hex(random_bytes(3));
$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$_ENV['TENANT_OFFER_READS'] = '0'; putenv('TENANT_OFFER_READS=0');
(new ReflectionProperty(Database::class, 'pdo'))->setValue(null, $pdo);
$archiveRoot = sys_get_temp_dir().'/wc-pi-e2e-'.bin2hex(random_bytes(3));
mkdir($archiveRoot, 0700);
try {
    $pdo->exec('USE `'.$db.'`');
    foreach (array_filter(array_map('trim', explode(";\n", (string)file_get_contents($argv[2])))) as $sql) { $pdo->exec($sql); }
    $pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
    $pdo->exec("INSERT INTO app_tenants (id, code, name) VALUES (1, 'wenzel', 'Wenzel')");
    $pdo->exec("INSERT INTO tenant_operation_primary (id, tenant_id) VALUES (1, 1)");
    $pdo->exec("INSERT INTO tenant_warehouse_catalogs (tenant_id, values_json) VALUES (1, '{\"locations_json\":\"[]\",\"services_json\":\"[]\",\"module_types_text\":\"\",\"unit_options_text\":\"\",\"storage_types_text\":\"\"}')");
    $pdo->exec("INSERT INTO users (id, name, email) VALUES (7, 'Test Benutzer', 'test@example.invalid')");
    $pdo->exec("INSERT INTO customers (id, name) VALUES (100, 'Synthetik Kunde GmbH')");
    $pdo->exec("INSERT INTO customer_contacts (id, customer_id, first_name, last_name) VALUES (200, 100, 'Erika', 'Muster')");
    $pdo->exec("INSERT INTO offer_blocks (id, code, name, block_type, config_json) VALUES
        (3, 'freight.table', 'Frachtkosten-Tabelle', '', '{\"page_from\": 3, \"supports_multiple_locations\": true}'),
        (11, 'surcharge.swap_fees', 'Tauschgebühren', 'surcharge', '{\"editor\": \"amount_text\"}'),
        (14, 'surcharge.svs', 'SVS-Versicherung', 'surcharge', '{\"editor\": \"scale\", \"scale_table\": \"offer_svs_insurance_scale\"}')");
    $pdo->exec("INSERT INTO freight_tariff_sets (id, name, valid_from, valid_to) VALUES (900, 'Tarif AT', '2026-01-01', '2026-12-31')");
    // Ausgangsangebot: versendet (gesperrt), mit Zahlungsbedingungs-Übersteuerung und Gültigkeit
    $pdo->exec("INSERT INTO offers (id, tenant_id, offer_number, customer_id, customer_contact_id, title, status, sent_at, offer_date, valid_from, valid_until,
        payment_override_mode, payment_override_net_days, created_by, created_at, updated_at)
        VALUES (1, 1, 'AN-2026-0001', 100, 200, 'Jahresofferte 2026', 'sent', NOW(), '2026-01-05', '2026-01-01', '2026-12-31', 'net', 45, 7, NOW(), NOW())");
    $pdo->exec("INSERT INTO offer_customer_contacts (offer_id, customer_contact_id, is_primary, receive_email, sort_order, created_at, updated_at) VALUES (1, 200, 1, 1, 1, NOW(), NOW())");
    $swapContent = Swap::compose([['loading_unit' => 'Europalette', 'price' => '2.06', 'note' => '']], '');
    $swapData = json_encode(['swap_fees' => ['rows' => [['loading_unit_code' => 'EUR_120X80', 'loading_unit' => 'Europalette', 'price' => '2.06', 'note' => '']], 'text' => '', 'content_sha256' => hash('sha256', $swapContent)]], JSON_UNESCAPED_UNICODE);
    $svsData = json_encode(['scale_headers' => ['Warenwert', 'Tarif'], 'scale_rows' => [['€ 0,-- bis € 2.500,--', '€ 2,30 pro Sendung']], 'scale_rows_touched' => true], JSON_UNESCAPED_UNICODE);
    $ins = $pdo->prepare('INSERT INTO offer_block_instances (id, offer_id, block_id, block_code, title, display_number, content, data_json, sort_order, is_enabled, created_at, updated_at) VALUES (?, 1, ?, ?, ?, ?, ?, ?, ?, 1, NOW(), NOW())');
    $ins->execute([50, 11, 'surcharge.swap_fees', '', '4.6', $swapContent, $swapData, 10]);
    $ins->execute([51, 3, 'freight.table', 'Frachtmatrix AT', '2.1', '', '{"freight_tariff_set_id":900}', 20]);
    $ins->execute([52, 14, 'surcharge.svs', '', '4.9', 'Einleitung', $svsData, 30]);
    $line = $pdo->prepare('INSERT INTO offer_freight_tariff_lines (offer_id, block_instance_id, tariff_set_id, from_text, to_text, net_price, quantity, net_total, created_at, updated_at) VALUES (1, 51, 900, ?, ?, ?, ?, ?, NOW(), NOW())');
    $line->execute(['bis 34 EUP', 'Tirol', '1022.78', '1.000', '1022.78']);
    $line->execute(['1 EUP', 'Wien', '10.00', '2.000', '20.00']);
    $pdo->exec(file_get_contents($root.'/_database/migrations/501_offer_price_increase_runs.sql'));

    $render = function (int $offerId) use ($pdo): array {
        $hash = Increase::contentHash((new TenantOfferContentSnapshot($pdo))->capture(1, $offerId), true);
        return ['binary' => "%PDF-1.4\n% Stand $hash\n", 'content_hash' => $hash, 'ignore_block_timestamps' => true];
    };
    $service = new Increase($pdo, $render, $archiveRoot);
    $snapshot = fn(int $id): string => Increase::contentHash((new TenantOfferContentSnapshot($pdo))->capture(1, $id), false);
    $before = $snapshot(1);
    $page = $service->offerForPage(1);
    check($page['locked'] === true, 'Ausgangsangebot versendet = gesperrt, Seite trotzdem verfügbar');
    $percents = ['freight' => 300, 'swap_fees' => 250, 'svs' => 300];
    $preview = $service->preview(1, $percents, true);
    $result = $service->apply(1, $percents, $preview['token'], 7, true);
    $copyId = $result['offer_id'];
    echo json_encode($result, JSON_UNESCAPED_UNICODE), "\n";
    check($snapshot(1) === $before, 'Ausgangsangebot vollständig unverändert (Inhalts-Snapshot)');
    $c = $pdo->query("SELECT * FROM offers WHERE id=$copyId")->fetch();
    check($c['offer_number'] !== 'AN-2026-0001' && $c['offer_number'] === $result['offer_number'], 'neue Angebotsnummer '.$c['offer_number']);
    check($c['title'] === 'Jahresofferte 2026 · Kopie', 'Titel mit „ · Kopie“');
    check($c['status'] === 'draft' && $c['approval_status'] === 'not_requested' && $c['sent_at'] === null, 'Kopie ist Entwurf');
    check($c['offer_date'] === date('Y-m-d'), 'Angebotsdatum heute');
    check((int)$c['source_offer_id'] === 1 && (int)$c['version_number'] === 1 && $c['version_root_id'] === null, 'Kopie (nicht Version), Bezug Ausgangsangebot');
    check($c['payment_override_mode'] === 'customer' && $c['payment_override_net_days'] === null, 'Zahlungsbedingungs-Übersteuerung nicht übernommen (wie Duplizieren)');
    check($c['valid_from'] === '2027-01-01' && $c['valid_until'] === '2027-12-31', 'Gültigkeit = Original +1 Jahr ('.$c['valid_from'].' – '.$c['valid_until'].')');
    check((int)$c['customer_id'] === 100 && (int)$c['customer_contact_id'] === 200 && (int)$pdo->query("SELECT COUNT(*) FROM offer_customer_contacts WHERE offer_id=$copyId")->fetchColumn() === 1, 'Kunde/Kontakte kopiert');
    $prices = $pdo->query("SELECT net_price, net_total FROM offer_freight_tariff_lines WHERE offer_id=$copyId ORDER BY id")->fetchAll(PDO::FETCH_NUM);
    check($prices === [['1053.46', '1053.46'], ['10.30', '20.60']], 'Frachtpreise der Kopie +3 %');
    check($pdo->query('SELECT GROUP_CONCAT(net_price ORDER BY id) FROM offer_freight_tariff_lines WHERE offer_id=1')->fetchColumn() === '1022.78,10.00', 'Frachtpreise Original');
    $swap = $pdo->query("SELECT * FROM offer_block_instances WHERE offer_id=$copyId AND block_code='surcharge.swap_fees'")->fetch();
    check(Swap::editorStateForBlock($swap)['rows'][0]['price'] === '2.11', 'Tauschgebühr der Kopie 2,11');
    $svs = json_decode((string)$pdo->query("SELECT data_json FROM offer_block_instances WHERE offer_id=$copyId AND block_code='surcharge.svs'")->fetchColumn(), true);
    check($svs['scale_rows'] === [['€ 0,-- bis € 2.500,--', '€ 2,37 pro Sendung']], 'SVS der Kopie');
    $doc = $pdo->query("SELECT * FROM offer_documents WHERE archive_event='price_increase'")->fetchAll();
    check(count($doc) === 1 && (int)$doc[0]['offer_id'] === $copyId && (int)$doc[0]['is_immutable'] === 1 && str_starts_with($doc[0]['file_name'], $c['offer_number'].'_price_increase_'), 'Archiv-PDF in den Dokumenten der Kopie: '.$doc[0]['file_name']);
    check(str_contains((string)file_get_contents($archiveRoot.'/'.$doc[0]['file_path']), '% Stand '.Increase::contentHash((new TenantOfferContentSnapshot($pdo))->capture(1, 1), true)), 'Archivinhalt = Ist-Stand des Ausgangsangebots');
    check((int)$pdo->query('SELECT COUNT(*) FROM offer_documents WHERE offer_id=1')->fetchColumn() === 0, 'Kein Dokument am Original');
    $hist = $service->history($copyId);
    check(count($hist) === 1 && $hist[0]['undoable'] === true, 'Verlauf der Kopie mit Rückgängig');
    $audit = $pdo->query("SELECT event_type FROM audit_logs ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
    check(in_array('offer.duplicated', $audit, true) && in_array('offer.price_increase.applied', $audit, true), 'Audit: '.implode(', ', $audit));
    $service->undo($copyId, $result['run_id'], 7);
    $c2 = $pdo->query("SELECT valid_from, valid_until FROM offers WHERE id=$copyId")->fetch();
    check($c2['valid_from'] === '2026-01-01' && $c2['valid_until'] === '2026-12-31', 'Rückgängig: Gültigkeit = Werte des Originals');
    check($pdo->query("SELECT GROUP_CONCAT(net_price ORDER BY id) FROM offer_freight_tariff_lines WHERE offer_id=$copyId")->fetchColumn() === '1022.78,10.00', 'Rückgängig: Preise der Kopie zurück');
    check((int)$pdo->query("SELECT COUNT(*) FROM offers WHERE id=$copyId AND hidden_at IS NULL")->fetchColumn() === 1, 'Kopie bleibt nach Rückgängig');
    check($snapshot(1) === $before, 'Original weiterhin unverändert');
    echo "E2E bisheriger Weg: OK\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($archiveRoot, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $e) {
        if ($e->isDir()) { rmdir($e->getPathname()); } else { chmod($e->getPathname(), 0600); unlink($e->getPathname()); }
    }
    rmdir($archiveRoot);
}
