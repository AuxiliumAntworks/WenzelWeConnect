<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferStructureService;
use DomainException;
use PDO;

/** Read-only, explicitly owned/granted structure rules in the caller's snapshot transaction. */
final class TenantOfferPdfRules
{
    public function __construct(private readonly PDO $pdo) {}

    public function capture(int $tenant): array
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('PDF rules require snapshot transaction');
        $rows=$this->pdo->query('SELECT id,area_key,label,COALESCE(parent_key,\'\') parent_key,sort_order,numbering_enabled,is_superblock,is_active FROM offer_structure_rules WHERE is_active=1 ORDER BY sort_order,id LIMIT 5001')->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)>5000)throw new DomainException('Zu viele PDF-Strukturregeln.');
        $rows=(new TenantOfferResources($this->pdo))->filter($tenant,'structure_rule',$rows);
        if(!$rows)throw new DomainException('Keine PDF-Strukturregeln für diesen Mandanten freigegeben.');
        $rules=[];
        foreach($rows as $row){
            $area=(string)$row['area_key'];
            if($area===''||isset($rules[$area]))throw new DomainException('Mehrdeutige PDF-Strukturregeln.');
            $rules[$area]=$row;
        }
        return array_values(OfferStructureService::canonicalRules($rules));
    }
}
