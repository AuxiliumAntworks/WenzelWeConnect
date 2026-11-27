<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Reine Planungs- und Vergleichslogik des Translogica-Testlaufs (keine Datenbank, kein Schreiben).
 *
 * Fachregeln laut Nutzerentscheidungen 16.–18.11.2026 (_docs/translogica-datenmodell.md):
 * - Je Firma (= Mandant) und TL-Kundennummer: Hauptadresse ist die für den FiBu-Export freigegebene Adresse,
 *   weitere seit 2022 verrechnete Adressen derselben Nummer sind Niederlassungen.
 * - Eine Hauptadresse ohne eigene Rechnung bleibt Hauptadresse, wenn Niederlassungen verrechnet wurden.
 * - Ohne eindeutig bestimmbare Hauptadresse: Prüffall.
 * - Zuordnung zu WeConnect zuerst über die TL-Nummer, dann über die UID, sonst neu.
 * - Zahlungsbedingungen: TL-Zahlenwerte vergleichen; Monatsende/Folgemonat/Netto-Monate und Titel-Zahlen-
 *   Widersprüche sind Prüffälle.
 * - Ansprechpartner: nur fehlende anzeigen (E-Mail, sonst Vor- und Nachname).
 */
final class TranslogicaSyncComparison
{
    public const CATEGORIES = [
        'new' => 'Neu',
        'vies' => 'VIES abweichend',
        'change' => 'Ändern',
        // Regelfälle „Schreibweise VIES + Auffüllen“ als eigene Rubrik (Nutzerentscheidung 19.11.2026).
        'rule' => 'Unstrittig',
        'same' => 'Unverändert',
        'review' => 'Prüffall',
    ];

    public const FIELD_LABELS = [
        'name' => 'Name',
        'name_addition' => 'Name 2',
        'street' => 'Straße',
        'zip' => 'PLZ',
        'city' => 'Ort',
        'country_code' => 'Land',
        'uid' => 'UID',
        'private' => 'Kundenart',
        'payment_days' => 'Zahlungsziel (Tage netto)',
        'discount' => 'Skonto',
        'tl_no' => 'TL-Nummer',
        'match_code' => 'Match-Code',
    ];

    /** Kennung der Regel „Schreibweise VIES + Auffüllen“ (Nutzerentscheidungen 19.11.2026, Beispiel TL 210414). */
    public const RULE_SPELLING_FILL = 'spelling_fill';

    /**
     * Gruppiert die Translogica-Adressen je Mandant und TL-Nummer und bestimmt Haupt-/Niederlassungsadressen.
     *
     * @param list<array<string,mixed>> $addresses Zeilen aus TranslogicaSyncSource::addresses()
     * @param list<array<string,mixed>> $contacts  Zeilen aus TranslogicaSyncSource::contacts()
     * @param array<string,int> $companyTenants   CfgCompanyID (Großbuchstaben) => tenant_id
     * @return list<array<string,mixed>>
     */
    public static function plan(array $addresses, array $contacts, array $companyTenants): array
    {
        $contactsByAddress = [];
        foreach ($contacts as $contact) {
            // Zusatzfelder (Anrede, Titel, Sprache, Privattelefon, Zuständigkeiten) laut Nutzerentscheidung 19.11.2026.
            $contactsByAddress[self::guid((string)$contact['address_id'])][] = TranslogicaContactFill::fromSource($contact);
        }
        $groups = [];
        foreach ($addresses as $row) {
            $company = self::guid((string)$row['cfg_company_id']);
            if (!isset($companyTenants[$company])) {
                continue;
            }
            $tenant = $companyTenants[$company];
            $number = self::text($row['tl_no'] ?? '');
            $groups[$tenant."\0".$number]['tenant_id'] = $tenant;
            $groups[$tenant."\0".$number]['tl_no'] = $number;
            $groups[$tenant."\0".$number]['members'][] = self::address($row, $contactsByAddress);
        }
        $planned = [];
        foreach ($groups as $group) {
            $members = $group['members'];
            $billed = array_values(array_filter($members, static fn(array $a): bool => $a['invoices'] > 0));
            if ($billed === []) {
                continue;
            }
            $unbilled = array_values(array_filter($members, static fn(array $a): bool => $a['invoices'] === 0));
            $openBilled = array_values(array_filter($billed, static fn(array $a): bool => !$a['fibu_locked']));
            $openUnbilled = array_values(array_filter($unbilled, static fn(array $a): bool => !$a['fibu_locked']));
            $main = null;
            $mainNote = '';
            if (count($openBilled) === 1) {
                $main = $openBilled[0];
            } elseif ($openBilled === [] && count($openUnbilled) === 1) {
                $main = $openUnbilled[0];
                $mainNote = 'Hauptadresse ohne Rechnung seit 01.01.2022; Niederlassungen verrechnet.';
            } elseif ($openBilled === [] && count($billed) === 1 && $openUnbilled === []) {
                $main = $billed[0];
                $mainNote = 'FiBu-Export gesperrt; keine andere Adresse dieser TL-Nummer freigegeben.';
            }
            $branches = array_values(array_filter($billed, static fn(array $a): bool => $main === null || $a['address_id'] !== $main['address_id']));
            usort($branches, static fn(array $a, array $b): int => strcmp(self::sortKey($a['name1']), self::sortKey($b['name1'])));
            $planned[] = [
                'tenant_id' => $group['tenant_id'],
                'tl_no' => $group['tl_no'],
                'main' => $main,
                'main_note' => $mainNote,
                'branches' => $branches,
                // Nicht übernommene TL-Adressen derselben Nummer (ohne Rechnung, nicht Hauptadresse) – nur für die Detailansicht.
                'others' => array_values(array_filter($unbilled, static fn(array $a): bool => $main === null || $a['address_id'] !== $main['address_id'])),
                'unclear_main' => $main === null,
            ];
        }
        return $planned;
    }

    /**
     * Vergleicht geplante Gruppen mit dem WeConnect-Stand.
     *
     * @param list<array<string,mixed>> $groups Ergebnis von plan()
     * @param array<string,mixed> $wc Ergebnis von TranslogicaSyncWeConnectData::load()
     * @return list<array<string,mixed>> Ergebniszeilen (tenant_id, tl_no, category, match_type, customer_id, sort_name, search_text, payload)
     */
    public static function compare(array $groups, array $wc): array
    {
        $wc += ['vies' => [], 'vies_pending' => [], 'vies_thresholds' => null, 'decisions' => []];
        // Index für den Dubletten-Verdacht bei neuen Unternehmen (einmal je Lauf, Nutzerentscheidung 19.11.2026).
        $wc['similar_index'] ??= self::similarIndex($wc['customers'] ?? []);
        $uidByNumber = [];
        foreach ($groups as $group) {
            foreach (array_merge($group['main'] ? [$group['main']] : [], $group['branches']) as $address) {
                if ($address['uid'] !== '') {
                    $uidByNumber[$group['tl_no']][$address['uid']][$group['tenant_id']] = true;
                }
            }
        }
        // Neue Unternehmen (ohne WeConnect-Treffer) je Mandant und UID bündeln: mehrere TL-Nummern derselben UID
        // ergeben ein Unternehmen (Entscheidung Nr. 23/26).
        $clusters = [];
        foreach ($groups as $index => $group) {
            $uid = (string)(($group['main'] ?? $group['branches'][0])['uid'] ?? '');
            if ($uid !== '' && self::match($group, $wc)['customer_id'] === null) {
                $clusters[$group['tenant_id']."\0".$uid][] = $index;
            }
        }
        $clusterOf = [];
        foreach ($clusters as $indexes) {
            $members = array_map(static fn(int $i): array => $groups[$i], $indexes);
            foreach ($indexes as $i) $clusterOf[$i] = $members;
        }
        $rows = [];
        foreach ($groups as $index => $group) {
            $rows[] = self::compareGroup($group, $wc, $uidByNumber[$group['tl_no']] ?? [], $clusterOf[$index] ?? [$group]);
        }
        return $rows;
    }

    /** UIDs, die für den Abgleich eine VIES-Prüfung brauchen und noch keine haben. @param list<array<string,mixed>> $rows */
    public static function viesPendingUids(array $rows): array
    {
        $uids = [];
        foreach ($rows as $row) {
            if (($row['payload']['vies']['status'] ?? '') === 'pending' && ($row['payload']['uid'] ?? '') !== '') {
                $uids[(string)$row['payload']['uid']] = true;
            }
        }
        return array_keys($uids);
    }

