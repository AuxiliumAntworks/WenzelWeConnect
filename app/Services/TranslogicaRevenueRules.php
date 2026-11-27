<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Rechenregeln des Translogica-Umsatzimports (eine Stelle für alle Regeln; ohne Datenbankzugriff).
 *
 * Nutzerentscheidungen 20.11.2026 (_docs/translogica-umsatz-konzept.md):
 * - Volumen = Auftragswert (Order.PriceOrderTotalEUR), Kunde = Auftraggeber, Monat = erstes Ladedatum.
 * - Stornierte Aufträge zählen nicht.
 * - Kosten = Sendungskosten der Typen 0/2/3 auf einer Tour derselben Firma (Regel des TL-Entwicklers), DB = Volumen − Kosten.
 * - Verrechneter Betrag = Belegbeträge mit Vorzeichen der Belegart (+1/2/3/6/14, −4/5/15, 13 zählt nicht).
 * - Dieselzuschlag (vorläufig, Variante a) = berechnete Preispositionen der Kategorie „Treibstoffzuschlag“.
 * - Tour-km bei mehreren Aufträgen je Tour: Anteil nach den km der Sendungen (Fallback: Anzahl Sendungen).
 * - Gewicht, Menge, Lademeter, Sendungs-km aus Einzel- und Hauptsendungen (Typ 0/1), Teilsendungen nicht doppelt.
 */
final class TranslogicaRevenueRules
{
    public const DIESEL_CATEGORY_ID = '9AECCE81-799D-41C8-AEE9-42D634CA6B0B';
    private const DOCUMENT_SIGN = [1 => 1, 2 => 1, 3 => 1, 6 => 1, 14 => 1, 4 => -1, 5 => -1, 15 => -1];
    private const DOCUMENT_LABEL = [1 => 'Einzelrechnung', 2 => 'Sammelrechnung', 3 => 'Manuelle Rechnung', 4 => 'Gutschrift', 5 => 'Storno Rechnung',
        6 => 'Storno Gutschrift', 13 => 'Gutschriftsanforderung', 14 => 'Gutschriftseingang', 15 => 'Storno Gutschriftseingang'];

    public static function documentLabel(int $type): string
    {
        return self::DOCUMENT_LABEL[$type] ?? 'Belegart '.$type;
    }

    public static function documentSign(int $type): int
    {
        return self::DOCUMENT_SIGN[$type] ?? 0;
    }

