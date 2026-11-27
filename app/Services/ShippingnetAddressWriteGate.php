<?php
declare(strict_types=1);
namespace App\Services;

use RuntimeException;

/**
 * Abschaltung des schreibenden Shipping.net-Unternehmensabgleichs (Adresspool Paket 2, Konzept _docs/adresspool-konzept.md,
 * Entscheidungen 18 und Nutzerentscheidung 23.11.2026 „Schreiben abschalten“): Abgleich-Läufe, Einzelentscheidungen und
 * Feldübernahmen schreiben nicht mehr in Unternehmen, Adressen oder Zuordnungen. Testläufe (nur lesend) bleiben möglich;
 * Shipping.net-Adressen werden Systemadressen (CustomerSourcePool::runShippingnet()).
 *
 * Im Betrieb immer false. Nur Tests des bisherigen Abgleichs schalten es ein.
 */
final class ShippingnetAddressWriteGate
{
    public const MESSAGE = 'Der Shipping.net-Unternehmensabgleich ist abgeschaltet und schreibt nicht mehr in den Adressstamm. Shipping.net-Adressen werden automatisch als Systemadressen übernommen.';

    public static bool $enabled = false;

    public static function assert(): void
    {
        if (!self::$enabled) throw new RuntimeException(self::MESSAGE);
    }
}