    /** Zuordnung zu WeConnect: TL-Nummer, dann UID. @return array{match_type:string,customer_ids:list<int>,customer_id:?int} */
    private static function match(array $group, array $wc): array
    {
        $reference = $group['main'] ?? $group['branches'][0];
        $uid = (string)$reference['uid'];
        $matchType = 'none';
        // „Zuordnen“ je Mandant und TL-Nummer (Import, Nutzerentscheidung 19.11.2026) hat Vorrang vor TL-Nummer und UID.
        $assigned = (int)($wc['decisions'][(int)$group['tenant_id']][(string)$group['tl_no']]['customer_id'] ?? 0);
        if ($assigned > 0 && ($wc['decisions'][(int)$group['tenant_id']][(string)$group['tl_no']]['decision'] ?? '') === 'assign' && isset($wc['customers'][$assigned])) {
            return ['match_type' => 'assigned', 'customer_ids' => [$assigned], 'customer_id' => $assigned];
        }
        // Mit TL-Nummern je Mandant (Migration 527): Nummer UND Mandant; sonst wie bisher über die Nummer.
        $customerIds = !empty($wc['tenant_scoped'])
            ? ($wc['by_tl_no_tenant'][(int)$group['tenant_id']][self::numberKey((string)$group['tl_no'])] ?? [])
            : ($wc['by_tl_no'][self::numberKey((string)$group['tl_no'])] ?? []);
        if ($customerIds !== []) {
            $matchType = 'tl_no';
        } elseif ($uid !== '') {
            $customerIds = $wc['by_uid'][$uid] ?? [];
            if ($customerIds !== []) $matchType = 'uid';
        }
        $customerIds = array_values(array_unique(array_map('intval', $customerIds)));
        $customerId = count($customerIds) === 1 ? $customerIds[0] : null;
        if ($customerId !== null && !isset($wc['customers'][$customerId])) {
            return ['match_type' => 'none', 'customer_ids' => [], 'customer_id' => null];
        }
        return ['match_type' => $matchType, 'customer_ids' => $customerIds, 'customer_id' => $customerId];
    }

    /**
     * @param array<string,array<int,bool>> $numberUids
     * @param list<array<string,mixed>> $cluster Gruppen desselben Mandanten mit derselben UID ohne WeConnect-Treffer (inkl. dieser)
     */
    private static function compareGroup(array $group, array $wc, array $numberUids, array $cluster): array
    {
        $tenant = (int)$group['tenant_id'];
        $number = (string)$group['tl_no'];
        $reference = $group['main'] ?? $group['branches'][0];
        $reasons = [];
        if ($group['unclear_main']) {
            $reasons[] = 'Keine eindeutige Hauptadresse (FiBu-Export bei keiner oder mehreren Adressen freigegeben).';
        }
        $groupUids = [];
        foreach (array_merge($group['main'] ? [$group['main']] : [], $group['branches']) as $address) {
            if ($address['uid'] !== '') $groupUids[$address['uid']] = true;
        }
        if (count($groupUids) > 1) {
            $reasons[] = 'Mehrere UIDs unter derselben TL-Nummer: '.implode(', ', array_keys($groupUids)).'.';
        }
        if (count($numberUids) > 1) {
            $reasons[] = 'Dieselbe TL-Nummer hat bei anderen Firmen eine andere UID.';
        }
        $uid = (string)$reference['uid'];
        if ($uid === '' && !$reference['private'] && $reference['eu']) {
            $reasons[] = 'UID fehlt (EU-Land, keine Privatperson).';
        }
        $match = self::match($group, $wc);
        $matchType = $match['match_type'];
        $customerIds = $match['customer_ids'];
        if (count($customerIds) > 1) {
            $reasons[] = ($matchType === 'tl_no' ? 'TL-Nummer' : 'UID').' ist in WeConnect mehreren Unternehmen zugeordnet (IDs '.implode(', ', $customerIds).').';
        }
        $customerId = $match['customer_id'];
        $customer = $customerId !== null ? $wc['customers'][$customerId] : null;
        $vies = self::viesInfo($uid, $wc);
        $plan = self::planMain($group, $customer, $vies, $customer === null ? $cluster : [$group], $wc['vies_thresholds']);
        if ($plan['reason'] !== '') $reasons[] = $plan['reason'];
        // Neue Unternehmen (Nutzerentscheidungen 19.11.2026): laut VIES ungültige UID und Dubletten-Verdacht sind Prüffälle.
        $similar = [];
        if ($customer === null) {
            if (($vies['status'] ?? '') === 'invalid') {
                $reasons[] = 'UID laut VIES ungültig.';
            }
            $similar = self::similarCustomers($group['main'] ?? $reference, $wc);
            if ($similar !== []) {
                $reasons[] = 'Dubletten-Verdacht: ähnliches Unternehmen in WeConnect mit anderer UID.';
            }
        }
        // Rechnungsadresse auch an der Hauptadresse, wenn sie die FiBu-freigegebene TL-Adresse ist (Nutzer 19.11.2026).
        $plan['main_billing'] = $plan['tl_role'] === 'main' && $group['main'] !== null && !$group['main']['fibu_locked'];
        $differences = [];
        $branchRows = [];
        $missingContacts = [];
        if ($customer !== null) {
            if ($matchType === 'uid' || $matchType === 'assigned') {
                $known = !empty($wc['tenant_scoped']) ? ($wc['tl_no_by_customer_tenant'][$tenant][$customerId] ?? []) : ($wc['tl_no_by_customer'][$customerId] ?? []);
                if ($known !== []) {
                    $reasons[] = 'Unternehmen hat in WeConnect eine andere TL-Nummer ('.implode(', ', $known).').';
                }
                $differences['tl_no'] = ['wc' => implode(', ', $known), 'tl' => $number];
            }
            // Abweichende UID (auch: TL ohne UID) kommt in die Prüfliste, der Import ändert die UID nie (Nutzer 20.11.2026).
            if ($customer['uid'] !== '' && $customer['uid'] !== $uid) {
                $reasons[] = 'UID in WeConnect ('.$customer['uid'].') weicht ab'.($uid === '' ? ' (Translogica ohne UID)' : '').'.';
            }
            $wcBranches = $wc['branches'][$customerId] ?? [];
            // WeConnect-Niederlassung an der VIES-Adresse wird Hauptadresse (Nutzerentscheidung 19.11.2026, Bsp. TL 209367):
            // ihre Zuordnungen gehen an die Hauptadresse, der Niederlassungsdatensatz entfällt (beim späteren Import).
            if ($plan['wc_main_to_branch'] && ($vies['status'] ?? '') === 'ok') {
                $promoted = self::promotedBranch($wcBranches, $vies['fields'], $wc['vies_thresholds']);
                if ($promoted !== null) {
                    $plan['promote_branch_id'] = (int)$promoted['id'];
                    $plan['promote_branch_name'] = trim((string)$promoted['name'].', '.(string)$promoted['zip'].' '.(string)$promoted['city'], ', ');
                    $plan['target'] = TranslogicaViesMatch::target($promoted, $vies['fields']);
                }
            }
            if ($group['main'] !== null) {
                $differences += self::nameDifferences($customer, $group['main']);
                $differences += self::matchCodeDifference($customer, $group['main']);
                if ($plan['target'] !== null) {
                    $differences += self::fieldDifferences($customer, $plan['target']);
                }
                if ($customer['uid'] !== $uid) $differences['uid'] = ['wc' => $customer['uid'], 'tl' => $uid];
                if ($customer['private'] !== $reference['private']) {
                    $differences['private'] = ['wc' => $customer['private'] ? 'Privatperson' : 'Firma', 'tl' => $reference['private'] ? 'Privatperson' : 'Firma'];
                }
            }
            $branchRows = self::compareBranches($group['branches'], $wcBranches, $wc['branch_by_tl_address'] ?? []);
            $promotedId = (int)($plan['promote_branch_id'] ?? 0);
            if ($promotedId > 0) {
                // TL-Niederlassung an der übernommenen Niederlassung: Sie ist die neue Hauptadresse, keine eigene Niederlassung.
                foreach ($branchRows as $i => $branchRow) {
                    if ((int)($branchRow['wc_address_id'] ?? 0) === $promotedId) {
                        $branchRows[$i]['status'] = 'same';
                        $branchRows[$i]['differences'] = [];
                        $branchRows[$i]['role'] = 'promoted';
                    }
                }
                $wcBranches = array_values(array_filter($wcBranches, static fn(array $b): bool => (int)$b['id'] !== $promotedId));
            }
            if ($plan['wc_main_to_branch']) {
                $wcMainRow = self::extraBranch(['name1' => $customer['name'], 'name2' => $customer['name_addition'], 'street' => $customer['street'], 'zip' => $customer['zip'], 'city' => $customer['city'], 'country' => $customer['country_code'], 'address_id' => '', 'invoices' => 0, 'last_invoice' => ''], $wcBranches, 'wc_main', false);
            }
            $missingContacts = self::missingContacts($group, $wc['contacts'][$customerId] ?? []);
        } else {
            foreach ($group['branches'] as $branch) {
                $branchRows[] = ['status' => 'new', 'tl' => self::addressView($branch), 'differences' => []];
            }
            $wcBranches = [];
            $missingContacts = self::missingContacts($group, []);
        }
        if ($plan['tl_role'] === 'branch' && $group['main'] !== null) {
            $branchRows[] = self::extraBranch($group['main'], $wcBranches, 'tl_main', $plan['tl_billing']);
        }
        if (isset($wcMainRow)) {
            // Bisherige WeConnect-Hauptadresse an derselben Adresse wie eine neue TL-Niederlassung bzw. die TL-Hauptadresse →
            // nur eine Niederlassung, mit der TL-Adresse verknüpft (Nutzerentscheidung 19.11.2026, Bsp. TL 209367).
            $merged = false;
            if ($wcMainRow['status'] === 'new') {
                foreach ($branchRows as $i => $branchRow) {
                    if ($branchRow['status'] === 'new' && self::sameAddress($branchRow['tl'], $customer)) {
                        $branchRows[$i]['wc_main'] = true;
                        $merged = true;
                        break;
                    }
                }
            }
            if (!$merged) $branchRows[] = $wcMainRow;
        }
        // Zahlungsbedingungen je Mandant.
        $payment = self::payment($reference);
        if ($payment['review'] !== '') $reasons[] = $payment['review'];
        if ($customer !== null) {
            $current = $wc['payments'][$tenant][$customerId] ?? ['days' => null, 'tiers' => []];
            $wcDays = $current['days'] === null ? '' : (string)$current['days'];
            if ($payment['review'] === '' && $wcDays !== (string)$payment['days']) {
                $differences['payment_days'] = ['wc' => $wcDays, 'tl' => (string)$payment['days']];
            }
            $wcTiers = self::tiersText($current['tiers']);
            if ($payment['review'] === '' && $wcTiers !== self::tiersText($payment['tiers'])) {
                $differences['discount'] = ['wc' => $wcTiers, 'tl' => self::tiersText($payment['tiers'])];
            }
        }
        $branchChanges = count(array_filter($branchRows, static fn(array $b): bool => $b['status'] !== 'same'));
        $details = self::details($group, $wc, $tenant, $customerIds, $customer !== null ? $customerId : null);
        // Auffüllen vorhandener Kontakte (Nutzerentscheidung 19.11.2026): Ergänzungen oder Notiz-Abweichungen zählen als Änderung.
        $contactUpdates = 0;
        if ($customer !== null) {
            foreach (self::contactPairs($details['tl'], $wc['contacts'][$customerId] ?? []) as $pair) {
                if ($pair['status'] === 'both' && ($pair['plan']['fill'] !== [] || $pair['plan']['differences'] !== [])) $contactUpdates++;
            }
        }
        // Kategorie ohne Prüfgründe: Grundlage für „Freigeben“ (Import nach Plan trotz Prüfgrund, Nutzer 19.11.2026).
        $baseCategory = $plan['vies_deviation'] ? 'vies' : ($customer === null ? 'new'
            : (($differences !== [] || $branchChanges > 0 || $missingContacts !== [] || $contactUpdates > 0) ? 'change' : 'same'));
        if ($reasons !== []) {
            $category = 'review';
        } elseif ($plan['vies_deviation']) {
            $category = 'vies';
        } elseif ($customer === null) {
            $category = 'new';
        } elseif ($differences !== [] || $branchChanges > 0 || $missingContacts !== [] || $contactUpdates > 0) {
            $category = 'change';
        } else {
            $category = 'same';
        }
        // Regel „Schreibweise VIES + Auffüllen“ (Nutzerentscheidungen 19.11.2026): beim späteren Import ohne Prüfung.
        // Ansprechpartner-Abweichungen, die nur als Notiz festgehalten werden, gehören dazu (Nutzer 19.11.2026).
        $plan['rule'] = $category === 'change' && $customer !== null && ($vies['status'] ?? '') === 'ok'
            && $plan['tl_role'] === 'main' && !$plan['wc_main_to_branch']
            && self::onlySpellingAndFill($differences, $branchRows) ? self::RULE_SPELLING_FILL : '';
        if ($plan['rule'] === self::RULE_SPELLING_FILL) {
            $category = 'rule';
        }
        if ($baseCategory === 'change' && $customer !== null && ($vies['status'] ?? '') === 'ok' && $plan['tl_role'] === 'main' && !$plan['wc_main_to_branch']
            && self::onlySpellingAndFill($differences, $branchRows)) {
            $baseCategory = 'rule';
        }
        $name = (string)($group['main']['name1'] ?? $reference['name1']);
        // VIES-Felder und -Name bleiben für die VIES-Spalte der Detailzeile im Ergebnis (Nutzerauftrag 19.11.2026).
        $viesView = $vies;
        if ($vies['status'] === 'ok' && $group['main'] !== null) {
            $viesView['score_tl'] = TranslogicaViesMatch::score($group['main'], $vies['fields']);
            if ($customer !== null) $viesView['score_wc'] = TranslogicaViesMatch::score($customer, $vies['fields']);
            $viesView['spelling'] = $plan['spelling'];
        }
        $uidGroup = [];
        if ($customer === null && count($cluster) > 1) {
            foreach ($cluster as $member) {
                if ((string)$member['tl_no'] !== $number) $uidGroup[] = (string)$member['tl_no'];
            }
            sort($uidGroup);
        }
        return [
            'tenant_id' => $tenant,
            'tl_no' => $number,
            'category' => $category,
            'match_type' => $matchType,
            'customer_id' => $customerId,
            'sort_name' => mb_substr(self::sortKey($name), 0, 190),
            'search_text' => mb_substr(mb_strtolower(implode(' ', array_filter([$name, $number, $uid, $reference['city'], (string)($customer['name'] ?? '')])), 'UTF-8'), 0, 1000),
            'payload' => [
                'name' => $name,
                'main' => $group['main'] ? self::addressView($group['main']) : null,
                'main_note' => $group['main_note'],
                'wc_customer' => $customer ? ['id' => $customerId, 'name' => $customer['name'], 'city' => $customer['city'], 'country_code' => $customer['country_code']] : null,
                'uid' => $uid,
                'private' => $reference['private'],
                'payment' => $payment,
                'differences' => $differences,
                'branches' => $branchRows,
                'missing_contacts' => $missingContacts,
                'contact_updates' => $contactUpdates,
                'reasons' => $reasons,
                'vies' => $viesView,
                'plan' => array_intersect_key($plan, array_flip(['main_source', 'tl_role', 'tl_billing', 'main_billing', 'wc_main_to_branch', 'main_tl_no', 'rule', 'promote_branch_id', 'promote_branch_name', 'target'])),
                // Import (Nutzerentscheidungen 19.11.2026): Kategorie ohne Prüfgründe und gespeicherte Entscheidung je Datensatz.
                'base_category' => $baseCategory,
                'decision' => $wc['decisions'][$tenant][$number] ?? null,
                'uid_group' => $uidGroup,
                'similar' => $similar,
                'details' => $details,
            ],
        ];
    }

