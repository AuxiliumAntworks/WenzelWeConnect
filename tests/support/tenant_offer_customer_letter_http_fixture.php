<?php
declare(strict_types=1);
// Runs inside the guarded workflow fixture; its finally blocks remove database and files.
$pdo->exec("CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(80));CREATE TABLE role_permissions(role_id INT,permission_id INT)");
$pdo->exec("INSERT INTO roles VALUES(80,'reader','Reader'),(90,'sysadmin','Sysadmin'),(91,'superadmin','Superadmin');INSERT INTO user_roles VALUES(1,80),(3,90);INSERT INTO permissions VALUES(1,'offers.view');INSERT INTO role_permissions VALUES(80,1)");
$pdo->exec("CREATE TABLE user_webauthn_credentials(id INT PRIMARY KEY,user_id INT,revoked_at DATETIME NULL);INSERT INTO user_webauthn_credentials VALUES(11,1,NULL),(12,2,NULL),(13,3,NULL)");
$pdo->exec('CREATE TABLE offer_sections(id INT PRIMARY KEY);CREATE TABLE offer_documents(id INT PRIMARY KEY)');
$reference=getenv('WECONNECT_LETTER_REFERENCE');
if ($reference) {
    repairAssert(str_starts_with(realpath($reference)?:'', '/private/tmp/'), 'Isolated reference required');
    require $reference;
}
$class=$reference?'App\\Services\\CustomerDocumentServiceReference':App\Services\CustomerDocumentService::class;
[$filename,$pdf]=$class::pdfBinary($pdo,21,true);
file_put_contents(getenv('WECONNECT_LETTER_HTTP_OUT').'/reference.pdf',$pdf);
echo json_encode(['db'=>$database,'w'=>$w,'g'=>$g,'filename'=>$filename],JSON_THROW_ON_ERROR)."\n";flush();
while (($line=fgets(STDIN))!==false) {
    $command=json_decode($line,true,512,JSON_THROW_ON_ERROR);
    if ($command['action']==='stop') break;
    if ($command['action']==='sql') {$pdo->exec($command['sql']);$result=true;}
    elseif ($command['action']==='snapshot') {
        $rows=[];
        foreach($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $data=$pdo->query('SELECT * FROM `'.$table.'`')->fetchAll();
            $data=array_map('serialize',$data);sort($data);$rows[$table]=$data;
        }
        $result=hash('sha256',serialize($rows));
    } elseif ($command['action']==='corrupt') {
        $path=$store.'/1/appendix.pdf';
        if ($command['enabled']) {$saved=file_get_contents($path);file_put_contents($path,str_repeat('x',strlen($saved)));}
        else file_put_contents($path,$saved);
        $result=true;
    } else throw new RuntimeException('Unknown fixture command');
    echo json_encode($result,JSON_THROW_ON_ERROR)."\n";flush();
}
