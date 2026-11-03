<?php
// Read-only post-upload check for Paket B-II-a. No writes, no secrets in output.
$expected=array (
  'app/Tenancy/TenantLegacyCustomerMirror.php' => '9203d7b39f5dd2938d6f2ffb85dd246245278686c492c7bd95fb942ce97dfd27',
  'app/Http/Controller/ContactSettingsController.php' => 'd64704ab05755b028993569dfb72666ba1bbc18048e75abf5cbd62d3ebcad27a',
  'app/Http/Controller/TenantAreaReleaseController.php' => 'bc611bbeb9d9fc9d0ef6632f9a9a1f4d352358b35e1c2073e37caa733d357ea8',
  'app/Services/Address0ImportAnalysisService.php' => '18b8439c8c876e2c7964834fed5e9d2b441a93afddb46b352733fc282e7d0151',
  'app/Services/CustomerActivityNotificationService.php' => '9f7b10c9bc286cc7e103c505f84e5422e785c9b33dc84c298a8c919dc0d1f4d8',
  'app/Services/CustomerFormService.php' => 'c8d5745a24b77fe9525053b11394b057dcd457f419847da2c6c30c69342f3d0c',
  'app/Services/CustomerOfferContactService.php' => 'aed4912c880f759c229f5b602312e2811839939640f69e9b63a35ff5d0ad4b66',
  'app/Services/PublicRequestRepository.php' => 'f76008ae85c4b52dd7c2de1164d543d3ef7d4cb58f45639b6a51297e5bc35f73',
  'app/Services/SalesAssignmentService.php' => 'c38b5165432ff1192e3ec9547229b31dcf72744d1d181d950936c06fdfc022aa',
  'app/Services/UserReassignmentService.php' => '9702712f73f59fb1820db278431522488c0ca4e15e5605c8d816a437c8f7268b',
  'app/Tenancy/TenantAreaReleases.php' => '5dd1f455099aacb1d306c4b7462d9822eb060815f20ba02c388185117e0b80a9',
  'app/Tenancy/TenantContactEditor.php' => '118e85c4fae11b497f412cc96ce49a5b6616dbb6a0635e6fb2a2541bacfc2943',
  'app/Tenancy/TenantCustomerDocumentLookup.php' => '5d541c7d40f8fc337047973758d2f71d134a0eda87163d8ce9382d5d5e09179e',
  'app/Views/tenancy/area-releases.php' => '99405d151faeab75000ef7735d2cdb2847d8fd6d2ad19b5a5c7e72275dd03f3e',
);
$root=getcwd();$ok=0;
foreach($expected as $f=>$h){$a=is_file("$root/$f")?hash_file('sha256',"$root/$f"):null;if($a===$h)$ok++;else echo ($a===null?'FEHLT      ':'ABWEICHEND ').$f."\n";}
echo "gleich: $ok von ",count($expected),"\n";
$env=[];foreach(file($root.'/.env',FILE_IGNORE_NEW_LINES)?:[] as $l){if(preg_match('/^\s*(DB_[A-Z]+)\s*=\s*(.*)$/',$l,$m))$env[$m[1]]=trim($m[2]," \t\"'");}
$pdo=new PDO('mysql:host='.($env['DB_HOST']??'localhost').';port='.($env['DB_PORT']??'3306').';dbname='.($env['DB_DATABASE']??'').';charset=utf8mb4',$env['DB_USERNAME']??'',$env['DB_PASSWORD']??'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);unset($env);
$pdo->exec('SET SESSION TRANSACTION READ ONLY');$pdo->beginTransaction();
$q=function($sql)use($pdo){try{return $pdo->query($sql)->fetchAll();}catch(Throwable $e){return 'FEHLER: '.$e->getMessage();}};
$f=['status','customer_type','responsible_user_id','default_processor_contact_id','default_sales_contact_id','internal_note','cas_notes','general_info','financial_data','financial_data_source','financial_data_updated_at'];
$eq=implode(' AND ',array_map(fn($x)=>"BINARY CONCAT(r.`$x`) <=> BINARY CONCAT(c.`$x`)",$f));
$out=[
 'audit_action_check_481'=>$q("SELECT CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME='chk_tenant_area_audit_action'"),
 'legacy_pending'=>$q("SELECT COUNT(*) n FROM customers c LEFT JOIN customer_tenant_relations r ON r.tenant_id=1 AND r.customer_id=c.id WHERE r.customer_id IS NULL OR NOT ($eq)"),
 'relations_tenant1'=>$q('SELECT COUNT(*) n,MAX(revision) max_revision FROM customer_tenant_relations WHERE tenant_id=1'),
 'customer_area_releases'=>$q("SELECT tenant_id,is_released FROM tenant_area_releases WHERE area='customers'"),
 'adopt_audit'=>$q("SELECT COUNT(*) n FROM tenant_area_release_audit WHERE action='adopt'"),
 'payment_rollout'=>$q('SELECT enabled FROM tenant_customer_payment_rollout'),
];
$pdo->rollBack();
echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),"\n";
foreach(['../logs/error_log'] as $lf){$p="$root/$lf";if(!is_file($p))continue;$h=fopen($p,'r');fseek($h,max(0,filesize($p)-400000));$n=0;while(($l=fgets($h))!==false){if(preg_match('/TenantLegacyCustomerMirror|TenantAreaReleases|TenantContactEditor|TenantCustomerDocumentLookup|CustomerActivityNotification|CustomerOfferContactService|SalesAssignmentService|UserReassignment|PublicRequestRepository|Address0Import|CustomerFormService|ContactSettingsController|area-releases/',$l)){$n++;if($n<=10)echo "LOG: ",substr(trim($l),0,300),"\n";}}fclose($h);echo "log treffer: $n\n";}
