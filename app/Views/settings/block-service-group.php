<?php
use App\Services\OfferServiceGroupPolicy as Policy;
page_back_action('/system/offers/blocks?edit='.$id,'Zurück zum Baustein');
page_start('Leistungszuordnung',(string)$block['name']);
?>
<?php if($error!==''): ?><div class="uk-alert-danger" role="alert"><?= e($error) ?></div><?php endif ?>
<form class="wc-section" method="post" action="/system/settings/block-service-group">
<?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="revision" value="<?= e($revision) ?>">
<div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Vorgabe für neue Angebotsbausteine</h2></div></div>
<div class="wc-section__body">
<p>Eine ausgewählte Leistung ermöglicht die automatische Zuordnung, wenn im Angebot genau eine passende Gruppe vorhanden ist. Ohne Auswahl ist der Baustein in allen Leistungsgruppen verwendbar. Bestehende Angebote bleiben unverändert.</p>
<div class="uk-grid-small" uk-grid>
<div class="uk-width-1-2@m"><fieldset class="uk-fieldset"><legend>Zulässige Leistungen</legend><?php foreach(Policy::KINDS as $kind=>$label): ?><label class="uk-display-block uk-margin-small"><input class="uk-checkbox" type="checkbox" name="kinds[]" value="<?= e($kind) ?>" <?= in_array($kind,$kinds,true)?'checked':'' ?>> <?= e($label) ?></label><?php endforeach ?></fieldset></div>
<div class="uk-width-1-2@m"><label><input class="uk-checkbox" type="checkbox" name="terms" value="1" <?= $terms?'checked':'' ?>> Offert- und Übernahmebedingungen</label><p class="w-small w-muted">Bleibt seiner Leistung zugeordnet und wird gesammelt am Ende des Angebots ausgegeben.</p></div>
</div>
<button type="submit" class="uk-button w-primary uk-margin-top">Vorgabe speichern</button>
</div></form>
<?php page_end(); ?>
