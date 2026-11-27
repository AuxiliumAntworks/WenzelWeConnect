<?php declare(strict_types=1);
/**
 * „Systemadresse zuordnen“ (Adresspool Paket 3, P3-3, Designfreigabe 23.11.2026).
 *
 * @var array<string,mixed> $customer
 * @var list<array<string,mixed>> $addresses
 * @var array<string,mixed> $pool
 * @var string $current
 * @var string $back
 * @var string $error
 */
use App\Admin\Ui;

page_back_action($back, 'Zurück');
page_start('Systemadresse zuordnen', (string)($customer['name'] ?? ''));
if ($error !== '') echo '<div class="uk-alert-danger" uk-alert>'.e($error).'</div>';
$typeLabels = \App\Services\CustomerAddressService::typeLabels();
$line = static function (array $a): string {
    $place = trim((string)($a['zip'] ?? '').' '.(string)($a['city'] ?? ''));
    return implode(', ', array_filter([trim((string)($a['street'] ?? '')), $place], static fn(string $v): bool => $v !== ''));
};
$poolName = trim((string)($pool['name1'] ?? '').' '.(string)($pool['name2'] ?? ''));
$number = trim((string)($pool['source_customer_number'] ?? ''));
echo '<form method="post" class="uk-card uk-card-default uk-card-body w-card">'.csrf_field()
    .'<input type="hidden" name="customer_id" value="'.(int)$customer['id'].'"><input type="hidden" name="id" value="'.(int)$pool['id'].'">';
// Livesuche im Formularraster: neutrale Wrapper (wc-form-grid--pickers, _docs/grafik-und-designregeln.md / Designsystem „Formulare“).
echo '<div class="wc-form-grid wc-form-grid--pickers">';
echo '<div><div class="wc-field"><label>Systemadresse</label><div><div>'.Ui::badge(\App\Services\CustomerSourceLinks::SOURCE_LABELS[(string)($pool['source'] ?? '')] ?? 'Translogica', 'info').' <span class="w-small w-muted">'.e((string)($pool['tenant_name'] ?? '')).'</span>'.($number !== '' ? ' <code>'.e($number).'</code>' : '')
    .'</div><div class="uk-margin-small-top"><strong>'.e($poolName !== '' ? $poolName : '—').'</strong><br>'.e($line($pool))
    .'<div class="w-small w-muted">'.e(\App\Services\CountryDisplayService::name((string)($pool['country_code'] ?? ''))).'</div></div></div></div></div>';
echo '<div><div class="wc-field"><label for="customerSourceTarget">WeConnect-Adresse</label><select class="uk-select" id="customerSourceTarget" name="target" data-source-assign-target>';
echo '<option value="">Keine Zuordnung</option>';
echo '<option value="main"'.($current === 'main' ? ' selected' : '').'>'.e('Hauptadresse · '.$line($customer)).'</option>';
foreach ($addresses as $address) {
    $label = trim((string)($address['label'] ?? '')) !== '' ? (string)$address['label'] : trim((string)($address['name'] ?? ''));
    $text = ($typeLabels[(string)($address['address_type'] ?? 'other')] ?? 'Adresse').($label !== '' ? ' „'.$label.'“' : '').' · '.$line($address);
    echo '<option value="'.(int)$address['id'].'"'.($current === (string)(int)$address['id'] ? ' selected' : '').'>'.e($text).'</option>';
}
echo '</select><div class="wc-field__help">Nur Verknüpfung; die Adresse selbst bleibt unverändert. „Keine Zuordnung“ löst eine bestehende Verknüpfung, der tägliche Abgleich verknüpft danach nicht mehr automatisch.</div></div></div>';
echo '</div><div class="uk-margin-top"><button class="uk-button w-primary" type="submit"><span uk-icon="check"></span> Zuordnung speichern</button></div></form>';
echo '<script defer src="/assets/admin/customer-source-assign.js?v='.e(substr((string)@hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/customer-source-assign.js'), 0, 12)).'"></script>';
page_end();
