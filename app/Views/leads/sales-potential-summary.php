<?php declare(strict_types=1);
if(!($salesPotential['ready']??false))return;
$summary=\App\Services\LeadSalesPotentialService::summary($salesPotential);
?>
<div class="w-lead-master-subhead">Verkaufschance</div>
<div class="w-lead-detail-grid w-lead-detail-grid--master">
<div class="w-lead-detail-box"><div class="w-lead-detail-box-label">Als Verkaufschance gekennzeichnet</div><div class="w-lead-detail-box-value"><?= e($summary['opportunity']) ?></div></div>
<div class="w-lead-detail-box"><div class="w-lead-detail-box-label">Abschlusswahrscheinlichkeit</div><div class="w-lead-detail-box-value"><?= e($summary['probability']) ?></div></div>
<div class="w-lead-detail-box"><div class="w-lead-detail-box-label">Erwarteter Umsatz</div><div class="w-lead-detail-box-value"><?= e($summary['revenue']) ?></div></div>
<div class="w-lead-detail-box"><div class="w-lead-detail-box-label">Art der Angebote</div><div class="w-lead-detail-box-value"><?= e($summary['types']) ?></div></div>
</div>
