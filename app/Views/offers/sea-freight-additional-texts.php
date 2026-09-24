<?php declare(strict_types=1); ?>
<div class="uk-width-1-1">
    <details class="wc-accordion" data-block-details="additional-texts">
        <summary class="wc-accordion__summary">
            <span class="wc-accordion__icon" uk-icon="file-edit" aria-hidden="true"></span>
            <span class="wc-accordion__title">Zusatzinformationen</span>
            <span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span>
        </summary>
        <div class="wc-accordion__body">
            <p class="w-small w-muted">Minitabelle im Angebot/PDF: Spalten mit <code>|</code> trennen, zum Beispiel <code>Leistung | Preis</code>. Jede neue Zeile ergibt eine Tabellenzeile.</p>
            <div class="wc-field">
                <label for="blockContent">Einleittext</label>
                <textarea id="blockContent" class="uk-textarea js-offer-block-content" rows="5" name="content"<?= \App\Services\EditorVariableCatalogService::attributes('offer-text') ?>><?= e((string)($block['content'] ?? '')) ?></textarea>
                <div class="w-small w-muted">Erscheint im Angebot vor den Seefrachtdaten.</div>
            </div>
            <div class="wc-field uk-margin-top">
                <label for="blockPostContent">Ausleittext</label>
                <textarea id="blockPostContent" class="uk-textarea" rows="5" name="post_content"<?= \App\Services\EditorVariableCatalogService::attributes('offer-text') ?>><?= e((string)($blockData['post_content'] ?? '')) ?></textarea>
                <div class="w-small w-muted">Erscheint im Angebot nach den Seefrachtdaten.</div>
            </div>
        </div>
    </details>
</div>
