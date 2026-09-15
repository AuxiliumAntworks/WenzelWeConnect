<div class="uk-width-1-1" id="customerAddressDuplicates" aria-live="polite" <?= empty($addressDuplicates) ? 'hidden' : '' ?>>
    <?php if (!empty($addressDuplicates)): ?>
    <div class="uk-alert-danger" uk-alert><strong>Eindeutige Adressdublette – Neuanlage gesperrt.</strong>
        <ul class="uk-list uk-list-divider">
        <?php foreach ($addressDuplicates as $duplicate): ?>
            <li><strong><?= e($duplicate['name']) ?></strong> · <?= e($duplicate['type']) ?><br><?= e($duplicate['address']) ?><br><a href="<?= e($duplicate['url']) ?>" target="_blank" rel="noopener">Vorhandenes Unternehmen öffnen ↗</a></li>
        <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>
</div>
