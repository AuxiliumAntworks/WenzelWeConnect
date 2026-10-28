<?php
declare(strict_types=1);
namespace App\Services\Toll;
final class VehicleProfileError extends \DomainException
{
    public function __construct(public readonly array $fields)
    {
        parent::__construct('Bitte die markierten Fahrzeugangaben prüfen.');
    }
}
