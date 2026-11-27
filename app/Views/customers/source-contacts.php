<?php
/**
 * Block „Systemansprechpartner“ im Reiter „Ansprechpartner“ (Adresspool Paket 3, Designfreigabe 23.11.2026).
 *
 * @var int $customerId
 * @var array{rows:list<array<string,mixed>>,total:int,linked:int,updated_at:?string} $pool
 * @var bool $canEdit
 * @var bool $showAll
 */
use App\Admin\Ui;

if (($pool['total'] ?? 0) <= 0) return;
$updated = $pool['updated_at'] !== null ? date('d.m.Y, H:i', (int)strtotime((string)$pool['updated_at'])) : '';
$flagLabels = ['is_primary' => 'Hauptkontakt', 'is_invoice_contact' => 'Rechnung', 'is_dunning_contact' => 'Mahnung', 'is_cmr_contact' => 'CMR-Anfrage', 'is_payment_advice_contact' => 'Zahlungsavis'];
echo '<div class="wc-source-pool" id="customer-source-contacts">';
echo '<div class="wc-table-heading"><div><h3 class="wc-table-heading__title">Systemansprechpartner</h3><div class="w-small w-muted">Aus Translogica'.($updated !== '' ? ' · zuletzt aktualisiert '.e($updated) : '').'</div></div>';
echo '<div class="wc-source-pool__counts">'.Ui::badge($pool['total'] === 1 ? '1 Ansprechpartner' : $pool['total'].' Ansprechpartner', 'neutral')
    .($pool['linked'] > 0 ? Ui::badge($pool['linked'].' übernommen', 'success') : '').'</div></div>';
echo '<div class="wc-table-wrap"><table class="wc-table wc-table--responsive wc-table--auto"><thead><tr><th scope="col">Name</th><th scope="col">Kontakt</th><th scope="col">Systemadresse</th><th scope="col">Status</th>'
    .($canEdit ? '<th scope="col" class="uk-text-right">Aktion</th>' : '').'</tr></thead><tbody>';
$statusBadges = [
    'linked' => ['Übernommen', 'success', 'check'],
    'changed' => ['Geändert', 'warning', 'refresh'],
    'removed' => ['Entfernt', 'neutral', 'close'],
    'open' => ['Nicht übernommen', 'neutral', ''],
];
foreach ($pool['rows'] as $row) {
    $poolId = (int)$row['id'];
    $name = trim(implode(' ', array_filter([(string)($row['salutation'] ?? ''), (string)($row['title'] ?? ''), (string)($row['first_name'] ?? ''), (string)($row['last_name'] ?? '')], static fn(string $p): bool => trim($p) !== '')));
    $flags = array_values(array_filter(array_map(static fn(string $f): string => $flagLabels[$f] ?? '', $row['flags'])));
    $channels = array_values(array_filter([trim((string)($row['phone'] ?? '')), trim((string)($row['mobile'] ?? '')), trim((string)($row['email'] ?? ''))], static fn(string $v): bool => $v !== ''));
    $number = trim((string)($row['source_customer_number'] ?? ''));
    $addressLine = trim(implode(', ', array_filter([trim((string)($row['address_street'] ?? '')), trim((string)($row['address_zip'] ?? '').' '.(string)($row['address_city'] ?? ''))], static fn(string $v): bool => $v !== '')));
    [$statusLabel, $statusTone, $statusIcon] = $statusBadges[$row['status']] ?? $statusBadges['open'];
    $statusHtml = Ui::badge($statusLabel, $statusTone, $statusIcon);
    if (in_array($row['status'], ['linked', 'changed'], true) && $row['target_label'] !== '') {
        $statusHtml .= '<div class="w-small">'.($canEdit ? '<a href="/system/customer-contact/edit?customer_id='.$customerId.'&amp;id='.(int)$row['customer_contact_id'].'">'.e($row['target_label']).'</a>' : e($row['target_label'])).'</div>';
    } elseif ($row['status'] === 'removed') {
        $statusHtml .= '<div class="w-small w-muted">in Translogica seit '.e(date('d.m.Y', (int)strtotime((string)$row['missing_since']))).'</div>';
    }
    $action = '—';
    if ($canEdit && $row['status'] === 'open') {
        $action = '<a class="wc-button wc-button--secondary wc-button--small" href="/system/customer-contact/edit?customer_id='.$customerId.'&amp;source_contact='.$poolId.'"><span uk-icon="plus"></span> Übernehmen</a>';
    } elseif ($canEdit && $row['status'] === 'changed') {
        $action = '<a class="wc-button wc-button--secondary wc-button--small" href="/system/customer-contact/edit?customer_id='.$customerId.'&amp;id='.(int)$row['customer_contact_id'].'&amp;source_contact='.$poolId.'"><span uk-icon="plus"></span> Übernehmen</a>';
    }
    echo '<tr id="customer-source-contact-'.$poolId.'">'
        .'<td data-label="Name"><strong>'.e($name !== '' ? $name : ((string)($row['responsible_for'] ?? '') !== '' ? (string)$row['responsible_for'] : 'Ansprechpartner')).'</strong>'
        .($flags !== [] ? '<div class="wc-source-pool__flags">'.implode(' ', array_map(static fn(string $f): string => '<span class="uk-label w-badge-inactive">'.e($f).'</span>', $flags)).'</div>' : '').'</td>'
        .'<td data-label="Kontakt">'.($channels !== [] ? implode('<br>', array_map('e', $channels)) : '<span class="w-muted">—</span>').'</td>'
        .'<td data-label="Systemadresse">Translogica · '.e((string)($row['tenant_name'] ?? '')).($number !== '' ? ' · <code>'.e($number).'</code>' : '').($addressLine !== '' ? '<div class="w-small w-muted">'.e($addressLine).'</div>' : '').'</td>'
        .'<td data-label="Status">'.$statusHtml.'</td>'
        .($canEdit ? '<td data-label="Aktion" class="uk-text-right">'.$action.'</td>' : '')
        .'</tr>';
}
echo '</tbody></table></div>';
if (!$showAll && $pool['total'] > count($pool['rows'])) {
    echo '<div class="wc-source-pool__more"><a class="wc-button wc-button--secondary wc-button--small" href="/system/customers/show?id='.$customerId.'&amp;source_all=contacts#customer-tab-contacts">Alle '.(int)$pool['total'].' anzeigen</a></div>';
}
echo '</div>';
