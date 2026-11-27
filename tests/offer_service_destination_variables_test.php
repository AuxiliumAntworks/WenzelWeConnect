<?php
declare(strict_types=1);
/*
 * Nutzerauftrag 25.11.2026: Abholadress-Variablen ({pickup.zip}, {pickup.city}, {pickup.country}) in
 * Leistungsbeschreibungen, aufgelöst erst bei der PDF-Ausgabe (Wenzel-Pfad, echte Pipeline prepareRows → bodyHtml).
 * Quelle: Destinationen derselben Leistungsgruppe, sonst einziger Destinationen-Baustein; fehlt ein Wert,
 * entfällt die Beschreibung. Synthetische Daten, SQLite, keine Produktivverbindung.
 */
require __DIR__.'/support/offer_logistics_pdf_bootstrap.php';
use App\Services\OfferPdfPresentationService;
use App\Services\OfferServiceDestinationVariables as Vars;
use App\Views\OfferPdfDocumentRenderer;

function destVarAssert(bool $value, string $message): void { if (!$value) throw new RuntimeException('FEHLER: '.$message); }
function destVarFlat(string $html): string { return trim((string)preg_replace('/\s+/u',' ',str_replace("\u{00A0}",' ',html_entity_decode(strip_tags(str_replace('<',' <',$html)),ENT_QUOTES|ENT_HTML5,'UTF-8')))); }

$template='Ab Werk Österreich bis frei Haus {pickup.zip} {pickup.city}, {pickup.country}';
$names=static fn(string $code): string => ['AT'=>'Österreich','DE'=>'Deutschland'][$code] ?? '';
$graz=['zip'=>'8010','city'=>'Graz','country'=>'AT'];

// 1) Ersetzung, Varianten und Leerregel.
destVarAssert(Vars::uses($template) && Vars::uses('{{pickup.city}}') && !Vars::uses('{customer.name}') && !Vars::uses(''),'Erkennung');
$out=Vars::resolve([['title'=>'Waren-Rücksendungen','description'=>$template]],$graz,$names);
destVarAssert($out[0]['description']==='Ab Werk Österreich bis frei Haus 8010 Graz, Österreich','Ersetzung: '.$out[0]['description']);
destVarAssert(Vars::resolve([['description'=>'{{pickup.zip}}-{{pickup.city}}']],$graz,$names)[0]['description']==='8010-Graz','Doppelte Klammern');
destVarAssert(Vars::resolve([['description'=>'Bleibt {customer.name}']],null,$names)[0]['description']==='Bleibt {customer.name}','Beschreibung ohne Abholvariablen unverändert');
destVarAssert(Vars::resolve([['description'=>$template]],null,$names)[0]['description']==='','Ohne Destination entfällt die Beschreibung');
destVarAssert(Vars::resolve([['description'=>$template]],['zip'=>'8010','city'=>'','country'=>'AT'],$names)[0]['description']==='','Leerer Ort: Beschreibung entfällt');
destVarAssert(Vars::resolve([['description'=>$template]],['zip'=>'','city'=>'Graz','country'=>'AT'],$names)[0]['description']==='','Leere PLZ: Beschreibung entfällt');
destVarAssert(Vars::resolve([['description'=>$template]],['zip'=>'1','city'=>'X','country'=>'ZZ'],$names)[0]['description']==='','Unbekannter Ländername: Beschreibung entfällt');
destVarAssert(Vars::resolve([['description'=>'{pickup.city}']],['zip'=>'','city'=>'Graz','country'=>'AT'],$names)[0]['description']==='Graz','Nur verwendete Variablen zählen');
$editor=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Bis {pickup.city}']]]]);
$resolvedEditor=json_decode(Vars::resolve([['description'=>$editor]],['zip'=>'1','city'=>'A & "B"','country'=>'AT'],$names)[0]['description'],true);
destVarAssert(($resolvedEditor['blocks'][0]['data']['text'] ?? '')==='Bis A &amp; &quot;B&quot;','Editor.js: Wert HTML-sicher eingesetzt');
destVarAssert(Vars::resolve([['description'=>'']],$graz,$names)===[['description'=>'']],'Leere Beschreibung unverändert');

