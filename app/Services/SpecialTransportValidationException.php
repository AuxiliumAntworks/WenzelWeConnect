<?php
declare(strict_types=1);
namespace App\Services;

/** Eingabefehler im Baustein „Projekt- u. Sondertransporte“ mit betroffenem Formularfeld (leer = Baustein allgemein). */
final class SpecialTransportValidationException extends \DomainException
{
    public function __construct(string $message, private readonly string $field)
    {
        parent::__construct($message);
    }

    public function field(): string
    {
        return $this->field;
    }
}
