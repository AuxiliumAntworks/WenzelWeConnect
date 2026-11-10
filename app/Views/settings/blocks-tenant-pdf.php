<?php declare(strict_types=1);
// Paket C-II-c2b (decision T6, 06.11.2026): a further tenant's workspace shows only its own PDF templates, reached
// through the blocks that carry template settings. Shared components only; the PDF tabs and forms are the existing
// partials of the block library (block-pdf-tabs-end.php).
use App\Admin\Ui;
page_back_action('/system/settings/offers', 'Zurück zu den Einstellungen');
page_start('Angebotsbausteine', 'PDF-Vorlagen des Mandanten: Deckblatt, Einleitung und Ansprechpartner je Vorlage einstellen.'); alert_saved();
echo '<div class="wc-stack wc-stack--vertical">';
if ($editBlock) {
    echo '<section class="wc-section" id="block-pdf-settings"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">'.e($editBlock['name']).'</h2></div></header><div class="wc-section__body wc-stack wc-stack--vertical">';
    if (!empty($pdfTemplatePanel['notice'])) {
        echo Ui::alert((string)$pdfTemplatePanel['notice'], 'info', 'PDF-Vorlagen');
    } elseif (empty($pdfTemplatePanel['templates'])) {
        echo Ui::emptyState('Noch keine eigenen PDF-Vorlagen', 'Eigene Jahres- und Tagespreisofferte entstehen mit „Startwerte übernehmen“.', 'file-pdf');
    } else {
        $pdfSelected = (int)$pdfTemplatePanel['selected'];
        echo '<div data-block-pdf-tabs><div class="w-tabs-shell"><nav class="w-tabs-nav wc-tenant-switcher" role="tablist" aria-label="PDF-Vorlagen">';
        foreach ($pdfTemplatePanel['templates'] as $pdfTemplate) {
            $pdfTabId = (int)$pdfTemplate['id'];$active = $pdfSelected === $pdfTabId;
            echo '<a class="w-tab-button wc-tabs__item" id="block-pdf-tab-'.$pdfTabId.'" role="tab" aria-controls="block-pdf-panel-'.$pdfTabId.'" aria-selected="'.($active?'true':'false').'" tabindex="'.($active?'0':'-1').'"'.($active?' aria-current="page"':'').' href="/system/offers/blocks/?edit='.(int)$editBlock['id'].'&amp;pdf_template='.$pdfTabId.'#block-pdf-settings">'.e((string)$pdfTemplate['name']).'</a>';
        }
        // block-pdf-tabs-end.php closes the (here empty) basic-data panel of the library editor first.
        echo '</nav></div><div id="block-pdf-panel-0" role="tabpanel" hidden>';
        require __DIR__.'/block-pdf-tabs-end.php';
    }
    echo '</div></section>';
}
echo '<section class="wc-section"><header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Bausteine mit PDF-Vorlageneinstellungen</h2></div></header><div class="wc-section__body">';
if (!$blocks) {
    echo Ui::emptyState('Keine Bausteine', 'Es gibt keine aktiven Bausteine mit PDF-Vorlageneinstellungen.', 'list');
} else {
    echo '<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th scope="col">Baustein</th><th scope="col">Aktion</th></tr></thead><tbody>';
    foreach ($blocks as $block) {
        $current = $editBlock && (int)$editBlock['id'] === (int)$block['id'];
        echo '<tr'.($current?' aria-current="true"':'').'><td data-label="Baustein">'.e((string)$block['name']).'</td><td data-label="Aktion">'.Ui::button('Bearbeiten', '/system/offers/blocks/?edit='.(int)$block['id'].'#block-pdf-settings', $current ? 'primary' : 'secondary', 'pencil').'</td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div></section></div>';
page_end();
