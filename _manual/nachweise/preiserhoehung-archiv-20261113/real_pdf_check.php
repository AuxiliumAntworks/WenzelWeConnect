<?php
declare(strict_types=1);
// Echter mPDF-Lauf im bisherigen Angebotsweg (TENANT_OFFER_READS=0) auf Kopie des Produktivschemas, synthetische Daten.
[$_, $work, $db] = $argv;
require $work.'/app/bootstrap.php';
use App\Core\AuditedPDO; use App\Core\Database; use App\Services\OfferPriceIncreaseService as Increase; use App\Services\OfferSwapFeeService as Swap;
function check(bool $ok, string $m): void { if (!$ok) { throw new RuntimeException($m); } echo "ok  $m\n"; }
$uid = posix_geteuid();
$pdo = new AuditedPDO('mysql:unix_socket=/private/tmp/weconnect-mariadb-'.$uid.'/mysql.sock;dbname='.$db.';charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
check((int)$pdo->query('SELECT @@skip_networking')->fetchColumn() === 1, 'isolierte Instanz');
$_ENV['TENANT_OFFER_READS'] = '0'; putenv('TENANT_OFFER_READS=0');
(new ReflectionProperty(Database::class, 'pdo'))->setValue(null, $pdo);
$_SESSION = ['user_id' => 1];
$pdo->exec("INSERT IGNORE INTO customers (id, main_customer_number, name, street, zip, city, country_code, created_at, updated_at) VALUES (900, 'K-900', 'Synthetik Test GmbH', 'Teststraße 1', '1010', 'Wien', 'AT', NOW(), NOW())");
$pdo->exec("INSERT IGNORE INTO offers (id, tenant_id, offer_number, customer_id, title, status, valid_from, valid_until, created_at, updated_at) VALUES (900, 1, 'TEST-900', 900, 'Synthetisches Angebot', 'draft', '2026-01-01', '2026-12-31', NOW(), NOW())");
$cat = (int)$pdo->query('SELECT id FROM offer_block_categories ORDER BY id LIMIT 1')->fetchColumn();
if ($cat === 0) { $pdo->exec("INSERT INTO offer_block_categories (code, name, created_at, updated_at) VALUES ('test', 'Test', NOW(), NOW())"); $cat = (int)$pdo->query('SELECT MAX(id) FROM offer_block_categories')->fetchColumn(); }
$pdo->prepare("INSERT IGNORE INTO offer_blocks (id, category_id, code, name, created_at, updated_at) VALUES (911, ?, 'surcharge.swap_fees', 'Tauschgebühren', NOW(), NOW())")->execute([$cat]);
$content = Swap::compose([['loading_unit' => 'Europalette', 'price' => '2.06', 'note' => '']], '');
$data = json_encode(['swap_fees' => ['rows' => [['loading_unit_code' => 'EUR_120X80', 'loading_unit' => 'Europalette', 'price' => '2.06', 'note' => '']], 'text' => '', 'content_sha256' => hash('sha256', $content)]], JSON_UNESCAPED_UNICODE);
$pdo->prepare("INSERT IGNORE INTO offer_block_instances (id, offer_id, block_id, block_code, title, display_number, content, data_json, is_enabled, created_at, updated_at) VALUES (9500, 900, 911, 'surcharge.swap_fees', 'Tauschgebühren', '1', ?, ?, 1, NOW(), NOW())")->execute([$content, $data]);
// Kontaktbaustein wie im Bestand (Angebot 486/781): PDF-Erzeugung ruft OfferContactBlockService::ensureChildren() auf.
if (getenv('WITH_CONTACT') === '1') {
    App\Services\OfferContactCatalogService::ensureContactGroup($pdo);
    $groupBlock = $pdo->query("SELECT id FROM offer_blocks WHERE code='wenzel.contact_group' LIMIT 1")->fetchColumn();
    check((int)$groupBlock > 0, 'Katalogbaustein Kontakt vorhanden');
    $pdo->prepare("INSERT IGNORE INTO offer_block_instances (id, offer_id, block_id, block_code, title, display_number, content, data_json, is_enabled, updated_by, created_at, updated_at) VALUES (9501, 900, ?, 'wenzel.contact_group', 'Kontakt', '2', '', ?, 1, 1, NOW() - INTERVAL 1 DAY, NOW() - INTERVAL 1 DAY)")
        ->execute([(int)$groupBlock, '{"amount":"","scale_rows":[]}']);
}
$root = sys_get_temp_dir().'/wc-real-pdf-'.bin2hex(random_bytes(3)); mkdir($root, 0700);
$service = new Increase($pdo, null, $root);
$preview = $service->preview(900, ['swap_fees' => 250]);
check(count($preview['targets']) === 1, 'Vorschau mit Tauschgebühr');
$t = microtime(true);
$run = $service->apply(900, ['swap_fees' => 250], $preview['token'], 1);
$ms = (int)((microtime(true) - $t) * 1000);
$doc = $pdo->query("SELECT * FROM offer_documents WHERE offer_id=900 AND archive_event='price_increase' ORDER BY id DESC LIMIT 1")->fetch();
check($run > 0 && is_array($doc), "Erhöhung übernommen mit Archivstand (Dauer apply inkl. PDF: {$ms} ms)");
$file = $root.'/'.$doc['file_path'];
$bin = (string)file_get_contents($file);
check(str_starts_with($bin, '%PDF-') && hash('sha256', $bin) === $doc['sha256'] && (fileperms($file) & 0777) === 0440, 'echtes PDF, Prüfsumme, schreibgeschützt ('.strlen($bin).' Bytes)');
copy($file, $argv[3] ?? ($root.'.pdf'));
echo "PDF: ".($argv[3] ?? ($root.'.pdf'))."\n";
$price = Swap::editorStateForBlock($pdo->query('SELECT * FROM offer_block_instances WHERE id=9500')->fetch())['rows'][0]['price'];
check($price === '2.11', 'Preis nachher 2,11');
// Legacy-Download über bestehenden Archivweg (Dokumente → Herunterladen)
[$d, $b] = App\Services\OfferPdfArchiveService::download($pdo, (int)$doc['id'], 1, $root);
check($b === $bin && App\Services\OfferPdfArchiveService::eventLabel((string)$d['archive_event']) === 'Vor Preiserhöhung', 'Download über bestehenden Archivweg, Anlass „Vor Preiserhöhung“');
check(count(App\Services\OfferPdfArchiveService::forOffer($pdo, 900)) === 1, 'in Archivliste (forOffer)');
echo "OK\n";
