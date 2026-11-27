<?php
declare(strict_types=1);
namespace App\Tenancy;

/** Link mail recipient "To" is no valid e-mail address; shown at the form field. Nutzerentscheidung 27.11.2026: any address allowed. */
final class TenantOfferLinkRecipientInvalid extends \InvalidArgumentException
{
    public const FIELD = 'to_email';

    public function __construct()
    {
        parent::__construct('Bitte eine gültige E-Mail-Adresse eingeben.');
    }
}
