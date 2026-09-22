<?php
use App\Services\OfferExternalOrderService;
$externalOrders = OfferExternalOrderService::rows($o);
?>
<link rel="stylesheet" href="/assets/admin/offer-external-orders.css?v=2">
<section class="uk-card uk-card-default uk-card-body w-card w-offer-info-card" id="offer-operational-data" aria-labelledby="externalOrdersTitle">
    <div class="w-kpi-label">Auftragsabwicklung</div>
    <h2 class="w-card-title" id="externalOrdersTitle">Externe Auftragsnummern</h2>
    <?php if ($externalOrders): ?>
    <ul class="w-external-orders">
        <?php foreach ($externalOrders as $order): ?>
        <li>
            <div><span class="w-small w-muted"><?= e(OfferExternalOrderService::SYSTEMS[$order['system']]) ?></span><strong><?= e($order['number']) ?></strong></div>
            <?php if ($canEditExternalOrders && $externalOrdersReady): ?>
            <form method="post" action="/system/offers/operational-data">
                <?= csrf_field() ?><input type="hidden" name="offer_id" value="<?= (int)$o['id'] ?>">
                <input type="hidden" name="order_action" value="remove"><input type="hidden" name="order_key" value="<?= e(OfferExternalOrderService::key($order)) ?>">
                <button class="uk-button uk-button-default w-external-order-remove" type="submit" aria-label="<?= e(OfferExternalOrderService::SYSTEMS[$order['system']].' '.$order['number'].' entfernen') ?>" title="Auftragsnummer entfernen"><span aria-hidden="true">×</span></button>
            </form>
            <?php endif; ?>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php else: ?><p class="w-muted w-small w-external-orders-empty">Noch keine Auftragsnummer.</p><?php endif; ?>
    <?php if ($canEditExternalOrders && $externalOrdersReady): ?>
    <form class="w-external-orders-add" method="post" action="/system/offers/operational-data">
        <?= csrf_field() ?><input type="hidden" name="offer_id" value="<?= (int)$o['id'] ?>"><input type="hidden" name="order_action" value="add">
        <div><label class="uk-hidden" for="externalOrderSystem">System</label><select class="uk-select" id="externalOrderSystem" name="order_system"><?php foreach (OfferExternalOrderService::SYSTEMS as $key=>$label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?></select></div>
        <div><label class="uk-hidden" for="externalOrderNumber">Auftragsnummer</label><input class="uk-input" id="externalOrderNumber" name="order_number" maxlength="100" required placeholder="Auftragsnummer" autocomplete="off"></div>
        <button class="uk-button w-primary w-external-order-add" type="submit" aria-label="Hinzufügen" title="Auftragsnummer hinzufügen"><span aria-hidden="true">+</span></button>
    </form>
    <?php elseif ($canEditExternalOrders): ?><p class="w-small w-muted">Die Mehrfacherfassung wird nach dem Datenbank-Update verfügbar.</p><?php endif; ?>
</section>
