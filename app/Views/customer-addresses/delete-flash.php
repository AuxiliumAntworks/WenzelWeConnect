<?php
$deleteFlash=$_SESSION['customer_address_delete_flash'] ?? null;
unset($_SESSION['customer_address_delete_flash']);
if (is_array($deleteFlash)):
?>
<div class="<?= !empty($deleteFlash['success']) ? 'uk-alert-success' : 'uk-alert-danger' ?>" role="status" data-w-toast-ignore="1"><?= e($deleteFlash['message']) ?></div>
<?php endif; ?>
