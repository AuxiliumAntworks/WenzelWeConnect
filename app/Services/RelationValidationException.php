<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;

/** Feldbezogene Prüffehler des Relationskatalogs (Feldname => Meldung am Feld). */
final class RelationValidationException extends DomainException
{
    /** @param array<string,string> $errors */
    public function __construct(private readonly array $errors)
    {
        parent::__construct((string)(reset($errors) ?: 'Die Relation konnte nicht gespeichert werden.'));
    }

    /** @return array<string,string> */
    public function errors(): array
    {
        return $this->errors;
    }
}
