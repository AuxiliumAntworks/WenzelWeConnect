<?php
declare(strict_types=1);
// Included only by the owned socket-only random-database fixture. No production connection.
$before=$state();$started=hrtime(true);
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents($root.'/_database/migrations/455_customer_document_completion.sql')) as $sql)$pdo->exec($sql);
$migrationMs=(hrtime(true)-$started)/1e6;
$check($state()===$before,'repeated additive completion migration preserves every existing row');
$pdo->beginTransaction();
$insert=$pdo->prepare('INSERT INTO customer_documents(customer_id,tenant_id,offer_company_id,document_type,title,created_by,created_at,updated_at) VALUES(1,?,1,"letter",?,3,NOW(),NOW())');
for($i=0;$i<1000;$i++)$insert->execute([$w,'Synthetic rollout load '.$i]);
$pdo->commit();$started=hrtime(true);
$result=(new App\Tenancy\TenantCustomerDocumentRollout($pdo))->prepare(3,$w);$prepareMs=(hrtime(true)-$started)/1e6;
$check($result['new_baselines']>=1000,'additive preparation includes documents created after first preparation');
$started=hrtime(true);$result=(new App\Tenancy\TenantCustomerDocumentRollout($pdo))->prepare(3,$w);$repeatMs=(hrtime(true)-$started)/1e6;
$check($result['new_baselines']===0,'resumed large preparation does not replace previous baselines');
file_put_contents($root.'/evidence/migration-load.json',json_encode(['synthetic_only'=>true,'additional_documents'=>1000,'repeat_migration_ms'=>$migrationMs,'prepare_ms'=>$prepareMs,'repeat_prepare_ms'=>$repeatMs,'production_timing_proven'=>false],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
