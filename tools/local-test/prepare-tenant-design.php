<?php
declare(strict_types=1);
require __DIR__.'/prepare-tenant-foundation.php';
spl_autoload_register(static function(string $class): void {
    if(str_starts_with($class,'App\\')){ $file=dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($file))require_once $file; }
});
use App\Tenancy\TenantDesignCatalog as Catalog;
$pdo->beginTransaction();
try {
    $design=$pdo->query('SELECT setting_key,setting_value FROM design_settings WHERE is_active=1')->fetchAll(PDO::FETCH_KEY_PAIR);
    $pdf=$pdo->query("SELECT setting_key,setting_value FROM offer_settings WHERE is_active=1 AND setting_key LIKE 'pdf_%'")->fetchAll(PDO::FETCH_KEY_PAIR);
    // Immutable initial capture: reruns never overwrite the Wenzel snapshot or edited profiles.
    $s=$pdo->prepare('INSERT IGNORE INTO tenant_design_legacy_snapshot(id,design_values,pdf_values) VALUES(1,?,?)');$s->execute([json_encode($design,JSON_THROW_ON_ERROR),json_encode($pdf,JSON_THROW_ON_ERROR)]);
    $tenants=$pdo->query('SELECT id,code,name FROM app_tenants ORDER BY id')->fetchAll();
    $profiles=[['id'=>0,'code'=>'base','name'=>'Grunddesign'],...$tenants];
    foreach($profiles as $tenant) {
        $id=(int)$tenant['id'];$s=$pdo->prepare('SELECT COUNT(*) FROM tenant_design_profiles WHERE scope_id=?');$s->execute([$id]);
        if(!$s->fetchColumn()) {
            $values=[];
            if($id===0)$values=Catalog::defaults();
            elseif($tenant['code']==='wenzel') {
                $snapshot=$pdo->query('SELECT design_values,pdf_values FROM tenant_design_legacy_snapshot WHERE id=1')->fetch();
                $legacy=array_replace(json_decode($snapshot['design_values'],true),json_decode($snapshot['pdf_values'],true));
                $values=Catalog::defaults();foreach($values as $key=>$default)if(isset($legacy[$key])&&$legacy[$key]!=='')$values[$key]=(string)$legacy[$key];
                $values['admin_brand_title']=(string)($legacy['admin_brand_title']??$tenant['name']);
                $values['admin_footer_company_name']=(string)($legacy['admin_footer_company_name']??$tenant['name']);
                $values['pdf_header_text']=$tenant['name'];
                // Only the known synthetic local logo; no production business storage is read.
                $logo=$runtime.'/site/storage/branding/logos/wenzel-logo.svg';
                if(is_file($logo)&&!is_link($logo))$values['logo']=Catalog::logo(file_get_contents($logo),'image/svg+xml');
            }
            $values=Catalog::validate($values,$id===0);$json=json_encode($values,JSON_THROW_ON_ERROR);
            $s=$pdo->prepare('INSERT INTO tenant_design_profiles(scope_id,tenant_id,values_json) VALUES(?,?,?)');$s->execute([$id,$id?:null,$json]);
            $s=$pdo->prepare('INSERT INTO tenant_design_history(scope_id,actor_id,after_values,reason) VALUES(?,1,?,?)');$s->execute([$id,$json,$tenant['code']==='wenzel'?'Wenzel-Ausgangsstand gesichert':'Designprofil angelegt']);
        }
        $s=$pdo->prepare('INSERT IGNORE INTO tenant_design_permissions(user_id,scope_id,can_write) VALUES(1,?,1)');$s->execute([$id]);
    }
    $pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
$env=$runtime.'/site/.env';$contents=file_get_contents($env);$contents=preg_replace('/^TENANT_DESIGN_UI=.*\R?/m','',$contents);file_put_contents($env,rtrim($contents)."\nTENANT_DESIGN_UI=1\n");chmod($env,0600);
echo "Local tenant designs ready; original global settings unchanged.\n";
