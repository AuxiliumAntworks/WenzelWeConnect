<?php
declare(strict_types=1);

use App\Admin\Ui;
use App\Auth\Auth;
use App\Services\CustomerDocumentService;

$offerReturnUrl = '/system/offers/show?id='.(int)$offerId.(isset($tenantId) ? '&tenant='.(int)$tenantId : '');
page_back_action($offerReturnUrl, 'Zum Angebot');
page_start('Dokumente zum Angebot', 'Originalmails und weitere Angebotsdokumente zentral verwalten.');
if (isset($_GET['mail_saved'])) {
    Ui::toast('Originalmail einschließlich Anhängen wurde als .eml gespeichert.', 'success', 'Originalmail gespeichert');
}
if (isset($_GET['mail_error'])) {
    Ui::toast((string)$_GET['mail_error'], 'danger', 'Originalmail konnte nicht gespeichert werden');
}
if (isset($_GET['related_document_deleted'])) {
    Ui::toast('Das Dokument wurde dauerhaft gelöscht.', 'success', 'Dokument gelöscht');
}
if (isset($_GET['related_document_error'])) {
    Ui::toast((string)$_GET['related_document_error'], 'danger', 'Dokument konnte nicht gelöscht werden');
}
if (isset($_GET['documents_uploaded'])) {
    $uploadedDocumentCount = max(1, (int)$_GET['documents_uploaded']);
    Ui::toast($uploadedDocumentCount === 1 ? 'Das Dokument wurde hochgeladen.' : $uploadedDocumentCount.' Dokumente wurden hochgeladen.', 'success', 'Upload abgeschlossen');
}
if (!empty($_GET['document_upload_error'])) {
    Ui::toast((string)$_GET['document_upload_error'], 'danger', 'Upload fehlgeschlagen');
}
// Tenant offer mode (Paket C-II-d, D9/D12): actions follow the tenant rights of the read model; targets that are not
// released in the current tenant stay visible but disabled. Without $documentActions the existing page is unchanged.
$tenantDocumentActions = isset($documentActions) && is_array($documentActions) ? $documentActions : null;
$documentAction = static fn(string $action): bool => $tenantDocumentActions === null || !empty($tenantDocumentActions[$action]);
$documentOpen = static fn(string $path): bool => \App\Http\TenantAreaBoundary::opens($path);
$documentClosed = ' disabled title="Im aktuellen Mandanten noch nicht freigegeben"';
$canDeleteRelatedDocuments = $tenantDocumentActions !== null ? $documentAction('documents.remove') : Auth::can('offers.edit');
$canUploadOfferDocuments = $canUploadOfferDocuments ?? (Auth::can('customers.edit') && $relatedCustomerDocumentsReady);
?>
<div class="wc-actionbar">
    <div>
        <h2 class="wc-card__title"><?= e((string)$documentOffer['offer_number']) ?> · Dokumente</h2>
        <p class="wc-card__subtitle"><?= e((string)$documentOffer['customer_name']) ?> · <?= e((string)$documentOffer['title']) ?></p>
    </div>
    <div class="wc-actions">
        <?php if ($documentAction('source_mail.attach')): ?>
            <?php if ($documentOpen('/system/leads/mail-inbox')): ?>
                <a class="uk-button w-primary" href="/system/leads/mail-inbox?target=offer_document&amp;offer_id=<?= (int)$offerId ?>"><span uk-icon="mail"></span> Kundenmail hinzufügen</a>
            <?php else: ?>
                <button class="uk-button w-primary" type="button"<?= $documentClosed ?>><span uk-icon="lock"></span> Kundenmail hinzufügen</button>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__.'/address-maps.php'; ?>

