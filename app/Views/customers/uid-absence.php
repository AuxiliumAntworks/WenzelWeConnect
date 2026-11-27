<?php
$uidAbsenceReason = (string)($customer['uid_absence_reason'] ?? '');
$uidRequired = !$id || trim((string)($customer['uid_number'] ?? '')) !== '' || $uidAbsenceReason !== '';
?>
<div class="wc-field" data-customer-uid-policy data-uid-required="<?= $uidRequired ? '1' : '0' ?>">
    <label for="customerUidAbsenceReason">UID / Ausnahmegrund</label>
    <select class="uk-select" id="customerUidAbsenceReason" name="uid_absence_reason">
        <option value="">UID vorhanden</option>
        <?php foreach (\App\Services\CustomerVatRequirementService::reasons() as $value => $label): ?>
        <option value="<?= e($value) ?>" <?= $uidAbsenceReason === $value ? 'selected' : '' ?>>Keine UID – <?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <p class="w-small w-muted uk-margin-small-top">Bei Neuanlage ist eine UID erforderlich. Liegt keine UID vor, wählen Sie den zutreffenden Ausnahmegrund.</p>
</div>
<script src="/assets/admin/customer-creation-validation.js?v=<?= \e(substr((string)hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/customer-creation-validation.js'), 0, 16)) ?>" defer></script>
