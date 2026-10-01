<?php
use App\Services\ApprovalRequirementService;
if(!empty($approvalPolicyAvailable)):
$policyValues=ApprovalRequirementService::values($approvalPolicyRecord);
$displayPolicyValues=array_replace($policyValues,$approvalValues??[]);
?>
<div class="uk-width-1-1">
<h3>Freigabepflicht</h3>
<input type="hidden" name="approval_policy_expected" value="<?= e(json_encode($policyValues,JSON_THROW_ON_ERROR)) ?>">
<div class="wc-form-grid">
<?php foreach(['offers'=>'Angebote','tenders'=>'Ausschreibungen'] as $module=>$label): $field=ApprovalRequirementService::FIELDS[$module]; ?>
<label class="wc-field" for="<?= e($field) ?>"><span class="wc-field__label"><?= e($label) ?></span>
<select class="wc-select" name="<?= e($field) ?>" id="<?= e($field) ?>">
<?php foreach(['inherit'=>$approvalPolicyType==='user'?'Rollenstandard verwenden':($module==='offers'?'Standard: Freigabe erforderlich':'Standard: keine Freigabe erforderlich'),'1'=>'Freigabe erforderlich','0'=>'Keine Freigabe erforderlich'] as $value=>$text): ?>
<option value="<?= e($value) ?>"<?= ($displayPolicyValues[$module]===null?'inherit':(string)$displayPolicyValues[$module])===(string)$value?' selected':'' ?>><?= e($text) ?></option>
<?php endforeach; ?></select></label>
<?php endforeach; ?>
</div>
<p class="wc-field__help">Persönliche Einstellungen haben Vorrang vor Rollenstandards. Versand- und Bearbeitungsrechte gelten weiterhin. Bei Ausschreibungen ist „Keine Freigabe nötig“ immer ausdrücklich zu bestätigen; die Vorgabe kann dort übersteuert werden. Laufende Freigaben werden nicht automatisch aufgehoben.</p>
</div>
<?php endif; ?>
