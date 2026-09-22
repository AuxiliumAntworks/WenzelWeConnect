<?php declare(strict_types=1);
page_start('Umsatzplanung bearbeiten', (string)$offer['offer_number'].' · '.(string)$offer['title']);
?>
<p>Umsatzpotenzial und Abschlusswahrscheinlichkeit können unabhängig von der Angebotssperre gepflegt werden.</p>
<?php if ($error !== ''): ?><div class="uk-alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<form method="post" action="/system/offers/sales-potential?id=<?= (int)$offer['id'] ?>" class="w-form-panel">
    <?= csrf_field() ?>
    <?php require __DIR__.'/sales-potential-fields.php'; ?>
    <div class="w-actions uk-margin-top">
        <button type="submit" class="uk-button w-primary">Umsatzplanung speichern</button>
        <a class="uk-button uk-button-default" href="/system/offers/show?id=<?= (int)$offer['id'] ?>">Abbrechen</a>
    </div>
</form>
<?php page_end(); ?>
