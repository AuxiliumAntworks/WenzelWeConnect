<?php
declare(strict_types=1);

namespace App\Services;

use DomainException;
use Throwable;

/**
 * A rejected template input that belongs to one visible form field.
 * The template form is shown again with the input kept and this field marked.
 */
final class OfferBlockTemplateFieldException extends DomainException
{
    public function __construct(public readonly string $field, string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
