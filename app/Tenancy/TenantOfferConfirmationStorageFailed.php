<?php
declare(strict_types=1);
namespace App\Tenancy;

/** Transport returned success, but durable confirmation could not be established. Never retry the mail. */
final class TenantOfferConfirmationStorageFailed extends \RuntimeException {}
