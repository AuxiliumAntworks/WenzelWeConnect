<?php declare(strict_types=1); $aiConfigured = \App\Services\ContactSignatureAiService::configured(); ?>
<div class="uk-margin-small-top">
    <button class="uk-button uk-button-default uk-button-small" type="button" data-signature-ai
        data-signature-endpoint="<?= e($signatureEndpoint) ?>"<?= $aiConfigured ? '' : ' disabled' ?>>Mit OpenAI erkennen</button>
    <p class="w-small w-muted uk-margin-small-top">Dabei wird nur der eingefügte Text an OpenAI übertragen. Nur leere Kontaktfelder werden ergänzt. Bitte die Vorschläge vor dem Speichern prüfen.</p>
    <?php if (!$aiConfigured): ?>
        <p class="w-small w-muted">OpenAI ist noch nicht eingerichtet. Die lokale Signaturerkennung bleibt verfügbar.</p>
    <?php endif; ?>
</div>
