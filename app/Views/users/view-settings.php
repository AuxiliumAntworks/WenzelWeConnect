<?php
use App\Admin\Ui;

page_back_action('/system','Zurück');
page_start('Ansichtseinstellungen','Persönliche Vorgaben für Listen und Angebote.',compact: true,kicker: 'Mein Profil');
if ($error !== '') {
    echo '<div class="wc-alert wc-alert--danger" role="alert">'.e($error).'</div>';
} elseif (isset($_GET['saved'])) {
    echo '<div class="wc-alert wc-alert--success" role="status">Ansichtseinstellungen gespeichert.</div>';
}
?>
<form method="post" action="/system/view-settings">
    <?= csrf_field() ?>
    <section class="wc-section">
        <header class="wc-section__header">
            <span class="wc-section__icon" aria-hidden="true" uk-icon="list"></span>
            <div class="wc-section__heading"><h2 class="wc-section__title">Listen</h2></div>
        </header>
        <div class="wc-section__body">
            <div class="wc-form-grid">
                <?php foreach ($definitions as $key => $definition): ?>
                    <div class="wc-field">
                        <label class="wc-field__label" for="<?= e($definition['name']) ?>"><?= e($definition['label']) ?></label>
                        <select class="wc-select" id="<?= e($definition['name']) ?>" name="<?= e($definition['name']) ?>"<?= !$available ? ' disabled' : '' ?>>
                            <option value="0"<?= (int)($values[$key] ?? 0) === 0 ? ' selected' : '' ?>>Bisherige Vorgabe</option>
                            <?php foreach ($definition['options'] as $length): ?>
                                <option value="<?= $length ?>"<?= (int)($values[$key] ?? 0) === $length ? ' selected' : '' ?>><?= $length ?> Einträge</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endforeach; ?>
            </div>
            <p class="wc-field__help">Die Vorgaben gelten für dein Benutzerkonto in allen Mandanten. Eine direkt in der Liste gewählte Länge hat Vorrang.</p>
        </div>
    </section>
    <section class="wc-section uk-margin-top">
        <header class="wc-section__header">
            <span class="wc-section__icon" aria-hidden="true" uk-icon="file-text"></span>
            <div class="wc-section__heading"><h2 class="wc-section__title">Angebote</h2></div>
        </header>
        <div class="wc-section__body">
            <div class="wc-form-grid">
                <div class="wc-field">
                    <label class="wc-field__label" for="offer_pdf_template">Angebotsart bei neuen Angeboten</label>
                    <select class="wc-select" id="offer_pdf_template" name="offer_pdf_template" aria-describedby="offer-template-default-help"<?= !$available ? ' disabled' : '' ?>>
                        <?php foreach (\App\Services\UserViewPreferenceService::OFFER_TEMPLATE_OPTIONS as $key=>$label): ?>
                            <option value="<?= e($key) ?>"<?= ($values[\App\Services\UserViewPreferenceService::OFFER_TEMPLATE] ?? '') === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="wc-field__help" id="offer-template-default-help">Wählt die PDF-Vorlage bei neuen Angeboten vor. Du kannst sie im Angebot ändern. Bestehende Angebote bleiben unverändert; ohne Vorauswahl wählst du die Vorlage bei der Anlage.</p>
                </div>
            </div>
        </div>
    </section>
    <div class="wc-actions uk-margin-top">
        <?= Ui::button('Einstellungen speichern','','primary','check',['type'=>'submit','disabled'=>!$available]) ?>
    </div>
</form>
<?php page_end(); ?>
