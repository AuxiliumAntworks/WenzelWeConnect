<?php
declare(strict_types=1);
ob_start();require dirname(__DIR__,2).'/tools/local-test/prepare-tenant-foundation.php';ob_end_clean();
$action=$argv[1]??'';$key=$argv[2]??'';
if(!preg_match('/^[a-f0-9]{32}$/D',$key))throw new RuntimeException('Synthetic key required');
$s=$pdo->prepare('SELECT id FROM customers WHERE name=?');$s->execute(['LOCAL-CUSTOMER-'.$key]);$ids=$s->fetchAll(PDO::FETCH_COLUMN);
if($action==='verify'){
 if(count($ids)!==1)throw new RuntimeException('Expected one shared customer');
 $s=$pdo->prepare('SELECT * FROM customer_tenant_relations WHERE tenant_id=1 AND customer_id=?');$s->execute([$ids[0]]);$r=$s->fetch();
 if($r['internal_note']!=='PRIVATE-UPDATED-'.$key||(int)$r['payment_terms_days']!==45||$r['potential_amount']!==null)throw new RuntimeException('Private values not saved correctly');
 $s=$pdo->prepare('SELECT internal_note FROM customers WHERE id=?');$s->execute([$ids[0]]);if(str_contains((string)$s->fetchColumn(),'PRIVATE-'))throw new RuntimeException('Private value written to shared customer');
 echo "Customer HTTP writes persist only in current relation.\n";
}elseif($action==='cleanup'){
 $pdo->beginTransaction();
 foreach($ids as $id){
  foreach(['customer_tenant_audit','customer_tenant_discount_tiers','customer_tenant_relations'] as $table)$pdo->prepare("DELETE FROM $table WHERE customer_id=?")->execute([$id]);
  $pdo->prepare('DELETE FROM customers WHERE id=?')->execute([$id]);
 }
 $pdo->commit();
}else throw new RuntimeException('Unknown action');
