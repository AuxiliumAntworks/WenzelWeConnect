<?php
declare(strict_types=1);

use App\Services\SpotPriceRequestService;

$title = trim((string)($r['title'] ?? ''));
$automaticTitle = SpotPriceRequestService::titleFromPayload(['type'=>$r['request_type'] ?? 'ltl'] + $payload);
$customTitle = $title !== '' && $title !== $automaticTitle && $title !== 'Preisanfrage' ? $title : '';
$routeParts = explode(' → ', $routeLabel, 2);
?>
<section class="wc-focus-surface" aria-labelledby="price-request-summary-title">
    <div class="wc-focus-surface__main">
        <div class="wc-focus-surface__content uk-text-break">
            <div class="wc-focus-surface__badges">
                <span class="wc-badge wc-badge--primary"><?= e($statusLabel) ?></span>
                <span class="wc-badge wc-badge--neutral"><?= e($typeLabel) ?></span>
            </div>
            <h2 class="wc-focus-surface__title" id="price-request-summary-title">Preisanfrage #<?= (int)$id ?></h2>
            <?php if ($customTitle !== ''): ?>
                <p class="wc-focus-surface__summary uk-margin-remove-bottom"><?= e($customTitle) ?></p>
            <?php endif; ?>
        </div>
        <div class="wc-focus-surface__content" aria-label="Antwortübersicht">
            <div class="wc-focus-surface__eyebrow">Antworten</div>
            <strong class="wc-focus-surface__summary"><?= e($priceLabel) ?></strong>
            <div class="wc-focus-surface__meta"><?= e($responseCounts['rejected'].' abgelehnt · '.$responseCounts['pending'].' offen') ?></div>
        </div>
    </div>
    <?php if (count($routeParts) === 2): ?>
        <dl class="w-spot-request-route uk-text-break uk-margin-remove">
            <div><dt>Von</dt><dd><?= e($routeParts[0]) ?></dd></div>
            <div><dt>Nach</dt><dd><?= e($routeParts[1]) ?></dd></div>
        </dl>
    <?php else: ?>
        <p class="wc-focus-surface__summary uk-margin-remove uk-text-break"><?= e($routeLabel !== '' ? $routeLabel : 'Relation noch nicht vollständig angegeben') ?></p>
    <?php endif; ?>
</section>
