<?php
declare(strict_types=1);
/*
 * Intermodal-Baustein, „Fixplatz im PDF“ je Relation (Nutzerauftrag 10.11.2026):
 * Checkbox in der Titelzeile „Preise“ (alle Geräte), Standard ein; ausgeschaltet entfallen im PDF die
 * Spalte „Fixplatz“, die Tabelle „Fixplätze je Werktag“ sowie „ohne/mit Fixplatz“ in Textfassung und
 * Zuschlagsbezeichnungen. Ausschalten nur ohne Preis „mit Fixplatz“. Bestand/alte Formulare: ein.
 * „Merkmale im PDF“ je Relation (Nutzerauftrag 10.11.2026): eigene Zeile unter den Merkmal-Checkboxen; aus
 * entfällt die ganze Zeile „Merkmale“ in PDF und Textfassung, ADR-Zuschlag bleibt. Ohne Einstellung (auch
 * Bestand) bei Neutral aus, bei Direkt ein.
 * Synthetische Daten, SQLite, keine Produktivverbindung.
 */
require __DIR__.'/../app/bootstrap.php';
require_once __DIR__.'/support/settings_reader_stub.php';
if (!function_exists('selected')) { function selected(mixed $a,mixed $b): string { return (string)$a===(string)$b ? ' selected' : ''; } }
if (!function_exists('offer_setting_value')) { function offer_setting_value(string $key,mixed $default=null): mixed { return $default; } }

use App\Services\IntermodalBlockService as Block;
use App\Services\IntermodalQuickEntryService as Quick;
use App\Services\IntermodalRelationData as Relation;
use App\Services\IntermodalRenderer as Renderer;
use App\Services\IntermodalServiceSurcharge as Surcharge;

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
$pdo->exec("INSERT INTO freight_pallet_types(code,name,short_label,description,category_codes_json,is_active,sort_order) VALUES ('IM_SATTEL','Sattelauflieger kranbar','','','[\"rail_intermodal\"]',1,10)");
$pdo->exec("CREATE TABLE offer_intermodal_included_services(id INTEGER PRIMARY KEY AUTOINCREMENT,label TEXT NOT NULL,default_quantity TEXT NOT NULL DEFAULT '',is_default INTEGER NOT NULL DEFAULT 0,is_active INTEGER NOT NULL DEFAULT 1,sort_order INTEGER NOT NULL DEFAULT 100,created_by INTEGER,updated_by INTEGER,created_at TEXT,updated_at TEXT)");

