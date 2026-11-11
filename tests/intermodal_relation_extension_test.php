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
ok($legacyView['prices']===[['weight'=>'','fixed_slot'=>'0','load_state'=>'na','price'=>'1.250,50']] && $legacyView['load_equipment_label']==='Megatrailer' && $legacyView['legacy_trailer']==='Megatrailer','Bestandsabbildung beim Lesen');
$legacyForm=Renderer::formHtml($legacy,[],[],[],[],'',$terminals,5,$equipment,$catalog);
ok(str_contains($legacyForm,'Bisher gespeichert: Megatrailer') && str_contains($legacyForm,'value="1.250,50"'),'Bestandswerte im Formular sichtbar');
ok(!str_contains(substr($legacyForm,0,strpos($legacyForm,'js-spot-ftl-relation-template')),'value="Kranhub"'),'Bestehende Relationen erhalten keine nachträgliche Standardvorbelegung');
$legacyPdf=Renderer::pdfHtml($legacy);
ok(str_contains($legacyPdf,'Megatrailer') && str_contains($legacyPdf,'€ 1.250,50') && str_contains(flat($legacyPdf),'Terminal Wels → Terminal Duisburg'),'Bestandsrelation im PDF unverändert lesbar');

// Ein vor der Umstellung geöffnetes Formular (nur price/trailer) bleibt speicherbar.
$oldPost=['intermodal_ftl_quick_present'=>'1','spot_request_ftl_relations'=>[[ 'quantity'=>'2','trailer'=>'Megatrailer','price'=>'1.250,50','loading_type'=>'side','from_terminal_id'=>'2','to_terminal_id'=>'1','sender_stops'=>[['name'=>'Werk','city'=>'Linz','country'=>'AT']]]]];
$oldSaved=(new Block())->saveData($pdo,$legacy,$oldPost);
ok($oldSaved['ftl_relations'][0]['prices']===[['weight'=>'','fixed_slot'=>'0','load_state'=>'na','price'=>'1.250,50']] && $oldSaved['variant']==='direct','Altes Formular: Preis und Variante bleiben erhalten');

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
ok($r['prices']===[['weight'=>'','fixed_slot'=>'0','load_state'=>'loaded','price'=>'1.000,00'],['weight'=>'','fixed_slot'=>'1','load_state'=>'empty','price'=>'800']],'Leere Preiszeilen werden verworfen');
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
foreach (['Relation 01','Terminal Wels ⇄ Terminal Duisburg','Werk Linz','Lager Köln','Sattelauflieger kranbar','Kranbeladung','Stahlcoils','48 Stunden','UN 1203',
    '>ohne Fixplatz</td>','>load</td>','€ 1.125,00','inkl. ADR-Zuschlag 12,5 %','>mit Fixplatz</td>','>empty</td>','€ 900,00','Fixplätze je Werktag','Export (Terminal Wels → Terminal Duisburg)','Import (Terminal Duisburg → Terminal Wels)',
    '2 × Kranhub · Gestellung Leerequipment','Ladungssicherung','Sicherung nach AN-2026-0815','Besonderheiten','Wochenendzustellung nach Absprache','pdf-table-numeric','Gefahrengut (ADR)'] as $text) {
    ok(str_contains($html,$text)||str_contains(flat($html),$text),'PDF enthält: '.$text);
}
ok($calls===2,'Beide Texte über den Variablen-Renderer');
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
denies(fn()=>(new Block())->saveData($pdo,$saved,$with(['prices'=>[['weight'=>'bis 24 t','fixed_slot'=>'0','load_state'=>'loaded','price'=>'1'],['weight'=>'BIS 24 T','fixed_slot'=>'0','load_state'=>'loaded','price'=>'2']]])),'Gewicht, Fixplatz und Zustand');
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
ok(preg_match('~\[prices\]\[0\]\[weight\]" value="bis 24 t"~',$weightForm)===1 && str_contains($weightForm,'[prices][__ROW__][weight]"') && str_contains($weightForm,'<th scope="col">Gewicht</th><th scope="col">Fixplatz</th><th scope="col">Zustand</th>'),'Formular: Spalte Gewicht vor Fixplatz, Wert und Vorlage');

// Neutral: Vor- und Nachlauf entfallen im PDF und werden nicht gespeichert, wenn das Formular sie nicht sendet.
$neutralPost=$post;$neutralPost['intermodal_variant']='neutral';unset($neutralPost['spot_request_ftl_relations'][0]['sender_stops'],$neutralPost['spot_request_ftl_relations'][0]['recipient_stops']);
$neutral=(new Block())->saveData($pdo,$saved,$neutralPost);
ok($neutral['variant']==='neutral' && $neutral['ftl_relations'][0]['sender_stops']===[],'Neutral gespeichert, ohne Vor-/Nachlauf');
$neutralHtml=Renderer::pdfHtml($neutral);
ok(str_contains($neutralHtml,'Relation 01') && !str_contains($neutralHtml,'Intermodal Neutral') && !str_contains($neutralHtml,'Abgang / Abholung') && !str_contains($neutralHtml,'Werk Linz'),'Neutral-PDF ohne Vor-/Nachlauf');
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
echo "intermodal relation extension tests passed\n";
