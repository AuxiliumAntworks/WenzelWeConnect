<?php
use App\Admin\Ui;
use App\Services\CustomerDocumentService;

page_start('Dokumente', 'Kundendokumente hochladen, Anschreiben erstellen, intern freigeben und sicher versenden.');
$selectedCustomerLabel = $selectedCustomer
    ? trim((string)$selectedCustomer['name'].' · '.(string)($selectedCustomer['main_customer_number'] ?? ''), " \t\n\r\0\x0B·")
    : '';
?>
<link rel="stylesheet" href="/assets/admin/customer-document-livesearch.css">
<?php Ui::alertSaved(); ?>
<?php if (!$ready): ?>
    <?= Ui::alert('Bitte zuerst die Migration <code>242_customer_documents.sql</code> ausführen.', 'danger', 'Dokumentenmodul noch nicht installiert') ?>
<?php else: ?>
    <?php if (!empty($_GET['upload_error'])): ?><?= Ui::alert(e((string)$_GET['upload_error']), 'danger', 'Upload fehlgeschlagen') ?><?php endif; ?>
    <div class="wc-actionbar">
        <div>
            <h2 class="wc-card__title">Kundendokumente</h2>
            <p class="wc-card__subtitle">Anschreiben und hochgeladene Anlagen in einer gemeinsamen Kundenakte.</p>
        </div>
        <div class="wc-actions">
            <?= Ui::button('Briefpapier einstellen', '/system/settings/design/#dokumente', 'secondary', 'settings') ?>
            <?php if (!isset($canCreateDocument) || $canCreateDocument): ?><?= Ui::button('Neues Anschreiben', '/system/documents/edit'.($selectedCustomer ? '?customer_id='.(int)$selectedCustomer['id'] : ''), 'primary', 'plus', ['id'=>'documentNewLetterButton']) ?><?php endif; ?>
        </div>
    </div>

    <?php if (!isset($canUploadDocument) || $canUploadDocument): ?>
    <section class="wc-card uk-margin-top">
        <div class="wc-card__header"><div><h3 class="wc-card__title">Dokument hochladen</h3><p class="wc-card__subtitle">PDF, Office, Bild, ZIP, Text oder Outlook-E-Mail (EML/MSG); maximal 25 MB.</p></div></div>
        <div class="wc-card__body">
            <form method="post" action="/system/documents/upload" enctype="multipart/form-data" class="uk-grid-small" data-document-live-context="upload"<?= isset($tenantId)?' data-document-tenant="'.(int)$tenantId.'" data-document-workspace="'.e($documentWorkspace).'"':'' ?> uk-grid>
                <?= csrf_field() ?><?= \App\Tenancy\TenantCustomerDocumentForm::fields($documentUploadForm??null) ?>
                <div class="uk-width-1-4@m">
                    <label for="documentUploadCustomerSearch">Kunde *</label>
                    <div class="w-document-live-picker" data-document-live-picker data-kind="customer">
                        <input type="hidden" name="customer_id" data-value-input>
                        <input class="wc-input" id="documentUploadCustomerSearch" type="search" data-search-input autocomplete="off" placeholder="Name, Kundennummer oder Ort" required>
                        <div class="w-lead-live-results" data-search-results role="listbox"></div>
                    </div>
                </div>
                <div class="uk-width-1-4@m">
                    <label for="documentUploadContactSearch">Ansprechpartner</label>
                    <div class="w-document-live-picker" data-document-live-picker data-kind="contact">
                        <input type="hidden" name="customer_contact_id" data-value-input>
                        <input class="wc-input" id="documentUploadContactSearch" type="search" data-search-input autocomplete="off" placeholder="Name, E-Mail oder Funktion">
                        <div class="w-lead-live-results" data-search-results role="listbox"></div>
                    </div>
                </div>
                <div class="uk-width-1-4@m">
                    <label for="documentUploadOfferSearch">Bezug auf Angebot</label>
                    <div class="w-document-live-picker" data-document-live-picker data-kind="offer">
                        <input type="hidden" name="offer_id" data-value-input>
                        <input class="wc-input" id="documentUploadOfferSearch" type="search" data-search-input autocomplete="off" placeholder="Angebotsnummer oder Titel">
                        <div class="w-lead-live-results" data-search-results role="listbox"></div>
                    </div>
                </div>
                <div class="uk-width-1-4@m"><label>Datei *</label><input class="wc-input" type="file" name="document" required accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.webp,.zip,.txt,.csv,.eml,.msg,message/rfc822,application/vnd.ms-outlook"></div>
                <div class="uk-width-1-1 uk-text-right"><?= Ui::button('Hochladen', '', 'secondary', 'upload', ['type'=>'submit']) ?></div>
            </form>
        </div>
    </section>
    <?php endif; ?>

    <form method="get" class="wc-filter-surface uk-margin-top" data-document-live-context="filter"<?= isset($tenantId)?' data-document-tenant="'.(int)$tenantId.'" data-document-workspace="'.e($documentWorkspace).'"':'' ?>>
        <?php if (isset($tenantId)): ?><input type="hidden" name="tenant" value="<?= (int)$tenantId ?>"><input type="hidden" name="workspace" value="<?= e($documentWorkspace) ?>"><?php endif; ?>
        <div class="wc-filter-surface__form w-filter-grid">
            <div class="wc-field"><label class="wc-field__label">Suche</label><input class="wc-input" name="q" value="<?= e((string)($_GET['q'] ?? '')) ?>" placeholder="Nummer, Titel oder Kunde"></div>
            <div class="wc-field">
                <label class="wc-field__label" for="documentFilterCustomerSearch">Kunde</label>
                <div class="w-document-live-picker" data-document-live-picker data-kind="customer">
                    <input type="hidden" name="customer_id" value="<?= (int)($selectedCustomer['id'] ?? 0) ?: '' ?>" data-value-input>
                    <input class="wc-input" id="documentFilterCustomerSearch" type="search" value="<?= e($selectedCustomerLabel) ?>" data-search-input autocomplete="off" placeholder="Alle Kunden"
                        data-initial-name="<?= e((string)($selectedCustomer['name'] ?? '')) ?>" data-initial-number="<?= e((string)($selectedCustomer['main_customer_number'] ?? '')) ?>" data-initial-place="<?= e(trim((string)($selectedCustomer['zip'] ?? '').' '.(string)($selectedCustomer['city'] ?? ''))) ?>">
                    <div class="w-lead-live-results" data-search-results role="listbox"></div>
                </div>
            </div>
            <div class="wc-field"><label class="wc-field__label">Unternehmen</label><select class="wc-select" name="offer_company_id"><option value="">Alle Unternehmen</option><?php foreach ($offerCompanies as $company): ?><option value="<?= (int)$company['id'] ?>"<?= selected((string)($_GET['offer_company_id'] ?? ''), (string)$company['id']) ?>><?= e((string)$company['name']) ?></option><?php endforeach; ?></select></div>
            <div class="wc-field"><label class="wc-field__label">Status</label><select class="wc-select" name="status"><option value="">Alle</option><?php foreach (['draft','internal_review','approved','released','rejected','revoked'] as $statusCode): ?><option value="<?= e($statusCode) ?>"<?= selected((string)($_GET['status'] ?? ''), $statusCode) ?>><?= e(CustomerDocumentService::statusLabel($statusCode)) ?></option><?php endforeach; ?></select></div>
            <div class="wc-actions"><?= Ui::button('Filtern', '', 'secondary', 'search', ['type'=>'submit']) ?><?= Ui::button('Zurücksetzen', '/system/documents', 'ghost', 'refresh') ?></div>
        </div>
    </form>

    <section class="wc-card uk-margin-top">
        <div class="wc-table-wrap"><table class="wc-table"><thead><tr><th>Dokument</th><th>Kunde</th><th>Absendeunternehmen</th><th>Art</th><th>Status</th><th>Downloads</th><th>Erstellt</th><th></th></tr></thead><tbody>
        <?php foreach ($rows as $row): ?>
            <tr data-row-link="/system/documents/show?id=<?= (int)$row['id'] ?>">
                <td><strong><?= e((string)($row['document_number'] ?: $row['title'])) ?></strong><div class="w-small w-muted"><?= e((string)$row['title']) ?></div></td>
                <td><?= e((string)$row['customer_name']) ?></td>
                <td><?= (string)$row['document_type'] === 'letter' ? e((string)($row['offer_company_name'] ?? '—')) : '—' ?></td>
                <td><?= (string)$row['document_type'] === 'letter' ? 'Anschreiben' : 'Upload' ?></td>
                <td><?= Ui::badge(CustomerDocumentService::statusLabel((string)$row['status']), (string)$row['status'] === 'released' ? 'success' : ((string)$row['status'] === 'rejected' ? 'danger' : 'neutral')) ?></td>
                <td><?= (int)$row['download_count'] ?></td>
                <td><?= e(date('d.m.Y H:i', strtotime((string)$row['created_at']))) ?></td>
                <td class="uk-text-right"><?= Ui::button('Öffnen', '/system/documents/show?id='.(int)$row['id'], 'ghost', 'search', ['class'=>'wc-button--small']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="8"><?= Ui::emptyState('Keine Dokumente gefunden', 'Legen Sie ein Anschreiben an oder laden Sie ein Kundendokument hoch.', 'file-text') ?></td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
<?php endif; ?>
<script src="/assets/admin/customer-document-livesearch.js?v=<?= substr(hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/customer-document-livesearch.js'), 0, 16) ?>"></script>
<?php page_end(); ?>
