<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{OfferReadMode,TenantCustomerRelation,TenantCustomerSearch,TenantOfferAccess,OfferActionPermissionResolver};

final class TenantOfferLookupController extends AbstractController
{
    public function customers(): ?string{return $this->lookup('customers');}
    public function contacts(): ?string{return $this->lookup('contacts');}
    public function addresses(): ?string{return $this->lookup('addresses');}
    public function note(): ?string{return $this->lookup('note');}
    private function lookup(string $kind): ?string
    {
        if(!OfferReadMode::enabled()){
            if($kind==='note')(new OfferController())->customerInternalNote();else (new \App\Services\OfferLookupService())->{$kind}();return null;
        }
        Auth::requireLogin();Auth::requirePermission($kind==='note'?'customers.view':'offers.edit');header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
        try{
            if(Auth::isViewAsActive()||Auth::isImpersonating())throw new \DomainException();
            $pdo=Database::pdo();$ctx=TenantCustomerRelation::context($pdo);$tenant=$ctx['tenant'];$actor=$ctx['actor'];
            $permissions=new OfferActionPermissionResolver($pdo);
            if($kind!=='note'&&!$permissions->resolve($actor,$tenant,'action.offers.create')->permissionGranted&&!$permissions->resolve($actor,$tenant,'action.offers.edit')->permissionGranted)throw new \DomainException();
            $query=is_string($_GET['q']??null)?trim($_GET['q']):'';
            if(mb_strlen($query)>200)throw new \InvalidArgumentException();
            $items=[];$customer=(int)($_GET['customer_id']??0);
            if($kind==='customers'){
                foreach((new TenantCustomerSearch($pdo))->search($tenant,$query,null,0,true) as $row){
                    try{(new TenantOfferAccess($pdo))->customer($tenant,(int)$row['id']);$items[]=$row;}catch(\DomainException){}
                }
                $items=(new \App\Services\CustomerSourceReview($pdo))->decorateOfferSearch($items);
            }else{
                $relation=(new TenantOfferAccess($pdo))->customer($tenant,$customer);
                if($kind==='note'){
                    if(!$permissions->resolve($actor,$tenant,'action.offers.customer_note.view')->permissionGranted)throw new \DomainException();
                    return json_encode(['ok'=>true,'customer_id'=>$customer,'note'=>\editorjs_plain_text((string)($relation['internal_note']??'')),'has_note'=>!empty($relation['internal_note']),'load_securing'=>['text'=>'','images'=>[]],'has_load_securing'=>false],JSON_THROW_ON_ERROR);
                }
                if($kind==='addresses'){
                    foreach(\App\Services\CustomerAddressService::branches($pdo,$customer) as $row){
                        $label=trim((string)($row['label']?:$row['name']?:'Niederlassung'));$address=trim(($row['street']??'').' '.($row['zip']??'').' '.($row['city']??''));
                        $items[]=['id'=>(int)$row['id'],'customer_id'=>$customer,'label'=>$label,'address'=>$address,'display'=>$label.' · '.$address,'is_default'=>(int)($row['is_default']??0)];
                    }
                }else{
                    $s=$pdo->prepare("SELECT id,first_name,last_name,title,email,phone,mobile,position,department,customer_address_id,is_primary,is_offer_contact FROM customer_contacts WHERE customer_id=? AND COALESCE(status,'active') IN ('','active')".\App\Services\CustomerContactFunctionMailbox::selectionFilterSql($pdo,'')." ORDER BY last_name,first_name,id");$s->execute([$customer]);
                    foreach($s->fetchAll(\PDO::FETCH_ASSOC) as $row){
                        if($query!==''&&!str_contains(mb_strtolower(implode(' ',array_map('strval',$row))),mb_strtolower($query)))continue;
                        $name=\App\Services\PersonNameService::listLabel($row);
                        $items[]=$row+['name'=>$name,'display'=>$name,'subline'=>implode(' · ',array_filter([$row['email'],$row['phone'],$row['mobile']])),'customer_id'=>$customer,'default_processor_contact_id'=>(int)($relation['default_processor_contact_id']??0),'default_sales_contact_id'=>(int)($relation['default_sales_contact_id']??0)];
                        if(count($items)>=20)break;
                    }
                }
            }
            return json_encode(['ok'=>true,'items'=>$items]+($kind==='addresses'?['schedule_hints'=>\App\Services\OfferAddressScheduleService::hints($pdo,$customer,$items)]:[]),JSON_THROW_ON_ERROR);
        }catch(\DomainException $e){http_response_code(403);return '{"ok":false,"items":[]}';}
        catch(\InvalidArgumentException $e){http_response_code(422);return '{"ok":false,"items":[]}';}
        catch(\RuntimeException $e){if($e->getCode()!==403)throw $e;http_response_code(403);return '{"ok":false,"items":[]}';}
    }
}
