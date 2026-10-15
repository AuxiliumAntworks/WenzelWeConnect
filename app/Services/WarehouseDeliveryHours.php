<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/** Delivery windows belong to the location catalog, without changing historical offers. */
final class WarehouseDeliveryHours
{
    public const ADDRESS_FIELDS = ['street', 'postal_code', 'city', 'country_code'];

    public const DAYS = ['mon'=>'Montag', 'tue'=>'Dienstag', 'wed'=>'Mittwoch', 'thu'=>'Donnerstag', 'fri'=>'Freitag'];

    /** null = not specified, [] = closed, otherwise ordered non-overlapping windows. */
    public static function normalize(mixed $hours): array
    {
        if ($hours === null) return array_fill_keys(array_keys(self::DAYS), null);
        if (!is_array($hours) || array_is_list($hours) || array_diff(array_keys($hours), array_keys(self::DAYS))) {
            throw new InvalidArgumentException('Ungültige Anlieferzeiten.');
        }
        $result = [];
        foreach (self::DAYS as $day => $label) {
            $windows = $hours[$day] ?? null;
            if ($windows === null) { $result[$day] = null; continue; }
            if (!is_array($windows) || !array_is_list($windows) || count($windows) > 12) {
                throw new InvalidArgumentException('Ungültige Anlieferzeiten für '.$label.'.');
            }
            $parsed = [];
            foreach ($windows as $window) {
                if (!is_array($window) || array_keys($window) !== ['from','to'] || !is_string($window['from']) || !is_string($window['to'])
                    || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $window['from'])
                    || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $window['to'])
                    || $window['from'] >= $window['to']) {
                    throw new InvalidArgumentException('Ungültiges Zeitfenster für '.$label.'.');
                }
                $parsed[] = $window;
            }
            usort($parsed, static fn(array $a, array $b): int => strcmp($a['from'], $b['from']));
            foreach ($parsed as $index => $window) {
                if ($index && $parsed[$index - 1]['to'] > $window['from']) {
                    throw new InvalidArgumentException('Überlappende Anlieferzeiten für '.$label.'.');
                }
            }
            $result[$day] = $parsed;
        }
        return $result;
    }

    public static function locationsFromJson(string $raw): array
    {
        try { $rows = json_decode($raw, true, 32, JSON_THROW_ON_ERROR); }
        catch (\JsonException $error) { throw new InvalidArgumentException('Ungültige Lagerstandorte.', 0, $error); }
        if (!is_array($rows) || !array_is_list($rows)) throw new InvalidArgumentException('Ungültige Lagerstandorte.');
        $result = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $result[] = [
                    'name'=>(string)($row['name'] ?? $row['label'] ?? $row['location'] ?? ''),
                    'order_email'=>(string)($row['order_email'] ?? $row['email'] ?? $row['mail'] ?? ''),
                    'order_email_name'=>(string)($row['order_email_name'] ?? $row['display_name'] ?? $row['title'] ?? ''),
                    ...self::addressFields($row),
                    'delivery_hours'=>self::normalize($row['delivery_hours'] ?? null),
                ];
            } else {
                $parsed = OfferWarehouseCatalogService::locationRowsFromText((string)$row);
                if ($parsed) $result[] = $parsed[0] + self::addressFields([]) + ['delivery_hours'=>self::normalize(null)];
            }
        }
        return $result;
    }

    public static function fromPayload(string $payload, array $previous = []): array
    {
        if (strlen($payload) > 200_000) throw new InvalidArgumentException('Zu viele Lagerstandortdaten.');
        try { $rows = json_decode($payload, true, 32, JSON_THROW_ON_ERROR); }
        catch (\JsonException $error) { throw new InvalidArgumentException('Ungültige Lagerstandortdaten.', 0, $error); }
        if (!is_array($rows) || !array_is_list($rows) || count($rows) > 250) throw new InvalidArgumentException('Höchstens 250 Lagerstandorte sind zulässig.');
        $result = []; $seen = []; $previousByName = [];
        foreach ($previous as $location) $previousByName[mb_strtolower(trim($location['name']), 'UTF-8')] = $location;
        foreach ($rows as $row) {
            if (!is_array($row) || array_is_list($row)) throw new InvalidArgumentException('Ungültiger Lagerstandort.');
            foreach (['name','order_email','order_email_name'] as $field) {
                if (!is_string($row[$field] ?? null) || strlen($row[$field]) > 1000 || str_contains($row[$field], "\0")) throw new InvalidArgumentException('Ungültiger Lagerstandort.');
            }
            $name = trim($row['name']); $email = trim($row['order_email']); $emailName = trim($row['order_email_name']);
            if ($name === '') throw new InvalidArgumentException('Der Standortname fehlt.');
            $key = mb_strtolower($name, 'UTF-8');
            if (isset($seen[$key])) throw new InvalidArgumentException('Der Lagerstandort „'.$name.'“ ist doppelt vorhanden.');
            $seen[$key] = true;
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Ungültige Auftragsmail beim Lagerstandort '.$name.'.');
            $result[] = ['name'=>$name,'order_email'=>$email,'order_email_name'=>$emailName,...self::addressFields($row, $previousByName[$key] ?? []),'delivery_hours'=>self::normalize($row['delivery_hours'] ?? null)];
        }
        return $result;
    }

    /** Missing fields from an already open form preserve saved address parts; empty strings clear them. */
    public static function addressFields(array $row, array $previous = []): array
    {
        $address = [];
        foreach (self::ADDRESS_FIELDS as $field) {
            $value = array_key_exists($field, $row) ? $row[$field] : ($previous[$field] ?? '');
            if (!is_string($value) || strlen($value) > 1000 || preg_match('/[\x00-\x1F\x7F]/', $value)) {
                throw new InvalidArgumentException('Ungültige Adresse beim Lagerstandort.');
            }
            $value = trim($value);
            if ($field === 'country_code') {
                $value = strtoupper($value);
                if ($value !== '' && !preg_match('/^[A-Z]{2}$/D', $value)) throw new InvalidArgumentException('Ungültiges Land beim Lagerstandort.');
            }
            $address[$field] = $value;
        }
        return $address;
    }

}