$terminals=Quick::terminals($pdo);
$equipment=App\Services\LoadEquipmentCatalogService::optionsForCategory($pdo,'rail_intermodal');
$empty=App\Services\IntermodalOfferService::effectiveData([]);
$relationPost=[
    'quantity'=>'2','load_equipment_code'=>'IM_SATTEL','loading_type'=>'crane','trailer'=>'','from_terminal_id'=>'1','to_terminal_id'=>'2',
    'adr'=>'1','adr_text'=>'UN 1203','adr_surcharge'=>'10','adr_unit'=>'percent','adr_display'=>'surcharge',
    'prices'=>[['weight'=>'bis 24 t','fixed_slot'=>'0','load_state'=>'loaded','price'=>'1.000,00'],['weight'=>'bis 28 t','fixed_slot'=>'0','load_state'=>'empty','price'=>'900']],
    'fixed_slots'=>['mon'=>['export'=>'2','import'=>'1']],
];
$post=static fn(array $changes): array => ['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'neutral','spot_request_ftl_relations'=>[array_replace($relationPost,$changes)]];

// 1) Alte Formulare (ohne Feld) und Bestandsdaten: Fixplatz bleibt im PDF (bisherige Ausgabe).
$old=(new Block())->saveData($pdo,$empty,$post([]));
ok($old['ftl_relations'][0]['pdf_fixed_slot']==='1','Ohne Formularfeld: Fixplatz im PDF eingeschaltet');
$legacyRelation=$old['ftl_relations'][0];unset($legacyRelation['pdf_fixed_slot']);
ok(Relation::view($legacyRelation)['pdf_fixed_slot']==='1' && Relation::showsFixedSlot(Relation::view($legacyRelation)),'Bestand ohne Schlüssel: eingeschaltet');
$oldHtml=Renderer::pdfHtml($old);
ok(preg_match('~<th[^>]*>Ladeeinheit</th><th[^>]*>Gewicht</th><th[^>]*>Fixplatz</th><th[^>]*>Zustand</th><th[^>]*>Preis je LE</th>~u',$oldHtml)===1 && str_contains($oldHtml,'>ohne Fixplatz</td>'),'Eingeschaltet: Spalte Fixplatz wie bisher');

// 2) Ausgeschaltet gespeichert: Spalte, Werktagstabelle und Bezeichnungen entfallen.
$off=(new Block())->saveData($pdo,$old,$post(['pdf_fixed_slot'=>'0']));
ok($off['ftl_relations'][0]['pdf_fixed_slot']==='0','Ausgeschaltet gespeichert');
ok($off['ftl_relations'][0]['fixed_slots']['mon']===['export'=>'2','import'=>'1'],'Erfasste Fixplätze bleiben gespeichert');
$html=Renderer::pdfHtml($off);
ok(!str_contains($html,'Fixplatz') && !str_contains($html,'Fixplätze'),'PDF ohne jeden Fixplatz-Text');
ok(preg_match('~<th[^>]*>Ladeeinheit</th><th[^>]*>Gewicht</th><th[^>]*>Zustand</th><th[^>]*>Preis je LE</th></tr><tr><td colspan="4"[^>]*><hr ~u',$html)===1,'Spalten Ladeeinheit | Gewicht | Zustand | Preis mit Kopflinie');
ok(preg_match('~>bis 24 t</td><td[^>]*>load</td><td class="pdf-table-numeric"~u',$html)===1,'Zeile ohne Fixplatz-Zelle');
ok(str_contains($html,'zzgl. ADR-Zuschlag 10 %') && preg_match('~<td colspan="3"[^>]*>zzgl. ADR-Zuschlag~u',$html)===1,'ADR-Folgezeile über die verbleibenden Textspalten');
$plain=Renderer::plain($off);
ok(!str_contains($plain,'Fixplatz') && !str_contains($plain,'Fixplätze') && str_contains($plain,'2 × Sattelauflieger kranbar · bis 24 t · load: € 1.000,00'),'Textfassung ohne Fixplatz: '.$plain);
$item=['title'=>'Infrastrukturbeitrag','service_type'=>'surcharge','price_mode'=>'percent_freight','price_value'=>'3.00',Surcharge::KEY=>Surcharge::PER_RELATION];
$lines=Surcharge::lines($item,$off['ftl_relations']);
ok($lines[0]['label']==='Relation 01: Terminal Wels → Terminal Duisburg · bis 24 t · load' && $lines[0]['amount']==='€ 30,00','Zuschlagsbezeichnung ohne Fixplatz: '.json_encode($lines[0],JSON_UNESCAPED_UNICODE));
ok(str_contains(Surcharge::lines($item,$old['ftl_relations'])[0]['label'],'· ohne Fixplatz ·'),'Eingeschaltet: Zuschlagsbezeichnung unverändert');

// 3) Ausgeschaltet bleibt „mit Fixplatz“ ohne Sperre wählbar (Nutzerentscheidung 10.11.2026); eingeschaltet weiterhin speicherbar.
$mixed=['prices'=>[['weight'=>'','fixed_slot'=>'0','load_state'=>'loaded','price'=>'1'],['weight'=>'','fixed_slot'=>'1','load_state'=>'loaded','price'=>'2']]];
$mixedOff=(new Block())->saveData($pdo,$off,$post($mixed+['pdf_fixed_slot'=>'0']));
ok($mixedOff['ftl_relations'][0]['pdf_fixed_slot']==='0' && array_column($mixedOff['ftl_relations'][0]['prices'],'fixed_slot')===['0','1'],'Ausgeschaltet mit Preis „mit Fixplatz“ speicherbar, Auswahl bleibt gespeichert');
$mixedHtml=Renderer::pdfHtml($mixedOff);
ok(!str_contains($mixedHtml,'Fixplatz') && !str_contains($mixedHtml,'Fixplätze') && str_contains($mixedHtml,'€ 1,00') && str_contains($mixedHtml,'€ 2,00'),'PDF: beide Preise, ohne Fixplatz-Spalte und ohne Werktagstabelle');
ok(!str_contains(Renderer::plain($mixedOff),'Fixplatz'),'Textfassung ohne Fixplatz');
ok((new Block())->saveData($pdo,$off,$post($mixed+['pdf_fixed_slot'=>'1']))['ftl_relations'][0]['pdf_fixed_slot']==='1','Eingeschaltet mit Fixplatz-Preis speicherbar');

// 4) Randfall ohne jede Textspalte: nur Preisspalte, keine Division durch null.
$bare=$off;$bare['ftl_relations'][0]=array_replace($bare['ftl_relations'][0],['quantity'=>'','load_equipment_label'=>'','load_equipment_code'=>'','trailer'=>'','adr'=>'1','prices'=>[['weight'=>'','fixed_slot'=>'0','load_state'=>'na','price'=>'500']]]);
$bareHtml=Renderer::pdfHtml($bare);
ok(preg_match('~<thead><tr><th class="pdf-table-numeric" style="width:100%;~u',$bareHtml)===1 && !str_contains($bareHtml,'colspan="0"') && str_contains($bareHtml,'zzgl. ADR-Zuschlag 10 % € 50,00'),'Nur Preisspalte inkl. ADR-Zeile');

// 5) Formular: Checkbox in der Titelzeile „Preise“, Hidden-Wert 0, Zustand aus den Daten, Vorlage eingeschaltet.
$form=Renderer::formHtml($off,[],[],[],[],'',$terminals,5,$equipment,[]);
ok(preg_match('~<div class="wc-table-heading w-intermodal-relation__docked-heading">\s*<h5 class="wc-table-heading__title">Preise</h5>\s*<div class="wc-actions w-intermodal-relation__pdf-switches">\s*<input type="hidden" name="spot_request_ftl_relations\[0\]\[pdf_fixed_slot\]" value="0">\s*<label class="wc-check"><input class="wc-check__control" type="checkbox" name="spot_request_ftl_relations\[0\]\[pdf_fixed_slot\]" value="1" data-intermodal-pdf-fixed-slot><span class="wc-check__text">Fixplatz im PDF</span></label>~u',$form)===1,'Formular: ausgeschaltete Checkbox in der Titelzeile');
ok(preg_match('~name="spot_request_ftl_relations\[__FTL_INDEX__\]\[pdf_fixed_slot\]" value="1" checked data-intermodal-pdf-fixed-slot~u',$form)===1,'Vorlage neuer Relationen: eingeschaltet');
// Seit 26.11.2026 Preisposition als Formularkarte mit sichtbaren Feldlabels in fester Reihenfolge.
ok(str_contains($form,'data-intermodal-price-row') && str_contains($form,'>Gewicht</label>') && strpos($form,'>Gewicht</label>')<strpos($form,'>Fixplatz</label>') && strpos($form,'>Fixplatz</label>')<strpos($form,'>Zustand</label>'),'Feldreihenfolge der Preisposition');
$onForm=Renderer::formHtml($old,[],[],[],[],'',$terminals,5,$equipment,[]);
ok(preg_match('~name="spot_request_ftl_relations\[0\]\[pdf_fixed_slot\]" value="1" checked~u',$onForm)===1,'Eingeschaltet gespeichert: Checkbox gesetzt');

// 6) Merkmale im PDF.
$directPost=static fn(array $changes): array => ['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'direct','spot_request_ftl_relations'=>[array_replace($relationPost,['aviso'=>'1','sender_stops'=>[['name'=>'Werk Linz','city'=>'Linz','country'=>'AT']]],$changes)]];
$direct=(new Block())->saveData($pdo,$empty,$directPost([]));
ok(!array_key_exists('pdf_features',$direct['ftl_relations'][0]),'Ohne Formularfeld keine gespeicherte Einstellung');
$dHtml=Renderer::pdfHtml($direct);
ok(str_contains($dHtml,'>Merkmale</td>') && str_contains($dHtml,'Gefahrengut (ADR): UN 1203 · Zustellung B2B · Aviso · kein Palettentausch'),'Direkt ohne Einstellung: Merkmale wie bisher');
ok(str_contains(Renderer::plain($direct),'ADR: UN 1203'),'Direkt: Textfassung mit ADR');
$dOff=(new Block())->saveData($pdo,$direct,$directPost(['pdf_features'=>'0']));
ok($dOff['ftl_relations'][0]['pdf_features']==='0','Direkt ausgeschaltet gespeichert');
$dOffHtml=Renderer::pdfHtml($dOff);
ok(!str_contains($dOffHtml,'Merkmale') && !str_contains($dOffHtml,'UN 1203') && !str_contains($dOffHtml,'Zustellung B2') && !str_contains($dOffHtml,'Aviso') && !str_contains($dOffHtml,'Palettentausch'),'Direkt aus: ganze Zeile Merkmale entfällt');
ok(str_contains($dOffHtml,'zzgl. ADR-Zuschlag 10 %') && str_contains($dOffHtml,'€ 100,00'),'ADR-Zuschlag bleibt in der Preistabelle');
ok(!str_contains(Renderer::plain($dOff),'UN 1203'),'Textfassung ohne ADR-Merkmal');
// Neutral-Bestand ohne Einstellung: aus; ausdrücklich eingeschaltet: Merkmale (ohne B2B/B2C) wie bisher.
ok(!array_key_exists('pdf_features',$old['ftl_relations'][0]) && !str_contains($oldHtml,'>Merkmale</td>') && !str_contains($oldHtml,'Gefahrengut'),'Neutral ohne Einstellung (Bestand): keine Merkmale');
ok(!str_contains(Renderer::plain($old),'ADR: UN 1203'),'Neutral ohne Einstellung: Textfassung ohne ADR');
$nOn=(new Block())->saveData($pdo,$old,$post(['pdf_features'=>'1']));
$nOnHtml=Renderer::pdfHtml($nOn);
ok(str_contains($nOnHtml,'>Merkmale</td>') && str_contains($nOnHtml,'Gefahrengut (ADR): UN 1203 · kein Aviso · kein Palettentausch') && !str_contains($nOnHtml,'Zustellung B2'),'Neutral eingeschaltet: Merkmale ohne B2B/B2C');
// Formular: eigene Zeile, Vorbelegung je Variante, Vorlage nach Variante des Bausteins.
$featureRow='~</div>\s*<div class="wc-actions w-intermodal-relation__flags">\s*<input type="hidden" name="spot_request_ftl_relations\[0\]\[pdf_features\]" value="0">\s*<label class="wc-check"><input class="wc-check__control" type="checkbox" name="spot_request_ftl_relations\[0\]\[pdf_features\]" value="1"( checked)? data-intermodal-pdf-features><span class="wc-check__text">Merkmale im PDF</span></label>\s*</div>~u';
ok(preg_match($featureRow,Renderer::formHtml($direct,[],[],[],[],'',$terminals,5,$equipment,[]),$m)===1 && ($m[1] ?? '')===' checked','Direkt: eigene Zeile, eingeschaltet');
$neutralForm=Renderer::formHtml($old,[],[],[],[],'',$terminals,5,$equipment,[]);
ok(preg_match($featureRow,$neutralForm,$m)===1 && ($m[1] ?? '')==='','Neutral-Bestand: ausgeschaltet');
ok(preg_match('~name="spot_request_ftl_relations\[__FTL_INDEX__\]\[pdf_features\]" value="1" data-intermodal-pdf-features~u',$neutralForm)===1,'Neutral: Vorlage neuer Relationen ausgeschaltet');
ok(preg_match('~\[pdf_features\]" value="1" checked data-intermodal-pdf-features~u',Renderer::formHtml($nOn,[],[],[],[],'',$terminals,5,$equipment,[]))===1,'Neutral ausdrücklich eingeschaltet bleibt eingeschaltet');

echo "intermodal pdf fixed slot and features test passed\n";
