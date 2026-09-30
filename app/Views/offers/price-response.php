<?php
declare(strict_types=1);
/** @var array $request @var array $form @var string $error */
?>
<div class="w-pr-panel">
    <div class="w-pr-panel-head"><div><h3>Meine Antwort</h3><p>Innendienst oder Disponent entscheidet, ob Positionspreise oder ein Gesamtpreis abgegeben werden.</p></div></div>
    <p><strong>Gewünschte Preisart:</strong> <?= e(\App\Services\SpotPriceResponseService::requestedLabel((array)($request['payload'] ?? []))) ?></p>
    <?php if ($error !== ''): ?><div class="uk-alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
    <form method="post" action="/system/offers/price-requests/respond" data-price-response>
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int)$request['id'] ?>">
        <input type="hidden" name="response_fingerprint" value="<?= e($form['fingerprint']) ?>">
        <div class="uk-margin-small">
            <label for="response-status">Status</label>
            <select class="uk-select" name="response_status" id="response-status">
                <?php foreach (\App\Services\SpotPriceRequestService::responseStatuses() as $value => $label): ?>
                    <option value="<?= e($value) ?>"<?= selected($form['status'], $value) ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="uk-margin-small">
            <label for="response-price-mode">Preisart der Antwort</label>
            <select class="uk-select" name="response_price_mode" id="response-price-mode">
                <option value="positions"<?= selected($form['mode'], 'positions') ?>>Positionspreise</option>
                <option value="total"<?= selected($form['mode'], 'total') ?>>Gesamtpreis</option>
            </select>
        </div>
        <p class="w-small w-muted">Der Gesamtpreis ist direkt eingebbar und wird intern auf die Positionen verteilt. Alternativ berechnen Positionspreise × Anzahl den Gesamtpreis. Bei Preisart „Gesamtpreis“ zeigt das Angebot ausschließlich den Gesamtpreis; einzelne Positionen können nicht separat beauftragt werden.</p>
        <?php foreach ($form['rows'] as $row): $fieldId = 'response-position-'.str_replace('.', '-', $row['key']); ?>
            <div class="uk-margin-small">
                <label for="<?= e($fieldId) ?>"><?= e($row['label']) ?> · <?= e((string)$row['quantity']) ?> × <?= e($row['unit']) ?></label>
                <div class="w-small w-muted"><?= e($row['route']) ?></div>
                <input class="uk-input uk-text-right" id="<?= e($fieldId) ?>" name="response_position_prices[<?= e($row['key']) ?>]" value="<?= e($row['price']) ?>" data-response-position data-quantity="<?= e((string)$row['quantity']) ?>" inputmode="decimal" placeholder="Einzelpreis, z. B. 85,00 EUR">
            </div>
        <?php endforeach; ?>
        <div class="uk-margin-small">
            <label for="response-price" data-response-total-label>Gesamtpreis / Summe der Positionspreise</label>
            <input class="uk-input uk-text-right" id="response-price" name="response_price" value="<?= e($form['price']) ?>" inputmode="decimal" placeholder="z. B. 850,00 EUR">
            <div class="w-small w-muted" data-response-calculation aria-live="polite"></div>
        </div>
        <div class="uk-margin-small">
            <label for="response-note">Antwort / Notiz</label>
            <textarea class="uk-textarea" data-editorjs="off" rows="5" name="response_note" id="response-note"><?= e($form['note']) ?></textarea>
        </div>
        <div class="uk-text-right"><button class="uk-button w-primary"><span uk-icon="check"></span> Meine Antwort speichern</button></div>
    </form>
</div>
<script src="/assets/admin/price-request-response.js?v=2" defer></script>
