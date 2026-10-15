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
    <?php if (!empty($pdfTemplatePanel['salesMailReady'])): ?>
    <div class="wc-field">
        <label class="wc-field__label" for="pdf-sales-order-mail-<?= $pdfId ?>">Vertriebs-Auftragsmail vorauswählen</label>
        <select class="wc-select" id="pdf-sales-order-mail-<?= $pdfId ?>" name="sales_order_mail_default">
            <option value="1"<?= selected((int)($pdfTemplate['pdf_sales_order_mail_default']??0),1) ?>>Aktiviert</option>
            <option value="0"<?= selected((int)($pdfTemplate['pdf_sales_order_mail_default']??0),0) ?>>Deaktiviert</option>
        </select>
    </div>
    <div class="wc-field">
        <label class="wc-field__label" for="pdf-sales-mail-position-<?= $pdfId ?>">Vertriebs-Auftragsmail ausgeben</label>
        <select class="wc-select" id="pdf-sales-mail-position-<?= $pdfId ?>" name="sales_order_mail_position">
            <?php foreach (\App\Services\OfferSalesOrderMailService::POSITIONS as $value=>$label): ?>
            <option value="<?= e($value) ?>"<?= selected($pdfTemplate['pdf_sales_order_mail_position']??'booking',$value) ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php endif; ?>
    <?php if (!empty($pdfTemplatePanel['contactDefaultsReady'])):
        $contactDefaults=\App\Services\OfferContactPdfDefaults::values($pdfTemplate['pdf_contact_defaults_json']??null);
        foreach (\App\Services\OfferContactPdfDefaults::LABELS as $key=>$label): ?>
    <div class="wc-field">
        <label class="wc-field__label" for="pdf-contact-default-<?= $pdfId ?>-<?= e($key) ?>"><?= e($label) ?></label>
        <select class="wc-select" id="pdf-contact-default-<?= $pdfId ?>-<?= e($key) ?>" name="contact_defaults[<?= e($key) ?>]">
            <?php foreach ([''=>'Bisherige Vorgabe','1'=>'Aktiviert','0'=>'Deaktiviert'] as $value=>$text): ?>
            <option value="<?= e((string)$value) ?>"<?= selected((string)($contactDefaults[$key]??''),(string)$value) ?>><?= e($text) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php endforeach; ?>
    <div class="wc-field">
        <label class="wc-field__label" for="pdf-processor-label-<?= $pdfId ?>">Innendienst-Bezeichnung im Ansprechpartner-Baustein</label>
        <input class="wc-input" id="pdf-processor-label-<?= $pdfId ?>" name="contact_defaults[processor_label]" maxlength="160" value="<?= e($contactDefaults['processor_label']??'') ?>" placeholder="Innendienst">
    </div>
    <div class="wc-field">
        <label class="wc-field__label" for="pdf-cover-processor-label-<?= $pdfId ?>">Innendienst-Bezeichnung am Deckblatt</label>
        <input class="wc-input" id="pdf-cover-processor-label-<?= $pdfId ?>" name="contact_defaults[cover_processor_label]" maxlength="160" value="<?= e($contactDefaults['cover_processor_label']??'') ?>" placeholder="Innendienst">
    </div>
    <?php endif; ?>
</div>
