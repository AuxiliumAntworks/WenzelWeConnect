<?php declare(strict_types=1);
if (!($canViewOfferSalesPotential ?? false)) return;
if (!array_key_exists('expected_revenue', $o)) return;
$offerSalesSummary = \App\Services\OfferSalesPotentialService::summary($o);
$canEditOfferSalesPotential = $canEditOfferSalesPotential ?? false;
if ($offerSalesSummary['compact'] === '' && !$canEditOfferSalesPotential) return;
?>
<section id="offer-sales-potential" class="w-offer-action-cluster uk-margin-small-top" aria-labelledby="offer-sales-potential-heading">
    <div>
        <div id="offer-sales-potential-heading" class="w-offer-action-cluster__title"><span uk-icon="future"></span><span>Umsatzplanung</span></div>
        <?php if ($canEditOfferSalesPotential): ?>
        <a class="w-offer-action-button" href="/system/offers/sales-potential?id=<?= (int)$o['id'] ?>"><span uk-icon="pencil"></span><span>Umsatzplanung bearbeiten</span></a>
        <?php endif; ?>
    </div>
    <?php if ($canEditOfferSalesPotential && isset($_GET['sales_potential_saved'])): ?>
    <div class="uk-alert-success uk-margin-small-top" role="status">Umsatzplanung gespeichert.</div>
    <?php endif; ?>
    <?php if ($offerSalesSummary['compact'] !== ''): ?>
    <div class="uk-margin-small-top" style="font-weight:400"><?= e($offerSalesSummary['compact']) ?></div>
    <?php endif; ?>
</section>
