<?php declare(strict_types=1);
use App\Services\OpenAiCreditAmount;
page_start('KI-Einstellungen', 'KI-Zugang und fachlich getrennte Erkennungsregeln konfigurieren.');
?>
<link rel="stylesheet" href="/assets/admin/ai-settings.css?v=1">
<div class="wc-actionbar">
    <p class="uk-margin-remove">Diese Einstellungen gelten für die gesamte WeConnect-Installation.</p>
    <div class="wc-actions"><a class="uk-button uk-button-default" href="/system/customer-contact/create" target="_blank" rel="noopener noreferrer">Signaturerkennung ausprobieren</a></div>
</div>
<?php if ($error !== ''): ?><div class="uk-alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if (isset($_GET['saved']) && $error === ''): ?><div class="uk-alert-success" role="status"><?= ($_GET['instruction_action'] ?? '') === 'create' ? 'Neue Anweisungsversion gespeichert. Sie ist noch nicht aktiv.' : (($_GET['instruction_action'] ?? '') === 'activate' ? 'Gewählte Anweisungsversion aktiviert.' : 'KI-Einstellungen gespeichert.') ?></div><?php endif; ?>
<?php if ($available): ?>
<form method="post" action="/system/settings/ai" class="uk-form-stacked ai-settings" data-ai-settings>
    <?= csrf_field() ?>
    <input type="hidden" name="recognition_settings_present" value="1">
    <input type="hidden" name="revision" value="<?= e($settings['revision']) ?>">
    <?php $requestedRecognition = $_POST['ui_recognition'] ?? $_GET['recognition'] ?? ''; $uiRecognition = is_string($requestedRecognition) && isset($recognitionCatalog[$requestedRecognition]) ? $requestedRecognition : array_key_first($recognitionCatalog); ?>
    <input type="hidden" name="ui_recognition" value="<?= e($uiRecognition) ?>">
    <?php if (!$settings['enabled']): ?><p class="uk-alert-warning">Die KI-Erkennungen sind ausgeschaltet. Unter „OpenAI-Zugang“ wieder freigeben.</p><?php endif; ?>
    <nav class="ai-settings__nav" aria-label="Erkennung auswählen" data-ai-recognition-nav>
        <?php foreach ($recognitionCatalog as $navId=>$navDefinition): ?>
            <a class="uk-button uk-button-default" id="ai-tab-<?= e($navId) ?>" href="#ai-recognition-<?= e($navId) ?>" data-ai-recognition-tab="<?= e($navId) ?>"><span uk-icon="<?= e($navDefinition['icon']) ?>" aria-hidden="true"></span> <?= e($navDefinition['title']) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php foreach ($recognitionCatalog as $recognitionId=>$recognitionDefinition): ?>
        <?= (new \App\Views\ViewRenderer())->render('settings/ai-recognition', [
            'id'=>$recognitionId, 'definition'=>$recognitionDefinition, 'sourceErrors'=>$holidaySourceErrors ?? [],
            'profile'=>$settings['recognitions'][$recognitionId],
            'instructions'=>$recognitionInstructions[$recognitionId],
            'editableInstructions'=>$recognitionDefinition['service']::editableInstructions($settings['recognitions'][$recognitionId]),
            'versions'=>$settings['instruction_versions'][$recognitionId] ?? [],
            'activeVersion'=>$settings['active_instruction_versions'][$recognitionId] ?? 0,
            'versionName'=>$settings['version_form_names'][$recognitionId] ?? '',
        ]) ?>
    <?php endforeach; ?>
    <details class="wc-accordion uk-margin" id="ai-access"<?= !$settings['key_configured'] || $settings['key_error'] !== '' ? ' open' : '' ?>>
        <summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="lock" aria-hidden="true"></span><span class="wc-accordion__title">OpenAI-Zugang · <?= $settings['enabled'] ? 'KI freigegeben' : 'KI ausgeschaltet' ?></span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary>
        <div class="wc-accordion__body">
            <p>Konfiguration: <strong><?= $settings['configuration_source'] === 'env' ? 'Vorgaben aus der Serverkonfiguration' : 'Gespeicherte KI-Einstellungen' ?></strong>.</p>
            <label><input class="uk-checkbox" type="checkbox" name="enabled" value="1"<?= $settings['enabled'] ? ' checked' : '' ?>> KI-Erkennungen gemeinsam freigeben</label>
            <p class="w-small w-muted">Dieser Hauptschalter gilt für alle unten aufgeführten Erkennungen. Jede Funktion kann zusätzlich einzeln aktiviert werden und verwendet denselben API-Zugang.</p>
            <p>API-Schlüssel: <strong><?= $settings['key_configured'] ? 'Vorhanden' : 'Nicht verfügbar' ?></strong>
                · Quelle: <?= e(['env'=>'Serverkonfiguration (.env)', 'stored'=>'Verschlüsselte Einstellungen', 'none'=>'Kein Schlüssel'][$settings['key_source']] ?? 'Unbekannt') ?></p>
            <?php if ($settings['key_error'] !== ''): ?><div class="uk-alert-warning" role="alert"><?= e($settings['key_error']) ?></div><?php endif; ?>
            <div class="uk-grid-small" uk-grid>
                <div class="uk-width-1-2@m"><label class="uk-form-label" for="ai-key-action">API-Schlüssel verwalten</label>
                    <?php $keyAction = $settings['key_action'] ?? match ($settings['key_source']) { 'env'=>'env', 'none'=>'remove', default=>'keep' }; ?>
                    <select class="uk-select" id="ai-key-action" name="key_action">
                        <option value="keep"<?= $keyAction === 'keep' ? ' selected' : '' ?>>Vorhandenen Schlüssel beibehalten</option>
                        <option value="replace"<?= $keyAction === 'replace' ? ' selected' : '' ?>>Neuen Schlüssel speichern</option>
                        <option value="env"<?= $keyAction === 'env' ? ' selected' : '' ?>>Schlüssel aus .env verwenden</option>
                        <option value="remove"<?= $keyAction === 'remove' ? ' selected' : '' ?>>Schlüssel für alle Erkennungen deaktivieren</option>
                    </select>
                </div>
                <div class="uk-width-1-2@m"><label class="uk-form-label" for="ai-key">Neuer Projekt-API-Schlüssel</label>
                    <input class="uk-input" type="password" id="ai-key" name="api_key" autocomplete="new-password" maxlength="503" placeholder="Nur zum Ersetzen ausfüllen">
                </div>
            </div>
            <p class="w-small w-muted">Ein neuer Schlüssel wird verschlüsselt gespeichert und später nicht angezeigt. Die vorhandene .env bleibt unverändert. Leerlassen und „beibehalten“ erhält den bisherigen Zugang.</p>
            <div class="uk-margin" role="radiogroup" aria-labelledby="ai-region-label">
                <span class="uk-form-label wc-field__label" id="ai-region-label">Verarbeitungsregion</span>
                <?php $apiRegion = $settings['api_region'] ?? \App\Services\OpenAiEndpoint::DEFAULT_REGION; ?>
                <div class="uk-grid-small" uk-grid>
                    <div class="uk-width-1-2@m"><label class="wc-radio"><input class="wc-radio__control" type="radio" name="api_region" value="global"<?= $apiRegion === 'global' ? ' checked' : '' ?>><span class="wc-radio__text"><strong>Global</strong><small>api.openai.com</small></span></label></div>
                    <div class="uk-width-1-2@m"><label class="wc-radio"><input class="wc-radio__control" type="radio" name="api_region" value="eu"<?= $apiRegion === 'eu' ? ' checked' : '' ?>><span class="wc-radio__text"><strong>Europäische Union</strong><small>eu.api.openai.com · erfordert ein OpenAI-Projekt mit Region EU und die Freigabe durch OpenAI</small></span></label></div>
                </div>
            </div>
        </div>
    </details>
    <div class="uk-margin ai-settings__actions"><button type="submit" class="uk-button w-primary">KI-Einstellungen speichern</button><span class="w-small w-muted">Änderungen an Anweisungen und Optionen werden direkt übernommen.</span></div>
