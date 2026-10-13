<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\{CustomerTenderOriginals,CustomerOriginalChoice,TenderCustomerOriginalSelection};
use App\Tenancy\{TenantCustomerRelation,TenantTenderDocuments,TenantTenderWorkspace,PermissionConflict};

final class TenderCustomerOriginalController extends AbstractController
{
    public function panel(array $row,bool $embedded): string
    {
        if (!Auth::can('customers.view')) return '';
        $library=new CustomerTenderOriginals(Database::pdo(),dirname(__DIR__,3));if (!$library->ready()) return '';
        try {
            $context=TenantCustomerRelation::tenderContext(Database::pdo());$actor=$context['actor'];$tenant=$context['tenant'];$id=(int)$row['id'];$customer=(int)$row['customer_id'];
            $all=$library->listing($actor,$tenant,$customer);$years=[];
            foreach ($all as $document) $years=array_merge($years,CustomerTenderOriginals::years($document['years']));
            $years=array_values(array_unique($years));rsort($years,SORT_NUMERIC);
            $selectedYear=filter_var($_GET['usage_year']??null,FILTER_VALIDATE_INT)?:0;
            $choices=[];$fields=[];
            $flash=$_SESSION['tender_original_selection_flash'][$actor.':'.$tenant.':'.$id]??[];unset($_SESSION['tender_original_selection_flash'][$actor.':'.$tenant.':'.$id]);
            if ($selectedYear) {
                if (!in_array($selectedYear,$years,true)) $flash['error']='Für dieses Jahr sind keine Originaldokumente beim Kunden freigegeben.';
                else {
                    $request=bin2hex(random_bytes(16));
                    $fields=CustomerTenderOriginalController::fields($context,['type'=>'tender_customer_original','subject'=>$id,'customer'=>$customer,'expected'=>TenantTenderWorkspace::version($row),'year'=>$selectedYear,'embedded'=>$embedded,'request'=>$request]);
                    foreach ($all as $document) if (in_array($selectedYear,CustomerTenderOriginals::years($document['years']),true)) {
                        $document['value']=CustomerOriginalChoice::value((int)$document['id'],(int)$document['revision'],$request,$_SESSION['tenant_permission_form_key']);$choices[]=$document;
                    }
                }
            }
            return $this->render('tenancy/tender-customer-originals',compact('id','tenant','customer','embedded','years','selectedYear','choices','fields','flash'));
        } catch (\DomainException) {return '';}
    }
    public function select(): string
    {
        header('Cache-Control: no-store');Auth::requireLogin();Auth::requirePermission('tenders.view');Auth::requirePermission('tenders.edit');Auth::requirePermission('customers.view');\csrf_check();
        try {
            if (Auth::isViewAsActive()||Auth::isImpersonating()) throw new \DomainException('In dieser Rollenansicht kann nicht gespeichert werden.');
            $context=TenantCustomerRelation::tenderContext(Database::pdo());$id=CustomerTenderOriginalController::id($_GET['id']??null);
            $signed=CustomerTenderOriginalController::verify($context,'tender_customer_original',$_POST);
            if (($signed['subject']??null)!==$id||!is_int($signed['year']??null)||!is_int($signed['customer']??null)||!is_string($signed['expected']??null)||!is_bool($signed['embedded']??null)) throw new \DomainException('Ungültiger Ausschreibungsbezug.');
            $row=(new TenantTenderDocuments(Database::pdo(),dirname(__DIR__,3)))->authorize($context['actor'],$context['tenant'],$id,true);
            if ((int)$row['customer_id']!==$signed['customer']) throw new PermissionConflict('Der Kunde der Ausschreibung wurde geändert. Bitte neu laden.');
            $validContext=true;
            $revisions=CustomerOriginalChoice::verify($_POST['originals']??null,$signed['request'],$_SESSION['tenant_permission_form_key']);
            $ids=(new TenderCustomerOriginalSelection(Database::pdo(),dirname(__DIR__,3)))->import($context['actor'],$context['tenant'],$id,$signed['expected'],$signed['request'],$signed['year'],array_keys($revisions),$revisions);
            $flash=['success'=>count($ids).' Originaldokument(e) aus der Kundenakte übernommen.'];
        } catch (\Throwable $e) {
            if (empty($validContext)||!($e instanceof \InvalidArgumentException||$e instanceof PermissionConflict)) return CustomerTenderOriginalController::error($e);
            $flash=['error'=>$e->getMessage(),'selected'=>isset($revisions)?array_keys($revisions):[]];
        }
        $_SESSION['tender_original_selection_flash'][$context['actor'].':'.$context['tenant'].':'.$id]=$flash;
        $path=$signed['embedded']?'show':'documents';$query=['id'=>$id,'tenant'=>$context['tenant'],'usage_year'=>$signed['year']]+($signed['embedded']?['step'=>2]:['group'=>'original']);
        $this->redirect('/system/tenders/'.$path.'?'.http_build_query($query).'#customer-original-selection',303);
    }
}
