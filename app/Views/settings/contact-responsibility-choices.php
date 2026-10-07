<?php declare(strict_types=1); ?>
<div class="w-area-assignment-choices">
<?php foreach ($people as $person): $personId = (int)$person['id']; ?>
    <label class="w-area-assignment-choice"><input class="uk-checkbox" type="checkbox" name="<?= e($inputName) ?>[]" value="<?= $personId ?>"<?= in_array($personId, $selectedIds, true) ? ' checked' : '' ?>><span><strong><a href="/system/settings/contacts?<?= e($contactTenantQuery) ?>edit=contact&amp;id=<?= $personId ?>#contact-editor" target="_blank" rel="noopener" title="Ansprechpartner in neuem Tab bearbeiten"><?= e(\App\Services\PersonNameService::admin($person)) ?></a></strong><small><?= e(implode(' · ', array_filter([(string)($person['contact_role_name'] ?? ''), (string)($person['function_title'] ?? $person['role_title'] ?? ''), (string)($person['email'] ?? '')]))) ?></small></span></label>
<?php endforeach; ?>
</div>
