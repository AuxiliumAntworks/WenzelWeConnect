<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/**
 * Funktionspostfach bei Kunden-Ansprechpartnern (Nutzerauftrag 19.11.2026, Migration 522, alle Mandanten).
 *
 * - Ein Funktionspostfach (z. B. „Rechnungen, Mahnung“) braucht weder Anrede noch Namen; angezeigt wird die Bezeichnung.
 * - Es erscheint nicht in den Kontaktauswahlen bei Leads und Angeboten (selectionFilterSql()).
 * - Als Mail-Empfänger bleibt es auswählbar, die Anrede lautet „Sehr geehrte Damen und Herren“.
 * - Übrige Bereiche (Ausschreibungen, Newsletter, SMS, Telefonsuche, Adressbuch, Portal) zeigen es unverändert an.
 * - Translogica-Kontakte ohne Vor- und Nachnamen werden beim Import Funktionspostfach; die Bezeichnung entsteht aus den
 *   Zuständigkeiten in fester Reihenfolge, ohne Zuständigkeit „Allgemein“.
 * Vor Migration 522 sind die Spalten nicht vorhanden; dann verhält sich alles wie bisher.
 */
final class CustomerContactFunctionMailbox
{
    public const FLAG = 'is_function_mailbox';
    public const LABEL = 'function_label';
    public const LABEL_MAX = 190;
    public const DEFAULT_LABEL = 'Allgemein';
    public const SALUTATION = 'Sehr geehrte Damen und Herren';
    public const LABEL_ERROR = 'Bitte eine Bezeichnung für das Funktionspostfach eintragen.';
    /** Reihenfolge der Bezeichnung aus Zuständigkeiten (Nutzerentscheidung 19.11.2026). */
    public const RESPONSIBILITY_LABELS = [
        'is_invoice_contact' => 'Rechnungen',
        'is_dunning_contact' => 'Mahnung',
        'is_cmr_contact' => 'CMR-Anfrage',
        'is_payment_advice_contact' => 'Zahlungsavis',
    ];

    /** @param array<string,mixed> $row */
    public static function is(array $row): bool
    {
        return PersonNameService::isFunctionMailbox($row);
    }

    /** Anzeigename eines Funktionspostfachs: Bezeichnung, sonst E-Mail. @param array<string,mixed> $row */
    public static function label(array $row): string
    {
        return PersonNameService::functionMailboxLabel($row);
    }

    /** @param array<string,mixed> $post @return array{is_function_mailbox:int,function_label:string} */
    public static function fromPost(array $post): array
    {
        $isMailbox = isset($post[self::FLAG]) && (string)$post[self::FLAG] !== '0';
        $label = trim(preg_replace('/\s+/u', ' ', (string)($post[self::LABEL] ?? '')) ?? '');
        return [self::FLAG => $isMailbox ? 1 : 0, self::LABEL => mb_substr($label, 0, self::LABEL_MAX, 'UTF-8')];
    }

    public static function available(PDO $pdo): bool
    {
        $columns = DatabaseSchema::cachedColumns($pdo, 'customer_contacts');
        return isset($columns[self::FLAG], $columns[self::LABEL]);
    }

    /**
     * Speicherbare Werte; ohne Migration leer. Bei einer Person wird die Bezeichnung geleert.
     * @param array{is_function_mailbox:int,function_label:string} $values @return array<string,mixed>
     */
    public static function storable(PDO $pdo, array $values): array
    {
        if (!self::available($pdo)) return [];
        $isMailbox = (int)$values[self::FLAG] === 1;
        return [self::FLAG => $isMailbox ? 1 : 0, self::LABEL => $isMailbox && $values[self::LABEL] !== '' ? $values[self::LABEL] : null];
    }

    /**
     * SQL-Bedingung für die Kontaktauswahlen bei Leads und Angeboten (Funktionspostfächer ausblenden).
     * Leer, solange die Spalte nicht migriert ist.
     */
    public static function selectionFilterSql(PDO $pdo, string $alias = 'cc'): string
    {
        $columns = DatabaseSchema::cachedColumns($pdo, 'customer_contacts');
        if (!isset($columns[self::FLAG])) return '';
        $prefix = $alias !== '' ? $alias.'.' : '';
        return ' AND COALESCE('.$prefix.self::FLAG.',0)=0';
    }

    /**
     * Bezeichnung aus den Zuständigkeiten (Translogica-Import): „Rechnungen, Mahnung, CMR-Anfrage, Zahlungsavis“
     * in dieser Reihenfolge, ohne Zuständigkeit „Allgemein“.
     * @param array<string,mixed> $flags
     */
    public static function labelFromResponsibilities(array $flags): string
    {
        $parts = [];
        foreach (self::RESPONSIBILITY_LABELS as $column => $label) {
            if (!empty($flags[$column])) $parts[] = $label;
        }
        return $parts !== [] ? implode(', ', $parts) : self::DEFAULT_LABEL;
    }

    /** Translogica: kein Vor- und kein Nachname → Funktionspostfach. @param array<string,mixed> $tlContact */
    public static function isNameless(array $tlContact): bool
    {
        return trim((string)($tlContact['first_name'] ?? '')) === '' && trim((string)($tlContact['last_name'] ?? '')) === '';
    }
}
