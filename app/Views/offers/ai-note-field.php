<?php declare(strict_types=1);
if(!array_key_exists('ai_assistant_note',$offer))return;
$legacyAiNote=\App\Services\OfferAiNoteService::legacyCopy((string)($offer['internal_note']??''));
?>
<div class="w-form-section">
<h3 class="w-section-title">KI-Auswertung der Kundenanfrage</h3>
<p class="w-small w-muted">Analyse, Rückfragen und Ursprungsmail aus dem KI-Assistenten. Dieses Feld ist getrennt von der internen Notiz und löst deren Hinweisfenster nicht aus.</p>
<label for="offer-ai-assistant-note">KI-Auswertung</label>
<textarea class="uk-textarea" id="offer-ai-assistant-note" name="ai_assistant_note" rows="10" maxlength="100000" data-editorjs="off" data-plain-text="1"><?= e((string)($offer['ai_assistant_note']??'')) ?></textarea>
<?php if($legacyAiNote!==''): ?>
<p class="w-small">Die interne Notiz enthält noch Text aus einer früheren KI-Erstellung. Sie können ihn hierher kopieren und anschließend beide Felder prüfen. Die interne Notiz wird dabei nicht verändert.</p>
<button class="uk-button uk-button-default uk-button-small" type="button" data-offer-ai-copy<?= trim((string)($offer['ai_assistant_note']??''))!==''?' disabled':'' ?>>Bisherigen KI-Text kopieren</button>
<template data-offer-ai-copy-source><?= e($legacyAiNote) ?></template>
<span class="w-small" role="status" data-offer-ai-copy-status></span>
<script src="/assets/admin/offer-ai-note.js?v=1" defer></script>
<?php endif ?>
</div>