    /**
     * @param array<string,mixed> $order
     * @param list<array<string,mixed>> $sendings Sendungen dieses Auftrags
     * @param array<string,array<string,mixed>> $tours tour_id => Tour
     * @param list<array<string,mixed>> $prices
     * @param list<array<string,mixed>> $documents
     * @return array<string,mixed>
     */
    public static function derive(array $order, array $sendings, array $tours, array $prices, array $documents): array
    {
        $company = strtoupper((string)($order['cfg_company_id'] ?? ''));
        $value = round((float)($order['order_value_eur'] ?? 0), 4);
        $costs = 0.0;
        foreach ($sendings as $s) {
            $tour = $tours[strtoupper((string)($s['tour_id'] ?? ''))] ?? null;
            if (in_array((int)$s['sending_type'], [0, 2, 3], true) && $tour !== null && strtoupper((string)($tour['cfg_company_id'] ?? '')) === $company) {
                $costs += (float)$s['cost_eur'];
            }
        }
        $costs = round($costs, 4);

        $base = array_values(array_filter($sendings, static fn(array $s): bool => in_array((int)$s['sending_type'], [0, 1], true)));
        if ($base === []) {
            $base = $sendings;
        }
        $weight = 0.0; $ldm = 0.0; $kmSendings = 0; $units = [];
        foreach ($base as $s) {
            $weight += (float)$s['weight_kg'];
            $ldm += (float)$s['loading_meter'];
            $kmSendings += (int)$s['km_toll'] + (int)$s['km_free'];
            $unit = trim((string)($s['unit'] ?? ''));
            if ((float)$s['quantity'] != 0.0 || $unit !== '') {
                $units[$unit] = ($units[$unit] ?? 0.0) + (float)$s['quantity'];
            }
        }

        // Tour-km anteilig nach Sendungs-km (Nutzerentscheidung 20.11.2026).
        $byTour = [];
        foreach ($sendings as $s) {
            $tid = strtoupper((string)($s['tour_id'] ?? ''));
            if ($tid === '' || !isset($tours[$tid])) {
                continue;
            }
            $byTour[$tid]['km'] = ($byTour[$tid]['km'] ?? 0) + (int)$s['km_toll'] + (int)$s['km_free'];
            $byTour[$tid]['count'] = ($byTour[$tid]['count'] ?? 0) + 1;
        }
        $kmFull = 0.0; $kmEmpty = 0.0; $kmTotal = 0.0;
        foreach ($byTour as $tid => $part) {
            $tour = $tours[$tid];
            $tourKm = (int)$tour['sending_km'];
            $tourCount = (int)$tour['sending_count'];
            $share = $tourKm > 0 ? $part['km'] / $tourKm : ($tourCount > 0 ? $part['count'] / $tourCount : 1.0);
            $share = max(0.0, min(1.0, $share));
            $kmFull += (int)$tour['km_full'] * $share;
            $kmEmpty += (int)$tour['km_empty'] * $share;
            $kmTotal += (int)$tour['km_total'] * $share;
        }

        $relationSource = $base !== [] ? $base : $sendings;
        $first = null; $last = null;
        foreach ($relationSource as $s) {
            if ($first === null || self::seq($s['seq_loading'] ?? null, PHP_INT_MAX) < self::seq($first['seq_loading'] ?? null, PHP_INT_MAX)) {
                $first = $s;
            }
            if ($last === null || self::seq($s['seq_unloading'] ?? null, -1) > self::seq($last['seq_unloading'] ?? null, -1)) {
                $last = $s;
            }
        }

        $diesel = 0.0;
        foreach ($prices as $p) {
            if (strtoupper((string)$p['category_id']) === self::DIESEL_CATEGORY_ID) {
                $diesel += (float)$p['amount_eur'];
            }
        }
        $diesel = round($diesel, 4);

        $invoiced = 0.0; $docs = [];
        usort($documents, static fn(array $a, array $b): int => [(string)$a['document_date'], (string)$a['document_no']] <=> [(string)$b['document_date'], (string)$b['document_no']]);
        foreach ($documents as $d) {
            $type = (int)$d['document_type'];
            $signed = self::documentSign($type) * (float)$d['amount_eur'];
            $invoiced += $signed;
            $docs[] = trim((string)$d['document_no']).' ('.(self::DOCUMENT_LABEL[$type] ?? 'Belegart '.$type).', '
                .self::date((string)$d['document_date']).', '.self::money(self::documentSign($type) === 0 ? (float)$d['amount_eur'] : $signed).')';
        }
        $invoiced = round($invoiced, 4);

        $loading = (string)($order['first_loading_at'] ?? '');
        $period = $loading !== '' ? substr($loading, 0, 7).'-01' : null;
        $canceled = (int)($order['is_canceled'] ?? 0) === 1;
        $billing = trim((string)($order['billing_customer_no'] ?? ''));
        $unitText = [];
        foreach ($units as $unit => $qty) {
            $unitText[] = self::number($qty, 2).($unit !== '' ? ' '.$unit : '');
        }

        $raw = [
            'Auftragsnummer' => (string)$order['order_no'],
            'Auftraggeber' => trim((string)($order['customer_name'] ?? '')),
            'TL-Kundennummer' => (string)($order['customer_no'] ?? ''),
        ];
        if ($billing !== '' && $billing !== (string)($order['customer_no'] ?? '')) {
            $raw['TL-Nr. Rechnungsempfänger'] = $billing;
        }
        $raw += [
            'Auftragsdatum' => self::date((string)($order['order_date'] ?? '')),
            'Erstes Ladedatum' => self::date($loading),
            '1. Ladeort' => self::place($first, 'loading'),
            'Letzter Entladeort' => self::place($last, 'unloading'),
            'Sendungen' => (string)count($base),
            'Menge' => implode(', ', $unitText),
            'Gewicht kg' => self::number($weight, 0),
            'Lademeter' => self::number($ldm, 2),
            'Last-km Sendungen' => self::number((float)$kmSendings, 0),
            'Last-km Tour (anteilig)' => self::number($kmFull, 0),
            'Leer-km Tour (anteilig)' => self::number($kmEmpty, 0),
            'Gesamt-km Tour (anteilig)' => self::number($kmTotal, 0),
            'Auftragswert' => self::money($value),
            'Kosten' => self::money($costs),
            'Dieselzuschlag' => self::money($diesel),
            'Verrechnet' => self::money($invoiced),
            'Belege' => $docs === [] ? '—' : implode('; ', $docs),
            'Abgerechnet' => (int)($order['is_cleared'] ?? 0) === 1 ? 'ja' : 'nein',
            'Team' => (string)($order['team'] ?? ''),
            'Disponent' => (string)($order['dispatcher'] ?? ''),
        ];

        return [
            'counts' => !$canceled && $period !== null,
            'period_month' => $period,
            'service_date' => $loading !== '' ? substr($loading, 0, 10) : null,
            'revenue' => $value,
            'costs' => $costs,
            'contribution_margin' => round($value - $costs, 4),
            'diesel' => $diesel,
            'invoiced' => $invoiced,
            'weight_kg' => round($weight, 3),
            'km_full' => round($kmFull, 1),
            'km_empty' => round($kmEmpty, 1),
            'km_total' => round($kmTotal, 1),
            'raw' => $raw,
        ];
    }

    private static function seq(mixed $value, int $default): int
    {
        return $value === null || $value === '' ? $default : (int)$value;
    }

    /** @param array<string,mixed>|null $s */
    private static function place(?array $s, string $prefix): string
    {
        if ($s === null) {
            return '';
        }
        $country = trim((string)($s[$prefix.'_country'] ?? ''));
        $zip = trim((string)($s[$prefix.'_zip'] ?? ''));
        $city = trim((string)($s[$prefix.'_city'] ?? ''));
        $code = trim($country.($country !== '' && $zip !== '' ? '-' : '').$zip);
        return trim($code.' '.$city);
    }

    private static function date(string $value): string
    {
        $value = substr(trim($value), 0, 10);
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) === 1 ? $m[3].'.'.$m[2].'.'.$m[1] : '';
    }

    private static function number(float $value, int $decimals): string
    {
        return number_format($value, $decimals, ',', '.');
    }

    private static function money(float $value): string
    {
        return number_format($value, 2, ',', '.').' €';
    }
}