// 2) Zuordnung: gleiche Leistungsgruppe, sonst einziger Destinationen-Baustein.
$dest=static fn(array $pickup): array => ['destinations'=>['pickup'=>$pickup,'delivery'=>['zip'=>'','city'=>'','country'=>'AT']]];
$nord=logisticsPdfBlock(110,'route.destinations','1.1',100,$dest($graz),['title'=>'Destinationen Nord','config_json'=>['editor'=>'destination']]);
$sued=logisticsPdfBlock(210,'route.destinations','2.1',200,$dest(['zip'=>'80331','city'=>'München','country'=>'DE']),['title'=>'Destinationen Süd','config_json'=>['editor'=>'destination']]);
$serviceData=['service_options_source'=>'offer_snapshot','service_options'=>[
    ['title'=>'Waren-Rücksendungen','description'=>$template,'price_mode'=>'absolute','price_value'=>'25','countries'=>[]],
    ['title'=>'Avisierung','description'=>'Telefonische Avisierung','price_mode'=>'absolute','price_value'=>'10','countries'=>[]],
]];
$services=static fn(int $id, string $number, int $parent): array => logisticsPdfBlock($id,'surcharge.additional_services',$number,$parent,$serviceData,['title'=>'Zusatzleistungen','config_json'=>['editor'=>'service_options']]);
$groupA=logisticsPdfBlock(100,'logistics.services','1',0,[],['title'=>'Logistik Nord']);
$groupB=logisticsPdfBlock(200,'logistics.services','2',0,[],['title'=>'Logistik Süd']);
$groupC=logisticsPdfBlock(300,'logistics.services','3',0,[],['title'=>'Logistik ohne Destination']);
$dataOf=static fn(array $block): array => App\Services\OfferBlockDataService::effectiveInstanceData($block);
$all=[$groupA,$nord,$services(120,'1.2',100),$groupB,$sued,$services(220,'2.2',200),$groupC,$services(320,'3.1',300)];
destVarAssert((Vars::pickupFor($all,120,$dataOf)['city'] ?? '')==='Graz','Gruppe Nord nutzt eigene Destination');
destVarAssert((Vars::pickupFor($all,220,$dataOf)['city'] ?? '')==='München','Gruppe Süd nutzt eigene Destination');
destVarAssert(Vars::pickupFor($all,320,$dataOf)===null,'Mehrere Destinationen, keine in der Gruppe: keine Auswahl');
destVarAssert((Vars::pickupFor([$groupC,$nord,$services(320,'3.1',300)],320,$dataOf)['city'] ?? '')==='Graz','Einziger Destinationen-Baustein als Rückfall');
destVarAssert(Vars::pickupFor([$groupA,$services(120,'1.1',100)],120,$dataOf)===null,'Ohne Destinationen: keine Auswahl');

