<?php
declare(strict_types=1);
namespace App\Tenancy;

/** A permission result only: never evidence of access to a particular offer/file/customer. */
final readonly class ActionPermissionDecision
{
    public function __construct(
        public string $action,
        public bool $scopeAccessible,
        public AccessLevel $requiredDataLevel,
        public AccessLevel $effectiveDataLevel,
        public bool $roleDefault,
        public ?bool $override,
        public array $roleSources,
        public bool $permissionGranted,
        public string $reason,
    ) {}
}
