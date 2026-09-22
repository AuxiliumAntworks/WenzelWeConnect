<?php declare(strict_types=1);
page_start('Umsatzplanung bearbeiten', (string)$tender['title']);
?>
<p>Umsatzpotenzial und Abschlusswahrscheinlichkeit können unabhängig vom Ausschreibungsstatus gepflegt werden.</p>
<?php if ($error !== ''): ?><div class="uk-alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<form method="post" action="/system/tenders/sales-potential?id=<?= (int)$tender['id'] ?>" class="w-form-panel">
    <?= csrf_field() ?>
    <?php require __DIR__.'/sales-potential-fields.php'; ?>
    <div class="w-actions uk-margin-top">
        <button type="submit" class="uk-button w-primary">Umsatzplanung speichern</button>
        <a class="uk-button uk-button-default" href="/system/tenders/show?id=<?= (int)$tender['id'] ?>">Abbrechen</a>
    </div>
</form>
<?php page_end(); ?>
