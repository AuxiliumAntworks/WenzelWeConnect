<?php
declare(strict_types=1);
spl_autoload_register(static function(string $c): void { if(str_starts_with($c,'App\\'))require dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($c,4)).'.php'; });
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-numbering-mariadb-'.$uid;
if(is_link($runtime)||fileowner($runtime)!==$uid||trim(file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1'||!preg_match('/^weconnect_annual_test_[a-f0-9]{12}$/D',$argv[1]??''))throw new RuntimeException('Unsafe test database');
$p=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$s=$p->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();if(realpath($s['d'])!==realpath($runtime.'/data')||(int)$s['n']!==1||$s['e']!=='OFF')throw new RuntimeException('Production connection forbidden');
$p->exec('USE '.$argv[1]);$date=new DateTimeImmutable('2030-01-01 00:00:00',new DateTimeZone('Europe/Vienna'));$out=[];
if($argv[2]==='settings'){
 $svc=new App\Tenancy\TenantOfferNumberingSettings($p);$date=new DateTimeImmutable('2027-01-01',new DateTimeZone('Europe/Vienna'));$panel=$svc->load(1,1,$date);$input=$panel['defaults'];$seen=[];
 foreach(['offers'=>'offer','customers'=>'customer','cooperations'=>'cooperation'] as $kind=>$stem){$r=$panel['ranges'][$kind];$seen[$kind]=(int)$r['next_value'];foreach(['prefix'=>$r['prefix'],'format'=>$r['format'],'digits'=>'5','next'=>(string)$r['next_value']] as $k=>$v)$input[$stem.'_number_'.$k]=$v;}
 echo "ready\n";flush();$svc->save(1,1,$panel['version'],$seen,$input,$date);echo json_encode($svc->load(1,1,$date)['ranges']['offers']['next_value']);exit;
}
for($i=0;$i<10;$i++)$out[]=match($argv[2]){
 'legacy-offer'=>App\Services\OfferNumberService::reserve($p,'WEL',null,$date),
 'legacy-cooperation'=>App\Services\CooperationNumberService::reserve($p,null,$date),
 'tenant-offer'=>App\Tenancy\TenantNumberService::reserve($p,2,'offers',$date),
 'tenant-cooperation'=>App\Tenancy\TenantNumberService::reserve($p,2,'cooperations',$date),
};
echo json_encode($out,JSON_THROW_ON_ERROR);
