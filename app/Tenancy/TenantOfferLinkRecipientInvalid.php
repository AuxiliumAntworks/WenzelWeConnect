<?php
declare(strict_types=1);
namespace App\Tenancy;

/** Link mail recipient "To" is no active contact of the offer customer; shown at the form field (decision 25.11.2026). */
final class TenantOfferLinkRecipientInvalid extends \InvalidArgumentException
{
    public const FIELD = 'to_email';

    public function __construct()
    {
        parent::__construct('Der Empfänger muss ein aktiver Ansprechpartner des Kunden mit dieser E-Mail-Adresse sein.');
    }
}
