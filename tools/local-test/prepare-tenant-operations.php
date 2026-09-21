<?php
declare(strict_types=1);
require __DIR__.'/prepare-tenant-foundation.php';
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\')){$f=dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($f))require_once $f;}});
use App\Tenancy\{TenantMailCatalog as Mail,TenantNumberService as Numbers};
$pdo->beginTransaction();
try {
    $primary=(int)$pdo->query("SELECT id FROM app_tenants WHERE code='wenzel'")->fetchColumn();if(!$primary)throw new RuntimeException('Wenzel registry entry required.');
    $s=$pdo->prepare('INSERT IGNORE INTO tenant_operation_primary(id,tenant_id) VALUES(1,?)');$s->execute([$primary]);
    $read=static function(string $key,string $default)use($pdo):string{$s=$pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=? AND is_active=1');$s->execute([$key]);$v=$s->fetchColumn();return $v===false?$default:(string)$v;};
    foreach($pdo->query('SELECT id,code,name FROM app_tenants ORDER BY id')->fetchAll() as $tenant) {
        $id=(int)$tenant['id'];$mail=Mail::defaults();$mail['from_name']=$tenant['name'];
        if($id===$primary){foreach($mail as $key=>$default)$mail[$key]=$read('offer_mail_'.$key,$default);if(!array_key_exists($mail['transport'],Mail::TRANSPORTS)||$mail['from_email']==='')$mail['transport']='disabled';}
        $mail=Mail::validate($mail);$s=$pdo->prepare('INSERT IGNORE INTO tenant_mail_settings(tenant_id,values_json) VALUES(?,?)');$s->execute([$id,json_encode($mail,JSON_THROW_ON_ERROR)]);
        foreach(['offers'=>['offer','AN','{prefix}{yy}-{number:5}'],'customers'=>['customer','K','{prefix}{number:5}'],'cooperations'=>['cooperation','KV','{prefix}{yy}-{number:5}']] as $kind=>[$legacy,$basePrefix,$defaultFormat]) {
            $prefix=($id===$primary?'':strtoupper(substr($tenant['code'],0,18)).'-').$basePrefix;$format=$defaultFormat;$next=1;
            if($id===$primary) {
                $prefix=$read($legacy.'_number_prefix',$basePrefix);$format=$read($legacy.'_number_format',$defaultFormat);$next=max(1,(int)$read($legacy.'_number_next','1'));
                if(!str_contains($format,'{prefix}')&&str_starts_with($format,$prefix))$format='{prefix}'.substr($format,strlen($prefix));
            }
            [$prefix,$format]=Numbers::validate($prefix,$format);Numbers::preview($prefix,$format,$next);
            $s=$pdo->prepare('INSERT INTO tenant_number_ranges(tenant_id,kind,prefix,format,next_value) SELECT ?,?,?,?,? WHERE NOT EXISTS(SELECT 1 FROM tenant_number_ranges WHERE tenant_id=? AND kind=?)');$s->execute([$id,$kind,$prefix,$format,$next,$id,$kind]);
        }
        foreach(['mail','numbering'] as $area){$s=$pdo->prepare('INSERT IGNORE INTO tenant_operation_permissions(user_id,tenant_id,area,can_write) VALUES(1,?,?,1)');$s->execute([$id,$area]);}
    }
    $pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
$env=$runtime.'/site/.env';$contents=file_get_contents($env);$contents=preg_replace('/^TENANT_OPERATION_UI=.*\R?/m','',$contents);
if(!preg_match('/^TENANT_MAIL_KEY=.+$/m',$contents))$contents=rtrim($contents)."\nTENANT_MAIL_KEY=base64:".base64_encode(random_bytes(32))."\n";
file_put_contents($env,rtrim($contents)."\nTENANT_OPERATION_UI=1\n");chmod($env,0600);
echo "Tenant mail profiles and numbering ready in isolated local database; Wenzel is primary. No credentials copied, no messages sent.\n";
