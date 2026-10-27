<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\{Auth,SysadminAccess};
use App\Core\DatabaseSchema;
use App\Tenancy\{LeadRecordAccess,LeadReadFilter};
use PDO;
use RuntimeException;

/** One operational price per submitted order, independent of immutable customer documents. */
final class CustomerTransportPrices
{
    public function __construct(private PDO $pdo, private int $actor, private ?LeadRecordAccess $access, private bool $legacyTenantRead=false) {}

    public function customerName(int $customer): string
    {
        $this->scope();
        $query=$this->pdo->prepare('SELECT name FROM customers WHERE id=?');
        $query->execute([$customer]);$name=$query->fetchColumn();
        if($name===false)throw new RuntimeException('Kunde nicht gefunden.',404);
        return (string)$name;
    }

    public function ready(): bool
    {
        return DatabaseSchema::tableExists($this->pdo,'public_lead_requests')
            && DatabaseSchema::tableExists($this->pdo,'customer_transport_prices');
    }

    public function canEdit(): bool
    {
        return Auth::can('customers.edit') && (!$this->access || $this->access->allowed(true));
    }

    private function scope(bool $write=false): array
    {
        if (!Auth::can($write?'customers.edit':'customers.view') || (int)(Auth::user()['id']??0)!==$this->actor) throw new RuntimeException('Keine Berechtigung für Transportpreise.',403);
        if ($this->access) {
            $scope=$this->access->filter($write);
            if ($this->legacyTenantRead) {
                $old=LeadReadFilter::forUser($this->actor,$this->access->tenant);
                $scope['where'].=' AND '.$old['where'];$scope['params']+=$old['params'];
            }
            return $scope;
        }
        return ['where'=>DatabaseSchema::hasColumn($this->pdo,'leads','deleted_at')?'l.deleted_at IS NULL':'1=1','params'=>[]];
    }

    public function page(int $customer,int $page=1,int $size=25): array
    {
        $size=in_array($size,[25,50,100],true)?$size:25;
        $result=['ready'=>$this->ready(),'rows'=>[],'total'=>0,'page'=>1,'size'=>$size,'pages'=>1,'editable'=>false];
        if (!$result['ready']) return $result;
        $scope=$this->scope();
        $where="l.customer_id=:customer AND r.request_kind='order' AND ".$scope['where'];
        $params=[':customer'=>$customer]+$scope['params'];
        $from=' FROM leads l JOIN public_lead_requests r ON r.lead_id=l.id';
        $q=$this->pdo->prepare('SELECT COUNT(*)'.$from.' WHERE '.$where);$q->execute($params);
        $result['total']=(int)$q->fetchColumn();$result['pages']=max(1,(int)ceil($result['total']/$size));
        $result['page']=min(max(1,$page),$result['pages']);$offset=($result['page']-1)*$size;
        $q=$this->pdo->prepare('SELECT r.id,r.lead_id,l.start_at,l.created_at,l.source,l.metadata_json,r.pickup_zip,r.pickup_city,r.delivery_zip,r.delivery_city,p.internal_order_number,p.price_eur,COALESCE(p.revision,0) revision'.$from.' LEFT JOIN customer_transport_prices p ON p.request_id=r.id WHERE '.$where.' ORDER BY r.id DESC LIMIT '.$size.' OFFSET '.$offset);
        $q->execute($params);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        $parts=[];
        if ($rows && DatabaseSchema::tableExists($this->pdo,'public_transport_order_parts')) {
            $ids=array_column($rows,'id');
            $q=$this->pdo->prepare('SELECT part.request_id,part.position_no,part.fields_json,cmr.id order_document_id,delivery.id delivery_document_id FROM public_transport_order_parts part JOIN public_lead_requests request ON request.id=part.request_id LEFT JOIN lead_documents cmr ON cmr.id=part.order_document_id AND cmr.lead_id=request.lead_id LEFT JOIN lead_documents delivery ON delivery.id=part.delivery_document_id AND delivery.lead_id=request.lead_id WHERE part.request_id IN ('.implode(',',array_fill(0,count($ids),'?')).') ORDER BY part.request_id,part.position_no');
            $q->execute($ids);
            foreach($q->fetchAll(PDO::FETCH_ASSOC) as $part) {
                $fields=json_decode($part['fields_json'],true,16,JSON_THROW_ON_ERROR);
                $parts[(int)$part['request_id']][]=array_merge($fields,['position_no'=>(int)$part['position_no'],'order_document_id'=>(int)$part['order_document_id'],'delivery_document_id'=>(int)$part['delivery_document_id']]);
            }
        }
        foreach($rows as &$row) {
            $row['stops']=$parts[(int)$row['id']]??[['reference'=>'','pickup_zip'=>$row['pickup_zip'],'pickup_city'=>$row['pickup_city'],'delivery_zip'=>$row['delivery_zip'],'delivery_city'=>$row['delivery_city']]];
        }
        unset($row);
        $result['rows']=$rows;$result['editable']=$this->canEdit();return $result;
    }

