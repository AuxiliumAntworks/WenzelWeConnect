<?php
declare(strict_types=1);
?>
<?php if ($canDelete): ?>
    <form method="post" action="/system/offers/price-requests/delete" class="uk-margin-top uk-text-right" onsubmit="return confirm('Preisanfrage endgültig löschen? Disponenten-Zuordnung und Mailstatus werden ebenfalls entfernt. Diese Aktion kann nicht rückgängig gemacht werden.');">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int)$requestId ?>">
        <button class="uk-button uk-button-danger" type="submit"><span uk-icon="trash" aria-hidden="true"></span> Preisanfrage löschen</button>
    </form>
<?php endif; ?>
