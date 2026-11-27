<?php
use App\Admin\Ui;
// Nutzerauftrag 26.11.2026: einheitliche Livesuche-Verzögerung, ein Wert für alle Mandanten, nur Sysadmin.
// SettingsNavigation liefert den gemeinsamen Rücksprung im Seitenkopf.
page_start('Livesuche', 'Wartezeit der Livesuchen für alle Mandanten festlegen.', compact: true);
$invalid = $error !== '';
?>
<?php if (isset($_GET['saved']) && !$invalid): alert_saved(); endif; ?>
<form class="wc-stack wc-stack--vertical" method="post" action="/system/settings/live-search" novalidate>
<?= csrf_field() ?>
<section class="wc-section">
<header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Verzögerung</h2></div></header>
<div class="wc-section__body"><div class="wc-form-grid">
<div class="wc-field<?= $invalid ? ' wc-field--error' : '' ?>">
<label class="wc-field__label" for="live-search-delay">Verzögerung in Millisekunden</label>
<input class="wc-input" type="number" inputmode="numeric" id="live-search-delay" name="delay_ms" min="<?= (int)$min ?>" max="<?= (int)$max ?>" step="1" required value="<?= e($value) ?>" aria-describedby="live-search-delay-help<?= $invalid ? ' live-search-delay-error' : '' ?>"<?= $invalid ? ' aria-invalid="true" autofocus' : '' ?>>
<div><div class="wc-field__help" id="live-search-delay-help">Wartezeit nach der letzten Eingabe, bis die Suche startet. Erlaubt <?= (int)$min ?>–<?= (int)$max ?> ms, Grundwert <?= (int)$default ?> ms.</div>
<?php if ($invalid): ?><div class="wc-field__error" id="live-search-delay-error" role="alert"><?= e($error) ?></div><?php endif; ?></div>
</div>
</div></div>
</section>
<div class="wc-actions"><?= Ui::button('Speichern', '', 'primary', 'check', ['type' => 'submit']) ?></div>
</form>
<?php page_end(); ?>
