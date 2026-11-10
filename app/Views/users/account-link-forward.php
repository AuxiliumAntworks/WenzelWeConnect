<?php
/** Zwischenseite nach dem Start einer Kontoverknüpfung (Nutzerauftrag 09.11.2026). */
use App\Admin\Ui;

page_start('Konten verknüpfen', 'Weiterleitung zur Anmeldung bei '.($targetName !== '' ? $targetName : 'dem anderen Mandanten').'.', true, 'Mein Profil');
echo '<div class="wc-stack wc-stack--vertical">';
echo Ui::alert('Bitte dort mit dem eigenen Konto anmelden und die Verknüpfung bestätigen. Der Link ist 10 Minuten gültig.', 'info', 'Weiterleitung');
echo '<div class="wc-actions">'.Ui::button('Weiter zu '.($targetName !== '' ? $targetName : 'dem anderen Mandanten'), $url, 'primary', 'arrow-right', ['rel' => 'noreferrer']).Ui::button('Abbrechen', '/system/profile#account-links', 'secondary', 'close').'</div>';
echo '</div>';
page_end();
