<?php
declare(strict_types=1);

use App\Admin\Ui;
use App\Services\CustomerDocumentService;

page_start('Dokumente zum Angebot', 'Originalmails und weitere Angebotsdokumente zentral verwalten.');
if (isset($_GET['mail_saved'])) {
    Ui::toast('Originalmail einschließlich Anhängen wurde als .eml gespeichert.', 'success', 'Originalmail gespeichert');
}
if (isset($_GET['mail_error'])) {
    Ui::toast((string)$_GET['mail_error'], 'danger', 'Originalmail konnte nicht gespeichert werden');
}
?>
<div class="wc-actionbar">
    <div>
        <h2 class="wc-card__title"><?= e((string)$documentOffer['offer_number']) ?> · Dokumente</h2>
        <p class="wc-card__subtitle"><?= e((string)$documentOffer['customer_name']) ?> · <?= e((string)$documentOffer['title']) ?></p>
    </div>
    <div class="wc-actions">
        <a class="uk-button w-primary" href="/admin/leads/mail-inbox?target=offer_document&amp;offer_id=<?= (int)$offerId ?>"><span uk-icon="mail"></span> Kundenmail hinzufügen</a>
        <a class="uk-button uk-button-default" href="/admin/offers/show?id=<?= (int)$offerId ?>"><span uk-icon="arrow-left"></span> Zum Angebot</a>
    </div>
</div>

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
                    ? '/admin/offers/source-mail-download?id='.(int)$doc['id']
                    : ($isArchive ? '/admin/offers/pdf-archive-download?id='.(int)$doc['id'] : '');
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
            <h3 class="wc-card__title">Dokumente aus Leads → Dokumente</h3>
            <p class="wc-card__subtitle">Erstellte Anschreiben und Uploads mit Bezug auf dieses Angebot.</p>
        </div>
        <?= Ui::badge((string)count($relatedCustomerDocuments), 'neutral') ?>
    </div>
    <?php if (!$relatedCustomerDocumentsReady): ?>
        <div class="wc-card__body">
            <?= Ui::alert('Die Zuordnung wird nach Ausführung der Dokumentenmigration 244_customer_document_offer.sql verfügbar.', 'warning') ?>
        </div>
    <?php else: ?>
        <div class="wc-table-wrap">
            <table class="wc-table">
                <thead><tr><th>Dokument</th><th>Typ</th><th>Status</th><th>Erstellt</th><th class="uk-text-right">Aktion</th></tr></thead>
                <tbody>
                <?php foreach ($relatedCustomerDocuments as $doc):
                    $isLetter = (string)$doc['document_type'] === 'letter';
                    $displayName = $isLetter
                        ? (string)($doc['document_number'] ?: $doc['title'])
                        : (string)($doc['original_name'] ?: $doc['title']);
                    $openUrl = $isLetter
                        ? '/admin/documents/pdf?id='.(int)$doc['id'].'&disposition=inline'
                        : '/admin/documents/download?id='.(int)$doc['id'].'&disposition=inline';
                ?>
                    <tr>
                        <td>
                            <strong><?= e($displayName) ?></strong>
                            <div class="w-small w-muted"><?= e((string)$doc['title']) ?><?= !empty($doc['created_by_name']) ? ' · '.e((string)$doc['created_by_name']) : '' ?></div>
                        </td>
                        <td><?= $isLetter ? '<span class="uk-label">Anschreiben</span>' : '<span class="uk-label">Upload</span>' ?></td>
                        <td><?= Ui::badge(CustomerDocumentService::statusLabel((string)$doc['status']), (string)$doc['status'] === 'released' ? 'success' : ((string)$doc['status'] === 'rejected' ? 'danger' : 'neutral')) ?></td>
                        <td><?= e(date('d.m.Y H:i', strtotime((string)$doc['created_at']))) ?></td>
                        <td class="uk-text-right">
                            <div class="wc-actions uk-flex-right">
                                <a class="uk-button uk-button-default uk-button-small" href="/admin/documents/show?id=<?= (int)$doc['id'] ?>"><span uk-icon="info"></span> Details</a>
                                <a class="uk-button uk-button-default uk-button-small" href="<?= e($openUrl) ?>" target="_blank" rel="noopener"><span uk-icon="<?= $isLetter ? 'file-pdf' : 'external-link' ?>"></span> <?= $isLetter ? 'PDF öffnen' : 'Datei öffnen' ?></a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$relatedCustomerDocuments): ?>
                    <tr><td colspan="5"><div class="w-empty">Noch keine Dokumente mit Bezug auf dieses Angebot vorhanden.</div></td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php page_end(); ?>
