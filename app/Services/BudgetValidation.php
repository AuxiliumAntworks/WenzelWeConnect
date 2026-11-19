<?php
declare(strict_types=1);
namespace App\Services;

/** Field errors of a budget form (field name → message); the form is shown again with the input kept. */
final class BudgetValidation extends \DomainException
{
    /** @param array<string,string> $errors */
    public function __construct(public readonly array $errors, string $message='Bitte die markierten Felder prüfen.')
    {
        parent::__construct($message);
    }
}