// 3) Echte Wenzel-PDF-Pipeline: prepareRows → bodyHtml.
$offer=pdfGenerationTestOffer();
$rows=OfferPdfPresentationService::prepareRows($contactPdo,['blocks'=>$all,'freight'=>[]],10);
$byId=array_column($rows['blocks'],null,'id');
destVarAssert(($byId[120]['_serviceItems'][0]['description'] ?? '')==='Ab Werk Österreich bis frei Haus 8010 Graz, Österreich','prepareRows Nord: '.json_encode($byId[120]['_serviceItems'][0] ?? null,JSON_UNESCAPED_UNICODE));
destVarAssert(($byId[220]['_serviceItems'][0]['description'] ?? '')==='Ab Werk Österreich bis frei Haus 80331 München, Deutschland','prepareRows Süd');
destVarAssert(($byId[320]['_serviceItems'][0]['description'] ?? 'x')==='','prepareRows ohne passende Destination: Beschreibung leer');
destVarAssert(($byId[120]['_serviceItems'][1]['description'] ?? '')==='Telefonische Avisierung','Andere Beschreibungen unverändert');
$text=destVarFlat(OfferPdfDocumentRenderer::bodyHtml($offer,$rows,[],104));
destVarAssert(str_contains($text,'Ab Werk Österreich bis frei Haus 8010 Graz, Österreich'),'PDF Nord: '.$text);
destVarAssert(str_contains($text,'Ab Werk Österreich bis frei Haus 80331 München, Deutschland'),'PDF Süd');
destVarAssert(!str_contains($text,'{pickup.') && substr_count($text,'Waren-Rücksendungen')===3,'Keine offenen Variablen; Titel bleibt auch ohne Beschreibung');
destVarAssert(substr_count($text,'Ab Werk Österreich')===2,'Gruppe ohne Destination ohne Beschreibung');
// Gespeicherte Daten behalten die Variablen (Auflösung nur in der Ausgabe).
destVarAssert(str_contains((string)$byId[120]['data_json'],'{pickup.zip}'),'Gespeicherte Bausteindaten unverändert');
// Textfallback (native PDF) nutzt dieselben aufbereiteten Leistungen.
destVarAssert(str_contains(App\Views\OfferBlockRenderer::structuredPlain($byId[120],$dataOf($byId[120])),'8010 Graz, Österreich'),'Textfallback');
// 4) Editor.js in Einstellungen und Angebot (Nutzerauftrag 25.11.2026): Leerdokument = leer, Variablen im JSON.
$emptyEditor=json_encode(['time'=>1,'blocks'=>[],'version'=>'2.28.2']);
$blankParagraph=json_encode(['time'=>1,'blocks'=>[['type'=>'paragraph','data'=>['text'=>'<br>']]]]);
destVarAssert(App\Services\OfferServiceOptionsService::descriptionNormalize($emptyEditor)==='','Leeres Editor-Dokument = leere Beschreibung');
destVarAssert(App\Services\OfferServiceOptionsService::descriptionNormalize($blankParagraph)==='','Absatz ohne sichtbaren Inhalt = leer');
destVarAssert(App\Services\OfferServiceOptionsService::descriptionNormalize(' Klartext ')==='Klartext','Klartext unverändert (getrimmt)');
destVarAssert(App\Services\OfferServiceOptionsService::descriptionNormalize(['x'])==='','Ungültiger Wert');
$editorText=json_encode(['time'=>1,'blocks'=>[['type'=>'paragraph','data'=>['text'=>'Für {customer.name}: '.$template]]]],JSON_UNESCAPED_UNICODE);
destVarAssert(App\Services\OfferServiceOptionsService::normalizeItem(['title'=>'A','description'=>$editorText])['description']===$editorText,'Editor-Inhalt bleibt erhalten');
$posted=App\Services\OfferServiceOptionsService::optionsFromPost(['service_title'=>['','Leistung'],'service_description'=>[$emptyEditor,$editorText],'service_price_mode'=>['absolute','absolute'],'service_price_value'=>['','5']]);
destVarAssert(count($posted)===1 && $posted[0]['title']==='Leistung','Leere neue Zeile mit leerem Editor wird wie bisher verworfen');
// Variablenauswahl: Angebotstext-Variablen plus Abholadresse, ohne Seitenumbruch/Unterschriftsgrafik.
$tokens=array_column(Vars::editorItems(),'token');
foreach(['{customer.name}','{offer.number}','{pickup.zip}','{pickup.city}','{pickup.country}'] as $token)destVarAssert(in_array($token,$tokens,true),'Variablenauswahl ohne '.$token);
foreach(['{pdf_pagebreak}','{mandant_aussendienst_unterschrift:120}','{mandant_innendienst_unterschrift:60}'] as $token)destVarAssert(!in_array($token,$tokens,true),'Nicht wirksame Variable angeboten: '.$token);
// Angebotszeile: Editor.js statt Klartextfeld; Variablen einmal am Listencontainer.
$rowHtml=App\Views\OfferServiceOptionsRenderer::rowHtml(['title'=>'A','description'=>$editorText],0,'service',true,[]);
destVarAssert(preg_match('/<textarea class="uk-textarea" data-editorjs="on" rows="3" name="service_description\[0\]"/',$rowHtml)===1,'Beschreibender Text mit Editor.js');
destVarAssert(str_contains($rowHtml,'data-editorjs="off" rows="4" name="service_scale_rows[0]"'),'Staffel-Datenbasis bleibt Klartext');
destVarAssert(!str_contains($rowHtml,'data-editor-variables'),'Variablen nicht je Zeile wiederholt');
// Angebotstext-Variablen und Abholadresse gemeinsam in einer Editor.js-Beschreibung (echte Pipeline).
$jsonData=['service_options_source'=>'offer_snapshot','service_options'=>[['title'=>'Waren-Rücksendungen','description'=>$editorText,'price_mode'=>'absolute','price_value'=>'25','countries'=>[]]]];
$jsonRows=OfferPdfPresentationService::prepareRows($contactPdo,['blocks'=>[$groupA,$nord,logisticsPdfBlock(130,'surcharge.additional_services','1.2',100,$jsonData,['title'=>'Zusatzleistungen','config_json'=>['editor'=>'service_options']])],'freight'=>[]],10);
$jsonText=destVarFlat(OfferPdfDocumentRenderer::bodyHtml($offer,$jsonRows,[],104));
destVarAssert(str_contains($jsonText,'Für '.$offer['customer_name'].': Ab Werk Österreich bis frei Haus 8010 Graz, Österreich'),'Editor.js-Beschreibung mit Kunden- und Abholvariablen: '.$jsonText);
destVarAssert(!str_contains($jsonText,'{customer.name}') && !str_contains($jsonText,'"blocks"'),'Keine offenen Variablen/JSON im PDF');
if(isset($argv[1]))file_put_contents($argv[1],App\Services\OfferPdfGenerationService::render($contactPdo,$offer,$rows,['font_family'=>'dejavusans'],null,104));
echo "Leistungsbeschreibung mit Abholadress-Variablen: Ersetzung, Leerregel, Editor.js, Gruppenzuordnung, Wenzel-PDF, Textfallback, Editor.js-Normalisierung, Variablenauswahl und Angebotsvariablen geprüft.\n";