    /**
     * VIES-Stand einer UID: ok (Adresse zerlegt), pending (noch keine Prüfung), unparsed (Adresse nicht zerlegbar),
     * invalid (UID laut VIES ungültig), no_address (VIES ohne Adresse), none (kein VIES-Adressland bzw. keine UID).
     */
    private static function viesInfo(string $uid, array $wc): array
    {
        if ($uid === '' || !TranslogicaViesMatch::addressExpected($uid)) {
            return ['status' => 'none'];
        }
        $result = $wc['vies'][$uid] ?? null;
        if ($result === null) {
            return ['status' => 'pending'];
        }
        $base = ['checked_at' => (string)$result['checked_at'], 'name' => TranslogicaSyncComparison::text($result['name'] ?? '')];
        if (!$result['valid']) {
            return ['status' => 'invalid'] + $base;
        }
        if ($result['address'] === '') {
            return ['status' => 'no_address'] + $base;
        }
        $parsed = TranslogicaViesMatch::parse($result['address'], $uid);
        if (!$parsed['ok']) {
            return ['status' => 'unparsed', 'address' => str_replace("\n", ', ', $result['address'])] + $base;
        }
        return ['status' => 'ok', 'address' => TranslogicaViesMatch::line($parsed['fields']), 'fields' => $parsed['fields']] + $base;
    }

