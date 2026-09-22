<?php declare(strict_types=1);
$potentialSummary = \App\Services\OfferSalesPotentialService::summary($offer);
if ($potentialSummary['compact'] === '') return;
?>
<div class="w-offer-list-potential"><span style="font-weight:400"><?= e($potentialSummary['compact']) ?></span></div>
