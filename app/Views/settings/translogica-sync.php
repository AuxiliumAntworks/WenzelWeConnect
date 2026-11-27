<?php

declare(strict_types=1);

use App\Admin\Ui;
use App\Services\TranslogicaSyncComparison;

/** @var string $error @var array $overview @var ?array $result @var array<int,string> $tenants @var int $tenantId @var string $category @var string $search @var array $config @var ?array $viesStatus @var array $thresholds @var array<string,string> $thresholdErrors @var ?array $thresholdInput */
$path = '/system/settings/translogica-sync';
$latest = $overview['latest'] ?? null;
$completed = $overview['completed'] ?? null;
$busy = $latest !== null && in_array((string)$latest['status'], ['queued', 'running'], true);
$labels = TranslogicaSyncComparison::CATEGORIES;
$fields = TranslogicaSyncComparison::FIELD_LABELS;
$badge = ['new' => 'info', 'vies' => 'warning', 'change' => 'warning', 'rule' => 'success', 'same' => 'success', 'review' => 'danger'];
$roleText = ['tl' => 'Hauptadresse', 'tl_provisional' => 'Hauptadresse (vorläufig TL)', 'vies' => 'Hauptadresse aus VIES', 'wc' => 'Hauptadresse bleibt (WeConnect)', 'cluster' => 'Hauptadresse über TL-Nr.', 'unclear' => 'Hauptadresse unklar'];
$viesStatus ??= null;
$thresholds ??= ['same' => \App\Services\TranslogicaViesThresholds::DEFAULT_SAME, 'review' => \App\Services\TranslogicaViesThresholds::DEFAULT_REVIEW, 'set_at' => ''];
$thresholdErrors ??= [];
$thresholdInput ??= null;
$match = ['tl_no' => 'über TL-Nummer', 'uid' => 'über UID', 'assigned' => 'zugeordnet', 'none' => 'kein Treffer'];
$import ??= ['ready' => false, 'runs' => [], 'decisions' => [], 'created' => [], 'open' => false];
$statusText = ['queued' => 'wartet', 'running' => 'läuft', 'completed' => 'abgeschlossen', 'failed' => 'fehlgeschlagen'];
$date = static fn(?string $value): string => $value ? date('d.m.Y H:i', strtotime($value) ?: time()) : '—';
$country = static fn(string $code): string => $code === '' ? '' : \App\Services\CountryDisplayService::name($code);
$query = static fn(array $changes) => $path.'?'.http_build_query(array_filter(array_replace(['tenant' => $tenantId, 'category' => $category, 'q' => $search], $changes), static fn($v) => $v !== '' && $v !== null && $v !== 0));

// Rücksprung „Zurück zu den Einstellungen“ setzt das Layout für Einstellungsseiten zentral (SettingsNavigation::backButton).
$GLOBALS['wenzel_page_header_aside_html'] = trim(($GLOBALS['wenzel_page_header_aside_html'] ?? '').' <form method="post" action="'.e($path).'" class="wc-inline-form">'.csrf_field().'<input type="hidden" name="action" value="start">'
    .'<button type="submit" class="wc-button wc-button--primary"'.($busy ? ' disabled aria-disabled="true"' : '').'><span uk-icon="play" aria-hidden="true"></span><span>'.($busy ? 'Testlauf läuft' : 'Testlauf starten').'</span></button></form>');
