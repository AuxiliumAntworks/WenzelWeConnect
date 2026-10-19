<?php
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents($root.'/_database/migrations/455_customer_document_completion.sql')) as $sql)$pdo->exec($sql);

$pdo=new App\Core\AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
App\Core\Audit::ensureChangeLogStorage($pdo);
$pdo->exec('ALTER TABLE change_logs AUTO_INCREMENT=900000');
$_SESSION['user_id']=3;
putenv('WECONNECT_DOCUMENT_AUDITED_TEST=1');
$input=['offer_company_id'=>'1','customer_id'=>'1','customer_contact_id'=>'','offer_id'=>'1','title'=>'Synthetic audited document','subject'=>'Synthetic audited document','body_html'=>'<p>Version 1 synthetic</p>','document_date'=>'2026-10-19','responsible_user_id'=>'','responsible_user_original'=>'','attachment_ids'=>[]];
$result=(new App\Tenancy\TenantCustomerDocumentMutation($pdo))->create(3,$w,bin2hex(random_bytes(16)),$input);
$check($result['document_id']<900000,'create returns business row, not automatic change-log id');

$check((int)$pdo->query('SELECT COUNT(*) FROM change_logs')->fetchColumn()>0,'automatic production audit adapter actually writes change logs');
$operation=$pdo->query('SELECT * FROM tenant_document_operations ORDER BY id DESC LIMIT 1')->fetch();
$check((int)$operation['document_id']===$result['document_id'],'create operation binds real document id');
$actions=new App\Tenancy\TenantOfferCustomerDocumentActions($pdo);
$service=new App\Tenancy\TenantCustomerDocumentReviewNotification($pdo,$transport);
// The normal completion suite below now exercises actual audited statements, including retries and rollback.
