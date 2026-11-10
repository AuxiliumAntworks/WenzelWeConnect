<?php
declare(strict_types=1);
// Nutzerauftrag 09.11.2026: zone model zones with PLZ ranges editable/deletable (ZoneModelZoneEditor).
spl_autoload_register(static function (string $class): void { if (str_starts_with($class, 'App\\')) { $f = __DIR__.'/../app/'.str_replace('\\', '/', substr($class, 4)).'.php'; if (is_file($f)) require $f; } });
require __DIR__.'/support/zone_model_fixture.php';
use App\Services\ZoneModelZoneEditor as Editor;
function zoneEditorCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$zoneRow = static fn(PDO $pdo, int $id): array => $pdo->query('SELECT id,zone_number,zone_name,description,sort_order FROM freight_zone_model_zones WHERE id='.$id)->fetch();
$rangeRows = static fn(PDO $pdo, int $id): array => $pdo->query('SELECT id,plz_from,plz_to,label,sort_order FROM freight_zone_model_plz_ranges WHERE zone_id='.$id.' ORDER BY sort_order,id')->fetchAll();
$rev = static fn(PDO $pdo, int $id): string => Editor::revision($zoneRow($pdo, $id), $rangeRows($pdo, $id));

// Edit zone 2: rename, change one range, delete one, add one with automatic label; untouched zones unchanged.
$pdo = zone_model_fixture_pdo();
$before = $pdo->query('SELECT * FROM freight_zone_model_plz_ranges WHERE zone_id<>118 ORDER BY id')->fetchAll();
[$a, $b] = $rangeRows($pdo, 118);
$result = Editor::save($pdo, 23, ['zone_id'=>'118','revision'=>$rev($pdo, 118),'zone_number'=>'2','zone_name'=>'Zone 2 Süd','description'=>'','sort_order'=>'20',
    'ranges'=>['r'.$a['id']=>['id'=>(string)$a['id'],'plz_from'=>'74','plz_to'=>'76','label'=>''],'n0'=>['id'=>'0','plz_from'=>'2000','plz_to'=>'2000','label'=>''],'n1'=>['id'=>'0','plz_from'=>'','plz_to'=>'','label'=>'']],
    'deleted_range_ids'=>[(string)$b['id']]]);
zoneEditorCheck($result['ok'] && $result['zone_id'] === 118, 'Save failed: '.json_encode($result['errors'], JSON_UNESCAPED_UNICODE));
zoneEditorCheck($zoneRow($pdo, 118)['zone_name'] === 'Zone 2 Süd', 'Zone name not saved');
$after = $rangeRows($pdo, 118);
zoneEditorCheck(array_map(static fn($r) => [$r['plz_from'],$r['plz_to'],$r['label'],(int)$r['sort_order']], $after) === [['74','76','PLZ 74-76',10],['2000','2000','PLZ 2000',20]], 'Ranges wrong: '.json_encode($after));
zoneEditorCheck((int)$after[0]['id'] === (int)$a['id'], 'Existing range must be updated in place');
zoneEditorCheck($pdo->query('SELECT * FROM freight_zone_model_plz_ranges WHERE zone_id<>118 ORDER BY id')->fetchAll() === $before, 'Other zones changed');

// Free label is kept.
$r = Editor::save($pdo, 23, ['zone_id'=>'118','revision'=>$rev($pdo, 118),'zone_number'=>'2','zone_name'=>'Zone 2 Süd','sort_order'=>'20','ranges'=>['r'.$a['id']=>['id'=>(string)$a['id'],'plz_from'=>'74','plz_to'=>'76','label'=>'Region Süd']]]);
zoneEditorCheck($r['ok'] && $rangeRows($pdo, 118)[0]['label'] === 'Region Süd', 'Free label lost');
zoneEditorCheck(count($rangeRows($pdo, 118)) === 2, 'Range not listed in submission must stay (parallel addition)');

// Stale revision: rejected, input kept, nothing written.
$stale = Editor::save($pdo, 23, ['zone_id'=>'118','revision'=>'old','zone_number'=>'2','zone_name'=>'Anders','sort_order'=>'20','ranges'=>[]]);
zoneEditorCheck(!$stale['ok'] && isset($stale['errors']['_form']) && $stale['values']['zone_name'] === 'Anders' && $zoneRow($pdo, 118)['zone_name'] === 'Zone 2 Süd', 'Stale revision not rejected');

