<?php
use App\Admin\Ui;

page_back_action('/system/documents', 'Zurück zur Übersicht');
page_start((int)$document['id'] > 0 ? 'Anschreiben bearbeiten' : 'Anschreiben erstellen', 'DIN-Brief mit festem Layout und frei editierbarem Textkörper.');
$selectedCustomerLabel = $selectedCustomer
    ? trim((string)$selectedCustomer['name'].' · '.(string)($selectedCustomer['main_customer_number'] ?? ''), " \t\n\r\0\x0B·")
    : '';
$selectedContactName = $selectedContact
    ? trim((string)($selectedContact['title'] ?? '').' '.(string)($selectedContact['first_name'] ?? '').' '.(string)($selectedContact['last_name'] ?? ''))
    : '';
$selectedContactLabel = $selectedContact
    ? trim($selectedContactName.' · '.(string)($selectedContact['email'] ?? ''), " \t\n\r\0\x0B·")
    : '';
$selectedOfferLabel = $selectedOffer
    ? trim((string)($selectedOffer['offer_number'] ?? '').' · '.(string)($selectedOffer['title'] ?? ''), " \t\n\r\0\x0B·")
    : '';
?>
<link rel="stylesheet" href="/vendor/jodit/jodit.min.css">
<link rel="stylesheet" href="/assets/admin/customer-document-livesearch.css">
<?php if (!empty($_GET['saved'])): ?><?php Ui::toast('Der Entwurf wurde gespeichert. Sie können ihn weiter bearbeiten.', 'success', 'Entwurf gespeichert'); ?><?php endif; ?>
<?php if (!empty($_GET['restored'])): ?><?php Ui::toast('Die gewählte Dokumentversion wurde als neuer Entwurf wiederhergestellt.', 'success', 'Version wiederhergestellt'); ?><?php endif; ?>
<?php if (!empty($_GET['action_error'])): ?><?php Ui::toast((string)$_GET['action_error'], 'danger', 'Version konnte nicht wiederhergestellt werden'); ?><?php endif; ?>
<?php if (!empty($documentRecoveryMessage)): ?><?= Ui::alert($documentRecoveryMessage,'warning','Eingaben vor Übernahme vergleichen') ?><?php endif; ?>
<?php foreach ($errors as $error): ?><?= Ui::alert(e($error), 'danger') ?><?php endforeach; ?>
<form method="post" action="/system/documents/edit" data-document-live-context="letter"<?= isset($tenantId)?' data-document-tenant="'.(int)$tenantId.'" data-document-workspace="'.e($documentWorkspace).'"':'' ?>>
    <?= csrf_field() ?><?= \App\Tenancy\TenantCustomerDocumentForm::fields($documentEditForm??null) ?><input type="hidden" name="id" value="<?= (int)$document['id'] ?>">
    <div class="w-actionbar">
        <div>
            <h2 class="w-card-title"><?= (int)$document['id'] > 0 ? e((string)$document['document_number']) : 'Neues Kundenanschreiben' ?></h2>
            <p class="w-card-subtitle">Adressblock, Datum, Dokumentnummer und Seitenzahlen werden automatisch gesetzt.</p>
        </div>
        <div class="w-actions">
            <?php if ((int)$document['id'] > 0): ?>
                <?php if ($documentCanDownload ?? true): ?><?= Ui::button('PDF anzeigen', '/system/documents/pdf?id='.(int)$document['id'].'&disposition=inline', 'secondary', 'file-text', ['target'=>'_blank','rel'=>'noopener']) ?><?php endif; ?>
                <?php if (count($versions) > 1 && (!isset($tenantId) || $documentRestoreForm!==null)): ?>
                    <?= Ui::button('Letzte Änderung rückgängig', '', 'secondary', 'history', ['type'=>'submit','form'=>'document-version-undo-form','onclick'=>"return confirm('Letzte gespeicherte Änderung wirklich rückgängig machen? Bestehende Freigaben werden zurückgesetzt.');"]) ?>
                <?php endif; ?>
            <?php endif; ?>
            <?= Ui::button('Speichern', '', 'secondary', 'check', ['type'=>'submit','name'=>'save_action','value'=>'save','disabled'=>isset($documentCanEdit)&&!$documentCanEdit]) ?>
            <?= Ui::button('Speichern & schließen', '', 'primary', 'check', ['type'=>'submit','name'=>'save_action','value'=>'save_close','disabled'=>isset($documentCanEdit)&&!$documentCanEdit]) ?>
            <?= Ui::button('Abbrechen', (int)$document['id'] > 0 ? '/system/documents/show?id='.(int)$document['id'] : '/system/documents', 'secondary') ?>
        </div>
    </div>
    <section class="wc-card uk-margin-top">
        <div class="wc-card__body">
            <div class="uk-grid-small" uk-grid>
            <div class="uk-width-1-1">
                <label for="customerDocumentCompany">Absenden über *</label>
                <select class="wc-select" id="customerDocumentCompany" name="offer_company_id"<?= (int)$document['id']>0?' disabled':'' ?> required>
                    <option value="">Bitte wählen</option>
                    <?php foreach($offerCompanies as $company): ?>
                        <option value="<?= (int)$company['id'] ?>"<?= selected((int)($document['offer_company_id']??0),(int)$company['id']) ?>><?= e((string)$company['name'].' · '.(string)$company['number_prefix']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if((int)$document['id']>0): ?><input type="hidden" name="offer_company_id" value="<?= (int)($document['offer_company_id']??0) ?>"><?php endif; ?>
                <div class="w-small w-muted uk-margin-small-top">Steuert Briefpapier, PDF-Absender und Ort. Bei einem Angebotsbezug muss dieselbe Firma verwendet werden; nach dem Anlegen bleibt die Zuordnung fest.</div>
            </div>
            <div class="uk-width-1-2@m">
                <label for="documentCustomerSearch">Kunde *</label>
                <div class="w-document-live-picker" data-document-live-picker data-kind="customer">
                    <input type="hidden" name="customer_id" value="<?= (int)$document['customer_id'] ?: '' ?>" data-value-input>
                    <input class="wc-input" id="documentCustomerSearch" type="search" value="<?= e($selectedCustomerLabel) ?>" data-search-input autocomplete="off" placeholder="Name, Kundennummer oder Ort" required
                        data-initial-name="<?= e((string)($selectedCustomer['name'] ?? '')) ?>" data-initial-number="<?= e((string)($selectedCustomer['main_customer_number'] ?? '')) ?>" data-initial-place="<?= e(trim((string)($selectedCustomer['zip'] ?? '').' '.(string)($selectedCustomer['city'] ?? ''))) ?>">
                    <div class="w-lead-live-results" data-search-results role="listbox"></div>
                </div>
            </div>
            <div class="uk-width-1-2@m">
                <label for="documentContactSearch">Ansprechpartner</label>
                <div class="w-document-live-picker" data-document-live-picker data-kind="contact">
                    <input type="hidden" name="customer_contact_id" value="<?= (int)$document['customer_contact_id'] ?: '' ?>" data-value-input>
                    <input class="wc-input" id="documentContactSearch" type="search" value="<?= e($selectedContactLabel) ?>" data-search-input autocomplete="off" placeholder="Name, E-Mail oder Funktion"
                        data-initial-name="<?= e($selectedContactName) ?>" data-initial-email="<?= e((string)($selectedContact['email'] ?? '')) ?>" data-initial-role="<?= e((string)($selectedContact['position'] ?? '')) ?>" data-initial-customer-id="<?= (int)($selectedContact['customer_id'] ?? 0) ?: '' ?>" data-initial-customer-name="<?= e((string)($selectedContact['customer_name'] ?? '')) ?>">
                    <div class="w-lead-live-results" data-search-results role="listbox"></div>
                </div>
            </div>
            <div class="uk-width-1-1">
                <label for="documentOfferSearch">Bezug auf Angebot</label>
                <div class="w-document-live-picker" data-document-live-picker data-kind="offer">
                    <input type="hidden" name="offer_id" value="<?= (int)($document['offer_id'] ?? 0) ?: '' ?>" data-value-input>
                    <div class="uk-grid-small" uk-grid>
                        <div class="uk-width-expand">
                            <input class="wc-input" id="documentOfferSearch" type="search" value="<?= e($selectedOfferLabel) ?>" data-search-input autocomplete="off" placeholder="Angebotsnummer, Titel oder Projekt – optional"
                                data-initial-number="<?= e((string)($selectedOffer['offer_number'] ?? '')) ?>" data-initial-title="<?= e((string)($selectedOffer['title'] ?? '')) ?>" data-initial-customer-id="<?= (int)($selectedOffer['customer_id'] ?? 0) ?: '' ?>">
                        </div>
                        <div class="uk-width-auto">
                            <?= Ui::button('Angebot öffnen', '', 'secondary', 'external-link', [
                                'type'=>'button',
                                'data-offer-open-button'=>'1',
                                'disabled'=>empty($document['offer_id']),
                            ]) ?>
                        </div>
                    </div>
                    <div class="w-lead-live-results" data-search-results role="listbox"></div>
                    <div class="w-small w-muted uk-margin-small-top">Es werden ausschließlich Angebote des ausgewählten Kunden durchsucht.</div>
                </div>
            </div>
            <div class="uk-width-1-2@m"><label>Betreff im Brief *</label><input class="wc-input" id="customerDocumentSubject" name="subject" required value="<?= e((string)$document['subject']) ?>" placeholder="Ihre Logistiklösung für Österreich"></div>
            <div class="uk-width-1-2@m"><label>Interner Titel *</label><input class="wc-input" id="customerDocumentTitle" name="title" required value="<?= e((string)$document['title']) ?>" data-title-autofill="<?= trim((string)$document['title']) === '' ? '1' : '0' ?>" placeholder="Wird zunächst aus dem Briefbetreff übernommen"><div class="w-small w-muted uk-margin-small-top">Wird automatisch aus dem Briefbetreff übernommen, solange Sie den Titel nicht selbst ändern.</div></div>
            <div class="uk-width-1-1"><div class="wc-form-grid wc-form-grid--pickers">
                <div><div class="wc-field"><label class="wc-field__label" for="documentDate">Dokumentdatum *</label><input class="wc-input" id="documentDate" type="date" name="document_date" required value="<?= e((string)$document['document_date']) ?>"><div class="w-small w-muted">Wird für Ort/Datum und <code>{document.date}</code> im PDF verwendet.</div></div></div>
                <?php if ($documentResponsibleReady): ?>
                <div>
                    <label for="documentResponsible">Ansprechpartner (Wenzel)</label>
                    <select class="wc-select" id="documentResponsible" name="responsible_user_id">
                        <option value="">Ersteller verwenden<?= !empty($document['created_by_name']) ? ' · '.e((string)$document['created_by_name']) : '' ?></option>
                        <?php foreach ($responsibleUsers as $person): ?>
                        <option value="<?= (int)$person['id'] ?>" data-email="<?= e((string)$person['email']) ?>"<?= selected((int)($document['responsible_user_id'] ?? 0), (int)$person['id']) ?>><?= e((string)$person['name']) ?><?= $person['status'] !== 'active' ? ' (inaktiv)' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="responsible_user_original" value="<?= e($responsibleOriginal) ?>">
                    <div class="w-small w-muted">Bestimmt Name und Signatur im PDF. Ohne Auswahl wird der Ersteller verwendet.</div>
                </div>
                <?php endif; ?>
            </div></div>
            <div class="uk-width-1-1">
                <label>Brieftext *</label>
                <textarea class="uk-textarea" id="customerDocumentBody"<?= \App\Services\EditorVariableCatalogService::attributes('document') ?> name="body_html" rows="22" data-editorjs="off"><?= e((string)$document['body_html']) ?></textarea>
                <div class="wc-actions uk-margin-small-top" aria-label="Variablen einfügen">
                    <?php foreach ([
                        '{customer_briefanrede}' => 'Briefanrede',
                        '{customer.name}' => 'Kundenname',
                        '{customer.contact}' => 'Ansprechpartner Kunde',
                        '{contact.name}' => 'Ansprechpartner',
                        '{contact.first_name}' => 'Vorname',
                        '{company.name}' => 'Absendeunternehmen',
                        '{document.date}' => 'Datum',
                        '{document.page_break}' => 'Seitenumbruch',
                        '{user.signature}' => 'Signatur Benutzer',
                    ] as $variable => $label): ?>
                        <button class="wc-button wc-button--ghost wc-button--small" type="button" data-document-variable="<?= e($variable) ?>" title="<?= e($variable) ?> einfügen"><?= e($label) ?></button>
                    <?php endforeach; ?>
                </div>
                <div class="w-small w-muted uk-margin-small-top">
                    Variablen werden beim Erstellen des PDFs ersetzt. Verfügbar sind
                    <code>{customer_briefanrede}</code>, <code>{customer.name}</code>, <code>{customer.number}</code>, <code>{customer.contact}</code>,
                    <code>{customer.street}</code>, <code>{customer.zip}</code>, <code>{customer.city}</code>,
                    <code>{contact.briefanrede}</code>, <code>{contact.salutation_formal}</code>, <code>{contact.name}</code>,
                    <code>{contact.title}</code>, <code>{contact.first_name}</code>, <code>{contact.last_name}</code>,
                    <code>{contact.email}</code>, <code>{document.number}</code>, <code>{document.title}</code>,
                    <code>{document.subject}</code>, <code>{document.date}</code>, <code>{document.place}</code>, <code>{document.page_break}</code>,
                    <code>{company.name}</code>, <code>{company.sender_name}</code>, <code>{company.sender_address}</code>
                    sowie <code>{user.name}</code> und <code>{user.signature}</code>.
                    Jodit bearbeitet ausschließlich den Textkörper; das DIN-Layout bleibt geschützt.
                </div>
            </div>
            <div class="uk-width-1-1"><label>Anlagen aus der Kundenakte</label><?php if ($uploads): ?><div class="uk-grid-small uk-child-width-1-2@m" uk-grid><?php foreach ($uploads as $upload): ?><label class="wc-choice"><input class="uk-checkbox" type="checkbox" name="attachment_ids[]" value="<?= (int)$upload['id'] ?>"<?= in_array((int)$upload['id'], $selectedAttachmentIds, true) ? ' checked' : '' ?>> <span><?= e((string)($upload['original_name'] ?: $upload['title'])) ?></span></label><?php endforeach; ?></div><?php else: ?><div class="w-small w-muted">Für diesen Kunden sind noch keine hochgeladenen Dokumente vorhanden.</div><?php endif; ?></div>
            </div>
        </div>
    </section>
</form>
<?php if ((int)$document['id'] > 0 && $versions): ?>
    <?php if (count($versions) > 1 && (!isset($tenantId) || $documentRestoreForm!==null)): ?>
        <form id="document-version-undo-form" method="post" action="/system/documents/action">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$document['id'] ?>">
            <input type="hidden" name="document_action" value="restore_version"><?= \App\Tenancy\TenantCustomerDocumentForm::fields($documentRestoreForm??null) ?>
            <input type="hidden" name="version_id" value="<?= (int)$versions[1]['id'] ?>">
        </form>
    <?php endif; ?>
    <section class="wc-card uk-margin-top" id="document-versions">
        <div class="wc-card__header"><div><h3 class="wc-card__title">Dokumentversionen</h3><p class="wc-card__subtitle">Bei jedem Speichern wird der vollständige bearbeitbare Dokumentstand gesichert.</p></div></div>
        <div class="wc-card__body">
            <table class="wc-table">
                <thead><tr><th>Version</th><th>Art</th><th>Gespeichert</th><th>Benutzer</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($versions as $versionIndex => $version): ?>
                    <tr<?= isset($documentRecoveryVersionId)&&(int)$documentRecoveryVersionId===(int)$version['id']?' class="wc-record-highlight"':'' ?>>
                        <td><strong>Version <?= (int)$version['version_number'] ?></strong></td>
                        <td><?php if ((string)$version['change_type'] === 'restore'): ?>Wiederherstellung aus Version <?= (int)$version['source_version_number'] ?><?php elseif ((string)$version['change_type'] === 'baseline'): ?>Ausgangsstand<?php else: ?>Speicherung<?php endif; ?></td>
                        <td><?= e(date('d.m.Y H:i:s', strtotime((string)$version['created_at']))) ?></td>
                        <td><?= e((string)($version['created_by_name'] ?: 'System')) ?></td>
                        <td>
                            <?php if ($versionIndex === 0): ?>
                                <?= Ui::badge('Aktuell', 'success') ?>
                            <?php elseif (!isset($tenantId) || $documentRestoreForm!==null): ?>
                                <form method="post" action="/system/documents/action" onsubmit="return confirm('Diese Dokumentversion wirklich wiederherstellen? Bestehende Freigaben werden zurückgesetzt.');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int)$document['id'] ?>">
                                    <input type="hidden" name="document_action" value="restore_version"><?= \App\Tenancy\TenantCustomerDocumentForm::fields($documentRestoreForm??null) ?>
                                    <input type="hidden" name="version_id" value="<?= (int)$version['id'] ?>">
                                    <?= Ui::button('Wiederherstellen', '', 'secondary', 'history', ['type'=>'submit']) ?>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
<script src="/vendor/jodit/jodit.min.js"></script>
<script src="/assets/admin/customer-document-livesearch.js?v=<?= substr(hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/customer-document-livesearch.js'), 0, 16) ?>"></script>
<script>
(function(){
    var textarea=document.getElementById('customerDocumentBody');
    var title=document.getElementById('customerDocumentTitle'),subject=document.getElementById('customerDocumentSubject');
    var offerSearch=document.getElementById('documentOfferSearch'),company=document.getElementById('customerDocumentCompany');
    if(offerSearch&&company&&!company.disabled){offerSearch.addEventListener('document-live-selection',function(event){var item=event.detail||{};if(item.offer_company_id){company.value=String(item.offer_company_id);}});}
    if(title&&subject){
        function syncTitle(){if(title.dataset.titleAutofill==='1'){title.value=subject.value;}}
        subject.addEventListener('input',syncTitle);
        title.addEventListener('input',function(){title.dataset.titleAutofill=title.value.trim()===''?'1':'0';});
        syncTitle();
    }
    if(textarea&&typeof Jodit!=='undefined'){
        var editor=Jodit.make(textarea,{height:520,language:'de',toolbarAdaptive:false,askBeforePasteHTML:false,askBeforePasteFromWord:false,defaultActionOnPaste:'insert_clear_html',enter:'P',buttons:['bold','italic','underline','strikethrough','|','ul','ol','|','paragraph','link','table','hr','|','left','center','right','justify','|','eraser','undo','redo','fullsize'],placeholder:'Brieftext eingeben …'});
        window.WenzelEditorVariables?.jodit(editor,textarea);
        var form=textarea.closest('form');if(form)form.addEventListener('submit',function(){editor.synchronizeValues();});
        document.querySelectorAll('[data-document-variable]').forEach(function(button){button.addEventListener('click',function(){editor.s.focus();editor.s.insertHTML(button.getAttribute('data-document-variable')||'');});});
    }
})();
</script>
<?php page_end(); ?>
