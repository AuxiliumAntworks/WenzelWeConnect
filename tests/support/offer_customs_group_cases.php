<?php
declare(strict_types=1);
// Nutzerauftrag 10.11.2026: Zollbaustein je Leistungsgruppe über den Leistungsgruppen-Ladeweg (Prüfpunkt-Aktion).
// Läuft innerhalb von tests/offer_service_groups_mariadb_test.php ($pdo, $svc, $run, Policy).
$pdo->prepare('INSERT INTO offer_blocks(id,code,name,default_title,default_content,default_data_json,config_json,group_code,is_active,block_type) VALUES(?,?,?,?,?,?,?,?,1,?)')
    ->execute([43,'customs.services','Zoll','Zoll','Zollleistungen','{}','{}','customs','text']);
$customsGroups=array_values(array_filter($svc->rows(10),fn($r)=>\App\Services\OfferServiceGroupPolicy::isGroup($r)&&(int)$r['is_enabled']===1));
sgAssert(count($customsGroups)>=2,'Testvoraussetzung: zwei Leistungsgruppen.');
[$g1,$g2]=[(int)$customsGroups[0]['id'],(int)$customsGroups[1]['id']];
$before=count($svc->rows(10));
$first=$run('load_block',['block_id'=>43,'group_id'=>$g1]);
$second=$run('load_block',['block_id'=>43,'group_id'=>$g2]);
$rows=[];foreach($svc->rows(10) as $r)$rows[(int)$r['id']]=$r;
sgAssert(count($rows)===$before+2,'Zweiter Zollbaustein wurde nicht eingefügt.');
sgAssert((int)$rows[$first['block_id']]['service_group_id']===$g1&&(int)$rows[$second['block_id']]['service_group_id']===$g2,'Zollbaustein nicht in der vorgegebenen Leistungsgruppe.');
sgReject(fn()=>$run('load_block',['block_id'=>43]),'Zollbaustein ohne Leistungsgruppe angenommen.');
$check=\App\Services\OfferCustomsGroupCheck::analyze($pdo,array_values($rows),[]);
sgAssert($check['groups'][$g1]['has_customs']&&$check['groups'][$g2]['has_customs'],'Zollbausteine je Gruppe nicht erkannt.');
echo "PASS: Zollbaustein je Leistungsgruppe mehrfach über load_block; Zielgruppe erhalten; ohne Gruppe abgelehnt.\n";
