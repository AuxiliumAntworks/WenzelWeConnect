<?php
$blockId=(int)$b['id'];
foreach (['up'=>['↑','nach oben'], 'down'=>['↓','nach unten']] as $direction=>[$symbol,$label]):
    $allowed=!empty($arrowDirections[$blockId][$direction]);
    $title=trim((string)$b['title']).' '.$label;
?>
<form method="post" action="/system/offers/service-groups">
    <?= csrf_field() ?><?= \App\Views\OfferServiceGroupForms::fields($serviceGroupForms ?? null, (int)$o['id'], (string)$serviceGroupUi['revision']) ?>
    <input type="hidden" name="offer_id" value="<?= (int)$o['id'] ?>">
    <input type="hidden" name="action" value="move_arrow">
    <input type="hidden" name="revision" value="<?= e($serviceGroupUi['revision']) ?>">
    <input type="hidden" name="block_id" value="<?= $blockId ?>">
    <button type="submit" class="uk-button uk-button-default uk-button-small w-icon-button" name="direction" value="<?= $direction ?>" title="<?= e($title) ?>" aria-label="<?= e($title) ?>"<?= $allowed?'':' disabled' ?>><?= $symbol ?></button>
</form>
<?php endforeach; ?>