    /**
     * Rolle der Hauptadresse (Entscheidungen Nr. 21–27):
     * - VIES liefert eine Adresse: Sie ist maßgeblich. TL-Adresse ≠ VIES → TL-Adresse wird Niederlassung (+ Rechnungsadresse
     *   bei FiBu-Freigabe); bisherige WeConnect-Hauptadresse ≠ VIES → wird Niederlassung.
     * - Ohne VIES-Adresse: Bestandskunde gleicher Ort → Hauptadresse nach TL; anderer Ort → Sitz bleibt, TL-Adresse wird
     *   Niederlassung (+ Rechnungsadresse). Neues Unternehmen: TL-Hauptadresse; bei mehreren TL-Nummern derselben UID die
     *   FiBu-freigegebene Adresse mit den meisten Rechnungen, sonst „Abgleich offen“.
     * - VIES ausstehend: vorläufig nach TL (Entscheidung Nr. 26.1).
     *
     * - Schwellwerte (TranslogicaViesThresholds): Übereinstimmung im Prüfbereich → Prüffall.
     *
     * @param list<array<string,mixed>> $cluster
     * @param array{same:int,review:int}|null $thresholds
     */
    private static function planMain(array $group, ?array $customer, array $vies, array $cluster, ?array $thresholds): array
    {
        $plan = ['main_source' => 'unclear', 'target' => null, 'tl_role' => null, 'tl_billing' => false, 'wc_main_to_branch' => false,
            'main_tl_no' => '', 'reason' => '', 'vies_deviation' => false, 'spelling' => ''];
        $tlMain = $group['main'];
        if ($tlMain === null) {
            return $plan;
        }
        $tlFields = ['street' => $tlMain['street'], 'zip' => $tlMain['zip'], 'city' => $tlMain['city'], 'country_code' => $tlMain['country']];
        $billing = !$tlMain['fibu_locked'];
        if ($vies['status'] === 'ok') {
            $viesFields = $vies['fields'];
            $plan['spelling'] = TranslogicaViesMatch::caseOnly($tlFields, $viesFields) ? 'tl' : 'vies';
            $plan['target'] = $plan['spelling'] === 'tl' ? $tlFields : $viesFields;
            $tlZone = TranslogicaViesMatch::classify($tlFields, $viesFields, $thresholds);
            $tlSame = $tlZone === 'same';
            if ($tlZone === 'review') {
                $plan['reason'] = 'TL-Adresse weicht leicht von VIES ab (Übereinstimmung '.TranslogicaViesMatch::score($tlFields, $viesFields).' %, Prüfbereich der Schwellwerte).';
            }
            if ($customer !== null) {
                $wcZone = TranslogicaViesMatch::classify($customer, $viesFields, $thresholds);
                $wcSame = $wcZone === 'same';
                // Bestehendes Unternehmen an der VIES-Adresse: feldweise Zieladresse (nur Groß-/Kleinschreibung anders →
                // WeConnect-Wert bleibt, italienische Provinz am VIES-Ort wird nicht übernommen; Nutzerentscheidungen 19.11.2026).
                if ($wcSame) $plan['target'] = TranslogicaViesMatch::target($customer, $viesFields);
                if ($wcZone === 'review') {
                    $plan['reason'] = trim($plan['reason'].' WeConnect-Hauptadresse weicht leicht von VIES ab (Übereinstimmung '.TranslogicaViesMatch::score($customer, $viesFields).' %, Prüfbereich der Schwellwerte).');
                }
                $plan['main_source'] = $wcSame ? 'wc' : 'vies';
                $plan['wc_main_to_branch'] = !$wcSame;
                $plan['tl_role'] = $tlSame ? 'main' : 'branch';
                $plan['tl_billing'] = !$tlSame && $billing;
                $plan['vies_deviation'] = !$tlSame || !$wcSame;
                return $plan;
            }
            // Neues Unternehmen: Hauptadresse ist die TL-Adresse, die VIES entspricht (bei mehreren die mit den meisten
            // Rechnungen), sonst die VIES-Adresse.
            $equal = array_values(array_filter($cluster, static fn(array $g): bool => $g['main'] !== null
                && TranslogicaViesMatch::same(['street' => $g['main']['street'], 'zip' => $g['main']['zip'], 'city' => $g['main']['city']], $viesFields, $thresholds)));
            usort($equal, static fn(array $a, array $b): int => [$b['main']['invoices'], (string)$a['tl_no']] <=> [$a['main']['invoices'], (string)$b['tl_no']]);
            if ($equal !== [] && (string)$equal[0]['tl_no'] === (string)$group['tl_no']) {
                $plan['main_source'] = 'tl';
                $plan['tl_role'] = 'main';
                return $plan;
            }
            $plan['main_source'] = $equal !== [] ? 'cluster' : 'vies';
            $plan['main_tl_no'] = $equal !== [] ? (string)$equal[0]['tl_no'] : '';
            $plan['tl_role'] = 'branch';
            $plan['tl_billing'] = $billing;
            $plan['vies_deviation'] = $equal === [];
            if ($equal !== []) $plan['target'] = null;
            return $plan;
        }
        $provisional = in_array($vies['status'], ['pending', 'unparsed'], true);
        if ($customer !== null) {
            if (TranslogicaViesMatch::samePlace($customer, $tlFields)) {
                $plan['main_source'] = 'tl';
                $plan['target'] = $tlFields;
                $plan['tl_role'] = 'main';
            } else {
                $plan['main_source'] = 'wc';
                $plan['tl_role'] = 'branch';
                $plan['tl_billing'] = $billing;
            }
            return $plan;
        }
        if (count($cluster) <= 1) {
            $plan['main_source'] = $provisional ? 'tl_provisional' : 'tl';
            $plan['tl_role'] = 'main';
            return $plan;
        }
        $candidates = array_values(array_filter($cluster, static fn(array $g): bool => $g['main'] !== null && !$g['main']['fibu_locked']));
        usort($candidates, static fn(array $a, array $b): int => $b['main']['invoices'] <=> $a['main']['invoices']);
        $unique = $candidates !== [] && (count($candidates) === 1 || $candidates[0]['main']['invoices'] > $candidates[1]['main']['invoices']);
        if (!$unique) {
            $numbers = array_map(static fn(array $g): string => (string)$g['tl_no'], $cluster);
            sort($numbers);
            $plan['reason'] = 'Abgleich offen: keine eindeutige Hauptadresse unter derselben UID (TL-Nr. '.implode(', ', $numbers).').';
            return $plan;
        }
        if ((string)$candidates[0]['tl_no'] === (string)$group['tl_no']) {
            $plan['main_source'] = $provisional ? 'tl_provisional' : 'tl';
            $plan['tl_role'] = 'main';
            return $plan;
        }
        $plan['main_source'] = 'cluster';
        $plan['main_tl_no'] = (string)$candidates[0]['tl_no'];
        $plan['tl_role'] = 'branch';
        $plan['tl_billing'] = $billing;
        return $plan;
    }

    /**
     * WeConnect-Niederlassung an der VIES-Adresse (Einstufung „gleich“, bei mehreren die mit dem höchsten Ähnlichkeitswert).
     *
     * @param list<array<string,mixed>> $wcBranches
     * @param array{same:int,review:int}|null $thresholds
     */
    private static function promotedBranch(array $wcBranches, array $viesFields, ?array $thresholds): ?array
    {
        $best = null;
        $bestScore = -1;
        foreach ($wcBranches as $branch) {
            if (TranslogicaViesMatch::classify($branch, $viesFields, $thresholds) !== 'same') continue;
            $score = TranslogicaViesMatch::score($branch, $viesFields);
            if ($score > $bestScore) { $best = $branch; $bestScore = $score; }
        }
        return $best;
    }

    /** Gleiche Adresse (Straße per Schreibvergleich, gleicher Ort, gleiches Land, falls beide gesetzt). */
    private static function sameAddress(array $tl, array $wc): bool
    {
        $tlCountry = strtoupper((string)($tl['country'] ?? $tl['country_code'] ?? ''));
        $wcCountry = strtoupper((string)($wc['country_code'] ?? $wc['country'] ?? ''));
        return (string)($tl['street'] ?? '') !== '' && TranslogicaViesMatch::keysEqual((string)$tl['street'], (string)($wc['street'] ?? ''))
            && TranslogicaViesMatch::samePlace($tl, $wc) && ($tlCountry === '' || $wcCountry === '' || $tlCountry === $wcCountry);
    }

    /** Zusätzliche Niederlassung (TL-Hauptadresse bzw. bisherige WeConnect-Hauptadresse), abgeglichen mit vorhandenen Niederlassungen. */
    private static function extraBranch(array $address, array $wcBranches, string $role, bool $billing): array
    {
        foreach ($wcBranches as $wcBranch) {
            if ($address['street'] !== '' && TranslogicaViesMatch::keysEqual((string)$wcBranch['street'], (string)$address['street']) && TranslogicaViesMatch::samePlace($wcBranch, $address)) {
                return ['status' => 'same', 'tl' => self::addressView($address), 'wc_address_id' => (int)$wcBranch['id'], 'differences' => [], 'role' => $role, 'billing' => $billing];
            }
        }
        return ['status' => 'new', 'tl' => self::addressView($address), 'differences' => [], 'role' => $role, 'billing' => $billing];
    }

    /** @param list<array<string,mixed>> $branches @param list<array<string,mixed>> $wcBranches */
    private static function compareBranches(array $branches, array $wcBranches, array $branchByTlAddress): array
    {
        $byId = [];
        foreach ($wcBranches as $wcBranch) $byId[(int)$wcBranch['id']] = $wcBranch;
        $rows = [];
        foreach ($branches as $branch) {
            $match = null;
            $linkedId = $branchByTlAddress[$branch['address_id']] ?? null;
            if ($linkedId !== null && isset($byId[$linkedId])) {
                $match = $byId[$linkedId];
            } else {
                foreach ($wcBranches as $wcBranch) {
                    if (self::sortKey($wcBranch['street']) === self::sortKey($branch['street']) && $wcBranch['zip'] === $branch['zip'] && $branch['street'] !== '') {
                        $match = $wcBranch;
                        break;
                    }
                }
            }
            if ($match === null) {
                $rows[] = ['status' => 'new', 'tl' => self::addressView($branch), 'differences' => []];
                continue;
            }
            $differences = self::addressDifferences($match, $branch);
            $rows[] = ['status' => $differences === [] ? 'same' : 'change', 'tl' => self::addressView($branch), 'wc_address_id' => (int)$match['id'], 'differences' => $differences];
        }
        return $rows;
    }

