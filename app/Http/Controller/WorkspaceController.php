<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\{WorkspaceEntityService,WorkspacePinService};
use App\Tenancy\TenantCustomerRelation;

final class WorkspaceController extends AbstractController
{
    public function search(): string { return $this->respond('search'); }
    public function pins(): string { return $this->respond('pins'); }
    public function today(): string { return $this->respond('today'); }

    private function respond(string $action): string
    {
        header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
        try {
            Auth::requireLogin();
            if(Auth::isViewAsActive()||Auth::isImpersonating())throw new \RuntimeException('Der persönliche Schreibtisch ist im Ansichtswechsel gesperrt.',403);
            $pdo=Database::pdo();$user=Auth::user();
            $context=TenantCustomerRelation::context($pdo);
            $tenant=$context['tenant']??null;
            $workspace=(string)($context['workspace']??'legacy');
            if(!is_string($_GET['workspace']??null)||!hash_equals($workspace,$_GET['workspace']))throw new \RuntimeException('Arbeitsbereich wurde gewechselt. Bitte die Seite neu laden.',409);
            $permissions=[];foreach(['customers.view','offers.view','tenders.view'] as $permission)$permissions[$permission]=Auth::can($permission);
            if($tenant!==null)$permissions['offers.view']=true; // Tenant action/object filters are authoritative.
            $entities=new WorkspaceEntityService($pdo,$user,$tenant,$permissions);
            if($action==='search') {
                $q=$_GET['q']??'';
                if(!is_string($q)||mb_strlen($q)>120)throw new \InvalidArgumentException('Bitte höchstens 120 Zeichen eingeben.');
                $selectedType=$_GET['type']??'all';
                if(!is_string($selectedType)||($selectedType!=='all'&&!isset(WorkspaceEntityService::TYPES[$selectedType])))throw new \InvalidArgumentException('Unbekannte Suchart.');
                $types=$selectedType==='all'?WorkspaceEntityService::TYPES:[$selectedType=>WorkspaceEntityService::TYPES[$selectedType]];
                $results=[];$unavailable=[];
                if(mb_strlen(trim($q))>=2)foreach($types as $type=>$label){
                    try{$results=array_merge($results,$entities->rows($type,$q));}
                    catch(\Throwable $e){error_log('Workspace search '.$type.': '.$e->getMessage());$unavailable[]=$label;}
                }
                $data=['results'=>$results,'unavailable'=>$unavailable];
            } elseif($action==='today') {
                $now=new \DateTimeImmutable('now',new \DateTimeZone('Europe/Vienna'));$items=[];$unavailable=[];$more=false;
                foreach(['lead','tender','offer'] as $type){
                    try{$rows=$entities->rows($type,today:true,now:$now);if(count($rows)>20){$more=true;array_pop($rows);}$items=array_merge($items,$rows);}
                    catch(\Throwable $e){error_log('Workspace today '.$type.': '.$e->getMessage());$unavailable[]=WorkspaceEntityService::TYPES[$type];}
                }
                if($tenant!==null&&$permissions['tenders.view']&&\App\Tenancy\OfferReadMode::enabled()){
                    try{$attention=(new \App\Tenancy\TenantTenderInbox($pdo))->attention((int)$user['id'],$tenant);$items=array_merge($items,$attention['items']);$more=$more||$attention['more'];}
                    catch(\Throwable $e){error_log('Workspace price requests: '.$e->getMessage());$unavailable[]='Preisabfragen';}
                    try{$attention=(new \App\Tenancy\TenantTenderApprovalInbox($pdo))->attention((int)$user['id'],$tenant);$items=array_merge($items,$attention['items']);$more=$more||$attention['more'];}
                    catch(\Throwable $e){error_log('Workspace tender approvals: '.$e->getMessage());$unavailable[]='Ausschreibungsfreigaben';}
                }
                foreach($items as &$item){$item['overdue']=$item['due_at']!==null&&substr($item['due_at'],0,10)<$now->format('Y-m-d');$item['reason']=$item['type']==='tender_request'?(($item['attention']??'reply')==='review'?'Ergebnisübernahme ausstehend':'Antwort ausstehend'):(in_array($item['type'],['offer','tender_approval'],true)?'Freigabe ausstehend':($item['overdue']?'Überfällig':'Heute fällig'));}unset($item);
                usort($items,static fn($a,$b)=>strcmp($a['due_at']??'9999',$b['due_at']??'9999'));
                $data=['items'=>$items,'unavailable'=>$unavailable,'more'=>$more,'date'=>$now->format('d.m.Y')];
            } else {
                $pins=new WorkspacePinService($pdo,(int)$user['id'],$tenant??0);
                if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
                    \csrf_check();
                    if(!is_string($_POST['items']??null)||strlen($_POST['items'])>10000||!is_string($_POST['revision']??null))throw new \InvalidArgumentException('Ungültige Seitenleiste.');
                    $items=WorkspacePinService::validate(json_decode($_POST['items'],true,512,JSON_THROW_ON_ERROR));
                    foreach($items as $item)if(!$entities->rows($item['type'],id:$item['id']))throw new \RuntimeException('Ein Eintrag ist nicht mehr verfügbar. Bitte die Seitenleiste neu laden.',409);
                    $pins->save($items,$_POST['revision']);
                }
                $references=$pins->read();$items=[];
                foreach($references as $item){$rows=$entities->rows($item['type'],id:$item['id']);if($rows)$items[]=$rows[0];}
                $data=['items'=>$items,'revision'=>WorkspacePinService::revision($references)];
            }
            return json_encode(['ok'=>true]+$data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        }catch(\Throwable $e){
            $status=$e instanceof \InvalidArgumentException||$e instanceof \JsonException?422:(in_array($e->getCode(),[403,409],true)?$e->getCode():503);
            http_response_code($status);
            if($status===503)error_log('Workspace request: '.$e->getMessage());
            return json_encode(['ok'=>false,'error'=>$status===503?'Der Schreibtisch konnte nicht geladen werden. Bitte erneut versuchen.':$e->getMessage()],JSON_UNESCAPED_UNICODE);
        }
    }
}
