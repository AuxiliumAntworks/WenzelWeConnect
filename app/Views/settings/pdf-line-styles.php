<?php /** Named strokes in the existing Design & PDF settings form. */ ?>
<h3 class="wc-card__title">Linienarten</h3>
<?php foreach (\App\Services\PdfLineStyleService::NAMES as $lineId=>$lineName): ?>
<h4><?= e($lineName) ?></h4>
<div class="wc-form-grid">
    <?php foreach (['color'=>'Farbe','width_mm'=>'Stärke (mm)'] as $suffix=>$label):
        $key='pdf_line_'.$lineId.'_'.$suffix;
        $field=\App\Services\PdfLineStyleService::fields()[$key]; ?>
    <div class="wc-field">
        <label class="wc-field__label" for="design-parameter-<?= e($key) ?>"><?= e($label) ?></label>
        <div><input class="wc-input<?= $suffix==='color'?' wc-color-input':'' ?>" id="design-parameter-<?= e($key) ?>" name="<?= e($key) ?>" type="<?= $suffix==='color'?'color':'text' ?>"<?= $suffix==='color'?'':' inputmode="decimal"' ?> value="<?= e($offerValue($key,$field['default'])) ?>"></div>
        <div data-design-source-container><?php if ($suffix==='width_mm'): ?><small class="wc-field__help">0,05 bis 3 mm</small><?php else: ?><small class="wc-field__help">Durchgezogene Linie</small><?php endif; ?></div>
    </div>
    <?php endforeach; ?>
</div>
<?php endforeach; ?>
