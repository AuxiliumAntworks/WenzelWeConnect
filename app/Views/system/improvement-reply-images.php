<?php declare(strict_types=1); ?>
<div class="uk-width-1-1" data-reply-images>
<?php if ($replyImagesReady): ?>
    <label class="uk-form-label" for="replyImages">Bilder hinzufügen</label>
    <input class="uk-input" style="height:auto;padding:8px" type="file" id="replyImages" name="reply_images[]" accept="image/png,image/jpeg,image/webp" multiple aria-describedby="replyImagesHelp">
    <p id="replyImagesHelp" class="w-small w-muted uk-margin-small-top">Bild kopieren und im Nachrichtenfeld mit Strg+V / ⌘V einfügen oder Dateien auswählen. Höchstens 5 Bilder, je 5 MB, zusammen 10 MB (PNG, JPEG, WebP). Die Bilder werden als E-Mail-Anhänge mitgesendet.</p>
    <p data-image-error role="alert" class="uk-text-danger" hidden></p>
    <div data-image-previews class="uk-flex uk-flex-wrap" style="gap:12px" aria-live="polite"></div>
    <script src="/assets/admin/improvement-reply-images.js?v=1" defer></script>
<?php else: ?>
    <p class="w-small w-muted">Bilder können nach Installation der Datenbankmigration 322 hinzugefügt werden.</p>
<?php endif; ?>
</div>
