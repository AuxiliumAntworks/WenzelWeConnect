<?php
use App\Admin\Ui;
use App\Services\OfferPdfArchiveService;
// Nutzerentscheidung W15 (26.11.2026): Titel und „Aktuelles PDF“ wie im bisherigen Weg, für alle Mandanten.
page_start('PDF-Originalstände '.(string)$offer['offer_number'], 'Unveränderliche PDF-Stände aus Freigabe, Kundenversand und Kundenannahme.');
?>
<div class="wc-stack wc-stack--vertical">
<div class="wc-stack"><?= Ui::badge($c['name'],'neutral','world') ?><?= Ui::button('Zum Angebot','/system/offers/show?id='.(int)$offer['id'].'&tenant='.(int)$c['tenant'],'secondary','arrow-left') ?><?php if (!empty($canOpenPdf)): ?><?= Ui::button('Aktuelles PDF','/system/offers/pdf?id='.(int)$offer['id'].'&tenant='.(int)$c['tenant'],'secondary','file-pdf',['target'=>'wc-offer-pdf-'.(int)$offer['id']]) ?><?php endif; ?></div>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Gespeicherte PDF-Stände</h2></div></header><div class="wc-section__body">
<p>Archivstände zeigen das Angebot zum damaligen Zeitpunkt. Aktuelle Änderungen werden nicht übernommen.</p>
<?php if (!$archives): ?>
<?= Ui::emptyState('Keine PDF-Archivstände','Für dieses Angebot sind keine unveränderlichen PDF-Stände gespeichert.','file-text') ?>
<?php else: ?>
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th>Datum</th><th>Anlass</th><th>Datei</th><th>Aktion</th></tr></thead><tbody>
<?php foreach ($archives as $archive): ?><tr>
<td data-label="Datum"><?= e($archive['archived_at'] ?? '—') ?></td>
<td data-label="Anlass"><?= e(OfferPdfArchiveService::eventLabel((string)$archive['archive_event'])) ?></td>
<td data-label="Datei"><?= e($archive['file_name']) ?></td>
<td data-label="Aktion"><?php if ($canDownload): ?><?= Ui::button('Herunterladen','/system/offers/pdf-archive-download?id='.(int)$archive['id'].'&offer_id='.(int)$offer['id'].'&tenant='.(int)$c['tenant'],'secondary','download') ?><?php else: ?>—<?php endif; ?></td>
</tr><?php endforeach; ?></tbody></table></div>
<?php endif; ?>
</div></section></div>
<?php page_end(); ?>
