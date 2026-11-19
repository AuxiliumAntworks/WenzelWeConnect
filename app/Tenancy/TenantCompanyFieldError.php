<?php
declare(strict_types=1);
namespace App\Tenancy;

use InvalidArgumentException;

/** Eingabefehler eines bestimmten Formularfelds der Firmendaten (Nutzerauftrag 16.11.2026: neues anbietendes Unternehmen). */
final class TenantCompanyFieldError extends InvalidArgumentException
{
    public function __construct(public readonly string $field, string $message)
    {
        parent::__construct($message);
    }
}
