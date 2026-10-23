<?php
declare(strict_types=1);
\page_back_action('/system/settings/offers', 'Zurück zu den Einstellungen', ['data-settings-back'=>'']);
\page_start('Sperrigkeitseinheiten', 'Gemeinsame Einheiten für alle Mandanten');
?>
<?php if ($error !== '' && !$fieldError): ?>
<div class="uk-alert uk-alert-danger" role="alert"><?= \e($error) ?></div>
<?php elseif (isset($_GET['saved']) && $error === ''): ?>
<div class="uk-alert uk-alert-success" role="status">Einheit gespeichert.</div>
<?php endif; ?>
<section class="wc-section uk-margin-bottom" aria-labelledby="bulkiness-unit-form-title">
    <div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title" id="bulkiness-unit-form-title"><?= $id === '' ? 'Einheit hinzufügen' : 'Einheit bearbeiten' ?></h2></div></div>
    <div class="wc-section__body">
        <form method="post" action="/system/settings/bulkiness-units" data-bulkiness-unit-form>
            <?= \csrf_field() ?>
            <input type="hidden" name="id" value="<?= \e($id) ?>">
            <input type="hidden" name="revision" value="<?= \e($revision) ?>">
            <div class="wc-form-grid">
                <div class="wc-field">
                    <label for="bulkiness-unit-name">Einheit</label>
                    <input class="uk-input" id="bulkiness-unit-name" name="name" value="<?= \e($name) ?>" maxlength="30" required aria-describedby="bulkiness-unit-name-error"<?= $fieldError ? ' aria-invalid="true"' : '' ?>>
                    <span class="wc-field__error uk-text-danger" id="bulkiness-unit-name-error" data-unit-error<?= $fieldError ? '' : ' hidden' ?>><?= $fieldError ? \e($error) : '' ?></span>
                </div>
            </div>
            <div class="wc-stack uk-margin-top">
                <button class="uk-button w-primary" type="submit"><?= $id === '' ? 'Einheit hinzufügen' : 'Einheit speichern' ?></button>
                <?php if ($id !== ''): ?><a class="uk-button uk-button-default" href="/system/settings/bulkiness-units">Abbrechen</a><?php endif; ?>
            </div>
        </form>
    </div>
</section>
<section class="wc-section" aria-labelledby="bulkiness-unit-list-title">
    <div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title" id="bulkiness-unit-list-title">Einheiten</h2></div></div>
    <div class="wc-section__body">
        <div class="wc-table-wrap">
            <table class="wc-table wc-table--responsive">
                <thead><tr><th scope="col">Einheit</th><th scope="col">Aktion</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $key=>$row): $url = '/system/settings/bulkiness-units?edit='.rawurlencode($key); ?>
                    <tr data-row-link="<?= \e($url) ?>">
                        <td data-label="Einheit"><?= \e($row['name']) ?></td>
                        <td data-label="Aktion"><a class="uk-button uk-button-default" href="<?= \e($url) ?>" aria-label="<?= \e('Bearbeiten: '.$row['name']) ?>">Bearbeiten</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="wc-field__help uk-margin-top">Änderungen gelten für die künftige Auswahl. Gespeicherte Angebotsangaben behalten ihre bisherige Einheit.</p>
    </div>
</section>
<script src="/assets/admin/bulkiness-units.js?v=<?= \e(hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/bulkiness-units.js')) ?>" defer></script>
<?php \page_end(); ?>
