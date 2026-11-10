<?php declare(strict_types=1);
use App\Services\IntermodalRelationData as RelationData;
$name=$base.'[prices]['.$row.']';
?>
<tr data-intermodal-price-row>
    <td data-label="Gewicht"><input class="uk-input" aria-label="Gewicht" maxlength="<?= RelationData::MAX_WEIGHT ?>" placeholder="z. B. bis 24 t" name="<?= e($name) ?>[weight]" value="<?= e((string)($price['weight'] ?? '')) ?>"></td>
    <td data-label="Fixplatz"><select class="uk-select" aria-label="Fixplatz" name="<?= e($name) ?>[fixed_slot]" data-intermodal-fixed-slot>
        <option value="0"<?= selected((string)$price['fixed_slot'],'0') ?>>ohne Fixplatz</option>
        <option value="1"<?= selected((string)$price['fixed_slot'],'1') ?>>mit Fixplatz</option>
    </select></td>
    <td data-label="Zustand"><select class="uk-select" aria-label="Zustand" name="<?= e($name) ?>[load_state]">
        <?php foreach (RelationData::LOAD_STATES as $code=>$label): ?><option value="<?= e($code) ?>"<?= selected((string)$price['load_state'],$code) ?>><?= e($label) ?></option><?php endforeach; ?>
    </select></td>
    <td data-label="Preis €"><input class="uk-input uk-text-right" aria-label="Preis in Euro" inputmode="decimal" maxlength="40" placeholder="z. B. 1.250,00" name="<?= e($name) ?>[price]" value="<?= e((string)$price['price']) ?>"></td>
    <td data-label="Aktion"><button type="button" class="uk-button uk-button-default uk-button-small" data-intermodal-remove-row aria-label="Preis entfernen">Entfernen</button></td>
</tr>
