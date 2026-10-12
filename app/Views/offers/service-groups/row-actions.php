<?php
use App\Services\OfferServiceGroupPolicy as Policy;
$base='/system/offers/service-groups?offer_id='.(int)$o['id'];
$isServiceGroup=Policy::isGroup($b);
$assignUrl=$base.($isServiceGroup?'&action=move_group&group_id=':'&action=assign&block_id=').(int)$b['id'];
?>
<a class="uk-button uk-button-default uk-button-small w-icon-button" href="<?= e($assignUrl) ?>" title="<?= $isServiceGroup?'Leistungsgruppe verschieben':'Gruppe zuordnen' ?>" aria-label="<?= $isServiceGroup?'Leistungsgruppe verschieben':'Gruppe zuordnen' ?>"><span uk-icon="move"></span></a>
