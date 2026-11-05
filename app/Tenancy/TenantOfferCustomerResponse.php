<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferPortalActionService;
use PDO;

/** Existing decision sequence with real tenant archive; tenant mail adapter. */
final class TenantOfferCustomerResponse
{
    public function __construct(private readonly PDO $pdo,private readonly string $root,private readonly ?\Closure $render=null,private readonly ?\App\Services\MailTransport $transport=null) {}

    public function apply(string|TenantOfferLinkGrant $token,array $input,array $server,?callable $notify=null):array
    {
        $archive=new TenantOfferCustomerAcceptanceArchive($this->pdo,$this->root,$this->render);
        $notification=new TenantOfferCustomerNotification($this->pdo,$this->transport);
        $notify??=static fn(array $offer,string $action,string $reason,string $name,string $email,array $receipt)=>$notification->notify($token,$server,$receipt);
        return OfferPortalActionService::applyPublic($this->pdo,$token,$input,$server,
            static fn(array $offer,string $action,string $reason,string $name,string $email,array $receipt)=>$archive->capture($token,$server,$receipt),$notify);
    }
}
