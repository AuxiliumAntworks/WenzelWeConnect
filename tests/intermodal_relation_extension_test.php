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
function flat(string $html): string { return trim(preg_replace('/\s+/u',' ',str_replace("\u{00A0}",' ',html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8')))); }
function core(array $prices): array { return array_map(static fn(array $p): array => array_intersect_key($p,array_flip(['weight','fixed_slot','load_state','pallet_exchange','price'])),$prices); }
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
ok(core($legacyView['prices'])===[['weight'=>'','fixed_slot'=>'0','load_state'=>'na','pallet_exchange'=>'na','price'=>'1.250,50']] && $legacyView['load_equipment_label']==='Megatrailer' && $legacyView['legacy_trailer']==='Megatrailer','Bestandsabbildung beim Lesen');
$legacyForm=Renderer::formHtml($legacy,[],[],[],[],'',$terminals,5,$equipment,$catalog);
ok(str_contains($legacyForm,'Bisher gespeichert: Megatrailer') && str_contains($legacyForm,'value="1.250,50"'),'Bestandswerte im Formular sichtbar');
ok(!str_contains(substr($legacyForm,0,strpos($legacyForm,'js-spot-ftl-relation-template')),'value="Kranhub"'),'Bestehende Relationen erhalten keine nachträgliche Standardvorbelegung');
$legacyPdf=Renderer::pdfHtml($legacy);
ok(str_contains($legacyPdf,'Megatrailer') && str_contains($legacyPdf,'€ 1.250,50') && !str_contains(flat($legacyPdf),'Terminal Wels') && str_contains($legacyPdf,'Abgang / Abholung') && str_contains($legacyPdf,'&#8594;'),'Bestandsrelation (Direkt) im PDF lesbar, ohne Terminals im Kopf (Nutzerauftrag 26.11.2026)');

// Ein vor der Umstellung geöffnetes Formular (nur price/trailer) bleibt speicherbar.
$oldPost=['intermodal_ftl_quick_present'=>'1','spot_request_ftl_relations'=>[[ 'quantity'=>'2','trailer'=>'Megatrailer','price'=>'1.250,50','loading_type'=>'side','from_terminal_id'=>'2','to_terminal_id'=>'1','sender_stops'=>[['name'=>'Werk','city'=>'Linz','country'=>'AT']]]]];
$oldSaved=(new Block())->saveData($pdo,$legacy,$oldPost);
ok(core($oldSaved['ftl_relations'][0]['prices'])===[['weight'=>'','fixed_slot'=>'0','load_state'=>'na','pallet_exchange'=>'na','price'=>'1.250,50']] && $oldSaved['variant']==='direct','Altes Formular: Preis und Variante bleiben erhalten');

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
ok(core($r['prices'])===[['weight'=>'','fixed_slot'=>'0','load_state'=>'loaded','pallet_exchange'=>'na','price'=>'1.000,00'],['weight'=>'','fixed_slot'=>'1','load_state'=>'empty','pallet_exchange'=>'na','price'=>'800']],'Leere Preiszeilen werden verworfen');
ok($r['included_services']===[['source_id'=>(string)$catalog[0]['id'],'quantity'=>'2','text'=>'Kranhub'],['source_id'=>'0','quantity'=>'','text'=>'Gestellung Leerequipment']],'Leistungen als Angebotskopie, leere Zeilen verworfen');
ok($r['fixed_slots']['fri']===['export'=>'3','import'=>'2'] && $r['vice_versa']==='1' && $r['transit_time']==='48 Stunden','Fixplätze, vice versa, Regellaufzeit gespeichert');
ok($r['sender_stops'][0]['city']==='Linz' && $saved['variant']==='direct','Direkt: Vor-/Nachlauf erhalten');
ok($r['price']==='1.000,00' && $r['trailer']==='Sattelauflieger kranbar','Bisherige Felder für einen Rückweg mitgeschrieben');

// Prüfungen beim Speichern.
$with=static function(array $changes) use ($post): array { $copy=$post; $copy['spot_request_ftl_relations'][0]=array_replace($copy['spot_request_ftl_relations'][0],$changes); return $copy; };
denies(fn()=>(new Block())->saveData($pdo,$saved,$with(['load_equipment_code'=>'EUR_120X80'])),'nicht mehr verfügbar');
// Lademittel nur bei Neutral Pflicht (Nutzerentscheidung 27.11.2026).
denies(fn()=>(new Block())->saveData($pdo,$saved,array_replace($with(['load_equipment_code'=>'','trailer'=>'']),['intermodal_variant'=>'neutral'])),'Bitte ein Lademittel');
ok((new Block())->saveData($pdo,$saved,$with(['load_equipment_code'=>'','trailer'=>'']))['ftl_relations'][0]['load_equipment_code']==='','Direkt/Detail: ohne Lademittel speicherbar');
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
foreach (['Relation 01','Werk Linz','Lager Köln','Sattelauflieger kranbar','Kranbeladung','Stahlcoils','48 Stunden','UN 1203',
    '>ohne Fixplatz</td>','>load</td>','€ 1.125,00','inkl. ADR-Zuschlag 12,5 %','>mit Fixplatz</td>','>empty</td>','€ 900,00','Fixplätze je Werktag',
    '2 × Kranhub · Gestellung Leerequipment','Ladungssicherung','Sicherung nach AN-2026-0815','Besonderheiten','Wochenendzustellung nach Absprache','pdf-table-numeric','Gefahrengut (ADR)'] as $text) {
    ok(str_contains($html,$text)||str_contains(flat($html),$text),'PDF enthält: '.$text);
}
ok($calls===2,'Beide Texte über den Variablen-Renderer');
// Direkt: keine Terminalangaben im Relationskopf, vice versa als ⇄ zwischen Abholung und Zustellung (Nutzerauftrag 26.11.2026).
ok(!str_contains($html,'Terminal Wels') && !str_contains($html,'Terminal Duisburg'),'Direkt-PDF ohne Terminalangaben');
ok(preg_match('~&#8644;<br><span[^>]*>vice versa</span></td>~u',$html)===1 && !str_contains($html,'Relation 01</span><br></td>'),'Direkt-PDF: vice versa als ⇄ mit Text zwischen Abholung und Zustellung');
$oneWayHtml=Renderer::pdfHtml(array_replace_recursive($saved,['ftl_relations'=>[0=>['vice_versa'=>'0']]]));
ok(str_contains($oneWayHtml,'font-weight:bold;">&#8594;</td>') && !str_contains($oneWayHtml,'vice versa'),'Direkt-PDF ohne vice versa: einfacher Pfeil');
// Fixplätze nur mit „Export“/„Import“, ohne Strecke (Nutzerauftrag 25.11.2026).
ok(preg_match('~>Export</td>~u',$html)===1 && preg_match('~>Import</td>~u',$html)===1,'Fixplatzzeilen nur Export/Import');
foreach (['Export (','Import (','Terminal Wels → Terminal Duisburg','Terminal Duisburg → Terminal Wels'] as $text) { ok(!str_contains($html,$text),'PDF enthält keine Strecke bei Fixplätzen: '.$text); }
foreach (['Transportablauf','<svg','Kartendaten','€ 1.000,00','Gesamtpreis'] as $text) { ok(!str_contains($html,$text),'PDF enthält nicht: '.$text); }
$surcharge=Renderer::pdfHtml(array_replace_recursive($saved,['ftl_relations'=>[0=>['adr_display'=>'surcharge']]]));
ok(str_contains($surcharge,'€ 1.000,00') && str_contains($surcharge,'zzgl. ADR-Zuschlag 12,5 %') && str_contains($surcharge,'€ 125,00') && str_contains($surcharge,'€ 100,00'),'ADR als Zuschlagsbetrag je Preis');
$noFixedData=$saved;$noFixedData['ftl_relations'][0]['prices']=[['fixed_slot'=>'0','load_state'=>'na','price'=>'500']];
$noFixed=Renderer::pdfHtml($noFixedData);
ok(!str_contains($noFixed,'Fixplätze je Werktag'),'Fixplatztabelle nur bei Fixplatz-Preis');

// Gewicht je Preis (Nutzerauftrag 10.11.2026): Freitext, Teil der Eindeutigkeit, PDF-Spalte nur bei erfasstem Gewicht.
ok(!str_contains($html,'>Gewicht</th>') && preg_match('~<th[^>]*>Ladeeinheit</th><th[^>]*>Fixplatz</th><th[^>]*>Zustand</th><th[^>]*>Preis je LE</th>~u',$html)===1,'Ohne Gewicht: Spalten Ladeeinheit | Fixplatz | Zustand | Preis');
ok(preg_match('~<td colspan="4"[^>]*><hr ~',$html)===1 && preg_match('~<td colspan="3"[^>]*>zzgl. ADR-Zuschlag 12,5 %</td>~u',$surcharge)===1,'Ohne Gewicht: Kopflinie über 4 Spalten (mit Ladeeinheit), ADR-Folgezeile über die Textspalten');
$weightPost=$with(['prices'=>[['weight'=>' bis 24 t ','fixed_slot'=>'0','load_state'=>'loaded','price'=>'1.000,00'],['weight'=>'bis 28 t','fixed_slot'=>'0','load_state'=>'loaded','price'=>'1.100,00'],['weight'=>'','fixed_slot'=>'1','load_state'=>'empty','price'=>'800']]]);
$weightSaved=(new Block())->saveData($pdo,$saved,$weightPost);
ok(array_column($weightSaved['ftl_relations'][0]['prices'],'weight')===['bis 24 t','bis 28 t',''],'Gewicht gespeichert, gleiche Variante mit verschiedenen Gewichten erlaubt');
denies(fn()=>(new Block())->saveData($pdo,$saved,$with(['prices'=>[['weight'=>'bis 24 t','fixed_slot'=>'0','load_state'=>'loaded','price'=>'1'],['weight'=>'BIS 24 T','fixed_slot'=>'0','load_state'=>'loaded','price'=>'2']]])),'Gewicht, Fixplatz, Zustand, Lademitteltausch, Lademittel, Anzahl und Empfänger');
ok(mb_strlen(Relation::fromPost(['prices'=>[['weight'=>str_repeat('ä',100),'price'=>'1']]])['prices'][0]['weight'])===Relation::MAX_WEIGHT,'Gewicht auf Höchstlänge begrenzt');
ok(Relation::priceLabel(['weight'=>'bis 24 t','fixed_slot'=>'0','load_state'=>'loaded'])==='bis 24 t · ohne Fixplatz · load' && Relation::priceLabel(['fixed_slot'=>'1','load_state'=>'na'])==='mit Fixplatz · k. A.','Bezeichnung mit Gewicht nur bei erfasstem Gewicht');
$weightHtml=Renderer::pdfHtml($weightSaved);
ok(preg_match('~<th[^>]*>Ladeeinheit</th><th[^>]*>Gewicht</th><th[^>]*>Fixplatz</th><th[^>]*>Zustand</th><th[^>]*>Preis je LE</th></tr><tr><td colspan="5"[^>]*><hr ~u',$weightHtml)===1,'Mit Gewicht: Spalten Ladeeinheit | Gewicht | Fixplatz | Zustand | Preis mit Kopflinie');
ok(preg_match_all('~>3 × Sattelauflieger kranbar</td><td[^>]*>(bis 24 t|bis 28 t|)</td>~u',$weightHtml)===3 && !str_contains($weightHtml,'>Lademittel</td>'),'Ladeeinheit in jeder Preiszeile vor dem Gewicht, keine Detailzeile „Lademittel“');
$noUnit=$weightSaved;$noUnit['ftl_relations'][0]['quantity']='';$noUnit['ftl_relations'][0]['load_equipment_code']='';$noUnit['ftl_relations'][0]['load_equipment_label']='';$noUnit['ftl_relations'][0]['trailer']='';
ok(!str_contains(Renderer::pdfHtml($noUnit),'>Ladeeinheit</th>') && preg_match('~<th[^>]*>Gewicht</th><th[^>]*>Fixplatz</th>~u',Renderer::pdfHtml($noUnit))===1,'Ohne Lademittel/Anzahl keine Spalte Ladeeinheit');
ok(preg_match('~>bis 24 t</td><td[^>]*>ohne Fixplatz</td><td[^>]*>load</td><td[^>]*>[^<]*1.125,00<br><span[^>]*>inkl. ADR-Zuschlag 12,5 %</span></td>~u',$weightHtml)===1,'Zeile mit Gewicht, ADR-Hinweis unter dem Betrag');
ok(preg_match('~<td[^>]*></td><td[^>]*>mit Fixplatz</td><td[^>]*>empty</td>~u',$weightHtml)===1,'Preis ohne Gewicht: leere Gewichtszelle');
$weightSurcharge=Renderer::pdfHtml(array_replace_recursive($weightSaved,['ftl_relations'=>[0=>['adr_display'=>'surcharge']]]));
ok(preg_match_all('~<td colspan="4"[^>]*>zzgl. ADR-Zuschlag 12,5 %</td>~u',$weightSurcharge)===3,'Mit Gewicht: ADR-Folgezeile über Ladeeinheit bis Zustand');
// Zustand überall „k. A.“ (Nutzerauftrag 10.11.2026): Spalte „Zustand“ entfällt, mit und ohne Gewicht.
$naData=$saved;$naData['ftl_relations'][0]['adr_display']='surcharge';$naData['ftl_relations'][0]['prices']=[['fixed_slot'=>'0','load_state'=>'na','price'=>'500'],['fixed_slot'=>'1','load_state'=>'na','price'=>'600']];
$naHtml=Renderer::pdfHtml($naData);
ok(!str_contains($naHtml,'>Zustand</th>') && !str_contains($naHtml,'>k. A.</td>') && preg_match('~<th[^>]*>Ladeeinheit</th><th[^>]*>Fixplatz</th><th[^>]*>Preis je LE</th></tr><tr><td colspan="3"[^>]*><hr ~u',$naHtml)===1,'Alle k. A., ohne Gewicht: Ladeeinheit | Fixplatz | Preis');
ok(preg_match_all('~<td colspan="2"[^>]*>zzgl. ADR-Zuschlag 12,5 %</td>~u',$naHtml)===2,'Alle k. A.: ADR-Folgezeile über die Textspalten');
$naWeight=$naData;$naWeight['ftl_relations'][0]['prices'][0]['weight']='bis 24 t';
$naWeightHtml=Renderer::pdfHtml($naWeight);
ok(!str_contains($naWeightHtml,'>Zustand</th>') && preg_match('~<th[^>]*>Ladeeinheit</th><th[^>]*>Gewicht</th><th[^>]*>Fixplatz</th><th[^>]*>Preis je LE</th></tr><tr><td colspan="4"[^>]*><hr ~u',$naWeightHtml)===1 && preg_match('~>bis 24 t</td><td[^>]*>ohne Fixplatz</td><td class="pdf-table-numeric"~u',$naWeightHtml)===1,'Alle k. A., mit Gewicht: Ladeeinheit | Gewicht | Fixplatz | Preis');
$mixed=$naData;$mixed['ftl_relations'][0]['prices'][1]['load_state']='empty';
ok(preg_match('~<th[^>]*>Fixplatz</th><th[^>]*>Zustand</th><th[^>]*>Preis je LE</th>~u',Renderer::pdfHtml($mixed))===1 && str_contains(Renderer::pdfHtml($mixed),'>k. A.</td>'),'Ein Zustand ungleich k. A.: Spalte bleibt, k. A. wird gedruckt');
ok(Relation::hasKnownLoadState(Relation::view($naData['ftl_relations'][0]))===false && Relation::hasKnownLoadState(Relation::view($mixed['ftl_relations'][0]))===true && Relation::hasKnownLoadState(Relation::view(['price'=>'100']))===false,'Erkennung inkl. Bestandspreis (k. A.)');
ok(substr_count($weightHtml,'>Preis je LE</th>')===1 && !str_contains($weightHtml,'>Preis</th>'),'Überschrift Preisspalte „Preis je LE“');
ok(str_contains(Renderer::plain($weightSaved),'3 × Sattelauflieger kranbar · bis 24 t · ohne Fixplatz · load: '),'Textausgabe mit Gewicht');
$weightForm=Renderer::formHtml($weightSaved,[],[],[],[],'',$terminals,5,$equipment,$catalog);
ok(preg_match('~\[prices\]\[0\]\[weight\]" value="bis 24 t"~',$weightForm)===1 && str_contains($weightForm,'[prices][__ROW__][weight]"') && (static function(string $html): bool { $p=[]; foreach (['Gewicht','Fixplatz','Zustand','Lademitteltausch','Preis €','Empfänger','PLZ','Ort','Land','Paletten pro Sendung','Packungen pro Sendung','Geplante Sendungen'] as $l) { $p[]=preg_match('~-0-[a-z_-]+">(?:<span data-intermodal-counterpart="recipient">)?'.preg_quote($l,'~').'(?:</span>|</label>)~u',$html,$m,PREG_OFFSET_CAPTURE) ? $m[0][1] : -1; } return !in_array(-1,$p,true) && $p===array_values(array_unique($p)) && $p==array_values((function(array $a){sort($a);return $a;})($p)); })($weightForm),'Formular: Preisposition mit Feldlabels in Reihenfolge, Wert und Vorlage');

// Neutral: Vor- und Nachlauf entfallen im PDF und werden nicht gespeichert, wenn das Formular sie nicht sendet.
$neutralPost=$post;$neutralPost['intermodal_variant']='neutral';unset($neutralPost['spot_request_ftl_relations'][0]['sender_stops'],$neutralPost['spot_request_ftl_relations'][0]['recipient_stops']);
$neutral=(new Block())->saveData($pdo,$saved,$neutralPost);
ok($neutral['variant']==='neutral' && $neutral['ftl_relations'][0]['sender_stops']===[],'Neutral gespeichert, ohne Vor-/Nachlauf');
$neutralHtml=Renderer::pdfHtml($neutral);
ok(str_contains($neutralHtml,'Relation 01') && !str_contains($neutralHtml,'Intermodal Neutral') && !str_contains($neutralHtml,'Abgang / Abholung') && !str_contains($neutralHtml,'Werk Linz'),'Neutral-PDF ohne Vor-/Nachlauf');
ok(str_contains(flat($neutralHtml),'Terminal Wels ⇄ Terminal Duisburg vice versa'),'Neutral-PDF behält Terminals im Kopf');
ok(!str_contains($neutralHtml,'Beladungsart') && !str_contains($neutralHtml,'Kranbeladung') && str_contains($neutralHtml,'3 × Sattelauflieger kranbar'),'Neutral-PDF ohne Beladungsart, Lademittel im Kopf');
ok(preg_match('~>3 × Sattelauflieger kranbar</td><td[^>]*>ohne Fixplatz</td>~u',$html)===1 && str_contains($html,'Kranbeladung') && str_contains($html,'Gefahrengut (ADR): UN 1203') && substr_count($html,'UN 1203')===1 && str_contains($html,'Zustellung B2B'),'Direkt: Einheit in Spalte „Ladeeinheit“, Beladungsart im Kopf, ADR-Text einmal, B2B/B2C bleibt');
ok(!str_contains($neutralHtml,'Zustellung B2') && !str_contains($neutralHtml,'border-top:0.9mm') && substr_count($neutralHtml,'border-left:0.9mm solid')>=3,'Neutral ohne B2B/B2C, keine dicke Linie');
$defaultsForm=Renderer::formHtml($empty,[],[],[],[],'',$terminals,5,$equipment,$catalog,['special_notes'=>'{"blocks":[{"type":"paragraph","data":{"text":"Vorgabe aus Baustein"}}]}']);
ok(substr_count($defaultsForm,'Vorgabe aus Baustein')===3,'Vorbelegung Besonderheiten in neuer Relation, Vorlage und Feld-Standard');
$legacyDefaultsForm=Renderer::formHtml($legacy,[],[],[],[],'',$terminals,5,$equipment,$catalog,['special_notes'=>'Vorgabe aus Baustein']);
ok(substr_count($legacyDefaultsForm,'Vorgabe aus Baustein')===2 && str_contains($legacyDefaultsForm,'data-intermodal-default-special_notes="Vorgabe aus Baustein"'),'Bestehende Relationen ohne nachträgliche Vorbelegung, Feld-Standard verfügbar');
$neutralForm2=Renderer::formHtml($neutral,[],[],[],[],'',$terminals,5,$equipment,$catalog);
ok(str_contains($neutralForm2,'data-intermodal-direct-visible') && str_contains($neutralForm2,'name="spot_request_ftl_relations[0][loading_type]"'),'Neutral-Formular: Beladung nur ausgeblendet, Wert wird weiter gesendet');
ok(str_contains($neutralHtml,'Sicherung nach {offer.number}') || str_contains($neutralHtml,'Sicherung nach'),'Ohne Renderer bleibt der Text erhalten');
$neutralForm=Renderer::formHtml($neutral,[],[],[],[],'',$terminals,5,$equipment,$catalog);
ok(str_contains($neutralForm,'value="neutral" checked') && str_contains($neutralForm,'data-intermodal-variant="neutral"'),'Formular zeigt gespeicherte Variante');

// Textausgabe.
$plain=Renderer::plain($saved);
ok(str_contains($plain,'Relation 1 (Direkt): Terminal Wels ⇄ Terminal Duisburg') && str_contains($plain,'ohne Fixplatz · load: € 1.125,00 (inkl. ADR-Zuschlag 12,5 %)') && str_contains($plain,'Fixplätze Export: Mo 2'),'Textausgabe');

// Bausteinpflege: Vorbelegung Besonderheiten speichern, Intermodal-Vorbelegung erhalten.
$existingDefaults=['editor'=>'intermodal_route','intermodal'=>['title'=>'Intermodale Zustellung','x'=>1],'intermodal_defaults'=>['special_notes'=>'alt','weiteres'=>'bleibt']];
$lib=Relation::libraryDefaults(['text_align'=>'left'],$existingDefaults,['default_intermodal_special_notes'=>'  neu  ','default_intermodal_load_securing'=>' Gurte ']);
ok($lib['editor']==='intermodal_route' && $lib['intermodal']===$existingDefaults['intermodal'] && $lib['intermodal_defaults']==['special_notes'=>'neu','weiteres'=>'bleibt','load_securing'=>'Gurte'] && $lib['text_align']==='left','Vorbelegung gespeichert, Bestand erhalten');
$keep=Relation::libraryDefaults([],$existingDefaults+['intermodal_defaults'=>[]],[])['intermodal_defaults'];
ok($keep['special_notes']==='alt' && $keep['load_securing']==='','Ohne Formularfeld bleibt die Vorbelegung');
$keepSecuring=Relation::libraryDefaults([],['intermodal_defaults'=>['load_securing'=>'alt-LS']],['default_intermodal_special_notes'=>'x'])['intermodal_defaults'];
ok($keepSecuring['load_securing']==='alt-LS' && $keepSecuring['special_notes']==='x','Ladungssicherung bleibt ohne Formularfeld erhalten');
$securingForm=Renderer::formHtml($empty,[],[],[],[],'',$terminals,5,$equipment,$catalog,['load_securing'=>'LS-Vorgabe aus Baustein']);
ok(substr_count($securingForm,'LS-Vorgabe aus Baustein')===3 && str_contains($securingForm,'data-intermodal-default-load_securing="LS-Vorgabe aus Baustein"'),'Vorbelegung Ladungssicherung in neuer Relation, Vorlage und Feld-Standard');
$legacySecuringForm=Renderer::formHtml($legacy,[],[],[],[],'',$terminals,5,$equipment,$catalog,['load_securing'=>'LS-Vorgabe aus Baustein']);
ok(substr_count($legacySecuringForm,'LS-Vorgabe aus Baustein')===2 && str_contains($legacySecuringForm,'data-intermodal-default-load_securing="LS-Vorgabe aus Baustein"'),'Bestehende Relationen ohne nachträgliche Ladungssicherung, Feld-Standard verfügbar');
ok(substr_count($legacySecuringForm,'data-intermodal-default-field="load_securing"')===substr_count($legacySecuringForm,'[load_securing]"') && substr_count($legacySecuringForm,'data-intermodal-default-field="special_notes"')===substr_count($legacySecuringForm,'[special_notes]"'),'„Bausteinstandard laden“ bei jeder Ladungssicherung und Besonderheit');
ok(str_contains(Renderer::formHtml($legacy,[],[],[],[],'',$terminals,5,$equipment,$catalog,['special_notes'=>'BS-Vorgabe']),'data-intermodal-default-special_notes="BS-Vorgabe"'),'Feld-Standard Besonderheiten verfügbar');
ok(str_contains(Renderer::formHtml($legacy,[],[],[],[],'',$terminals,5,$equipment,$catalog),'data-intermodal-default-load_securing=""'),'Ohne Vorbelegung leerer Feld-Standard');
// Lademitteltausch je Preis (Nutzerauftrag 26.11.2026).
ok(Relation::PALLET_EXCHANGES===['na'=>'k. A.','with'=>'mit Lademitteltausch','without'=>'ohne Lademitteltausch'],'Auswahl k. A./mit/ohne');
$exPost=$with(['prices'=>[['weight'=>'bis 24 t','fixed_slot'=>'0','load_state'=>'na','pallet_exchange'=>'with','price'=>'1.000,00'],['weight'=>'bis 24 t','fixed_slot'=>'0','load_state'=>'na','pallet_exchange'=>'without','price'=>'950,00'],['weight'=>'bis 24 t','fixed_slot'=>'0','load_state'=>'na','pallet_exchange'=>'x','price'=>'900,00']]]);
$exSaved=(new Block())->saveData($pdo,$saved,$exPost);
$exRel=$exSaved['ftl_relations'][0];
ok(array_column($exRel['prices'],'pallet_exchange')===['with','without','na'] && $exRel['pdf_pallet_exchange']==='1','Speichern: mit/ohne, ungültig = k. A., Schalter Standard ein');
denies(fn()=>(new Block())->saveData($pdo,$saved,$with(['prices'=>[['fixed_slot'=>'0','load_state'=>'na','pallet_exchange'=>'with','price'=>'1'],['fixed_slot'=>'0','load_state'=>'na','pallet_exchange'=>'with','price'=>'2']]])),'Lademitteltausch, Lademittel, Anzahl und Empfänger darf nur einmal');
$exHtml=Renderer::pdfHtml($exSaved);
ok(str_contains($exHtml,'>Lademitteltausch</th>') && str_contains($exHtml,'>mit Lademitteltausch</td>') && str_contains($exHtml,'>ohne Lademitteltausch</td>') && str_contains($exHtml,'>k. A.</td>'),'PDF-Spalte Lademitteltausch mit Werten');
ok(strpos($exHtml,'>Zustand</th>')===false || strpos($exHtml,'>Zustand</th>')<strpos($exHtml,'>Lademitteltausch</th>'),'Spalte nach Zustand');
$exOff=$with(['pdf_pallet_exchange'=>'0','prices'=>$exPost['spot_request_ftl_relations'][0]['prices']]);
$exOffSaved=(new Block())->saveData($pdo,$saved,$exOff);
$exOffHtml=Renderer::pdfHtml($exOffSaved);
ok($exOffSaved['ftl_relations'][0]['pdf_pallet_exchange']==='0' && !str_contains($exOffHtml,'Lademitteltausch</th>') && !str_contains($exOffHtml,'mit Lademitteltausch') && array_column($exOffSaved['ftl_relations'][0]['prices'],'pallet_exchange')===['with','without','na'],'Schalter aus: Spalte und Bezeichnung entfallen, Werte bleiben gespeichert');
ok(!str_contains(Renderer::pdfHtml($saved),'Lademitteltausch</th>'),'Alle k. A. (Bestand): keine Spalte');
ok(str_contains(Renderer::plain($exSaved),'· mit Lademitteltausch: ') && !str_contains(Renderer::plain($exSaved),'k. A. · k. A.'),'Textfassung mit Lademitteltausch, k. A. ohne Zusatz');
ok(Relation::priceLabel(['weight'=>'bis 24 t','fixed_slot'=>'0','load_state'=>'loaded','pallet_exchange'=>'with'])==='bis 24 t · ohne Fixplatz · load · mit Lademitteltausch'
    && Relation::priceLabel(['fixed_slot'=>'0','load_state'=>'loaded','pallet_exchange'=>'without'],true,false)==='ohne Fixplatz · load'
    && Relation::priceLabel(['fixed_slot'=>'1','load_state'=>'na'])==='mit Fixplatz · k. A.','Bezeichnung: Zusatz nur bei mit/ohne und Schalter ein');
$exLines=App\Services\IntermodalServiceSurcharge::lines(['relation_calculation'=>'per_relation','price_mode'=>'absolute','price_value'=>'10'],$exSaved['ftl_relations']);
ok(count($exLines)===3 && str_ends_with($exLines[0]['label'],'· mit Lademitteltausch') && str_ends_with($exLines[1]['label'],'· ohne Lademitteltausch') && str_ends_with($exLines[2]['label'],'k. A.'),'Zuschlagszeilen mit Lademitteltausch, k. A. ohne Zusatz');
$exForm=Renderer::formHtml($exSaved,[],[],[],[],'',$terminals,5,$equipment,$catalog);
ok(strpos($exForm,'-0-load-state">Zustand</label>')<strpos($exForm,'-0-pallet-exchange">Lademitteltausch</label>') && preg_match('~\[prices\]\[0\]\[pallet_exchange\]"[^>]*>\s*<option value="na">k\. A\.</option><option value="with" selected>~u',$exForm)===1 && str_contains($exForm,'[prices][__ROW__][pallet_exchange]"') && str_contains($exForm,'Lademitteltausch im PDF'),'Formular: Spalte, Vorbelegung, Vorlage, Schalter');
// PDF-Ausgabe „Tabelle“ (Nutzerentscheidungen 26.11.2026).
ok(Relation::pdfLayout($saved)==='detail' && Relation::pdfLayout([])==='detail','Standard Detail (Bestand und neu)');
$tablePost=$post;$tablePost['intermodal_pdf_layout']='table';
// Empfänger und Mengen je Preiszeile (Nutzerentscheidungen 26.11.2026, Runden 6–8).
$rp=$relationPost;$rp['transit_time']='A auf B';
$rp['prices']=['1007'=>['fixed_slot'=>'0','load_state'=>'loaded','price'=>'1.000,00','recipient_name'=>'Maes','recipient_zip'=>'1480','recipient_city'=>'Saintes','recipient_country'=>'be','pallets_per_shipment'=>'26','packages_per_shipment'=>'1104','planned_shipments'=>'24'],
    '1008'=>['fixed_slot'=>'1','load_state'=>'empty','price'=>'800','recipient_name'=>'OCB','recipient_zip'=>'52525','recipient_city'=>'Heinsberg','recipient_country'=>'DE','pallets_per_shipment'=>'','packages_per_shipment'=>'1104','planned_shipments'=>'500']];
$tablePost['spot_request_ftl_relations']=[$rp];
$tableSaved=(new Block())->saveData($pdo,$empty,$tablePost);
$tr=$tableSaved['ftl_relations'][0];
ok($tableSaved['pdf_layout']==='table' && !array_key_exists('pallets_per_shipment',$tr) && $tr['prices'][0]['recipient_name']==='Maes' && $tr['prices'][0]['recipient_country']==='BE' && $tr['prices'][0]['pallets_per_shipment']==='26' && $tr['prices'][1]['planned_shipments']==='500','Tabelle, Empfänger und Mengen je Preiszeile gespeichert');
$badQty=$rp;$badQty['prices']['1007']['pallets_per_shipment']='ca. 26';
denies(fn()=>(new Block())->saveData($pdo,$empty,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','spot_request_ftl_relations'=>[$badQty]]),'Paletten pro Sendung bitte als ganze Zahl oder „-“ angeben');
$dotted=$rp;$dotted['prices']['1007']['packages_per_shipment']='1.104';
ok((new Block())->saveData($pdo,$empty,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','spot_request_ftl_relations'=>[$dotted]])['ftl_relations'][0]['prices'][0]['packages_per_shipment']==='1104','Formatierte Menge „1.104“ wird als Ziffern gespeichert');
// „-“ bei Paletten/Packungen je Sendung erlaubt, nicht bei Geplante Sendungen (Nutzerauftrag 26.11.2026).
$dash=$rp;$dash['prices']['1007']['pallets_per_shipment']='-';$dash['prices']['1007']['packages_per_shipment']=' - ';
$dashSaved=(new Block())->saveData($pdo,$empty,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','spot_request_ftl_relations'=>[$dash]]);
ok($dashSaved['ftl_relations'][0]['prices'][0]['pallets_per_shipment']==='-' && $dashSaved['ftl_relations'][0]['prices'][0]['packages_per_shipment']==='-','„-“ bei Paletten/Packungen gespeichert');
$dashTable=$dashSaved;$dashTable['pdf_layout']='table';
ok(preg_match('~>Pal\. je Sendung</th>~u',Renderer::pdfHtml($dashTable))===1 && str_contains(Renderer::pdfHtml($dashTable),'text-align:right;">-</td>'),'„-“ in der Tabelle');
$dashPlanned=$rp;$dashPlanned['prices']['1007']['planned_shipments']='-';
denies(fn()=>(new Block())->saveData($pdo,$empty,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','spot_request_ftl_relations'=>[$dashPlanned]]),'Geplante Sendungen bitte als ganze Zahl angeben');
// Zwischenzeilen der PDF-Tabelle (Nutzerauftrag 26.11.2026): Position = Anzahl der Preise davor.
$sepPost=$rp;$sepPost['prices']=['1007'=>$rp['prices']['1007'],'s1'=>['separator'=>'1'],'1008'=>$rp['prices']['1008'],'s2'=>['separator'=>'1']];
$sepSaved=(new Block())->saveData($pdo,$empty,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','intermodal_pdf_layout'=>'table','spot_request_ftl_relations'=>[$sepPost]]);
ok($sepSaved['ftl_relations'][0]['table_separators']===[1,2] && count($sepSaved['ftl_relations'][0]['prices'])===2,'Zwischenzeilen gespeichert, Preise unverändert');
ok(Relation::view(['table_separators'=>['9','x',0],'prices'=>[['price'=>'1','fixed_slot'=>'0','load_state'=>'na']]])['table_separators']===[0,1],'Positionen bereinigt und begrenzt');
$sepHtml=Renderer::pdfHtml($sepSaved);
$hr='<hr style="margin:0;height:0.35mm;border:0;color:#c3cad3;background-color:#c3cad3;">';
ok(substr_count($sepHtml,$hr)===3 && strpos($sepHtml,'>Maes</td>')<strpos($sepHtml,'data-table-separator') && strpos($sepHtml,'data-table-separator')<strpos($sepHtml,'>OCB</td>') && str_contains($sepHtml,'style="padding:0;border:0;font-size:0;line-height:0;" data-table-separator'),'Linie zwischen den Preisen und am Ende (plus Kopflinie)');
// Dünne Linie zwischen zwei Preiszeilen (Nutzerauftrag 26.11.2026), nicht neben Zwischenzeilen.
ok(substr_count(Renderer::pdfHtml($tableSaved),'data-table-row-line')===1 && substr_count($sepHtml,'data-table-row-line')===0,'Dünne Linie zwischen Preisen, nicht neben Trennlinie');
$lineAdr=$tableSaved;$lineAdr['ftl_relations'][0]['adr_display']='surcharge';$lineAdrHtml=Renderer::pdfHtml($lineAdr);
ok(substr_count($lineAdrHtml,'data-table-row-line')===1 && strpos($lineAdrHtml,'zzgl. ADR-Zuschlag')<strpos($lineAdrHtml,'data-table-row-line'),'Linie erst nach der ADR-Folgezeile');
$sepDetail=$sepSaved;$sepDetail['pdf_layout']='detail';
ok(!str_contains(Renderer::pdfHtml($sepDetail),'data-table-separator'),'Detailansicht ohne Zwischenzeilen');
$sepForm=Renderer::formHtml($sepSaved,[],[],[],[],'',$terminals,5,$equipment,$catalog);
ok(substr_count($sepForm,'[separator]" value="1"')===4 && str_contains($sepForm,'[prices][s1][separator]') && strpos($sepForm,'[prices][0][recipient_name]')<strpos($sepForm,'[prices][s0][separator]') && strpos($sepForm,'[prices][s0][separator]')<strpos($sepForm,'[prices][1][recipient_name]') && str_contains($sepForm,'data-intermodal-add-separator'),'Formular: Zwischenzeilen an ihrer Position, Vorlage, Button');
$sameForTwo=$rp;$sameForTwo['prices']['1008']=['fixed_slot'=>'0','load_state'=>'loaded','price'=>'990','recipient_name'=>'OCB'];
ok(count((new Block())->saveData($pdo,$empty,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','spot_request_ftl_relations'=>[$sameForTwo]])['ftl_relations'][0]['prices'])===2,'Gleiche Preiseigenschaften für verschiedene Empfänger erlaubt');
$oldForm=$relationPost;$oldForm['pallets_per_shipment']='12';
ok(array_column((new Block())->saveData($pdo,$empty,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','spot_request_ftl_relations'=>[$oldForm]])['ftl_relations'][0]['prices'],'pallets_per_shipment')===['12','12'],'Altes Formular: Relationsmenge gilt für alle Preiszeilen');
$legacyQty=Relation::view(['planned_shipments'=>'40','prices'=>[['fixed_slot'=>'0','load_state'=>'na','price'=>'100'],['fixed_slot'=>'1','load_state'=>'na','price'=>'90','planned_shipments'=>'7']]]);
ok(array_column($legacyQty['prices'],'planned_shipments')===['40','7'],'Gespeicherte Relationsmenge als Vorbelegung, Preiswert gewinnt');
ok(!array_key_exists('pdf_layout',$post) && (new Block())->saveData($pdo,$tableSaved,array_diff_key($tablePost,['intermodal_pdf_layout'=>1]))['pdf_layout']==='table','Ohne Formularfeld bleibt die gespeicherte Wahl');
$tableHtml=Renderer::pdfHtml($tableSaved);
$flatTable=flat($tableHtml);
foreach (['>Land</th>','>Empfänger</th>','>PLZ<br>Ort</th>','>v.v.</th>','>Pal. je Sendung</th>','>Pack. je Sendung</th>','>Fahrzeug</th>','>Gepl. Sendungen</th>','>Laufzeit</th>','>Preis je LE</th>','>BE</td>','>DE</td>','>Maes</td>','>1480<br>Saintes</td>','>52525<br>Heinsberg</td>','>24</td>','>500</td>','>Absender</span>','>Sattelauflieger kranbar</td>','>A auf B</td>','v.v. ... vice versa','inkl. ADR-Zuschlag 12,5 %'] as $text) { ok(str_contains($tableHtml,$text),'Tabelle enthält: '.$text); }
ok(str_contains($tableHtml,'>ohne</td>') && str_contains($tableHtml,'>mit</td>') && !str_contains($tableHtml,'Fixplatz</td>'),'Tabelle: Kurzwerte mit/ohne bei Fixplatz');
$exTable=$exSaved;$exTable['pdf_layout']='table';$exTableHtml=Renderer::pdfHtml($exTable);
$weightTable=$tableSaved;$weightTable['ftl_relations'][0]['prices'][0]['weight']='bis 24 t';$weightTableHtml=Renderer::pdfHtml($weightTable);
// Fahrzeug und Gewicht in einer Spalte, Kopf und Zelle zweizeilig (Nutzerentscheidung 26.11.2026); Zeile ohne Gewicht nur Fahrzeug.
ok(preg_match('~>Fahrzeug<br>Gewicht</th><th[^>]*>Pal\. je Sendung</th><th[^>]*>Pack\. je Sendung</th><th[^>]*>Gepl\. Sendungen</th>~u',$weightTableHtml)===1 && preg_match('~>Sattelauflieger kranbar<br>bis 24 t</td><td[^>]*>26</td><td[^>]*>1104</td><td[^>]*>24</td>~u',$weightTableHtml)===1 && str_contains($weightTableHtml,'>Sattelauflieger kranbar</td><td'),'Tabelle: Fahrzeug/Gewicht zweizeilig in einer Spalte');
ok(!str_contains($weightTableHtml,'>Packungen pro Sendung</th>'),'Kurzkopf Pack. je Sendung');
// Laufzeit je Preiszeile, sonst Regellaufzeit der Relation (Nutzerentscheidung 26.11.2026).
$transitTable=$tableSaved;$transitTable['ftl_relations'][0]['prices'][0]['transit_time']='A auf C';$transitHtml=Renderer::pdfHtml($transitTable);
ok(str_contains($transitHtml,'>A auf C</td>') && str_contains($transitHtml,'>A auf B</td>'),'Laufzeit je Preiszeile, leer = Regellaufzeit');
$transitPost=$rp;$transitPost['prices']['1007']['transit_time']=' 48 h ';
ok((new Block())->saveData($pdo,$empty,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','spot_request_ftl_relations'=>[$transitPost]])['ftl_relations'][0]['prices'][0]['transit_time']==='48 h','Laufzeit je Preiszeile gespeichert');
ok(str_contains($exTableHtml,'>LMT</th>') && !str_contains($exTableHtml,'>Lademitteltausch</th>') && str_contains($exTableHtml,'>k. A.</td>') && !str_contains($exTableHtml,'Lademitteltausch</td>'),'Tabelle: Kopf LMT, Kurzwerte, k. A. bleibt');
ok(str_contains($exTableHtml,'v.v. ... vice versa · LMT ... Lademitteltausch'),'Legenden v.v. und LMT in einer Zeile');
$exTableOneWay=$exTable;$exTableOneWay['ftl_relations'][0]['vice_versa']='0';
ok(str_contains(Renderer::pdfHtml($exTableOneWay),'>LMT ... Lademitteltausch</div>'),'Nur LMT-Legende ohne vice versa');
ok(!str_contains(Renderer::pdfHtml($tableSaved),'LMT'),'Ohne Spalte keine LMT-Legende');
ok(str_contains(Renderer::pdfHtml($exSaved),'>Lademitteltausch</th>') && !str_contains(Renderer::pdfHtml($exSaved),'LMT'),'Detailansicht unverändert');
ok(str_contains(Renderer::pdfHtml($exSaved),'>mit Lademitteltausch</td>'),'Detailansicht behält volle Texte');
ok(substr_count($tableHtml,'>Maes</td>')===1 && substr_count($tableHtml,'>OCB</td>')===1 && !str_contains($tableHtml,'Lager Köln'),'Eine Zeile je Preis mit eigenem Empfänger');
ok(str_contains($tableHtml,'>Absender</span><br>Werk Linz, Werkstraße 1, 4020 Linz'),'Absender: Bezeichnung in eigener Zeile, Adresse darunter');
ok(str_contains($tableHtml,'<div style="margin:2px 0 10mm 0;'),'Abstand Absender zur Tabelle 10 mm');
ok(str_contains($tableHtml,'padding:6px 6px 6px 0;') && str_contains($tableHtml,'padding:6px 0 6px 6px;'),'Zeileninnenabstand 6 px');
$fallbackTable=$tableSaved;foreach (['recipient_name','recipient_zip','recipient_city','recipient_country'] as $k) { $fallbackTable['ftl_relations'][0]['prices'][1][$k]=''; }
$fallbackHtml=Renderer::pdfHtml($fallbackTable);
// Ohne Adresse in der Preiszeile bleibt sie leer; die ausgeblendete Gegenseite wird nicht verwendet (Nutzerentscheidung 26.11.2026).
ok(!str_contains($fallbackHtml,'Lager Köln') && substr_count($fallbackHtml,'>Maes</td>')===1,'Ohne Empfänger in der Preiszeile: leer, kein Ersatzwert');
// Eine Tabelle je Relation mit eigener Adresszeile (Nutzerentscheidung 26.11.2026).
$twoSenders=$tableSaved;$twoSenders['ftl_relations'][]=array_replace($tableSaved['ftl_relations'][0],['sender_stops'=>[['name'=>'Werk Graz','zip'=>'8010','city'=>'Graz','country'=>'AT'],['name'=>'Werk Wels','city'=>'Wels','country'=>'AT']]]);
$twoHtml=Renderer::pdfHtml($twoSenders);
ok(substr_count($twoHtml,'<thead>')===2 && substr_count($twoHtml,'>Absender</span>')===2 && str_contains(flat($twoHtml),'Werk Graz, 8010 Graz, Österreich · Werk Wels, Wels, Österreich') && strpos($twoHtml,'Werk Linz')<strpos($twoHtml,'Werk Graz'),'Je Relation eigene Tabelle und Absenderzeile');
// Feste Seite „Empfänger“: Zustelladresse unter der Tabelle, Spalte „Absender“.
$recipientSide=$tableSaved;$recipientSide['ftl_relations'][0]['table_fixed_side']='recipient';$rsHtml=Renderer::pdfHtml($recipientSide);
ok(str_contains($rsHtml,'>Absender</th>') && !str_contains($rsHtml,'>Empfänger</th>') && str_contains($rsHtml,'>Empfänger</span>') && strpos($rsHtml,'</table>')<strpos($rsHtml,'>Empfänger</span>') && str_contains($rsHtml,'>Empfänger</span><br>Lager Köln, Rheinweg 3, 50667 Köln') && !str_contains($rsHtml,'Werk Linz'),'Empfänger fest: Zeile unter der Tabelle, Spalte Absender, Abholung nicht verwendet');
$mixed=$tableSaved;$mixed['ftl_relations'][]=array_replace($tableSaved['ftl_relations'][0],['table_fixed_side'=>'recipient']);$mixedHtml=Renderer::pdfHtml($mixed);
ok(substr_count($mixedHtml,'<thead>')===2 && str_contains($mixedHtml,'>Empfänger</th>') && str_contains($mixedHtml,'>Absender</th>'),'Gemischt: je Relation eigene Tabelle mit passender Spalte');
$fsPost=$rp;$fsPost['table_fixed_side']='recipient';
ok((new Block())->saveData($pdo,$empty,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','spot_request_ftl_relations'=>[$fsPost]])['ftl_relations'][0]['table_fixed_side']==='recipient' && Relation::fixedSide([])==='sender','Feste Seite gespeichert, Bestand Absender');
$fsForm=Renderer::formHtml($recipientSide,[],[],[],[],'',$terminals,5,$equipment,$catalog);
ok(str_contains($fsForm,'data-intermodal-fixed-side="recipient"') && str_contains($fsForm,'name="spot_request_ftl_relations[0][table_fixed_side]" value="recipient" checked') && str_contains($fsForm,'<span data-intermodal-counterpart="sender">Absender</span>'),'Formular: feste Seite je Relation und wechselnde Beschriftung');
$noSender=$tableSaved;$noSender['ftl_relations'][0]['sender_stops']=[];
ok(!str_contains(Renderer::pdfHtml($noSender),'>Absender</span>'),'Ohne Abholadresse keine Absender-Zeile');
ok(strpos($tableHtml,'Ort</th>')<strpos($tableHtml,'>v.v.</th>') && strpos($tableHtml,'>Fahrzeug</th>')<strpos($tableHtml,'>Pal. je Sendung</th>') && strpos($tableHtml,'>Laufzeit</th>')<strpos($tableHtml,'>Fixplatz</th>'),'Spaltenreihenfolge');
foreach (['Relation 01','Abgang / Abholung','Stahlcoils','Ladungssicherung','Besonderheiten','Fixplätze je Werktag','Merkmale','Belgien','3 × Sattelauflieger'] as $text) { ok(!str_contains($flatTable,$text),'Tabelle ohne: '.$text); }
ok(!str_contains($tableHtml,'>gewicht</th>') && !str_contains($tableHtml,'>Gewicht</th>') && !str_contains($tableHtml,'>Lademitteltausch</th>'),'Leere Spalten entfallen');
$tableNoVv=$tableSaved;$tableNoVv['ftl_relations'][0]['vice_versa']='0';$tableNoVv['ftl_relations'][0]['prices'][0]['pallets_per_shipment']='';
$noVvHtml=Renderer::pdfHtml($tableNoVv);
ok(!str_contains($noVvHtml,'v.v.') && !str_contains($noVvHtml,'Pal. je Sendung'),'Ohne vice versa/Paletten: Spalten und Legende entfallen');
$tableSurcharge=$tableSaved;$tableSurcharge['ftl_relations'][0]['adr_display']='surcharge';
ok(str_contains(Renderer::pdfHtml($tableSurcharge),'zzgl. ADR-Zuschlag 12,5 %'),'ADR als Folgezeile wie in der Detailansicht');
$tableNeutral=$tableSaved;$tableNeutral['variant']='neutral';
ok(str_contains(flat(Renderer::pdfHtml($tableNeutral)),'Relation 01') && !str_contains(Renderer::pdfHtml($tableNeutral),'>Empfänger</th>'),'Neutral druckt immer Detail');
ok(str_contains(Renderer::plain($tableSaved),'Relation 1 (Direkt)'),'Textfassung unverändert');
$tableForm=Renderer::formHtml($tableSaved,[],[],[],[],'',$terminals,5,$equipment,$catalog);
ok(str_contains($tableForm,'name="intermodal_pdf_layout" value="table" checked') && str_contains($tableForm,'data-intermodal-direct-visible') && preg_match('~\[prices\]\[0\]\[pallets_per_shipment\]" value="26"~',$tableForm)===1 && preg_match('~\[prices\]\[0\]\[recipient_name\]" value="Maes"~',$tableForm)===1 && str_contains($tableForm,'[prices][__ROW__][recipient_country]"') && str_contains($tableForm,'w-intermodal-price__recipient') && preg_match('~\[prices\]\[0\]\[packages_per_shipment\]" value="1\.104" data-intermodal-quantity~',$tableForm)===1 && str_contains($tableForm,'data-intermodal-money') && !str_contains($tableForm,'w-intermodal-relation__shipment'),'Formular: Auswahl, Empfänger und Mengen je Preiszeile, Vorlage');
ok(str_contains(Renderer::formHtml($empty,[],[],[],[],'',$terminals,5,$equipment,$catalog),'name="intermodal_pdf_layout" value="detail" checked'),'Neuer Baustein: Detail vorbelegt');
// Feste Adresse „Beide“ (Nutzerentscheidungen 27.11.2026): Absender, darunter Empfänger, beide vor der Tabelle, keine Adressspalte.
$bothSide=$tableSaved;$bothSide['ftl_relations'][0]['table_fixed_side']='both';$bothHtml=Renderer::pdfHtml($bothSide);
ok(str_contains($bothHtml,'>Absender</span><br>Werk Linz, Werkstraße 1, 4020 Linz') && str_contains($bothHtml,'>Empfänger</span><br>Lager Köln, Rheinweg 3, 50667 Köln')
    && strpos($bothHtml,'>Absender</span>')<strpos($bothHtml,'>Empfänger</span>') && strpos($bothHtml,'>Empfänger</span>')<strpos($bothHtml,'<table')
    && str_contains($bothHtml,'<div style="margin:2px 0 4mm 0;') && str_contains($bothHtml,'<div style="margin:0 0 10mm 0;') && !str_contains($bothHtml,'margin:5mm 0 0 0'),'Beide: Absender, darunter Empfänger, beide vor der Tabelle');
$bothNoSender=$bothSide;$bothNoSender['ftl_relations'][0]['sender_stops']=[];$bnsHtml=Renderer::pdfHtml($bothNoSender);
ok(!str_contains($bnsHtml,'>Absender</span>') && str_contains($bnsHtml,'<div style="margin:2px 0 10mm 0;') && strpos($bnsHtml,'>Empfänger</span>')<strpos($bnsHtml,'<table'),'Beide ohne Abholadresse: Empfänger vor der Tabelle mit 10 mm');
ok(!str_contains($bothHtml,'>Empfänger</th>') && !str_contains($bothHtml,'>Absender</th>') && !str_contains($bothHtml,'>Land</th>') && !str_contains($bothHtml,'Ort</th>') && !str_contains($bothHtml,'>Maes</td>') && str_contains($bothHtml,'>Preis je LE</th>'),'Beide: keine Adressspalten, Preise bleiben');
ok(Relation::fixedSide(['table_fixed_side'=>'both'])==='both' && Relation::fixedSide(['table_fixed_side'=>'x'])==='sender' && Relation::fixedStopSides('both')===['sender','recipient'] && Relation::fixedStopSides('recipient')===['recipient'],'Beide: Lesen und Seiten');
$bothPost=$rp;$bothPost['table_fixed_side']='both';
$bothSaved=(new Block())->saveData($pdo,$empty,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','intermodal_pdf_layout'=>'table','spot_request_ftl_relations'=>[$bothPost]]);
ok($bothSaved['ftl_relations'][0]['table_fixed_side']==='both' && $bothSaved['ftl_relations'][0]['prices'][0]['recipient_name']==='Maes','Beide gespeichert, Adresswerte je Preis bleiben erhalten');
$bothForm=Renderer::formHtml($bothSide,[],[],[],[],'',$terminals,5,$equipment,$catalog);
ok(str_contains($bothForm,'data-intermodal-fixed-side="both"') && str_contains($bothForm,'[table_fixed_side]" value="both" checked') && str_contains($bothForm,'Zeilen vor der Tabelle, ohne Adressspalte') && substr_count($bothForm,'data-intermodal-price-address')>=8,'Formular: Option Beide und markierte Adressfelder je Preis');
// Lademittel bei Ausgabe „Tabelle“ (Direkt) nicht Pflicht, bei Detail und Neutral weiter Pflicht (Nutzerentscheidung 27.11.2026).
$noEquipment=$rp;$noEquipment['load_equipment_code']='';$noEquipment['trailer']='';
$noEqSaved=(new Block())->saveData($pdo,$empty,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','intermodal_pdf_layout'=>'table','spot_request_ftl_relations'=>[$noEquipment]]);
ok($noEqSaved['ftl_relations'][0]['load_equipment_code']==='' && $noEqSaved['ftl_relations'][0]['load_equipment_label']==='','Tabelle: ohne Lademittel speicherbar');
$noEqHtml=Renderer::pdfHtml($noEqSaved);
ok(!str_contains($noEqHtml,'>Fahrzeug</th>') && !str_contains($noEqHtml,'Sattelauflieger') && str_contains($noEqHtml,'>Preis je LE</th>'),'Tabelle ohne Lademittel: Spalte Fahrzeug entfällt');
ok((new Block())->saveData($pdo,$empty,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','intermodal_pdf_layout'=>'detail','spot_request_ftl_relations'=>[$noEquipment]])['ftl_relations'][0]['load_equipment_label']==='','Direkt/Detail: Lademittel nicht Pflicht');
denies(fn()=>(new Block())->saveData($pdo,$empty,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'neutral','intermodal_pdf_layout'=>'table','spot_request_ftl_relations'=>[$noEquipment]]),'Bitte ein Lademittel');
ok(str_contains($tableForm,'data-intermodal-equipment-required-mark') && str_contains($tableForm,' required data-intermodal-equipment-required'),'Formular: Pflichtkennzeichen schaltbar');
// Lademittel je Preiszeile (Nutzerentscheidung 27.11.2026): leer = Relation, Spalte „Fahrzeug“ je Zeile, zählt zur Eindeutigkeit.
$pePost=$rp;$pk=array_keys($pePost['prices']);$pePost['prices'][$pk[0]]['load_equipment_code']='im_c45';
$peSaved=(new Block())->saveData($pdo,$empty,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','intermodal_pdf_layout'=>'table','spot_request_ftl_relations'=>[$pePost]]);
$pePrices=$peSaved['ftl_relations'][0]['prices'];
ok($pePrices[0]['load_equipment_code']==='IM_C45' && $pePrices[0]['load_equipment_label']==="Container 45'" && $pePrices[1]['load_equipment_code']==='' && $pePrices[1]['load_equipment_label']==='','Lademittel je Preiszeile mit Bezeichnung gespeichert, leer bleibt leer');
$peHtml=Renderer::pdfHtml($peSaved);
ok(str_contains($peHtml,'>Fahrzeug</th>') && str_contains($peHtml,">Container 45&#039;</td>") && str_contains($peHtml,'>Sattelauflieger kranbar</td>'),'Tabelle: Fahrzeug je Zeile, leer = Relation');
$peNoRel=$pePost;$peNoRel['load_equipment_code']='';$peNoRel['trailer']='';
$peNoRelHtml=Renderer::pdfHtml((new Block())->saveData($pdo,$empty,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','intermodal_pdf_layout'=>'table','spot_request_ftl_relations'=>[$peNoRel]]));
ok(str_contains($peNoRelHtml,'>Fahrzeug</th>') && str_contains($peNoRelHtml,">Container 45&#039;</td>") && !str_contains($peNoRelHtml,'Sattelauflieger'),'Ohne Relationslademittel: nur Zeile mit eigenem Lademittel');
$peDetail=$peSaved;$peDetail['pdf_layout']='detail';
ok(!str_contains(Renderer::pdfHtml($peDetail),"Container 45'"),'Detail-PDF unverändert (Lademittel der Relation)');
$dupPrice=['weight'=>'','fixed_slot'=>'0','load_state'=>'na','price'=>'100'];
$dupPost=$rp;$dupPost['prices']=[$dupPrice+['load_equipment_code'=>'IM_SATTEL'],$dupPrice+['load_equipment_code'=>'IM_C45']];
ok(count((new Block())->saveData($pdo,$empty,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','intermodal_pdf_layout'=>'table','spot_request_ftl_relations'=>[$dupPost]])['ftl_relations'][0]['prices'])===2,'Gleiche Eigenschaften, verschiedenes Lademittel erlaubt');
$dupPost['prices'][1]['load_equipment_code']='IM_SATTEL';
denies(fn()=>(new Block())->saveData($pdo,$empty,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','intermodal_pdf_layout'=>'table','spot_request_ftl_relations'=>[$dupPost]]),'Lademittel, Anzahl und Empfänger darf nur einmal');
$badPost=$rp;$badPost['prices'][$pk[0]]['load_equipment_code']='EUR_120X80';
denies(fn()=>(new Block())->saveData($pdo,$empty,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','intermodal_pdf_layout'=>'table','spot_request_ftl_relations'=>[$badPost]]),'Lademittel einer Preiszeile ist nicht mehr verfügbar');
$oldEq=$peSaved;$oldEq['ftl_relations'][0]['prices'][0]['load_equipment_code']='IM_ALT';$oldEq['ftl_relations'][0]['prices'][0]['load_equipment_label']='Altes Lademittel';
$oldPost=$rp;$oldPost['prices'][$pk[0]]['load_equipment_code']='IM_ALT';
ok((new Block())->saveData($pdo,$oldEq,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','intermodal_pdf_layout'=>'table','spot_request_ftl_relations'=>[$oldPost]])['ftl_relations'][0]['prices'][0]['load_equipment_label']==='Altes Lademittel','Deaktiviertes, gespeichertes Lademittel der Preiszeile bleibt speicherbar');
$peForm=Renderer::formHtml($oldEq,[],[],[],[],'',$terminals,5,$equipment,$catalog);
ok(preg_match('~\[prices\]\[0\]\[load_equipment_code\]">\s*<option value="">wie Relation</option>~u',$peForm)===1 && str_contains($peForm,'<option value="IM_ALT" selected>Altes Lademittel (gespeichert)</option>') && str_contains($peForm,'[prices][__ROW__][load_equipment_code]"'),'Formular: Lademittel je Preiszeile, gespeicherter Wert, Vorlage');
// Start-/Zielterminal bei Ausgabe „Tabelle“ nicht Pflicht, bei Detail/Neutral weiter Pflicht (Nutzerentscheidung 27.11.2026).
$noTerm=$rp;$noTerm['from_terminal_id']='';$noTerm['to_terminal_id']='';
$noTermSaved=(new Block())->saveData($pdo,$empty,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','intermodal_pdf_layout'=>'table','spot_request_ftl_relations'=>[$noTerm]]);
ok($noTermSaved['ftl_relations'][0]['from_terminal_id']==='' && $noTermSaved['ftl_relations'][0]['from_terminal']===[] && $noTermSaved['ftl_relations'][0]['to_terminal']===[],'Tabelle: ohne Terminals speicherbar');
$oneTerm=$rp;$oneTerm['to_terminal_id']='';
$oneSaved=(new Block())->saveData($pdo,$empty,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','intermodal_pdf_layout'=>'table','spot_request_ftl_relations'=>[$oneTerm]]);
ok(($oneSaved['ftl_relations'][0]['from_terminal']['name'] ?? '')==='Terminal Wels' && $oneSaved['ftl_relations'][0]['to_terminal']===[],'Tabelle: einzelnes Terminal speicherbar');
$sameTerm=$rp;$sameTerm['to_terminal_id']=$sameTerm['from_terminal_id'];
denies(fn()=>(new Block())->saveData($pdo,$empty,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','intermodal_pdf_layout'=>'table','spot_request_ftl_relations'=>[$sameTerm]]),'zwei unterschiedliche');
$noTermDetail=(new Block())->saveData($pdo,$empty,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','intermodal_pdf_layout'=>'detail','spot_request_ftl_relations'=>[$noTerm]]);
ok($noTermDetail['ftl_relations'][0]['from_terminal']===[],'Direkt/Detail: Terminals nicht Pflicht');
ok(str_contains(Renderer::plain($noTermDetail),'Relation 1 (Direkt)') && !str_contains(Renderer::plain($noTermDetail),'—') && str_contains(Renderer::plain($tableSaved),'Relation 1 (Direkt): Terminal'),'Textfassung ohne Terminals nur „Relation 1 (Direkt)“');
denies(fn()=>(new Block())->saveData($pdo,$empty,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'neutral','intermodal_pdf_layout'=>'table','spot_request_ftl_relations'=>[$noTerm]]),'zwei unterschiedliche');
ok(str_contains(Renderer::pdfHtml($noTermSaved),'>Preis je LE</th>'),'Tabelle ohne Terminals druckbar');
$surNo=App\Services\IntermodalServiceSurcharge::lines(['relation_calculation'=>'per_relation','price_mode'=>'absolute','price_value'=>'10'],$noTermSaved['ftl_relations']);
$surOne=App\Services\IntermodalServiceSurcharge::lines(['relation_calculation'=>'per_relation','price_mode'=>'absolute','price_value'=>'10'],$oneSaved['ftl_relations']);
ok(str_starts_with($surNo[0]['label'],'Relation 01 · ') && !str_contains($surNo[0]['label'],'—') && str_starts_with($surOne[0]['label'],'Relation 01: Terminal Wels'),'Zuschläge: ohne Terminals nur „Relation 01“, mit einem Terminal Route wie bisher');
$termForm=Renderer::formHtml($tableSaved,[],[],[],[],'',$terminals,5,$equipment,$catalog);
ok(substr_count($termForm,'<span data-intermodal-table-optional-mark>*</span>')>=2 && str_contains($termForm,'_terminal_id]" required data-intermodal-table-optional>'),'Formular: Terminal-Pflicht schaltbar');
ok(!str_contains((new App\Views\ViewRenderer())->render('intermodal/terminal-fields',['base'=>'x','relation'=>[],'terminals'=>$terminals]),'data-intermodal-table-optional'),'Andere Verwender der Terminalfelder unverändert');
// Detail-PDF: „Ladeeinheit“ je Preiszeile bei Direkt, leer = Relation; Neutral nur Relation (Nutzerentscheidung 27.11.2026).
$peDetailHtml=Renderer::pdfHtml($peDetail);
ok(str_contains($peDetailHtml,'>Ladeeinheit</th>') && str_contains($peDetailHtml,'>Container 45&#039;</td>') && str_contains($peDetailHtml,'3 × Sattelauflieger kranbar</td>'),'Detail: Ladeeinheit je Zeile (ohne eigene Anzahl nur Lademittel, leer = Relation mit Anzahl)');
$peNeutral=$peDetail;$peNeutral['variant']='neutral';
ok(!str_contains(Renderer::pdfHtml($peNeutral),'Container 45'),'Neutral: Lademittel der Preiszeile ignoriert');
$peDetailNoRel=$peDetail;$peDetailNoRel['ftl_relations'][0]['load_equipment_code']='';$peDetailNoRel['ftl_relations'][0]['load_equipment_label']='';$peDetailNoRel['ftl_relations'][0]['trailer']='';$peDetailNoRel['ftl_relations'][0]['quantity']='';
$pdnHtml=Renderer::pdfHtml($peDetailNoRel);
ok(str_contains($pdnHtml,'>Ladeeinheit</th>') && str_contains($pdnHtml,'>Container 45&#039;</td>'),'Detail ohne Relationslademittel: Spalte aus Preiszeile');
ok(str_contains(Renderer::plain($peDetail),"Container 45' · ") && !str_contains(Renderer::plain($peDetail),"3 × Container"),'Textfassung: Ladeeinheit je Preiszeile');
$priceForm=Renderer::formHtml($peDetail,[],[],[],[],'',$terminals,5,$equipment,$catalog);
ok(str_contains($priceForm,'w-intermodal-price__equipment" data-intermodal-direct-visible>'),'Formular: Preis-Lademittel bei allen Direktangeboten');
// Anzahl je Preiszeile vor dem Lademittel; ohne Lademittel leer statt „Anzahl N“ (Nutzerentscheidungen 27.11.2026).
$qtyPost=$pePost;$qtyPost['prices'][$pk[0]]['load_quantity']=' 2 ';
$qtySaved=(new Block())->saveData($pdo,$empty,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','intermodal_pdf_layout'=>'table','spot_request_ftl_relations'=>[$qtyPost]]);
ok($qtySaved['ftl_relations'][0]['prices'][0]['load_quantity']==='2' && $qtySaved['ftl_relations'][0]['prices'][1]['load_quantity']==='','Anzahl je Preiszeile gespeichert');
$qtyTable=Renderer::pdfHtml($qtySaved);
ok(str_contains($qtyTable,">2 × Container 45&#039;</td>") && str_contains($qtyTable,'>Sattelauflieger kranbar</td>'),'Tabelle: Anzahl vor Lademittel, ohne Anzahl nur Lademittel');
$qtyDetail=$qtySaved;$qtyDetail['pdf_layout']='detail';$qtyDetailHtml=Renderer::pdfHtml($qtyDetail);
ok(str_contains($qtyDetailHtml,">2 × Container 45&#039;</td>") && str_contains($qtyDetailHtml,'3 × Sattelauflieger kranbar</td>'),'Detail: Anzahl der Preiszeile, leere Zeile = Relation');
$qtyRelOnly=$qtySaved;$qtyRelOnly['pdf_layout']='detail';$qtyRelOnly['ftl_relations'][0]['prices'][0]['load_equipment_code']='';$qtyRelOnly['ftl_relations'][0]['prices'][0]['load_equipment_label']='';
ok(str_contains(Renderer::pdfHtml($qtyRelOnly),'>2 × Sattelauflieger kranbar</td>'),'Detail: eigene Anzahl mit Lademittel der Relation');
$noEqDetail=$qtySaved;$noEqDetail['pdf_layout']='detail';$noEqDetail['ftl_relations'][0]['load_equipment_code']='';$noEqDetail['ftl_relations'][0]['load_equipment_label']='';$noEqDetail['ftl_relations'][0]['trailer']='';
foreach ($noEqDetail['ftl_relations'][0]['prices'] as &$np) { $np['load_equipment_code']='';$np['load_equipment_label']=''; } unset($np);
$noEqHtmlD=Renderer::pdfHtml($noEqDetail);
ok(!str_contains($noEqHtmlD,'Anzahl ') && !str_contains($noEqHtmlD,'>Ladeeinheit</th>'),'Ohne Lademittel: kein „Anzahl N“, Spalte Ladeeinheit entfällt');
$dupQty=$rp;$dupQty['prices']=[$dupPrice+['load_equipment_code'=>'IM_SATTEL','load_quantity'=>'1'],$dupPrice+['load_equipment_code'=>'IM_SATTEL','load_quantity'=>'2']];
ok(count((new Block())->saveData($pdo,$empty,['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','spot_request_ftl_relations'=>[$dupQty]])['ftl_relations'][0]['prices'])===2,'Gleiche Eigenschaften, verschiedene Anzahl erlaubt');
$qtyForm=Renderer::formHtml($qtySaved,[],[],[],[],'',$terminals,5,$equipment,$catalog);
ok(preg_match('~w-intermodal-price__load-quantity" data-intermodal-direct-visible><label[^>]*>Anzahl</label><input[^>]*name="spot_request_ftl_relations\[0\]\[prices\]\[0\]\[load_quantity\]" value="2"~u',$qtyForm)===1 && str_contains($qtyForm,'[prices][__ROW__][load_quantity]"'),'Formular: Anzahl je Preiszeile');
echo "intermodal relation extension tests passed\n";
