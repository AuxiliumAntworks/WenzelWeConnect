<?php declare(strict_types=1); ?>
<div class="wc-form-grid uk-margin-small-top" data-intermodal-terminal-fields>
    <?php foreach (['from'=>'Startterminal','to'=>'Zielterminal'] as $side=>$label):
        $selectedId=(int)($relation[$side.'_terminal_id'] ?? 0);
        $options=array_column($terminals,'name','id');
        if ($selectedId>0 && !isset($options[$selectedId])) { $options[$selectedId]=isset($relation[$side.'_terminal']['name'])?$relation[$side.'_terminal']['name'].' (gespeichert)':'Terminal #'.$selectedId.' (nicht verfügbar)'; }
        natcasesort($options);
    ?>
    <div class="wc-field"><label><?= e($label) ?> *<select class="uk-select" name="<?= e($base.'['.$side.'_terminal_id]') ?>" required><option value="">Bitte auswählen</option>
        <?php foreach ($options as $id=>$name): ?><option value="<?= (int)$id ?>"<?= selected($selectedId,$id) ?>><?= e($name) ?></option><?php endforeach; ?>
    </select></label></div>
    <?php endforeach; ?>
</div>
