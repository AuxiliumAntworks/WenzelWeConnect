<?php
declare(strict_types=1);
namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/** Tour tariffs are separate from flat-rate freight positions and their totals. */
final class OfferFreightTourService
{
    public const UNITS = ['hour'=>'je angefangene Stunde', 'half_hour'=>'je angefangene ½ Stunde', 'day'=>'je Kalendertag'];
    public const FLAGS = ['adr'=>'ADR', 'b2c'=>'B2C', 'aviso'=>'Aviso', 'pallet_exchange'=>'Lademitteltausch', 'tail_lift'=>'Ladebordwand'];

    public static function normalize(mixed $rows): array
    {
        $result = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (!is_array($row)) continue;
            $tour = [];
            foreach (['title','start_location','end_location','rate','unit','start_at','end_at','description'] as $key) {
                $tour[$key] = is_scalar($row[$key] ?? '') ? trim((string)($row[$key] ?? '')) : '';
            }
            if ($tour['unit'] === '') $tour['unit'] = 'hour';
            foreach (self::FLAGS as $key => $label) $tour[$key] = OfferFreightSpotService::boolValue($row[$key] ?? '0') ? '1' : '0';
            foreach (['loading','unloading'] as $side) {
                $tour[$side] = [];
                foreach (is_array($row[$side] ?? null) ? $row[$side] : [] as $stop) {
                    if (!is_array($stop)) continue;
                    $item = [];
                    foreach (['kind','address','area','country','name','street','zip','city'] as $key) $item[$key] = is_scalar($stop[$key] ?? '') ? trim((string)($stop[$key] ?? '')) : '';
                    if ($item['kind'] === '') $item['kind'] = 'address';
                    $item['country'] = strtoupper($item['country']);
                    $tour[$side][] = $item;
                }
            }
            $result[] = $tour;
        }
        return $result;
    }

    public static function fromPost(array $post, array $existing, array $countries): array
    {
        if (!isset($post['spot_tours_marker'])) return self::normalize($existing);
        if (isset($post['spot_tours']) && !is_array($post['spot_tours'])) throw new InvalidArgumentException('Ungültige Tourdaten.');
        $tours = self::normalize($post['spot_tours'] ?? []);
        foreach ($tours as $index => &$tour) {
            $prefix = 'Tour '.($index + 1).': ';
            foreach (['start_location'=>'Startpunkt', 'end_location'=>'Endpunkt'] as $key => $label) {
                if ($tour[$key] === '') throw new InvalidArgumentException($prefix.'Bitte den '.$label.' angeben.');
            }
            if (!isset(self::UNITS[$tour['unit']])) throw new InvalidArgumentException($prefix.'Bitte eine gültige Abrechnungseinheit wählen.');
            $cents = self::rateCents($tour['rate']);
            $tour['rate'] = number_format($cents / 100, 2, '.', '');
            foreach (['loading'=>'Ladestelle', 'unloading'=>'Entladestelle'] as $side => $label) {
                if (!$tour[$side]) throw new InvalidArgumentException($prefix.'Mindestens eine '.$label.' angeben.');
                foreach ($tour[$side] as &$stop) {
                    if (!in_array($stop['kind'], ['address','area'], true)) throw new InvalidArgumentException($prefix.'Adresse oder Bereich wählen.');
                    $structured = self::hasStructuredAddress($stop);
                    if ($stop['kind'] === 'address') {
                        if ($structured && ($stop['street'] === '' || $stop['zip'] === '' || $stop['city'] === '')) {
                            throw new InvalidArgumentException($prefix.$label.': Bitte Straße, PLZ und Ort angeben.');
                        }
                        if (!$structured && $stop['address'] === '') throw new InvalidArgumentException($prefix.$label.' als vollständige Adresse angeben.');
                        if ($structured) $stop['address'] = '';
                    } elseif ($stop['area'] === '') {
                        throw new InvalidArgumentException($prefix.$label.' als Bereich beschreiben.');
                    }
                    if (!isset($countries[$stop['country']])) throw new InvalidArgumentException($prefix.'Bitte ein gültiges Land wählen.');
                    // Changing the kind must not leave an old address in the quote.
                    $stop[$stop['kind'] === 'area' ? 'address' : 'area'] = '';
                    if ($stop['kind'] === 'area') foreach (['name','street','zip','city'] as $field) $stop[$field] = '';
                }
                unset($stop);
            }
            self::quote($tour);
        }
        unset($tour);
        return $tours;
    }

    public static function hasStructuredAddress(array $stop): bool
    {
        foreach (['name','street','zip','city'] as $key) {
            if (trim((string)($stop[$key] ?? '')) !== '') return true;
        }
        return false;
    }

    public static function addressText(array $stop): string
    {
        if (!self::hasStructuredAddress($stop)) return (string)($stop['address'] ?? '');
        return implode("\n", array_filter([
            trim((string)($stop['name'] ?? '')),
            trim((string)($stop['street'] ?? '')),
            trim((string)($stop['zip'] ?? '').' '.(string)($stop['city'] ?? '')),
        ], static fn(string $value): bool => $value !== ''));
    }

    public static function rateCents(string $rate): int
    {
        $rate = str_replace(',', '.', trim($rate));
        if (!preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D', $rate)) throw new InvalidArgumentException('Tourpreis bitte als gültigen Eurobetrag mit höchstens zwei Nachkommastellen eingeben.');
        [$whole, $fraction] = array_pad(explode('.', $rate, 2), 2, '');
        return (int)$whole * 100 + (int)str_pad($fraction, 2, '0');
    }

    private static function date(string $value): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new DateTimeZone('Europe/Vienna'));
        if (!$date || $date->format('Y-m-d\TH:i') !== $value) throw new InvalidArgumentException('Tourbeginn und Tourende bitte als gültiges Datum mit Uhrzeit angeben.');
        return $date;
    }

    /** Null total means a tariff without a booked duration, never a flat-rate price. */
    public static function quote(array $tour): array
    {
        $cents = self::rateCents((string)$tour['rate']);
        $unit = (string)$tour['unit'];
        if (!isset(self::UNITS[$unit])) throw new InvalidArgumentException('Ungültige Tour-Abrechnungseinheit.');
        $startRaw = (string)($tour['start_at'] ?? '');
        $endRaw = (string)($tour['end_at'] ?? '');
        if ($startRaw === '' && $endRaw === '') return ['units'=>null, 'total_cents'=>null, 'rate_cents'=>$cents];
        $start = self::date($startRaw);
        $end = self::date($endRaw);
        if ($end <= $start) throw new InvalidArgumentException('Das Tourende muss nach dem Tourbeginn liegen.');
        if ($unit === 'day') {
            // A tour ending exactly at midnight does not occupy the following day.
            $lastDay = $end->modify('-1 second')->setTime(0, 0);
            $units = (int)$start->setTime(0, 0)->diff($lastDay)->days + 1;
        } else {
            $seconds = $end->getTimestamp() - $start->getTimestamp();
            $interval = $unit === 'half_hour' ? 1800 : 3600;
            $units = intdiv($seconds + $interval - 1, $interval);
        }
        return ['units'=>$units, 'total_cents'=>$units * $cents, 'rate_cents'=>$cents];
    }
}
