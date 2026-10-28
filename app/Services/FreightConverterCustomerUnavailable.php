<?php
declare(strict_types=1);
namespace App\Services;

final class FreightConverterCustomerUnavailable extends \InvalidArgumentException
{
    public function __construct() {parent::__construct('Der ausgewählte Kunde ist nicht mehr verfügbar. Bitte einen verfügbaren Kunden auswählen oder die Zuordnung entfernen.');}
}
