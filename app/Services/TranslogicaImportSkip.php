<?php

declare(strict_types=1);

namespace App\Services;

/** Translogica-Import: Datensatz wird bewusst nicht geschrieben bzw. nicht zurückgenommen (fachlicher Grund, kein Fehler). */
final class TranslogicaImportSkip extends \RuntimeException
{
}
