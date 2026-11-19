<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Auffüllplan für einen Ansprechpartner aus Translogica (Nutzerentscheidungen 19.11.2026):
 * - Leere WeConnect-Felder werden mit dem Translogica-Wert gefüllt.
 * - Abweichendes Telefon/Mobil/Privattelefon kommt in „Telefon 2“, abweichende E-Mail in „E-Mail 2“, sofern leer.
 * - Ist auch das Zweitfeld belegt oder weicht ein anderes Feld ab (Anrede, Titel, Name, Abteilung, Sprache,
 *   Niederlassung), bleibt der WeConnect-Wert; die Abweichung wird als Notiz vorgemerkt.
 * - Zuständigkeiten werden nur ergänzt, nie entfernt.
 * - Telefonnummern: TL-Gliederung bleibt, nur sichere Änderungen (ContactPhoneNumber::fromTranslogica);
 *   nicht sicher umwandelbare Nummern werden unverändert übernommen und als „nicht international“ gekennzeichnet.
 * - Funktionspostfach (Nutzerentscheidungen 19.11.2026): Ein TL-Kontakt ohne Vor- und Nachnamen wird als Funktionspostfach
 *   angelegt; die Bezeichnung entsteht aus den Zuständigkeiten (CustomerContactFunctionMailbox::labelFromResponsibilities),
 *   ohne Zuständigkeit „Allgemein“. Anrede und Titel werden dabei nicht übernommen. Einem bestehenden Funktionspostfach
 *   ohne Bezeichnung wird sie ergänzt; bestehende Personen werden nicht umgewandelt. Hauptkontakt wird unverändert übernommen.
 * Reine Berechnung ohne Schreibzugriff; der Testlauf zeigt das Ergebnis an.
 */
final class TranslogicaContactFill
{
    public const LABELS = [
        'is_function_mailbox' => 'Funktionspostfach',
        'function_label' => 'Bezeichnung',
        'salutation' => 'Anrede',
        'title' => 'Titel',
        'first_name' => 'Vorname',
        'last_name' => 'Nachname',
        'department' => 'Abteilung',
        'language_code' => 'Sprache',
        'customer_address_id' => 'Niederlassung',
        'email' => 'E-Mail',
        'email_2' => 'E-Mail 2',
        'phone' => 'Telefon',
        'mobile' => 'Mobil',
        'phone_private' => 'Privattelefon',
        'phone_2' => 'Telefon 2',
        'is_primary' => 'Hauptkontakt',
        'is_invoice_contact' => 'Rechnungen',
        'is_dunning_contact' => 'Mahnung',
        'is_cmr_contact' => 'CMR-Anfrage',
        'is_payment_advice_contact' => 'Zahlungsavis',
    ];
    public const FLAGS = ['is_primary', 'is_invoice_contact', 'is_dunning_contact', 'is_cmr_contact', 'is_payment_advice_contact'];

    /** Translogica-Anrede (Salutation.Title) auf den WeConnect-Wert abbilden. */
    public static function salutation(mixed $title): string
    {
        return ['herr' => 'herr', 'frau' => 'frau', 'firma' => 'firma'][mb_strtolower(trim((string)$title), 'UTF-8')] ?? '';
    }

    /**
     * Translogica-Kontaktzeile (TranslogicaSyncSource::contacts) in die gespeicherte Testlauf-Form bringen.
     * Leere Werte und nicht gesetzte Zuständigkeiten werden weggelassen, damit der Testlauf-Payload klein bleibt.
     *
     * @param array<string,mixed> $row @return array<string,mixed>
     */
    public static function fromSource(array $row): array
    {
        $text = static fn(mixed $v): string => trim((string)preg_replace('/\s+/u', ' ', (string)$v));
        $contact = [
            'first_name' => $text($row['first_name'] ?? ''),
            'last_name' => $text($row['last_name'] ?? ''),
            'email' => $text($row['email'] ?? ''),
            'phone' => $text($row['phone'] ?? ''),
            'mobile' => $text($row['mobile'] ?? ''),
            'responsible_for' => $text($row['responsible_for'] ?? ''),
        ];
        $extra = [
            'phone_private' => $text($row['phone_private'] ?? ''),
            'salutation' => self::salutation($row['salutation'] ?? ''),
            'title' => $text($row['title'] ?? ''),
            'language_code' => ContactLanguageCatalog::fromCulture($row['language_culture'] ?? ''),
        ];
        foreach ($extra as $key => $value) {
            if ($value !== '') $contact[$key] = $value;
        }
        $flags = [];
        foreach (self::FLAGS as $flag) {
            if ((int)($row[$flag] ?? 0) === 1) $flags[] = $flag;
        }
        if ($flags !== []) $contact['flags'] = $flags;
        return $contact;
    }

