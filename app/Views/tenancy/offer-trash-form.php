<?php use App\Admin\Ui; ?>
<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Papierkorb</h2></div></header><div class="wc-section__body wc-stack wc-stack--vertical">
<p>Das Angebot wird aus den angeschlossenen Angebotsansichten ausgeblendet. Inhalte und Dateien bleiben erhalten.</p>
<form method="post" action="/system/offers/hide" class="wc-stack"><?= csrf_field() ?><?php foreach($trashFields as $k=>$v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
<?= Ui::textField('reason','Grund (optional)','',['maxlength'=>250]) ?><?= Ui::button('In den Papierkorb legen','','secondary','trash',['type'=>'submit']) ?></form>
</div></section>
