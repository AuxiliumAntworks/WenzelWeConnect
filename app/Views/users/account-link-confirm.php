<?php
/** Bestätigung einer Kontoverknüpfung auf der Domain des Zielmandanten (Nutzerauftrag 09.11.2026). */
use App\Admin\Ui;

page_start('Konten verknüpfen', 'Eigenes Konto eines anderen Mandanten mit diesem Konto verknüpfen.', true, 'Mein Profil');
echo '<div class="wc-stack wc-stack--vertical">';
if ($pending === null) {
    echo Ui::alert('Der Verknüpfungslink ist ungültig, abgelaufen oder wurde bereits verwendet. Bitte die Verknüpfung im Profil des anderen Kontos erneut starten.', 'warning', 'Link nicht gültig');
    echo '<div class="wc-actions">'.Ui::button('Zum Profil', '/system/profile#account-links', 'secondary', 'user').'</div>';
} elseif ($sameAccount) {
    echo Ui::alert('Hier ist dasselbe Konto angemeldet, von dem die Verknüpfung gestartet wurde. Bitte auf dieser Domain mit dem eigenen Konto von '.$pending['target_tenant_name'].' anmelden.', 'warning', 'Anderes Konto erforderlich');
} else {
    echo '<section class="wc-section"><header class="wc-section__header"><span class="wc-section__icon" aria-hidden="true" uk-icon="link"></span><div class="wc-section__heading"><h2 class="wc-section__title">Verknüpfung bestätigen</h2></div></header><div class="wc-section__body wc-stack wc-stack--vertical">';
    echo '<table class="uk-table uk-table-small uk-table-divider uk-table-middle"><tbody>';
    echo '<tr><th scope="row">'.e((string)$pending['source_tenant_name']).'</th><td>'.e((string)$pending['source_username']).'</td></tr>';
    echo '<tr><th scope="row">'.e((string)$pending['target_tenant_name']).'</th><td>'.e($currentUsername).' <span class="w-small w-muted">(aktuell angemeldet)</span></td></tr>';
    echo '</tbody></table>';
    echo '<p>Nach der Verknüpfung wechselst du über das Icon in der Kopfzeile zwischen beiden Konten. Jedes Konto meldet sich weiterhin selbst an. Abmelden beendet beide Konten.</p>';
    echo '<form method="post" action="/system/account-links/confirm" class="wc-actions">'.csrf_field().'<input type="hidden" name="token" value="'.e($token).'">';
    echo Ui::button('Konten verknüpfen', '', 'primary', 'link', ['type' => 'submit']);
    echo Ui::button('Abbrechen', '/system/', 'secondary', 'close');
    echo '</form></div></section>';
}
echo '</div>';
page_end();
