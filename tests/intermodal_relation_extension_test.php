<?php
declare(strict_types=1);
/*
 * Intermodal-Baustein, Erweiterung vom 05.11.2026: Variante Direkt/Neutral, Lademittel aus dem
 * Katalog (Kategorie Intermodal), Preisvarianten mit/ohne Fixplatz × beladen/unbeladen/k. A.,
 * vice versa, ADR mit Zuschlag (% vom Relationspreis oder € je Lademittel, Anzeige wählbar),
 * Fixplätze Mo–Fr, enthaltene Leistungen (Katalog + eigene), Ladungssicherung/Besonderheiten
 * (Editor.js mit Variablen), Regellaufzeit. PDF ohne Karte und Transportdiagramm.
 * Synthetische Daten, SQLite, keine Produktivverbindung.
 */
require __DIR__.'/../app/bootstrap.php';
require_once __DIR__.'/support/settings_reader_stub.php';
if (!function_exists('selected')) { function selected(mixed $a,mixed $b): string { return (string)$a===(string)$b ? ' selected' : ''; } }
if (!function_exists('offer_setting_value')) { function offer_setting_value(string $key,mixed $default=null): mixed { return $default; } }

use App\Services\IntermodalBlockService as Block;
use App\Services\IntermodalIncludedServiceCatalog as Catalog;
use App\Services\IntermodalQuickEntryService as Quick;
use App\Services\IntermodalRelationData as Relation;
use App\Services\IntermodalRenderer as Renderer;

function ok(bool $value,string $message): void { if(!$value) throw new RuntimeException('FEHLER: '.$message); }
function denies(callable $action,string $fragment): void {
    try { $action(); } catch (DomainException $error) { ok(str_contains($error->getMessage(),$fragment),'Unerwartete Meldung: '.$error->getMessage()); return; }
    throw new RuntimeException('FEHLER: Prüfung fehlt: '.$fragment);
}

