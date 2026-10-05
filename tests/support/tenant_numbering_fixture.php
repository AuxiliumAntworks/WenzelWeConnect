<?php
// Synthetic fixture, called only after local socket validation.
 $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20)); INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'locked'),(4,'active')");
 require __DIR__.'/tenant_administration_global_roles.php';
 $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','SYSADMIN'),(2,'superadmin','SUPERADMIN'); INSERT INTO user_roles VALUES(1,1),(3,1),(4,2)");
 foreach(['tenant-foundation.sql','tenant-operation-settings.sql'] as $file)foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(dirname(__DIR__)).'/tools/local-test/'.$file)) as $sql)$pdo->exec($sql);
 $pdo->exec("CREATE TABLE offer_settings(setting_key VARCHAR(100) PRIMARY KEY,setting_value TEXT,setting_type VARCHAR(20),label TEXT,description TEXT,is_active INT,created_at DATETIME,updated_at DATETIME)");
 $pdo->exec("CREATE TABLE offer_companies(id INT PRIMARY KEY,name VARCHAR(100),number_prefix VARCHAR(24),is_default INT,is_active INT); INSERT INTO offer_companies VALUES(1,'Wenzel Logistics GmbH','WEL',1,1),(2,'WeCombi GmbH','WEC',0,1),(3,'WeCo GmbH','WER',0,1)");
 $pdo->exec("CREATE TABLE wenzel_contacts(id INT PRIMARY KEY,name VARCHAR(90),sort_order INT,is_active INT); INSERT INTO wenzel_contacts VALUES(1,'Own',1,1),(2,'Other',1,1),(3,'Inactive',1,0); CREATE TABLE tenant_internal_contacts(tenant_id INT,contact_id INT); INSERT INTO tenant_internal_contacts VALUES(1,1),(2,2),(1,3)");
 $pdo->exec('CREATE TABLE offers(offer_number VARCHAR(100) UNIQUE); CREATE TABLE customers(main_customer_number VARCHAR(100) UNIQUE); CREATE TABLE cooperation_agreements(agreement_number VARCHAR(100) UNIQUE)');
 foreach(['offer_number_prefix'=>'AN','offer_number_format'=>'AN{yy}-{number:5}','offer_number_digits'=>'5','offer_number_next'=>'607','customer_number_prefix'=>'K','customer_number_format'=>'K{number:5}','customer_number_digits'=>'6','customer_number_next'=>'15736','cooperation_number_format'=>'KV{yy}-{number:5}','cooperation_number_next'=>'3','default_validity_days'=>'14','default_currency'=>'EUR','default_wenzel_contact_id'=>'0'] as $k=>$v)App\Services\OfferSettingStore::save($pdo,$k,$v);
 foreach(['offers'=>['WEL',585],'customers'=>['K',15726],'cooperations'=>['WEL-KV',3]] as $kind=>[$prefix,$next])$pdo->prepare('INSERT INTO tenant_number_ranges(tenant_id,kind,prefix,format,next_value) VALUES(1,?,?,?,?)')->execute([$kind,$prefix,'{prefix}{yy}-{number:5}',$next]);
 $pdo->exec('CREATE TABLE tenant_company_identity_assignments(company_id INT PRIMARY KEY,tenant_id INT); INSERT INTO tenant_company_identity_assignments VALUES(2,3)');
 $migration=file_get_contents(dirname(dirname(__DIR__)).'/_database/migrations/379_tenant_offer_numbering_defaults.sql');foreach([1,2] as $repeat)foreach(App\Database\MigrationRunner::splitStatements($migration) as $sql)$pdo->exec($sql);

 foreach(['offer_templates','offer_sections','offer_items','offer_documents'] as $table)$pdo->exec('CREATE TABLE '.$table.'(id INT PRIMARY KEY)');

 $pdo->exec('ALTER TABLE wenzel_contacts ADD department_id INT; CREATE TABLE wenzel_contact_departments(id INT,name VARCHAR(50),sort_order INT)');
