<?php
declare(strict_types=1);
/* Browsergerüst für die erweiterte Intermodal-Relation (05.11.2026): synthetische SQLite-Daten,
   echte Views/Assets inkl. Editor.js, Variablenauswahl und Länderauswahl. Modi: form [neutral|legacy], save. */
require __DIR__.'/../../app/bootstrap.php';
require_once __DIR__.'/settings_reader_stub.php';
if (!function_exists('selected')) { function selected(mixed $a,mixed $b): string { return (string)$a===(string)$b ? ' selected' : ''; } }
if (!function_exists('offer_setting_value')) { function offer_setting_value(string $key,mixed $default=null): mixed { return $default; } }

$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$pdo->exec('CREATE TABLE offer_intermodal_terminals(id INTEGER PRIMARY KEY,name TEXT,street TEXT,zip TEXT,city TEXT,country_code TEXT,is_active INTEGER)');
$pdo->exec("INSERT INTO offer_intermodal_terminals VALUES(1,'Terminal Wels','Terminalstraße 1','4600','Wels','AT',1),(2,'Terminal Duisburg (DeCeTe) mit sehr langer Bezeichnung','Hafen 2','47119','Duisburg','DE',1)");
$pdo->exec('CREATE TABLE freight_pallet_types(id INTEGER PRIMARY KEY,code TEXT,name TEXT,short_label TEXT,description TEXT,category_codes_json TEXT,is_active INTEGER,sort_order INTEGER)');
$pdo->exec("INSERT INTO freight_pallet_types(code,name,short_label,description,category_codes_json,is_active,sort_order) VALUES ('IM_SATTEL','Sattelauflieger kranbar','','','[\"rail_intermodal\"]',1,10),('IM_C45','Container 45 Fuß High Cube','','','[\"rail_intermodal\"]',1,20)");
$pdo->exec("CREATE TABLE offer_intermodal_included_services(id INTEGER PRIMARY KEY AUTOINCREMENT,label TEXT NOT NULL,default_quantity TEXT NOT NULL DEFAULT '',is_default INTEGER NOT NULL DEFAULT 0,is_active INTEGER NOT NULL DEFAULT 1,sort_order INTEGER NOT NULL DEFAULT 100,created_by INTEGER,updated_by INTEGER,created_at TEXT,updated_at TEXT)");
App\Services\IntermodalIncludedServiceCatalog::save($pdo,[['label'=>'Kranhub','default_quantity'=>'2','is_default'=>'1'],['label'=>'Schienenfracht','is_default'=>'1'],['label'=>'Zwischenlagerung im Terminal (max. 48 Stunden)','default_quantity'=>'1']],1);

$terminals=App\Services\IntermodalQuickEntryService::terminals($pdo);
$equipment=App\Services\LoadEquipmentCatalogService::optionsForCategory($pdo,'rail_intermodal');
$catalog=App\Services\IntermodalIncludedServiceCatalog::rows($pdo);
$data=App\Services\IntermodalOfferService::effectiveData([]);
$mode=$argv[1] ?? 'form';

