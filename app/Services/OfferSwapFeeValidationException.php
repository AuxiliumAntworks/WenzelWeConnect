<?php
declare(strict_types=1);

namespace App\Services;

/** Ungültige Tauschgebühren-Zeilen: Baustein wird nicht gespeichert, das Formular mit den Eingaben erneut angezeigt. */
final class OfferSwapFeeValidationException extends \InvalidArgumentException
{
}
