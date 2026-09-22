<?php
use App\Admin\Ui;
$title=$mode==='duplicate'?'Angebot duplizieren':'Neue Angebotsversion';
page_start($title,(string)$offer['offer_number']);
?>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title"><?= e($title) ?></h2></div></header><div class="wc-section__body">
<p><?= e($offer['title']) ?> · <?= e($c['name']) ?></p>
<p>Die Angebotsdaten und gespeicherten Kalkulationen werden als neuer Entwurf im selben Mandanten übernommen. Freigaben und Versandstände beginnen neu.</p>
<form method="post" data-tenant-offer-clone><?= csrf_field() ?>
<?php foreach($fields as $name=>$value): ?><input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
<div class="wc-stack"><button type="submit" class="uk-button uk-button-primary"><?= e($title) ?></button><?= Ui::button('Zurück','/system/offers/show?id='.(int)$offer['id'].'&tenant='.(int)$c['tenant'],'secondary','arrow-left') ?></div>
</form></div></section>
<?php page_end(); ?>
