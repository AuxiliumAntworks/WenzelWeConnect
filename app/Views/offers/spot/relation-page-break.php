<?php
$mode = \App\Services\OfferFreightSpotService::relationPageBreak($row['relation_page_break'] ?? null);
?>
<div class="js-relation-page-break">
    <select class="uk-select uk-form-small" name="<?= e($fieldPrefix) ?>[relation_page_break]" aria-label="Seitenumbruch im PDF" title="Seitenumbruch im PDF">
        <?php foreach (['none'=>'Kein Umbruch', 'before'=>'Vor der Relation', 'after'=>'Nach der Relation', 'both'=>'Vor und nach der Relation'] as $value => $label): ?>
            <option value="<?= e($value) ?>"<?= $mode === $value ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
</div>
