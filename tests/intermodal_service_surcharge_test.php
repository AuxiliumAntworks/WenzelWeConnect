<?php
declare(strict_types=1);
/*
 * Intermodal-Zuschläge aus dem Leistungskatalog (Nutzerauftrag 05.11.2026, Konzept fünfte Runde):
 * Frachtart „Intermodal“ der Leistungsgruppe, Vorgabe/Angebotswert „nur ausweisen“ bzw. „je Relation
 * berechnen“, Berechnung je Relation und Preisvariante (Basis Relationspreis, % mit Mindestwert, € je
 * Preisvariante), Ausgabe als Folgezeilen der Zuschlagstabelle (HTML und Textfallback).
 * Synthetische Daten, SQLite, keine Produktivverbindung.
 */
require __DIR__.'/../app/bootstrap.php';
require_once __DIR__.'/support/settings_reader_stub.php';
if (!function_exists('selected')) { function selected(mixed $a,mixed $b): string { return (string)$a===(string)$b ? ' selected' : ''; } }
if (!function_exists('offer_setting_value')) { function offer_setting_value(string $key,mixed $default=null): mixed { return $default; } }

use App\Services\IntermodalServiceSurcharge as Surcharge;
use App\Services\OfferServiceOptionsService as Options;
use App\Views\OfferServiceOptionsRenderer as OptionsRenderer;

function ok(bool $value,string $message): void { if(!$value) throw new RuntimeException('FEHLER: '.$message); }
function flat(string $html): string { return trim(preg_replace('/\s+/u',' ',str_replace("\u{00A0}",' ',html_entity_decode(strip_tags(str_replace('<',' <',$html)),ENT_QUOTES|ENT_HTML5,'UTF-8')))); }

$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);

// 1) Rechenart je Parameter: Prozent- und Euro-Parameter rechnen, übrige bleiben reine Ausweisung.
ok(Surcharge::calculationKind('percent_freight')==='percent' && Surcharge::calculationKind('percent')==='percent'
    && Surcharge::calculationKind('percent_freight_surcharge')==='percent','Prozentparameter');
ok(Surcharge::calculationKind('absolute')==='eur','Euro-Parameter');
ok(Surcharge::calculationKind('custom_eur_'.str_repeat('a',24))==='eur' && Surcharge::calculationKind('custom_percent_'.str_repeat('b',24))==='percent','Eigene Parameter');
foreach (['on_request','per_aviso','percent_goods_value','percent_collection','man_15','per_package'] as $mode) { ok(Surcharge::calculationKind($mode)===null,'Keine Berechnung für '.$mode); }

