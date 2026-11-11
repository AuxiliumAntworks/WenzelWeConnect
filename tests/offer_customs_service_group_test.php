<?php
declare(strict_types=1);
// Nutzerauftrag 10.11.2026: Zollbaustein je Leistungsgruppe und Prüfpunkt-Aktionen im Leistungsgruppenmodus.
require dirname(__DIR__).'/app/bootstrap.php';
if (!function_exists('csrf_field')) { function csrf_field(): string { return '<input type="hidden" name="_csrf" value="test">'; } }

use App\Services\OfferCustomsGroupCheck;
use App\Services\OfferValidationService;
use App\Views\OfferValidationGroupAction;

function ctAssert(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FEHLER: $message\n"); exit(1); } }

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec('CREATE TABLE freight_countries(country_code TEXT, name TEXT, is_eu INT)');
$pdo->exec("INSERT INTO freight_countries VALUES('AT','Österreich',1),('DE','Deutschland',1),('NO','Norwegen',0),('CH','Schweiz',0)");

$dest = static fn(int $id, int $group, string $from, string $to): array => ['id'=>$id,'is_enabled'=>1,'service_group_id'=>$group,'group_code'=>'destinationen','block_code'=>'route.destinations',
    'data_json'=>json_encode(['destinations'=>['pickup'=>['country'=>$from],'delivery'=>['country'=>$to]]])];
$group = static fn(int $id, string $kind, string $title): array => ['id'=>$id,'is_enabled'=>1,'service_group_kind'=>$kind,'title'=>$title,'block_code'=>'logistics.services','group_code'=>'logistics_container','service_group_id'=>0];
$customs = static fn(int $id, int $group): array => ['id'=>$id,'is_enabled'=>1,'service_group_id'=>$group,'group_code'=>'customs','block_code'=>'customs.services'];

// 1) Gruppe A mit NO ohne Zoll, Gruppe B nur EU, Gruppe C mit NO und eigenem Zoll.
$blocks = [$group(1,'ftl','Komplettladung Skandinavien'), $dest(2,1,'AT','NO'), $group(3,'piece_goods','Stückgut'), $dest(4,3,'AT','DE'),
    $group(5,'ltl','Teilladung Norwegen'), $dest(6,5,'DE','NO'), $customs(7,5)];
$r = OfferCustomsGroupCheck::analyze($pdo, $blocks, ['NO']);
ctAssert($r['grouped'] === true, 'Leistungsgruppenmodus nicht erkannt.');
ctAssert(isset($r['groups'][1]) && $r['groups'][1]['countries'] === ['NO'] && $r['groups'][1]['has_customs'] === false, 'Gruppe ohne Zoll nicht erkannt.');
ctAssert(!isset($r['groups'][3]), 'Reine EU-Gruppe fälschlich zollpflichtig.');
ctAssert(isset($r['groups'][5]) && $r['groups'][5]['has_customs'] === true, 'Zoll in eigener Gruppe nicht erkannt.');
ctAssert($r['ungrouped'] === [] && $r['any_customs'] === true, 'Land fälschlich ohne Gruppenbezug.');
ctAssert($r['groups'][1]['title'] === 'Komplettladung Skandinavien', 'Gruppentitel falsch.');

// 2) Zoll einer anderen Gruppe deckt Gruppe A nicht ab; beide Gruppen fehlen, wenn kein Zoll vorhanden.
$r = OfferCustomsGroupCheck::analyze($pdo, array_slice($blocks, 0, 6), ['NO']);
ctAssert($r['groups'][1]['has_customs'] === false && $r['groups'][5]['has_customs'] === false && $r['any_customs'] === false, 'Fehlende Zollbausteine je Gruppe nicht erkannt.');

// 3) Nicht-EU-Land nur aus Angebotsorten (CH) bleibt angebotsweit.
$r = OfferCustomsGroupCheck::analyze($pdo, $blocks, ['NO','CH']);
ctAssert($r['ungrouped'] === ['CH'], 'Land ohne Gruppenbezug nicht angebotsweit geführt.');

// 4) Ohne Leistungsgruppen bleibt der bisherige angebotsweite Weg.
$r = OfferCustomsGroupCheck::analyze($pdo, [['id'=>2,'is_enabled'=>1,'group_code'=>'destinationen','block_code'=>'route.destinations','data_json'=>$blocks[1]['data_json']]], ['NO']);
ctAssert($r['grouped'] === false, 'Bestandsangebot ohne Gruppen fälschlich im Gruppenmodus.');

// 5) Deaktivierte Bausteine zählen nicht.
$r = OfferCustomsGroupCheck::analyze($pdo, [$group(1,'ftl','A'), $dest(2,1,'AT','NO'), ['is_enabled'=>0] + $customs(7,1)], ['NO']);
ctAssert($r['groups'][1]['has_customs'] === false, 'Deaktivierter Zollbaustein zählt.');

// 6) Prüfpunkt-Aktion im Leistungsgruppenmodus.
$ui = ['canEdit'=>true,'revision'=>str_repeat('a',64),'targets'=>[$group(1,'ftl','Komplettladung Skandinavien'), $group(3,'piece_goods','Stückgut'), $group(5,'warehouse','Lager')]];
$zoll = [['id'=>43,'name'=>'Zoll','requires_service_group'=>true,'service_group_kinds_allowed'=>[]]];
$html = OfferValidationGroupAction::render(['title'=>'Zollbaustein fehlt: X','target_group_id'=>1], $zoll, 9, $ui, '<input type="hidden" name="tenant_context" value="c">', '/system/offers/service-groups?offer_id=9');
ctAssert(str_contains($html, 'action="/system/offers/service-groups"') && str_contains($html, 'name="action" value="load_block"'), 'Falscher Schreibweg.');
ctAssert(str_contains($html, '<input type="hidden" name="group_id" value="1">') && !str_contains($html, '<select'), 'Vorgegebene Gruppe nicht direkt verwendet.');
ctAssert(str_contains($html, 'name="revision" value="'.str_repeat('a',64).'"') && str_contains($html, 'name="tenant_context"') && str_contains($html, 'name="block_id" value="43"'), 'Version, Mandantenbezug oder Baustein fehlt.');
$html = OfferValidationGroupAction::render(['title'=>'Zollbaustein fehlt'], $zoll, 9, $ui, '', '/x');
ctAssert(substr_count($html, '<option value="') === 4 && str_contains($html, 'name="group_id" required'), 'Auswahl aller zulässigen Gruppen fehlt.');
$lager = [['id'=>50,'name'=>'LVS','requires_service_group'=>true,'service_group_kinds_allowed'=>['warehouse']]];
$html = OfferValidationGroupAction::render(['title'=>'Pflichtkategorie fehlt'], $lager, 9, $ui, '', '/x');
ctAssert(str_contains($html, '<input type="hidden" name="group_id" value="5">'), 'Einzige zulässige Gruppe nicht direkt verwendet.');
$html = OfferValidationGroupAction::render(['title'=>'Kontakt'], [['id'=>60,'name'=>'Kontakt','requires_service_group'=>false]], 9, $ui, '', '/x');
ctAssert(!str_contains($html, 'name="group_id"') && str_contains($html, 'Baustein hinzufügen'), 'Angebotsweiter Baustein verlangt Gruppe.');
$html = OfferValidationGroupAction::render(['title'=>'See'], [['id'=>70,'name'=>'See','requires_service_group'=>true,'service_group_kinds_allowed'=>['sea']]], 9, $ui, '', '/system/offers/service-groups?offer_id=9');
ctAssert(str_contains($html, 'Leistungsgruppe anlegen') && !str_contains($html, '<form'), 'Fehlende Zielgruppe nicht behandelt.');

// 7) Kandidaten tragen Gruppenpflicht und Leistungsarten.
$pdo->exec('CREATE TABLE offer_blocks(id INT, code TEXT, name TEXT, block_type TEXT, default_title TEXT, default_display_number TEXT, is_repeatable INT, is_active INT, group_code TEXT, sort_order INT, sector_code TEXT, config_json TEXT, service_group_kinds TEXT)');
$pdo->exec("INSERT INTO offer_blocks VALUES(43,'customs.services','Zoll','','','',1,1,'customs',1,'general','{}',NULL),(44,'wenzel.contact_group','Kontakt','','','',0,1,'contact_group',1,'basis','{}',NULL)");
$c = OfferValidationService::groupCandidateBlocks($pdo, 'customs');
ctAssert(($c[0]['requires_service_group'] ?? null) === true && ($c[0]['service_group_kinds_allowed'] ?? null) === [], 'Zoll-Kandidat ohne Gruppenangaben.');
$c = OfferValidationService::groupCandidateBlocks($pdo, 'contact_group');
ctAssert(($c[0]['requires_service_group'] ?? null) === false, 'Kontakt-Kandidat fälschlich gruppenpflichtig.');

// 8) Migration: nur customs.services, wiederholbar.
$sql = file_get_contents(dirname(__DIR__).'/_database/migrations/497_customs_block_repeatable.sql');
ctAssert(str_contains($sql, "WHERE code='customs.services'") && str_contains($sql, 'is_repeatable=1') && !preg_match('/\b(DELETE|DROP|ALTER)\b/i', $sql), 'Migration nicht eng begrenzt.');

echo "OK offer_customs_service_group_test\n";
