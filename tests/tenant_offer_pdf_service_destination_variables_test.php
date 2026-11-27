<?php
declare(strict_types=1);
/*
 * Nutzerauftrag 25.11.2026: Abholadress-Variablen in Leistungsbeschreibungen im Mandanten-PDF
 * (erfasster Stand, keine Live-Abfragen). Ohne Auflösung würde der Mandanten-Textrenderer
 * unbekannte Platzhalter ablehnen. Synthetische Daten, keine Produktivverbindung.
 */
require __DIR__.'/tenant_offer_pdf_document_test.php';

$template='Ab Werk Österreich bis frei Haus {pickup.zip} {pickup.city}, {pickup.country}';
$destinationData=static fn(string $zip, string $city, string $country): array => ['destinations'=>[
    'pickup'=>['name'=>'Versender','street'=>'Teststraße 1','zip'=>$zip,'city'=>$city,'country'=>$country],
    'delivery'=>['name'=>'Empfänger','street'=>'Beispielweg 2','zip'=>'80331','city'=>'München','country'=>'DE']]];
$destination=static fn(int $id, array $data): array => ['id'=>$id,'offer_id'=>7,'block_code'=>'freight.destination','title'=>'Destinationen','sort_order'=>$id,'content'=>'','data_json'=>json_encode($data)];
$serviceData=['service_options_source'=>'offer_snapshot','service_options'=>[
    ['title'=>'Waren-Rücksendungen','description'=>$template,'price_mode'=>'absolute','price_value'=>'25','countries'=>[],'included'=>false],
    ['title'=>'Avisierung','description'=>'Telefonische Avisierung','price_mode'=>'absolute','price_value'=>'10','countries'=>[],'included'=>false],
]];
$serviceBlock=['id'=>30,'offer_id'=>7,'block_code'=>'surcharge.additional_services','title'=>'Zusatzleistungen','data_json'=>json_encode($serviceData),'sort_order'=>30];
$flat=static fn(string $html): string => trim((string)preg_replace('/\s+/u',' ',html_entity_decode(strip_tags(str_replace('<',' <',$html)),ENT_QUOTES|ENT_HTML5,'UTF-8')));
$build=static function (array $blocks) use ($stand): array {
    $copy=$stand;
    foreach ($blocks as $block) $copy['content']['offer_block_instances'][]=$block;
    $copy['destination_countries']=['AT'=>'Österreich','DE'=>'Deutschland'];
    return $copy;
};

// 1) Einziger Destinationen-Baustein: Werte aus dem erfassten Stand, Land ausgeschrieben.
$text=$flat($composer->compose($build([$destination(20,$destinationData('8010','Graz','AT')),$serviceBlock]))['body_html']);
documentAssert(str_contains($text,'Ab Werk Österreich bis frei Haus 8010 Graz, Österreich'),'Mandanten-PDF ersetzt Abholadresse nicht: '.$text);
documentAssert(str_contains($text,'Telefonische Avisierung') && !str_contains($text,'{pickup.'),'Andere Beschreibungen/offene Variablen');

// 2) Leerer Ort: Beschreibung entfällt, Leistung bleibt.
$text=$flat($composer->compose($build([$destination(20,$destinationData('8010','','AT')),$serviceBlock]))['body_html']);
documentAssert(str_contains($text,'Waren-Rücksendungen') && !str_contains($text,'Ab Werk Österreich'),'Leerer Ort: Beschreibung muss entfallen');

// 3) Zwei Destinationen in derselben Leistungsgruppe (Basisstand: Gruppe 2): erster in Dokumentreihenfolge
//    (Nutzerentscheidung 25.11.2026).
$text=$flat($composer->compose($build([$destination(20,$destinationData('8010','Graz','AT')),$destination(21,$destinationData('1010','Wien','AT')),$serviceBlock]))['body_html']);
documentAssert(str_contains($text,'Ab Werk Österreich bis frei Haus 8010 Graz, Österreich') && !str_contains($text,'bis frei Haus 1010 Wien'),'Mehrere Destinationen in der Gruppe: erster gilt');

// 4) Ohne Destinationen-Baustein: kein Abbruch, Beschreibung entfällt.
$text=$flat($composer->compose($build([$serviceBlock]))['body_html']);
documentAssert(str_contains($text,'Waren-Rücksendungen') && !str_contains($text,'Ab Werk Österreich'),'Ohne Destination: Beschreibung muss entfallen');

// 5) Erfasster Stand ohne Abholvariablen bleibt unverändert renderbar (Bestand).
$plain=$serviceBlock;$plainData=$serviceData;$plainData['service_options'][0]['description']='Rücksendung nach Vereinbarung';$plain['data_json']=json_encode($plainData);
documentAssert(str_contains($flat($composer->compose($build([$plain]))['body_html']),'Rücksendung nach Vereinbarung'),'Bestandsbeschreibung');
// 5b) Editor.js-Beschreibung (seit 25.11.2026) mit Angebots- und Abholvariablen; leere Beschreibung ohne Ausgabe.
$editorBlock=$serviceBlock;$editorData=$serviceData;
$editorData['service_options'][0]['description']=json_encode(['time'=>1,'blocks'=>[['type'=>'paragraph','data'=>['text'=>'Für {customer.name}: '.$template]]],'version'=>'2.28.2'],JSON_UNESCAPED_UNICODE);
$editorBlock['data_json']=json_encode($editorData);
$text=$flat($composer->compose($build([$destination(20,$destinationData('8010','Graz','AT')),$editorBlock]))['body_html']);
documentAssert(str_contains($text,'Für Synthetischer Kunde: Ab Werk Österreich bis frei Haus 8010 Graz, Österreich'),'Mandanten-PDF Editor.js-Beschreibung: '.$text);
documentAssert(!str_contains($text,'"blocks"'),'Kein JSON im Mandanten-PDF');
// 6) Vollständiges Rendern aus dem signierten Stand ohne Live-Abfragen.
$guard->calls=0;
$renderer->render($sign($build([$destination(20,$destinationData('8010','Graz','AT')),$serviceBlock])));
documentAssert($guard->calls===0,'Mandanten-PDF mit Abholvariablen fragt Live-Daten ab');
echo "Mandanten-PDF: Abholadress-Variablen aus erfasstem Stand, Leerregel, mehrdeutige/fehlende Destinationen und Bestand geprüft.\n";
