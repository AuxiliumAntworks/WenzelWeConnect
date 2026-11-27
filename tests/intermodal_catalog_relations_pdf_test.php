<?php
declare(strict_types=1);
/*
 * Intermodal-Baustein, Haken „Mögliche Relationen im PDF ausgeben“ (Nutzerauftrag 25.11.2026):
 * alle aktiven Relationen aus dem Katalog (Einstellungen → Intermodal-Umschlagplätze), Abbild beim Speichern,
 * Ausgabe am Ende des Bausteins (Relation | Abfahrten | Laufzeit, leere Spalten entfallen, Hinweis darunter),
 * alle Mandanten/Vorlagen. Vorbelegung: neue Bausteine an, gespeicherte ohne Wert aus.
 * Synthetische Daten, SQLite, keine Produktivverbindung.
 */
require __DIR__.'/../app/bootstrap.php';
require_once __DIR__.'/support/settings_reader_stub.php';
if (!function_exists('selected')) { function selected(mixed $a,mixed $b): string { return (string)$a===(string)$b ? ' selected' : ''; } }
if (!function_exists('offer_setting_value')) { function offer_setting_value(string $key,mixed $default=null): mixed { return $default; } }

use App\Services\IntermodalBlockService as Block;
use App\Services\IntermodalRenderer as Renderer;
use App\Services\IntermodalTerminalRelationCatalog as Catalog;
use App\Views\IntermodalRelationPdfRenderer as Pdf;

function ok(bool $value,string $message): void { if(!$value) throw new RuntimeException('FEHLER: '.$message); }

$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$pdo->exec('CREATE TABLE offer_intermodal_terminals(id INTEGER PRIMARY KEY,name TEXT,street TEXT,zip TEXT,city TEXT,country_code TEXT,is_active INTEGER)');
$pdo->exec("INSERT INTO offer_intermodal_terminals VALUES(1,'Terminal Wels (Österreich)','','4600','Wels','AT',1),(2,'Terminal Duisburg (Deutschland)','','47119','Duisburg','DE',1),(3,'Terminal Batajnica (Serbien)','','','Belgrad','RS',1),(4,'Terminal Werndorf (Österreich)','','','Werndorf','AT',0)");
$pdo->exec('CREATE TABLE freight_pallet_types(id INTEGER PRIMARY KEY,code TEXT,name TEXT,short_label TEXT,description TEXT,category_codes_json TEXT,is_active INTEGER,sort_order INTEGER,length_cm REAL,width_cm REAL)');
$pdo->exec("INSERT INTO freight_pallet_types(code,name,short_label,description,category_codes_json,is_active,sort_order) VALUES ('IM_SATTEL','Sattelauflieger kranbar','','','[\"rail_intermodal\"]',1,10)");
$pdo->exec("CREATE TABLE offer_intermodal_included_services(id INTEGER PRIMARY KEY AUTOINCREMENT,label TEXT NOT NULL,default_quantity TEXT NOT NULL DEFAULT '',is_default INTEGER NOT NULL DEFAULT 0,is_active INTEGER NOT NULL DEFAULT 1,sort_order INTEGER NOT NULL DEFAULT 100,created_by INTEGER,updated_by INTEGER,created_at TEXT,updated_at TEXT)");

$relationPost=['quantity'=>'1','load_equipment_code'=>'IM_SATTEL','loading_type'=>'crane','trailer'=>'','from_terminal_id'=>'1','to_terminal_id'=>'2',
    'prices'=>[['weight'=>'','fixed_slot'=>'0','load_state'=>'loaded','price'=>'1.000,00']]];
$post=static fn(array $extra=[]): array => ['intermodal_ftl_quick_present'=>'1','intermodal_variant'=>'neutral','spot_request_ftl_relations'=>[$relationPost]]+$extra;
$checked=['intermodal_catalog_relations_present'=>'1','intermodal_catalog_relations_pdf'=>'1'];
$unchecked=['intermodal_catalog_relations_present'=>'1'];
$empty=App\Services\IntermodalOfferService::effectiveData([]);

// 1) Ohne Katalogtabelle (Migration 540 fehlt): Speichern funktioniert, leeres Abbild, kein PDF-Block.
$noTable=(new Block())->saveData($pdo,$empty,$post($checked));
ok($noTable['catalog_relations_pdf']===true && $noTable['catalog_relations']===[],'Ohne Migration: Haken gespeichert, Abbild leer');
ok(!str_contains(Renderer::pdfHtml($noTable),'Mögliche Relationen'),'Ohne Abbild keine Überschrift');

