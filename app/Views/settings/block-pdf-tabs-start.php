<?php declare(strict_types=1);
if (!empty($pdfTemplatePanel['notice'])) {
    echo '<p class="uk-alert-primary">'.e($pdfTemplatePanel['notice']).'</p>';
} else {
    $pdfSelected = (int)$pdfTemplatePanel['selected'];
    echo '<div id="block-pdf-settings" data-block-pdf-tabs><div class="w-tabs-shell"><nav class="w-tabs-nav wc-tenant-switcher" role="tablist" aria-label="Bausteineinstellungen">';
    $pdfTabs = [0=>'Grunddaten'];
    foreach ($pdfTemplatePanel['templates'] as $pdfTemplate) $pdfTabs[(int)$pdfTemplate['id']] = (string)$pdfTemplate['name'];
    foreach ($pdfTabs as $pdfTabId=>$pdfTabName) {
        $active = $pdfSelected === $pdfTabId;
        echo '<a class="w-tab-button wc-tabs__item" id="block-pdf-tab-'.$pdfTabId.'" role="tab" aria-controls="block-pdf-panel-'.$pdfTabId.'" aria-selected="'.($active?'true':'false').'" tabindex="'.($active?'0':'-1').'"'.($active?' aria-current="page"':'').' href="/system/offers/blocks/?edit='.(int)$editBlock['id'].'&amp;pdf_template='.$pdfTabId.'#block-pdf-settings" data-pdf-tab="'.$pdfTabId.'">'.e($pdfTabName).'</a>';
    }
    echo '</nav></div><div id="block-pdf-panel-0" role="tabpanel" aria-labelledby="block-pdf-tab-0"'.($pdfSelected !== 0?' hidden':'').'>';
}
