<?php declare(strict_types=1);

if (!empty($tablesUnavailable)) {
    page_start('Vorstellung senden', 'Kundentabellen fehlen');
    echo '<div class="uk-alert-warning" uk-alert>Die Kundentabellen sind noch nicht vollständig eingerichtet.</div>';
    page_end();
    return;
}
if (!empty($contactNotFound)) {
    page_start('Vorstellung senden', 'Kundenkontakt nicht gefunden');
    echo '<div class="uk-alert-danger" uk-alert>Kundenkontakt nicht gefunden.</div><a class="uk-button uk-button-default" href="/system/customer-contacts">Zurück</a>';
    page_end();
    return;
}

$email=trim((string)($contact['email']??''));
page_start('Vorstellung vorbereiten', 'Empfänger und Vorstellungsvorlage auswählen');
if (!empty($selectionError)) { echo '<div class="uk-alert-danger" uk-alert>'.e((string)$selectionError).'</div>'; }
echo '<div class="w-actionbar"><div><h2 class="w-card-title">Vorstellung an Kundenkontakt vorbereiten</h2><p class="w-card-subtitle">Zur Auswahl stehen ausschließlich Newsletter-Vorlagen der Kategorie „Vorstellung“.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/system/customer-contacts"><span uk-icon="arrow-left"></span> Zurück</a></div></div>';
echo '<div class="uk-grid-large" uk-grid><div class="uk-width-1-3@m"><div class="uk-card uk-card-default uk-card-body w-card"><h3 class="uk-margin-remove">Empfänger</h3><dl class="uk-description-list uk-margin-small-top"><dt>Kontakt</dt><dd>'.e(\App\Services\CustomerContactNameService::display($contact)).'</dd><dt>Unternehmen</dt><dd>'.e((string)($contact['customer_name'] ?? '')).'</dd><dt>E-Mail</dt><dd>'.($email !== '' ? e($email) : '<span class="uk-text-danger">Keine E-Mail-Adresse hinterlegt</span>').'</dd></dl></div></div>';
echo '<div class="uk-width-2-3@m"><form method="post" class="uk-card uk-card-default uk-card-body w-card">'.csrf_field().\App\Views\NewsletterViewState::fields().'<input type="hidden" name="contact_id" value="'.(int)$contactId.'"><label for="customerContactIntroductionTemplate">Vorlage *</label><select class="uk-select" id="customerContactIntroductionTemplate" name="template_id" required><option value="">Bitte wählen</option>';
foreach ((array)($templates??[]) as $template) { echo '<option value="'.(int)$template['id'].'">'.e((string)$template['name']).'</option>'; }
echo '</select><div class="w-small w-muted uk-margin-small-top">Die Inhalte werden anschließend im Kampagneneditor mit den Echtdaten des Kontakts geöffnet.</div><div class="uk-margin"><button class="uk-button w-primary"'.(!filter_var($email,FILTER_VALIDATE_EMAIL)||empty($templates)?' disabled':'').'><span uk-icon="forward"></span> Im Editor öffnen</button> <a class="uk-button uk-button-default" href="/system/newsletters/templates/create?category=presentation"><span uk-icon="plus"></span> Neue Vorlage</a></div></form></div></div>';
page_end();
