<?php
declare(strict_types=1);

namespace App\Tenancy;

final readonly class PermissionDecision
{
    /** @param list<array{id:int,code:string,name:string,level:AccessLevel}> $roleSources */
    public function __construct(
        public AccessLevel $roleDefault,
        public ?AccessLevel $override,
        public AccessLevel $effective,
        public array $roleSources,
        public bool $scopeAccessible,
    ) {}

    public function allows(AccessLevel $required): bool
    {
        return $this->scopeAccessible && $required !== AccessLevel::None
            && $this->effective->value >= $required->value;
    }
}
