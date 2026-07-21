<?php declare(strict_types=1);

if (!empty($tablesUnavailable)) {
    page_start('Vorstellung senden', 'Kundentabellen fehlen');
    echo '<div class="uk-alert-warning" uk-alert>Die Kundentabellen sind noch nicht vollständig eingerichtet.</div>';
    page_end();
    return;
}
if (!empty($contactNotFound)) {
    page_start('Vorstellung senden', 'Kundenkontakt nicht gefunden');
    echo '<div class="uk-alert-danger" uk-alert>Kundenkontakt nicht gefunden.</div><a class="uk-button uk-button-default" href="/admin/customer-contacts">Zurück</a>';
    page_end();
    return;
}

page_start('Vorstellung senden', 'Mailversand an Kundenkontakt');
if ($sendError !== '') {
    echo '<div class="uk-alert-danger" uk-alert><strong>Vorstellung konnte nicht gesendet werden.</strong><br>'.e($sendError).'</div>';
}
echo '<div class="w-actionbar"><div><h2 class="w-card-title">Vorstellung an Kundenkontakt senden</h2><p class="w-card-subtitle">Die Vorlage wird unter <a href="/admin/settings/mail-templates#lead-introduction-template">Einstellungen → Mailvorlagen → Leads</a> gewartet.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/customer-contacts"><span uk-icon="arrow-left"></span> Zurück</a></div></div>';
echo '<div class="uk-grid-large" uk-grid><div class="uk-width-1-3@m"><div class="uk-card uk-card-default uk-card-body w-card"><h3 class="uk-margin-remove">Empfänger</h3><dl class="uk-description-list uk-margin-small-top"><dt>Kontakt</dt><dd>'.e(wenzel_customer_contact_display_name($contact)).'</dd><dt>Unternehmen</dt><dd>'.e((string)($contact['customer_name'] ?? '')).'</dd><dt>E-Mail</dt><dd>'.($email !== '' ? e($email) : '<span class="uk-text-danger">Keine E-Mail-Adresse hinterlegt</span>').'</dd></dl></div></div>';
echo '<div class="uk-width-2-3@m"><form method="post" class="uk-card uk-card-default uk-card-body w-card">'.csrf_field().'<input type="hidden" name="contact_id" value="'.(int)$contactId.'">';
echo '<div class="uk-margin-small"><label>Betreff</label><input class="uk-input" name="subject" value="'.e($subjectValue).'" required></div>';
echo '<div class="uk-margin-small"><label>Nachricht</label><textarea class="uk-textarea w-mail-editor-textarea js-mail-rich-editor" rows="14" name="body" data-editorjs="on" data-editor-type="mail" required>'.e($bodyValue).'</textarea><div class="w-small w-muted uk-margin-small-top">Der Versand erzeugt automatisch einen Lead vom Typ <strong>Vorstellung</strong> und protokolliert den Mailversand.</div></div>';
echo '<div class="uk-margin"><button class="uk-button w-primary"'.(!filter_var($email, FILTER_VALIDATE_EMAIL)?' disabled':'').'><span uk-icon="mail"></span> Vorstellung senden</button></div></form></div></div>';
page_end();