// 2) Relationen: zwei Preisvarianten (vice versa) und eine Relation mit ADR (eigener ADR bleibt unberührt).
$relations=[
    ['from_terminal'=>['name'=>'Terminal Wels'],'to_terminal'=>['name'=>'Terminal Duisburg'],'vice_versa'=>'1',
     'prices'=>[['fixed_slot'=>'0','load_state'=>'loaded','price'=>'1.000,00'],['fixed_slot'=>'1','load_state'=>'empty','price'=>'200']]],
    ['from_terminal'=>['name'=>'Terminal Duisburg'],'to_terminal'=>['name'=>'Terminal Verona'],'adr'=>'1','adr_surcharge'=>'10','adr_unit'=>'percent',
     'prices'=>[['fixed_slot'=>'0','load_state'=>'na','price'=>'850']]],
];
$percent=['title'=>'Infrastrukturbeitrag','service_type'=>'surcharge','price_mode'=>'percent_freight','price_value'=>'3.00','minimum_value'=>'10.00',Surcharge::KEY=>Surcharge::PER_RELATION];
$lines=Surcharge::lines($percent,$relations);
ok(count($lines)===3,'Je Relation und Preisvariante eine Zeile');
ok($lines[0]['label']==='Relation 01: Terminal Wels ⇄ Terminal Duisburg · ohne Fixplatz · load' && $lines[0]['amount']==='€ 30,00','3 % von 1.000,00: '.json_encode($lines[0],JSON_UNESCAPED_UNICODE));
ok($lines[1]['amount']==='€ 10,00','Mindestwert greift bei 3 % von 200 (= 6,00)');
ok($lines[2]['label']==='Relation 02: Terminal Duisburg → Terminal Verona · ohne Fixplatz · k. A.' && $lines[2]['amount']==='€ 25,50','Basis reiner Relationspreis ohne ADR (3 % von 850)');
$eur=['title'=>'ADR-Zuschlag','service_type'=>'surcharge','price_mode'=>'custom_eur_'.str_repeat('c',24),'price_value'=>'45',Surcharge::KEY=>Surcharge::PER_RELATION];
ok(array_column(Surcharge::lines($eur,$relations),'amount')===['€ 45,00','€ 45,00','€ 45,00'],'Euro je Preisvariante');
$weighted=$relations;$weighted[0]['prices'][0]['weight']='bis 24 t';
ok(Surcharge::lines($percent,$weighted)[0]['label']==='Relation 01: Terminal Wels ⇄ Terminal Duisburg · bis 24 t · ohne Fixplatz · load','Gewicht in der Bezeichnung, wenn erfasst (Nutzerentscheidung 10.11.2026)');
ok(Surcharge::lines(array_replace($percent,[Surcharge::KEY=>'']),$relations)===[],'Nur ausweisen: keine Beträge');
ok(Surcharge::lines(array_replace($percent,['price_value'=>'']),$relations)===[],'Ohne Wert keine Beträge');
ok(Surcharge::lines(array_replace($percent,['price_mode'=>'on_request']),$relations)===[],'Auf Anfrage: keine Beträge');
ok(Surcharge::lines(array_replace($percent,['included'=>true]),$relations)===[],'Enthaltene Leistung: keine Beträge');
ok(Surcharge::lines($percent,[])===[],'Ohne Relationen keine Beträge');
$enriched=Surcharge::enrich([$percent,['title'=>'Avisierung','price_mode'=>'absolute','price_value'=>'10']],$relations);
ok(count($enriched[0][Surcharge::AMOUNTS_KEY])===3 && !isset($enriched[1][Surcharge::AMOUNTS_KEY]),'Anreicherung nur bei „je Relation berechnen“');
ok(!isset(Surcharge::enrich([array_replace($percent,[Surcharge::KEY=>'',Surcharge::AMOUNTS_KEY=>[['label'=>'alt','amount'=>'1']]])],$relations)[0][Surcharge::AMOUNTS_KEY]),'Fremde/alte Beträge werden nicht übernommen');

// 3) Angebotskopie: Wert bleibt nur bei „je Relation berechnen“ erhalten, sonst unveränderte Struktur.
$normalized=Options::normalizeItem($percent);
ok(($normalized[Surcharge::KEY] ?? '')===Surcharge::PER_RELATION,'Normalisierung behält per_relation');
ok(!array_key_exists(Surcharge::KEY,Options::normalizeItem(array_replace($percent,[Surcharge::KEY=>'']))),'Nur ausweisen ohne Zusatzschlüssel');
ok(!array_key_exists(Surcharge::KEY,Options::normalizeItem(array_replace($percent,[Surcharge::KEY=>'beliebig']))),'Ungültiger Wert verworfen');
ok(Options::normalizeItem(['title'=>'Alt','price_mode'=>'absolute','price_value'=>'5'])===Options::normalizeItem(['title'=>'Alt','price_mode'=>'absolute','price_value'=>'5',Surcharge::KEY=>'']),'Bestandszeilen unverändert');
$posted=Options::optionsFromPost(['service_title'=>['A','B'],'service_price_mode'=>['percent_freight','absolute'],'service_price_value'=>['3','10'],'service_'.Surcharge::KEY=>[Surcharge::PER_RELATION,'']]);
ok(($posted[0][Surcharge::KEY] ?? '')===Surcharge::PER_RELATION && !array_key_exists(Surcharge::KEY,$posted[1]),'Formularübernahme je Zeile');
$postedOld=Options::optionsFromPost(['service_title'=>['A'],'service_price_mode'=>['percent_freight'],'service_price_value'=>['3']]);
ok(!array_key_exists(Surcharge::KEY,$postedOld[0]),'Alte Formulare ohne Feld');

// 4) Formularzeile: Auswahl „Berechnung“ nur im Intermodal-Kontext.
$rowWith=OptionsRenderer::rowHtml($normalized,0,'service',true,[],true);
ok(str_contains($rowWith,'name="service_'.Surcharge::KEY.'[0]"') && str_contains($rowWith,'<option value="per_relation" selected>je Relation berechnen</option>') && str_contains($rowWith,'>Berechnung</label>'),'Auswahl Berechnung vorhanden');
ok(!str_contains(OptionsRenderer::rowHtml($normalized,0,'service',true,[]),Surcharge::KEY),'Außerhalb Intermodal keine Auswahl');

