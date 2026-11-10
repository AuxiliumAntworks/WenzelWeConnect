<?php
declare(strict_types=1);

use App\Services\SpotPriceRequestRenderer;
?>
<div class="uk-grid-large uk-margin-top" uk-grid>
    <div class="uk-width-2-3@m">
        <?= SpotPriceRequestRenderer::detailTransportHtml($payload) ?>
        <?= $conversationHtml ?>
        <?php if ($loadSecuringHtml !== ''): ?>
            <div class="uk-card uk-card-default uk-card-body w-card uk-margin-top"><?= $loadSecuringHtml ?></div>
        <?php endif; ?>
    </div>
    <div class="uk-width-1-3@m">
        <div class="w-pr-side-stack">
            <?php if (\App\Tenancy\TenantPriceRequestAccess::display('respond')): ?><?= SpotPriceRequestRenderer::responsePanelHtml($r) ?><?php endif; ?>
            <?= SpotPriceRequestRenderer::dispatchersPanelHtml($r) ?>
            <div class="w-pr-panel">
                <div class="w-pr-panel-head"><div><h3>Kontext</h3><p>Zuordnung und Historie.</p></div></div>
                <div class="w-pr-context-list">
                    <div><span>Kunde</span><strong><?= e(trim((string)($r['customer_name'] ?? '')) !== '' ? (string)$r['customer_name'] : 'ohne Kunde') ?></strong></div>
                    <div><span>Angebot</span><strong><?= e($offerLabel) ?></strong></div>
                    <div><span>Erstellt von</span><strong><?= e((string)($r['created_by_name'] ?? '—')) ?></strong></div>
                    <?php if (trim((string)($r['responded_by_name'] ?? '')) !== ''): ?>
                        <div><span>Letzte Antwort</span><strong><?= e((string)$r['responded_by_name']) ?></strong></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
