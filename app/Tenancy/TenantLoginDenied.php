<?php
declare(strict_types=1);
namespace App\Tenancy;

/** Expected admission denial, distinct from technical authentication failures. */
final class TenantLoginDenied extends \DomainException {}