page_start('Translogica-Abgleich', 'Testlauf Translogica ↔ WeConnect je Mandant. Der Testlauf schreibt nichts in Kundendaten.', false, 'Einstellungen');
$cssVersion = substr((string)@hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/translogica-sync.css'), 0, 12);
?>
<link rel="stylesheet" href="/assets/admin/translogica-sync.css?v=<?= e($cssVersion) ?>">
<?php if ($error !== ''): ?><div class="uk-alert-danger" role="alert" data-w-toast-ignore="1"><?= e($error) ?></div><?php endif; ?>
<?php if (isset($_GET['thresholds_saved'])): ?><div class="uk-alert-success" role="status" data-w-toast-ignore="1">Schwellwerte gespeichert. Sie gelten ab dem nächsten Testlauf.</div><?php endif; ?>
<?php if (isset($_GET['sender_saved'])): ?><div class="uk-alert-success" role="status" data-w-toast-ignore="1">Absender für den Wochenreport gespeichert.</div><?php endif; ?>
<?php if (isset($_GET['import_queued'])): ?><div class="uk-alert-success" role="status" data-w-toast-ignore="1">Import-Lauf #<?= (int)$_GET['import_queued'] ?> eingereiht. <?= (int)($_GET['import_ahead'] ?? 0) > 0 ? 'Davor warten noch '.(int)$_GET['import_ahead'].' Läufe; der Hintergrund-Worker führt sie nacheinander aus.' : 'Der Hintergrund-Worker startet ihn innerhalb einer Minute.' ?></div><?php endif; ?>
<?php if (isset($_GET['queued'])): ?><div class="uk-alert-success" role="status" data-w-toast-ignore="1">Testlauf eingereiht. Der Hintergrund-Worker startet ihn innerhalb einer Minute.</div><?php endif; ?>

<div class="wc-tl-sync__cards">
    <section class="wc-section">
        <div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Verbindung</h2></div></div>
        <div class="wc-section__body">
            <dl class="wc-tl-sync__facts">
                <dt>Status</dt><dd><?= !empty($config['enabled']) ? Ui::badge('aktiviert', 'success', 'check') : Ui::badge('nicht aktiviert', 'danger', 'close') ?></dd>
                <dt>Datenbank</dt><dd><?= e($config['database'] !== '' ? $config['database'] : '—') ?> · <?= e($config['username'] !== '' ? $config['username'] : '—') ?></dd>
                <dt>Treiber</dt><dd><a href="/system/system/mssql-drivers">Treiberprüfung öffnen</a></dd>
            </dl>
            <p class="w-small w-muted">Translogica wird nur vom Hintergrund-Worker gelesen (Plesk-Aufgabe „Translogica-Testlauf-Worker“, jede Minute, Plesk-PHP 8.5).</p>
        </div>
    </section>
    <section class="wc-section" id="tlSyncRun"<?= $busy ? ' data-run="'.(int)$latest['id'].'"' : '' ?>>
        <div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Letzter Testlauf</h2></div></div>
        <div class="wc-section__body">
            <?php if ($latest === null): ?>
                <p>Noch kein Testlauf.</p>
            <?php else: ?>
                <dl class="wc-tl-sync__facts">
                    <dt>Status</dt><dd><span data-tl-sync-status><?= e($statusText[$latest['status']] ?? $latest['status']) ?></span> · <span data-tl-sync-message><?= e((string)$latest['message']) ?></span></dd>
                    <dt>Gestartet</dt><dd><?= e($date($latest['started_at'] ?: $latest['created_at'])) ?></dd>
                    <?php if (!empty($latest['summary']['duration_seconds'])): ?><dt>Dauer</dt><dd><?= e(number_format((float)$latest['summary']['duration_seconds'], 1, ',', '')) ?> s · <?= (int)($latest['summary']['tl_addresses'] ?? 0) ?> TL-Adressen</dd><?php endif; ?>
                    <?php if ($viesStatus !== null): ?>
                        <dt>VIES-Prüfungen</dt><dd data-tl-vies-open><?= e(\App\Views\TranslogicaViesStatusRenderer::openText($viesStatus)) ?></dd>
                        <dt>VIES</dt><dd data-tl-vies-state><?= \App\Views\TranslogicaViesStatusRenderer::viesHtml($viesStatus) ?></dd>
                    <?php endif; ?>
                </dl>
                <?php if ((string)$latest['status'] === 'failed' && (string)$latest['error_text'] !== ''): ?><p class="uk-text-danger"><?= e((string)$latest['error_text']) ?></p><?php endif; ?>
                <?php if ($completed !== null && (int)$completed['id'] !== (int)$latest['id']): ?><p class="w-small w-muted">Angezeigt wird der letzte abgeschlossene Lauf vom <?= e($date($completed['finished_at'])) ?>.</p><?php endif; ?>
            <?php endif; ?>
        </div>
    </section>
</div>

<?php if (!empty($import['ready'])) require __DIR__.'/translogica-sync-import.php'; ?>

<?php if ($tenants !== []): ?>
<nav class="wc-tabs wc-tenant-switcher" aria-label="Mandant">
    <?php foreach ($tenants as $id => $name): ?>
        <a class="wc-tabs__item" href="<?= e($path.'?tenant='.(int)$id) ?>"<?= $id === $tenantId ? ' aria-current="page"' : '' ?>><?= e($name) ?></a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>

<?php if ($result === null): ?>
    <div class="wc-section"><div class="wc-section__body"><p><?= $completed === null ? 'Noch kein abgeschlossener Testlauf. Mit „Testlauf starten“ einreihen.' : 'Kein Ergebnis für diesen Mandanten.' ?></p></div></div>
<?php else: ?>
    <form method="get" action="<?= e($path) ?>" class="wc-filter-surface wc-tl-sync__filter">
        <input type="hidden" name="tenant" value="<?= (int)$tenantId ?>">
        <input type="hidden" name="category" value="<?= e($category) ?>">
        <div class="wc-tl-sync__categories" role="group" aria-label="Kategorien">
            <a class="wc-button <?= $category === '' ? 'wc-button--primary' : 'wc-button--secondary' ?>" href="<?= e($query(['category' => '', 'page' => null])) ?>"<?= $category === '' ? ' aria-current="page"' : '' ?>>Alle <?= (int)($result['all'] ?? array_sum($result['counts'])) ?></a>
            <?php foreach ($labels as $key => $label): ?>
                <a class="wc-button <?= $category === $key ? 'wc-button--primary' : 'wc-button--secondary' ?>" href="<?= e($query(['category' => $key, 'page' => null])) ?>"<?= $category === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?> <?= (int)$result['counts'][$key] ?></a>
            <?php endforeach; ?>
        </div>
        <div class="wc-filter-surface__form">
            <div class="wc-field">
                <label class="wc-field__label" for="tlSyncSearch">Suche</label>
                <input class="wc-input" id="tlSyncSearch" name="q" type="search" value="<?= e($search) ?>" placeholder="Name, TL-Nr., UID oder Ort">
            </div>
            <div class="wc-actions">
                <button type="submit" class="wc-button wc-button--secondary"><span uk-icon="search" aria-hidden="true"></span><span>Filtern</span></button>
                <?php if ($search !== ''): ?><a class="wc-button wc-button--ghost" href="<?= e($query(['q' => '', 'page' => null])) ?>"><span uk-icon="refresh" aria-hidden="true"></span><span>Zurücksetzen</span></a><?php endif; ?>
            </div>
        </div>
    </form>

    <?= \App\Views\PaginationRenderer::render(array_filter(['tenant' => $tenantId, 'category' => $category, 'q' => $search], static fn($v) => $v !== '' && $v !== 0), $path, ['total' => $result['total'], 'per_page' => $result['per_page'], 'page' => $result['page'], 'pages' => $result['pages'], 'offset' => $result['offset'], 'allowed' => \App\Services\TranslogicaSyncRunService::PER_PAGE]) ?>

    <div class="wc-table-wrap">
        <table class="wc-table wc-table--responsive wc-tl-sync__table">
            <thead><tr>
                <th scope="col">Unternehmen / TL-Nr.</th>
                <th scope="col">Rolle</th>
                <th scope="col">Zuordnung</th>
                <th scope="col">Abweichungen und Hinweise</th>
            </tr></thead>
            <tbody>
            <?php if ($result['rows'] === []): ?>
                <tr><td colspan="4">Keine Einträge für diese Auswahl.</td></tr>
            <?php endif; ?>
            <?php foreach ($result['rows'] as $rowIndex => $row): $p = $row['payload']; $main = $p['main'] ?? null; $branches = $p['branches'] ?? []; $detailId = 'tlSyncDetail'.(int)$rowIndex; ?>
                <?php $liveDecision = $import['decisions'][(string)$row['tl_customer_no']] ?? null; ?>
                <tr class="wc-tl-sync__row" id="tl-<?= e((string)$row['tl_customer_no']) ?>">
                    <td data-label="Unternehmen / TL-Nr.">
                        <div class="wc-tl-sync__head">
                            <strong class="wc-tl-sync__name" title="<?= e((string)$p['name']) ?>"><?= e((string)$p['name']) ?></strong>
                            <button type="button" class="wc-tl-sync__toggle" data-tl-sync-toggle aria-expanded="false" aria-controls="<?= e($detailId) ?>" aria-label="Details zu <?= e((string)$p['name']) ?> anzeigen" title="Details anzeigen"><span uk-icon="chevron-down" aria-hidden="true"></span></button>
                        </div>
                        <div class="w-small">TL-Nr. <?= e((string)$row['tl_customer_no']) ?><?= $p['uid'] !== '' ? ' · '.e((string)$p['uid']) : '' ?><?= !empty($p['private']) ? ' · Privatperson' : '' ?></div>
                        <?php if ($main): ?><div class="w-small w-muted"><?= e(trim($main['street'].', '.$main['zip'].' '.$main['city'].', '.$country((string)$main['country']), ', ')) ?></div><?php endif; ?>
                        <div><?= Ui::badge($labels[$row['category']] ?? $row['category'], $badge[$row['category']] ?? 'neutral') ?><?php if ($liveDecision !== null): ?> <?= Ui::badge(\App\Services\TranslogicaImportService::DECISIONS[$liveDecision['decision']].($liveDecision['decision'] === 'assign' && $liveDecision['customer_name'] !== '' ? ': '.$liveDecision['customer_name'] : ''), ['release' => 'success', 'exclude' => 'neutral', 'assign' => 'info'][$liveDecision['decision']] ?? 'neutral') ?><?php endif; ?></div>
                    </td>
                    <?php $plan = $p['plan'] ?? []; $vies = $p['vies'] ?? ['status' => 'none']; $source = (string)($plan['main_source'] ?? ($main ? 'tl' : 'unclear')); ?>
                    <td data-label="Rolle">
                        <?= e(($roleText[$source] ?? 'Hauptadresse').($source === 'cluster' ? ' '.(string)($plan['main_tl_no'] ?? '') : '').(!empty($plan['main_billing']) ? ' + Rechnungsadresse' : '')) ?>
                        <?php if (($plan['tl_role'] ?? '') === 'branch'): ?><div class="w-small">TL-Adresse: Niederlassung<?= !empty($plan['tl_billing']) ? ' + Rechnungsadresse' : '' ?></div><?php endif; ?>
                        <?php if (!empty($plan['wc_main_to_branch'])): ?><div class="w-small">Bisherige Hauptadresse: Niederlassung</div><?php endif; ?>
                        <?php if (!empty($plan['promote_branch_id'])): ?><div class="w-small">WeConnect-Niederlassung wird Hauptadresse: <?= e((string)($plan['promote_branch_name'] ?? '')) ?></div><?php endif; ?>
                        <?php if (in_array($vies['status'] ?? '', ['pending', 'unparsed'], true)): ?><div><?= Ui::badge('VIES-Prüfung ausstehend', 'neutral') ?></div>
                        <?php elseif (in_array($vies['status'] ?? '', ['none', 'no_address'], true) && ($p['uid'] ?? '') !== ''): ?><div class="w-small w-muted">keine VIES-Adresse (DE/ES/Drittland)</div>
                        <?php elseif (($vies['status'] ?? '') === 'invalid'): ?><div class="w-small w-muted">UID laut VIES ungültig</div><?php endif; ?>
                        <?php if ($branches !== []): ?><div class="w-small"><?= count($branches) ?> Niederlassung<?= count($branches) === 1 ? '' : 'en' ?></div><?php endif; ?>
                        <?php if (($p['main_note'] ?? '') !== ''): ?><div class="w-small w-muted"><?= e((string)$p['main_note']) ?></div><?php endif; ?>
                    </td>
                    <td data-label="Zuordnung">
                        <?= e($match[$row['match_type']] ?? $row['match_type']) ?>
                        <?php // Kein Link in der Übersichtszeile (Nutzer 19.11.2026): Klick auf die Zeile oder den Pfeil-Button klappt die Details auf; „Unternehmen öffnen“ steht dort. ?>
                        <?php if (!empty($p['wc_customer'])): ?><div class="w-small"><?= e((string)$p['wc_customer']['name']) ?></div><?php endif; ?>
                    </td>
                    <td data-label="Abweichungen und Hinweise">
                        <?php foreach (($p['reasons'] ?? []) as $reason): ?><div class="uk-text-danger w-small"><?= e((string)$reason) ?></div><?php endforeach; ?>
                        <?php foreach (($p['similar'] ?? []) as $similar): ?><div class="w-small">Ähnlich (<?= e((string)$similar['match']) ?>): <a href="<?= e('/system/customers/show?id='.(int)$similar['id']) ?>" target="_blank" rel="noopener"><?= e((string)$similar['name']) ?></a><?= e(' · '.trim($similar['zip'].' '.$similar['city']).' · UID '.($similar['uid'] !== '' ? $similar['uid'] : '—')) ?></div><?php endforeach; ?>
                        <?php // Geplante Änderungen nach Aktion gruppiert (Nutzerauftrag 19.11.2026, Darstellung freigegeben). ?>
                        <?php $changeGroups = \App\Views\TranslogicaSyncChangeList::groups($p, (string)$row['tl_customer_no'], $country); ?>
                        <?php if ($changeGroups['create'] !== null): ?><div class="wc-tl-sync__group"><div class="wc-tl-sync__group-title">Wird angelegt</div><div><?= e($changeGroups['create']['name']) ?></div><div class="w-small"><?= e($changeGroups['create']['address']) ?></div></div><?php endif; ?>
                        <?php if ($changeGroups['changed'] !== []): ?><div class="wc-tl-sync__group"><div class="wc-tl-sync__group-title">Wird geändert</div><ul class="wc-tl-sync__diff">
                            <?php foreach ($changeGroups['changed'] as $change): ?><li><span class="w-muted"><?= e($change['label']) ?>:</span> <del class="wc-tl-sync__old"><?= e($change['old']) ?></del> → <strong><?= e($change['new']) ?></strong></li><?php endforeach; ?>
                        </ul></div><?php endif; ?>
                        <?php if ($changeGroups['added'] !== []): ?><div class="wc-tl-sync__group"><div class="wc-tl-sync__group-title">Wird ergänzt</div><ul class="wc-tl-sync__diff">
                            <?php foreach ($changeGroups['added'] as $change): ?><li><span class="w-muted"><?= e($change['label']) ?>:</span> <strong><?= e($change['new']) ?></strong></li><?php endforeach; ?>
                        </ul></div><?php endif; ?>
                        <?php foreach (['contacts' => 'Ansprechpartner', 'branches' => 'Niederlassungen'] as $groupKey => $groupTitle): if ($changeGroups[$groupKey] === []) continue; ?><div class="wc-tl-sync__group"><div class="wc-tl-sync__group-title"><?= e($groupTitle) ?></div><ul class="wc-tl-sync__diff">
                            <?php foreach ($changeGroups[$groupKey] as $entry): ?><li><?= e($entry) ?></li><?php endforeach; ?>
                        </ul></div><?php endforeach; ?>
                        <div class="wc-tl-sync__hints">
                        <?php if (($vies['status'] ?? '') === 'ok'): ?><div class="w-small">VIES: <?= e((string)$vies['address']) ?><?php if (isset($vies['score_tl'])): ?> · Übereinstimmung <?= (int)$vies['score_tl'] ?> %<?= isset($vies['score_wc']) ? ' (WeConnect '.(int)$vies['score_wc'].' %)' : '' ?><?php endif; ?></div><?php if (($plan['rule'] ?? '') === \App\Services\TranslogicaSyncComparison::RULE_SPELLING_FILL): ?><div class="w-small">Regel: ohne Prüfung (VIES-Schreibweise, Auffüllen, Name/Zahlung aus TL)</div><?php elseif (($vies['spelling'] ?? '') !== ''): ?><div class="w-small">Schreibweise: <?= $vies['spelling'] === 'tl' ? 'TL' : 'VIES' ?></div><?php endif; ?>
                        <?php elseif (($vies['status'] ?? '') === 'unparsed'): ?><div class="w-small">VIES: <?= e((string)$vies['address']) ?> · nicht zerlegbar, erneute Prüfung eingeplant</div><?php endif; ?>
                        <?php if (!empty($p['uid_group'])): ?><div class="w-small">Gleiche UID wie TL-Nr. <?= e(implode(', ', $p['uid_group'])) ?> → ein Unternehmen</div><?php endif; ?>
                        <?php if ($row['category'] !== 'review' || !empty($p['payment']['title'])): ?><div class="w-small">Zahlung TL: <?= e((string)($p['payment']['title'] ?? '—')) ?></div><?php endif; ?>
                        </div>
                    </td>
                </tr>
                <tr class="wc-tl-sync__detail" id="<?= e($detailId) ?>" hidden>
                    <td colspan="4"><?php if (!empty($import['ready'])) require __DIR__.'/translogica-sync-actions.php'; ?><?php require __DIR__.'/translogica-sync-detail.php'; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php
$sender = $report['sender'] ?? null;
$reportState = $report['state'] ?? [];
$reportStatus = ['sent' => 'versendet', 'no_cases' => 'keine Prüffälle – nicht versendet', 'no_sender' => 'kein Absender – nicht versendet', 'no_recipients' => 'keine Empfänger – nicht versendet', 'failed' => 'fehlgeschlagen, wird wiederholt', 'failed_final' => 'fehlgeschlagen'];
?>
<?php
$thresholdValue = static fn(string $field): string => $thresholdInput !== null ? (string)($thresholdInput[$field] ?? '') : (string)$thresholds[$field];
$firstThresholdError = array_key_first(array_intersect_key(['same' => 1, 'review' => 1], $thresholdErrors));
?>
<section class="wc-section wc-tl-sync__report" id="tlSyncThresholds">
    <div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Schwellwerte VIES-Abgleich</h2></div></div>
    <div class="wc-section__body">
        <p class="w-small w-muted">Übereinstimmung der Adresse mit VIES in Prozent. Ab „Gleich ab“ (bei gleicher PLZ) gilt die Adresse als gleich, ab „Prüffall ab“ wird sie Prüffall, darunter gilt sie als verschieden. Änderungen gelten ab dem nächsten Testlauf.</p>
        <form method="post" action="<?= e($path) ?>#tlSyncThresholds" class="wc-tl-sync__thresholds" novalidate>
            <?= csrf_field() ?><input type="hidden" name="action" value="vies_thresholds">
            <?php foreach (['same' => 'Gleich ab (%)', 'review' => 'Prüffall ab (%)'] as $field => $label): $fieldError = (string)($thresholdErrors[$field] ?? ''); ?>
                <div class="wc-field<?= $fieldError !== '' ? ' wc-field--error' : '' ?>">
                    <label class="wc-field__label" for="tlSyncThreshold-<?= $field ?>"><?= e($label) ?></label>
                    <input class="wc-input" id="tlSyncThreshold-<?= $field ?>" name="<?= $field ?>" type="number" min="<?= $field === 'same' ? 1 : 0 ?>" max="100" step="1" inputmode="numeric" required value="<?= e($thresholdValue($field)) ?>"<?= $fieldError !== '' ? ' aria-invalid="true" aria-describedby="tlSyncThreshold-'.$field.'-error"' : '' ?><?= $firstThresholdError === $field ? ' autofocus' : '' ?>>
                    <?php if ($fieldError !== ''): ?><div class="wc-field__error" id="tlSyncThreshold-<?= $field ?>-error" role="alert"><?= e($fieldError) ?></div><?php endif; ?>
                </div>
            <?php endforeach; ?>
            <div class="wc-field wc-tl-sync__thresholds-action"><span class="wc-field__label" aria-hidden="true">&nbsp;</span><button type="submit" class="wc-button wc-button--secondary"><span uk-icon="check" aria-hidden="true"></span><span>Schwellwerte speichern</span></button></div>
        </form>
    </div>
</section>
<section class="wc-section wc-tl-sync__report" id="tlSyncReport">
    <div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Wochenreport</h2></div></div>
    <div class="wc-section__body">
        <dl class="wc-tl-sync__facts">
            <dt>Absender</dt>
            <dd><?php if ($sender === null): ?><?= Ui::badge('nicht festgelegt', 'warning', 'warning') ?><?php else: ?><?= e(trim($sender['name'].' <'.$sender['address'].'>')) ?> · <?= e($sender['user_name']) ?> <?= $sender['usable'] ? Ui::badge('versandbereit', 'success', 'check') : Ui::badge('nicht versandbereit', 'danger', 'close') ?><?php endif; ?></dd>
            <dt>Empfänger</dt><dd><?php $recipientCount = count($report['recipients'] ?? []); ?><?= $recipientCount ?> <?= $recipientCount === 1 ? 'aktiver Sysadmin' : 'aktive Sysadmins' ?></dd>
            <dt>Versand</dt><dd>montags ab 7:00 Uhr, nur wenn es Prüffälle gibt</dd>
            <dt>Letzter Lauf</dt><dd><?= $reportState === [] ? '—' : e(($reportStatus[$reportState['status'] ?? ''] ?? (string)($reportState['status'] ?? '')).' · KW '.substr((string)($reportState['week'] ?? ''), -2).' · '.(string)($reportState['message'] ?? '')) ?></dd>
        </dl>
        <form method="post" action="<?= e($path) ?>#tlSyncReport" class="wc-tl-sync__sender">
            <?= csrf_field() ?><input type="hidden" name="action" value="report_sender">
            <div class="wc-field">
                <label class="wc-field__label" for="tlSyncSender">Mein Postfach als Absender</label>
                <select class="wc-select" id="tlSyncSender" name="mailbox_id">
                    <option value="0">Kein Absender (Report wird nicht versendet)</option>
                    <?php foreach (($report['options'] ?? []) as $option): ?>
                        <option value="<?= (int)$option['id'] ?>"<?= $sender !== null && (int)$sender['mailbox_id'] === (int)$option['id'] && (int)$sender['user_id'] === (int)\current_user_id() ? ' selected' : '' ?>><?= e(trim(($option['display_name'] ?: $option['mailbox_address']).' <'.$option['mailbox_address'].'>')) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="wc-actions"><button type="submit" class="wc-button wc-button--secondary"><span uk-icon="check" aria-hidden="true"></span><span>Absender speichern</span></button></div>
        </form>
        <?php if (($report['options'] ?? []) === []): ?><p class="w-small w-muted">Für dich ist kein versandfähiges Microsoft-Postfach verbunden.</p><?php endif; ?>
    </div>
</section>
<?php if ($viesStatus !== null && ($viesStatus['open'] > 0 || $busy)): ?>
<script>(function(){var box=document.getElementById('tlSyncRun');var open=box&&box.querySelector('[data-tl-vies-open]');var state=box&&box.querySelector('[data-tl-vies-state]');if(!open||!state)return;var timer=0;function stop(){if(timer){window.clearInterval(timer);timer=0;}}function tick(){if(document.hidden)return;fetch('<?= e($path) ?>/vies-status',{credentials:'same-origin',cache:'no-store'}).then(function(r){return r.ok?r.json():null;}).then(function(s){if(!s||s.status!=='ok')return;open.textContent=s.open_text;state.innerHTML=s.vies_html;if(s.open===0&&!box.hasAttribute('data-run'))stop();}).catch(function(){});}function start(){if(!timer)timer=window.setInterval(tick,10000);}document.addEventListener('visibilitychange',function(){if(!document.hidden&&timer)tick();});start();})();</script>
<?php endif; ?>
<?php if (!empty($import['open'])): ?>
<script>(function(){var box=document.getElementById('tlSyncImport');var id=box&&box.getAttribute('data-import-run');if(!id)return;var timer=window.setInterval(function(){fetch('<?= e($path) ?>/import-status?id='+encodeURIComponent(id),{credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json();}).then(function(s){var st=box.querySelector('[data-tl-import-message]');if(st&&s.message)st.textContent=s.message;if(s.status==='completed'||s.status==='failed'){window.clearInterval(timer);window.location.reload();}}).catch(function(){});},5000);})();</script>
<?php endif; ?>
<?php if ($busy): ?>
<script>(function(){var box=document.getElementById('tlSyncRun');if(!box)return;var id=box.getAttribute('data-run');var timer=window.setInterval(function(){fetch('<?= e($path) ?>/status?id='+encodeURIComponent(id),{credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json();}).then(function(s){var st=box.querySelector('[data-tl-sync-message]');if(st&&s.message)st.textContent=s.message;if(s.status==='completed'||s.status==='failed'){window.clearInterval(timer);window.location.reload();}}).catch(function(){});},5000);})();</script>
<?php endif; ?>
<?php if (($result !== null && $result['rows'] !== []) || !empty($import['ready'])): $jsVersion = substr((string)@hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/translogica-sync.js'), 0, 12); ?>
<script src="/assets/admin/translogica-sync.js?v=<?= e($jsVersion) ?>" defer></script>
<?php endif; ?>
<?php page_end(); ?>
