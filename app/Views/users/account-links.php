<?php
/** Profilabschnitt „Verknüpfte Mandantenkonten“ (Nutzerauftrag 09.11.2026). Erwartet $accountLinks aus AccountLinkController::profileData(). */
use App\Admin\Ui;

$linkNotice = $accountLinks['notice'] ?? null;
$linkHost = $accountLinks['hostTenant'] ?? null;
$linkLocked = !empty($accountLinks['locked']);
echo '<div class="uk-width-1-1" id="account-links"><section class="wc-card">';
echo '<div class="wc-card__header"><div><h2 class="wc-card__title">Verknüpfte Mandantenkonten</h2><p class="wc-card__subtitle">Eigene Konten bei anderen Mandanten verknüpfen und über die Kopfzeile wechseln. Jedes Konto meldet sich auf seiner Domain selbst an; Abmelden beendet alle verknüpften Konten.</p></div></div>';
if (is_array($linkNotice)) {
    echo Ui::alert((string)($linkNotice['message'] ?? ''), ($linkNotice['status'] ?? '') === 'success' ? 'success' : 'danger');
}
if ($accountLinks['linked'] === []) {
    echo '<div class="wc-empty">Dieses Konto ist mit keinem Konto eines anderen Mandanten verknüpft.</div>';
} else {
    echo '<div class="wc-table-wrap"><table class="wc-table"><thead><tr><th scope="col">Mandant</th><th scope="col">Benutzername</th><th scope="col"><span class="uk-hidden">Aktion</span></th></tr></thead><tbody>';
    foreach ($accountLinks['linked'] as $link) {
        echo '<tr><td><strong>'.e($link['name']).'</strong></td><td>'.e($link['username']).'</td><td class="uk-text-right">';
        if (!$linkLocked) {
            echo '<form method="post" action="/system/account-links/unlink" data-account-link-unlink="Verknüpfung mit '.e($link['name']).' lösen?">'.csrf_field()
                .'<input type="hidden" name="user_id" value="'.(int)$link['user_id'].'">'
                .Ui::button('Lösen', '', 'secondary', 'unlink', ['type' => 'submit', 'aria-label' => 'Verknüpfung mit '.$link['name'].' lösen'])
                .'</form>';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';
}
if ($linkLocked) {
    echo Ui::alert('Im Ansichtswechsel können keine Konten verknüpft oder gelöst werden.', 'info');
} elseif ($linkHost === null) {
    echo Ui::alert('Diese Domain ist keinem einzelnen Mandanten zugeordnet. Bitte die Verknüpfung über die Domain des eigenen Mandanten starten.', 'info');
} elseif ($accountLinks['targets'] !== []) {
    echo '<form method="post" action="/system/account-links/start" class="uk-margin-top">'.csrf_field();
    echo '<div class="wc-form-grid"><div class="wc-field"><label class="wc-field__label" for="account-link-tenant">Konto eines anderen Mandanten verknüpfen</label>';
    echo '<select class="wc-select" id="account-link-tenant" name="tenant_id" required aria-describedby="account-link-tenant-help"><option value="">Mandant wählen</option>';
    foreach ($accountLinks['targets'] as $target) { echo '<option value="'.(int)$target['id'].'">'.e($target['name']).'</option>'; }
    echo '</select><p class="wc-field__help" id="account-link-tenant-help">Die Domain des Mandanten öffnet sich. Dort mit dem eigenen Konto anmelden und die Verknüpfung bestätigen. Der Link ist 10 Minuten gültig.</p></div></div>';
    echo '<div class="wc-actions uk-margin-small-top">'.Ui::button('Verknüpfung starten', '', 'primary', 'link', ['type' => 'submit']).'</div>';
    echo '</form>';
}
echo '</section></div>';