<section class="wc-card uk-margin-top">
    <div class="wc-card__header">
        <div>
            <h3 class="wc-card__title">Angebotsdokumente</h3>
            <p class="wc-card__subtitle">Direkt am Angebot gespeicherte Originalmails, Archive und Dateien.</p>
        </div>
        <?= Ui::badge((string)count($offerDocuments), 'neutral') ?>
    </div>
    <div class="wc-table-wrap">
        <table class="wc-table">
            <thead><tr><th>Dokument</th><th>Typ</th><th>Größe</th><th>Gespeichert</th><th class="uk-text-right">Aktion</th></tr></thead>
            <tbody>
            <?php foreach ($offerDocuments as $doc):
                $isMail = (string)($doc['mime_type'] ?? '') === 'message/rfc822';
                $isArchive = (string)($doc['document_type'] ?? '') === 'pdf' && !empty($doc['archive_event']);
                $download = $isMail
                    ? ($documentAction('documents.download') ? '/system/offers/source-mail-download?id='.(int)$doc['id'] : '')
                    : ($isArchive && $documentAction('archives.download') ? '/system/offers/pdf-archive-download?id='.(int)$doc['id'] : '');
            ?>
                <tr>
                    <td>
                        <strong><?= e((string)$doc['file_name']) ?></strong>
                        <?php if ($isMail): ?><div class="w-small w-muted">Originale MIME-Mail inklusive Anhängen</div><?php endif; ?>
                    </td>
                    <td><?= $isMail ? '<span class="uk-label">E-Mail (.eml)</span>' : e((string)$doc['document_type']) ?></td>
                    <td><?= number_format(((int)($doc['file_size'] ?? 0)) / 1024, 1, ',', '.') ?> KB</td>
                    <td><?= e(date('d.m.Y H:i', strtotime((string)$doc['created_at']))) ?></td>
                    <td class="uk-text-right">
                        <?php if ($download !== ''): ?>
                            <a class="uk-button uk-button-default uk-button-small" href="<?= e($download) ?>"><span uk-icon="download"></span> Herunterladen</a>
                        <?php else: ?>
                            <span class="w-muted">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$offerDocuments): ?>
                <tr><td colspan="5"><div class="w-empty">Noch keine direkten Angebotsdokumente gespeichert.</div></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="wc-card uk-margin-top">
    <div class="wc-card__header">
        <div>
            <h3 class="wc-card__title">Weitere Dokumente zum Angebot</h3>
            <p class="wc-card__subtitle">Direkt zugeordnete Dokumente und Dateien aus verknüpften Leads in einer gemeinsamen Liste.</p>
        </div>
        <?= Ui::badge((string)count($relatedDocuments), 'neutral') ?>
    </div>
    <?php if ($canUploadOfferDocuments && !$documentOpen('/system/documents/upload')): ?>
        <div class="wc-card__body">
            <div class="wc-actions uk-flex-right">
                <button class="uk-button w-primary" type="button"<?= $documentClosed ?>><span uk-icon="lock"></span> Hochladen</button>
            </div>
        </div>
    <?php elseif ($canUploadOfferDocuments): ?>
        <div class="wc-card__body">
            <form method="post" action="/system/documents/upload" enctype="multipart/form-data">
                <?= csrf_field() ?><?= \App\Tenancy\TenantCustomerDocumentForm::fields($documentUploadForm??null) ?>
                <input type="hidden" name="customer_id" value="<?= (int)$documentOffer['customer_id'] ?>">
                <input type="hidden" name="offer_id" value="<?= (int)$offerId ?>">
                <input type="hidden" name="return_to_offer" value="1">
                <div class="wc-field">
                    <label class="wc-field__label" for="offerDocumentFiles">Dokumente hochladen</label>
                    <?= Ui::filePicker('documents[]', 'offerDocumentFiles', true, '.pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.webp,.zip,.txt,.csv,.eml,.msg,message/rfc822,application/vnd.ms-outlook', ['required'=>true]) ?>
                    <div class="wc-field__help">Dateien hier ablegen oder auswählen · PDF, Office, Bild, ZIP, Text oder Outlook-E-Mail (EML/MSG) · maximal 25 MB je Datei</div>
                    <div class="wc-field__help"><strong>Outlook für Mac:</strong> Falls eine Mail beim direkten Ziehen nicht erkannt wird, die Mail zuerst in den Finder ziehen und die erzeugte <code>.eml</code>-Datei hier ablegen. Alternativ übernimmt „Kundenmail hinzufügen“ die Originalmail direkt aus Microsoft 365.</div>
                </div>
                <div class="wc-actions uk-flex-right uk-margin-small-top">
                    <?= Ui::button('Hochladen', '', 'primary', 'upload', ['type'=>'submit']) ?>
                </div>
            </form>
        </div>
    <?php endif; ?>
    <?php if (!$relatedCustomerDocumentsReady): ?>
        <div class="wc-card__body">
            <?= Ui::alert('Die Zuordnung wird nach Ausführung der Dokumentenmigration 244_customer_document_offer.sql verfügbar.', 'warning') ?>
        </div>
    <?php endif; ?>
    <?php if (!$relatedLeadDocumentsReady): ?>
        <div class="wc-card__body">
            <?= Ui::alert('Die Lead-Dokumenttabellen sind auf diesem System noch nicht verfügbar.', 'warning') ?>
        </div>
    <?php endif; ?>
    <?php if ($relatedCustomerDocumentsReady || $relatedLeadDocumentsReady): ?>
        <div class="wc-table-wrap">
            <table class="wc-table">
                <thead><tr><th>Dokument</th><th>Bezug</th><th>Details</th><th>Erstellt</th><th class="uk-text-right">Aktion</th></tr></thead>
                <tbody>
                <?php foreach ($relatedDocuments as $doc):
                    $isLeadDocument = (string)($doc['_document_source'] ?? '') === 'lead_document';
                    $isLetter = !$isLeadDocument && (string)($doc['document_type'] ?? '') === 'letter';
                    $displayName = $isLeadDocument
                        ? (string)$doc['original_name']
                        : ($isLetter ? (string)($doc['document_number'] ?: $doc['title']) : (string)($doc['original_name'] ?: $doc['title']));
                    $openUrl = $isLeadDocument
                        ? '/system/offers/lead-document-download?offer_id='.(int)$offerId.'&document_id='.(int)$doc['id'].'&disposition=inline'
                        : ($isLetter
                            ? (isset($tenantId)
                                ? '/system/offers/customer-letter-pdf?tenant='.(int)$tenantId.'&offer_id='.(int)$offerId.'&document_id='.(int)$doc['id'].'&disposition=inline'
                                : '/system/documents/pdf?id='.(int)$doc['id'].'&disposition=inline')
                            : (isset($tenantId)
                                ? '/system/offers/customer-document-download?offer_id='.(int)$offerId.'&document_id='.(int)$doc['id'].'&disposition=inline'
                                : '/system/documents/download?id='.(int)$doc['id'].'&disposition=inline'));
                    // Tenant offer mode: the customer document routes only where they are open; otherwise the offer-scoped routes above.
                    if (!$isLeadDocument && isset($documentContext) && $documentOpen('/system/documents/'.($isLetter?'pdf':'download'))) $openUrl='/system/documents/'.($isLetter?'pdf':'download').'?id='.(int)$doc['id'].'&tenant='.(int)$tenantId.'&disposition=inline';
                    $creatorName = (string)($isLeadDocument ? ($doc['uploaded_by_name'] ?? '') : ($doc['created_by_name'] ?? ''));
                ?>
                    <tr>
                        <td>
                            <strong><?= e($displayName) ?></strong>
                            <?php if (!$isLeadDocument): ?><div class="w-small w-muted"><?= e((string)$doc['title']) ?></div><?php endif; ?>
                        </td>
                        <td>
                            <?php if ($isLeadDocument): ?>
                                <?php if ($documentOpen('/system/leads/show')): ?>
                                    <a href="/system/leads/show?id=<?= (int)$doc['lead_id'] ?>"><?= e((string)($doc['lead_subject'] ?: 'Lead #'.(int)$doc['lead_id'])) ?></a>
                                <?php else: ?>
                                    <span title="Im aktuellen Mandanten noch nicht freigegeben"><span uk-icon="icon: lock; ratio: 0.8"></span> <?= e((string)($doc['lead_subject'] ?: 'Lead #'.(int)$doc['lead_id'])) ?></span>
                                <?php endif; ?>
                                <?php if (!empty($doc['lead_deleted_at'])): ?><div class="w-small w-muted">Gelöschter Lead</div><?php endif; ?>
                            <?php else: ?>
                                Angebot <?= e((string)$documentOffer['offer_number']) ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($isLeadDocument): ?>
                                <?= number_format(((int)($doc['file_size'] ?? 0)) / 1024, 1, ',', '.') ?> KB
                            <?php else: ?>
                                <?= Ui::badge(CustomerDocumentService::statusLabel((string)$doc['status']), (string)$doc['status'] === 'released' ? 'success' : ((string)$doc['status'] === 'rejected' ? 'danger' : 'neutral')) ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?= e(date('d.m.Y H:i', strtotime((string)$doc['created_at']))) ?>
                            <?php if ($creatorName !== ''): ?><div class="w-small w-muted"><?= e($creatorName) ?></div><?php endif; ?>
                        </td>
                        <td class="uk-text-right">
                            <div class="wc-actions uk-flex-right">
                                <?php if (!$isLeadDocument && $documentOpen('/system/documents/show')): ?><a class="uk-button uk-button-default uk-button-small" href="/system/documents/show?id=<?= (int)$doc['id'] ?>"><span uk-icon="info"></span> Details</a><?php elseif (!$isLeadDocument): ?><button class="uk-button uk-button-default uk-button-small" type="button"<?= $documentClosed ?>><span uk-icon="lock"></span> Details</button><?php endif; ?>
                                <?php if ($isLeadDocument || ($doc['_can_download']??true)): ?><a class="uk-button uk-button-default uk-button-small" href="<?= e($openUrl) ?>" target="_blank" rel="noopener"><span uk-icon="<?= $isLetter ? 'file-pdf' : 'external-link' ?>"></span> <?= $isLetter ? 'PDF öffnen' : 'Datei öffnen' ?></a><?php endif; ?>
                                <?php if ($canDeleteRelatedDocuments): ?>
                                    <form method="post" action="/system/offers/related-document-delete" class="uk-display-inline" onsubmit="return confirm('Dieses Dokument wird dauerhaft gelöscht. Fortfahren?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="offer_id" value="<?= (int)$offerId ?>">
                                        <input type="hidden" name="document_id" value="<?= (int)$doc['id'] ?>">
                                        <input type="hidden" name="document_source" value="<?= $isLeadDocument ? 'lead_document' : 'customer_document' ?>">
                                        <button class="uk-button uk-button-danger uk-button-small w-icon-button" type="submit" title="Dokument dauerhaft löschen" aria-label="Dokument dauerhaft löschen"><span uk-icon="trash"></span></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$relatedDocuments): ?>
                    <tr><td colspan="5"><div class="w-empty">Noch keine weiteren Dokumente mit Bezug auf dieses Angebot vorhanden.</div></td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php page_end(); ?>
