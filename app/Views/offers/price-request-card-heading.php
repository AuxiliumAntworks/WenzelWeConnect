<?php
declare(strict_types=1);

// Automatically generated titles repeat the route. Keep custom titles visible.
$automaticTitle = \App\Services\SpotPriceRequestService::titleFromPayload(['type' => $r['request_type'] ?? 'ltl'] + $payload);
$customTitle = $title !== '' && $title !== $automaticTitle && $title !== 'Preisanfrage' ? $title : '';
$routeParts = explode(' → ', $route, 2);
?>
<div class="w-spot-request-heading">
    <div class="w-spot-request-heading-line">
        <h3 class="w-spot-request-title">Preisanfrage #<?= $id ?></h3>
        <span class="w-spot-request-type"><?= e($typeLabel) ?></span>
        <span class="w-spot-request-pin" data-price-request-pin="<?= $id ?>"></span>
    </div>
    <?php if ($customTitle !== ''): ?>
        <div class="w-spot-request-custom-title"><?= e($customTitle) ?></div>
    <?php endif; ?>
    <?php if (count($routeParts) === 2): ?>
        <dl class="w-spot-request-route">
            <div><dt>Von</dt><dd><?= e($routeParts[0]) ?></dd></div>
            <div><dt>Nach</dt><dd><?= e($routeParts[1]) ?></dd></div>
        </dl>
    <?php else: ?>
        <div class="w-spot-request-sub"><?= e($route !== '' ? $route : 'Relation nicht angegeben') ?></div>
    <?php endif; ?>
</div>