$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$pdo->exec('CREATE TABLE offer_intermodal_terminals(id INTEGER PRIMARY KEY,name TEXT,street TEXT,zip TEXT,city TEXT,country_code TEXT,is_active INTEGER)');
$pdo->exec("INSERT INTO offer_intermodal_terminals VALUES(1,'Terminal Wels','Terminalstraße 1','4600','Wels','AT',1),(2,'Terminal Duisburg','Hafen 2','47119','Duisburg','DE',1)");
$pdo->exec('CREATE TABLE freight_pallet_types(id INTEGER PRIMARY KEY,code TEXT,name TEXT,short_label TEXT,description TEXT,category_codes_json TEXT,is_active INTEGER,sort_order INTEGER,length_cm REAL,width_cm REAL)');
$pdo->exec("INSERT INTO freight_pallet_types(code,name,short_label,description,category_codes_json,is_active,sort_order) VALUES
 ('IM_SATTEL','Sattelauflieger kranbar','','','[\"rail_intermodal\"]',1,10),
 ('IM_C45','Container 45''','','','[\"rail_intermodal\"]',1,20),
 ('EUR_120X80','Europalette','','','[\"general_cargo\"]',1,30),
 ('IM_ALT','Altes Lademittel','','','[\"rail_intermodal\"]',0,40)");
// SQLite-Abbild von Migration 483 (MariaDB-Ausführung siehe intermodal_relation_extension_mariadb-Prüfung im Nachweis).
$pdo->exec("CREATE TABLE offer_intermodal_included_services(id INTEGER PRIMARY KEY AUTOINCREMENT,label TEXT NOT NULL,default_quantity TEXT NOT NULL DEFAULT '',is_default INTEGER NOT NULL DEFAULT 0,is_active INTEGER NOT NULL DEFAULT 1,sort_order INTEGER NOT NULL DEFAULT 100,created_by INTEGER,updated_by INTEGER,created_at TEXT,updated_at TEXT)");

// Katalog „Enthaltene Leistungen“: anlegen, Standardvorbelegung, Ändern, Deaktivieren statt Löschen.
$result=Catalog::save($pdo,[['label'=>'Kranhub','default_quantity'=>'2','is_default'=>'1'],['label'=>'Schienenfracht','default_quantity'=>'','is_default'=>'1'],['label'=>'Zollabfertigung','default_quantity'=>'']],7);
ok($result===['inserted'=>3,'updated'=>0,'deactivated'=>0],'Katalog legt drei Einträge an');
$rows=Catalog::rows($pdo);
ok(array_column($rows,'label')===['Kranhub','Schienenfracht','Zollabfertigung'],'Katalogreihenfolge');
ok(Catalog::defaults($rows)===[['source_id'=>(string)$rows[0]['id'],'quantity'=>'2','text'=>'Kranhub'],['source_id'=>(string)$rows[1]['id'],'quantity'=>'','text'=>'Schienenfracht']],'Standardvorbelegung nur aus markierten Einträgen');
$result=Catalog::save($pdo,[['id'=>$rows[0]['id'],'label'=>'Kranhub','default_quantity'=>'2','is_default'=>'1'],['id'=>$rows[1]['id'],'label'=>'Schienenfracht (Hauptlauf)','default_quantity'=>'','is_default'=>'1']],7);
ok($result===['inserted'=>0,'updated'=>2,'deactivated'=>1],'Entfernter Eintrag wird deaktiviert');
ok(count(Catalog::rows($pdo))===2 && count(Catalog::rows($pdo,false))===3,'Deaktivierter Eintrag bleibt erhalten');
denies(fn()=>Catalog::save($pdo,[['label'=>'','default_quantity'=>'3']],7),'Bezeichnung');
denies(fn()=>Catalog::save($pdo,[['id'=>999,'label'=>'Fremd']],7),'neu laden');
ok(count(Catalog::rows($pdo))===2,'Fehlgeschlagenes Speichern ändert den Katalog nicht');
$catalog=Catalog::rows($pdo);
$equipment=App\Services\LoadEquipmentCatalogService::optionsForCategory($pdo,'rail_intermodal');
ok(array_column($equipment,'code')===['IM_SATTEL','IM_C45'],'Nur aktive Lademittel der Kategorie Intermodal');

// Formular: neue Relation mit Vorbelegung, Vorlage für weitere Relationen, Variantenwahl.
$terminals=Quick::terminals($pdo);
$empty=App\Services\IntermodalOfferService::effectiveData([]);
$form=Renderer::formHtml($empty,[],[],[],[],'',$terminals,5,$equipment,$catalog);
ok(substr_count($form,'name="intermodal_variant"')===2 && str_contains($form,'value="direct" checked'),'Variante Direkt ist für neue Bausteine vorausgewählt');
ok(str_contains($form,'js-spot-ftl-relation-template') && str_contains($form,'__FTL_INDEX__') && str_contains($form,'__UID__'),'Vorlage für weitere Relationen vorhanden');
ok(str_contains($form,'value="Kranhub"') && str_contains($form,'value="Schienenfracht (Hauptlauf)"'),'Neue Relation enthält die Standardleistungen');
ok(str_contains($form,'>Sattelauflieger kranbar<') && !str_contains($form,'>Europalette<'),'Lademittelauswahl auf Intermodal begrenzt');
ok(!str_contains($form,'name="spot_request_ftl_relations[0][trailer]" value="Standard-Planentrailer"'),'Kein Trailer-Freitext mehr für neue Relationen');
ok(str_contains($form,'data-editor-variables=') && substr_count($form,'data-intermodal-editor')>=4,'Ladungssicherung/Besonderheiten mit Editor und Variablenauswahl');
ok(str_contains($form,'intermodal-relations.js?v=') && str_contains($form,'intermodal-relations.css?v='),'Assets mit Inhaltsversion');
ok(!str_contains($form,'style="display:none"'),'Relationsbereich ist sichtbar');

// Bestand: Trailer-Freitext und einzelner Positionspreis werden angezeigt und beim Speichern übernommen.
$legacy=['entry_mode'=>'ftl_terminals','ftl_relations'=>[[
    'quantity'=>'2','trailer'=>'Megatrailer','price'=>'1.250,50','loading_type'=>'side','adr'=>'0','b2c'=>'0','aviso'=>'1','pallet_exchange'=>'0',
    'from_terminal_id'=>'1','to_terminal_id'=>'2','sender_stops'=>[['name'=>'Werk','city'=>'Linz','country'=>'AT']],'recipient_stops'=>[],
    'from_terminal'=>App\Services\IntermodalOfferService::stationFromTerminal($terminals[1],'road_to_rail'),
    'to_terminal'=>App\Services\IntermodalOfferService::stationFromTerminal($terminals[0],'rail_to_road'),
]]];
$legacyView=Relation::view($legacy['ftl_relations'][0]);
ok($legacyView['prices']===[['fixed_slot'=>'0','load_state'=>'na','price'=>'1.250,50']] && $legacyView['load_equipment_label']==='Megatrailer' && $legacyView['legacy_trailer']==='Megatrailer','Bestandsabbildung beim Lesen');
$legacyForm=Renderer::formHtml($legacy,[],[],[],[],'',$terminals,5,$equipment,$catalog);
ok(str_contains($legacyForm,'Bisher gespeichert: Megatrailer') && str_contains($legacyForm,'value="1.250,50"'),'Bestandswerte im Formular sichtbar');
ok(!str_contains(substr($legacyForm,0,strpos($legacyForm,'js-spot-ftl-relation-template')),'value="Kranhub"'),'Bestehende Relationen erhalten keine nachträgliche Standardvorbelegung');
$legacyPdf=Renderer::pdfHtml($legacy);
ok(str_contains($legacyPdf,'Megatrailer') && str_contains($legacyPdf,'€ 1.250,50') && str_contains($legacyPdf,'Terminal Wels → Terminal Duisburg'),'Bestandsrelation im PDF unverändert lesbar');

// Ein vor der Umstellung geöffnetes Formular (nur price/trailer) bleibt speicherbar.
$oldPost=['intermodal_ftl_quick_present'=>'1','spot_request_ftl_relations'=>[[ 'quantity'=>'2','trailer'=>'Megatrailer','price'=>'1.250,50','loading_type'=>'side','from_terminal_id'=>'2','to_terminal_id'=>'1','sender_stops'=>[['name'=>'Werk','city'=>'Linz','country'=>'AT']]]]];
$oldSaved=(new Block())->saveData($pdo,$legacy,$oldPost);
ok($oldSaved['ftl_relations'][0]['prices']===[['fixed_slot'=>'0','load_state'=>'na','price'=>'1.250,50']] && $oldSaved['variant']==='direct','Altes Formular: Preis und Variante bleiben erhalten');

// Speichern der erweiterten Relation.
$relationPost=[
    'quantity'=>'3','load_equipment_code'=>'im_sattel','loading_type'=>'crane','description'=>'Stahlcoils','transit_time'=>'48 Stunden','trailer'=>'',
    'vice_versa'=>'1','adr'=>'1','adr_text'=>'UN 1203','adr_surcharge'=>'12,5','adr_unit'=>'percent','adr_display'=>'total','b2c'=>'0','aviso'=>'1','pallet_exchange'=>'0',
    'from_terminal_id'=>'1','to_terminal_id'=>'2',
    'sender_stops'=>[['name'=>'Werk Linz','street'=>'Werkstraße 1','zip'=>'4020','city'=>'Linz','country'=>'AT']],
    'recipient_stops'=>[['name'=>'Lager Köln','street'=>'Rheinweg 3','zip'=>'50667','city'=>'Köln','country'=>'DE']],
    'prices'=>['1007'=>['fixed_slot'=>'0','load_state'=>'loaded','price'=>'1.000,00'],'1008'=>['fixed_slot'=>'1','load_state'=>'empty','price'=>'800'],'1009'=>['fixed_slot'=>'1','load_state'=>'na','price'=>'']],
    'fixed_slots'=>['mon'=>['export'=>'2','import'=>'1'],'tue'=>['export'=>'2','import'=>'1'],'wed'=>['export'=>'','import'=>''],'thu'=>['export'=>'1','import'=>'0'],'fri'=>['export'=>'3','import'=>'2']],
    'included_services'=>['5'=>['source_id'=>(string)$catalog[0]['id'],'quantity'=>'2','text'=>'Kranhub'],'6'=>['source_id'=>'0','quantity'=>'','text'=>'Gestellung Leerequipment'],'7'=>['source_id'=>'0','quantity'=>'4','text'=>'']],
    'load_securing'=>json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Sicherung nach {offer.number}']]]],JSON_THROW_ON_ERROR),
    'special_notes'=>json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Wochenendzustellung nach Absprache']]]],JSON_THROW_ON_ERROR),
];
$post=['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','spot_request_ftl_relations'=>[$relationPost]];
$saved=(new Block())->saveData($pdo,$empty,$post);
$r=$saved['ftl_relations'][0];
ok($r['load_equipment_code']==='IM_SATTEL' && $r['load_equipment_label']==='Sattelauflieger kranbar','Lademittel mit Bezeichnungs-Snapshot');
ok($r['prices']===[['fixed_slot'=>'0','load_state'=>'loaded','price'=>'1.000,00'],['fixed_slot'=>'1','load_state'=>'empty','price'=>'800']],'Leere Preiszeilen werden verworfen');
ok($r['included_services']===[['source_id'=>(string)$catalog[0]['id'],'quantity'=>'2','text'=>'Kranhub'],['source_id'=>'0','quantity'=>'','text'=>'Gestellung Leerequipment']],'Leistungen als Angebotskopie, leere Zeilen verworfen');
ok($r['fixed_slots']['fri']===['export'=>'3','import'=>'2'] && $r['vice_versa']==='1' && $r['transit_time']==='48 Stunden','Fixplätze, vice versa, Regellaufzeit gespeichert');
ok($r['sender_stops'][0]['city']==='Linz' && $saved['variant']==='direct','Direkt: Vor-/Nachlauf erhalten');
ok($r['price']==='1.000,00' && $r['trailer']==='Sattelauflieger kranbar','Bisherige Felder für einen Rückweg mitgeschrieben');

// Prüfungen beim Speichern.
$with=static function(array $changes) use ($post): array { $copy=$post; $copy['spot_request_ftl_relations'][0]=array_replace($copy['spot_request_ftl_relations'][0],$changes); return $copy; };
denies(fn()=>(new Block())->saveData($pdo,$saved,$with(['load_equipment_code'=>'EUR_120X80'])),'nicht mehr verfügbar');
denies(fn()=>(new Block())->saveData($pdo,$saved,$with(['load_equipment_code'=>'','trailer'=>''])),'Bitte ein Lademittel');
denies(fn()=>(new Block())->saveData($pdo,$saved,$with(['prices'=>[['fixed_slot'=>'0','load_state'=>'na','price'=>'abc']]])),'gültigen Preis');
denies(fn()=>(new Block())->saveData($pdo,$saved,$with(['prices'=>[['fixed_slot'=>'1','load_state'=>'loaded','price'=>'1'],['fixed_slot'=>'1','load_state'=>'loaded','price'=>'2']]])),'nur einmal');
denies(fn()=>(new Block())->saveData($pdo,$saved,$with(['fixed_slots'=>['mon'=>['export'=>'zwei','import'=>'']]])),'ganze Zahl');
denies(fn()=>(new Block())->saveData($pdo,$saved,$with(['adr_surcharge'=>'viel'])),'ADR-Zuschlag');
// Deaktiviertes Lademittel bleibt für bereits gespeicherte Relationen speicherbar.
$pdo->exec("UPDATE freight_pallet_types SET is_active=0 WHERE code='IM_SATTEL'");
$again=(new Block())->saveData($pdo,$saved,$post);
ok($again['ftl_relations'][0]['load_equipment_label']==='Sattelauflieger kranbar','Gespeicherte Lademittelzuordnung bleibt erhalten');
$pdo->exec("UPDATE freight_pallet_types SET is_active=1 WHERE code='IM_SATTEL'");

// ADR-Rechenlogik.
$view=Relation::view($r);
ok(Relation::adrAmount($view,1000.0)===125.0 && Relation::adrSurchargeLabel($view)==='12,5 %','ADR in % vom Relationspreis');
$perUnit=Relation::view(array_replace($r,['adr_surcharge'=>'75','adr_unit'=>'eur_per_unit']));
ok(Relation::adrAmount($perUnit,1000.0)===75.0 && Relation::adrSurchargeLabel($perUnit)==='€ 75,00 je Lademittel','ADR in € je Lademittel');
ok(Relation::adrAmount(Relation::view(array_replace($r,['adr'=>'0'])),1000.0)===null,'Ohne ADR kein Zuschlag');

// PDF (Wenzel-Weg) mit Variablen-Renderer: Endpreis inkl. ADR, Fixplätze, Leistungen, kein Diagramm/Karte.
$calls=0;
$rich=static function(string $text) use (&$calls): string { $calls++; return '<p>'.e(str_replace('{offer.number}','AN-2026-0815',editorjs_plain_text($text))).'</p>'; };
$html=Renderer::pdfHtml($saved,$rich);
foreach (['Relation 01 · Intermodal Direkt','Terminal Wels ⇄ Terminal Duisburg','Werk Linz','Lager Köln','Sattelauflieger kranbar','Kranbeladung','Stahlcoils','48 Stunden','UN 1203',
    'ohne Fixplatz · beladen','€ 1.125,00','inkl. ADR-Zuschlag 12,5 %','mit Fixplatz · unbeladen','€ 900,00','Fixplätze je Werktag','Export (Terminal Wels → Terminal Duisburg)','Import (Terminal Duisburg → Terminal Wels)',
    '2 × Kranhub · Gestellung Leerequipment','Ladungssicherung','Sicherung nach AN-2026-0815','Besonderheiten','Wochenendzustellung nach Absprache','pdf-table-numeric','Gefahrengut (ADR)'] as $text) {
    ok(str_contains($html,$text),'PDF enthält: '.$text);
}
ok($calls===2,'Beide Texte über den Variablen-Renderer');
foreach (['Transportablauf','<svg','Kartendaten','€ 1.000,00','Gesamtpreis'] as $text) { ok(!str_contains($html,$text),'PDF enthält nicht: '.$text); }
$surcharge=Renderer::pdfHtml(array_replace_recursive($saved,['ftl_relations'=>[0=>['adr_display'=>'surcharge']]]));
ok(str_contains($surcharge,'€ 1.000,00') && str_contains($surcharge,'zzgl. ADR-Zuschlag 12,5 %') && str_contains($surcharge,'€ 125,00') && str_contains($surcharge,'€ 100,00'),'ADR als Zuschlagsbetrag je Preis');
$noFixedData=$saved;$noFixedData['ftl_relations'][0]['prices']=[['fixed_slot'=>'0','load_state'=>'na','price'=>'500']];
$noFixed=Renderer::pdfHtml($noFixedData);
ok(!str_contains($noFixed,'Fixplätze je Werktag'),'Fixplatztabelle nur bei Fixplatz-Preis');

// Neutral: Vor- und Nachlauf entfallen im PDF und werden nicht gespeichert, wenn das Formular sie nicht sendet.
$neutralPost=$post;$neutralPost['intermodal_variant']='neutral';unset($neutralPost['spot_request_ftl_relations'][0]['sender_stops'],$neutralPost['spot_request_ftl_relations'][0]['recipient_stops']);
$neutral=(new Block())->saveData($pdo,$saved,$neutralPost);
ok($neutral['variant']==='neutral' && $neutral['ftl_relations'][0]['sender_stops']===[],'Neutral gespeichert, ohne Vor-/Nachlauf');
$neutralHtml=Renderer::pdfHtml($neutral);
ok(str_contains($neutralHtml,'Relation 01 · Intermodal Neutral') && !str_contains($neutralHtml,'Abgang / Abholung') && !str_contains($neutralHtml,'Werk Linz'),'Neutral-PDF ohne Vor-/Nachlauf');
ok(str_contains($neutralHtml,'Sicherung nach {offer.number}') || str_contains($neutralHtml,'Sicherung nach'),'Ohne Renderer bleibt der Text erhalten');
$neutralForm=Renderer::formHtml($neutral,[],[],[],[],'',$terminals,5,$equipment,$catalog);
ok(str_contains($neutralForm,'value="neutral" checked') && str_contains($neutralForm,'data-intermodal-variant="neutral"'),'Formular zeigt gespeicherte Variante');

// Textausgabe.
$plain=Renderer::plain($saved);
ok(str_contains($plain,'Relation 1 (Direkt): Terminal Wels ⇄ Terminal Duisburg') && str_contains($plain,'ohne Fixplatz · beladen: € 1.125,00 (inkl. ADR-Zuschlag 12,5 %)') && str_contains($plain,'Fixplätze Export: Mo 2'),'Textausgabe');

echo "intermodal relation extension tests passed\n";
