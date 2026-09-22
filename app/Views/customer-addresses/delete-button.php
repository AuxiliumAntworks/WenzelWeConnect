<?php if (\App\Auth\Auth::can('customers.edit')): ?>
<form method="post" action="/system/customer-address/delete" class="uk-display-inline" onsubmit="return confirm('Diese zusätzliche Adresse wirklich löschen? Verknüpfte Adressen können nicht gelöscht werden.');">
<?= csrf_field() ?>
<input type="hidden" name="customer_id" value="<?= (int)$deleteCustomerId ?>">
<input type="hidden" name="id" value="<?= (int)$deleteAddressId ?>">
<input type="hidden" name="return_to" value="<?= e($deleteReturnTo) ?>">
<button class="wc-button wc-button--danger wc-button--small" type="submit"><span uk-icon="trash" aria-hidden="true"></span> Adresse löschen</button>
</form>
<?php endif; ?>
