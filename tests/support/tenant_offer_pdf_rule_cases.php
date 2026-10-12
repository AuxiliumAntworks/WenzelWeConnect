<?php
// Guarded disposable database only. Rules are seeded explicitly, not by runtime schema repair.
$pdo->exec('CREATE TABLE offer_structure_rules(id INT PRIMARY KEY,area_key VARCHAR(80),label VARCHAR(180),parent_key VARCHAR(80),sort_order INT,numbering_enabled INT,is_superblock INT,is_active INT)');
$insert=$pdo->prepare('INSERT INTO offer_structure_rules VALUES(?,?,?,?,?,?,?,?)');$ruleId=0;
foreach(App\Services\OfferStructureService::defaultRules() as $rule)$insert->execute([++$ruleId,$rule['area_key'],$rule['label'],$rule['parent_key'],$rule['sort_order'],$rule['numbering_enabled'],$rule['is_superblock'],$rule['is_active']]);
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-offer-structure.sql')) as $sql)$pdo->exec($sql);
$service=new App\Tenancy\TenantOfferPdfRules($pdo);
$capture=static function(int $tenant)use($pdo,$service):array{
 $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
 try{return $service->capture($tenant);}finally{$pdo->rollBack();}
};
$first=$capture($w);repairAssert(count($first)>0,'Wenzel rules missing');repairAssert($capture($g)===$capture($w),'Global rules differ by tenant/grant');
$pdo->exec("INSERT INTO tenant_offer_resource_grants SELECT resource_kind,resource_id,$g,1,NOW() FROM tenant_offer_resources WHERE resource_kind='structure_rule'");
repairAssert($capture($g)===$first,'Explicit structure grants differ');
$id=(int)$pdo->query("SELECT id FROM offer_structure_rules WHERE area_key='general'")->fetchColumn();
$pdo->exec("UPDATE offer_structure_rules SET label='Changed synthetic rule' WHERE id=$id");
repairAssert($capture($w)!==$first,'Changed rule absent from new capture');
repairAssert(!in_array('Changed synthetic rule',array_column($first,'label'),true),'Captured rule mutated');
$pdo->exec("DELETE FROM tenant_offer_resource_grants WHERE resource_kind='structure_rule' AND tenant_id=$g");repairAssert($capture($g)===$capture($w),'Global rules differ by tenant/grant');
$pdo->exec("INSERT INTO offer_structure_rules VALUES(9999,'foreign_only','Foreign only','',9999,1,0,1)");
$pdo->exec("INSERT INTO tenant_offer_resources VALUES('structure_rule',9999,$g)");
repairAssert(in_array('foreign_only',array_column($capture($w),'area_key'),true),'Global rule incorrectly hidden');
$pdo->exec("DELETE FROM tenant_offer_resources WHERE resource_kind='structure_rule' AND resource_id=9999");$pdo->exec('DELETE FROM offer_structure_rules WHERE id=9999');
echo "PDF rule capture: Global catalog across tenants independent of legacy ownership/grants, read-only transaction and captured values passed.\n";
