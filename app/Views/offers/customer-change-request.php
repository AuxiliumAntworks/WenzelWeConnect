<?php declare(strict_types=1);
$customerChangeReason = trim((string)($o['customer_response_reason'] ?? ''));
if (($o['customer_response_status'] ?? '') !== 'change_requested' || $customerChangeReason === '') { return; }
$customerChangeAt = trim((string)($o['customer_response_at'] ?? ''));
?>
<section class="uk-alert-warning uk-padding-small uk-margin-bottom" aria-labelledby="offer-customer-change-heading" style="border-radius:14px;overflow-wrap:anywhere">
    <h2 id="offer-customer-change-heading" class="uk-h4">Änderungswunsch des Kunden</h2>
    <?php if ($customerChangeAt !== ''): ?><p class="w-small">Rückmeldung vom <?= e($fmtDateTime($customerChangeAt)) ?></p><?php endif; ?>
    <div style="white-space:pre-wrap"><?= e($customerChangeReason) ?></div>
</section>
