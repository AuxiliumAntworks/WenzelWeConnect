<?php
use App\Admin\Ui;

page_start('Dokumente & Briefpapier', 'PDF-Briefpapier und Standardwerte für Kundenanschreiben.');
?>
<?php foreach ($errors as $error): ?><?= Ui::alert(e($error), 'danger') ?><?php endforeach; ?>
<?php if (!empty($_GET['saved'])): ?><?= Ui::alert('Dokumenteinstellungen wurden gespeichert.', 'success') ?><?php endif; ?>
<form method="post" enctype="multipart/form-data" action="/admin/settings/documents" class="wc-card">
    <?= csrf_field() ?>
    <div class="wc-card__header"><div><h2 class="wc-card__title">Briefpapier</h2><p class="wc-card__subtitle">A4-PDF als Hintergrund für alle Seiten des Anschreibens.</p></div><?= $letterheadAvailable ? Ui::badge('Briefpapier aktiv', 'success', 'check') : Ui::badge('Briefpapier fehlt', 'danger', 'warning') ?></div>
    <div class="wc-card__body"><div class="uk-grid-small" uk-grid>
        <div class="uk-width-2-3@m"><label>PDF-Briefpapier</label><input class="wc-input" type="file" name="letterhead" accept=".pdf,application/pdf"><div class="w-small w-muted uk-margin-small-top">Maximal 10 MB. Das bestehende Briefpapier bleibt erhalten, wenn keine Datei gewählt wird.</div></div>
        <div class="uk-width-1-3@m"><label>Ort vor dem Datum</label><input class="wc-input" name="customer_document_place" value="<?= e($place) ?>"></div>
        <div class="uk-width-1-1"><?= Ui::alert('Kundennummer und Dokumentnummer beginnen bei 128 mm von links und 80 mm von oben, Montserrat 7 pt. Nummernformat: BRJJ-00001-Kundennummer.', 'info', 'DIN-Positionierung') ?></div>
    </div></div>
    <div class="wc-card__footer wc-actions uk-flex-right"><?= Ui::button('Speichern', '', 'primary', 'check', ['type'=>'submit']) ?></div>
</form>
<?php page_end(); ?>
