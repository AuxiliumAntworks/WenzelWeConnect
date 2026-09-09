<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
use App\Services\ShippingnetAddressRepository;

// Exercise the MySQL/MariaDB JSON_SEARCH branch, including its scalar-versus-array result shape.
final class ShippingnetReportDialectPdo extends \Pdo\Sqlite
{
    public function __construct()
    {
        parent::__construct('sqlite::memory:');$this->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
        $this->createFunction('JSON_LENGTH',static fn($json,$path)=>count(json_decode($json,true)['rows']));
        $this->createFunction('JSON_SEARCH',static function($json,$mode,$value,$escape,$path) {
            mailSame('all',$mode,'Find all matching status values');mailSame('$.rows[*].status',$path,'Only search row status, not source strings');
            $matches=[];foreach(json_decode($json,true)['rows'] as $i=>$row)if($row['status']===$value)$matches[]='$.rows['.$i.'].status';
            return !$matches ? null : json_encode(count($matches)===1?$matches[0]:array_reverse($matches));
        });
    }
    public function getAttribute(int $attribute):mixed {return $attribute===PDO::ATTR_DRIVER_NAME?'mysql':parent::getAttribute($attribute);}
}
$pdo=new ShippingnetReportDialectPdo();
$pdo->exec('CREATE TABLE shippingnet_address_runs(id INTEGER,filename TEXT,created_at TEXT,status TEXT,notification_status TEXT,notification_error TEXT,result_json TEXT)');
$rows=[];for($i=0;$i<120;$i++)$rows[]=['line'=>$i+2,'status'=>$i%2?'branch':'matched','data'=>['AddressName1'=>'branch']];
$rows[0]['status']='error';
$pdo->prepare('INSERT INTO shippingnet_address_runs VALUES(1,?,? ,?,?,?,?)')->execute(['fixture.csv','2026-09-09','completed','sent','',json_encode(['rows'=>$rows,'simulation'=>false,'missing'=>[]])]);
$repo=new ShippingnetAddressRepository($pdo);$page=$repo->runPage(1,2,'branch')['plan'];
mailSame(60,$page['filtered_rows'],'Entire report searched');mailSame(10,count($page['rows']),'Second category page');
mailSame(103,$page['rows'][0]['line'],'JSON paths sorted numerically before pagination');
mailSame(60,$page['counts']['branch'],'Legacy report without counters supported');mailSame(59,$page['counts']['matched'],'Source strings do not influence category count');
$single=$repo->runPage(1,9,'error')['plan'];mailSame(1,$single['filtered_rows'],'Scalar JSON_SEARCH path handled');mailSame(2,$single['rows'][0]['line'],'Single category row');
mailSame([],$repo->runPage(1,1,'manual')['plan']['rows'],'Null JSON_SEARCH handled');
mailThrows(fn()=>$repo->runPage(1,1,"branch' OR 1=1"),'Unbekannte Ergebniskategorie');
echo "shippingnet address report filter tests passed\n";
