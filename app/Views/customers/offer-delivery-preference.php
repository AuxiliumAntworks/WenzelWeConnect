<?php declare(strict_types=1);
use App\Services\CustomerOfferDeliveryPreference as DeliveryPreference;
$deliveryPreference = DeliveryPreference::value($customer[DeliveryPreference::FIELD] ?? null);
?>
<div class="uk-width-1-2@m">
    <label for="customer-offer-delivery">Bevorzugter Angebotsversand</label>
    <select class="uk-select" id="customer-offer-delivery" name="preferred_offer_delivery"<?= empty($offerDeliveryPreferenceInstalled) ? ' disabled' : '' ?>>
        <?php foreach (DeliveryPreference::OPTIONS as $value=>$label): ?>
            <option value="<?= e($value) ?>"<?= selected($deliveryPreference, $value) ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
</div>
