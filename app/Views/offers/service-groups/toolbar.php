<?php /** Existing offer page's group actions and the shared mutation form. */ ?>
<link rel="stylesheet" href="/assets/admin/offer-service-groups.css?v=<?= substr(hash_file('sha256',dirname(__DIR__,4).'/public/assets/admin/offer-service-groups.css'),0,12) ?>">
<?php if($serviceGroupUi['canEdit']): ?>
<div class="wc-actionbar uk-margin-top">
    <p class="w-small w-muted">Bausteine am Griff in eine Leistungsgruppe ziehen oder „Gruppe zuordnen“ verwenden.</p>
</div>
<form method="post" action="/system/offers/service-groups" data-service-group-form hidden>
    <?= csrf_field() ?><?= \App\Views\OfferServiceGroupForms::fields($serviceGroupForms ?? null, (int)$o['id'], (string)$serviceGroupUi['revision']) ?><input type="hidden" name="offer_id" value="<?= (int)$o['id'] ?>"><input type="hidden" name="revision" value="<?= e($serviceGroupUi['revision']) ?>">
    <input type="hidden" name="action"><input type="hidden" name="block_id"><input type="hidden" name="group_id"><input type="hidden" name="before_id"><input type="hidden" name="target_id"><input type="hidden" name="position">
</form>
<p class="w-small" role="status" aria-live="polite" data-service-group-status></p>
<?php foreach($serviceGroupUi['deleted'] as $deleted): ?>
<form method="post" action="/system/offers/service-groups" class="wc-actionbar uk-margin-small-top">
    <?= csrf_field() ?><?= \App\Views\OfferServiceGroupForms::fields($serviceGroupForms ?? null, (int)$o['id'], (string)$serviceGroupUi['revision']) ?><input type="hidden" name="offer_id" value="<?= (int)$o['id'] ?>"><input type="hidden" name="revision" value="<?= e($serviceGroupUi['revision']) ?>">
    <input type="hidden" name="action" value="restore"><input type="hidden" name="undo_token" value="<?= e($deleted['service_group_deleted_token']) ?>">
    <span><?= e($deleted['title']) ?> wurde entfernt.</span><button class="uk-button uk-button-default uk-button-small" type="submit">Löschen rückgängig machen</button>
</form>
<?php endforeach ?>
<script src="/assets/admin/offer-service-groups.js?v=<?= substr(hash_file('sha256',dirname(__DIR__,4).'/public/assets/admin/offer-service-groups.js'),0,12) ?>" defer></script>
<?php endif ?>
