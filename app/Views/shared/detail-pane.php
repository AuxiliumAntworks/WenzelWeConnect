<?php declare(strict_types=1); ?>
<aside class="wc-offer-pane" data-offer-pane="<?= e($paneEntity) ?>" aria-label="<?= e($paneTitle) ?>" tabindex="-1" hidden>
    <div class="wc-offer-pane__fallback" data-offer-pane-fallback>
        <a class="wc-button wc-button--ghost" data-offer-pane-full href="/system/<?= e($paneEntity) ?>" target="_blank" rel="noopener">In neuem Tab öffnen</a>
        <button class="wc-button wc-button--ghost" data-offer-pane-close type="button" aria-label="<?= e($paneTitle) ?> schließen">×</button>
    </div>
    <p class="wc-offer-pane__status" data-offer-pane-status role="status">Details werden geladen …</p>
    <iframe data-wc-offer-frame title="<?= e($paneTitle) ?>" hidden></iframe>
</aside>
