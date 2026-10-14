<?php
use App\Services\OfferServiceGroupPolicy as Policy;
$isServiceGroup=Policy::isGroup($b);
$assignUrl=\App\Views\OfferServiceGroupForms::url($serviceGroupForms ?? null,(int)$o['id'],$isServiceGroup?'move_group':'assign',(int)$b['id']);
?>
<a class="uk-button uk-button-default uk-button-small w-icon-button" href="<?= e($assignUrl) ?>" title="<?= $isServiceGroup?'Leistungsgruppe verschieben':'Gruppe zuordnen' ?>" aria-label="<?= $isServiceGroup?'Leistungsgruppe verschieben':'Gruppe zuordnen' ?>"><span uk-icon="move"></span></a>
