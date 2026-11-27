<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;

/** Existing form fields -> signed composed delivery -> persisted, replay-stable result. */
final class TenantOfferMailSubmission
{
    public function __construct(private readonly PDO $pdo,private readonly string $root,private readonly ?TenantOfferDelivery $delivery=null) {}

    public function submit(int $actor,int $tenant,int $offer,string $workspace,string $secret,array $input,string $mode='pdf'): string
    {
        $request=TenantOfferMailForm::request($actor,$tenant,$offer,$workspace,$secret,$input,$mode);
        $service=$this->delivery??new TenantOfferDelivery($this->pdo,$this->root);
        try{
            if($mode==='link')$service->sendComposedLink($actor,$tenant,$offer,$request['expected'],$request['request'],$request['input']);
            else $service->sendComposed($actor,$tenant,$offer,$request['expected'],$request['request'],$request['input']);
        }
        catch(TenantOfferConfirmationStorageFailed){
            // Existing live-system flags, with no fresh database dependency or automatic retry.
            return '/system/offers/show?'.http_build_query(['id'=>$offer,'tenant'=>$tenant,'mail_sent'=>1,'mail_log_error'=>1,'mail_followup_error'=>1,'pdf_archive_error'=>1]);
        }
        return (new TenantOfferMailResult($this->pdo))->redirect($actor,$tenant,$offer,$request['request'],$mode);
    }
}
