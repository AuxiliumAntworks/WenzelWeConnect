<?php declare(strict_types=1); ?>
<h3 class="wc-card__title" id="intermodal-icons">Intermodal-Icons</h3>
<p class="wc-field__help">Symbole für den Transportablauf im Angebots-PDF. Das LKW-Symbol gilt für Vor- und Nachlauf, das Lok-Symbol für den Schienenabschnitt. Ohne eigene Datei werden die Standardsymbole verwendet.</p>
<div class="wc-design-grid wc-design-grid--two">
<?php foreach (\App\Services\IntermodalDiagramAssetService::DEFINITIONS as $mode=>$definition):
    $assetKey=$definition['asset']; $fileKey=$definition['file']; $label=$definition['label'];
    $defaultUrl='/assets/pdf/intermodal/'.$mode.'.svg';
    $src=$assetPath($assetKey)!==''?'/system/asset?key='.$assetKey.'&fallback=&v='.rawurlencode((string)($assets[$assetKey]['updated_at'] ?? '')):$defaultUrl;
    if($assetPath($assetKey)!==''&&\App\Tenancy\TenantDesignParameterContext::active())$src=\App\Tenancy\TenantDesignParameterContext::assetUrl($assetKey);
?>
<div class="wc-design-upload wc-destination-icon-setting">
    <div class="wc-destination-icon-preview" id="preview-intermodal-<?= e($mode) ?>"><img src="<?= e($src) ?>" alt="<?= e($label) ?>"></div>
    <label for="design-<?= e($fileKey) ?>"><?= e($label) ?></label>
    <?= \App\Admin\Ui::filePicker($fileKey,'design-'.$fileKey,false,'.svg,.png,.jpg,.jpeg,.webp',['data-preview-target'=>'preview-intermodal-'.$mode]) ?>
    <small>Aktuell: <?= e($assetPath($assetKey,'Standardsymbol aktiv')) ?> · maximal 1 MB. SVG oder Bilddatei, bevorzugt mit transparentem Hintergrund.</small>
    <a href="<?= e($defaultUrl) ?>" download="intermodal-<?= e($mode) ?>.svg">Standardsymbol herunterladen</a>
</div>
<?php endforeach; ?>
</div>
