<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\{FreightMatrixImportSelection,ZoneModelService};
function countryCheck(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
$source="\tZone 1\tZone 2\tZone 3\tZone 4\tZone 5\nPLZ\t7xxxx\t6xxxx\t4xxxx\t0xxxx\t1xxxx\n1/2 Palette\t99,24\t103,90\t106,24\t113,24\t124,92";
$v=FreightMatrixImportSelection::validate($source,'FP');
countryCheck($v['ok'],implode('; ',$v['errors']));
$v=\App\Services\OfferFreightImportCountry::apply($v,\App\Services\OfferFreightImportCountry::fromPost(['freight_destination_country'=>'DE']));
$parsed=ZoneModelService::payloadFromValidation($v,'AT 8200 Synthetischer Ort');
countryCheck($parsed['zones'][1]['ranges'][0]['from']==='70000'&&$parsed['zones'][1]['ranges'][0]['to']==='79999','Wildcard changed');
countryCheck($parsed['zones'][4]['ranges'][0]['from']==='00000'&&$parsed['zones'][4]['ranges'][0]['to']==='09999','Leading zeros lost');
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec('CREATE TABLE freight_zone_models(id INTEGER PRIMARY KEY,country_code TEXT,name TEXT,sender_location_label TEXT,is_active INTEGER,sort_order INTEGER)');
$pdo->exec('CREATE TABLE freight_zone_model_zones(id INTEGER PRIMARY KEY,zone_model_id INTEGER,zone_number INTEGER,zone_name TEXT)');
$pdo->exec('CREATE TABLE freight_zone_model_plz_ranges(id INTEGER PRIMARY KEY,zone_id INTEGER,plz_from TEXT,plz_to TEXT,label TEXT)');
$pdo->exec('CREATE TABLE freight_tariff_zone_plz_ranges(id INTEGER PRIMARY KEY)');
$pdo->exec('CREATE TABLE freight_pallet_types(id INTEGER PRIMARY KEY)');
$insert=$pdo->prepare('INSERT INTO freight_zone_models VALUES(?,?,?,?,1,10)');
$insert->execute([40,'AT','AT origin 5 zones','AT 8200 Synthetischer Ort']);
$insert->execute([41,'DE','DE origin 5 different zones','AT 8200 Synthetischer Ort']);
foreach([40,41] as $model)foreach(range(1,5) as $zone){
 $id=$model*10+$zone;$pdo->prepare('INSERT INTO freight_zone_model_zones VALUES(?,?,?,?)')->execute([$id,$model,$zone,'Zone '.$zone]);
 $pdo->prepare('INSERT INTO freight_zone_model_plz_ranges VALUES(?,?,?,?,?)')->execute([$id,$id,(string)($zone*10),(string)($zone*10+9),'old prefix']);
}
$before=$pdo->query('SELECT * FROM freight_zone_model_plz_ranges')->fetchAll();
$start=hrtime(true);
$match=ZoneModelService::findMatching($pdo,$parsed);
$elapsed=(hrtime(true)-$start)/1e6;
echo json_encode(['match'=>$match['id']??null,'elapsed_ms'=>$elapsed,'peak_bytes'=>memory_get_peak_usage(true)])."\n";
countryCheck($match===null,'Different postal ranges accepted solely because sender and zone count match');
foreach($parsed['zones'] as $zone=>$data){$r=$data['ranges'][0];$pdo->prepare('UPDATE freight_zone_model_plz_ranges SET plz_from=?,plz_to=? WHERE zone_id=?')->execute([$r['from'],$r['to'],410+$zone]);}
countryCheck((int)ZoneModelService::findMatching($pdo,$parsed)['id']===41,'Exact German model not reused');
$parsed['country']='AT';
countryCheck(ZoneModelService::findMatching($pdo,$parsed)===null,'German geography crossed country boundary');
countryCheck(array_slice($pdo->query('SELECT * FROM freight_zone_model_plz_ranges')->fetchAll(),0,5)===array_slice($before,0,5),'Existing Austrian model changed');
echo "destination matrix: wildcard/leading zeros, country boundary, exact geography reuse passed\n";

use App\Services\OfferFreightImportCountry as Destination;
countryCheck(Destination::fromPost([])===null,'Old forms require a new field');
countryCheck(Destination::forBlock(['freight_matrix_basis_country_code'=>'DE'],'AT')==='DE','Block override lost');
countryCheck(Destination::forBlock([],'AT')==='AT','Default destination changed');
$sets=[['id'=>120,'country_code'=>'AT'],['id'=>121,'country_code'=>'DE'],['id'=>122,'country_code'=>'AT']];
countryCheck(array_column(Destination::setsForBlock($sets,'DE',['freight_tariff_set_id'=>120]),'id')===[121,120],'Saved source lost or unrelated country included');
countryCheck(array_column(Destination::setsForBlock($sets,'DE',[]),'id')===[121],'Unrelated country candidate included');
try { Destination::apply(['country_code'=>'AT'],'DE'); throw new LogicException('Conflicting source accepted'); }
catch (RuntimeException $error) { countryCheck(!$error instanceof LogicException,'Conflict missed'); }
echo "explicit destination: defaults, saved source, country filter and conflicting source passed\n";
