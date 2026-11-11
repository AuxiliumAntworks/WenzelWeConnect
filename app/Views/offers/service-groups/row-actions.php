<?php
use App\Services\OfferServiceGroupPolicy as Policy;
$isServiceGroup=Policy::isGroup($b);
// Nutzerauftrag 10.11.2026: Im Gruppenkopf entfällt das Verschieben-Symbol; Verschieben über den Griff am Zeilenanfang (Ziehen oder Enter).
if($isServiceGroup)return;
$assignUrl=\App\Views\OfferServiceGroupForms::url($serviceGroupForms ?? null,(int)$o['id'],'assign',(int)$b['id']);
?>
<a class="uk-button uk-button-default uk-button-small w-icon-button" href="<?= e($assignUrl) ?>" title="Gruppe zuordnen" aria-label="Gruppe zuordnen"><span uk-icon="move"></span></a>
