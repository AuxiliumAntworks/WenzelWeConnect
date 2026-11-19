<?php
declare(strict_types=1);
// Vorher/Nachher-Vergleich der PDF-Frachtdaten (OfferFreightPdfDataService::rowsForBlock) für Migration 507.
// Läuft nur gegen die isolierte lokale MariaDB; liest keine .env.
$root = $argv[1]; $dataDir = $argv[2]; $migration = $argv[3]; $outDir = $argv[4];
require $root.'/app/bootstrap.php';
spl_autoload_register(static function(string $c) use ($root): void {
    if (str_starts_with($c, 'App\\')) { $p = $root.'/app/'.str_replace('\\','/',substr($c,4)).'.php'; if (is_file($p)) require_once $p; }
});
$uid = posix_geteuid(); $runtime = '/private/tmp/weconnect-mariadb-'.$uid;
if (trim((string)@file_get_contents($runtime.'/instance-marker')) !== 'weconnect-local-synthetic-only-v1') throw new RuntimeException('Instanzmarker fehlt');
$user = posix_getpwuid($uid)['name'];
$opts = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false];
$admin = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', $opts);
$s = $admin->query('SELECT @@datadir d,@@skip_networking n')->fetch();
if (realpath($s['d']) !== realpath($runtime.'/data') || (int)$s['n'] !== 1) throw new RuntimeException('Falsche Instanz');
$db = 'weconnect_freight_relink_'.bin2hex(random_bytes(5));
$admin->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
try {
    $pdo = new App\Core\AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$db.';charset=utf8mb4', $user, '', $opts);
    $pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
    (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
    $pdo->withoutAudit(function() use ($pdo, $dataDir) {
        foreach (glob($dataDir.'/*.json') as $f) {
            $t = basename($f, '.json'); $j = json_decode(file_get_contents($f), true);
            $ddl = preg_replace('/,\s*\n\s*\)/', "\n)", preg_replace('/^\s*CONSTRAINT [^\n]+\n/m', '', $j['ddl']));
            $pdo->exec($ddl);
            foreach ($j['rows'] as $r) {
                $cols = array_keys($r);
                $pdo->prepare('INSERT INTO `'.$t.'` (`'.implode('`,`',$cols).'`) VALUES ('.implode(',', array_fill(0,count($cols),'?')).')')->execute(array_values($r));
            }
        }
    });
    $offers = array_map('intval', array_column($pdo->query('SELECT id FROM offers ORDER BY id')->fetchAll(), 'id'));
    $snapshot = function() use ($pdo, $offers): array {
        App\Core\DatabaseSchema::forget($pdo);
        $out = [];
        foreach ($offers as $offerId) {
            $st = $pdo->prepare('SELECT obi.*, ob.name AS library_name, ob.code AS library_code, ob.block_type, ob.config_json, ob.default_data_json AS library_default_data_json, ob.default_content AS library_default_content, ob.group_code AS library_group_code, ob.default_display_number AS library_default_display_number FROM offer_block_instances obi LEFT JOIN offer_blocks ob ON ob.id=obi.block_id WHERE obi.offer_id=? AND obi.is_enabled=1 ORDER BY obi.sort_order, obi.id');
            $st->execute([$offerId]); $blocks = $st->fetchAll();
            $fl = $pdo->prepare('SELECT l.*, s.name AS tariff_name, s.country_code, s.country_scope, s.tariff_basis, s.pallet_type_code, s.pallet_type_name, s.loading_equipment_code, s.loading_equipment_name, s.pallet_height_cm, s.max_weight_from_kg, s.max_weight_to_kg, s.max_weight_kg, z.zone_name, z.zone_number, z.description AS zone_description, z.sort_order AS zone_sort_order, r.row_label, r.sort_order AS row_sort_order FROM offer_freight_tariff_lines l LEFT JOIN freight_tariff_sets s ON s.id=l.tariff_set_id LEFT JOIN freight_tariff_zones z ON z.id=l.zone_id LEFT JOIN freight_tariff_price_rows r ON r.id=l.price_row_id WHERE l.offer_id=? ORDER BY l.sort_order,l.id');
            $fl->execute([$offerId]); $freight = $fl->fetchAll();
            foreach ($blocks as $b) {
                if (!App\Services\OfferBlockEditorRegistry::isFreightMatrix($b)) continue;
                $data = App\Services\OfferBlockDataService::effectiveInstanceData($b);
                $rowsFb = App\Services\OfferFreightPdfDataService::rowsForBlock($freight, $b, $data, $offerId);
                $out[$offerId][(int)$b['id']] = $rowsFb;
                $offerRow = $pdo->query('SELECT * FROM offers WHERE id='.(int)$offerId)->fetch();
                $kind = App\Services\OfferPdfTemplateLayout::kindForOffer($pdo, $offerRow);
                $prepared = App\Services\OfferFreightPdfDataService::prepare($rowsFb, (int)$b['id'], $data, $offerId);
                $GLOBALS['freight_html'][$offerId][(int)$b['id']] = App\Views\OfferFreightPdfRenderer::html($prepared, $kind, App\Services\FreightMatrixPdfSpacingTiers::parse('[{"from_rows":15,"padding_mm":0.5},{"from_rows":20,"padding_mm":0.35}]'));
                $GLOBALS['freight_html'][$offerId]['prep'.(int)$b['id']] = json_encode($prepared, JSON_UNESCAPED_UNICODE);
            }
        }
        return $out;
    };
    // Kopierprobe: echter OfferFreightCloneService je Angebot, Transaktion wird immer zurückgerollt.
    $cloneProbe = function() use ($pdo, $offers): array {
        $res = [];
        foreach ($offers as $offerId) {
            $ids = array_map('intval', $pdo->query('SELECT id FROM offer_block_instances WHERE offer_id='.(int)$offerId)->fetchAll(PDO::FETCH_COLUMN));
            $map = array_combine($ids, $ids);
            $pdo->beginTransaction();
            try {
                App\Services\OfferFreightCloneService::copy($pdo, $offerId, 900000 + $offerId, $map, 1);
                $cells = (int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_cells c JOIN offer_freight_matrices m ON m.id=c.offer_matrix_id WHERE m.offer_id='.(900000+$offerId))->fetchColumn();
                $bad = (int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_cells c JOIN offer_freight_matrices m ON m.id=c.offer_matrix_id LEFT JOIN offer_freight_matrix_rows r ON r.id=c.offer_matrix_row_id AND r.offer_matrix_id=c.offer_matrix_id WHERE m.offer_id='.(900000+$offerId).' AND r.id IS NULL')->fetchColumn();
                $res[$offerId] = 'ok cells='.$cells.' orphan='.$bad;
            } catch (Throwable $e) { $res[$offerId] = 'FEHLER: '.$e->getMessage(); }
            finally { $pdo->rollBack(); }
        }
        return $res;
    };
    $GLOBALS['clone_before'] = $cloneProbe();
    $before = $snapshot();
    file_put_contents($outDir.'/html_before.json', json_encode($GLOBALS['freight_html'], JSON_UNESCAPED_UNICODE));
    $GLOBALS['freight_html'] = [];
    $orphanSql = 'SELECT COUNT(*) FROM offer_freight_matrix_cells c LEFT JOIN offer_freight_matrix_rows cur ON cur.id=c.offer_matrix_row_id AND cur.offer_matrix_id=c.offer_matrix_id WHERE c.offer_matrix_row_id>0 AND cur.id IS NULL';
    $orphansBefore = (int)$pdo->query($orphanSql)->fetchColumn();
    $cellsBefore = $pdo->query('SELECT id,offer_matrix_id,source_zone_id,source_offer_line_id,zone_no,zone_label,price,currency,created_at,updated_at FROM offer_freight_matrix_cells ORDER BY id')->fetchAll();
    $sql = file_get_contents($migration);
    $t0 = microtime(true);
    foreach (App\Database\MigrationRunner::splitStatements($sql) as $stmt) { $pdo->exec($stmt); }
    $runMs = round((microtime(true)-$t0)*1000, 1);
    $orphansAfter = (int)$pdo->query($orphanSql)->fetchColumn();
    $cellsAfter = $pdo->query('SELECT id,offer_matrix_id,source_zone_id,source_offer_line_id,zone_no,zone_label,price,currency,created_at,updated_at FROM offer_freight_matrix_cells ORDER BY id')->fetchAll();
    // Wiederholung
    $affected2 = 0;
    foreach (App\Database\MigrationRunner::splitStatements($sql) as $stmt) { $r = $pdo->exec($stmt); if (stripos(ltrim($stmt), 'UPDATE') === 0) $affected2 = (int)$r; }
    $after = $snapshot();
    file_put_contents($outDir.'/clone_probe.json', json_encode(['before'=>$GLOBALS['clone_before'], 'after'=>$cloneProbe()], JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
    file_put_contents($outDir.'/html_after.json', json_encode($GLOBALS['freight_html'], JSON_UNESCAPED_UNICODE));
    file_put_contents($outDir.'/before.json', json_encode($before, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
    file_put_contents($outDir.'/after.json', json_encode($after, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
    echo json_encode(['db'=>$db,'orphans_before'=>$orphansBefore,'orphans_after'=>$orphansAfter,'other_cell_columns_unchanged'=>$cellsBefore===$cellsAfter,'rerun_affected'=>$affected2,'migration_ms'=>$runMs], JSON_PRETTY_PRINT), "\n";
} finally {
    $admin->exec('DROP DATABASE IF EXISTS `'.$db.'`');
}
