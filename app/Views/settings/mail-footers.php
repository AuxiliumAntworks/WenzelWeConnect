<?php
\page_back_action('/system/settings/mail-templates', 'Zurück zu den Mailvorlagen');
\page_start('Globale Fußzeilen', 'Gemeinsamer Fußzeilenkatalog für Mailvorlagen.');
\alert_saved();
?>
<?php if (empty($ready)): ?>
<div class="uk-alert-warning" role="alert">Die Datenbankmigration 375 für globale Mailfußzeilen ist noch nicht ausgeführt.</div>
<?php else: ?>
<?php if ($error !== ''): ?><div class="uk-alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<section class="wc-section">
    <div class="wc-section__header"><h2 class="wc-section__heading">Fußzeilen</h2><a class="uk-button uk-button-default" href="/system/settings/mail-footers">Neue Fußzeile</a></div>
    <div class="wc-section__body">
        <?php if (!$footers): ?><p class="w-muted">Noch keine globalen Fußzeilen vorhanden.</p><?php else: ?>
        <ul class="uk-list uk-list-divider"><?php foreach ($footers as $footer): ?>
            <li><a href="<?= e('/system/settings/mail-footers?id='.(int)$footer['id']) ?>"<?= (int)$row['id']===(int)$footer['id']?' aria-current="page"':'' ?>><?= e($footer['name']) ?></a></li>
        <?php endforeach; ?></ul>
        <?php endif; ?>
    </div>
</section>
<form method="post" action="<?= e('/system/settings/mail-footers?id='.(int)$row['id']) ?>">
    <?= \csrf_field() ?>
    <?php foreach($fields as $name=>$value): ?><input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
    <section class="wc-section">
        <div class="wc-section__header"><h2 class="wc-section__heading"><?= $row['id']?'Fußzeile bearbeiten':'Neue Fußzeile' ?></h2></div>
        <div class="wc-section__body wc-form-grid">
            <div class="wc-field"><label for="footer-name">Name</label><input class="uk-input" id="footer-name" name="name" maxlength="160" required value="<?= e($row['name']) ?>"></div>
            <div class="wc-field"><span>Geltungsbereich</span><div class="wc-field__value">Alle Mandanten · Unternehmensangaben über Variablen</div></div>
            <div class="wc-field wc-form-grid__full"><label for="footer-body">Fußzeile</label><textarea class="uk-textarea w-mail-editor-textarea js-mail-rich-editor" id="footer-body" name="body" rows="8" data-editorjs="on" data-editor-type="mail"<?= \App\Services\EditorVariableCatalogService::attributes(\App\Services\MailFooterService::variables()) ?>><?= e($row['body']) ?></textarea></div>
        </div>
    </section>
    <div class="w-actionbar"><a class="uk-button uk-button-default" href="/system/settings/mail-templates">Schließen</a><button class="uk-button w-primary" type="submit">Fußzeile speichern</button></div>
</form>
<?php endif; ?>
<?php \page_end(); ?>