    private static function addressDifferences(array $wc, array $tl): array
    {
        return self::nameDifferences($wc, $tl) + self::fieldDifferences($wc, ['street' => $tl['street'], 'zip' => $tl['zip'], 'city' => $tl['city'], 'country_code' => $tl['country']])
            + self::matchCodeDifference($wc, $tl);
    }

    /**
     * Matchcode je Adresse (Nutzerauftrag 19.11.2026): Translogica ist führend, der Abgleich übernimmt jede Änderung.
     * Nur verglichen, wenn WeConnect das Feld kennt (Migration 525), sonst keine Abweichung.
     */
    private static function matchCodeDifference(array $wc, array $tl): array
    {
        if (!array_key_exists('match_code', $wc)) {
            return [];
        }
        $current = (string)$wc['match_code'];
        $source = (string)($tl['match_code'] ?? '');
        return $current !== $source ? ['match_code' => ['wc' => $current, 'tl' => $source]] : [];
    }

    /**
     * Nur Schreibweise und Auffüllen (Regel „Schreibweise VIES + Auffüllen“, Nutzerentscheidungen 19.11.2026):
     * Adressfelder unterscheiden sich nur in der Schreibweise (TranslogicaViesMatch::keysEqual), alle übrigen Abweichungen
     * füllen leere WeConnect-Felder; der Matchcode folgt immer Translogica. Niederlassungen bleiben unverändert (höchstens
     * Matchcode). Überschreibungen (z. B. Name, Zahlungsziel, Kundenart) und neue Niederlassungen fallen nicht unter die Regel;
     * Ansprechpartner-Abweichungen mit Notiz gehören dazu, ebenso Firmenname und Zahlungsziel/Skonto aus Translogica.
     *
     * @param array<string,array{wc:string,tl:string}> $differences
     * @param list<array<string,mixed>> $branchRows
     */
    public static function onlySpellingAndFill(array $differences, array $branchRows): bool
    {
        foreach ($differences as $field => $diff) {
            // Matchcode, Firmenname und Zahlungsziel/Skonto folgen Translogica (Nutzerentscheidungen 19.11.2026).
            if (in_array($field, ['match_code', 'name', 'payment_days', 'discount'], true) || (string)$diff['wc'] === '') {
                continue;
            }
            if (!in_array($field, ['street', 'zip', 'city'], true) || !TranslogicaViesMatch::keysEqual((string)$diff['wc'], (string)$diff['tl'])) {
                return false;
            }
        }
        foreach ($branchRows as $branch) {
            $status = (string)($branch['status'] ?? '');
            if ($status === 'same') continue;
            if ($status !== 'change' || array_diff(array_keys((array)($branch['differences'] ?? [])), ['match_code']) !== []) {
                return false;
            }
        }
        return true;
    }

    private static function nameDifferences(array $wc, array $tl): array
    {
        $differences = [];
        foreach (['name' => [$wc['name'], $tl['name1']], 'name_addition' => [$wc['name_addition'], $tl['name2']]] as $field => [$current, $source]) {
            if ((string)$current !== (string)$source) {
                $differences[$field] = ['wc' => (string)$current, 'tl' => (string)$source];
            }
        }
        return $differences;
    }

    /** @param array{street:string,zip:string,city:string,country_code:string} $target */
    private static function fieldDifferences(array $wc, array $target): array
    {
        $differences = [];
        foreach (['street', 'zip', 'city', 'country_code'] as $field) {
            if ((string)($wc[$field] ?? '') !== (string)($target[$field] ?? '')) {
                $differences[$field] = ['wc' => (string)($wc[$field] ?? ''), 'tl' => (string)($target[$field] ?? '')];
            }
        }
        return $differences;
    }

    /** @param list<array<string,mixed>> $wcContacts */
    private static function missingContacts(array $group, array $wcContacts): array
    {
        $emails = [];
        $names = [];
        foreach ($wcContacts as $contact) {
            if ($contact['email'] !== '') $emails[mb_strtolower($contact['email'], 'UTF-8')] = true;
            $names[self::sortKey($contact['first_name'].' '.$contact['last_name'])] = true;
        }
        $missing = [];
        $seen = [];
        foreach (array_merge($group['main'] ? [$group['main']] : [], $group['branches']) as $address) {
            foreach ($address['contacts'] as $contact) {
                $email = mb_strtolower($contact['email'], 'UTF-8');
                $name = self::sortKey($contact['first_name'].' '.$contact['last_name']);
                if ($name === '' && $email === '') continue;
                $key = $email !== '' ? 'e:'.$email : 'n:'.$name;
                if (isset($seen[$key])) continue;
                $seen[$key] = true;
                if (($email !== '' && isset($emails[$email])) || ($email === '' && isset($names[$name]))) continue;
                $missing[] = $contact + ['address' => $group['main'] !== null && $address['address_id'] === $group['main']['address_id'] ? 'main' : $address['name1']];
            }
        }
        return $missing;
    }

    /** @return array{days:int,tiers:list<array{days:int,percent:string}>,title:string,review:string} */
    public static function payment(array $address): array
    {
        $title = (string)$address['pay_title'];
        $days = $address['pay_immediately'] ? 0 : (int)$address['pay_net_days'];
        $tiers = [];
        foreach ([[$address['pay_d1_days'], $address['pay_d1_rate']], [$address['pay_d2_days'], $address['pay_d2_rate']]] as [$tierDays, $rate]) {
            if ((float)$rate > 0) {
                $tiers[] = ['days' => (int)$tierDays, 'percent' => self::percent((float)$rate)];
            }
        }
        $review = '';
        if ($title === '') {
            $review = 'Keine Zahlungsbedingung in Translogica.';
        } elseif ($address['pay_end_of_month'] || (int)$address['pay_net_months'] > 0 || (int)$address['pay_days_after_month'] > 0) {
            $review = 'Zahlungsbedingung „'.$title.'“ (Monatsende/Folgemonat) ist in WeConnect nicht abbildbar.';
        } elseif (!self::titleMatches($title, $days, $tiers)) {
            $review = 'Titel der Zahlungsbedingung „'.$title.'“ passt nicht zu den Werten ('.$days.' Tage netto'.($tiers ? ', Skonto '.self::tiersText($tiers) : '').').';
        }
        return ['days' => $days, 'tiers' => $tiers, 'title' => $title, 'review' => $review];
    }

    /** Prüft, ob die im Titel genannten Zahlen zu den gespeicherten Werten passen. */
    public static function titleMatches(string $title, int $days, array $tiers): bool
    {
        $normalized = str_replace(',', '.', mb_strtolower($title, 'UTF-8'));
        preg_match_all('/(\d+(?:\.\d+)?)\s*%/u', $normalized, $percentMatches);
        $titlePercents = array_map(static fn(string $p): string => self::percent((float)$p), $percentMatches[1]);
        $valuePercents = array_map(static fn(array $t): string => $t['percent'], $tiers);
        sort($titlePercents);
        sort($valuePercents);
        if ($titlePercents !== $valuePercents) {
            return false;
        }
        $withoutPercents = preg_replace('/\d+(?:\.\d+)?\s*%/u', ' ', $normalized) ?? $normalized;
        preg_match_all('/(\d+)\s*tag/u', $withoutPercents, $dayMatches);
        $titleDays = array_map('intval', $dayMatches[1]);
        $valueDays = array_merge([$days], array_map(static fn(array $t): int => $t['days'], $tiers));
        foreach ($titleDays as $titleDay) {
            if (!in_array($titleDay, $valueDays, true)) return false;
        }
        if ($titleDays !== [] && !in_array($days, $titleDays, true)) {
            return false;
        }
        if ($titleDays === [] && $days > 0 && !preg_match('/\b'.$days.'\b/u', $withoutPercents)) {
            return str_contains($normalized, 'sofort') || str_contains($normalized, 'erhalt') ? $days <= 5 : false;
        }
        return true;
    }

    public static function tiersText(array $tiers): string
    {
        return implode('; ', array_map(static fn(array $t): string => (int)$t['days'].' Tage '.self::percent((float)$t['percent']).' %', $tiers));
    }

    private static function percent(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', ''), '0'), ',');
    }

