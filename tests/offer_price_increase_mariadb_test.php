<?php
declare(strict_types=1);
// Nutzerauftrag 11.11.2026: Preiserhöhung übernehmen/rückgängig gegen die isolierte MariaDB
// (AuditedPDO, native Prepares, produktiver sql_mode, Migration 501). Synthetische Daten, bisheriger Angebotsweg.
// Nutzerauftrag 13.11.2026: vor jeder Erhöhung unveränderbarer PDF-Stand unter „Dokumente“ (offer_documents), sonst keine Erhöhung.
// Nutzerauftrag 16.11.2026: vorher Ausgangsangebot duplizieren, Erhöhung und Archiv-PDF in der Kopie, Original unverändert.
require dirname(__DIR__).'/app/bootstrap.php';

use App\Core\AuditedPDO;
use App\Core\Database;
use App\Services\OfferPriceIncreasePlan as Plan;
use App\Services\OfferPriceIncreaseService as Increase;
use App\Services\OfferSwapFeeService as Swap;
use App\Tenancy\TenantOfferContentSnapshot;

function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function denied(callable $call, string $needle): void {
    try { $call(); } catch (DomainException $e) { check(str_contains($e->getMessage(), $needle), 'Meldung: '.$e->getMessage()); return; }
    throw new RuntimeException('Nicht abgelehnt: '.$needle);
}

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
check(!is_link($runtime) && trim((string)@file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Isolierte Instanz erforderlich');
$pdo = new AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false,
]);
$server = $pdo->query('SELECT @@skip_networking n')->fetch();
check((int)$server['n'] === 1, 'Kein isolierter Server');
$db = 'wc_price_increase_'.bin2hex(random_bytes(4));
$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$_ENV['TENANT_OFFER_READS'] = '0';
(new ReflectionProperty(Database::class, 'pdo'))->setValue(null, $pdo);
try {
    $pdo->exec('USE `'.$db.'`');
    $pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
    foreach ([
        'CREATE TABLE users (id INT UNSIGNED PRIMARY KEY, name VARCHAR(100))',
        "CREATE TABLE offers (id INT UNSIGNED PRIMARY KEY, tenant_id INT UNSIGNED NOT NULL, offer_number VARCHAR(40), status VARCHAR(40) NOT NULL DEFAULT 'draft',
            approval_status VARCHAR(40) NULL, valid_from DATE NULL, valid_until DATE NULL, updated_by INT UNSIGNED NULL, updated_at DATETIME NULL, sent_at DATETIME NULL, delivered_at DATETIME NULL, customer_response_at DATETIME NULL, hidden_at DATETIME NULL)",
        'CREATE TABLE freight_tariff_sets (id INT UNSIGNED PRIMARY KEY, valid_from DATE NULL, valid_to DATE NULL)',
        'CREATE TABLE offer_blocks (id INT UNSIGNED PRIMARY KEY, code VARCHAR(100), name VARCHAR(100), config_json TEXT NULL, block_type VARCHAR(40) NULL, default_data_json LONGTEXT NULL, default_content TEXT NULL, group_code VARCHAR(100) NULL)',
        'CREATE TABLE offer_block_instances (id INT UNSIGNED PRIMARY KEY, offer_id INT UNSIGNED NOT NULL, block_id INT UNSIGNED NULL, block_code VARCHAR(100),
            title VARCHAR(190) NULL, display_number VARCHAR(40) NULL, content LONGTEXT NULL, data_json LONGTEXT NULL, is_enabled TINYINT NOT NULL DEFAULT 1,
            updated_by INT UNSIGNED NULL, updated_at DATETIME NULL)',
        // Spaltenstand wie produktiv (SHOW CREATE TABLE 11.11.2026), ohne Fremdschlüssel auf Stammtabellen
        'CREATE TABLE offer_freight_tariff_lines (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, offer_id INT UNSIGNED NOT NULL, block_instance_id INT UNSIGNED NULL,
            tariff_set_id INT UNSIGNED NULL, zone_id INT UNSIGNED NULL, price_row_id INT UNSIGNED NULL, pallet_count INT UNSIGNED NOT NULL DEFAULT 1,
            route_label VARCHAR(220) NULL, from_text VARCHAR(220) NULL, to_text VARCHAR(220) NULL, net_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            quantity DECIMAL(12,3) NOT NULL DEFAULT 1.000, net_total DECIMAL(12,2) NOT NULL DEFAULT 0.00, note TEXT NULL, sort_order INT UNSIGNED NOT NULL DEFAULT 100,
            created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL)',
        // Spaltenstand wie produktiv (SHOW CREATE TABLE 13.11.2026)
        "CREATE TABLE offer_documents (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, offer_id INT UNSIGNED NOT NULL,
            document_type ENUM('pdf','attachment','calculation','export') NOT NULL DEFAULT 'pdf', archive_event VARCHAR(30) NULL, offer_status_snapshot VARCHAR(40) NULL,
            file_name VARCHAR(255) NOT NULL, file_path VARCHAR(255) NOT NULL, mime_type VARCHAR(120) NULL, file_size BIGINT UNSIGNED NULL, sha256 CHAR(64) NULL,
            archived_at DATETIME NULL, is_immutable TINYINT(1) NOT NULL DEFAULT 0, created_by INT UNSIGNED NULL, created_at DATETIME NOT NULL,
            KEY idx_offer_documents_archive (offer_id, archive_event, archived_at),
            CONSTRAINT fk_offer_documents_offer FOREIGN KEY (offer_id) REFERENCES offers (id) ON DELETE CASCADE)",
    ] as $sql) $pdo->exec($sql.' ENGINE=InnoDB');
    $migration = (string)file_get_contents(dirname(__DIR__).'/_database/migrations/501_offer_price_increase_runs.sql');
    $pdo->exec($migration);
    $pdo->exec($migration); // wiederholbar
    $pdo->exec("INSERT INTO users VALUES (7, 'Test Benutzer')");
    $pdo->exec("INSERT INTO offers (id, tenant_id, offer_number, status, valid_from, valid_until) VALUES (1, 1, 'T-1', 'draft', '2026-01-01', '2026-12-31'), (2, 1, 'T-2', 'sent', NULL, NULL)");
    $pdo->exec("INSERT INTO offer_blocks (id, code, name) VALUES (11, 'surcharge.swap_fees', 'Tauschgebühren'), (12, 'freight.table', 'Frachtkosten')");
    $pdo->exec("INSERT INTO offer_blocks (id, code, name, config_json) VALUES (13, 'surcharge.svs', 'SVS-Versicherung', '{\"editor\":\"scale\"}')");
    $swapContent = Swap::compose([['loading_unit' => 'Europalette', 'price' => '2.06', 'note' => '']], '');
    $swapData = json_encode(['swap_fees' => ['rows' => [['loading_unit_code' => 'EUR_120X80', 'loading_unit' => 'Europalette', 'price' => '2.06', 'note' => '']], 'text' => '', 'content_sha256' => hash('sha256', $swapContent)]], JSON_UNESCAPED_UNICODE);
    $insertBlock = $pdo->prepare('INSERT INTO offer_block_instances (id, offer_id, block_id, block_code, title, display_number, content, data_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $insertBlock->execute([50, 1, 11, 'surcharge.swap_fees', '', '4.6', $swapContent, $swapData]);
    $insertBlock->execute([51, 1, 12, 'freight.table', 'Frachtmatrix AT', '2.1', '', '{"freight_tariff_set_id":900}']);
    $pdo->exec("INSERT INTO freight_tariff_sets VALUES (900, '2026-01-01', '2026-12-31')");
    $svsData = json_encode(['scale_headers' => ['Warenwert', 'Tarif'], 'scale_rows' => [['€ 0,-- bis € 2.500,--', '€ 2,30 pro Sendung']], 'scale_rows_touched' => true], JSON_UNESCAPED_UNICODE);
    $insertBlock->execute([52, 1, 13, 'surcharge.svs', '', '4.9', 'Einleitung', $svsData]);
    $insertBlock->execute([60, 2, 11, 'surcharge.swap_fees', '', '4.6', $swapContent, $swapData]);
    $line = $pdo->prepare('INSERT INTO offer_freight_tariff_lines (offer_id, block_instance_id, tariff_set_id, from_text, to_text, net_price, quantity, net_total, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())');
    $line->execute([1, 51, 900, 'bis 34 EUP', 'Tirol', '1022.78', '1.000', '1022.78']);
    $line->execute([1, 51, 900, '1 EUP', 'Wien', '10.00', '2.000', '20.00']);

    $archiveRoot = sys_get_temp_dir().'/wc-price-increase-archive-'.bin2hex(random_bytes(4));
    mkdir($archiveRoot, 0700);
    $renderCalls = 0;
    $render = function (int $offerId, int $actor) use ($pdo, &$renderCalls): array {
        $renderCalls++;
        $hash = (new TenantOfferContentSnapshot($pdo))->fingerprint(1, $offerId);
        return ['binary' => "%PDF-1.4\n% Stand $hash\n", 'content_hash' => $hash];
    };
    // Nutzerauftrag 16.11.2026: Erhöhung in einer Kopie wie „Duplizieren“. Synthetische Kopie für das Testschema
    // (neue Nummer, Gültig bis = Standardfrist wie OfferCloneService, Status Entwurf); Prüfungen/Transaktion = Produktivcode.
    $cloneCalls = 0;
    $clone = function (int $source, int $actor, ?callable $tamper = null) use ($pdo, &$cloneCalls): int {
        check($pdo->inTransaction(), 'Kopie innerhalb der Prüftransaktion');
        $cloneCalls++;
        $id = (int)$pdo->query('SELECT MAX(id) + 1 FROM offers')->fetchColumn();
        $src = $pdo->query('SELECT * FROM offers WHERE id='.$source)->fetch();
        $pdo->prepare("INSERT INTO offers (id, tenant_id, offer_number, status, approval_status, valid_from, valid_until, updated_by, updated_at) VALUES (?, ?, ?, 'draft', 'not_requested', ?, '2026-11-30', ?, NOW())")
            ->execute([$id, $src['tenant_id'], 'K-'.$id, $src['valid_from'], $actor]);
        $map = [];
        $blockId = (int)$pdo->query('SELECT MAX(id) FROM offer_block_instances')->fetchColumn();
        foreach ($pdo->query('SELECT * FROM offer_block_instances WHERE offer_id='.$source.' ORDER BY id')->fetchAll() as $b) {
            $map[(int)$b['id']] = ++$blockId;
            $pdo->prepare('INSERT INTO offer_block_instances (id, offer_id, block_id, block_code, title, display_number, content, data_json, is_enabled) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$blockId, $id, $b['block_id'], $b['block_code'], $b['title'], $b['display_number'], $b['content'], $b['data_json'], $b['is_enabled']]);
        }
        foreach ($pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE offer_id='.$source.' ORDER BY id')->fetchAll() as $l) {
            $pdo->prepare('INSERT INTO offer_freight_tariff_lines (offer_id, block_instance_id, tariff_set_id, from_text, to_text, net_price, quantity, net_total, sort_order, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())')
                ->execute([$id, $map[(int)$l['block_instance_id']] ?? null, $l['tariff_set_id'], $l['from_text'], $l['to_text'], $l['net_price'], $l['quantity'], $l['net_total'], $l['sort_order']]);
        }
        if ($tamper) $tamper($id);
        return $id;
    };
    $service = new Increase($pdo, $render, $archiveRoot, fn(int $s, int $a): int => $clone($s, $a));
    $archives = fn(): array => $pdo->query("SELECT * FROM offer_documents WHERE archive_event='price_increase' ORDER BY id")->fetchAll();
    $sourceState = fn(int $id): string => (new TenantOfferContentSnapshot($pdo))->fingerprint(1, $id);
    check(Increase::ready($pdo), 'Tabellen fehlen');
    check(Plan::availableArts(Plan::load($pdo, 1)) === ['freight', 'swap_fees', 'svs'], 'Verfügbare Arten: '.json_encode(Plan::availableArts(Plan::load($pdo, 1))));
    $percents = ['freight' => 300, 'swap_fees' => 250, 'svs' => 300];
    $preview = $service->preview(1, $percents);
    denied(fn() => $service->apply(1, $percents, str_repeat('0', 64), 7, false, true), 'seit der Vorschau geändert');
    check($cloneCalls === 0, 'Abgelehnte Vorschau legt keine Kopie an');
    $original = $sourceState(1);
    $result = $service->apply(1, $percents, $preview['token'], 7, false, true);
    $copy = $result['offer_id'];
    $runId = $result['run_id'];
    check($copy > 2 && $runId > 0 && $result['offer_number'] === 'K-'.$copy && $cloneCalls === 1, 'Kopie angelegt: '.json_encode($result));
    check($sourceState(1) === $original, 'Ausgangsangebot unverändert');
    check($pdo->query('SELECT net_price, net_total FROM offer_freight_tariff_lines WHERE offer_id=1 ORDER BY id')->fetchAll(PDO::FETCH_NUM) === [['1022.78', '1022.78'], ['10.00', '20.00']], 'Frachtpreise Original');
    $prices = $pdo->query('SELECT net_price, net_total FROM offer_freight_tariff_lines WHERE offer_id='.$copy.' ORDER BY id')->fetchAll(PDO::FETCH_NUM);
    check($prices === [['1053.46', '1053.46'], ['10.30', '20.60']], 'Frachtpreise Kopie: '.json_encode($prices));
    $copyBlock = fn(string $code): array => $pdo->query("SELECT * FROM offer_block_instances WHERE offer_id=$copy AND block_code='$code'")->fetch();
    $block = $copyBlock('surcharge.swap_fees');
    check(Swap::editorStateForBlock($block)['rows'][0]['price'] === '2.11' && str_contains(editorjs_html($block['content']), '€ 2,11 pro Europalette'), 'Tauschgebühr 2,06 + 2,5 % = 2,11');
    check((int)$block['updated_by'] === 7, 'Bearbeiter');
    $svsAfter = json_decode((string)$copyBlock('surcharge.svs')['data_json'], true);
    check($svsAfter['scale_rows'] === [['€ 0,-- bis € 2.500,--', '€ 2,37 pro Sendung']], 'SVS-Text erhöht, Warenwert nicht');
    // Nutzerentscheidung 16.11.2026: Gültigkeit der Kopie = Werte des Ausgangsangebots (ohne Häkchen unverändert übernommen)
    check($pdo->query("SELECT CONCAT(valid_from, '|', valid_until) FROM offers WHERE id=$copy")->fetchColumn() === '2026-01-01|2026-12-31', 'Gültigkeit der Kopie = Original');
    $history = $service->history($copy);
    check(count($history) === 1 && $history[0]['undoable'] === true && $history[0]['created_by_name'] === 'Test Benutzer', 'Verlauf Kopie');
    check(json_decode((string)$history[0]['summary_json'], true)['source_offer_id'] === 1, 'Lauf kennt Ausgangsangebot');
    check($service->history(1) === [], 'Kein Lauf am Ausgangsangebot');
    check((int)$pdo->query('SELECT COUNT(*) FROM offer_price_increase_items WHERE run_id='.$runId)->fetchColumn() === 3, 'Protokollzeilen');

    // Ist-Stand-PDF des Ausgangsangebots unter „Dokumente“ der Kopie (Nutzerentscheidung 16.11.2026)
    $docs = $archives();
    check(count($docs) === 1 && $renderCalls === 1, 'Ein Archivstand: '.count($docs));
    $doc = $docs[0];
    check((int)$doc['offer_id'] === $copy && $doc['document_type'] === 'pdf' && (int)$doc['is_immutable'] === 1 && (int)$doc['created_by'] === 7
        && $doc['archived_at'] !== null && $doc['mime_type'] === 'application/pdf', 'Archivzeile: '.json_encode($doc));
    $file = $archiveRoot.'/'.$doc['file_path'];
    check(preg_match('~\Astorage/offer_pdf_archive/[0-9]{4}/(0[1-9]|1[0-2])/'.$copy.'/K-'.$copy.'_price_increase_\d{4}-\d\d-\d\d_\d\d-\d\d-\d\d_[a-f0-9]{12}_[a-f0-9]{6}\.pdf\z~', $doc['file_path']) === 1, 'Archivpfad: '.$doc['file_path']);
    check(is_file($file) && hash_file('sha256', $file) === $doc['sha256'] && (fileperms($file) & 0777) === 0440, 'Archivdatei schreibgeschützt und prüfbar');
    check((string)file_get_contents($file) === "%PDF-1.4\n% Stand $original\n", 'Archivinhalt = Ist-Stand des Ausgangsangebots');
    check(json_decode((string)$history[0]['summary_json'], true)['archive_document_id'] === (int)$doc['id'], 'Lauf verweist auf Archivstand');
    check((int)$pdo->query('SELECT COUNT(*) FROM offer_documents WHERE offer_id=1')->fetchColumn() === 0, 'Kein Dokument am Ausgangsangebot');
    check(\App\Services\OfferPdfArchiveService::eventLabel('price_increase') === 'Vor Preiserhöhung', 'Anlassbezeichnung');

    // Korrektur 13.11.2026 (bisheriger Weg): reiner Zeitstempel eines Bausteins ist keine Änderung; Mandantenpfad vergleicht vollständig.
    $snap = (new TenantOfferContentSnapshot($pdo))->capture(1, 1);
    $stamped = $snap; $stamped['offer_block_instances'][0]['updated_at'] = '2099-01-01 00:00:00';
    check(Increase::contentHash($snap, true) === Increase::contentHash($stamped, true), 'Zeitstempel allein ändert Prüfwert nicht');
    check(Increase::contentHash($snap, false) !== Increase::contentHash($stamped, false), 'Mandantenpfad: vollständiger Vergleich');
    foreach (['content' => 'x', 'data_json' => '{"x":1}', 'updated_by' => 99, 'is_enabled' => 0] as $column => $value) {
        $changed = $snap; $changed['offer_block_instances'][0][$column] = $value;
        check(Increase::contentHash($snap, true) !== Increase::contentHash($changed, true), 'Änderung erkannt: '.$column);
    }
    $changedOffer = $snap; $changedOffer['offer']['offer_number'] = 'X';
    check(Increase::contentHash($snap, true) !== Increase::contentHash($changedOffer, true), 'Angebotsänderung erkannt');

    $offers = fn(): int => (int)$pdo->query('SELECT COUNT(*) FROM offers')->fetchColumn();
    $runs = fn(): int => (int)$pdo->query('SELECT COUNT(*) FROM offer_price_increase_runs')->fetchColumn();
    // PDF nicht erzeugbar: keine Kopie, keine Erhöhung, kein Archivstand
    $failing = new Increase($pdo, function (): array { throw new RuntimeException('mPDF kaputt'); }, $archiveRoot, fn(int $s, int $a): int => $clone($s, $a));
    $failPreview = $failing->preview(1, ['swap_fees' => 100]);
    $offerCount = $offers();
    denied(fn() => $failing->apply(1, ['swap_fees' => 100], $failPreview['token'], 7, false, true), 'Preiserhöhung wurde nicht übernommen');
    check($offers() === $offerCount && $sourceState(1) === $original && count($archives()) === 1 && $runs() === 1, 'PDF-Fehler: nichts angelegt');
    $invalid = new Increase($pdo, fn(): array => ['binary' => 'kein pdf', 'content_hash' => $original], $archiveRoot, fn(int $s, int $a): int => $clone($s, $a));
    denied(fn() => $invalid->apply(1, ['swap_fees' => 100], $failPreview['token'], 7, false, true), 'nicht übernommen');
    check($offers() === $offerCount, 'Ungültiges PDF: keine Kopie');

    // Ausgangsangebot zwischen PDF-Erstellung und Kopie geändert: keine Kopie, kein Lauf, keine Archivdatei
    $racing = new Increase($pdo, function (int $offerId) use ($pdo, $render): array {
        $result = $render($offerId, 7);
        $pdo->exec("UPDATE offers SET offer_number='T-1b' WHERE id=1");
        return $result;
    }, $archiveRoot, fn(int $s, int $a): int => $clone($s, $a));
    denied(fn() => $racing->apply(1, ['swap_fees' => 100], $failPreview['token'], 7, false, true), 'während der PDF-Erstellung geändert');
    check($offers() === $offerCount && count($archives()) === 1 && $runs() === 1, 'Keine Kopie/Lauf/Archiv nach Änderung');
    $pdo->exec("UPDATE offers SET offer_number='T-1' WHERE id=1");

    // Kopie weicht von der Vorschau ab: Kopie bleibt (wie „Duplizieren“), Erhöhung/Archiv nicht übernommen, ehrliche Meldung
    $deviating = new Increase($pdo, $render, $archiveRoot, fn(int $s, int $a): int => $clone($s, $a, function (int $id) use ($pdo): void {
        $pdo->exec("UPDATE offer_freight_tariff_lines SET net_price=11.00 WHERE offer_id=$id AND from_text='1 EUP'");
    }));
    $devPreview = $deviating->preview(1, ['freight' => 100]);
    denied(fn() => $deviating->apply(1, ['freight' => 100], $devPreview['token'], 7, false, true), 'wurde angelegt, die Preiserhöhung aber nicht übernommen: Die Kopie entspricht nicht der Vorschau');
    $devCopy = (int)$pdo->query('SELECT MAX(id) FROM offers')->fetchColumn();
    check($offers() === $offerCount + 1 && $runs() === 1 && count($archives()) === 1 && $sourceState(1) === $original, 'Abweichende Kopie: kein Lauf/Archiv');
    check($pdo->query("SELECT net_price FROM offer_freight_tariff_lines WHERE offer_id=$devCopy AND from_text='1 EUP'")->fetchColumn() === '11.00', 'Kopie ohne Erhöhung');
    $files = iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($archiveRoot.'/storage', FilesystemIterator::SKIP_DOTS)));
    check(count(array_filter($files, fn($f) => $f->isFile())) === 1, 'Keine verwaisten Archivdateien');

    // Gleiche Vorschau ein zweites Mal: neue Kopie aus unverändertem Original (Original bleibt Grundlage)
    $again = $service->apply(1, $percents, $preview['token'], 7, false, true);
    check($again['offer_id'] !== $copy && $sourceState(1) === $original, 'Zweite Kopie, Original unverändert');

    // Erhöhung der Kopie: wieder als neue Kopie; Rückgängig nur in der jeweiligen Kopie, Kopie bleibt bestehen
    $second = $service->preview($copy, ['swap_fees' => 100]);
    $copyBefore = $sourceState($copy);
    $r2 = $service->apply($copy, ['swap_fees' => 100], $second['token'], 7, false, true);
    check($sourceState($copy) === $copyBefore, 'Kopie als Ausgangsangebot unverändert');
    $service->undo($r2['offer_id'], $r2['run_id'], 7);
    check(Swap::editorStateForBlock($pdo->query("SELECT * FROM offer_block_instances WHERE offer_id={$r2['offer_id']} AND block_code='surcharge.swap_fees'")->fetch())['rows'][0]['price'] === '2.11', 'Rückgängig auf Stand der Kopie');
    check((int)$pdo->query("SELECT COUNT(*) FROM offers WHERE id={$r2['offer_id']}")->fetchColumn() === 1, 'Kopie bleibt nach Rückgängig');
    $service->undo($copy, $runId, 7);
    $restored = $copyBlock('surcharge.swap_fees');
    check($restored['content'] === $swapContent && $restored['data_json'] === $swapData, 'Tauschgebühren exakt zurückgesetzt');
    check($copyBlock('surcharge.svs')['data_json'] === $svsData, 'SVS exakt zurückgesetzt');
    check($pdo->query("SELECT net_price, net_total FROM offer_freight_tariff_lines WHERE offer_id=$copy ORDER BY id")->fetchAll(PDO::FETCH_NUM) === [['1022.78', '1022.78'], ['10.00', '20.00']], 'Fracht exakt zurückgesetzt');
    check(array_column($service->history($copy), 'status') === ['undone'], 'Status rückgängig');

    // Gültigkeit +1 Jahr (Häkchen): Basis sind die Werte des Ausgangsangebots, nicht die Standardfrist der Kopie
    $v = $service->apply(1, ['swap_fees' => 100], $service->preview(1, ['swap_fees' => 100], true)['token'], 7, true, true);
    $vc = $v['offer_id'];
    check($pdo->query("SELECT CONCAT(valid_from, '|', valid_until) FROM offers WHERE id=$vc")->fetchColumn() === '2027-01-01|2027-12-31', 'Gültigkeit verlängert');
    check($pdo->query("SELECT CONCAT(valid_from, '|', valid_until) FROM offers WHERE id=1")->fetchColumn() === '2026-01-01|2026-12-31', 'Original-Gültigkeit unverändert');
    check((int)$pdo->query("SELECT COUNT(*) FROM offer_price_increase_items WHERE run_id={$v['run_id']} AND target_type='block' AND block_instance_id IS NULL AND before_json LIKE '%\"target\":\"offer\"%'")->fetchColumn() === 1, 'Protokollzeile Gültigkeit');
    check(str_contains((string)$service->history($vc)[0]['summary_json'], '"validity":true'), 'Verlauf kennt Gültigkeit');
    $matrixData = json_decode((string)$pdo->query("SELECT data_json FROM offer_block_instances WHERE offer_id=$vc AND block_code='freight.table'")->fetchColumn(), true);
    check(($matrixData['freight_matrix_basis_valid_from'] ?? '') === '2027-01-01' && ($matrixData['freight_matrix_basis_valid_to'] ?? '') === '2027-12-31', 'geerbte Matrixgültigkeit übernommen');
    check($pdo->query('SELECT CONCAT(valid_from, "|", valid_to) FROM freight_tariff_sets WHERE id=900')->fetchColumn() === '2026-01-01|2026-12-31', 'Tarifsatz unverändert');
    check($pdo->query('SELECT data_json FROM offer_block_instances WHERE id=51')->fetchColumn() === '{"freight_tariff_set_id":900}', 'Matrix Original unverändert');
    denied(fn() => $service->apply(1, ['swap_fees' => 100], $service->preview(1, ['swap_fees' => 100], true)['token'], 7, false, true), 'seit der Vorschau geändert');
    $service->undo($vc, $v['run_id'], 7);
    check($pdo->query("SELECT CONCAT(valid_from, '|', valid_until) FROM offers WHERE id=$vc")->fetchColumn() === '2026-01-01|2026-12-31', 'Gültigkeit auf Originalwerte zurückgesetzt');
    $v2 = $service->apply(1, ['swap_fees' => 100], $service->preview(1, ['swap_fees' => 100], true)['token'], 7, true, true);
    $pdo->exec("UPDATE offers SET valid_until='2027-06-30' WHERE id={$v2['offer_id']}");
    denied(fn() => $service->undo($v2['offer_id'], $v2['run_id'], 7), 'Angebot (Gültigkeit)');

    // Nach Bearbeitung kein Rückgängig mehr
    $r3 = $service->apply(1, ['freight' => 300], $service->preview(1, ['freight' => 300])['token'], 7, false, true);
    $pdo->exec("UPDATE offer_freight_tariff_lines SET net_price=999.00, net_total=999.00 WHERE offer_id={$r3['offer_id']} AND from_text='1 EUP'");
    check(str_contains((string)$service->history($r3['offer_id'])[0]['undo_blocked'], 'Frachtmatrix AT'), 'Hinweis bearbeitet');
    denied(fn() => $service->undo($r3['offer_id'], $r3['run_id'], 7), 'danach bearbeitet');

    // Gesperrtes Ausgangsangebot (versendet): Erhöhung in der Kopie erlaubt, Original unverändert (Nutzerentscheidung 16.11.2026)
    $lockedBefore = $sourceState(2);
    check($service->offerForPage(2)['locked'] === true, 'Versendet = gesperrt');
    $lr = $service->apply(2, ['swap_fees' => 300], $service->preview(2, ['swap_fees' => 300])['token'], 7, false, true);
    check($sourceState(2) === $lockedBefore, 'Gesperrtes Original unverändert');
    check(Swap::editorStateForBlock($pdo->query("SELECT * FROM offer_block_instances WHERE offer_id={$lr['offer_id']}")->fetch())['rows'][0]['price'] === '2.12', 'Kopie des gesperrten Angebots erhöht');
    check($pdo->query("SELECT status FROM offers WHERE id={$lr['offer_id']}")->fetchColumn() === 'draft', 'Kopie ist Entwurf');
    check((int)$pdo->query('SELECT COUNT(*) FROM offer_price_increase_runs WHERE offer_id=2')->fetchColumn() === 0 && (int)$pdo->query('SELECT COUNT(*) FROM offer_documents WHERE offer_id=2')->fetchColumn() === 0, 'Kein Lauf/Dokument am gesperrten Original');
    // Gesperrte Kopie: Rückgängig weiterhin gesperrt
    $pdo->exec("UPDATE offers SET approval_status='requested' WHERE id={$lr['offer_id']}");
    denied(fn() => $service->undo($lr['offer_id'], $lr['run_id'], 7), 'gesperrt');
    // Ausgeblendetes Angebot (Papierkorb): nicht verfügbar
    $pdo->exec("UPDATE offers SET hidden_at=NOW() WHERE id=2");
    denied(fn() => $service->offerForPage(2), 'nicht verfügbar');
    $pdo->exec("UPDATE offers SET hidden_at=NULL WHERE id=2");

    // Nutzerauftrag 18.11.2026: ohne Häkchen „Kopie“ (Standard) direkt im Angebot wie vor dem 16.11.2026
    $offerCount = $offers();
    $cloneBefore = $cloneCalls;
    denied(fn() => $service->apply(2, ['swap_fees' => 300], $service->preview(2, ['swap_fees' => 300])['token'], 7), 'gesperrt');
    check($offers() === $offerCount && $cloneCalls === $cloneBefore && $sourceState(2) === $lockedBefore
        && (int)$pdo->query('SELECT COUNT(*) FROM offer_documents WHERE offer_id=2')->fetchColumn() === 0, 'Gesperrt ohne Kopie: nichts geändert/angelegt');
    $directBefore = $sourceState(1);
    $direct = $service->apply(1, ['swap_fees' => 100], $service->preview(1, ['swap_fees' => 100])['token'], 7);
    check($direct['offer_id'] === 1 && $direct['offer_number'] === 'T-1' && $offers() === $offerCount && $cloneCalls === $cloneBefore, 'Direkt: keine Kopie: '.json_encode($direct));
    check($sourceState(1) !== $directBefore && Swap::editorStateForBlock($pdo->query("SELECT * FROM offer_block_instances WHERE offer_id=1 AND block_code='surcharge.swap_fees'")->fetch())['rows'][0]['price'] === '2.08', 'Direkt im Angebot erhöht');
    $directDoc = $pdo->query("SELECT * FROM offer_documents WHERE archive_event='price_increase' AND offer_id=1")->fetchAll();
    check(count($directDoc) === 1 && (string)file_get_contents($archiveRoot.'/'.$directDoc[0]['file_path']) === "%PDF-1.4\n% Stand $directBefore\n", 'Archiv-PDF im Angebot selbst');
    $directRun = $service->history(1);
    check(count($directRun) === 1 && !isset((json_decode((string)$directRun[0]['summary_json'], true) ?: [])['source_offer_id']), 'Lauf am Angebot, ohne Ausgangsangebot');
    $service->undo(1, $direct['run_id'], 7);
    check(Swap::editorStateForBlock($pdo->query("SELECT * FROM offer_block_instances WHERE offer_id=1 AND block_code='surcharge.swap_fees'")->fetch())['rows'][0]['price'] === '2.06', 'Direkt: Rückgängig');
    // Direkt, aber Angebot zwischen PDF und Schreiben geändert: blockiert, kein Archiv
    $racingDirect = new Increase($pdo, function (int $offerId) use ($pdo, $render): array {
        $result = $render($offerId, 7);
        $pdo->exec("UPDATE offers SET offer_number='T-1b' WHERE id=1");
        return $result;
    }, $archiveRoot, fn(int $s, int $a): int => $clone($s, $a));
    $runsBefore = $runs();
    denied(fn() => $racingDirect->apply(1, ['swap_fees' => 100], $racingDirect->preview(1, ['swap_fees' => 100])['token'], 7), 'während der PDF-Erstellung geändert');
    check($runs() === $runsBefore && $offers() === $offerCount, 'Direkt nach Änderung: kein Lauf');
    $pdo->exec("UPDATE offers SET offer_number='T-1' WHERE id=1");
    check(count($archives()) === $runs(), 'Je Erhöhung genau ein Archivstand ('.count($archives()).'/'.$runs().')');
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');
    if (isset($archiveRoot) && is_dir($archiveRoot)) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($archiveRoot, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
            if ($entry->isDir()) { rmdir($entry->getPathname()); } else { chmod($entry->getPathname(), 0600); unlink($entry->getPathname()); }
        }
        rmdir($archiveRoot);
    }
}
echo "offer_price_increase_mariadb_test: OK\n";
