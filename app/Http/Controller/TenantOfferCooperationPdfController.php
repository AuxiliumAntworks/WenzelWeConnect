<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Http\OfferModuleAccess;
use App\Http\PdfResponse;
use App\Tenancy\OfferReadMode;
use App\Tenancy\PermissionConflict;
use App\Tenancy\TenantCustomerRelation;
use App\Tenancy\TenantOfferCooperationPdf;
use DomainException;
use Throwable;

/** Prepared KV PDF HTTP path; no route changes until the shared offer switch. */
final class TenantOfferCooperationPdfController extends AbstractController
{
    public function open(): ?string
    {
        if(!OfferReadMode::enabled()){
            (new OfferController())->cooperationPdf();
            return null;
        }
        Auth::requireLogin();
        Auth::requirePermission('offers.view');
        OfferModuleAccess::requireReady();
        header('Cache-Control: private, no-store');
        $backUrl='/system/offers';$backLabel='Zur Angebotsliste';
        $reference='';$message='';$service=null;$bufferLevel=ob_get_level();
        try{
            if(Auth::isViewAsActive()||Auth::isImpersonating()){
                throw new DomainException('Kooperationsvereinbarung im Ansichtswechsel nicht verfügbar.');
            }
            $id=filter_var($_GET['id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
            $number=is_scalar($_GET['number']??'')?trim((string)($_GET['number']??'')):'';
            if($id<1&&$number==='')throw new DomainException('Kooperationsvereinbarung fehlt.');
            $pdo=Database::pdo();
            $context=TenantCustomerRelation::context($pdo);
            $tenant=(int)$context['tenant'];
            $backUrl='/system/offers?tenant='.$tenant;
            ob_start();
            $service=new TenantOfferCooperationPdf($pdo,dirname(__DIR__,3));
            $result=$service->create(
                (int)$context['actor'],$tenant,$id,$number);
            $noise=ob_get_clean();
            if(trim((string)$noise)!=='')error_log('Tenant cooperation PDF pre-output: '.substr((string)$noise,0,1200));
            PdfResponse::stream($result['binary'],$result['filename'],true);
            return null;
        }catch(Throwable $error){
            if(ob_get_level()>$bufferLevel)@ob_end_clean();
            $reference='KV-PDF-'.date('Ymd-His').'-'.substr(hash('sha256',$error->getMessage().microtime(true)),0,8);
            error_log($reference.' tenant cooperation PDF failed: '.get_class($error).' in '.$error->getFile().':'.$error->getLine());
            \App\Core\ServerErrorMonitor::capture($error);
            $known=$service?->authorizedOfferId()??0;
            if($known>0){
                $backUrl='/system/offers/show?tenant='.$tenant.'&id='.$known;
                $backLabel='Zurück zum Angebot';
            }
            http_response_code($error instanceof PermissionConflict?409:($error instanceof DomainException?403:500));
            $message=$error instanceof DomainException?'Kooperationsvereinbarung nicht verfügbar.':$error->getMessage();
            return $this->render('offers/tenant-cooperation-pdf-error',compact('message','reference','backUrl','backLabel'));
        }
    }
}