// 5) PDF-Zuschlagstabelle: Folgezeilen mit Relationsbezug und rechtsbündigem Betrag; ohne Beträge unverändert.
$block=['id'=>77,'offer_id'=>0,'block_code'=>'surcharge.catalog','code'=>'surcharge.catalog','config_json'=>'{"editor":"service_options"}'];
$plainItems=[$normalized,['title'=>'Avisierung','description'=>'','service_type'=>'surcharge','price_mode'=>'absolute','price_value'=>'10.00','countries'=>[]]];
$withoutAmounts=OptionsRenderer::pdfHtml($block,$plainItems);
ok(!str_contains($withoutAmounts,'Relation 01'),'Ohne Berechnung keine Relationszeilen');
$html=OptionsRenderer::pdfHtml($block,Surcharge::enrich($plainItems,$relations));
$text=flat($html);
ok(str_contains($text,'Infrastrukturbeitrag') && str_contains($text,'3,00 % der Frachtkosten, mind. € 10,00'),'Satz bleibt ausgewiesen');
ok(str_contains($text,'Relation 01: Terminal Wels ⇄ Terminal Duisburg · ohne Fixplatz · load € 30,00'),'Betragszeile Relation 01: '.$text);
ok(str_contains($text,'Relation 02: Terminal Duisburg → Terminal Verona · ohne Fixplatz · k. A. € 25,50'),'Betragszeile Relation 02');
ok(substr_count($html,'class="pdf-table-numeric"')>=substr_count($withoutAmounts,'class="pdf-table-numeric"')+3,'Beträge in der Preisspalte (pdf.table.numeric)');
ok(strpos($text,'€ 25,50')<strpos($text,'Avisierung'),'Folgezeilen direkt unter dem Zuschlag');
$plain=OptionsRenderer::plain($block,Surcharge::enrich($plainItems,$relations));
ok(str_contains($plain,'Relation 01: Terminal Wels ⇄ Terminal Duisburg · mit Fixplatz · empty: € 10,00'),'Textfallback mit Beträgen: '.$plain);

// 6) Leistungsgruppe Intermodal: Frachtart „intermodal“ und Relationen der Geschwisterbausteine.
$group=['id'=>10,'offer_id'=>5,'block_code'=>'logistics.services','code'=>'logistics.services','service_group_kind'=>'intermodal'];
ok(App\Services\OfferLogisticsContextService::freightTypeFromParent($group)==='intermodal','Gruppe Intermodal ergibt Frachtart intermodal');
ok(App\Services\OfferLogisticsContextService::freightTypeFromParent(array_replace($group,['service_group_kind'=>'ltl']))==='ltl','Andere Gruppen unverändert');
ok(App\Services\OfferLogisticsContextService::freightTypeLabel('intermodal')==='Intermodal','Bezeichnung Intermodal');
ok(!array_key_exists('intermodal',App\Services\OfferLogisticsContextService::freightTypeOptions(true)),'Keine neue Frachtart in den Auswahllisten der Frachtbausteine');
$intermodalData=['intermodal'=>['entry_mode'=>'ftl_terminals','ftl_relations'=>$relations]];
$blocks=[
    $group,
    ['id'=>11,'offer_id'=>5,'block_code'=>'intermodal.delivery','code'=>'intermodal.delivery','service_group_id'=>10,'data_json'=>json_encode($intermodalData,JSON_UNESCAPED_UNICODE)],
    ['id'=>12,'offer_id'=>5,'block_code'=>'surcharge.catalog','code'=>'surcharge.catalog','config_json'=>'{"editor":"service_options"}','service_group_id'=>10,'data_json'=>'{}'],
    ['id'=>20,'offer_id'=>5,'block_code'=>'logistics.services','code'=>'logistics.services','service_group_kind'=>'intermodal'],
    ['id'=>21,'offer_id'=>5,'block_code'=>'intermodal.delivery','code'=>'intermodal.delivery','service_group_id'=>20,'data_json'=>json_encode(['intermodal'=>['entry_mode'=>'ftl_terminals','ftl_relations'=>[$relations[1]]]],JSON_UNESCAPED_UNICODE)],
];
$found=Surcharge::relationsForChild($blocks,12);
ok(count($found)===2 && ($found[0]['from_terminal']['name'] ?? '')==='Terminal Wels','Nur Relationen der eigenen Gruppe');
ok(Surcharge::relationsFromData(['intermodal'=>['ftl_relations'=>$relations]])===[],'Altinstanzen ohne Terminalmodus rechnen nicht');

echo "Intermodal-Zuschläge: Rechenarten, Berechnung je Relation/Preisvariante, Mindestwert, Formular, PDF-Folgezeilen, Textfallback und Gruppenzuordnung geprüft.\n";
