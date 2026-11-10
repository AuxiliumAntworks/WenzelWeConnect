<?php
declare(strict_types=1);
// Nutzerauftrag 09.11.2026: copy zone model PLZ into the tariff set of one offer matrix (OfferFreightZonePlzSync).
namespace App\Core { final class Audit { public static array $events = []; public static function log(string $event, ?int $user = null, ?string $type = null, ?string $id = null, ?array $data = null): void { self::$events[] = [$event, $user, $type, $id, $data]; } } }
namespace {
spl_autoload_register(static function (string $class): void { if (str_starts_with($class, 'App\\')) { $f = __DIR__.'/../app/'.str_replace('\\', '/', substr($class, 4)).'.php'; if (is_file($f)) require $f; } });
require __DIR__.'/support/offer_freight_zone_sync_fixture.php';
use App\Services\OfferFreightZonePlzSync as Sync;
function syncCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$snapshot = static fn(PDO $pdo, string $table): array => $pdo->query('SELECT * FROM '.$table.' ORDER BY id')->fetchAll();

$pdo = offer_freight_zone_sync_fixture();
$preview = Sync::preview($pdo, 658, 9021, 51, 23);
$status = array_column($preview['rows'], 'status', 'zone_number');
syncCheck($status === [1=>'change',2=>'same',3=>'same',4=>'same',5=>'same',6=>'same',7=>'no_model_zone'], 'Statuses wrong: '.json_encode($status));
syncCheck($preview['changes'] === 1 && $preview['blockers'] === [] && $preview['extra_model_zones'] === [], 'Preview wrong');
syncCheck(Sync::labels($preview['rows'][0]['current_ranges']) === '8000-8099' && Sync::labels($preview['rows'][0]['model_ranges']) === '8010-8055', 'Labels wrong');

// Not a sysadmin / inactive sysadmin: nothing written.
$before = $snapshot($pdo, 'freight_tariff_zone_plz_ranges');
foreach ([2, 3] as $actor) {
    $r = Sync::apply($pdo, $actor, 658, 9021, 51, $preview['revision']);
    syncCheck(!$r['ok'] && $snapshot($pdo, 'freight_tariff_zone_plz_ranges') === $before, 'Non-sysadmin '.$actor.' could sync');
}
// Stale revision.
syncCheck(!Sync::apply($pdo, 1, 658, 9021, 51, 'old')['ok'] && $snapshot($pdo, 'freight_tariff_zone_plz_ranges') === $before, 'Stale revision accepted');

// Success: only zone 1 replaced, other zones/prices/matrix untouched, audit event written.
$prices = $snapshot($pdo, 'offer_freight_tariff_lines'); $zones = $snapshot($pdo, 'freight_tariff_zones');
$ok = Sync::apply($pdo, 1, 658, 9021, 51, $preview['revision']);
syncCheck($ok['ok'] && $ok['changed'] === 1, 'Sync failed: '.$ok['message']);
$zone1 = $pdo->query('SELECT country_code,plz_from,plz_to,label FROM freight_tariff_zone_plz_ranges WHERE zone_id=322')->fetchAll();
syncCheck($zone1 === [['country_code'=>'AT','plz_from'=>'8010','plz_to'=>'8055','label'=>'PLZ 8010-8055']], 'Zone 1 not replaced: '.json_encode($zone1));
$other = static fn(array $rows): array => array_values(array_filter($rows, static fn(array $r): bool => (int)$r['zone_id'] !== 322));
syncCheck($other($snapshot($pdo, 'freight_tariff_zone_plz_ranges')) === $other($before), 'Other zones changed');
syncCheck($snapshot($pdo, 'offer_freight_tariff_lines') === $prices && $snapshot($pdo, 'freight_tariff_zones') === $zones, 'Prices or zones changed');
syncCheck(\App\Core\Audit::$events[0][0] === 'offer.freight_zone_plz_synced' && \App\Core\Audit::$events[0][4]['zones'] === [1], 'Audit missing');
syncCheck(Sync::preview($pdo, 658, 9021, 51, 23)['changes'] === 0, 'Still different after sync');
syncCheck(!Sync::apply($pdo, 1, 658, 9021, 51, Sync::preview($pdo, 658, 9021, 51, 23)['revision'])['ok'], 'No-change sync must be refused');

// Blockers: locked/sent offer, set shared with another offer, set not linked to the block.
$pdo = offer_freight_zone_sync_fixture();
$pdo->exec("UPDATE offers SET status='sent' WHERE id=658");
$p = Sync::preview($pdo, 658, 9021, 51, 23);
syncCheck($p['blockers'] && str_contains($p['blockers'][0], 'nicht mehr offen') && !Sync::apply($pdo, 1, 658, 9021, 51, $p['revision'])['ok'], 'Locked offer not blocked');
$pdo = offer_freight_zone_sync_fixture();
$pdo->exec("UPDATE offers SET sent_at='2026-11-01 10:00:00' WHERE id=658");
syncCheck((bool)Sync::preview($pdo, 658, 9021, 51, 23)['blockers'], 'Sent (draft status) offer not blocked');
$pdo = offer_freight_zone_sync_fixture();
$pdo->exec('INSERT INTO offer_freight_tariff_lines (offer_id,block_instance_id,tariff_set_id,zone_id,net_price) VALUES (700,9500,51,322,1)');
$p = Sync::preview($pdo, 658, 9021, 51, 23);
syncCheck($p['blockers'] && str_contains(implode(' ', $p['blockers']), 'AN-700') && !Sync::apply($pdo, 1, 658, 9021, 51, $p['revision'])['ok'], 'Shared set not blocked');
$pdo = offer_freight_zone_sync_fixture();
$p = Sync::preview($pdo, 700, 9500, 51, 23);
syncCheck($p['blockers'] && !Sync::apply($pdo, 1, 700, 9500, 51, $p['revision'])['ok'], 'Foreign block accepted');
// Model zone without PLZ is never copied (would empty the matrix PLZ).
$pdo = offer_freight_zone_sync_fixture();
$pdo->exec('DELETE FROM freight_zone_model_plz_ranges WHERE zone_id=118');
syncCheck(array_column(Sync::preview($pdo, 658, 9021, 51, 23)['rows'], 'status', 'zone_number')[2] === 'model_empty', 'Empty model zone must not be copied');
syncCheck(!$pdo->inTransaction(), 'Transaction left open');
echo "PASS offer freight zone PLZ sync: comparison statuses, sysadmin/inactive/stale rejection, only differing zones replaced, prices/zones untouched, audit, locked/sent/shared/foreign blockers, empty model zone kept.\n";
}