</form>
<?php endif; ?>
<section class="wc-card uk-margin">
    <div class="wc-card__header"><h2 class="wc-card__title">OpenAI API · Guthaben und Abrechnung</h2></div>
    <div class="wc-card__body">
        <?php if (($credit['status'] ?? '') === 'ok'): ?>
            <table class="uk-table uk-table-small uk-table-divider" aria-label="OpenAI API-Guthaben">
                <tbody>
                    <tr><th scope="row">Restguthaben (rechnerisch)</th><td><strong>$ <?= e(OpenAiCreditAmount::display($credit['remaining_credit'])) ?></strong></td></tr>
                    <tr><th scope="row">Verbraucht</th><td>$ <?= e(OpenAiCreditAmount::display($credit['total_cost'])) ?></td></tr>
                    <tr><th scope="row">Ausgangsguthaben</th><td>$ <?= e(OpenAiCreditAmount::display($credit['initial_credit'])) ?></td></tr>
                </tbody>
            </table>
            <p class="w-small w-muted">Alle Beträge in USD. Letzte Aktualisierung: <?= e(date('d.m.Y H:i', $credit['last_updated'])) ?>.
                Kosten seit <?= e(gmdate('d.m.Y', $credit['start_time'])) ?>, 00:00 UTC, für die gesamte OpenAI-Organisation. Aktualisierung bei Bedarf alle zehn Minuten.</p>
        <?php else: ?>
            <p class="uk-alert-warning" role="status">Guthaben derzeit nicht verfügbar.</p>
            <?php if (!empty($credit['configuration_missing'])): ?><p class="w-small w-muted">Die Guthabenabfrage ist noch nicht vollständig eingerichtet. Admin-Zugang und Beginn des Abrechnungszeitraums in der Serverkonfiguration hinterlegen.</p><?php endif; ?>
        <?php endif; ?>
        <p class="w-small w-muted">Rechnerisches Restguthaben aus hinterlegtem Ausgangsguthaben abzüglich der von OpenAI gemeldeten Organisationskosten. Verzögerte Kostenmeldungen, weitere Aufladungen und Guthabenablauf können zu Abweichungen vom OpenAI-Kontostand führen.</p>
        <a class="uk-button uk-button-default" href="https://platform.openai.com/settings/organization/billing/overview" target="_blank" rel="noopener noreferrer">OpenAI-Guthaben und Abrechnung öffnen</a>
        <p class="w-small w-muted">OpenAI-Anmeldung erforderlich. Das API-Guthaben ist von einem ChatGPT-Abonnement getrennt. Der Link öffnet die Abrechnung der dort ausgewählten Organisation.</p>
    </div>
