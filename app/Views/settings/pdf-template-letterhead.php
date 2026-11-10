<?php declare(strict_types=1);
page_start('PDF-Vorlagen','Briefpapier der Jahresofferte verwalten.');alert_saved(); ?>
<?= $tenantTabs ?? '' ?>
<?php if ($error!==''): ?><div class="uk-alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="w-form-panel">
    <?= csrf_field() ?>
    <input type="hidden" name="context" value="<?= e($fields['context']) ?>">
    <input type="hidden" name="signature" value="<?= e($fields['signature']) ?>">
    <div class="w-actionbar"><div><h2 class="w-card-title">Jahresofferte</h2><p class="w-card-subtitle"><?= e($tenantName) ?></p></div></div>
    <div class="wc-form-grid">
        <?php foreach (['first'=>'Briefpapier erste Seite','following'=>'Briefpapier Folgeseiten'] as $kind=>$label): ?>
        <div class="wc-field"><label for="annual-letterhead-<?= e($kind) ?>"><?= e($label) ?></label>
            <input class="uk-input" id="annual-letterhead-<?= e($kind) ?>" name="letterhead_<?= e($kind) ?>" type="file" accept="application/pdf,.pdf">
            <div class="wc-field__help">Einseitige PDF bis 5 MiB. <?= $kind==='first'?'Wird auf Seite 1 verwendet.':'Wird auf allen Seiten ab Seite 2 wiederholt.' ?></div>
        </div>
        <?php endforeach; ?>
        <?php foreach (['first'=>'Aktuell: erste Seite','following'=>'Aktuell: Folgeseiten'] as $kind=>$label): ?>
        <div class="wc-field"><label for="annual-letterhead-current-<?= e($kind) ?>"><?= e($label) ?></label>
            <input class="uk-input" id="annual-letterhead-current-<?= e($kind) ?>" readonly value="<?= e($metadata[$kind.'_filename']??'Bisheriges Angebotsbriefpapier') ?>" title="<?= e($metadata[$kind.'_filename']??'Bisheriges Angebotsbriefpapier') ?>">
            <div class="wc-field__help"><?php if ($metadata['sha256']): ?><a href="/system/settings/pdf-templates?download=<?= e($kind) ?><?= isset($tenant) ? '&amp;tenant='.(int)$tenant : '' ?>">Briefpapier herunterladen</a><?php else: ?>Noch kein eigenes Briefpapier hinterlegt.<?php endif; ?></div>
        </div>
        <?php endforeach; ?>
    </div>
    <p class="w-small w-muted">Beim ersten Speichern beide Dateien auswählen. Danach können Sie jede Datei einzeln ersetzen; die andere bleibt erhalten.</p>
    <div class="w-actions uk-margin-top">
        <button class="uk-button w-primary" type="submit" name="action" value="upload"><span uk-icon="check" aria-hidden="true"></span> Speichern</button>
        <?php if ($metadata['sha256']): ?>
        <button class="uk-button uk-button-danger" type="submit" name="action" value="remove">Eigenes Briefpapier entfernen</button>
        <?php endif; ?>
    </div>
</form>
<?php page_end(); ?>
