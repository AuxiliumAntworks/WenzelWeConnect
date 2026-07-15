<?php

use App\Admin\Ui;

/** @var string $error */
/** @var bool $schemaReady */
/** @var bool $triggerSchemaReady */
/** @var array<string,mixed> $edit */
/** @var list<array<string,mixed>> $quotes */
/** @var int $activeCount */
/** @var string $endpoint */
/** @var string $model */
/** @var bool $apiConfigured */
/** @var array{morning:string,midday:string,afternoon:string,evening:string} $timeSettings */
/** @var array<string,string> $scopes */
/** @var array<string,string> $weekdayScopes */
/** @var array<string,string> $monthScopes */
/** @var array<string,string> $seasonScopes */

$isEditing = (int)($edit['id'] ?? 0) > 0;
$aiReady = $apiConfigured && trim($model) !== '';

\page_start('Startseite & Begrüßung', 'Login-Begrüßungen und tageszeitabhängige Sprüche zentral verwalten.');
\alert_saved();
?>

<div class="wc-actionbar">
    <div>
        <h2 class="wc-card__title">Startseiten-Begrüßung</h2>
        <p class="wc-card__subtitle">Die Startseite wählt täglich anhand von Tageszeit, Wochentag, Monat und Jahreszeit einen passenden Spruch. Die KI ergänzt ausschließlich neue Einträge.</p>
    </div>
    <div class="wc-actions">
        <?= Ui::button('Startseite öffnen', '/admin', 'secondary', 'home') ?>
    </div>
</div>

<?php if (isset($_GET['created'])): ?>
    <?= Ui::alert((int)$_GET['created'].' Sprüche wurden aus der KI übernommen.', 'success', 'Sprüche erstellt') ?>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <?= Ui::alert($error, 'danger', 'Aktion fehlgeschlagen') ?>
<?php endif; ?>

<?php if (!$schemaReady): ?>
    <?= Ui::alert('Bitte zuerst die Datenbankmigration 194_dashboard_greetings.sql ausführen.', 'warning', 'Funktion noch nicht bereit') ?>
<?php elseif (!$triggerSchemaReady): ?>
    <?= Ui::alert('Bitte die Datenbankmigration 200_dashboard_greeting_triggers.sql ausführen.', 'warning', 'Trigger noch nicht bereit') ?>
<?php endif; ?>

<div class="uk-grid-small uk-child-width-1-3@m uk-margin-bottom" uk-grid>
    <div>
        <div class="wc-card">
            <div class="wc-field__help">Sprüche gesamt</div>
            <strong class="uk-text-large"><?= count($quotes) ?></strong>
        </div>
    </div>
    <div>
        <div class="wc-card">
            <div class="wc-field__help">Davon aktiv</div>
            <strong class="uk-text-large"><?= $activeCount ?></strong>
        </div>
    </div>
    <div>
        <div class="wc-card">
            <div class="wc-field__help">KI-Zugang</div>
            <div class="uk-margin-small-top"><?= Ui::badge($aiReady ? 'Einsatzbereit' : 'Nicht vollständig eingerichtet', $aiReady ? 'success' : 'warning', $aiReady ? 'check' : 'warning') ?></div>
        </div>
    </div>
</div>

