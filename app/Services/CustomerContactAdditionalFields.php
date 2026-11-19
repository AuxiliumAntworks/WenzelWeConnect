<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/**
 * Zusätzliche Felder der Kunden-Ansprechpartner (Nutzerauftrag 19.11.2026, Migration 521):
 * Niederlassung, Sprache, E-Mail 2, Telefon 2, Privattelefon und die Zuständigkeiten Mahnung, CMR-Anfrage, Zahlungsavis.
 * Spalten, die noch nicht migriert sind, werden beim Speichern ausgelassen (Upload vor Migration bleibt lauffähig).
 */
final class CustomerContactAdditionalFields
{
    public const FLAGS = [
        'is_dunning_contact' => 'Mahnung',
        'is_cmr_contact' => 'CMR-Anfrage',
        'is_payment_advice_contact' => 'Zahlungsavis',
    ];
    /** Kurzbezeichnung der Badges in der Kontaktliste (freigegeben 19.11.2026). */
    public const FLAG_BADGES = [
        'is_dunning_contact' => 'Mahnung',
        'is_cmr_contact' => 'CMR',
        'is_payment_advice_contact' => 'Avis',
    ];
    public const TEXT_COLUMNS = ['email_2', 'phone_2', 'phone_private', 'language_code'];

    /** @return array<string,mixed> */
    public static function defaults(): array
    {
        return [
            'customer_address_id' => null,
            'email_2' => '',
            'phone_2' => '',
            'phone_private' => '',
            'language_code' => '',
            'is_dunning_contact' => 0,
            'is_cmr_contact' => 0,
            'is_payment_advice_contact' => 0,
        ];
    }

    /** @param array<string,mixed> $post @return array<string,mixed> */
    public static function fromPost(array $post): array
    {
        $addressId = (int)($post['customer_address_id'] ?? 0);
        $values = [
            'customer_address_id' => $addressId > 0 ? $addressId : null,
            'email_2' => trim((string)($post['email_2'] ?? '')),
            'phone_2' => trim((string)($post['phone_2'] ?? '')),
            'phone_private' => trim((string)($post['phone_private'] ?? '')),
            'language_code' => ContactLanguageCatalog::normalize($post['language_code'] ?? ''),
        ];
        foreach (array_keys(self::FLAGS) as $flag) {
            $values[$flag] = isset($post[$flag]) ? 1 : 0;
        }
        return $values;
    }

    /** @param array<string,mixed> $values @return list<string> */
    public static function errors(PDO $pdo, int $customerId, array $values): array
    {
        $errors = [];
        if ((string)$values['email_2'] !== '' && !filter_var((string)$values['email_2'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Bitte für E-Mail 2 eine gültige E-Mail-Adresse eintragen.';
        }
        $addressId = (int)($values['customer_address_id'] ?? 0);
        if ($addressId > 0) {
            $stmt = $pdo->prepare('SELECT 1 FROM customer_addresses WHERE id=:id AND customer_id=:customer_id LIMIT 1');
            $stmt->execute([':id' => $addressId, ':customer_id' => $customerId]);
            if (!$stmt->fetchColumn()) $errors[] = 'Die gewählte Niederlassung gehört nicht zu diesem Unternehmen.';
        }
        return $errors;
    }

    /**
     * Nur die in der Datenbank vorhandenen Spalten.
     * @param array<string,mixed> $values @return array<string,mixed>
     */
    public static function storable(PDO $pdo, array $values): array
    {
        $columns = DatabaseSchema::cachedColumns($pdo, 'customer_contacts');
        $storable = [];
        foreach ($values as $column => $value) {
            if (!isset($columns[$column])) continue;
            $storable[$column] = in_array($column, self::TEXT_COLUMNS, true) && $value === '' ? null : $value;
        }
        return $storable;
    }

    /**
     * Auswahl „Niederlassung“: Hauptadresse (leer) und die Niederlassungen des Unternehmens. Eine bereits gespeicherte
     * andere Adresse des Unternehmens bleibt auswählbar.
     *
     * @return list<array{id:int,label:string}>
     */
    public static function branchOptions(PDO $pdo, int $customerId, ?int $selectedId = null): array
    {
        if ($customerId <= 0 || !DatabaseSchema::cachedTableExists($pdo, 'customer_addresses')) return [];
        $stmt = $pdo->prepare("SELECT id, address_type, label, name, street, zip, city, country_code FROM customer_addresses
            WHERE customer_id=:customer_id AND (address_type='branch' OR id=:selected_id)
            ORDER BY city, name, label, id");
        $stmt->execute([':customer_id' => $customerId, ':selected_id' => (int)$selectedId]);
        $options = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $name = trim((string)($row['label'] ?? '')) !== '' ? trim((string)$row['label']) : trim((string)($row['name'] ?? ''));
            $place = trim(trim((string)($row['zip'] ?? '')).' '.trim((string)($row['city'] ?? '')));
            $country = CountryDisplayService::name((string)($row['country_code'] ?? ''));
            $parts = array_values(array_filter([$name, trim((string)($row['street'] ?? '')), $place, $country], static fn(string $s): bool => $s !== ''));
            $options[] = ['id' => (int)$row['id'], 'label' => $parts !== [] ? implode(', ', $parts) : 'Adresse '.(int)$row['id']];
        }
        return $options;
    }
}
