<?php
require '/Volumes/Daten HD/Wenzel/Kalkulation/Programmierung/Wenzel WeConnect/vendor/autoload.php';
use App\Services\OfferServiceGroupPolicy as Policy;
$db=__DIR__.'/local-config.sqlite';
$pdo=new PDO('sqlite:'.$db,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec('CREATE TABLE offer_blocks(id INT PRIMARY KEY,code VARCHAR(100),service_group_kinds TEXT,service_group_terms INT)');
$before=['ltl','ftl','ltl_ftl'];$after=['piece_goods',...$before];
$pdo->prepare('INSERT INTO offer_blocks VALUES(57,?,?,0)')->execute(['freight.tl',json_encode($before)]);
$row=$pdo->query('SELECT * FROM offer_blocks WHERE id=57')->fetch();
$denied=false;try{Policy::assertAssignment($row,'piece_goods');}catch(DomainException){$denied=true;}
if(!$denied)throw new RuntimeException('Ausgangssperre nicht reproduziert');
$pdo->prepare('UPDATE offer_blocks SET service_group_kinds=? WHERE id=57')->execute([json_encode($after)]);
$row=$pdo->query('SELECT * FROM offer_blocks WHERE id=57')->fetch();
foreach(Policy::KINDS as $kind=>$label){$allowed=true;try{Policy::assertAssignment($row,$kind);Policy::assertTargetAssignment($row,['service_group_kind'=>$kind]);}catch(DomainException){$allowed=false;}if($allowed!==in_array($kind,$after,true))throw new RuntimeException('Unerwartete Zuordnung '.$kind);}
if((int)$row['service_group_terms']!==0)throw new RuntimeException('Bedingungskennzeichnung verändert');
$result=['date'=>'2026-10-28','block_id'=>57,'code'=>'freight.tl','before'=>$before,'after'=>$after,'service_group_terms'=>0,'local_database'=>$db,'checks'=>['Ausgangssperre reproduziert','Konfiguration in isolierter SQLite-Konfigurationskopie gespeichert und erneut gelesen','Alle zehn Leistungsarten gegen Hinzufügen- und Zuordnungsprüfung geprüft','Bisherige drei Freigaben und sechs übrige Sperren erhalten'],'online_status'=>'Nur gelesen; Änderung wartet auf konkrete Nutzerfreigabe'];
file_put_contents(__DIR__.'/configuration.json',json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n");echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
