<?php
declare(strict_types=1);
if (empty($paymentContext)) return;
$paymentEdit=isset($paymentProfiles);
$paymentPath=$paymentEdit?($id>0?'/system/customers/edit?id='.$id:'/system/customers/create'):'/system/customers/show?id='.$id;
?>
<nav class="wc-tabs wc-tenant-switcher" aria-label="Mandant für Zahlungsbedingungen"<?= $paymentEdit?' id="customerPaymentTenants"'.(!empty($recovery)?' data-payment-recovered="1"':''):'' ?>>
    <?php foreach ($paymentContext['tenants'] as $paymentTenant): ?>
    <a class="wc-tabs__item" data-payment-tenant="<?= (int)$paymentTenant['id'] ?>" href="<?= e(\App\Tenancy\CustomerPaymentRequest::redirect($paymentPath,(int)$paymentTenant['id']).($paymentEdit?'#customer-edit-register':'#customer-tab-financial')) ?>"<?= (int)$paymentTenant['id']===$paymentContext['tenant']?' aria-current="page"':'' ?>><?= e($paymentTenant['name']) ?></a>
    <?php endforeach; ?>
</nav>
<?php if ($paymentEdit): ?>
    <?php foreach ($paymentProfiles[$paymentContext['tenant']]['fields'] as $key=>$value): ?>
    <input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>">
    <?php endforeach; ?>
    <script type="application/json" id="customerPaymentProfiles"><?= json_encode($paymentProfiles,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR) ?></script>
<?php endif; ?>
