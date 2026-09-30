<?php declare(strict_types=1); ?>
<?php if ($answers): ?>
<label>Preisantwort übernehmen
    <select class="uk-select" name="response_user_id" required>
        <option value="">Bitte wählen</option>
        <?php foreach ($answers as $userId => $answer): ?>
        <option value="<?= (int)$userId ?>"><?= e($answer['name'].' · '.$answer['response_price'].' · '.(json_decode($answer['response_data_json'], true)['response_price_mode'] === 'total' ? 'Gesamtpreis' : 'Positionspreise')) ?></option>
        <?php endforeach; ?>
        <option value="0">Nur gemeinsame Anfragedaten</option>
    </select>
</label>
<?php endif; ?>
