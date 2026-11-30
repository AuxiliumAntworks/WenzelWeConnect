<?php
// Runs only inside the guarded disposable MariaDB workflow fixture.
$hasTable=static fn(string $table):bool=>App\Core\DatabaseSchema::tableExists($pdo,$table);
$hasColumn=static fn(string $table,string $column):bool=>isset(App\Core\DatabaseSchema::columns($pdo,$table)[$column]);
foreach(['offer_contact_assignments','offer_customer_contacts','offer_approvals','offer_sections',
    'offer_items','offer_block_instances','offer_freight_tariff_lines','offer_freight_matrices',
    'offer_freight_price_adjustments','offer_locations'] as $table){
    if(!$hasTable($table))$pdo->exec("CREATE TABLE `$table`(id INT PRIMARY KEY,offer_id INT NOT NULL) ENGINE=InnoDB");
}
foreach(['offer_freight_matrix_rows','offer_freight_matrix_cells'] as $table){
    if(!$hasTable($table))$pdo->exec("CREATE TABLE `$table`(id INT PRIMARY KEY,offer_matrix_id INT NOT NULL) ENGINE=InnoDB");
}
foreach(['customer_contact_id'=>'INT','is_primary'=>'TINYINT(1)','receive_email'=>'TINYINT(1)','sort_order'=>'INT'] as $column=>$type){
    if(!$hasColumn('offer_customer_contacts',$column))$pdo->exec("ALTER TABLE offer_customer_contacts ADD `$column` $type NULL");
}
foreach(['name_addition'=>'VARCHAR(190)','street'=>'VARCHAR(190)','street_addition'=>'VARCHAR(190)',
    'zip'=>'VARCHAR(20)','city'=>'VARCHAR(120)','country_code'=>'VARCHAR(2)','email'=>'VARCHAR(190)',
    'phone'=>'VARCHAR(80)','customer_logo_path'=>'VARCHAR(500)'] as $column=>$type){
    if(!$hasColumn('customers',$column))$pdo->exec("ALTER TABLE customers ADD `$column` $type NULL");
}
$pdo->exec('CREATE TABLE IF NOT EXISTS customer_contacts(id INT PRIMARY KEY,customer_id INT,first_name VARCHAR(120),last_name VARCHAR(120)) ENGINE=InnoDB');
foreach(['salutation'=>'VARCHAR(80)','title'=>'VARCHAR(80)','position'=>'VARCHAR(120)','department'=>'VARCHAR(120)',
    'email'=>'VARCHAR(190)','phone'=>'VARCHAR(80)','mobile'=>'VARCHAR(80)'] as $column=>$type){
    if(!$hasColumn('customer_contacts',$column))$pdo->exec("ALTER TABLE customer_contacts ADD `$column` $type NULL");
}
$pdo->exec("UPDATE customers SET street='Testgasse 1',zip='1010',city='Wien',country_code='AT' WHERE id IN(1,2)");
if($hasColumn('customers','customer_logo_path'))$pdo->exec('UPDATE customers SET customer_logo_path=NULL WHERE id IN(1,2)');
$pdo->exec("CREATE TABLE cooperation_agreements(id INT PRIMARY KEY,offer_id INT NOT NULL,agreement_number VARCHAR(190) UNIQUE,original_offer_number VARCHAR(190),intro_text LONGTEXT,customer_signatory_name VARCHAR(190),wenzel_signatory_name VARCHAR(190)) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE tenant_company_contacts(tenant_id INT PRIMARY KEY,central_json JSON,branches_json JSON,pdf_title VARCHAR(190),page_break_mode VARCHAR(40),revision INT) ENGINE=InnoDB");
$pdo->prepare('INSERT INTO tenant_company_contacts VALUES(?,?,?,?,?,1)')->execute([$w,json_encode(['company_name'=>'Wenzel Logistics GmbH']), '[]','Firmenkontakt','none']);
$pdo->prepare('INSERT INTO tenant_company_contacts VALUES(?,?,?,?,?,1)')->execute([$g,json_encode(['company_name'=>'GlobalMind Test GmbH']), '[]','Firmenkontakt','none']);
$base=App\Tenancy\TenantDesignCatalog::defaults();
$pdo->exec('DELETE FROM tenant_design_profiles');
$pdo->prepare('INSERT INTO tenant_design_profiles VALUES(0,NULL,?,1)')->execute([json_encode($base)]);
$pdo->prepare('INSERT INTO tenant_design_profiles VALUES(?,?,?,1)')->execute([$w,$w,'{}']);
$pdo->prepare('INSERT INTO tenant_design_profiles VALUES(?,?,?,1)')->execute([$g,$g,'{}']);
$pdo->exec("INSERT INTO tenant_role_action_permissions VALUES($w,1,'offers','action.offers.cooperation.open',1),($g,3,'offers','action.offers.cooperation.open',1),($g,3,'offers','action.offers.view',1)");
$pdo->exec("INSERT INTO offers(id,customer_id,offer_number,title,status,tenant_id,offer_company_id) VALUES(700,1,'W-700','Synthetic Wenzel KV','draft',$w,1),(701,2,'G-701','Synthetic second tenant KV','draft',$g,2)");
$pdo->exec("INSERT INTO tenant_offer_creators VALUES($w,700,1)");
$pdo->exec("INSERT INTO tenant_offer_resource_grants VALUES('company',1,$w,1,NOW()),('company',2,$g,1,NOW())");
$pdo->exec("INSERT INTO cooperation_agreements VALUES(700,700,'WKV26-00700','W-700','Wenzel KV Einleitung','Kunde W','Wenzel U'),(701,701,'GKV26-00701','G-701','GlobalMind KV Einleitung','Kunde G','GlobalMind U')");
$prepare=new App\Tenancy\TenantOfferPdfPreparation($pdo,dirname(__DIR__,2));
$first=$prepare->captureCooperation(1,$w,700);
repairAssert(($first['cooperation']['tenant_code']??'')==='wenzel','Wenzel KV stand lost tenant');
// GM-5 (28.11.2026): the Wenzel company name comes from its tenant headquarters like every tenant (live identical value).
repairAssert(($first['cooperation']['company_name']??'')==='Wenzel Logistics GmbH','Wenzel KV company name from headquarters');
$pdo->prepare('UPDATE tenant_company_contacts SET central_json=? WHERE tenant_id=?')->execute([json_encode(['company_name'=>'Wenzel Zentrale Test GmbH']),$w]);
repairAssert(($prepare->captureCooperation(1,$w,700)['cooperation']['company_name']??'')==='Wenzel Zentrale Test GmbH','Wenzel KV company name must follow the headquarters');
$pdo->prepare('UPDATE tenant_company_contacts SET central_json=? WHERE tenant_id=?')->execute([json_encode(['company_name'=>'Wenzel Logistics GmbH']),$w]);
$second=$prepare->captureCooperation(1,$g,701);
repairAssert(($second['cooperation']['company_name']??'')==='GlobalMind Test GmbH','Second tenant KV company missing');
$byNumber=$prepare->captureCooperation(1,$g,700,'GKV26-00701');
repairAssert((int)$byNumber['offer_id']===701,'Legacy KV number did not take precedence over ID');
$fails(fn()=>$prepare->captureCooperation(1,$w,701));
$fails(fn()=>$prepare->captureCooperation(1,$g,700));
$pdfRoot=sys_get_temp_dir().'/wc-kv-native-pdf-'.bin2hex(random_bytes(6));
mkdir($pdfRoot.'/temp',0700,true);
try{
    $binary=(new App\Tenancy\TenantOfferPdfRenderer($pdfRoot.'/temp'))->render($second);
    repairAssert(str_starts_with($binary,'%PDF-'),'Second tenant native KV PDF missing');
    $output=(new App\Tenancy\TenantOfferCooperationPdf($pdo,$pdfRoot))->create(1,$g,701);
    repairAssert(str_starts_with($output['binary'],'%PDF-') && $output['filename']==='kooperationsvereinbarung-GKV26-00701.pdf',
        'Second tenant native KV service output differs');
    // The legacy Wenzel renderer reads cover contacts via Database::pdo(). Keep
    // that path on the same disposable fixture connection, never the project .env.
    $databasePdo=new ReflectionProperty(App\Core\Database::class,'pdo');
    $previousPdo=$databasePdo->getValue();
    $databasePdo->setValue(null,$pdo);
    try{
        $wenzelOutput=(new App\Tenancy\TenantOfferCooperationPdf($pdo,$pdfRoot))->create(1,$w,700);
    }finally{
        $databasePdo->setValue(null,$previousPdo);
    }
    repairAssert(str_starts_with($wenzelOutput['binary'],'%PDF-') && $wenzelOutput['filename']==='kooperationsvereinbarung-WKV26-00700.pdf',
        'Wenzel native KV service output differs');
}finally{
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pdfRoot,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($iterator as $file){if($file->isDir()&&!$file->isLink())rmdir($file->getPathname());else unlink($file->getPathname());}
    rmdir($pdfRoot);
}
echo "KV PDF native capture/render: both tenant snapshots, number precedence, cross-tenant denial and both PDF outputs passed.\n";
$child=proc_open([PHP_BINARY,__DIR__.'/tenant_offer_cooperation_pdf_http_child.php',$database,(string)$w,(string)$g],
    [1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__,2));
repairAssert(is_resource($child),'Native KV HTTP child could not start');
$childOutput=(string)stream_get_contents($pipes[1]);fclose($pipes[1]);
$childError=(string)stream_get_contents($pipes[2]);fclose($pipes[2]);
$childStatus=proc_close($child);
repairAssert($childStatus===0,'Native KV HTTP child failed: '.substr($childError,0,1500));
echo $childOutput;