    private static function address(array $row, array $contactsByAddress): array
    {
        $id = self::guid((string)$row['address_id']);
        return [
            'address_id' => $id,
            'match_code' => self::text($row['match_code'] ?? ''),
            'name1' => self::text($row['name1'] ?? ''),
            'name2' => self::text($row['name2'] ?? ''),
            'street' => self::text($row['street'] ?? ''),
            'zip' => self::text($row['zip'] ?? ''),
            'city' => self::text($row['city'] ?? ''),
            'country' => strtoupper(self::text($row['country'] ?? '')),
            'eu' => (int)($row['eu'] ?? 0) === 1,
            'uid' => self::uid((string)($row['uid'] ?? '')),
            'private' => (int)($row['allocation_type'] ?? 0) === 2,
            // Kundenart für den Import (AccountAllocationType: 0 Firma, 1 Intercompany, 2 Privatperson; Nutzer 19.11.2026).
            'allocation' => (int)($row['allocation_type'] ?? 0),
            'fibu_locked' => (int)($row['fibu_locked'] ?? 0) === 1,
            'invoices' => (int)($row['invoices'] ?? 0),
            'last_invoice' => self::text($row['last_invoice'] ?? ''),
            'pay_title' => self::text($row['pay_title'] ?? ''),
            'pay_net_days' => (int)($row['pay_net_days'] ?? 0),
            'pay_net_months' => (int)($row['pay_net_months'] ?? 0),
            'pay_end_of_month' => (int)($row['pay_end_of_month'] ?? 0) === 1,
            'pay_days_after_month' => (int)($row['pay_days_after_month'] ?? 0),
            'pay_d1_days' => (int)($row['pay_d1_days'] ?? 0),
            'pay_d1_rate' => (float)($row['pay_d1_rate'] ?? 0),
            'pay_d2_days' => (int)($row['pay_d2_days'] ?? 0),
            'pay_d2_rate' => (float)($row['pay_d2_rate'] ?? 0),
            'pay_immediately' => (int)($row['pay_immediately'] ?? 0) === 1,
            'contacts' => $contactsByAddress[$id] ?? [],
        ];
    }

    /**
     * Vollständige Daten für die aufklappbare Detailzeile (Nutzerauftrag 19.11.2026): alle gelesenen TL-Adressen der Nummer
     * mit Ansprechpartnern und Zahlungsfeldern sowie der aktuelle WeConnect-Stand des zugeordneten Unternehmens.
     *
     * @param list<int> $customerIds
     */
    private static function details(array $group, array $wc, int $tenant, array $customerIds, ?int $customerId): array
    {
        $tl = [];
        if ($group['main'] !== null) $tl[] = ['role' => 'main'] + $group['main'];
        foreach ($group['branches'] as $branch) $tl[] = ['role' => 'branch'] + $branch;
        foreach (($group['others'] ?? []) as $other) $tl[] = ['role' => 'other'] + $other;
        // Zugeordnete WeConnect-Niederlassung je TL-Adresse für die Niederlassung des Ansprechpartners (19.11.2026).
        foreach ($tl as $index => $entry) {
            $branchId = $entry['role'] === 'main' ? null : ($wc['branch_by_tl_address'][(string)$entry['address_id']] ?? null);
            if ($branchId !== null) $tl[$index]['wc_branch_id'] = (int)$branchId;
        }
        $candidates = [];
        foreach ($customerIds as $id) {
            if (isset($wc['customers'][$id])) $candidates[] = ['id' => (int)$id, 'name' => (string)$wc['customers'][$id]['name']];
        }
        $customer = null;
        if ($customerId !== null && isset($wc['customers'][$customerId])) {
            $payment = $wc['payments'][$tenant][$customerId] ?? null;
            $customer = ['id' => $customerId] + $wc['customers'][$customerId] + [
                'tl_numbers' => array_values(!empty($wc['tenant_scoped']) ? ($wc['tl_no_by_customer_tenant'][$tenant][$customerId] ?? []) : ($wc['tl_no_by_customer'][$customerId] ?? [])),
                'payment_days' => $payment === null || $payment['days'] === null ? '' : (string)$payment['days'],
                'discount' => self::tiersText($payment['tiers'] ?? []),
                'branches' => $wc['branches'][$customerId] ?? [],
                'contacts' => $wc['contacts'][$customerId] ?? [],
            ];
        }
        return ['tl' => $tl, 'wc' => $customer, 'wc_candidates' => count($candidates) > 1 ? $candidates : []];
    }

    /**
     * Adresspaare für die feldweise Gegenüberstellung in der Detailzeile (Nutzerauftrag 19.11.2026):
     * TL-Hauptadresse ↔ WeConnect-Unternehmen, TL-Niederlassungen/weitere Adressen ↔ WeConnect-Niederlassungen
     * (über die TL-Adress-Verknüpfung, sonst Straße + PLZ wie im Testlauf), übrige WeConnect-Niederlassungen allein.
     *
     * @param list<array<string,mixed>> $tlAddresses payload.details.tl (role main/branch/other)
     * @return list<array{kind:string,role:string,status:string,tl:?array,wc:?array}>
     */
    public static function addressPairs(array $tlAddresses, ?array $wcCustomer): array
    {
        $pairs = [];
        $main = null;
        foreach ($tlAddresses as $address) {
            if (($address['role'] ?? '') === 'main') { $main = $address; break; }
        }
        if ($main !== null || $wcCustomer !== null) {
            $pairs[] = ['kind' => 'main', 'role' => 'main', 'status' => $main !== null && $wcCustomer !== null ? 'both' : ($main !== null ? 'tl_only' : 'wc_only'), 'tl' => $main, 'wc' => $wcCustomer];
        }
        $wcBranches = [];
        foreach ((array)($wcCustomer['branches'] ?? []) as $branch) $wcBranches[(int)$branch['id']] = $branch;
        $used = [];
        foreach ($tlAddresses as $address) {
            if (($address['role'] ?? '') === 'main') continue;
            $match = null;
            $linked = isset($address['wc_branch_id']) ? (int)$address['wc_branch_id'] : null;
            if ($linked !== null && isset($wcBranches[$linked]) && !isset($used[$linked])) {
                $match = $linked;
            } elseif ((string)($address['street'] ?? '') !== '') {
                foreach ($wcBranches as $id => $branch) {
                    if (!isset($used[$id]) && self::sortKey((string)$branch['street']) === self::sortKey((string)$address['street']) && (string)$branch['zip'] === (string)($address['zip'] ?? '')) { $match = $id; break; }
                }
            }
            if ($match !== null) $used[$match] = true;
            $pairs[] = ['kind' => 'branch', 'role' => (string)($address['role'] ?? 'branch'), 'status' => $match !== null ? 'both' : 'tl_only', 'tl' => $address, 'wc' => $match !== null ? $wcBranches[$match] : null];
        }
        foreach ($wcBranches as $id => $branch) {
            if (!isset($used[$id])) $pairs[] = ['kind' => 'branch', 'role' => 'branch', 'status' => 'wc_only', 'tl' => null, 'wc' => $branch];
        }
        return $pairs;
    }

    /**
     * Feldzeilen eines Adresspaars: gemeinsame Felder in derselben Zeile (abweichend markiert), danach Felder, die es nur
     * in einem System gibt. Abweichung nur, wenn beide Seiten vorhanden sind.
     *
     * Mit $vies (payload.vies) erhält die Hauptadresse eine VIES-Spalte (Nutzerauftrag 19.11.2026): Liegt eine zerlegte
     * VIES-Adresse vor, ist VIES maßgeblich – markiert werden TL- bzw. WC-Werte, die von VIES abweichen (Vergleich über
     * TranslogicaViesMatch::keysEqual, also ohne Groß-/Kleinschreibung, Akzente und „Straße/Str.“). Sonst bleibt die Markierung TL ↔ WC.
     *
     * @return list<array{label:string,tl:string,wc:string,vies:?string,different:bool,tl_diff:bool,wc_diff:bool}>
     */
    /**
     * Länder, die Translogica als EU-Land führt, WeConnect aber bewusst nicht (Nutzerentscheidung 19.11.2026:
     * San Marino ist kein EU-Mitglied, nur assoziiert). Die Abweichung ist bekannt und wird nicht markiert.
     */
    public const TL_EU_KNOWN_DEVIATIONS = ['SM'];

