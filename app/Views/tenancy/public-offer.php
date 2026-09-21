<?php
use App\Admin\Ui;
\App\Views\OfferPortalRenderer::head('Angebot '.$offer['offer_number'],$portalStyle,true);
?>
<div class="wc-stack wc-stack--vertical">
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h1 class="wc-section__title"><?= e($offer['tenant_name']) ?> · Angebot <?= e($offer['offer_number']) ?></h1></div></header><div class="wc-section__body">
<p><?= e($offer['title']) ?></p><dl><dt>Kunde</dt><dd><?= e($offer['customer_name']) ?></dd><dt>Angebotsdatum</dt><dd><?= e($offer['offer_date']??'—') ?></dd><dt>Gültig bis</dt><dd><?= e($offer['valid_until']??'—') ?></dd></dl>
</div></section>
<?= Ui::alert('Diese lokale Vorschau zeigt nur die Angebotszuordnung. PDF-Download, Kontaktfotos und Kundenrückmeldungen sind noch nicht freigegeben.','info','Lokale Leseansicht') ?>
</div>
<?php \App\Views\OfferPortalRenderer::foot($portalFooter); ?>