if ($mode==='save') {
    parse_str(stream_get_contents(STDIN),$post);
    try {
        $saved=(new App\Services\IntermodalBlockService())->saveData($pdo,$data,$post);
        echo json_encode(['data'=>$saved,'pdf'=>App\Services\IntermodalRenderer::pdfHtml($saved,static fn(string $text): string => '<p>'.e(str_replace('{offer.number}','AN-TEST-1',editorjs_plain_text($text))).'</p>')],JSON_THROW_ON_ERROR);
    } catch (DomainException $error) { echo json_encode(['error'=>$error->getMessage()],JSON_THROW_ON_ERROR); }
    exit;
}
if (($argv[2] ?? '')==='neutral') { $data['variant']='neutral'; }
// „three“ (27.11.2026): drei gespeicherte Relationen für Öffnen/Springen nach dem Speichern; „three-error“ mit Speicherfehler Relation 2.
if (in_array($argv[2] ?? '',['three','three-error'],true)) {
    $data['entry_mode']='ftl_terminals';
    $data['ftl_relations']=array_map(static fn(int $n): array => ['quantity'=>'1','load_equipment_code'=>'IM_SATTEL','load_equipment_label'=>'Sattelauflieger kranbar','from_terminal_id'=>'1','to_terminal_id'=>'2',
        'from_terminal'=>App\Services\IntermodalOfferService::stationFromTerminal($terminals[0],'road_to_rail'),'to_terminal'=>App\Services\IntermodalOfferService::stationFromTerminal($terminals[1],'rail_to_road'),
        'prices'=>[['weight'=>'Relation '.$n,'fixed_slot'=>'0','load_state'=>'na','price'=>(string)(100*$n)]],'sender_stops'=>[],'recipient_stops'=>[]],[1,2,3]);
}
$serverError=match ($argv[2] ?? '') { 'legacy-error'=>'Relation 1: Bitte ein Lademittel auswählen.', 'three-error'=>'Relation 2: Bitte einen gültigen Preis angeben (z. B. 1.250,00).', default=>'' };
if (in_array($argv[2] ?? '',['legacy','legacy-error'],true)) {
    $data['entry_mode']='ftl_terminals';
    $data['ftl_relations']=[[ 'quantity'=>'2','trailer'=>'Megatrailer Bestand','price'=>'1.250,50','loading_type'=>'side','adr'=>'0','b2c'=>'0','aviso'=>'1','pallet_exchange'=>'0','from_terminal_id'=>'1','to_terminal_id'=>'2',
        'from_terminal'=>App\Services\IntermodalOfferService::stationFromTerminal($terminals[1],'road_to_rail'),'to_terminal'=>App\Services\IntermodalOfferService::stationFromTerminal($terminals[0],'rail_to_road'),
        'sender_stops'=>[['name'=>'Werk Linz','city'=>'Linz','country'=>'AT']],'recipient_stops'=>[] ]];
}
// Optional (3. Argument „defaults“): Vorbelegung Ladungssicherung/Besonderheiten aus den Bausteineinstellungen.
// „empty-defaults“: in den Bausteineinstellungen leer gespeicherter Editor.
$relationDefaults=match ($argv[3] ?? '') {
    'defaults'=>['load_securing'=>json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Vorgabe LS aus Baustein']]]],JSON_THROW_ON_ERROR),
        'special_notes'=>json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Vorgabe BS aus Baustein']]]],JSON_THROW_ON_ERROR)],
    'empty-defaults'=>['load_securing'=>'{"time":1,"blocks":[],"version":"2.31.6"}'],
    default=>[],
};
$v=static fn(string $file): string => substr(hash_file('sha256',__DIR__.'/../../public/'.$file) ?: '',0,12);
?><!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Intermodal-Relation</title>
<link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css?v=<?= $v('assets/admin/admin-pro.css') ?>"><link rel="stylesheet" href="/assets/admin/editor-variables.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css?v=<?= $v('assets/design-system/wc-design-system.css') ?>">
<script src="/assets/admin/editor-variables.js"></script><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script>
<script src="/vendor/editorjs/editorjs.umd.js"></script><script src="/vendor/editorjs/header.umd.js"></script><script src="/vendor/editorjs/list.umd.js"></script><script src="/assets/admin/country-select.js"></script><script src="/assets/admin/editorjs-init.js?v=<?= $v('assets/admin/editorjs-init.js') ?>"></script>
<style>body{padding:20px;margin:0}main{max-width:1250px;margin:auto}</style></head><body class="wc-design-system"><main class="w-container">
<form method="post" action="/save" id="block-edit-form"><div class="uk-grid-small" uk-grid>
<?php if ($serverError!==''): ?><div class="uk-width-1-1"><div class="uk-alert-danger" role="alert" data-intermodal-error><?= e($serverError) ?></div></div><?php endif; ?>
<?= App\Services\IntermodalRenderer::formHtml($data,[],['AT'=>'Österreich','DE'=>'Deutschland'],[],[],'',$terminals,1,$equipment,$catalog,$relationDefaults) ?>
</div><button class="uk-button w-primary uk-margin-top" type="submit">Baustein speichern</button></form></main></body></html>
