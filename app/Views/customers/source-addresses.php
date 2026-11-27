<?php
/**
 * Block „Systemadressen“ im Reiter „Adressen“ (Adresspool Paket 3, Designfreigabe 23.11.2026).
 *
 * @var int $customerId
 * @var array{rows:list<array<string,mixed>>,total:int,linked:int,hints:int,updated_at:?string,revenue:bool} $pool
 * @var bool $canEdit
 * @var bool $showAll
 */
use App\Admin\Ui;

if (($pool['total'] ?? 0) <= 0) return;
// Quellen der angezeigten Systemadressen (Paket 2: auch Shipping.net).
$sourceLabels = array_values(array_unique(array_map(static fn(array $r): string => (string)($r['source_label'] ?? 'Translogica'), $pool['rows'])));
$updated = $pool['updated_at'] !== null ? date('d.m.Y, H:i', (int)strtotime((string)$pool['updated_at'])) : '';
echo '<div class="wc-source-pool" id="customer-source-addresses">';
echo '<div class="wc-table-heading"><div><h3 class="wc-table-heading__title">Systemadressen</h3><div class="w-small w-muted">Aus '.e(implode(' und ', $sourceLabels !== [] ? $sourceLabels : ['Translogica'])).($updated !== '' ? ' · zuletzt aktualisiert '.e($updated) : '').'</div></div>';
echo '<div class="wc-source-pool__counts">'.Ui::badge($pool['total'] === 1 ? '1 Adresse' : $pool['total'].' Adressen', 'neutral')
    .($pool['linked'] > 0 ? Ui::badge($pool['linked'].' übernommen', 'success') : '')
    .($pool['hints'] > 0 ? Ui::badge($pool['hints'].' mit Hinweis', 'warning') : '').'</div></div>';
echo '<div class="wc-table-wrap"><table class="wc-table wc-table--responsive wc-table--auto"><thead><tr><th scope="col">Quelle</th><th scope="col">Adresse</th><th scope="col">Rolle</th>'
    .($pool['revenue'] ? '<th scope="col" class="uk-text-right">Umsatz seit 2022</th>' : '').'<th scope="col">Status</th>'.($canEdit ? '<th scope="col" class="uk-text-right">Aktion</th>' : '').'</tr></thead><tbody>';
$statusBadges = [
    'linked' => ['Übernommen', 'success', 'check'],
    'changed' => ['Geändert', 'warning', 'refresh'],
    'differs' => ['Weicht ab', 'warning', 'warning'],
    'removed' => ['Entfernt', 'neutral', 'close'],
    'open' => ['Nicht übernommen', 'neutral', ''],
];
foreach ($pool['rows'] as $row) {
    $poolId = (int)$row['id'];
    $number = trim((string)($row['source_customer_number'] ?? ''));
    $name = trim((string)($row['name1'] ?? '').' '.(string)($row['name2'] ?? ''));
    $place = trim((string)($row['zip'] ?? '').' '.(string)($row['city'] ?? ''));
    $lines = array_filter([trim((string)($row['street'] ?? '')), $place], static fn(string $l): bool => $l !== '');
    $country = \App\Services\CountryDisplayService::name((string)($row['country_code'] ?? ''));
    [$statusLabel, $statusTone, $statusIcon] = $statusBadges[$row['status']] ?? $statusBadges['open'];
    $statusHtml = Ui::badge($statusLabel, $statusTone, $statusIcon);
    if ($row['status'] === 'linked' && $row['target_label'] !== '') {
        $href = $row['link_target'] === 'main' ? '/system/customers/edit?id='.$customerId : '/system/customer-address/edit?customer_id='.$customerId.'&id='.(int)$row['target_address_id'];
        $statusHtml .= '<div class="w-small">'.($canEdit ? '<a href="'.e($href).'">'.e($row['target_label']).'</a>' : e($row['target_label'])).'</div>';
    } elseif ($row['status_detail'] !== '') {
        $statusHtml .= '<div class="w-small w-muted">'.e($row['status_detail']).'</div>';
    }
    $actions = [];
    if ($canEdit && $row['status'] !== 'removed') {
        if ($row['link_target'] === null && $row['status'] === 'open') {
            $actions[] = '<a class="wc-button wc-button--secondary wc-button--small" href="/system/customer-address/edit?customer_id='.$customerId.'&amp;source_address='.$poolId.'"><span uk-icon="plus"></span> Übernehmen</a>';
        }
        if ($row['status'] === 'changed' && $row['link_target'] === 'address' && (int)$row['target_address_id'] > 0) {
            $actions[] = '<a class="wc-button wc-button--secondary wc-button--small" href="/system/customer-address/edit?customer_id='.$customerId.'&amp;id='.(int)$row['target_address_id'].'&amp;source_address='.$poolId.'"><span uk-icon="plus"></span> Übernehmen</a>';
        }
        // „Zuordnen“ auch bei verknüpften Zeilen, um falsche (automatische) Verknüpfungen zu korrigieren (Nutzerentscheidung 23.11.2026).
        {
            $actions[] = '<a class="wc-button wc-button--secondary wc-button--small" href="/system/customer-source/assign?customer_id='.$customerId.'&amp;id='.$poolId.'"><span uk-icon="link"></span> Zuordnen</a>';
        }
    }
    echo '<tr id="customer-source-address-'.$poolId.'">'
        .'<td data-label="Quelle">'.Ui::badge((string)($row['source_label'] ?? 'Translogica'), 'info').'<div class="w-small w-muted">'.e((string)($row['tenant_name'] ?? '')).'</div>'.($number !== '' ? '<code>'.e($number).'</code>' : '').'</td>'
        .'<td data-label="Adresse"><strong>'.e($name !== '' ? $name : '—').'</strong>'.($lines !== [] ? '<br>'.implode('<br>', array_map('e', $lines)) : '').($country !== '' ? '<div class="w-small w-muted">'.e($country).'</div>' : '').'</td>'
        .'<td data-label="Rolle">'.($row['roles'] !== [] ? implode(' ', array_map(static fn(string $r): string => '<span class="uk-label w-badge-inactive">'.e($r).'</span>', $row['roles'])) : '—').'</td>'
        // Shipping.net liefert keine Umsätze (keine SN-Daten in revenue_facts): „—“ statt 0 € (Paket 2).
        .($pool['revenue'] ? '<td data-label="Umsatz seit 2022" class="uk-text-right">'.(($row['source'] ?? 'translogica') !== 'translogica' ? '—' : '<strong>'.e(number_format((float)$row['revenue_eur'], 0, ',', '.')).' €</strong><div class="w-small w-muted">'.(int)$row['revenue_orders'].((int)$row['revenue_orders'] === 1 ? ' Auftrag' : ' Aufträge').'</div>').'</td>' : '')
        .'<td data-label="Status">'.$statusHtml.'</td>'
        .($canEdit ? '<td data-label="Aktion" class="uk-text-right">'.($actions !== [] ? '<div class="w-table-actions">'.implode(' ', $actions).'</div>' : '—').'</td>' : '')
        .'</tr>';
}
echo '</tbody></table></div>';
if (!$showAll && $pool['total'] > count($pool['rows'])) {
    echo '<div class="wc-source-pool__more"><a class="wc-button wc-button--secondary wc-button--small" href="/system/customers/show?id='.$customerId.'&amp;source_all=addresses#customer-tab-addresses">Alle '.(int)$pool['total'].' anzeigen</a></div>';
}
echo '</div>';
