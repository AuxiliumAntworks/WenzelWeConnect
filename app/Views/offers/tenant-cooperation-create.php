<?php declare(strict_types=1);
    page_back_action($backUrl, 'Zurück');
    page_start('Kooperationsvereinbarung erstellen', 'Angenommenes Angebot in eine eigene Vereinbarung überführen.');
    if ($errors) {
        echo '<div class="uk-alert-danger" uk-alert><ul>';
        foreach ($errors as $err) { echo '<li>'.e($err).'</li>'; }
        echo '</ul></div>';
    }
    echo '<form method="post" action="/system/offers/cooperation-create?tenant='.(int)$tenantId.'" class="w-form-panel">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$offerId.'"><input type="hidden" name="tenant_context" value="'.e($tenantFormFields['tenant_context']).'"><input type="hidden" name="tenant_signature" value="'.e($tenantFormFields['tenant_signature']).'">';
    echo '<div class="w-actionbar"><div><h2 class="w-card-title">Kooperationsvereinbarung aus '.e((string)$offer['offer_number']).'</h2><p class="w-card-subtitle">Das ursprüngliche Angebot bleibt unverändert erhalten. Die neue Vereinbarung erhält einen eigenen KV-Nummernkreis.</p></div><div class="w-actions"><button class="uk-button w-primary"><span uk-icon="check"></span> Erstellen</button></div></div>';
    echo '<div class="uk-grid-small" uk-grid>';
    echo '<div class="uk-width-1-1"><label>Einleitung Kooperationsvereinbarung</label><textarea class="uk-textarea w-mail-editor-textarea js-mail-rich-editor" name="intro_text"'.\App\Services\EditorVariableCatalogService::attributes('offer-text').' rows="7" data-editorjs="on">'.e($introText).'</textarea></div>';
    echo '<div class="uk-width-1-2@m"><label>Kunde / Unterschrift</label><select class="uk-select" name="customer_contact_id"><option value="0">Manuell eintragen</option>';
    foreach (\App\Services\PersonNameService::forList($customerContacts) as $contact) {
        $name = \App\Services\PersonNameService::listLabel($contact);
        $meta = trim((string)($contact['position'] ?? '') . ' ' . (string)($contact['email'] ?? ''));
        echo '<option value="'.(int)$contact['id'].'"'.selected($customerContactId, (int)$contact['id']).'>'.e($name.($meta !== '' ? ' - '.$meta : '')).'</option>';
    }
    echo '</select><input class="uk-input uk-margin-small-top" name="customer_signatory_manual" placeholder="Manueller Name, falls nicht in den Stammdaten" value="'.e($customerManualName).'"></div>';
    echo '<div class="uk-width-1-2@m"><label>'.e($internalSignatoryLabel).'</label><select class="uk-select" name="wenzel_contact_id"><option value="0">Manuell eintragen</option>';
    foreach (\App\Services\PersonNameService::forList($wenzelContacts) as $contact) {
        $name = \App\Services\PersonNameService::listLabel($contact);
        $meta = trim((string)($contact['role_title'] ?? '') . ' ' . (string)($contact['email'] ?? ''));
        echo '<option value="'.(int)$contact['id'].'"'.selected($wenzelContactId, (int)$contact['id']).'>'.e($name.($meta !== '' ? ' - '.$meta : '')).'</option>';
    }
    echo '</select><input class="uk-input uk-margin-small-top" name="wenzel_signatory_manual" placeholder="Manueller Name, falls nicht in den Stammdaten" value="'.e($wenzelManualName).'"></div>';
    echo '</div></form>';
    page_end();