</section>
<details class="wc-accordion uk-margin">
    <summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="info" aria-hidden="true"></span><span class="wc-accordion__title">Einrichtung und Datenverarbeitung</span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary>
    <div class="wc-accordion__body">
        <ol><li>OpenAI-Projekt mit aktiver API-Abrechnung einrichten.</li><li>Modell im Projekt freigeben und einen Projekt-API-Schlüssel mit Zugriff auf die Responses API erstellen.</li><li>Zugang speichern, gewünschte Erkennung aktivieren und im jeweiligen Formular mit fiktiven Daten testen.</li></ol>
        <p>Feiertagsrecherchen laufen bei aktivierter Funktion automatisch über den eingerichteten Cronjob. Die übrigen hier beschriebenen Erkennungen übertragen Daten beim Klick auf die KI-Erkennung. Signaturerkennung: nur eingefügter Text, maximal 12.000 Zeichen und 25 Sekunden Antwortzeit. Lademittelerkennung: Mailtext und Lademittelkatalog, optional die Adressen des Angebotskunden, maximal 20.000 Zeichen und 45 Sekunden Antwortzeit. Pro Erkennungsfunktion sind fünf Versuche je Sitzung und Minute möglich. Die lokalen Erkennungen bleiben ohne API nutzbar.</p>
        <p>Verarbeitungsregion: Signatur-, Lademittel- und Mailerkennung verwenden die unter „OpenAI-Zugang“ gewählte Region. Für die Region Europäische Union verlangt OpenAI ein Projekt mit Region EU sowie eine genehmigte Vereinbarung zu Zero Data Retention oder Modified Abuse Monitoring. Kostenabfrage und Startseiten-Begrüßungen sind davon nicht betroffen.</p>
        <p>Die abrufbare Antwortspeicherung ist deaktiviert (store: false). Das ist keine Zusicherung vollständiger Aufbewahrungsfreiheit bei OpenAI. <a href="https://developers.openai.com/api/docs/guides/your-data" target="_blank" rel="noopener noreferrer">OpenAI-Datenkontrollen</a></p>
        <p>Jede Erkennungsfunktion hat eigene Regeln, ein eigenes Modell und eine eigene Aktivierung. Der bestehende KI-Zugang für Startseiten-Begrüßungen wird weiterhin dort verwaltet.</p>
    </div>
</details>
<script src="/assets/admin/ai-instruction-versions.js?v=<?= substr(hash_file('sha256', dirname(__DIR__,3).'/public/assets/admin/ai-instruction-versions.js'),0,12) ?>"></script>
<?php page_end(); ?>
