<?php
/**
 * Hinweise im Reiter „Adressen“ (Adresspool Paket 4b; Darstellung freigegeben mit Entwurf Paket 3, P3-1):
 * „Hauptadresse weicht von Translogica ab“ (nur Information, Korrektur in Translogica, Entscheidung 23) und
 * „Hauptadresse weicht von VIES ab“ mit „VIES-Adresse übernehmen“ (Entscheidung 1).
 *
 * @var int $customerId
 * @var array<string,mixed> $customer
 * @var list<array<string,mixed>> $tlMainDiffers Pooladressen aus CustomerSourceLinks::addressesFor()['tl_main_differs']
 * @var bool $canEdit
 * @var \PDO|null $pdo optional (Tests)
 */
$lines = static function (array $a): string {
    $place = trim((string)($a['zip'] ?? '').' '.(string)($a['city'] ?? ''));
    $country = \App\Services\CountryDisplayService::name((string)($a['country_code'] ?? ''));
    $parts = array_filter([trim((string)($a['street'] ?? '')), trim($place.($country !== '' ? ' · '.$country : ''), ' ·')], static fn(string $v): bool => $v !== '');
    return $parts !== [] ? implode('<br>', array_map('e', $parts)) : '—';
};
try {
    $viesHint = (new \App\Services\CustomerViesAddressHint(isset($pdo) && $pdo instanceof \PDO ? $pdo : \App\Core\Database::pdo()))->hint($customer);
} catch (\Throwable $error) {
    error_log('VIES address hint failed for customer '.$customerId.': '.$error->getMessage());
    $viesHint = null;
}
if ($tlMainDiffers === [] && $viesHint === null) return;
if (!isset($pdo)) echo '<link rel="stylesheet" href="/assets/admin/customer-source-pool.css?v='.e(substr((string)@hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/customer-source-pool.css'), 0, 12)).'">';
foreach ($tlMainDiffers as $row) {
    $number = trim((string)($row['source_customer_number'] ?? ''));
    echo '<div class="uk-alert-warning uk-margin-top wc-source-hint" role="status"><div><strong><span uk-icon="warning" aria-hidden="true"></span> Hauptadresse weicht von Translogica ab</strong> · '
        .e((string)($row['tenant_name'] ?? '')).($number !== '' ? ', TL-Nr. '.e($number) : '').'</div>'
        .'<div class="wc-source-hint__compare"><div><div class="w-small w-muted">WeConnect-Hauptadresse</div>'.$lines($customer).'</div>'
        .'<div><div class="w-small w-muted">Translogica</div>'.$lines($row).'</div></div>'
        .'<div class="w-small uk-margin-small-top">Korrektur in Translogica (keine Übernahme in WeConnect).</div></div>';
}
if ($viesHint !== null) {
    $target = $viesHint['target'];
    $line = trim(implode(', ', array_filter([trim($target['street']), trim($target['zip'].' '.$target['city'])], static fn(string $v): bool => $v !== '')));
    echo '<div class="uk-alert-warning uk-margin-small-top wc-source-hint wc-source-hint--action" role="status"><div><strong><span uk-icon="warning" aria-hidden="true"></span> Hauptadresse weicht von VIES ab</strong> · UID '
        .e($viesHint['uid']).', geprüft '.e(date('d.m.Y', (int)strtotime($viesHint['checked_at']))).'<div class="uk-margin-small-top">VIES: '.e($line).'</div></div>';
    if ($canEdit) {
        echo '<form method="post" action="/system/customer-source/vies-adopt" class="wc-source-hint__action">'.csrf_field()
            .'<input type="hidden" name="customer_id" value="'.(int)$customerId.'"><input type="hidden" name="check_id" value="'.(int)$viesHint['check_id'].'">'
            .'<button class="wc-button wc-button--secondary" type="submit"><span uk-icon="check" aria-hidden="true"></span> VIES-Adresse übernehmen</button></form>';
    }
    echo '</div>';
}
