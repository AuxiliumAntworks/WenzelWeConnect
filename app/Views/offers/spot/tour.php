<?php
use App\Services\OfferFreightTourService as Tours;
$base = 'spot_tours['.$tourIndex.']';
$view = new \App\Views\ViewRenderer();
?>
<section class="uk-card uk-card-default uk-card-body w-spot-relation-card w-tour-card" data-tour>
    <div class="w-spot-relation-head w-tour-heading"><div><div class="w-small w-muted">Tour</div><h4 class="uk-margin-remove" data-tour-title>Tour <?= is_numeric($tourIndex) ? (int)$tourIndex + 1 : '' ?></h4></div><button type="button" class="uk-button uk-button-default uk-button-small" data-remove-tour>Tour entfernen</button></div>
    <label>Startpunkt<input class="uk-input" required name="<?= e($base) ?>[start_location]" value="<?= e($tour['start_location'] ?? '') ?>" placeholder="z. B. Wenzel Werndorf"></label>
    <label>Bezeichnung<input class="uk-input" name="<?= e($base) ?>[title]" value="<?= e($tour['title'] ?? '') ?>" placeholder="z. B. Regionale Verteiltour"></label>
    <?php foreach (['loading'=>'Ladestellen', 'unloading'=>'Entladestellen'] as $side => $label): ?>
    <fieldset class="uk-card uk-card-muted uk-card-body uk-padding-small w-spot-stop-editor" data-tour-side="<?= e($side) ?>"><legend><?= e($label) ?></legend>
        <div class="w-tour-heading"><div><strong><?= $side === 'loading' ? 'Absender / Abholstellen' : 'Empfänger / Zustellstellen' ?></strong><div class="w-small w-muted">Mehrere Adressen innerhalb derselben Tour möglich.</div></div><div class="w-tour-stop-actions"><button type="button" class="uk-button uk-button-default uk-button-small" data-tour-customer-address><span uk-icon="database"></span> <?= $side === 'loading' ? 'Absender auswählen' : 'Empfänger auswählen' ?></button><button type="button" class="uk-button uk-button-default uk-button-small" data-add-stop><span uk-icon="plus"></span> <?= $side === 'loading' ? 'Absender hinzufügen' : 'Empfänger hinzufügen' ?></button></div></div>
        <div data-stops>
        <?php foreach (($tour[$side] ?? [[]]) as $stopIndex => $stop): ?>
            <?= $view->render('offers/spot/tour-stop', ['base'=>$base.'['.$side.']['.$stopIndex.']', 'stop'=>$stop, 'countryOptions'=>$countryOptions]) ?>
        <?php endforeach; ?>
        </div>
    </fieldset>
    <?php endforeach; ?>
    <label>Endpunkt<input class="uk-input" required name="<?= e($base) ?>[end_location]" value="<?= e($tour['end_location'] ?? '') ?>" placeholder="z. B. Wenzel Werndorf"></label>
    <div class="w-spot-relation-options">
    <?php foreach (Tours::FLAGS as $flag => $label): ?>
        <label class="w-tour-flag"><input class="uk-checkbox" type="checkbox" name="<?= e($base) ?>[<?= e($flag) ?>]" value="1"<?= checked(($tour[$flag] ?? '0') === '1') ?>> <?= e($label) ?></label>
    <?php endforeach; ?>
    </div>
    <div class="w-tour-fields">
        <label>Tarif in €<input class="uk-input" required inputmode="decimal" name="<?= e($base) ?>[rate]" value="<?= e($tour['rate'] ?? '') ?>" placeholder="z. B. 85,00"></label>
        <label>Abrechnung<select class="uk-select" name="<?= e($base) ?>[unit]">
            <?php foreach (Tours::UNITS as $unit => $label): ?><option value="<?= e($unit) ?>"<?= selected($tour['unit'] ?? 'hour', $unit) ?>><?= e($label) ?></option><?php endforeach; ?>
        </select></label>
        <label>Beginn – Datum/Uhrzeit (optional)<input class="uk-input" type="datetime-local" name="<?= e($base) ?>[start_at]" value="<?= e($tour['start_at'] ?? '') ?>"></label>
        <label>Ende – Datum/Uhrzeit (optional)<input class="uk-input" type="datetime-local" name="<?= e($base) ?>[end_at]" value="<?= e($tour['end_at'] ?? '') ?>"></label>
    </div>
    <p class="w-small w-muted">Datum/Uhrzeit für Beginn und Ende gemeinsam angeben oder beide leer lassen. Stunden und halbe Stunden werden aufgerundet; jeder berührte Kalendertag zählt. Ein Ende um 00:00 zählt zum Vortag. Zeitzone: Europe/Vienna.</p>
    <?php
    $savedSummary = '';
    try {
        $quote = Tours::quote($tour + ['rate'=>'','unit'=>'hour']);
        if ($quote['units'] !== null) $savedSummary = 'Tourpreis: '.number_format($quote['total_cents']/100, 2, ',', '.').' € ('.$quote['units'].' Abrechnungseinheiten)';
    } catch (\InvalidArgumentException $ignored) {}
    $savedKey = json_encode(array_map(static fn($key) => (string)($tour[$key] ?? ''), ['rate','unit','start_at','end_at']));
    ?>
    <output data-tour-quote data-saved-key="<?= e($savedKey) ?>" data-saved-summary="<?= e($savedSummary) ?>" aria-live="polite"></output>
    <label>Beschreibung<textarea class="uk-textarea" name="<?= e($base) ?>[description]" rows="2"><?= e($tour['description'] ?? '') ?></textarea></label>
</section>
