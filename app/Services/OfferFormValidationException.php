<?php
declare(strict_types=1);
namespace App\Services;
use RuntimeException;
final class OfferFormValidationException extends RuntimeException
{
    public function __construct(public readonly string $errorCode){parent::__construct($errorCode);}
}
