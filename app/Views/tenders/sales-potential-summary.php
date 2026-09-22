<?php
declare(strict_types=1);
if (!($canViewTenderSalesPotential ?? false)) return;
$salesSummary = \App\Services\SalesPotentialValues::summary($t);
$canEditTenderSalesPotential = $canEditTenderSalesPotential ?? false;
if ($salesSummary['compact'] === '' && !$canEditTenderSalesPotential) return;
?>
<section id="tender-sales-potential" class="w-actionbar uk-margin-small-top" aria-labelledby="tender-sales-potential-heading">
    <div>
        <h3 id="tender-sales-potential-heading" class="w-card-title uk-margin-remove">Umsatzplanung</h3>
        <?php if ($salesSummary['compact'] !== ''): ?><div style="font-weight:400"><?= e($salesSummary['compact']) ?></div><?php endif; ?>
        <?php if ($canEditTenderSalesPotential && isset($_GET['sales_potential_saved'])): ?><div class="uk-alert-success" role="status">Umsatzplanung gespeichert.</div><?php endif; ?>
    </div>
    <?php if ($canEditTenderSalesPotential): ?><a class="uk-button uk-button-default uk-button-small" href="/system/tenders/sales-potential?id=<?= (int)$t['id'] ?>"><span uk-icon="pencil"></span> Umsatzplanung bearbeiten</a><?php endif; ?>
</section>
