<?php
use App\Admin\Ui;
\App\Views\OfferPortalRenderer::head(isset($link)?'Angebotsunterlagen':'Angebot '.$offer['offer_number'],$portalStyle,true);
?>
<?php if(isset($link)): ?>
<div data-public-offer-document data-link-id="<?= (int)$link ?>" data-csrf="<?= e(csrf_token()) ?>">
<div class="w-public-hero"><div class="w-public-hero-content"><div class="w-page-kicker" data-public-offer-tenant hidden></div><h1>Angebotsunterlagen</h1><p class="w-muted" data-public-offer-status>Der Kundenlink wird sicher geprüft …</p></div></div>
<div class="uk-card uk-card-default uk-card-body w-card" data-public-offer-content hidden><h2 class="w-card-title" data-public-offer-title></h2><p>Dieses Dokument ist der unveränderliche, intern freigegebene Angebotsstand.</p><p class="w-muted">Der Zugriff ist bis <strong data-public-offer-expires></strong> Uhr möglich.</p><p><a class="uk-button w-primary" data-public-offer-download><span uk-icon="file-pdf"></span> Angebots-PDF herunterladen</a></p><div class="w-small w-muted" style="overflow-wrap:anywhere">SHA-256: <span data-public-offer-hash></span></div><p class="w-small w-muted uk-margin-top">Seitenaufrufe und Downloads werden aus Sicherheits- und Nachweisgründen protokolliert.</p></div>
<noscript><div class="uk-alert-warning" uk-alert>Zum sicheren Öffnen dieses Kundenlinks muss JavaScript aktiviert sein.</div></noscript>
</div><script src="/assets/admin/tenant-offer-public-document.js?v=<?= e(substr((string)hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/tenant-offer-public-document.js'),0,16)) ?>" defer></script>
<?php else: ?>
<div class="wc-stack wc-stack--vertical">
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h1 class="wc-section__title"><?= e($offer['tenant_name']) ?> · Angebot <?= e($offer['offer_number']) ?></h1></div></header><div class="wc-section__body">
<p><?= e($offer['title']) ?></p><dl><dt>Kunde</dt><dd><?= e($offer['customer_name']) ?></dd><dt>Angebotsdatum</dt><dd><?= e($offer['offer_date']??'—') ?></dd><dt>Gültig bis</dt><dd><?= e($offer['valid_until']??'—') ?></dd></dl>
</div></section>
<?= Ui::alert('Diese lokale Vorschau zeigt nur die Angebotszuordnung. PDF-Download, Kontaktfotos und Kundenrückmeldungen sind noch nicht freigegeben.','info','Lokale Leseansicht') ?>
</div>
<?php endif; ?>
<?php \App\Views\OfferPortalRenderer::foot($portalFooter); ?>
