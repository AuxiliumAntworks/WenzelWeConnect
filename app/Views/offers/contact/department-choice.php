<?php declare(strict_types=1);
$departmentChoices = $offerContactDepartments['options'][$roleKey][$contactId] ?? [];
$selectedDepartment = $offerContactDepartments['selected'][$roleKey][$contactId] ?? (count($departmentChoices)===1 ? (int)$departmentChoices[0]['id'] : 0);
?>
<?php if ($departmentChoices): ?>
<label class="w-offer-department-choice" for="offer-department-<?= e($roleKey) ?>-<?= $contactId ?>">Abteilung im Angebot</label>
<select class="uk-select uk-form-small" id="offer-department-<?= e($roleKey) ?>-<?= $contactId ?>" name="wenzel_contact_departments[<?= e($roleKey) ?>][<?= $contactId ?>]" data-offer-department data-contact-id="<?= $contactId ?>" data-contact-role="<?= e($roleKey) ?>"<?= in_array($contactId,$selectedIds,true) ? ' required' : ' disabled' ?>>
    <?php if (count($departmentChoices)>1): ?><option value="">Bitte Abteilung wählen</option><?php endif; ?>
    <?php foreach ($departmentChoices as $departmentChoice): ?><option value="<?= (int)$departmentChoice['id'] ?>"<?= (int)$departmentChoice['id']===$selectedDepartment ? ' selected' : '' ?>><?= e($departmentChoice['name']) ?></option><?php endforeach; ?>
</select>
<?php endif; ?>
