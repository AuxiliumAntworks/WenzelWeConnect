<?php
declare(strict_types=1);

use App\Services\CustomerDocumentService as LetterDocuments;
use App\Tenancy\TenantCustomerDocumentFileSnapshot as LetterFiles;

$root = dirname(__DIR__, 2);
$loader = require $root.'/vendor/autoload.php';
$loader->setPsr4('App\\', $root.'/app');
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
$beforeEnv = $_ENV;
$_ENV['APP_ENV']='production'; $_ENV['TENANT_OFFER_READS']='0';
$_ENV['APP_KEY']='synthetic-offer-letter-pdf-test-key-only-20261016';
$pdo->exec('CREATE TABLE customer_contacts(id INT UNSIGNED PRIMARY KEY,customer_id INT, salutation VARCHAR(20),title VARCHAR(50),first_name VARCHAR(100),last_name VARCHAR(100),email VARCHAR(100)) ENGINE=InnoDB');
$pdo->exec('ALTER TABLE customers ADD name_addition VARCHAR(100),ADD street VARCHAR(100),ADD street_addition VARCHAR(100),ADD zip VARCHAR(20),ADD city VARCHAR(100),ADD country_code VARCHAR(2),ADD email VARCHAR(100)');
$pdo->exec("UPDATE customers SET street='Teststraße 1',zip='8402',city='Werndorf',country_code='AT' WHERE id=1");
$pdo->exec('ALTER TABLE users ADD signature_text TEXT');
$pdo->exec('ALTER TABLE offer_companies ADD service_scope VARCHAR(30) DEFAULT "all",ADD letterhead_path VARCHAR(500),ADD sender_name VARCHAR(190),ADD sender_address VARCHAR(500),ADD is_default TINYINT DEFAULT 0,ADD is_active TINYINT DEFAULT 1,ADD sort_order INT DEFAULT 10');
$pdo->exec('UPDATE offer_companies SET is_default=1 WHERE id=1');
$pdo->exec('CREATE TABLE offer_settings(setting_key VARCHAR(150) PRIMARY KEY,setting_value TEXT,is_active TINYINT,setting_type VARCHAR(30),label VARCHAR(255),description TEXT,created_at DATETIME,updated_at DATETIME)');
App\Services\OfferCompanyService::ensureSchema($pdo);
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents($root.'/_database/migrations/242_customer_documents.sql')) as $sql) $pdo->exec($sql);
$pdo->exec('ALTER TABLE customer_documents ADD tenant_id INT UNSIGNED,ADD offer_company_id INT UNSIGNED,ADD responsible_user_id INT UNSIGNED');
$pdo->prepare("INSERT INTO tenant_role_action_permissions VALUES(?,1,'offers','action.offers.documents.download',1)")->execute([$w]);
$pdo->exec("INSERT INTO customer_documents(id,customer_id,offer_id,tenant_id,offer_company_id,document_type,document_number,title,subject,body_html,document_date,created_by,responsible_user_id,created_at,updated_at) VALUES(21,1,1,$w,1,'letter','TEST-2026-001','Synthetischer Brief','Angebotsbegleitung','<p>Sehr geehrte Damen und Herren,</p><p>dies ist ein synthetischer Vergleich des bestehenden Briefs.</p><p>{user.name}<br>{user.signature}</p>','2026-10-16',3,1,'2026-10-16 08:00:00','2026-10-16 08:00:00')");
$tmp=sys_get_temp_dir().'/offer-letter-pdf-'.bin2hex(random_bytes(5));mkdir($tmp,0700);
$store=$root.'/storage/customer_documents';
// Never touch a populated or shared application storage tree.
repairAssert(!file_exists($store), 'Synthetic PDF test requires absent customer document storage');
mkdir($store,0700,true);mkdir($store.'/1',0700);mkdir($store.'/2',0700);
$evidence=getenv('WECONNECT_LETTER_PDF_EVIDENCE');
if(is_string($evidence)&&$evidence!=='') {
    repairAssert(str_starts_with(realpath($evidence)?:'', '/private/tmp/') && !is_link($evidence), 'Private evidence path required');
}
$cleanup=static function(string $directory):void {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $file) {
        $file->isDir()&&!$file->isLink()?rmdir($file->getPathname()):unlink($file->getPathname());
    }
    rmdir($directory);
};
try {
    $blank=new Mpdf\Mpdf(['tempDir'=>$tmp]);$blank->WriteHTML('<p> </p>');$blank->Output($tmp.'/letterhead.pdf',Mpdf\Output\Destination::FILE);
    $appendix=new Mpdf\Mpdf(['tempDir'=>$tmp]);$appendix->WriteHTML('<h1>Synthetische PDF-Anlage</h1><p>Unveränderter Anlageninhalt.</p>');$appendix->Output($store.'/1/appendix.pdf',Mpdf\Output\Destination::FILE);
    file_put_contents($store.'/2/history.txt', "Historische Anlage desselben Mandanten\n");
    $setting=$pdo->prepare('INSERT INTO offer_settings(setting_key,setting_value,is_active) VALUES(?,?,1) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
    $setting->execute(['customer_document_letterhead_path',$tmp.'/letterhead.pdf']);
    $setting->execute(['customer_document_pdf_owner_password_encrypted',App\Services\CustomerDocumentPasswordCrypto::encrypt('synthetic-owner-password')]);
    $setting->execute(['signature_template_html','<p>{name} / {email} / {position}</p>']);
    $pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
    $values=App\Services\UserSignatureService::effectiveValues($pdo,1,false);
    repairAssert($pdo->inTransaction() && $values['name']==='Visible person','Missing signature table ended read snapshot or lost defaults');
    repairAssert(!App\Core\DatabaseSchema::tableExists($pdo,'user_signature_values'),'Read-only signature created schema');$pdo->commit();
    App\Services\UserSignatureSchemaService::ensure($pdo);
    $pdo->exec("INSERT INTO user_signature_values(user_id,field_key,value_text,created_at,updated_at) VALUES(1,'position','Persönlicher Signaturwert',NOW(),NOW())");
    $pdo->exec('ALTER TABLE user_signature_values DROP COLUMN ad_error_text');
    $pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
    $values=App\Services\UserSignatureService::effectiveValues($pdo,1,false);
    repairAssert($pdo->inTransaction() && $values['position']==='Persönlicher Signaturwert','Read-only signature tried schema migration or lost override');$pdo->commit();
    (new ReflectionProperty(App\Services\SettingsReader::class,'cache'))->setValue(null,null);
    $insert=$pdo->prepare("INSERT INTO customer_documents(id,customer_id,tenant_id,document_type,title,original_name,stored_name,storage_path,mime_type,file_size,created_at,updated_at) VALUES(?,?,?,'upload',?,?,?,?,?,?,'2026-10-16 08:00:00','2026-10-16 08:00:00')");
    $insert->execute([31,1,$w,'PDF-Anlage','Anlage.pdf','appendix.pdf','1/appendix.pdf','application/pdf',filesize($store.'/1/appendix.pdf')]);
    $insert->execute([32,2,$w,'Historische Anlage','Historie.txt','history.txt','2/history.txt','text/plain',filesize($store.'/2/history.txt')]);
    $pdo->exec('INSERT INTO customer_document_attachments(document_id,attachment_document_id,sort_order,created_at) VALUES(21,32,1,NOW()),(21,31,2,NOW())');
    $state=static function()use($pdo):string {
        $rows=[];foreach(['customer_documents','customer_document_attachments','customer_document_events','offers'] as $table)$rows[$table]=$pdo->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll();
        return hash('sha256',serialize($rows));
    };
    if (defined('TENANT_OFFER_CUSTOMER_LETTER_HTTP_TEST')) { require __DIR__.'/tenant_offer_customer_letter_http_fixture.php'; return; }
    $binary=static function(bool $attachments=true,int $actor=1,int $tenant=0,int $offer=1,int $document=21)use($pdo,$w):array {
        $pdo->statements=[];$pdo->record=true;
        try{return LetterDocuments::offerLetterPdfBinary($pdo,$actor,$tenant?:$w,$offer,$document,$attachments);}
        finally{
            $pdo->record=false;
            foreach($pdo->statements as $sql)repairAssert((bool)preg_match('/\A\s*(SELECT|SHOW|SET TRANSACTION)\b/i',$sql),'Non-read SQL during PDF capture: '.$sql);
        }
    };
    $reject=static function(callable $call)use($pdo,$state):void {
        $before=$state();$denied=false;
        try{$call();}catch(Throwable $e){if(($e instanceof LogicException && !$e instanceof DomainException) || $e instanceof Error || $e instanceof PDOException)throw $e;$denied=true;}
        repairAssert($denied,'Expected letter denial');repairAssert(!$pdo->inTransaction(),'Failed letter left a transaction');repairAssert($state()===$before,'Denied request changed state');
    };
    foreach([false,true] as $with) {
        $_ENV['APP_ENV']='production';$_ENV['TENANT_OFFER_READS']='0';
        $legacyClass=class_exists('App\\Services\\CustomerDocumentServiceReference',false)?'App\\Services\\CustomerDocumentServiceReference':LetterDocuments::class;
        $legacy=$legacyClass::pdfBinary($pdo,21,$with);
        $_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';
        $before=$state();$tenantPdf=$binary($with);
        repairAssert($state()===$before && !$pdo->inTransaction(),'PDF wrote document state or left transaction');
        repairAssert($legacy[0]===$tenantPdf[0] && $tenantPdf[2]==='application/pdf','Filename/MIME changed');
        $name=$with?'attachments':'letter';
        foreach(['legacy'=>$legacy[1],'tenant'=>$tenantPdf[1]] as $kind=>$pdf) {
            repairAssert(str_starts_with($pdf,'%PDF-'),'Invalid PDF');file_put_contents($tmp.'/'.$name.'-'.$kind.'.pdf',$pdf);
            if($evidence)file_put_contents($evidence.'/'.$name.'-'.$kind.'.pdf',$pdf);
        }
        $text=static function(string $file):string {
            $pipes=[];$process=proc_open(['/opt/homebrew/bin/pdftotext',$file,'-'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
            fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);repairAssert(proc_close($process)===0,'PDF extraction failed: '.$err);return $out;
        };
        $plain=$text($tmp.'/'.$name.'-tenant.pdf');repairAssert($plain===$text($tmp.'/'.$name.'-legacy.pdf'),'PDF text changed');
        repairAssert(str_contains($plain,'Visible person')&&!str_contains($plain,'Private person'),'Selected signature changed');
        repairAssert(str_contains($plain,'Persönlicher Signaturwert'),'Saved signature override missing');
        repairAssert(str_contains($plain,'Synthetische PDF-Anlage')===$with,'PDF attachment page missing/unexpected');
    }
    $_ENV['TENANT_OFFER_READS']='0';$reject(fn()=>$binary());$_ENV['TENANT_OFFER_READS']='1';
    foreach([[1,$g,1,21],[1,$w,3,21],[1,$w,1,999],[1,$w,1,31]] as [$a,$t,$o,$d])$reject(fn()=>$binary(true,$a,$t,$o,$d));
    foreach(['view','documents.download'] as $right){$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.$right',0)");$reject(fn()=>$binary());$pdo->exec('DELETE FROM tenant_user_action_overrides');}
    $pdo->exec("UPDATE users SET status='locked' WHERE id=1");$reject(fn()=>$binary());$pdo->exec("UPDATE users SET status='active' WHERE id=1");
    $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1");$reject(fn()=>$binary());$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1");
    $pdo->exec("UPDATE offers SET hidden_at=NOW() WHERE id=1");$reject(fn()=>$binary());$pdo->exec('UPDATE offers SET hidden_at=NULL WHERE id=1');
    $pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin');INSERT INTO user_roles VALUES(3,90)");
    repairAssert(str_starts_with($binary(false,3)[1],'%PDF-'),'Sysadmin without membership denied');
    $pdo->exec('DELETE FROM user_roles WHERE user_id=3');$reject(fn()=>$binary(false,3));
    foreach([['tenant_id',$g],['tenant_id',null],['document_type','letter'],['storage_path','1/../2/history.txt'],['storage_path','2/history.txt'],['stored_name','../history.txt'],['file_size',1]] as [$key,$value]) {
        $old=$pdo->query('SELECT '.$key.' FROM customer_documents WHERE id=31')->fetchColumn();
        $statement=$pdo->prepare('UPDATE customer_documents SET '.$key.'=? WHERE id=31');$statement->execute([$value]);$reject(fn()=>$binary());$statement->execute([$old]);
    }
    rename($store.'/1/appendix.pdf',$store.'/1/safe.pdf');symlink($store.'/1/safe.pdf',$store.'/1/appendix.pdf');$reject(fn()=>$binary());unlink($store.'/1/appendix.pdf');rename($store.'/1/safe.pdf',$store.'/1/appendix.pdf');
    rename($store.'/1',$store.'/saved');symlink($store.'/saved',$store.'/1');$reject(fn()=>$binary());unlink($store.'/1');rename($store.'/saved',$store.'/1');
    $original=file_get_contents($store.'/1/appendix.pdf');file_put_contents($store.'/1/appendix.pdf',str_repeat('x',strlen($original)));$reject(fn()=>$binary());file_put_contents($store.'/1/appendix.pdf',$original);
    $attachments=LetterDocuments::attachmentRows($pdo,21);$seen=[];
    $fileSnapshot=new LetterFiles($root);
    try {
        $fileSnapshot->withFiles($w,$attachments,static function(array $paths)use(&$seen,$store):void {
            $seen=$paths;foreach($paths as $path)repairAssert((fileperms($path)&0777)===0600,'Temporary copy is not private');
            file_put_contents($store.'/2/history.txt','changed after capture');
            repairAssert(file_get_contents($paths[32])==="Historische Anlage desselben Mandanten\n",'Snapshot bytes changed after source update');
            throw new DomainException('Synthetic renderer failure');
        });
    } catch(DomainException $e){repairAssert($e->getMessage()==='Synthetic renderer failure','Wrong snapshot failure');}
    foreach($seen as $path)repairAssert(!file_exists($path),'Private copy survived failure');
    echo "PASS: read-only SQL, signature without schema maintenance, full PDF renderer parity with/without PDF and non-PDF attachments; live permissions, Sysadmin revocation, offer/tenant/hidden boundaries, exact storage ownership, symlink/size/corrupt-PDF denial, private immutable copies and failure cleanup.\n";
} finally {
    if($pdo->inTransaction())$pdo->rollBack();$_ENV=$beforeEnv;$cleanup($tmp);$cleanup($store);
}
