<?php

declare(strict_types=1);

use App\Core\Env;
use App\Core\Database;
use App\Core\Audit;
use App\Auth\Auth;
use App\Auth\Totp;
use App\Auth\WebAuthn;
use App\Admin\Layout;
use App\Admin\Ui;
use App\Admin\SuperadminDataDashboard;
use App\External\MssqlContacts;
use App\Services\Address0ImportAnalysisService;
use App\Services\MonthlyVatCheckService;
use App\Services\MssqlAddressJobService;
use App\Services\UserPreferenceService;
use App\Support\CountryNormalizer;
use App\Help\HelpService;

return static function (): void {
    require_login();
    if (!current_user_is_superadmin()) {
        http_response_code(403);
        page_start('Zugriff verweigert', 'Die MSSQL-Firmenkontrolle ist ausschließlich für Superadmins verfügbar.');
        echo '<div class="uk-alert-danger" uk-alert>Diese Funktion ist ausschließlich für Superadmins verfügbar.</div>';
        page_end(); exit;
    }
    page_start('MSSQL-Firmenkontrolle', 'Einzelne Unternehmen in MSSQL und WeConnect suchen und direkt gegenüberstellen.');
    $q = trim((string)($_GET['q'] ?? ''));
    echo '<div class="w-actionbar"><div><h2 class="w-card-title">MSSQL-Firmenkontrolle</h2><p class="w-card-subtitle">Rein lesender Vergleich für einzelne Firmen. Suche nach SN, TL, UID oder Firmenname.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/customers"><span uk-icon="database"></span> Unternehmen</a></div></div>';
    echo '<form method="get" class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom"><div class="uk-grid-small uk-flex-bottom" uk-grid><div class="uk-width-expand@m"><label for="customerDataCompareQuery">SN, TL, UID oder Firmenname</label><input id="customerDataCompareQuery" class="uk-input" type="search" name="q" value="'.e($q).'" placeholder="z. B. 4711, ATU12345678 oder Firmenname" autocomplete="off" autofocus></div><div class="uk-width-auto@m"><button class="uk-button w-primary"><span uk-icon="search"></span> Firma kontrollieren</button></div></div><div class="w-small w-muted uk-margin-small-top">Durchsucht SN-/TL-Kunden- und Adressnummern, UID und Firmenname in der MSSQL-Quelle sowie in WeConnect. Es werden keine Daten verändert.</div></form>';

    if ($q !== '') {
        try {
            $comparison = MssqlContacts::lookupCompanyComparison(Database::pdo(), $q, 25);
            $rows = $comparison['rows'] ?? [];
            echo '<div class="uk-alert-primary" uk-alert><strong>'.count($rows).' Treffer</strong> · MSSQL-Quelle: <code>'.e((string)($comparison['source_object'] ?? 'ADDRESS0')).'</code></div>';
            $statusLabels = [
                'matched'=>['Eindeutig zugeordnet','w-badge-active'],
                'ambiguous'=>['Mehrere WeConnect-Treffer','uk-label-warning'],
                'mssql_only'=>['Nur in MSSQL gefunden','w-badge-inactive'],
                'weconnect_only'=>['Nur in WeConnect gefunden','w-badge-inactive'],
            ];
            $externalValues = static function (array $customer, string $source, string $field): string {
                $values = [];
                foreach (($customer['external'][$source] ?? []) as $pair) {
                    $value = trim((string)($pair[$field] ?? ''));
                    if ($value === '') { continue; }
                    $label = trim((string)($pair['address_label'] ?? ''));
                    $values[$value.'|'.$label] = $value.($label !== '' ? ' · '.$label : '');
                }
                return implode("\n", array_values($values));
            };
            $address = static function (?array $row): string {
                if (!$row) { return ''; }
                return trim(implode(', ', array_filter([
                    trim((string)($row['street'] ?? '')),
                    trim(trim((string)($row['country'] ?? '')).' '.trim((string)($row['zip'] ?? ''))),
                    trim((string)($row['city'] ?? '')),
                ], static fn(string $value): bool => $value !== '')));
            };
            $comparableAddress = static function (?array $row) use ($address): string {
                if (!$row) { return ''; }
                $normalized = $row;
                $normalized['country'] = CountryNormalizer::normalize((string)($row['country'] ?? ''));
                return $address($normalized);
            };
            foreach ($rows as $index => $row) {
                [$statusLabel, $statusClass] = $statusLabels[(string)($row['status'] ?? '')] ?? ['Treffer','w-badge-inactive'];
                $source = is_array($row['mssql'] ?? null) ? $row['mssql'] : null;
                $targets = is_array($row['weconnect'] ?? null) ? $row['weconnect'] : [];
                echo '<section class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom"><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:8px"><div><h3 class="w-card-title uk-margin-remove">'.e((string)($source['name'] ?? ($targets[0]['name'] ?? ('Treffer '.($index + 1))))).'</h3>'.(!empty($row['match_method']) ? '<div class="w-small w-muted">Zuordnung über '.e((string)$row['match_method']).'</div>' : '').'</div><span class="uk-label '.e($statusClass).'">'.e($statusLabel).'</span></div>';
                if (!$targets) { $targets = [null]; }
                foreach ($targets as $targetIndex => $target) {
                    if (is_array($target) && count($targets) > 1) {
                        echo '<h4 class="uk-margin-top uk-margin-small-bottom">WeConnect-Kandidat '.($targetIndex + 1).': <a href="/admin/customers/show?id='.(int)$target['id'].'">'.e((string)$target['name']).'</a></h4>';
                    }
                    $targetName = is_array($target) ? trim((string)$target['name'].(((string)($target['legal_name'] ?? '') !== '' && (string)$target['legal_name'] !== (string)$target['name']) ? ' / '.(string)$target['legal_name'] : '')) : '';
                    $fields = [
                        ['Firmenname',(string)($source['name'] ?? ''),$targetName],
                        ['UID',(string)($source['uid'] ?? ''),(string)($target['uid'] ?? '')],
                        ['Adresse',$address($source),$address(is_array($target) ? $target : null),$comparableAddress($source),$comparableAddress(is_array($target) ? $target : null)],
                        ['SN-Kundennummer',(string)($source['sn_customer'] ?? ''),is_array($target) ? $externalValues($target,'shippingnet','customer_number') : ''],
                        ['SN-Adressnummer',(string)($source['sn_address'] ?? ''),is_array($target) ? $externalValues($target,'shippingnet','address_id') : ''],
                        ['TL-Kundennummer',(string)($source['tl_customer'] ?? ''),is_array($target) ? $externalValues($target,'translogica','customer_number') : ''],
                        ['TL-Adressnummer',(string)($source['tl_address'] ?? ''),is_array($target) ? $externalValues($target,'translogica','address_id') : ''],
                    ];
                    echo '<div class="uk-overflow-auto uk-margin-small-top"><table class="uk-table uk-table-small uk-table-divider uk-table-middle"><thead><tr><th style="width:20%">Feld</th><th style="width:40%">MSSQL</th><th style="width:40%">WeConnect'.(is_array($target) ? ' · <a href="/admin/customers/show?id='.(int)$target['id'].'">Kunde #'.(int)$target['id'].'</a>' : '').'</th></tr></thead><tbody>';
                    foreach ($fields as $fieldComparison) {
                        [$label,$mssqlValue,$weconnectValue] = $fieldComparison;
                        $normalize = static fn(string $value): string => mb_strtolower(preg_replace('/\s+/u','',trim($value)) ?? trim($value),'UTF-8');
                        $sourceComparable = $normalize((string)($fieldComparison[3] ?? $mssqlValue));
                        $weconnectComparable = (string)($fieldComparison[4] ?? $weconnectValue);
                        $targetComparables = [];
                        foreach (preg_split('/\R/u', $weconnectComparable) ?: [] as $targetLine) {
                            $targetComparables[] = $normalize((string)(explode(' · ', $targetLine, 2)[0] ?? $targetLine));
                        }
                        $same = $sourceComparable !== '' && in_array($sourceComparable, $targetComparables, true);
                        $comparisonBadge = '';
                        if ($same) { $comparisonBadge = ' <span class="uk-label w-badge-active">gleich</span>'; }
                        elseif (trim($mssqlValue) !== '' && trim($weconnectValue) === '') { $comparisonBadge = ' <span class="uk-label uk-label-warning">fehlt in WeConnect</span>'; }
                        elseif (trim($mssqlValue) !== '' && trim($weconnectValue) !== '') { $comparisonBadge = ' <span class="uk-label uk-label-warning">abweichend</span>'; }
                        elseif (trim($mssqlValue) === '' && trim($weconnectValue) !== '') { $comparisonBadge = ' <span class="uk-label w-badge-inactive">nur WeConnect</span>'; }
                        echo '<tr><th>'.e($label).'</th><td>'.($mssqlValue !== '' ? nl2br(e($mssqlValue)) : '<span class="w-muted">–</span>').'</td><td>'.($weconnectValue !== '' ? nl2br(e($weconnectValue)) : '<span class="w-muted">–</span>').$comparisonBadge.'</td></tr>';
                    }
                    echo '</tbody></table></div>';
                }
                echo '</section>';
            }
            if (!$rows) { echo '<div class="w-empty">Keine Firma zu „'.e($q).'“ in MSSQL oder WeConnect gefunden.</div>'; }
        } catch (Throwable $e) {
            echo '<div class="uk-alert-danger" uk-alert><strong>Firmenkontrolle nicht möglich.</strong><br>'.e($e->getMessage()).'</div>';
        }
    } else {
        echo '<div class="w-empty">Suchbegriff eingeben, um eine einzelne Firma in beiden Systemen zu kontrollieren.</div>';
    }
    page_end(); exit;

};
