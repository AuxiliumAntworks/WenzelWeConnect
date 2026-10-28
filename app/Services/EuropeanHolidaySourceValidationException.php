<?php
declare(strict_types=1);
namespace App\Services;

final class EuropeanHolidaySourceValidationException extends \RuntimeException
{
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Bitte die markierten amtlichen Feiertagsquellen prüfen. Die Einstellungen wurden nicht gespeichert.');
    }
}
