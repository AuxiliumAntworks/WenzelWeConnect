<?php declare(strict_types=1);
/*
 * Einstellungen → „Projekt- u. Sondertransporte“: Einheiten des Aufpreises (Nutzerentscheidung 26.11.2026), global.
 * Bezeichnung (Auswahl) und Ausgabetext mit Platzhalter {betrag}. Gespeicherte Angebote behalten ihre Kopie.
 * Variablen: $units, $errorField, $error.
 */
$errorField = (string)($errorField ?? '');
$message = e((string)preg_replace('/^Einheit \d+: /', '', (string)($error ?? '')));
$row = static function (string $index, array $unit) use ($errorField, $message): string {
    $name = 'special_transport_catalog[units]['.$index.']';
    $invalid = $errorField === $name.'[text]';
    $id = 'stu-'.($index === '__ROW__' ? '__UID__' : $index.'-'.bin2hex(random_bytes(3)));
    return '<tr data-special-transport-unit-row>'
        .'<td data-label="Bezeichnung"><input type="hidden" name="'.e($name).'[code]" value="'.e((string)($unit['code'] ?? '')).'"><input class="uk-input" aria-label="Bezeichnung" maxlength="120" name="'.e($name).'[label]" value="'.e((string)($unit['label'] ?? '')).'"></td>'
        .'<td data-label="Ausgabetext"><input class="uk-input" id="'.e($id).'" aria-label="Ausgabetext" maxlength="200" placeholder="€ {betrag} je Tag und Fahrzeug" name="'.e($name).'[text]" value="'.e((string)($unit['text'] ?? '')).'"'.($invalid ? ' aria-invalid="true" aria-describedby="'.e($id).'-error"' : '').'>'
        .($invalid ? '<p class="wc-field__error" id="'.e($id).'-error">'.$message.'</p>' : '').'</td>'
        .'<td data-label="Aktion"><button type="button" class="uk-button uk-button-default uk-button-small" data-special-transport-remove-unit aria-label="Einheit entfernen"><span uk-icon="trash" aria-hidden="true"></span> Entfernen</button></td>'
        .'</tr>';
};
?>
<section class="wc-section" aria-labelledby="specialTransportUnitsHeading" data-special-transport-units>
    <header class="wc-section__header">
        <div class="wc-section__heading"><h3 class="wc-section__title" id="specialTransportUnitsHeading">Einheiten des Aufpreises</h3><p class="wc-section__subtitle">Ausgabetext mit {betrag}, z. B. „€ {betrag} je Std. und Fahrzeug“; gilt für alle Mandanten</p></div>
        <button type="button" class="uk-button uk-button-default uk-button-small" data-special-transport-add-unit><span uk-icon="plus" aria-hidden="true"></span> Einheit hinzufügen</button>
    </header>
    <div class="wc-section__body">
        <input type="hidden" name="special_transport_units_present" value="1">
        <div class="wc-table-wrap">
            <table class="wc-table wc-table--responsive w-special-transport-units">
                <thead><tr><th scope="col">Bezeichnung</th><th scope="col">Ausgabetext</th><th scope="col"><span class="uk-hidden-visually">Aktion</span></th></tr></thead>
                <tbody data-special-transport-unit-rows>
                    <?php foreach (array_values($units) as $i => $unit): ?><?= $row((string)$i, is_array($unit) ? $unit : []) ?><?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <template data-special-transport-unit-template><?= $row('__ROW__', ['code' => '', 'label' => '', 'text' => '']) ?></template>
    </div>
</section>