    /**
     * @param list<string>|null $euCountries EU-Länder aus der WeConnect-Länderzuordnung (CountryEuMembership::codes()).
     *        Ohne Angabe bleibt die WeConnect-Spalte der Zeile „EU-Land“ leer.
     */
    public static function fieldRows(array $pair, string $tlNo, ?array $vies = null, ?array $euCountries = null): array
    {
        $tl = $pair['tl'];
        $wc = $pair['wc'];
        $main = $pair['kind'] === 'main';
        $both = $tl !== null && $wc !== null;
        $country = static fn(string $code): string => $code === '' ? '' : CountryDisplayService::name($code);
        $rows = [];
        $add = static function (string $label, ?string $tlText, ?string $wcText, ?bool $different = null) use (&$rows, $both): void {
            $rows[] = ['label' => $label, 'tl' => (string)$tlText, 'wc' => (string)$wcText,
                'different' => $both && $tlText !== null && $wcText !== null && ($different ?? trim($tlText) !== trim($wcText))];
        };
        $tlField = static fn(string $key): ?string => $tl === null ? null : (string)($tl[$key] ?? '');
        $wcField = static fn(string $key): ?string => $wc === null ? null : (string)($wc[$key] ?? '');
        $add('Name', $tlField('name1'), $wcField('name'));
        $add('Name 2', $tlField('name2'), $wcField('name_addition'));
        $add('Straße', $tlField('street'), $wcField('street'));
        $add('PLZ', $tlField('zip'), $wcField('zip'));
        $add('Ort', $tlField('city'), $wcField('city'));
        $tlCountry = $tlField('country');
        $wcCountry = $wcField('country_code');
        $add('Land', $tlCountry === null ? null : $country($tlCountry), $wcCountry === null ? null : $country($wcCountry), $both ? strtoupper((string)$tlCountry) !== strtoupper((string)$wcCountry) : null);
        $hasFull = $tl !== null && array_key_exists('pay_title', $tl);
        if ($main) {
            $add('UID', $tl === null || !array_key_exists('uid', $tl) ? null : (string)$tl['uid'], $wcField('uid'));
            $add('Kundenart', $hasFull ? (!empty($tl['private']) ? 'Privatperson' : 'Firma') : null, $wc === null ? null : (!empty($wc['private']) ? 'Privatperson' : 'Firma'));
            $numbers = $wc === null ? null : array_map('strval', (array)($wc['tl_numbers'] ?? []));
            $add('TL-Nummer', $tl === null ? null : $tlNo, $numbers === null ? null : implode(', ', $numbers),
                $numbers === null ? null : !in_array(self::numberKey($tlNo), array_map([self::class, 'numberKey'], $numbers), true));
            $payment = $hasFull ? self::payment($tl) : null;
            $netText = null;
            if ($payment !== null) {
                $netText = !empty($tl['pay_immediately']) ? '0 (sofort zahlbar)' : (string)$payment['days'];
                if ((int)$tl['pay_net_months'] > 0) $netText .= ' + '.(int)$tl['pay_net_months'].' Monate';
            }
            $wcDays = $wcField('payment_days');
            $add('Zahlungsziel (Tage netto)', $netText, $wcDays, $payment !== null && $wcDays !== null
                ? ((string)$payment['days'] !== $wcDays || (int)$tl['pay_net_months'] > 0) : null);
            $add('Skonto', $payment === null ? null : self::tiersText($payment['tiers']), $wcField('discount'));
        } elseif ($tl !== null && array_key_exists('uid', $tl)) {
            $add('UID', (string)$tl['uid'], null);
        }
        // Matchcode je Adresse (Nutzerauftrag 19.11.2026): WeConnect-Spalte erst mit Migration 525 vorhanden.
        $wcMatchCode = $wc !== null && array_key_exists('match_code', $wc) ? (string)$wc['match_code'] : null;
        if (($tl !== null && $hasFull) || $wcMatchCode !== null) $add('Match-Code', $tl !== null && $hasFull ? (string)$tl['match_code'] : null, $wcMatchCode);
        // „EU-Land“ (Nutzerauftrag 19.11.2026): TL aus Country.IsCountryOfEU, WeConnect live aus der Länderzuordnung
        // (Tarifländer), bei Haupt- und Niederlassungen. Ohne WeConnect-Land keine Markierung.
        $wcEu = null;
        if ($wc !== null && $euCountries !== null) {
            $wcCode = strtoupper(trim((string)$wcCountry));
            $wcEu = $wcCode === '' ? '' : (in_array($wcCode, array_map('strtoupper', $euCountries), true) ? 'ja' : 'nein');
        }
        $tlEu = $hasFull ? (!empty($tl['eu']) ? 'ja' : 'nein') : null;
        if ($tlEu !== null || $wcEu !== null) {
            $knownDeviation = in_array(strtoupper((string)$tlCountry), self::TL_EU_KNOWN_DEVIATIONS, true)
                || in_array(strtoupper((string)$wcCountry), self::TL_EU_KNOWN_DEVIATIONS, true);
            $add('EU-Land', $tlEu, $wcEu, $tlEu !== null && $wcEu !== null ? ($wcEu !== '' && !$knownDeviation && $tlEu !== $wcEu) : null);
        }
        if ($tl !== null) {
            if ($hasFull) $add('FiBu-Export', !empty($tl['fibu_locked']) ? 'gesperrt' : 'freigegeben', null);
            $invoices = (int)($tl['invoices'] ?? 0);
            $last = (string)($tl['last_invoice'] ?? '');
            $lastTime = $last === '' ? false : strtotime($last);
            $add('Rechnungen seit 01.01.2022', $invoices.($invoices > 0 && $lastTime !== false ? ' · letzte am '.date('d.m.Y', $lastTime) : ''), null);
            if ($main && $hasFull) {
                $add('Zahlungsbedingung (Titel)', (string)$tl['pay_title'], null);
                $add('Monatsende', $tl['pay_end_of_month'] ? 'ja'.((int)$tl['pay_days_after_month'] > 0 ? ', + '.(int)$tl['pay_days_after_month'].' Tage' : '') : 'nein', null);
            }
            $add('TL-Adress-ID', (string)($tl['address_id'] ?? ''), null);
        }
        if ($wc !== null) $add('WeConnect-ID', null, (string)(int)($wc['id'] ?? 0));
        foreach ($rows as $i => $row) {
            $rows[$i] += ['vies' => null, 'tl_diff' => $row['different'], 'wc_diff' => $row['different']];
        }
        if (!$main || $vies === null) {
            return $rows;
        }
        return self::withVies($rows, $vies, $tl !== null, $wc !== null, $country);
    }

    /** VIES-Spalte der Hauptadresse ergänzen und Markierung bei vorhandener VIES-Adresse auf VIES beziehen. */
    private static function withVies(array $rows, array $vies, bool $hasTl, bool $hasWc, callable $country): array
    {
        $status = (string)($vies['status'] ?? 'none');
        $fields = $status === 'ok' && is_array($vies['fields'] ?? null) ? $vies['fields'] : null;
        $name = trim((string)($vies['name'] ?? ''));
        if ($name === '---') $name = '';
        $checked = (string)($vies['checked_at'] ?? '');
        $checkedTime = $checked === '' ? false : strtotime($checked);
        $uidText = ['ok' => 'gültig', 'no_address' => 'gültig (ohne Adresse)', 'unparsed' => 'gültig', 'invalid' => 'ungültig', 'pending' => 'Prüfung ausstehend'][$status] ?? '';
        $viesValue = [
            'Name' => $name,
            'Straße' => $fields !== null ? (string)$fields['street'] : '',
            'PLZ' => $fields !== null ? (string)$fields['zip'] : '',
            'Ort' => $fields !== null ? (string)$fields['city'] : '',
            'Land' => $fields !== null ? $country(strtoupper((string)$fields['country_code'])) : '',
            'UID' => $uidText,
        ];
        $key = static fn(string $label, string $value): string => match ($label) {
            'PLZ' => trim($value),
            'Land' => mb_strtolower(trim($value), 'UTF-8'),
            default => TranslogicaViesMatch::key($value),
        };
        foreach ($rows as $i => $row) {
            $label = $row['label'];
            $rows[$i]['vies'] = $viesValue[$label] ?? '';
            $reference = $viesValue[$label] ?? '';
            $byVies = ($fields !== null && in_array($label, ['Straße', 'PLZ', 'Ort', 'Land'], true)) || ($label === 'Name' && $name !== '' && $status !== 'invalid');
            if ($byVies) {
                // Akzent-Unterschiede sind keine Abweichung (Nutzer 19.11.2026): Name/Straße/Ort über keysEqual().
                $differs = static fn(string $text): bool => in_array($label, ['PLZ', 'Land'], true) ? $key($label, $text) !== $key($label, $reference) : !TranslogicaViesMatch::keysEqual($text, $reference);
                $rows[$i]['tl_diff'] = $hasTl && $differs($row['tl']);
                $rows[$i]['wc_diff'] = $hasWc && $differs($row['wc']);
                $rows[$i]['different'] = $rows[$i]['tl_diff'] || $rows[$i]['wc_diff'];
            } elseif ($label === 'UID' && $status === 'invalid') {
                $rows[$i]['tl_diff'] = $hasTl;
                $rows[$i]['different'] = true;
            }
        }
        $rows[] = ['label' => 'VIES-Prüfung', 'tl' => '', 'wc' => '', 'vies' => $checkedTime !== false ? date('d.m.Y H:i', $checkedTime) : '', 'different' => false, 'tl_diff' => false, 'wc_diff' => false];
        return $rows;
    }

