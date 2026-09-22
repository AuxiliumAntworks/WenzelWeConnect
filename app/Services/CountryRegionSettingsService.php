<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
final class CountryRegionSettingsService
{
    public static function process(PDO $pdo,array $query,array $input,array $server): array
    {

        if(!\App\Core\DatabaseSchema::tableExists($pdo,'freight_country_regions')){return ['migration'=>'176'];}
        if(($server['REQUEST_METHOD'] ?? 'GET')==='POST'){
            $id=(int)($input['id'] ?? 0);$country=strtoupper(substr(trim((string)($input['country_code'] ?? '')),0,2));$code=trim((string)($input['region_code'] ?? ''));$name=trim((string)($input['name'] ?? ''));
            if($country===''||$code===''||$name===''){return ['redirect'=>'/system/settings/country-regions?error=missing'];}
            $data=[':country'=>$country,':code'=>$code,':name'=>$name,':active'=>isset($input['is_active'])?1:0,':sort'=>(int)($input['sort_order'] ?? 100)];
            if($id>0){$data[':id']=$id;$pdo->prepare('UPDATE freight_country_regions SET country_code=:country,region_code=:code,name=:name,is_active=:active,sort_order=:sort,updated_at=NOW() WHERE id=:id')->execute($data);}
            else{$pdo->prepare('INSERT INTO freight_country_regions (country_code,region_code,name,is_active,sort_order,created_at,updated_at) VALUES (:country,:code,:name,:active,:sort,NOW(),NOW()) ON DUPLICATE KEY UPDATE name=VALUES(name),is_active=VALUES(is_active),sort_order=VALUES(sort_order),updated_at=NOW()')->execute($data);}
            return ['redirect'=>'/system/settings/country-regions?saved=1&country='.rawurlencode($country)];
        }
        $country=strtoupper(substr(trim((string)($query['country'] ?? 'AT')),0,2));$edit=null;$editId=(int)($query['edit'] ?? 0);
        if($editId>0){$stmt=$pdo->prepare('SELECT * FROM freight_country_regions WHERE id=:id');$stmt->execute([':id'=>$editId]);$edit=$stmt->fetch()?:null;if($edit){$country=(string)$edit['country_code'];}}
        $form=$edit ?: ['id'=>0,'country_code'=>$country,'region_code'=>'','name'=>'','is_active'=>1,'sort_order'=>100];
        $stmt=$pdo->prepare('SELECT * FROM freight_country_regions WHERE country_code=:country ORDER BY is_active DESC,sort_order,name');$stmt->execute([':country'=>$country]);
        return ['data'=>['country'=>$country,'form'=>$form,'rows'=>$stmt->fetchAll()?:[],'countryOptions'=>\App\Services\CountryCatalogService::options($pdo)]];

    }
}
