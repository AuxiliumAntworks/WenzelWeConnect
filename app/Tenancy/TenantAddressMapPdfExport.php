<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\AddressMapImageService;
use App\Services\AddressMapPdfService;
use PDO;

/** Backend only: existing map content and approved design letterhead, no route activation. */
final class TenantAddressMapPdfExport
{
    public function __construct(private readonly PDO $pdo,private readonly string $projectRoot) {}

    public function create(int $actor,int $tenant,int $id,string $title,array $rows,int $customer=0,?callable $tileLoader=null): string
    {
        $captured=(new TenantAddressMapReader($this->pdo,$this->projectRoot))->exportForPdf($actor,$tenant,$id,$title,$rows,$customer);
        // Network tiles and PDF work occur only after the authorized snapshot committed.
        $png=$captured['image']??(new AddressMapImageService())->render($captured['map']['rows'],$tileLoader);
        $binary=AddressMapPdfService::createCaptured($captured['map'],$png,$captured['pdf']['settings'],$captured['pdf']['letterhead']);
        (new TenantAddressMapAccess($this->pdo))->require($actor,$tenant,'action.address_map.pdf');
        return $binary;
    }
}
