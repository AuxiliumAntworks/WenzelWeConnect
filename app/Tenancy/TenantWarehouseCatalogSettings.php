<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Services\OfferWarehouseCatalogService;
use App\Services\WarehouseDeliveryHours;
use DomainException;
use InvalidArgumentException;
use PDO;

/** Tenant-scoped administration of warehouse locations and presentation catalogs. */
final class TenantWarehouseCatalogSettings
{
    private const KEYS = ['locations_json','services_json','module_types_text','unit_options_text','storage_types_text'];
    public function __construct(private readonly PDO $pdo) {}

    public function ready(): bool
    {
        return DatabaseSchema::tableExists($this->pdo,'tenant_warehouse_catalogs') && DatabaseSchema::tableExists($this->pdo,'tenant_warehouse_catalog_audit');
    }

    public function currentTenant(): int
    {
        return (new TenantCustomerDefaults($this->pdo))->currentTenant();
    }

    public function load(int $tenant): array
    {
        if ($tenant < 1) throw new DomainException('Ungültiger Mandant.');
        $query=$this->pdo->prepare('SELECT t.id,t.name,c.values_json,c.revision FROM app_tenants t LEFT JOIN tenant_warehouse_catalogs c ON c.tenant_id=t.id WHERE t.id=?');
        $query->execute([$tenant]);$row=$query->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Mandant nicht gefunden.');
        $configured=$row['values_json']!==null;$values=$configured?$this->decode((string)$row['values_json']):$this->emptyValues();
        $locations=WarehouseDeliveryHours::locationsFromJson($values['locations_json']);$locationLines=[];
        foreach($locations as $location){$line=$location['name'];if($location['order_email']!==''||$location['order_email_name']!=='')$line.=' | '.$location['order_email'];if($location['order_email_name']!=='')$line.=' | '.$location['order_email_name'];$locationLines[]=$line;}
        $services=json_decode($values['services_json'],true,8,JSON_THROW_ON_ERROR);
        $historyQuery=$this->pdo->prepare('SELECT actor_id,occurred_at FROM tenant_warehouse_catalog_audit WHERE tenant_id=? ORDER BY id DESC LIMIT 20');$historyQuery->execute([$tenant]);
        return ['tenantId'=>$tenant,'tenantName'=>(string)$row['name'],'configured'=>$configured,'revision'=>(int)($row['revision']??0),'history'=>$historyQuery->fetchAll(PDO::FETCH_ASSOC),
            'locationsText'=>implode("\n",$locationLines),'locations'=>$locations,'services'=>is_array($services)?array_values(array_map('strval',$services)):[],
            'moduleTypesText'=>$values['module_types_text']!==''?$values['module_types_text']:$this->defaultModuleTypesText(),
            'unitOptionsText'=>$values['unit_options_text']!==''?$values['unit_options_text']:$this->defaultUnitOptionsText(),
            'storageTypesText'=>$values['storage_types_text']!==''?$values['storage_types_text']:$this->defaultStorageTypesText()];
    }