<div class="uk-grid-small" uk-grid>
    <div class="uk-width-1-3@l">
        <form method="post" action="/admin/settings/dashboard-greetings" class="wc-card">
            <?= \csrf_field() ?>
            <input type="hidden" name="action" value="save_quote">
            <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">

            <div class="wc-card__header">
                <div>
                    <h3 class="wc-card__title"><?= $isEditing ? 'Spruch bearbeiten' : 'Spruch anlegen' ?></h3>
                    <p class="wc-card__subtitle">Text, Tageszeit und Kategorie festlegen.</p>
                </div>
                <?php if ($isEditing): ?>
                    <?= Ui::badge('Bearbeitung', 'info', 'pencil') ?>
                <?php endif; ?>
            </div>

            <div class="wc-field">
                <label class="wc-field__label" for="dashboard-greeting-text">Spruch <span class="wc-field__required" aria-hidden="true">*</span></label>
                <textarea class="wc-textarea" id="dashboard-greeting-text" rows="5" name="quote_text" data-editorjs="off" required><?= e((string)($edit['quote_text'] ?? '')) ?></textarea>
            </div>

            <div class="uk-margin-small-top">
                <?= Ui::textField('category', 'Kategorie', (string)($edit['category'] ?? 'Alltag'), ['id' => 'dashboard-greeting-category']) ?>
            </div>

            <div class="uk-margin-top">
                <strong>Trigger</strong>
                <div class="wc-field__help">Alle gewählten Bedingungen müssen zutreffen. „Immer/Alle“ schränkt den jeweiligen Trigger nicht ein.</div>
            </div>
            <div class="uk-grid-small uk-child-width-1-2@s uk-margin-small-top" uk-grid>
                <div class="wc-field">
                    <label class="wc-field__label" for="dashboard-greeting-scope">Tageszeit</label>
                    <?= Ui::dropdown('time_scope', $scopes, (string)($edit['time_scope'] ?? 'all'), 'dashboard-greeting-scope') ?>
                </div>
                <div class="wc-field">
                    <label class="wc-field__label" for="dashboard-greeting-weekday">Wochentag</label>
                    <?= Ui::dropdown('weekday_scope', $weekdayScopes, (string)($edit['weekday_scope'] ?? 'all'), 'dashboard-greeting-weekday') ?>
                </div>
                <div class="wc-field">
                    <label class="wc-field__label" for="dashboard-greeting-month">Monat</label>
                    <?= Ui::dropdown('month_scope', $monthScopes, (string)($edit['month_scope'] ?? 'all'), 'dashboard-greeting-month') ?>
                </div>
                <div class="wc-field">
                    <label class="wc-field__label" for="dashboard-greeting-season">Jahreszeit</label>
                    <?= Ui::dropdown('season_scope', $seasonScopes, (string)($edit['season_scope'] ?? 'all'), 'dashboard-greeting-season') ?>
                </div>
            </div>

            <div class="uk-margin-small-top">
                <?= Ui::checkbox('is_active', 'Spruch aktiv', !empty($edit['is_active']), '1', 'Nur aktive Sprüche erscheinen auf der Startseite.', ['id' => 'dashboard-greeting-active']) ?>
            </div>

            <div class="wc-actions uk-margin-top">
                <?= Ui::button($isEditing ? 'Änderungen speichern' : 'Spruch speichern', '', 'primary', 'check', ['type' => 'submit', 'disabled' => !$schemaReady || !$triggerSchemaReady]) ?>
                <?php if ($isEditing): ?>
                    <?= Ui::button('Abbrechen', '/admin/settings/dashboard-greetings', 'secondary', 'close') ?>
                <?php endif; ?>
            </div>
        </form>

        <form method="post" action="/admin/settings/dashboard-greetings" class="wc-card uk-margin-small-top" id="time-settings">
            <?= \csrf_field() ?>
            <input type="hidden" name="action" value="save_time_settings">
            <div class="wc-card__header">
                <div>
                    <h3 class="wc-card__title">Tageszeit-Zeiträume</h3>
                    <p class="wc-card__subtitle">Startzeit jeder Phase für den Trigger „Tageszeit“ festlegen.</p>
                </div>
                <?= Ui::badge('Trigger', 'info', 'clock') ?>
            </div>
            <div class="uk-grid-small uk-child-width-1-2@s" uk-grid>
                <div>
                    <?= Ui::textField('time_morning_start', 'Morgen ab', $timeSettings['morning'], ['id' => 'dashboard-greeting-time-morning', 'type' => 'time', 'required' => true, 'step' => 60]) ?>
                </div>
                <div>
                    <?= Ui::textField('time_midday_start', 'Mittag ab', $timeSettings['midday'], ['id' => 'dashboard-greeting-time-midday', 'type' => 'time', 'required' => true, 'step' => 60]) ?>
                </div>
                <div>
                    <?= Ui::textField('time_afternoon_start', 'Nachmittag ab', $timeSettings['afternoon'], ['id' => 'dashboard-greeting-time-afternoon', 'type' => 'time', 'required' => true, 'step' => 60]) ?>
                </div>
                <div>
                    <?= Ui::textField('time_evening_start', 'Abend ab', $timeSettings['evening'], ['id' => 'dashboard-greeting-time-evening', 'type' => 'time', 'required' => true, 'step' => 60]) ?>
                </div>
            </div>
            <div class="wc-field__help uk-margin-small-top">Der Abend läuft über Mitternacht bis zum Beginn des Morgens. Die Startzeiten müssen in der angezeigten Reihenfolge liegen.</div>
            <div class="wc-actions uk-margin-top">
                <?= Ui::button('Zeiträume speichern', '', 'secondary', 'clock', ['type' => 'submit']) ?>
            </div>
        </form>

        <form method="post" action="/admin/settings/dashboard-greetings" class="wc-card uk-margin-small-top">
            <?= \csrf_field() ?>
            <input type="hidden" name="action" value="ai_generate">
            <div class="wc-card__header">
                <div>
                    <h3 class="wc-card__title">Sprüche mit KI ergänzen</h3>
                    <p class="wc-card__subtitle">Generierte Texte werden als normale, bearbeitbare Einträge gespeichert.</p>
                </div>
                <?= Ui::badge('Optional', 'neutral', 'bolt') ?>
            </div>
            <div class="uk-grid-small" uk-grid>
                <div class="uk-width-1-3@s">
                    <?= Ui::textField('ai_count', 'Anzahl', '12', ['type' => 'number', 'min' => 3, 'max' => 40, 'id' => 'dashboard-greeting-ai-count']) ?>
                </div>
                <div class="uk-width-2-3@s">
                    <?= Ui::textField('ai_tone', 'Ton', 'charmant, professionell, kurz, logistiknah', ['id' => 'dashboard-greeting-ai-tone']) ?>
                </div>
            </div>
            <div class="wc-actions uk-margin-top">
                <?= Ui::button('KI-Sprüche erzeugen', '', 'primary', 'bolt', ['type' => 'submit', 'disabled' => !$aiReady || !$schemaReady || !$triggerSchemaReady]) ?>
            </div>
            <?php if (!$aiReady): ?>
                <div class="wc-field__help uk-margin-small-top">Für die Generierung werden Modell und API-Key benötigt.</div>
            <?php endif; ?>
        </form>

        <form method="post" action="/admin/settings/dashboard-greetings" class="wc-card uk-margin-small-top">
            <?= \csrf_field() ?>
            <input type="hidden" name="action" value="save_ai_settings">
            <div class="wc-card__header">
                <div>
                    <h3 class="wc-card__title">KI-Zugang</h3>
                    <p class="wc-card__subtitle">OpenAI-kompatiblen Zugang für die Befüllung konfigurieren.</p>
                </div>
                <?= Ui::badge($apiConfigured ? 'Key gespeichert' : 'Kein Key', $apiConfigured ? 'success' : 'warning', 'lock') ?>
            </div>
            <?= Ui::textField('dashboard_greeting_ai_endpoint', 'Endpunkt', $endpoint, ['id' => 'dashboard-greeting-ai-endpoint']) ?>
            <div class="uk-margin-small-top">
                <?= Ui::textField('dashboard_greeting_ai_model', 'Modell', $model, ['id' => 'dashboard-greeting-ai-model', 'placeholder' => 'z. B. gpt-4o-mini']) ?>
            </div>
            <div class="uk-margin-small-top">
                <?= Ui::textField('dashboard_greeting_ai_api_key', 'API-Key', '', ['id' => 'dashboard-greeting-ai-key', 'type' => 'password', 'autocomplete' => 'new-password', 'placeholder' => $apiConfigured ? 'Gespeicherten Key beibehalten' : 'API-Key eintragen'], 'Leer lassen, um einen gespeicherten Key beizubehalten.') ?>
            </div>
            <div class="wc-actions uk-margin-top">
                <?= Ui::button('KI-Zugang speichern', '', 'secondary', 'lock', ['type' => 'submit']) ?>
            </div>
        </form>
    </div>

    <div class="uk-width-2-3@l">
        <section class="wc-card">
            <div class="wc-card__header">
                <div>
                    <h3 class="wc-card__title">Gespeicherte Sprüche</h3>
                    <p class="wc-card__subtitle">Aktive Einträge werden über alle vier Trigger gefiltert; spezifische Treffer haben Vorrang.</p>
                </div>
                <?= Ui::badge(count($quotes).' Einträge', 'primary', 'list') ?>
            </div>

            <div class="wc-table-wrap">
                <table class="wc-table">
                    <thead>
                        <tr>
                            <th>Spruch</th>
                            <th>Trigger</th>
                            <th>Kategorie</th>
                            <th>Status</th>
                            <th class="uk-text-right">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($quotes as $quote): ?>
                        <?php $quoteId = (int)($quote['id'] ?? 0); ?>
                        <tr>
                            <td><strong><?= e((string)($quote['quote_text'] ?? '')) ?></strong></td>
                            <td>
                                <div class="wc-field__help">Tageszeit</div>
                                <strong><?= e(\wenzel_dashboard_greeting_trigger_label('time', (string)($quote['time_scope'] ?? 'all'))) ?></strong>
                                <div class="wc-field__help uk-margin-small-top">Wochentag</div>
                                <strong><?= e(\wenzel_dashboard_greeting_trigger_label('weekday', (string)($quote['weekday_scope'] ?? 'all'))) ?></strong>
                                <div class="wc-field__help uk-margin-small-top">Monat</div>
                                <strong><?= e(\wenzel_dashboard_greeting_trigger_label('month', (string)($quote['month_scope'] ?? 'all'))) ?></strong>
                                <div class="wc-field__help uk-margin-small-top">Jahreszeit</div>
                                <strong><?= e(\wenzel_dashboard_greeting_trigger_label('season', (string)($quote['season_scope'] ?? 'all'))) ?></strong>
                            </td>
                            <td><?= e((string)($quote['category'] ?? '')) ?></td>
                            <td><?= Ui::badge(!empty($quote['is_active']) ? 'Aktiv' : 'Inaktiv', !empty($quote['is_active']) ? 'success' : 'neutral') ?></td>
                            <td>
                                <div class="wc-actions uk-flex-right">
                                    <?= Ui::button('Bearbeiten', '/admin/settings/dashboard-greetings?edit='.$quoteId, 'ghost', 'pencil', ['class' => 'wc-button--small']) ?>
                                    <?php if (!empty($quote['is_active'])): ?>
                                        <form method="post" action="/admin/settings/dashboard-greetings">
                                            <?= \csrf_field() ?>
                                            <input type="hidden" name="action" value="deactivate_quote">
                                            <input type="hidden" name="id" value="<?= $quoteId ?>">
                                            <?= Ui::button('Deaktivieren', '', 'secondary', 'ban', ['type' => 'submit', 'class' => 'wc-button--small']) ?>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                    <?php if (!$quotes): ?>
                        <tr>
                            <td colspan="5"><?= Ui::emptyState('Noch keine Sprüche vorhanden', 'Legen Sie links den ersten Spruch an oder verwenden Sie die KI-Befüllung.', 'happy') ?></td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>

<?php \page_end(); ?>
