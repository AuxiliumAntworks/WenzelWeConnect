<?php
/**
 * Hinweis „Prüfung erforderlich“ bzw. „Abgleich offen“ für aus dem Adresspool angelegte Unternehmen
 * (Paket 4a, P4-1/P4-5/P4-6, Designfreigabe 23.11.2026): unter dem Seitenkopf über den Reitern, Button rechts.
 *
 * @var int $customerId
 * @var bool $canEdit
 * @var \PDO|null $pdo optional (Tests); sonst die gemeinsame Verbindung
 */
$flash = (string)($_SESSION['customer_source_review_flash'] ?? '');
unset($_SESSION['customer_source_review_flash']);
if ($flash !== '') echo '<div class="uk-alert-primary" uk-alert role="status"><p>'.e($flash).'</p></div>';
try {
    $review = new \App\Services\CustomerSourceReview(isset($pdo) && $pdo instanceof \PDO ? $pdo : \App\Core\Database::pdo());
    if (!$review->ready()) return;
    $status = $review->status($customerId);
} catch (\Throwable $error) {
    error_log('Customer source review failed for customer '.$customerId.': '.$error->getMessage());
    return;
}
if (!$status['required'] && !$status['match_open']) return;
$origins = $review->origins($customerId);
$origin = $origins !== [] ? ' ('.implode('; ', $origins).')' : '';
if ($status['required']) {
    $title = 'Prüfung erforderlich';
    $text = ($status['reason'] !== '' ? $status['reason'] : 'Aus dem Adresspool angelegt').$origin.'. Für Angebote gesperrt, bis die Daten geprüft und ergänzt sind oder eine gültige UID eingetragen ist.';
} else {
    $title = 'Abgleich offen';
    $text = 'Ohne VIES-Adresse aus dem Adresspool angelegt'.$origin.'; die Hauptadresse stammt aus der Systemadresse und ist nicht eindeutig. Bitte prüfen. Das Unternehmen ist für Angebote nicht gesperrt.';
}
echo '<link rel="stylesheet" href="/assets/admin/customer-source-pool.css?v='.e(substr((string)@hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/customer-source-pool.css'), 0, 12)).'">';
echo '<div class="uk-alert-warning wc-source-review" id="customer-source-review" role="status"><div class="wc-source-review__text"><strong><span uk-icon="icon: warning; ratio: .9" aria-hidden="true"></span> '.e($title).'</strong><p>'.e($text).'</p></div>';
if ($canEdit) {
    echo '<form method="post" action="/system/customer-source/review-done" class="wc-source-review__action">'.csrf_field()
        .'<input type="hidden" name="customer_id" value="'.(int)$customerId.'"><button class="wc-button wc-button--secondary" type="submit"><span uk-icon="check" aria-hidden="true"></span> Prüfung abgeschlossen</button></form>';
}
echo '</div>';