    public function save(int $actor,int $tenant,int $revision,array $post): void
    {
        if($actor<1||$tenant<1||$revision<0)throw new InvalidArgumentException('Ungültiger Lagerlogistik-Änderungsstand.');
        $this->pdo->beginTransaction();
        try{
            if(OfferReadMode::enabled())(new TenantAccess($this->pdo))->requireForUser($actor,$tenant);
            else{$query=$this->pdo->prepare("SELECT id FROM app_tenants WHERE id=? AND code='wenzel' FOR UPDATE");$query->execute([$tenant]);if(!$query->fetchColumn())throw new DomainException('Außerhalb des Mandantenbetriebs ist nur der Wenzel-Katalog verfügbar.');}
            $query=$this->pdo->prepare('SELECT values_json,revision FROM tenant_warehouse_catalogs WHERE tenant_id=? FOR UPDATE');$query->execute([$tenant]);$before=$query->fetch(PDO::FETCH_ASSOC);
            $current=(int)($before['revision']??0);if($current!==$revision)throw new PermissionConflict('Der Lagerlogistik-Katalog wurde inzwischen geändert. Bitte neu laden.');
            $values=$this->valuesFromPost($post,$before ? $this->decode((string)$before['values_json']) : $this->emptyValues());
            $json=json_encode($values,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
            if($before){$query=$this->pdo->prepare('UPDATE tenant_warehouse_catalogs SET values_json=?,revision=revision+1 WHERE tenant_id=? AND revision=?');$query->execute([$json,$tenant,$revision]);if($query->rowCount()!==1)throw new PermissionConflict('Der Lagerlogistik-Katalog wurde inzwischen geändert. Bitte neu laden.');}
            else{$query=$this->pdo->prepare('INSERT INTO tenant_warehouse_catalogs(tenant_id,values_json,revision) VALUES(?,?,1)');$query->execute([$tenant,$json]);}
            $this->pdo->prepare('INSERT INTO tenant_warehouse_catalog_audit(tenant_id,actor_id,before_values,after_values) VALUES(?,?,?,?)')->execute([$tenant,$actor,$before['values_json']??null,$json]);
            $this->pdo->commit();
            \App\Services\TenantWarehouseCatalogReader::forget($this->pdo);
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }

    private function valuesFromPost(array $post,array $before): array
    {
        foreach(['services','module_types_text','unit_options_text','storage_types_text'] as $key)if(!is_string($post[$key]??null)||strlen($post[$key])>200_000)throw new InvalidArgumentException('Ungültige oder zu umfangreiche Lagerlogistik-Einstellung.');
        if(isset($post['locations_payload'])) {
            if(!is_string($post['locations_payload']))throw new InvalidArgumentException('Ungültige Lagerstandortdaten.');
            $locations=WarehouseDeliveryHours::fromPayload($post['locations_payload']);
        } else {
            if(!is_string($post['locations']??null)||strlen($post['locations'])>200_000)throw new InvalidArgumentException('Ungültige Lagerstandortdaten.');
            $locations=OfferWarehouseCatalogService::locationRowsFromText($post['locations']);
            $previous=[];
            foreach(WarehouseDeliveryHours::locationsFromJson($before['locations_json']) as $row)$previous[mb_strtolower(trim($row['name']),'UTF-8')]=$row['delivery_hours'];
            foreach($locations as &$row)$row['delivery_hours']=$previous[mb_strtolower(trim($row['name']),'UTF-8')]??WarehouseDeliveryHours::normalize(null);
            unset($row);
        }
        if(count($locations)>250)throw new InvalidArgumentException('Höchstens 250 Lagerstandorte sind zulässig.');
        foreach($locations as $location){foreach(['name','order_email','order_email_name'] as $field)if(strlen($location[$field])>1000||str_contains($location[$field],"\0"))throw new InvalidArgumentException('Ungültiger Lagerstandort.');if($location['order_email']!==''&&!filter_var($location['order_email'],FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Ungültige Auftragsmail beim Lagerstandort '.$location['name'].'.');}
        if(strlen(json_encode($locations,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))>200_000)throw new InvalidArgumentException('Zu viele Lagerstandortdaten.');
        $services=array_values(array_filter(array_map('trim',preg_split('/\R/u',$post['services'])?:[])));if(count($services)>500)throw new InvalidArgumentException('Höchstens 500 Lagerleistungen sind zulässig.');foreach($services as $service)if(strlen($service)>2000||str_contains($service,"\0"))throw new InvalidArgumentException('Ungültige Lagerleistung.');
        $values=['locations_json'=>json_encode($locations,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'services_json'=>json_encode($services,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'module_types_text'=>trim($post['module_types_text']),'unit_options_text'=>trim($post['unit_options_text']),'storage_types_text'=>trim($post['storage_types_text'])];
        TenantOfferPdfWarehouseCatalog::validateResolved(['tenant_id'=>1,'definitions'=>OfferWarehouseCatalogService::moduleDefinitionsFromText($values['module_types_text'],$values['unit_options_text']),'storage_types'=>OfferWarehouseCatalogService::storageTypeOptionsFromText($values['storage_types_text']),'locations'=>$locations,'services'=>$services]);
        return $values;
    }

    private function decode(string $raw): array
    {
        try{$values=json_decode($raw,true,16,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Ungültiger Lagerlogistik-Katalogstand.',0,$error);}
        if(!is_array($values)||array_is_list($values)||array_diff(array_keys($values),self::KEYS))throw new DomainException('Ungültiger Lagerlogistik-Katalogstand.');
        foreach(self::KEYS as $key)if(!is_string($values[$key]??null))throw new DomainException('Unvollständiger Lagerlogistik-Katalogstand.');
        return $values;
    }

    private function emptyValues(): array{return ['locations_json'=>'[]','services_json'=>'[]','module_types_text'=>'','unit_options_text'=>'','storage_types_text'=>''];}
    private function defaultModuleTypesText():string{$lines=[];foreach(OfferWarehouseCatalogService::defaultModuleDefinitions() as $code=>$definition)$lines[]=$code.' | '.$definition['label'].' | '.$definition['hint'];return implode("\n",$lines);}
    private function defaultUnitOptionsText():string{$lines=[];foreach(OfferWarehouseCatalogService::defaultModuleDefinitions() as $type=>$definition)foreach($definition['units'] as $unit=>$label)$lines[]=$type.' | '.$unit.' | '.$label;return implode("\n",$lines);}
    private function defaultStorageTypesText():string{return "Blocklager | Blocklager\nRegallager | Regallager\nFreigelände | Freigelände";}
}
