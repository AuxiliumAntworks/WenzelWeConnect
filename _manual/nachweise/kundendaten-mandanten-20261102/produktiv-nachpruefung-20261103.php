<?php
// Read-only post-upload check for Paket B-I. No writes, no secrets in output.
$expected=array (
  'app/Services/CustomerMasterAudit.php' => 'ab463d713a27a6ac456b227b884781ad2d5ca9e86fcba5681a9ac1b38936e5b5',
  'app/Tenancy/CustomerActionCatalog.php' => 'da9556d8294fe7ab839a1e10761e1227301572b5234757e6e0afbd768dcbf280',
  'app/Tenancy/CustomerActionPermissionResolver.php' => '4e87ff9fe142231960ced61e22a9b614c4082b15cc8f79747cb239e5021c77da',
  'app/Tenancy/CustomerReadMode.php' => '53a4dcd5fac58537de59065d63e87a99e33a3b3f35b1745e96858d0a6d0630d6',
  'app/Tenancy/CustomerTenantGuard.php' => '6e788624506362873a2b51e513eeeb5de2d6cdbfe1cf4e5d22f15b7a5c740f66',
  'app/Tenancy/TenantBaseSetup.php' => 'b0edbebb7760d46610cb76ab1a8a7044f143361f850d1544add197618d25c453',
  'app/Tenancy/TenantLegacyOwner.php' => '9d93ed66587d8a8ed77a388abe41401d13871347995111bcd28b24043d7e83d5',
  'app/Http/Controller/ContactSignatureController.php' => '7f2acb1742e9f5085fb3295aa423b79595f8e6b264c1d37955fcbc57a12210cb',
  'app/Http/Controller/CustomerAddressController.php' => '67142b10c40261b4d9fae32fe564b6b9ebe69b1548328bee34b72caa29bd7d42',
  'app/Http/Controller/CustomerContactController.php' => 'f122d4f2990a8c0d1cbd00bff67c4b6d8909d3f794ae7658422582e33f8dee26',
  'app/Http/Controller/CustomerController.php' => '5521c37d3ad164a385ff50296a6689c2de879b99826fcd30b361ed6f44f7da74',
  'app/Http/Controller/TenantAreaReleaseController.php' => '657080894b9f71dddaf29ef66d53ab93fe209d3c4b6f3a70ebc1f1e0edae9857',
  'app/Http/TenantAreaBoundary.php' => '5c3045920c5b416c1c4adb91f1d1e7ab2a1352768573dc4744a8c916417d4d60',
  'app/Http/routes.php' => 'a7567268ca17c8edfde67f00bfa7cad4a234771295be72ad2ec8c9fc2f92e198',
  'app/Services/CustomerAddressDeleteService.php' => '05e63dc7048ceb049634855871ce246aa0b9fc8c391a7d018c07ad3b49ce9987',
  'app/Services/CustomerAddressEditService.php' => 'b4a97d7209a544bf660f4b1d1e2b626b6f0b7ec7684cad9250da697fbd3e7052',
  'app/Services/CustomerFormService.php' => '245035165e3b42358093bc9c65e526bc6bcff297fab8890e422f389cc7ee6138',
  'app/Services/CustomerPortalPresentationService.php' => '114fa42165664a9ae634f48af9dd9f43f217ee37b0aa63d5d6372242e1b8fe20',
  'app/Services/OfferCustomerContactCreateService.php' => 'ada027d11be0dd48f0405e40ac7dfd3d563c7802172f8e1962f6eb42b6d7bf51',
  'app/Tenancy/TenantAddressMapAccess.php' => '11d3ae65949999e2fbc9787a9ae12c44f27057cda90b17ecb18f06b2aadfb0ce',
  'app/Tenancy/TenantAddressMapPdfContext.php' => '5cfb7be89ef0debf0c00badac8cdf34043f136fb3a72c86f2e8ae89bdb833e23',
  'app/Tenancy/TenantAreaReleases.php' => '99778a5009e5ce861ace3487ac31b42e05e8856d5470c30a84d0667744de870c',
  'app/Tenancy/TenantCompanyContacts.php' => '759b6cc0483336b9a751189d2cecd0aa0aef60480c05fb95cb9163f2b4dceec9',
  'app/Tenancy/TenantContactScope.php' => '290fe22fadc91d5ac5ea7542ca73273a698b1dc97af6fe0cd7e71d1371c62bd8',
  'app/Tenancy/TenantCustomerDefaults.php' => 'a70827228e5b45df83b6477103ee12e3e439c615f8fd67112a18935176560014',
  'app/Tenancy/TenantCustomerPaymentTerms.php' => '92420ce650bbe9d638b04a29855138076f773bd633b72ab0439d1af2997a86c5',
  'app/Tenancy/TenantCustomerRelation.php' => 'dc20a7b78db47783be84660634766d20026cca26c9dd08c5012f5084826c2f4a',
  'app/Views/customers/address-maps.php' => 'e19013f924cf3d7676d4eeccf8bae70f0fd0a7b01a8c06f0af4c49a7eed1a188',
  'app/Views/customers/form.php' => '271fcca8855b0d0586a4b25e6576bb73d5bc908c73186db04b81c6ec2079f508',
  'app/Views/customers/show.php' => '41434a02eba3e9062441a1d6771ec87bc059b400cb52672396ff11ef7ab120af',
  'app/Views/tenancy/area-releases.php' => '04aded20d8f8af1654d01ac93dbfb529a7759d0274c10a1103fe99d732f75867',
  '_database/migrations/479_tenant_area_release_audit_setup.sql' => '48db4117bb8634063a05d30b9ed95db802ee83f4a29fbb21272b958fd8d71d22',
  '_database/migrations/480_customer_master_audit.sql' => 'd4c3903a51a250569c9964e859134f5695eae490b254e39e4c798895b3baaf76',
);
$root=getcwd();$ok=0;
foreach($expected as $f=>$h){if(str_starts_with($f,'_database/')&&!is_file("$root/$f")){echo "nicht auf Server (ok, nur phpMyAdmin) $f\n";continue;}$a=is_file("$root/$f")?hash_file('sha256',"$root/$f"):null;if($a===$h)$ok++;else echo ($a===null?'FEHLT      ':'ABWEICHEND ').$f."\n";}
echo "gleich: $ok von ",count($expected),"\n";
$env=[];$sw='ungesetzt';foreach(file($root.'/.env',FILE_IGNORE_NEW_LINES)?:[] as $l){if(preg_match('/^\s*(DB_[A-Z]+)\s*=\s*(.*)$/',$l,$m))$env[$m[1]]=trim($m[2]," \t\"'");if(preg_match('/^\s*TENANT_CUSTOMER_READS\s*=\s*(.*)$/',$l,$m))$sw=trim($m[1]," \t\"'");}
echo "TENANT_CUSTOMER_READS: $sw\n";
$pdo=new PDO('mysql:host='.($env['DB_HOST']??'localhost').';port='.($env['DB_PORT']??'3306').';dbname='.($env['DB_DATABASE']??'').';charset=utf8mb4',$env['DB_USERNAME']??'',$env['DB_PASSWORD']??'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);unset($env);
$pdo->exec('SET SESSION TRANSACTION READ ONLY');$pdo->beginTransaction();
$q=function($sql)use($pdo){try{return $pdo->query($sql)->fetchAll();}catch(Throwable $e){return 'FEHLER: '.$e->getMessage();}};
$out=[
 'audit_checks_479'=>$q("SELECT CONSTRAINT_NAME,CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='tenant_area_release_audit' ORDER BY CONSTRAINT_NAME"),
 'master_audit_480'=>$q("SELECT entity,action,tenant_id,COUNT(*) n,MAX(occurred_at) last FROM customer_master_audit GROUP BY entity,action,tenant_id"),
 'master_audit_checks'=>$q("SELECT CONSTRAINT_NAME FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='customer_master_audit' ORDER BY CONSTRAINT_NAME"),
 'contacts_created_tenant'=>$q("SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customer_contacts' AND COLUMN_NAME='created_tenant_id'"),
 'contacts_by_created_tenant'=>$q("SELECT created_tenant_id,COUNT(*) n FROM customer_contacts GROUP BY created_tenant_id"),
 'area_releases'=>$q('SELECT tenant_id,area,is_released,revision FROM tenant_area_releases ORDER BY tenant_id,area'),
 'area_audit_last'=>$q('SELECT tenant_id,area,actor_id,action,occurred_at FROM tenant_area_release_audit ORDER BY id DESC LIMIT 5'),
 'operation_primary'=>$q('SELECT tenant_id FROM tenant_operation_primary WHERE id=1'),
 'tenant_customer_scopes'=>$q("SELECT tenant_id,scope_code,is_enabled FROM tenant_permission_scopes WHERE scope_code='customers' ORDER BY tenant_id"),
];
$pdo->rollBack();
echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),"\n";
// PHP errors since upload mentioning the new classes (error log lines only, file names, no data)
foreach(['../logs/error_log','../logs/php_error.log','storage/logs/php-error.log'] as $lf){$p="$root/$lf";if(!is_file($p))continue;$h=fopen($p,'r');fseek($h,max(0,filesize($p)-400000));$n=0;while(($l=fgets($h))!==false){if(preg_match('/Customer(MasterAudit|ActionCatalog|ActionPermission|ReadMode|TenantGuard)|TenantBaseSetup|TenantLegacyOwner|TenantAreaReleases|customer_master_audit|created_tenant_id/',$l)){$n++;if($n<=10)echo "LOG $lf: ",substr(trim($l),0,300),"\n";}}fclose($h);echo "log $lf treffer: $n\n";}