    /**
     * Gegenüberstellung der Ansprechpartner für die Detailzeile (Nutzerauftrag 19.11.2026). Zuordnung wie bei den fehlenden
     * Kontakten: E-Mail (ohne Groß-/Kleinschreibung), ohne E-Mail Vor- und Nachname. TL-Kontakte aller Adressen der Nummer
     * werden je Person einmal geführt (Adressen gesammelt). Verglichen werden Name, E-Mail, Telefon und Mobil.
     *
     * @param list<array<string,mixed>> $tlAddresses payload.details.tl
     * @param list<array<string,mixed>> $wcContacts  payload.details.wc.contacts
     * @return list<array{status:string,tl:?array,wc:?array,addresses:list<string>,different:list<string>}>
     */
    public static function contactPairs(array $tlAddresses, array $wcContacts): array
    {
        $tl = [];
        foreach ($tlAddresses as $address) {
            $label = ($address['role'] ?? '') === 'main' ? 'Hauptadresse' : trim((string)($address['name1'] ?? '').', '.(string)($address['city'] ?? ''), ', ');
            $origin = ['wc_branch_id' => isset($address['wc_branch_id']) ? (int)$address['wc_branch_id'] : null, 'label' => $label];
            foreach ((array)($address['contacts'] ?? []) as $contact) {
                $key = self::contactKey($contact);
                if ($key === '') continue;
                if (!isset($tl[$key])) $tl[$key] = ['contact' => $contact, 'addresses' => [], 'origin' => $origin];
                if (!in_array($label, $tl[$key]['addresses'], true)) $tl[$key]['addresses'][] = $label;
            }
        }
        $wcByEmail = [];
        $wcByName = [];
        foreach ($wcContacts as $index => $contact) {
            $email = mb_strtolower((string)($contact['email'] ?? ''), 'UTF-8');
            if ($email !== '') $wcByEmail[$email][] = $index;
            $wcByName[self::sortKey(($contact['first_name'] ?? '').' '.($contact['last_name'] ?? ''))][] = $index;
        }
        $used = [];
        $pairs = [];
        foreach ($tl as $entry) {
            $contact = $entry['contact'];
            $email = mb_strtolower((string)($contact['email'] ?? ''), 'UTF-8');
            $candidates = $email !== '' ? ($wcByEmail[$email] ?? []) : ($wcByName[self::sortKey(($contact['first_name'] ?? '').' '.($contact['last_name'] ?? ''))] ?? []);
            $match = null;
            foreach ($candidates as $index) {
                if (!isset($used[$index])) { $match = $index; break; }
            }
            if ($match === null) {
                $pairs[] = ['status' => 'tl_only', 'tl' => $contact, 'wc' => null, 'addresses' => $entry['addresses'], 'different' => [], 'plan' => TranslogicaContactFill::plan($contact, null, $entry['origin'])];
                continue;
            }
            $used[$match] = true;
            $wc = $wcContacts[$match];
            $different = [];
            if (self::sortKey(($contact['first_name'] ?? '').' '.($contact['last_name'] ?? '')) !== self::sortKey(($wc['first_name'] ?? '').' '.($wc['last_name'] ?? ''))) $different[] = 'name';
            if (mb_strtolower((string)($contact['email'] ?? ''), 'UTF-8') !== mb_strtolower((string)($wc['email'] ?? ''), 'UTF-8')) $different[] = 'email';
            foreach (['phone', 'mobile'] as $field) {
                if (self::phoneKey((string)($contact[$field] ?? '')) !== self::phoneKey((string)($wc[$field] ?? ''))) $different[] = $field;
            }
            $pairs[] = ['status' => 'both', 'tl' => $contact, 'wc' => $wc, 'addresses' => $entry['addresses'], 'different' => $different, 'plan' => TranslogicaContactFill::plan($contact, $wc, $entry['origin'])];
        }
        foreach ($wcContacts as $index => $wc) {
            if (!isset($used[$index])) $pairs[] = ['status' => 'wc_only', 'tl' => null, 'wc' => $wc, 'addresses' => [], 'different' => [], 'plan' => ['fill' => [], 'differences' => [], 'not_international' => []]];
        }
        return $pairs;
    }

    private static function contactKey(array $contact): string
    {
        $email = mb_strtolower((string)($contact['email'] ?? ''), 'UTF-8');
        if ($email !== '') return 'e:'.$email;
        $name = self::sortKey(($contact['first_name'] ?? '').' '.($contact['last_name'] ?? ''));
        return $name === '' ? '' : 'n:'.$name;
    }

    /** Telefonnummern nur auf Ziffern und führendes „+“ vergleichen (Schreibweise/Leerzeichen sind keine Abweichung). */
    private static function phoneKey(string $value): string
    {
        $value = trim($value);
        return (str_starts_with($value, '+') ? '+' : '').preg_replace('/\D+/', '', $value);
    }

    private static function addressView(array $address): array
    {
        return array_intersect_key($address, array_flip(['address_id', 'name1', 'name2', 'street', 'zip', 'city', 'country', 'invoices', 'last_invoice']));
    }

    public static function uid(string $value): string
    {
        return strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', $value));
    }

    public static function guid(string $value): string
    {
        return strtoupper(trim($value, " {}\t\n\r"));
    }

    public static function numberKey(string $value): string
    {
        return strtoupper((string)preg_replace('/\s+/', '', $value));
    }

    /**
     * Index der WeConnect-Unternehmen nach Namensschlüssel (ohne Rechtsform) und nach Straße + PLZ.
     *
     * @param array<int,array<string,mixed>> $customers
     * @return array{name:array<string,list<int>>,address:array<string,list<int>>}
     */
    public static function similarIndex(array $customers): array
    {
        $index = ['name' => [], 'address' => []];
        foreach ($customers as $id => $customer) {
            $name = self::companyKey((string)($customer['name'] ?? ''));
            if ($name !== '') $index['name'][$name][] = (int)$id;
            $address = self::addressKey($customer);
            if ($address !== '') $index['address'][$address][] = (int)$id;
        }
        return $index;
    }

    /**
     * Ähnliche WeConnect-Unternehmen für ein neues Unternehmen: gleicher Name ohne Rechtsform oder gleiche Straße + PLZ.
     * Gleiche UID gibt es hier nicht (sonst wäre das Unternehmen über die UID zugeordnet). Höchstens 3 Treffer.
     *
     * @return list<array{id:int,name:string,uid:string,zip:string,city:string,match:string}>
     */
    private static function similarCustomers(array $address, array $wc): array
    {
        $index = $wc['similar_index'] ?? ['name' => [], 'address' => []];
        $found = [];
        $name = self::companyKey((string)($address['name1'] ?? ''));
        foreach ($name !== '' ? ($index['name'][$name] ?? []) : [] as $id) $found[$id]['name'] = true;
        $key = self::addressKey(['street' => $address['street'] ?? '', 'zip' => $address['zip'] ?? '']);
        foreach ($key !== '' ? ($index['address'][$key] ?? []) : [] as $id) $found[$id]['address'] = true;
        $result = [];
        foreach ($found as $id => $hits) {
            $customer = $wc['customers'][$id] ?? null;
            if ($customer === null) continue;
            $result[] = ['id' => (int)$id, 'name' => (string)$customer['name'], 'uid' => (string)($customer['uid'] ?? ''), 'zip' => (string)($customer['zip'] ?? ''), 'city' => (string)($customer['city'] ?? ''),
                'match' => isset($hits['name'], $hits['address']) ? 'gleicher Name und gleiche Adresse' : (isset($hits['name']) ? 'gleicher Name' : 'gleiche Adresse')];
            if (count($result) === 3) break;
        }
        return $result;
    }

    /** Namensschlüssel ohne Rechtsform, Akzente und Satzzeichen (z. B. „DSV Road GmbH“ = „DSV ROAD SRL“). */
    public static function companyKey(string $name): string
    {
        $value = mb_strtolower(TranslogicaViesMatch::fold(self::text($name)), 'UTF-8');
        $value = (string)preg_replace('/\b(gmbh|gesmbh|ges\.?\s?m\.?\s?b\.?\s?h\.?|gesellschaft\s+m\.?\s?b\.?\s?h\.?|mbh|ag|kg|og|co|se|srl|s\.r\.l\.|spa|s\.p\.a\.|sp\.?\s?z\s?o\.?\s?o\.?|s\.r\.o\.|d\.o\.o\.|bv|b\.v\.|nv|n\.v\.|sa|s\.a\.|sas|ltd|inc|e\.u\.|kft|und)\b/u', ' ', $value);
        $value = (string)preg_replace('/[^\p{L}\p{N}]/u', '', $value);
        return mb_strlen($value, 'UTF-8') >= 3 ? $value : '';
    }

    /** Adressschlüssel Straße (Schreibvergleich) + PLZ; leer, wenn eines fehlt. */
    private static function addressKey(array $address): string
    {
        $street = TranslogicaViesMatch::key((string)($address['street'] ?? ''));
        $zip = strtoupper((string)preg_replace('/\s+/', '', (string)($address['zip'] ?? '')));
        return $street !== '' && $zip !== '' ? $street.'|'.$zip : '';
    }

    public static function text(mixed $value): string
    {
        return trim((string)preg_replace('/\s+/u', ' ', (string)$value));
    }

    public static function sortKey(string $value): string
    {
        return mb_strtolower(self::text($value), 'UTF-8');
    }
}
