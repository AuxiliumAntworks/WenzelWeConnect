<?php declare(strict_types=1);
if (empty($pdfTemplatePanel['notice'])) {
    echo '</div>';
    foreach ($pdfTemplatePanel['templates'] as $pdfTemplate) {
        $pdfId = (int)$pdfTemplate['id'];
        $pdfMode = \App\Services\OfferPdfTemplateLayout::mode($pdfTemplate);
        echo '<section id="block-pdf-panel-'.$pdfId.'" role="tabpanel" aria-labelledby="block-pdf-tab-'.$pdfId.'"'.($pdfSelected !== $pdfId?' hidden':'').' class="w-form-panel uk-margin-bottom">';
        echo '<h3 class="w-section-title">'.e($editBlock['name']).' · '.e($pdfTemplate['name']).'</h3><p class="w-small w-muted">'.e($pdfTemplate['owner_name'] ?? '').(empty($pdfTemplate['is_active'])?' · Vorlage inaktiv':'').'</p>';
        echo '<form method="post" action="/system/settings/blocks/pdf-layout" data-pdf-template-form>'.csrf_field();
        foreach ($pdfTemplate['form'] as $key=>$value) echo '<input type="hidden" name="'.e($key).'" value="'.e($value).'">';
        if (\App\Services\OfferContactBlockService::isGroup($editBlock)) {
            echo '<input type="hidden" name="cover_intro_mode" value="'.e($pdfMode).'">';
            echo (new \App\Views\ViewRenderer())->render('settings/contact-template-fields',compact('pdfTemplate','pdfId','pdfTemplatePanel'));
        } elseif (\App\Services\OfferBlockEditorRegistry::isInterleaf($editBlock)) {
            echo '<input type="hidden" name="cover_intro_mode" value="'.e($pdfMode).'">';
            echo (new \App\Views\ViewRenderer())->render('settings/interleaf-template-fields',compact('pdfTemplate','pdfId','pdfTemplatePanel'));
        } else {
        echo '<div class="uk-grid-small" uk-grid><div class="uk-width-1-2@m"><label for="pdf-cover-intro-'.$pdfId.'">Deckblatt / Einleitung im PDF</label><select class="uk-select" id="pdf-cover-intro-'.$pdfId.'" name="cover_intro_mode">';
        foreach (\App\Services\OfferPdfTemplateLayout::OPTIONS as $value=>$label) echo '<option value="'.e($value).'"'.selected($pdfMode,$value).'>'.e($label).'</option>';
        echo '</select></div><div class="uk-width-1-2@m"><p class="w-small w-muted">Diese Einstellung gilt für Deckblatt und Einleitung in allen neu erzeugten PDFs dieser Vorlage. „Immer“ ist im einzelnen Angebot verbindlich. Gespeicherte Bausteinwerte und bereits erzeugte PDF-Dateien bleiben erhalten.</p></div></div>';
        if (!empty($pdfTemplatePanel['coverReady']) && ($editBlock['code']??'')==='cover.customer') echo (new \App\Views\ViewRenderer())->render('settings/cover-layout-fields',compact('pdfTemplate','pdfId'));
        if (!empty($pdfTemplatePanel['introReady']) && ($editBlock['code']??'')!=='cover.customer') echo (new \App\Views\ViewRenderer())->render('settings/intro-layout-fields',compact('pdfTemplate','pdfId'));
        if (!empty($pdfTemplatePanel['introContentReady']) && \App\Services\OfferPdfDocumentService::isIntroBlock($editBlock)) {
            $introContent = $pdfTemplate['pdf_intro_content'] ?? $editBlock['default_content'] ?? '';
            echo '<div class="uk-margin-top"><label for="pdf-intro-content-'.$pdfId.'">Einleitender Text / Inhalt</label><textarea class="uk-textarea" id="pdf-intro-content-'.$pdfId.'" name="intro_content" rows="7" data-editorjs="on"'.\App\Services\EditorVariableCatalogService::attributes('offer-text').'>'.e((string)$introContent).'</textarea><div class="w-small w-muted">Wird bei neu angelegten Angeboten dieser PDF-Vorlage in den Einleitungsbaustein übernommen. Bereits gespeicherte Angebote bleiben erhalten.</div></div>';
        }
        }
        echo '<div data-pdf-template-status role="status" aria-live="polite"'.(empty($pdfTemplate['error'])?' hidden':'').' class="uk-alert-danger">'.e($pdfTemplate['error'] ?? '').'</div>';
        echo '<div class="uk-margin-top"><button class="uk-button w-primary" type="submit"><span uk-icon="check"></span> Vorlageneinstellung speichern</button></div></form></section>';
    }
    echo '</div><script src="/assets/admin/offer-block-pdf-tabs.js?v='.substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/offer-block-pdf-tabs.js'),0,16).'" defer></script>';
}
