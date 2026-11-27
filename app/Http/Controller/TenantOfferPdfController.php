<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{OfferReadMode,TenantCustomerRelation,TenantOfferPdfOutput,PermissionConflict};

final class TenantOfferPdfController extends AbstractController
{
    public function open(): ?string { return $this->output(false); }
    public function download(): ?string { return $this->output(true); }

    public function approval(): ?string {
        if(!OfferReadMode::enabled()){http_response_code(404);return 'Nicht gefunden.';}
        return $this->output(false,true);
    }

    private function output(bool $download,bool $frozen=false): ?string
    {
        if(!OfferReadMode::enabled()) {
            $legacy=new OfferController();
            if($download)$legacy->pdfDownload();else $legacy->pdf();
            return null;
        }
        Auth::requireLogin();Auth::requirePermission('offers.view');
        header('Cache-Control: private, no-store');
        try {
            if(Auth::isViewAsActive()||Auth::isImpersonating())throw new \DomainException('Im Ansichtswechsel gesperrt.');
            $pdo=Database::pdo();$c=TenantCustomerRelation::context($pdo);
            $id=filter_var($_GET['id']??0,FILTER_VALIDATE_INT)?:0;
            try{$offer=(new \App\Tenancy\TenantOfferAccess($pdo))->offer($c['actor'],$c['tenant'],$id,$download?'pdf.download':'pdf.open');}catch(\DomainException $error){http_response_code(403);return \e($error->getMessage());}
            $frozen=$frozen||in_array($offer['approval_status']??'', ['requested','approved'],true);
            $service=new TenantOfferPdfOutput($pdo,dirname(__DIR__,3));
            if(($offer['status']??'')==='sent'&&!$frozen)$frozen=$service->hasPreparedPackage($c['actor'],$c['tenant'],$id,$download?'pdf.download':'pdf.open');
            $result=$frozen?$service->approved($c['actor'],$c['tenant'],$id,$download?'pdf.download':'pdf.open'):$service->create($c['actor'],$c['tenant'],$id,$download?'pdf.download':'pdf.open');
            header('Content-Type: application/pdf');header('X-Content-Type-Options: nosniff');
            header('Content-Disposition: '.($download?'attachment':'inline').'; filename="'.($download?($result['download_filename']??$result['filename']):$result['filename']).'"');
            header('Content-Length: '.strlen($result['binary']));
            if(($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD')echo $result['binary'];
            return null;
        }catch(PermissionConflict $error){http_response_code(409);return \e($error->getMessage());}
        catch(\DomainException $error){http_response_code(422);return \e($error->getMessage());}
        catch(\RuntimeException $error){if($error->getCode()!==403)throw $error;http_response_code(403);return \e($error->getMessage());}
    }
}