    public static function validate(array $input): array
    {
        $errors=[];$number=$input['internal_order_number']??'';$price=$input['price_eur']??'';
        if (!is_string($number) || mb_strlen($number)>120 || preg_match('/[\x00-\x1f\x7f]/u',$number)) $errors['internal_order_number']='Bitte eine Auftragsnummer mit höchstens 120 Zeichen eingeben.';
        if (!is_string($price)) $errors['price_eur']='Bitte einen gültigen Preis eingeben.';
        else {
            $price=trim($price);
            if ($price!=='') {
                // German grouped amounts and ungrouped decimal comma/point, without float rounding.
                if (preg_match('/^\d{1,3}(?:\.\d{3})+,\d{1,2}$/D',$price)) $price=str_replace('.','',$price);
                $price=str_replace(',','.',$price);
                if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D',$price)) $errors['price_eur']='Bitte einen Preis ab 0 mit höchstens zwei Nachkommastellen eingeben.';
                else {$bits=explode('.',$price);$price=(ltrim($bits[0],'0')?:'0').'.'.str_pad($bits[1]??'',2,'0');}
            }
        }
        return ['errors'=>$errors,'internal_order_number'=>is_string($number)?trim($number):'','price_eur'=>$price===''?null:$price];
    }

    public function save(int $customer,int $request,int $revision,array $values): array
    {
        $data=self::validate($values);
        if ($data['errors']) return ['ok'=>false,'errors'=>$data['errors']];
        if (!$this->ready()) throw new RuntimeException('Die Transportpreisliste ist noch nicht eingerichtet.',409);
        if ($this->pdo->inTransaction()) throw new \LogicException('Transport price write owns its transaction.');
        $this->pdo->beginTransaction();
        try {
            $q=$this->pdo->prepare("SELECT id,name FROM users WHERE id=? AND status='active' FOR UPDATE");$q->execute([$this->actor]);
            $actor=$q->fetch(PDO::FETCH_ASSOC);
            if (!$actor) throw new RuntimeException('Keine Berechtigung für Transportpreise.',403);
            $q=$this->pdo->prepare('SELECT r.id FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=? FOR UPDATE');$q->execute([$this->actor]);$q->fetchAll();
            $scope=$this->scope(true);
            $q=$this->pdo->prepare("SELECT r.id,r.lead_id,r.token FROM public_lead_requests r JOIN leads l ON l.id=r.lead_id WHERE r.id=:request AND l.customer_id=:customer AND r.request_kind='order' AND ".$scope['where'].' FOR UPDATE');
            $q->execute([':request'=>$request,':customer'=>$customer]+$scope['params']);
            $order=$q->fetch(PDO::FETCH_ASSOC);
            if (!$order) throw new RuntimeException('Transportauftrag nicht gefunden oder kein Zugriff.',404);
            $q=$this->pdo->prepare('SELECT p.internal_order_number,p.price_eur,p.revision,p.updated_by,p.updated_at,(SELECT u.name FROM users u WHERE u.id=p.updated_by) updated_by_name FROM customer_transport_prices p WHERE p.request_id=? FOR UPDATE');$q->execute([$request]);$before=$q->fetch(PDO::FETCH_ASSOC);
            if ((int)($before['revision']??0)!==$revision) throw new RuntimeException('Dieser Auftrag wurde inzwischen geändert. Ihre Eingaben bleiben erhalten. Bitte den aktuellen Stand in einem weiteren Tab vergleichen und diese Seite anschließend neu laden.',409);
            $newRevision=$revision+1;
            $q=$this->pdo->prepare('INSERT INTO customer_transport_prices (request_id,internal_order_number,price_eur,revision,updated_by,updated_at) VALUES (?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE internal_order_number=VALUES(internal_order_number),price_eur=VALUES(price_eur),revision=VALUES(revision),updated_by=VALUES(updated_by),updated_at=NOW()');
            $q->execute([$request,$data['internal_order_number'],$data['price_eur'],$newRevision,$this->actor]);
            TransportPriceLeadService::append($this->pdo,$order,$actor,$before?:null,$data);
            $audit=['customer'=>$customer,'tenant'=>$this->access?->tenant,'before'=>$before?:null,'after'=>['internal_order_number'=>$data['internal_order_number'],'price_eur'=>$data['price_eur'],'revision'=>$newRevision],'sysadmin'=>Auth::viewAsRoleId()===null && SysadminAccess::allows($this->pdo,$this->actor)];
            $q=$this->pdo->prepare('INSERT INTO audit_logs (user_id,event_type,entity_type,entity_id,ip_address,user_agent,message,new_data,created_at) VALUES (?,?,?,?,?,?,?,?,NOW())');
            $q->execute([$this->actor,'transport_price.updated','transport_order',(string)$request,substr((string)($_SERVER['REMOTE_ADDR']??''),0,45),substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,255),'Interne Auftragsnummer und Transportpreis gepflegt',json_encode($audit,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();return ['ok'=>true,'revision'=>$newRevision,'internal_order_number'=>$data['internal_order_number'],'price_eur'=>$data['price_eur']];
        } catch (\Throwable $e) {if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
