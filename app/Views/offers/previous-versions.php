<?php declare(strict_types=1); ?>
<div id="offer-previous-versions" uk-modal>
    <div class="uk-modal-dialog uk-modal-body">
        <button class="uk-modal-close-default" type="button" uk-close aria-label="Schließen"></button>
        <h2 class="uk-modal-title">Weitere Angebotsversionen</h2>
        <?php if ($offerPreviousVersionsError): ?>
            <p>Die vorigen Angebote konnten nicht geladen werden. Bitte die Seite erneut laden.</p>
        <?php elseif (!$offerPreviousVersions): ?>
            <p>Keine vorigen Angebote vorhanden.</p>
        <?php else: ?>
            <ul class="uk-list uk-list-divider">
                <?php foreach ($offerPreviousVersions as $previousOffer): ?>
                    <li>
                        <a href="/system/offers/show?id=<?= (int)$previousOffer['id'] ?>"><?= e((string)$previousOffer['offer_number']) ?></a>
                        <div><?= e((string)$previousOffer['title']) ?></div>
                        <small class="w-muted">Version <?= (int)$previousOffer['version_number'] ?> · <?= e($fmtDate($previousOffer['offer_date'] ?? '')) ?></small>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>
