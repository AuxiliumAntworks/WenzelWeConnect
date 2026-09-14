<?php declare(strict_types=1); ?>
<div class="wc-stack wc-stack--vertical" data-ftl-additional-stop>
    <div class="wc-form-grid">
        <?php foreach (['name'=>'Firma / Bezeichnung','street'=>'Straße','zip'=>'PLZ','city'=>'Ort','country'=>'Land','notes'=>'Hinweis'] as $field=>$label): $fieldId='intermodal-additional-'.$type.'-'.$stopIndex.'-'.$field; ?>
        <div class="wc-field<?= in_array($field,['zip','city','country'],true)?' wc-form-grid__third':($field==='notes'?' wc-form-grid__full':'') ?>">
            <label for="<?= e($fieldId) ?>"><?= e($label) ?></label>
            <?php if ($field==='country'): $stopCountries=$countries;if (!empty($additional['country']) && !isset($stopCountries[$additional['country']])) { $stopCountries[$additional['country']]=$additional['country']; } ?>
            <select class="uk-select" id="<?= e($fieldId) ?>" name="intermodal_additional_<?= e($type) ?>[<?= e((string)$stopIndex) ?>][country]">
                <?php foreach ($stopCountries as $code=>$label): ?><option value="<?= e($code) ?>"<?= selected($additional['country'] ?? 'AT',$code) ?>><?= e($label) ?></option><?php endforeach; ?>
            </select>
            <?php else: ?><input class="uk-input" id="<?= e($fieldId) ?>" name="intermodal_additional_<?= e($type) ?>[<?= e((string)$stopIndex) ?>][<?= e($field) ?>]" value="<?= e($additional[$field] ?? '') ?>"><?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <div class="w-actions"><button class="uk-button uk-button-default" type="button" data-ftl-stop-up aria-label="Adresse nach oben">↑</button><button class="uk-button uk-button-default" type="button" data-ftl-stop-down aria-label="Adresse nach unten">↓</button><button class="uk-button uk-button-default" type="button" data-ftl-stop-remove>Adresse entfernen</button></div>
</div>