// Validation: required fields, duplicate number, duplicate range, invalid PLZ, foreign range id.
$v = Editor::save($pdo, 23, ['zone_id'=>'0','zone_number'=>'','zone_name'=>' ','ranges'=>['n0'=>['plz_from'=>'10','plz_to'=>''],'n1'=>['plz_from'=>'<x>','plz_to'=>'1']]]);
zoneEditorCheck(!$v['ok'] && isset($v['errors']['zone_number'], $v['errors']['zone_name'], $v['errors']['ranges.n0.plz_to'], $v['errors']['ranges.n1.plz_from']), 'Field errors missing: '.json_encode($v['errors']));
$d = Editor::save($pdo, 23, ['zone_id'=>'0','zone_number'=>'3','zone_name'=>'Doppelt','ranges'=>[]]);
zoneEditorCheck(!$d['ok'] && isset($d['errors']['zone_number']), 'Duplicate zone number accepted');
$dr = Editor::save($pdo, 23, ['zone_id'=>'0','zone_number'=>'7','zone_name'=>'Neu','ranges'=>['n0'=>['plz_from'=>'10','plz_to'=>'11'],'n1'=>['plz_from'=>'10','plz_to'=>'11']]]);
zoneEditorCheck(!$dr['ok'] && isset($dr['errors']['ranges.n1.plz_from']), 'Duplicate range accepted');
$foreign = (int)$rangeRows($pdo, 117)[0]['id'];
$f = Editor::save($pdo, 23, ['zone_id'=>'118','revision'=>$rev($pdo, 118),'zone_number'=>'2','zone_name'=>'Zone 2 Süd','sort_order'=>'20','ranges'=>['r'.$foreign=>['id'=>(string)$foreign,'plz_from'=>'1','plz_to'=>'2']]]);
zoneEditorCheck(!$f['ok'] && $rangeRows($pdo, 117)[0]['plz_from'] === '8010', 'Range of another zone was changed');
$f2 = Editor::save($pdo, 23, ['zone_id'=>'118','revision'=>$rev($pdo, 118),'zone_number'=>'2','zone_name'=>'Zone 2 Süd','sort_order'=>'20','ranges'=>[],'deleted_range_ids'=>[(string)$foreign]]);
zoneEditorCheck($f2['ok'] && count($rangeRows($pdo, 117)) === 1, 'Delete of foreign range id must be ignored');
$m = Editor::save($pdo, 99, ['zone_id'=>'118','revision'=>'x','zone_number'=>'2','zone_name'=>'X','ranges'=>[]]);
zoneEditorCheck(!$m['ok'] && isset($m['errors']['_form']), 'Missing model accepted');

// New zone with ranges, then delete it with its ranges; other model zones untouched.
$n = Editor::save($pdo, 23, ['zone_id'=>'0','zone_number'=>'7','zone_name'=>'Zone 7','sort_order'=>'70','ranges'=>['n0'=>['plz_from'=>'1010','plz_to'=>'1239','label'=>'']]]);
zoneEditorCheck($n['ok'] && $rangeRows($pdo, $n['zone_id'])[0]['label'] === 'PLZ 1010-1239', 'New zone not created');
zoneEditorCheck(!Editor::delete($pdo, 99, $n['zone_id']), 'Delete across models accepted');
zoneEditorCheck(Editor::delete($pdo, 23, $n['zone_id']), 'Delete failed');
zoneEditorCheck((int)$pdo->query('SELECT COUNT(*) FROM freight_zone_model_plz_ranges WHERE zone_id='.$n['zone_id'])->fetchColumn() === 0 && (int)$pdo->query('SELECT COUNT(*) FROM freight_zone_model_zones WHERE zone_model_id=23')->fetchColumn() === 6, 'Zone delete incomplete');
zoneEditorCheck(!$pdo->inTransaction(), 'Transaction left open');
echo "PASS zone model zone editor: edit/add/delete ranges, automatic and free labels, parallel change, validation, foreign ids, new zone, zone delete.\n";
