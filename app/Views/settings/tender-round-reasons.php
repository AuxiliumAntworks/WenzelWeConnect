<?php
$reasonVersion=\App\Services\TenderRoundReasonService::version($reasonRows);
$reasonRows[]=['code'=>'','name'=>'','sort_order'=>100,'is_active'=>1];
$disabledReasons=empty($canEditReasons);
?>
<section class="wc-section uk-margin-top" id="customer-round-reasons" aria-labelledby="round-reasons-title">
<header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title" id="round-reasons-title">Anlässe neuer Kundenrunden</h2></div></header>
<div class="wc-section__body">
<p>Gemeinsame Auswahlwerte für neue Kundenrunden. Bereits angelegte Runden behalten den damals gewählten Anlass.</p>
<?php if($reasonError!==''): ?><div class="uk-alert-danger" role="alert"><?= \e($reasonError) ?></div><?php endif; ?>
<form method="post" action="/system/settings/tender-statuses#customer-round-reasons" class="wc-stack wc-stack--vertical">
<?= \csrf_field() ?><input type="hidden" name="action" value="save_round_reasons"><input type="hidden" name="reason_version" value="<?= \e(is_string($reasonInput['reason_version']??null)?$reasonInput['reason_version']:$reasonVersion) ?>">
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive">
<caption class="uk-hidden-visually">Anlässe für neue Kundenrunden bearbeiten</caption>
<thead><tr><th scope="col" class="uk-width-1-2">Bezeichnung</th><th scope="col">Sortierung</th><th scope="col">Aktiv</th></tr></thead><tbody>
<?php foreach($reasonRows as $i=>$reasonRow):
    $reasonLabel=$reasonRow['code']===''?'Neuer Anlass':$reasonRow['name'];
    if($reasonInput && is_array($reasonInput['reason_code']??null)){
        $submittedIndex=array_search($reasonRow['code'],$reasonInput['reason_code'],true);
        if($submittedIndex!==false){
            foreach(['name'=>'reason_name','sort_order'=>'reason_sort'] as $field=>$inputKey)if(is_scalar($reasonInput[$inputKey][$submittedIndex]??null))$reasonRow[$field]=$reasonInput[$inputKey][$submittedIndex];
            $reasonRow['is_active']=isset($reasonInput['reason_active'][$submittedIndex])?1:0;
        }
    }
?>
<tr>
<td data-label="Bezeichnung"><input type="hidden" name="reason_code[]" value="<?= \e($reasonRow['code']) ?>"><input class="wc-input" name="reason_name[]" aria-label="Bezeichnung: <?= \e($reasonLabel) ?>" value="<?= \e($reasonRow['name']) ?>" placeholder="Neuer Anlass" maxlength="160"<?= $reasonRow['code']!==''?' required':'' ?><?= $disabledReasons?' disabled':'' ?>></td>
<td data-label="Sortierung"><input class="wc-input" type="number" name="reason_sort[]" aria-label="Sortierung: <?= \e($reasonLabel) ?>" value="<?= \e((string)$reasonRow['sort_order']) ?>" min="0" max="10000" required<?= $disabledReasons?' disabled':'' ?>></td>
<td data-label="Aktiv"><label><input class="uk-checkbox" type="checkbox" name="reason_active[<?= $i ?>]" value="1" aria-label="Aktiv: <?= \e($reasonLabel) ?>"<?= (int)$reasonRow['is_active']===1?' checked':'' ?><?= $disabledReasons?' disabled':'' ?>> Aktiv</label></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<div class="wc-actions"><button class="wc-button wc-button--primary" type="submit"<?= $disabledReasons?' disabled':'' ?>>Anlässe speichern</button></div>
</form>
</div></section>