$pdo->exec("CREATE TABLE offer_intermodal_terminal_relations(id INTEGER PRIMARY KEY,from_terminal_id INTEGER,to_terminal_id INTEGER,vice_versa INTEGER,departures TEXT,transit_time TEXT,notes TEXT,sort_order INTEGER,is_active INTEGER,created_by INTEGER,updated_by INTEGER,created_at TEXT,updated_at TEXT)");
$notes='{"time":1,"blocks":[{"type":"paragraph","data":{"text":"Abfahrt nur Mo &amp; Do"}}],"version":"2.31.6"}';
// Abfahrten mehrzeilig über Editor.js (Optimierung 25.11.2026); Relation 1 bleibt Bestandstext.
$departures='{"time":1,"blocks":[{"type":"paragraph","data":{"text":"Woche A: 1 x wöchentlich<br>Woche B: 2 x wöchentlich"}}],"version":"2.31.6"}';
$pdo->exec("INSERT INTO offer_intermodal_terminal_relations VALUES
 (1,2,1,1,'4 x wöchentlich','A auf C',NULL,100,1,1,1,'x','x'),
 (2,4,3,1,".$pdo->quote($departures).",'',".$pdo->quote($notes).",200,1,1,1,'x','x'),
 (3,1,3,0,'','',NULL,50,0,1,1,'x','x')");
$snapshot=Catalog::snapshot($pdo);
ok(array_column($snapshot,'relation_id')===[1,2],'Abbild: nur aktive Relationen in Katalog-Sortierung (inaktive Relation 3 fehlt, inaktives Terminal zählt nicht)');

// 2) Speichern mit Haken: Abbild + PDF-Tabelle am Ende des Bausteins.
$saved=(new Block())->saveData($pdo,$noTable,$post($checked));
ok($saved['catalog_relations_pdf']===true && count($saved['catalog_relations'])===2 && $saved['catalog_relations_saved_at']!=='','Abbild beim Speichern übernommen');
$html=Renderer::pdfHtml($saved);
$pos=mb_strpos($html,'Mögliche Relationen');
ok($pos!==false && $pos>mb_strpos($html,'Relation 01'),'Block steht am Ende nach den Komplettladung-Relationen');
ok(preg_match('~<th[^>]*>Relation</th><th[^>]*>v\.v\.</th><th[^>]*>Abfahrten</th><th[^>]*>Laufzeit</th></tr><tr><td colspan="4"[^>]*><hr ~u',$html)===1,'Spalten Relation | v.v. | Abfahrten | Laufzeit mit Kopflinie');
ok(preg_match('~>Duisburg \(Deutschland\)&nbsp; <span style="font-weight:bold;">&#8644;</span> &nbsp;Wels \(Österreich\)</td><td style="[^"]*">v\.v\.</td>~u',$html)===1,'vice versa mit ⇄, ohne „Terminal“ (Optimierung 25.11.2026)');
$table=mb_substr($html,mb_strpos($html,'Mögliche Relationen'));
ok(!str_contains($table,'Terminal') && str_contains($html,'Terminal Wels (Österreich)'),'„Terminal“ nur in der Tabelle „Mögliche Relationen“ weggelassen, Relationskopf unverändert');
ok(!str_contains($table,'vice versa</td>') && preg_match('~</tbody></table><div style="[^"]*">v\.v\. \.\.\. vice versa</div>$~u',$html)===1,'„v.v.“ in der Tabelle, Legende darunter');
ok(str_ends_with(Renderer::plain($saved),"\nv.v. ... vice versa"),'Textfassung mit Legende');
$oneWay=$saved;foreach ($oneWay['catalog_relations'] as &$row) { $row['vice_versa']=false; } unset($row);
$oneWayHtml=Pdf::html($oneWay,App\Services\IntermodalQuickEntryService::relations($oneWay),null,[]);
ok(!str_contains($oneWayHtml,'v.v.') && !str_contains($oneWayHtml,'>v.v.</th>') && str_contains($oneWayHtml,'&#8594;') && !str_contains(Renderer::plain($oneWay),'v.v.'),'Ohne vice versa: keine Abkürzung, keine Legende');
ok(preg_match('~<th[^>]*padding-right:0;text-align:right;">Laufzeit</th>~u',$html)===1 && preg_match('~text-align:right;">A auf C</td>~u',$html)===1,'Laufzeit rechtsbündig (Kopf und Werte)');
ok(str_contains($html,'>4 x wöchentlich</td>') && str_contains($html,'>A auf C</td>'),'Abfahrten/Laufzeit');
ok(preg_match('~<td colspan="4"[^>]*>.*Abfahrt nur Mo &amp; Do~us',$html)===1,'Hinweis als Zeile darunter');
ok(preg_match('~<td style="[^"]*padding:4px 7px;[^"]*"><p style="margin:0;">Woche A: 1 x wöchentlich<br ?/?>Woche B: 2 x wöchentlich</p></td>~u',$html)===1,'Abfahrten mit Zeilenumbruch (Editor.js)');
ok(str_contains($html,'>4 x wöchentlich</td>'),'Bestandstext Abfahrten unverändert einzeilig');
$plain=Renderer::plain($saved);
ok(str_contains($plain,"Mögliche Relationen:\n- Duisburg (Deutschland) ⇄ Wels (Österreich) v.v. · Abfahrten: 4 x wöchentlich · Laufzeit: A auf C"),'Textfassung: '.$plain);
ok(str_contains($plain,'- Werndorf (Österreich) ⇄ Batajnica (Serbien) v.v. · Abfahrten: Woche A: 1 x wöchentlich / Woche B: 2 x wöchentlich · Abfahrt nur Mo & Do'),'Textfassung mit mehrzeiligen Abfahrten und Hinweis: '.$plain);

// 3) Leere Spalten entfallen.
$noTransit=$saved;foreach ($noTransit['catalog_relations'] as &$row) { $row['transit_time']=''; } unset($row);
$h=Pdf::html($noTransit,App\Services\IntermodalQuickEntryService::relations($noTransit),null,[]);
ok(preg_match('~<th[^>]*>Relation</th><th[^>]*>v\.v\.</th><th[^>]*>Abfahrten</th></tr><tr><td colspan="3"~u',$h)===1 && !str_contains($h,'>Laufzeit</th>'),'Laufzeit-Spalte entfällt, wenn leer');

// 4) Katalogänderung wirkt erst nach erneutem Speichern (Abbild, kein Live-Lesen).
$pdo->exec("UPDATE offer_intermodal_terminal_relations SET departures='täglich' WHERE id=1");
ok(str_contains(Renderer::pdfHtml($saved),'>4 x wöchentlich</td>') && !str_contains(Renderer::pdfHtml($saved),'täglich'),'PDF unverändert bis zum Speichern');
$resaved=(new Block())->saveData($pdo,$saved,$post($checked));
ok(str_contains(Renderer::pdfHtml($resaved),'>täglich</td>'),'Nach erneutem Speichern aktueller Stand');

// 5) Haken aus: kein Block; Abbild bleibt gespeichert. Alte Formulare ohne Feld behalten den Wert.
$off=(new Block())->saveData($pdo,$resaved,$post($unchecked));
ok($off['catalog_relations_pdf']===false && !str_contains(Renderer::pdfHtml($off),'Mögliche Relationen') && !str_contains(Renderer::plain($off),'Mögliche Relationen'),'Haken aus: keine Ausgabe');
ok((new Block())->saveData($pdo,$saved,$post())['catalog_relations_pdf']===true,'Ohne Formularfeld bleibt gespeicherter Wert');

// 5b) Seitenumbruch für „Mögliche Relationen“ (Nutzerauftrag 25.11.2026): gleiche 4 Optionen, Standard „Kein Umbruch“.
$marker=App\Views\OfferContentRenderer::pageBreakHtml();
ok($saved['catalog_relations_page_break']==='none' && !str_contains(Renderer::pdfHtml($saved),'WENZEL_PDF_PAGEBREAK'),'Standard: kein Umbruch, PDF unverändert');
$legacyBreak=$saved;unset($legacyBreak['catalog_relations_page_break']);
ok(Renderer::pdfHtml($legacyBreak)===Renderer::pdfHtml($saved),'Bestand ohne Schlüssel = kein Umbruch');
$withBreak=static fn(string $value): array => (new Block())->saveData($pdo,$saved,$post($checked+['intermodal_catalog_relations_page_break'=>$value]));
foreach (['before'=>[1,true,false],'after'=>[1,false,true],'both'=>[2,true,true]] as $value=>[$count,$before,$after]) {
    $d=$withBreak($value);$h=Renderer::pdfHtml($d);$p=mb_strpos($h,'Mögliche Relationen');
    ok($d['catalog_relations_page_break']===$value && substr_count($h,'WENZEL_PDF_PAGEBREAK')===$count,'Umbruch '.$value.': Anzahl');
    ok(($before ? str_contains(mb_substr($h,0,$p),$marker) : !str_contains(mb_substr($h,0,$p),$marker)) && ($after ? str_ends_with($h,$marker) : !str_ends_with($h,$marker)),'Umbruch '.$value.': Position');
    ok(str_contains($h,'margin:'.($before ? '0' : '12px').' 0 0 0;font-size:9.6pt;"><thead><tr><td colspan'),'Umbruch '.$value.': Abstand oben');
}
ok($withBreak('ungültig')['catalog_relations_page_break']==='none','Ungültiger Wert = kein Umbruch');
// Kein doppelter Umbruch nach „Nach der Relation“ der letzten Relation.
$both=$withBreak('before');$both['ftl_relations'][0]['relation_page_break']='after';
ok(substr_count(Renderer::pdfHtml($both),'WENZEL_PDF_PAGEBREAK')===1,'Kein doppelter Umbruch nach Relation-Umbruch');
// Haken aus: kein Umbruch.
$offBreak=(new Block())->saveData($pdo,$saved,$post($unchecked+['intermodal_catalog_relations_page_break'=>'both']));
ok(!str_contains(Renderer::pdfHtml($offBreak),'WENZEL_PDF_PAGEBREAK'),'Ohne Ausgabe kein Umbruch');
ok(!str_contains(Renderer::plain($withBreak('both')),'WENZEL'),'Textfassung ohne Umbruchmarker');

// 6) Bestand ohne Schlüssel: keine Ausgabe.
$legacy=$saved;unset($legacy['catalog_relations_pdf']);
ok(!str_contains(Renderer::pdfHtml($legacy),'Mögliche Relationen'),'Bestand ohne Schlüssel: aus');

// 7) Editor: Vorbelegung neue Bausteine an, gespeicherte ohne Wert aus, gespeicherter Wert gewinnt; Vorschau.
$form=static fn(array $data): string => Renderer::formHtml($data,[],[],[],[],'',App\Services\IntermodalQuickEntryService::terminals($pdo),0,[],[],[],Catalog::snapshot($pdo));
$checkedBox='name="intermodal_catalog_relations_pdf" value="1" checked';
// Seit 26.11.2026: neuer Baustein mit Direkt (Standard) aus, mit Neutral an; Haken mit Variantenmarker für den Editorwechsel.
ok(!str_contains($form($empty),$checkedBox) && str_contains($form($empty),'name="intermodal_catalog_relations_pdf" value="1" data-intermodal-catalog-pdf'),'Neuer Baustein Direkt: Haken aus');
ok(str_contains($form(['variant'=>'neutral']+$empty),$checkedBox.' data-intermodal-catalog-pdf'),'Neuer Baustein Neutral: Haken gesetzt');
ok(str_contains($form(['variant'=>'direct','catalog_relations_pdf'=>true]+$empty),$checkedBox),'Direkt mit gespeichertem Haken bleibt an (von Hand änderbar)');
ok(!str_contains($form($legacy),$checkedBox) && str_contains($form($legacy),'name="intermodal_catalog_relations_pdf"'),'Gespeicherter Baustein ohne Wert: Haken aus');
ok(!str_contains($form($off),$checkedBox) && str_contains($form($saved),$checkedBox),'Gespeicherter Wert wird angezeigt');
$preview=$form($saved);
ok(str_contains($preview,'Terminal Duisburg (Deutschland) ↔ Terminal Wels (Österreich)') && str_contains($preview,'täglich · A auf C') && str_contains($preview,'Im Angebot übernommen am'),'Vorschau mit aktuellem Katalog und Übernahmezeitpunkt');
$pdo->exec('DELETE FROM offer_intermodal_terminal_relations');
ok(str_contains($form($saved),'Im Katalog sind keine aktiven Relationen gepflegt.'),'Leerer Zustand');

$formBreak=$form($withBreak('after'));
ok(str_contains($formBreak,'name="intermodal_catalog_relations_page_break"') && str_contains($formBreak,'<option value="after" selected>Nach „Mögliche Relationen“</option>') && str_contains($form($empty),'<option value="none" selected>Kein Umbruch</option>'),'Editor: Auswahl Seitenumbruch mit gespeichertem Wert, Standard kein Umbruch');
echo "intermodal catalog relations pdf test passed\n";
