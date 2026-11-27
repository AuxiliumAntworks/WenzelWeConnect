<?php
declare(strict_types=1);
namespace App\Services;

use App\Tenancy\TenantCustomerDefaults;
use PDO;

/**
 * Nutzerauftrag 25.11.2026: Zusatztext der Zahlungsbedingungen (Einleitung Jahresofferte) je Angebot überschreiben.
 * Eigene Auswahl, unabhängig von der Zahlungsübersteuerung; 'custom' mit leerem Text = keine Zusatzzeile.
 */
final class OfferPaymentNoteOverride
{
    public const COLUMNS = ['payment_note_mode', 'payment_note_text'];

    /** Vor Migration 549 bleibt der Mandantenstandard ohne Formularfeld wirksam. */
    public static function available(PDO $pdo): bool
    {
        $columns = \App\Core\DatabaseSchema::columns($pdo, 'offers');
        foreach (self::COLUMNS as $column) if (!isset($columns[$column])) return false;
        return true;
    }

    /** @return array<string,mixed> Spaltenwerte für offers */
    public static function fromPost(array $post): array
    {
        $mode = $post['payment_note_mode'] ?? 'tenant';
        if (!is_string($mode) || !in_array($mode, ['tenant', 'custom'], true)) throw new \RuntimeException('Bitte eine gültige Vorgabe für den Zusatztext wählen.');
        if ($mode === 'tenant') return ['payment_note_mode'=>'tenant', 'payment_note_text'=>null];
        try { $text = TenantCustomerDefaults::validateNote($post['payment_note_text'] ?? ''); }
        catch (\InvalidArgumentException $e) { throw new \RuntimeException($e->getMessage(), 0, $e); }
        return ['payment_note_mode'=>'custom', 'payment_note_text'=>$text !== '' ? $text : null];
    }

    /** Wirksamer Text aus Angebotszeile und Mandantentext. */
    public static function resolve(array $offerRow, string $tenantNote): string
    {
        if ((string)($offerRow['payment_note_mode'] ?? 'tenant') !== 'custom') return trim($tenantNote);
        return trim((string)($offerRow['payment_note_text'] ?? ''));
    }

    /** Unveränderte Standardwerte gehören nicht in Fingerabdrücke (vor der Migration geöffnete Formulare bleiben gültig). */
    public static function isDefault(array $offer): bool
    {
        return array_key_exists('payment_note_mode', $offer) && (string)$offer['payment_note_mode'] === 'tenant'
            && ($offer['payment_note_text'] ?? null) === null;
    }
}
