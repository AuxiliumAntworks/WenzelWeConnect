<?php
declare(strict_types=1);
// Nutzerentscheidung 12.11.2026: Absender-PLZ/-Ort im Frachtimport ausgeblendet. Zonenmodelle werden über den
// bereinigten Inhalt abgeglichen; bei gleichem Inhalt wird nie ein zweites Modell angelegt.
require __DIR__.'/../app/bootstrap.php';
use App\Services\{FreightMatrixImportSelection,OfferFreightImportCountry,ZoneModelService};
function matchCheck(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}

$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec('CREATE TABLE freight_zone_models(id INTEGER PRIMARY KEY,country_code TEXT,name TEXT,sender_location_label TEXT,is_active INTEGER,sort_order INTEGER)');
$pdo->exec('CREATE TABLE freight_zone_model_zones(id INTEGER PRIMARY KEY,zone_model_id INTEGER,zone_number INTEGER,zone_name TEXT)');
$pdo->exec('CREATE TABLE freight_zone_model_plz_ranges(id INTEGER PRIMARY KEY,zone_id INTEGER,plz_from TEXT,plz_to TEXT,label TEXT)');
$pdo->exec('CREATE TABLE freight_tariff_zone_plz_ranges(id INTEGER PRIMARY KEY)');
$pdo->exec('CREATE TABLE freight_pallet_types(id INTEGER PRIMARY KEY)');

// Unbereinigte Schreibweise (Platzhalter, Leerzeichen) – Abgleich muss über die bereinigten Bereiche laufen.
$source="\tZone 1\tZone 2\n PLZ \t 7xxxx \t6xxxx\n1 Palette\t99,24\t103,90";
$v=FreightMatrixImportSelection::validate($source,'FP');
matchCheck($v['ok'],implode('; ',$v['errors'] ?? []));
$v=OfferFreightImportCountry::apply($v,OfferFreightImportCountry::fromPost(['freight_destination_country'=>'DE']));

$addModel=static function(int $id,string $sender,array $ranges,int $sort=10) use ($pdo): void {
    $pdo->prepare('INSERT INTO freight_zone_models VALUES(?,?,?,?,1,?)')->execute([$id,'DE','Modell '.$id,$sender,$sort]);
    foreach($ranges as $zone=>[$from,$to]){
        $zid=$id*10+$zone;
        $pdo->prepare('INSERT INTO freight_zone_model_zones VALUES(?,?,?,?)')->execute([$zid,$id,$zone,'Zone '.$zone]);
        $pdo->prepare('INSERT INTO freight_zone_model_plz_ranges VALUES(?,?,?,?,?)')->execute([$zid,$zid,$from,$to,'']);
    }
};
$same=[1=>['70000','79999'],2=>['60000','69999']];
// Absenderwerte ohne Landespräfix wie im Produktivbestand („Graz“), damit „AT“ nicht zufällig als Teilzeichenfolge trifft.
$addModel(50,'Peggau',$same,20);
$addModel(51,'Graz',$same,10);
$addModel(53,'Gnas',$same,30);
$addModel(52,'AT 8120 Peggau',[1=>['70000','79999'],2=>['50000','59999']],1);

// Neuer Baustein ohne PLZ/Ort: Absenderwert ist nur das Land.
$onlyCountry=ZoneModelService::payloadFromValidation($v,'AT');
matchCheck((int)(ZoneModelService::findMatching($pdo,$onlyCountry)['id'] ?? 0)===51,'Inhaltsgleiches Modell nicht wiederverwendet (erstes nach Sortierung erwartet)');
// Bestand mit verdeckt weitergegebenem Absender: bisheriges Modell bleibt.
$withSender=ZoneModelService::payloadFromValidation($v,'Peggau');
matchCheck((int)(ZoneModelService::findMatching($pdo,$withSender)['id'] ?? 0)===50,'Bestandsabsender findet sein Modell nicht mehr');
// Anderer Inhalt bleibt getrennt; der Absender allein ist nie ein Treffer.
$pdo->exec('DELETE FROM freight_zone_model_plz_ranges WHERE zone_id IN (502,512,532)');
$pdo->exec("INSERT INTO freight_zone_model_plz_ranges VALUES(502,502,'40000','49999',''),(512,512,'40000','49999',''),(532,532,'40000','49999','')");
matchCheck(ZoneModelService::findMatching($pdo,$withSender)===null,'Modell mit anderem Inhalt nur wegen Absender verwendet');

echo "PASS zone model content match: no duplicate on equal content, sender only as tie-break, different content kept apart\n";
