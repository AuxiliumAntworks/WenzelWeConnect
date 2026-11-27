<?php declare(strict_types=1);
// Intermodal-Baustein: bei Direkt nicht Pflicht, nur bei Neutral (Nutzerentscheidungen 27.11.2026); Stern und required schaltet
// intermodal-relations.js. Andere Verwender (Tagespreis) übergeben den Schalter nicht und bleiben unverändert.
$tableOptional=!empty($tableOptional); ?>
<div class="wc-form-grid uk-margin-small-top" data-intermodal-terminal-fields>
    <?php foreach (['from'=>'Startterminal','to'=>'Zielterminal'] as $side=>$label):
        $selectedId=(int)($relation[$side.'_terminal_id'] ?? 0);
        $options=array_column($terminals,'name','id');
        if ($selectedId>0 && !isset($options[$selectedId])) { $options[$selectedId]=isset($relation[$side.'_terminal']['name'])?$relation[$side.'_terminal']['name'].' (gespeichert)':'Terminal #'.$selectedId.' (nicht verfügbar)'; }
        natcasesort($options);
    ?>
    <div class="wc-field"><label><?= e($label) ?> <?= $tableOptional ? '<span data-intermodal-table-optional-mark>*</span>' : '*' ?><select class="uk-select" name="<?= e($base.'['.$side.'_terminal_id]') ?>" required<?= $tableOptional ? ' data-intermodal-table-optional' : '' ?>><option value="">Bitte auswählen</option>
        <?php foreach ($options as $id=>$name): ?><option value="<?= (int)$id ?>"<?= selected($selectedId,$id) ?>><?= e($name) ?></option><?php endforeach; ?>
    </select></label></div>
    <?php endforeach; ?>
</div>
