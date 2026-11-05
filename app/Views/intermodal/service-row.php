<?php declare(strict_types=1);
$name=$base.'[included_services]['.$row.']';
?>
<tr data-intermodal-service-row>
    <td data-label="Anzahl"><input type="hidden" name="<?= e($name) ?>[source_id]" value="<?= e((string)$service['source_id']) ?>" data-intermodal-service-source><input class="uk-input uk-text-right" aria-label="Anzahl" maxlength="20" name="<?= e($name) ?>[quantity]" value="<?= e((string)$service['quantity']) ?>" data-intermodal-service-quantity></td>
    <td data-label="Leistung"><input class="uk-input" aria-label="Leistung" maxlength="300" name="<?= e($name) ?>[text]" value="<?= e((string)$service['text']) ?>" data-intermodal-service-text></td>
    <td data-label="Aktion"><button type="button" class="uk-button uk-button-default uk-button-small" data-intermodal-remove-row aria-label="Leistung entfernen">Entfernen</button></td>
</tr>
