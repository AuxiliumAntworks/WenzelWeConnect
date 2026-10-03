<?php use App\Admin\Ui; page_start('PDF-Gestaltung · '.$panel['target']['name'],'Bildschirmvorschau mit synthetischen Musterdaten.'); ?>
<link rel="stylesheet" href="/system/settings/tenant-design?<?= e(http_build_query(['scope'=>$scope,'mode'=>'css']+($draftId?['draft'=>$draftId]:[]))) ?>">
<div class="wc-stack wc-stack--vertical tenant-design-page"><?php require __DIR__.'/design-nav.php'; ?>
<?= Ui::alert('Diese Bildschirmvorschau zeigt Schrift, Farben, Logo sowie Kopf- und Fußtext. Der tatsächliche PDF-Umbruch und bestehende Briefpapiere werden bei der Anbindung der PDF-Erzeugung geprüft.','info','PDF-Muster') ?>
<article class="tenant-design-paper"><header><?php if($effective['logo']): ?><img src="<?= e($effective['logo']) ?>" alt="Mandantenlogo"><?php endif; ?><p><?= e($effective['pdf_header_text']?:$effective['admin_brand_title']) ?></p></header>
<h2>Transportangebot · Muster</h2><p>Musterkunde GmbH · Angebot AN-MUSTER-001</p><p>Transport von Wels nach München. Diese Daten dienen ausschließlich der Designvorschau.</p>
<table class="wc-table"><thead><tr><th>Leistung</th><th>Preis</th></tr></thead><tbody><tr><td>Transport · 4 Paletten</td><td>980,00 €</td></tr><tr><td>Zuschlag</td><td>268,00 €</td></tr></tbody></table>
<footer><?= e($effective['pdf_footer_left_template']?:$effective['admin_footer_company_name']) ?> · Seite 1 von 1</footer></article></div><?php page_end(); ?>
