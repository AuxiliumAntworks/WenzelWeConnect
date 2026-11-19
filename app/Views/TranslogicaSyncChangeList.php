<?php

declare(strict_types=1);

namespace App\Views;

use App\Services\TranslogicaSyncComparison;

/**
 * Geplante Änderungen einer Testlauf-Zeile nach Aktion gruppiert (Nutzerauftrag 19.11.2026, Darstellung freigegeben):
 * „Wird angelegt“ (neues Unternehmen), „Wird geändert“ (vorhandener Wert wird ersetzt), „Wird ergänzt“ (bisher leer),
 * „Ansprechpartner“ und „Niederlassungen“ mit Aktion. Hinweise (VIES, Regel, Zahlung) rendert die View darunter.
 */
final class TranslogicaSyncChangeList
{
    /**
     * @param array<string,mixed> $payload Testlauf-Payload einer Zeile
     * @return array{create:?array{name:string,address:string},changed:list<array{label:string,old:string,new:string}>,added:list<array{label:string,new:string}>,contacts:list<string>,branches:list<string>}
     */
    public static function groups(array $payload, string $tlNo, callable $country): array
    {
        $labels = TranslogicaSyncComparison::FIELD_LABELS;
        $groups = ['create' => null, 'changed' => [], 'added' => [], 'contacts' => [], 'branches' => []];
        $main = $payload['main'] ?? null;
        if (empty($payload['wc_customer']) && is_array($main)) {
            $groups['create'] = ['name' => (string)($payload['name'] ?? ''), 'address' => self::address($main, $country)];
            $matchCode = '';
            foreach ((array)($payload['details']['tl'] ?? []) as $address) {
                if (($address['role'] ?? '') === 'main') { $matchCode = (string)($address['match_code'] ?? ''); break; }
            }
            foreach ([['TL-Nummer', $tlNo], ['UID', (string)($payload['uid'] ?? '')], ['Match-Code', $matchCode]] as [$label, $value]) {
                if ($value !== '') $groups['added'][] = ['label' => $label, 'new' => $value];
            }
            if (($payload['payment']['review'] ?? '') === '' && isset($payload['payment']['days'])) {
                $groups['added'][] = ['label' => $labels['payment_days'], 'new' => (string)$payload['payment']['days']];
            }
        }
        foreach ((array)($payload['differences'] ?? []) as $field => $diff) {
            $label = $labels[$field] ?? (string)$field;
            $old = (string)($diff['wc'] ?? '');
            $new = (string)($diff['tl'] ?? '');
            if ($old === '') {
                $groups['added'][] = ['label' => $label, 'new' => $new !== '' ? $new : '—'];
            } else {
                $groups['changed'][] = ['label' => $label, 'old' => $old, 'new' => $new !== '' ? $new : '—'];
            }
        }
        foreach ((array)($payload['missing_contacts'] ?? []) as $contact) {
            $name = trim((string)($contact['first_name'] ?? '').' '.(string)($contact['last_name'] ?? ''));
            $email = (string)($contact['email'] ?? '');
            $groups['contacts'][] = 'neu: '.($name !== '' ? $name : 'Funktionspostfach').($email !== '' ? ' · '.$email : '');
        }
        $updates = (int)($payload['contact_updates'] ?? 0);
        if ($updates > 0) {
            $groups['contacts'][] = $updates.' vorhandene'.($updates === 1 ? 'r wird' : ' werden').' ergänzt (Details in der Detailzeile)';
        }
        $promote = (string)($payload['plan']['promote_branch_name'] ?? '');
        if ($promote !== '') {
            $groups['branches'][] = 'wird Hauptadresse: '.$promote;
        }
        foreach ((array)($payload['branches'] ?? []) as $branch) {
            if (($branch['status'] ?? '') === 'same') continue;
            $role = (string)($branch['role'] ?? '');
            $suffix = $role === 'tl_main' ? 'TL-Hauptadresse'.(!empty($branch['wc_main']) ? ', bisherige Hauptadresse' : '')
                : (($role === 'wc_main' || !empty($branch['wc_main'])) ? 'bisherige Hauptadresse' : '');
            $text = (($branch['status'] ?? '') === 'new' ? 'neu' : 'ändern').($suffix !== '' ? ' ('.$suffix.')' : '').(!empty($branch['billing']) ? ' + Rechnungsadresse' : '')
                .': '.trim((string)($branch['tl']['name1'] ?? '').', '.self::address((array)($branch['tl'] ?? []), $country), ', ');
            foreach ((array)($branch['differences'] ?? []) as $field => $diff) {
                $text .= ' · '.($labels[$field] ?? $field).': '.((string)$diff['wc'] !== '' ? (string)$diff['wc'] : '—').' → '.((string)$diff['tl'] !== '' ? (string)$diff['tl'] : '—');
            }
            $groups['branches'][] = $text;
        }
        return $groups;
    }

    private static function address(array $address, callable $country): string
    {
        $place = trim((string)($address['zip'] ?? '').' '.(string)($address['city'] ?? ''));
        $code = (string)($address['country'] ?? $address['country_code'] ?? '');
        return implode(', ', array_filter([(string)($address['street'] ?? ''), $place, $code !== '' ? $country($code) : ''], static fn(string $v): bool => $v !== ''));
    }
}
