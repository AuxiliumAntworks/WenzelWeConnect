<?php
declare(strict_types=1);
namespace App\Tenancy;

/** One choice of legacy versus tenant-private customer columns for a whole query. */
final class TenantCustomerQuerySource
{
    public function __construct(private ?int $tenant, private string $customerAlias='c')
    {
        if(!preg_match('/^[a-z_]+$/D',$customerAlias))throw new \InvalidArgumentException('Invalid customer alias');
    }
    public function field(string $field): string
    {
        if(!in_array($field,TenantCustomerRelation::FIELDS,true))throw new \InvalidArgumentException('Not a private customer field');
        return ($this->tenant===null?$this->customerAlias:'cr').'.'.$field;
    }
    public function join(): string
    {
        return $this->tenant===null?'':' LEFT JOIN customer_tenant_relations cr ON cr.customer_id='.$this->customerAlias.'.id AND cr.tenant_id='.(int)$this->tenant;
    }
    public function projection(): string
    {
        return $this->tenant===null?'':TenantCustomerRelation::projection().', ';
    }
}
