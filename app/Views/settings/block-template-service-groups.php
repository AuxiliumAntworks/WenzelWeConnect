<?php
$serviceAssetRoot=dirname(__DIR__,3).'/public/assets/admin/';
$serviceGroupsError=(string)(($fieldErrors ?? [])['service_groups'] ?? '');
?>
<link rel="stylesheet" href="/assets/admin/offer-template-service-groups.css?v=<?= hash_file('sha256',$serviceAssetRoot.'offer-template-service-groups.css') ?>">
<section class="wc-card uk-margin-bottom<?= $serviceGroupsError!=='' ? ' is-invalid' : '' ?>" data-template-services data-required-message="Bitte mindestens eine Leistungsgruppe hinzufügen und die ausgewählten Bausteine zuordnen.">
  <h3 class="wc-card__title">Leistungsgruppen der Vorlage</h3>
  <p>Jede Gruppe wird zusätzlich in das Angebot geladen. Deckblatt, Einleitung und Kontakte bleiben beim Angebot.</p>
  <p class="wc-field__error" id="template-groups-error" data-template-field-error="service_groups" role="alert"<?= $serviceGroupsError==='' ? ' hidden' : '' ?>><?= e($serviceGroupsError) ?></p>
  <div data-template-groups>
  <?php foreach($serviceGroups as $key=>$g): ?>
    <div class="w-template-service-group" data-template-group="<?= (int)$key ?>">
      <div><label for="template-kind-<?= (int)$key ?>">Leistung</label><select class="uk-select" id="template-kind-<?= (int)$key ?>" name="service_groups[<?= (int)$key ?>][kind]" data-group-kind><?php foreach(\App\Services\OfferServiceGroupPolicy::KINDS as $kind=>$label): ?><option value="<?= e($kind) ?>" <?= $kind===$g['kind']?'selected':'' ?>><?= e($label) ?></option><?php endforeach ?></select></div>
      <div><label for="template-title-<?= (int)$key ?>">Bezeichnung</label><input class="uk-input" id="template-title-<?= (int)$key ?>" name="service_groups[<?= (int)$key ?>][title]" value="<?= e($g['title']) ?>" maxlength="190" data-group-title></div>
      <button type="button" class="uk-button uk-button-default" data-remove-template-group>Gruppe entfernen</button>
    </div>
  <?php endforeach ?>
  </div>
  <button type="button" class="uk-button uk-button-default uk-margin-small-top" data-add-template-group<?= $serviceGroupsError!=='' ? ' aria-describedby="template-groups-error"' : '' ?>>Leistungsgruppe hinzufügen</button>
  <template data-template-group-model><div class="w-template-service-group" data-template-group="">
    <div><label>Leistung<select class="uk-select" data-group-kind><?php foreach(\App\Services\OfferServiceGroupPolicy::KINDS as $kind=>$label): ?><option value="<?= e($kind) ?>"><?= e($label) ?></option><?php endforeach ?></select></label></div>
    <div><label>Bezeichnung<input class="uk-input" maxlength="190" data-group-title></label></div>
    <button type="button" class="uk-button uk-button-default" data-remove-template-group>Gruppe entfernen</button>
  </div></template>
</section>
<script src="/assets/admin/offer-template-service-groups.js?v=<?= hash_file('sha256',$serviceAssetRoot.'offer-template-service-groups.js') ?>" defer></script>
