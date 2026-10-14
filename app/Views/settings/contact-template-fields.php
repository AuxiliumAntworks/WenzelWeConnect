<?php declare(strict_types=1); ?>
<div class="wc-form-grid">
    <?php if (!empty($pdfTemplatePanel['companyReady'])): ?>
    <div class="wc-field">
        <label class="wc-field__label" for="pdf-company-section-<?= $pdfId ?>">Unternehmensabschnitt im PDF</label>
        <select class="wc-select" id="pdf-company-section-<?= $pdfId ?>" name="company_section_enabled">
            <option value="1"<?= selected(\App\Services\OfferPdfCompanySection::enabled($pdfTemplate),true) ?>>Anzeigen</option>
            <option value="0"<?= selected(\App\Services\OfferPdfCompanySection::enabled($pdfTemplate),false) ?>>Ausblenden</option>
        </select>
    </div>
    <?php endif; ?>
    <?php if (!empty($pdfTemplatePanel['contactsReady'])): ?>
    <div class="wc-field">
        <label class="wc-field__label" for="pdf-contact-blocks-<?= $pdfId ?>">Kontaktbausteine im PDF</label>
        <select class="wc-select" id="pdf-contact-blocks-<?= $pdfId ?>" name="contact_blocks_mode" aria-describedby="pdf-contact-help-<?= $pdfId ?>">
            <?php foreach (\App\Services\OfferPdfContactVisibility::OPTIONS as $value=>$label): ?>
                <option value="<?= e($value) ?>"<?= selected(\App\Services\OfferPdfContactVisibility::mode($pdfTemplate),$value) ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
        <p id="pdf-contact-help-<?= $pdfId ?>" class="w-small w-muted">Gilt für alle Kontaktbausteine einschließlich Unternehmensabschnitt in neu erzeugten PDFs dieser Vorlage. Die Bausteine bleiben in der Angebotsbearbeitung erhalten.</p>
    </div>
    <?php endif; ?>
</div>