    /**
     * @param array<string,mixed> $tl      gespeicherte TL-Kontaktdaten (fromSource)
     * @param array<string,mixed>|null $wc WeConnect-Kontakt oder null (Kontakt wird neu angelegt)
     * @param array{wc_branch_id:?int,label:string} $origin  Niederlassung, an der der Kontakt in TL hängt (null = Hauptadresse)
     * @return array{fill:array<string,mixed>,notes:list<string>,not_international:list<string>}
     */
    public static function plan(array $tl, ?array $wc, array $origin): array
    {
        $wc ??= [];
        $fill = [];
        $notes = [];
        $notInternational = [];
        // Referenz auf $fill: bereits geplante Werte zählen als belegt (Pfeilfunktionen würden $fill nur kopieren).
        $current = static function (string $field) use (&$fill, $wc): string {
            return trim((string)($fill[$field] ?? $wc[$field] ?? ''));
        };

        // Funktionspostfach: TL-Kontakt ohne Vor- und Nachnamen.
        $tlMailbox = CustomerContactFunctionMailbox::isNameless($tl);
        if ($tlMailbox) {
            $label = CustomerContactFunctionMailbox::labelFromResponsibilities(array_fill_keys(array_map('strval', (array)($tl['flags'] ?? [])), 1));
            if ($wc === []) {
                $fill['is_function_mailbox'] = 1;
                $fill['function_label'] = $label;
            } elseif (CustomerContactFunctionMailbox::is($wc) && trim((string)($wc['function_label'] ?? '')) === '') {
                $fill['function_label'] = $label;
            }
        }

        $simple = [
            'salutation' => $tlMailbox ? '' : (string)($tl['salutation'] ?? ''),
            'title' => $tlMailbox ? '' : (string)($tl['title'] ?? ''),
            'first_name' => (string)($tl['first_name'] ?? ''),
            'last_name' => (string)($tl['last_name'] ?? ''),
            'department' => (string)($tl['responsible_for'] ?? ''),
            'language_code' => (string)($tl['language_code'] ?? ''),
        ];
        foreach ($simple as $field => $value) {
            $value = trim($value);
            if ($value === '') continue;
            $existing = trim((string)($wc[$field] ?? ''));
            if ($existing === '') {
                $fill[$field] = $value;
            } elseif (self::compareKey($existing) !== self::compareKey($value)) {
                $shown = $field === 'language_code' ? ContactLanguageCatalog::name($value) : ($field === 'salutation' ? ucfirst($value) : $value);
                $notes[] = self::LABELS[$field].' abweichend (Translogica): '.$shown;
            }
        }

        $branchId = $origin['wc_branch_id'] ?? null;
        if ($branchId !== null && $branchId > 0) {
            $existing = (int)($wc['customer_address_id'] ?? 0);
            if ($existing === 0) {
                $fill['customer_address_id'] = $branchId;
            } elseif ($existing !== $branchId) {
                $notes[] = 'Niederlassung abweichend (Translogica): '.($origin['label'] ?? '');
            }
        }

        $email = trim((string)($tl['email'] ?? ''));
        if ($email !== '') {
            $lower = mb_strtolower($email, 'UTF-8');
            $known = array_map(static fn(string $v): string => mb_strtolower($v, 'UTF-8'), [$current('email'), $current('email_2')]);
            if (!in_array($lower, $known, true)) {
                if ($current('email') === '') $fill['email'] = $email;
                elseif ($current('email_2') === '') $fill['email_2'] = $email;
                else $notes[] = 'E-Mail abweichend (Translogica): '.$email;
            }
        }

        foreach (['phone', 'mobile', 'phone_private'] as $field) {
            $number = ContactPhoneNumber::fromTranslogica($tl[$field] ?? '');
            if ($number['value'] === '') continue;
            $key = ContactPhoneNumber::key($number['value']);
            $known = array_map(static fn(string $v): string => ContactPhoneNumber::key($v), array_filter([$current('phone'), $current('mobile'), $current('phone_2'), $current('phone_private')], static fn(string $v): bool => $v !== ''));
            if (in_array($key, $known, true)) continue;
            $target = $current($field) === '' ? $field : ($current('phone_2') === '' ? 'phone_2' : null);
            if ($target === null) {
                $notes[] = self::LABELS[$field].' abweichend (Translogica): '.$number['value'];
                continue;
            }
            $fill[$target] = $number['value'];
            if (!$number['international']) $notInternational[] = $target;
        }

        foreach ((array)($tl['flags'] ?? []) as $flag) {
            if (in_array($flag, self::FLAGS, true) && (int)($wc[$flag] ?? 0) !== 1) $fill[$flag] = 1;
        }

        return ['fill' => $fill, 'notes' => $notes, 'not_international' => $notInternational];
    }

    /** Lesbare Darstellung eines geplanten Feldwerts für den Testlauf. */
    public static function display(string $field, mixed $value, array $branchLabels = []): string
    {
        if (in_array($field, self::FLAGS, true) || $field === 'is_function_mailbox') return 'ja';
        if ($field === 'language_code') return ContactLanguageCatalog::name($value) ?: (string)$value;
        if ($field === 'salutation') return ucfirst((string)$value);
        if ($field === 'customer_address_id') return (string)($branchLabels[(int)$value] ?? 'Niederlassung');
        return (string)$value;
    }

    private static function compareKey(string $value): string
    {
        return mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $value)), 'UTF-8');
    }
}
