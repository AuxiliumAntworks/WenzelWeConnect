<?php

declare(strict_types=1);

$root=dirname(__DIR__);
require_once $root.'/app/Services/NewsletterService.php';

$reflection=new ReflectionClass(App\Services\NewsletterService::class);
$service=$reflection->newInstanceWithoutConstructor();
$invoke=static function (string $method,array $arguments) use ($reflection,$service): mixed {
    $call=$reflection->getMethod($method);
    return $call->invokeArgs($service,$arguments);
};

$fields=$invoke('importSourceFields',[['Nr.','Ausstellername','Halle','Stand','Straße','Ländercode','PLZ','Ort','Land','Telefon','Mobil','E-Mail','Website','Warengruppen','Datensatz-ID','Quelle','Jahr']]);
$keys=array_column($fields,'key');
$expected=['nr','ausstellername','halle','stand','strasse','laendercode','plz','ort','land','telefon','mobil','e_mail','website','warengruppen','datensatz_id','quelle','daten_jahr'];
if ($keys !== $expected) { throw new RuntimeException('Die Excel-Spalten werden nicht vollständig und stabil in Personalisierungsvariablen übersetzt.'); }

$map=$invoke('recipientVariableMap',[['email'=>'mail@example.test','country_code'=>'AT','custom_fields_json'=>json_encode(['ausstellername'=>'Messe GmbH','land'=>'Österreich','warengruppen'=>'Maschinen'],JSON_UNESCAPED_UNICODE)],false]);
foreach (['{ausstellername}'=>'Messe GmbH','{land}'=>'Österreich','{warengruppen}'=>'Maschinen','{email}'=>'mail@example.test'] as $token=>$value) {
    if (($map[$token] ?? null) !== $value) { throw new RuntimeException('Personalisierungswert fehlt: '.$token); }
}

foreach (['{website}','https://example.test/aussteller/{datensatz_id}'] as $url) {
    if ($invoke('normalizeTemplateUrl',[$url]) !== $url) { throw new RuntimeException('Personalisierte HTTPS-Zieladresse wird nicht akzeptiert: '.$url); }
}
if ($invoke('normalizeTemplateUrl',['javascript:{website}']) !== '') { throw new RuntimeException('Unsichere personalisierte Zieladresse wurde akzeptiert.'); }

echo "newsletter personalization test passed\n";
