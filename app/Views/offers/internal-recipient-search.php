<?php declare(strict_types=1); ?>
<link rel="stylesheet" href="/assets/admin/offer-mail-recipient-search.css?v=1">
<div class="uk-width-1-1" data-offer-recipient-search>
    <label for="offerRecipientSearch">Benutzer suchen</label>
    <input class="uk-input" type="search" id="offerRecipientSearch" placeholder="Name oder E-Mail-Adresse …" autocomplete="off" aria-controls="offerRecipientResults" aria-describedby="offerRecipientSearchInfo">
    <div class="w-small w-muted uk-margin-small-top" id="offerRecipientSearchInfo" role="status" aria-live="polite">Benutzer auswählen, um die E-Mail-Adresse als Empfänger zu übernehmen.</div>
    <div class="w-offer-recipient-results" id="offerRecipientResults">
        <?php foreach ($internalRecipients as $recipient): ?>
            <button type="button" class="w-offer-recipient-choice" data-recipient-email="<?= e($recipient['email']) ?>" data-recipient-name="<?= e($recipient['name']) ?>">
                <strong><?= e($recipient['name']) ?></strong><span><?= e($recipient['email']) ?></span>
            </button>
        <?php endforeach; ?>
    </div>
    <p class="w-small w-muted" data-recipient-empty<?= $internalRecipients ? ' hidden' : '' ?>>Keine passenden aktiven Benutzer mit E-Mail-Adresse gefunden.</p>
</div>
<script src="/assets/admin/offer-mail-recipient-search.js?v=1" defer></script>
