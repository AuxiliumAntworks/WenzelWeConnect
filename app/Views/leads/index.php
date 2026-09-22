<?php

use App\Admin\Ui;

/** @var string $pageTitle */
/** @var string $pageSubtitle */
/** @var string $query */
/** @var string $type */
/** @var string $status */
/** @var string $completion */
/** @var string $responsibleUserFilter */
/** @var list<array{id:int|string,name:string,display_name:string}> $leadFilterUsers */
/** @var string $scope */
/** @var int $offerId */
/** @var int $leadTotal */
/** @var bool $softDeleteEnabled */
/** @var bool $showDeleted */
/** @var array<string,int> $pagination */
/** @var list<array<string,mixed>> $rows */

\page_start($pageTitle, $pageSubtitle);
\alert_saved();
$leadListReturnTo = \App\Services\AdminFilterMemoryService::returnUrl($_SESSION, $_SERVER['REQUEST_URI'] ?? '/admin/leads', ['/admin/leads'], '/admin/leads');
$leadListReturnParam = rawurlencode($leadListReturnTo);
$leadListTimezone = new \DateTimeZone('Europe/Vienna');
$leadTodayStart = new \DateTimeImmutable('today', $leadListTimezone);
$leadTomorrowStart = $leadTodayStart->modify('+1 day');
$leadPeriodForTimestamp = static function(int $timestamp) use ($leadTodayStart, $leadTomorrowStart): string {
    if ($timestamp >= $leadTomorrowStart->getTimestamp()) {
        return 'future';
    }
    if ($timestamp >= $leadTodayStart->getTimestamp()) {
        return 'current';
    }
    return 'past';
};
$leadPeriodMeta = [
    'future' => ['label' => 'Zukünftig', 'description' => 'Geplante Termine und Wiedervorlagen', 'icon' => 'clock'],
    'current' => ['label' => 'Aktuell / heute', 'description' => 'Aktivitäten des heutigen Tages', 'icon' => 'calendar'],
    'past' => ['label' => 'Vergangen', 'description' => 'Zeitlich zurückliegende Aktivitäten', 'icon' => 'history'],
];
$leadPeriodCounts = ['future' => 0, 'current' => 0, 'past' => 0];
foreach ($rows as $periodRow) {
    $periodIsFollowUp = (string)($periodRow['list_date_kind'] ?? '') === 'follow_up';
    $periodDate = $periodIsFollowUp
        ? \App\Services\LeadDateService::local($periodRow, 'follow_up_at')
        : \App\Services\LeadDateService::activity($periodRow);
    $periodTimestamp = $periodDate ? $periodDate->getTimestamp() : time();
    $leadPeriodCounts[$leadPeriodForTimestamp($periodTimestamp)]++;
}
?>
<link rel="stylesheet" href="/assets/admin/leads.css?v=16">

<?php if (isset($_GET['deleted'])): ?>
    <?= Ui::alert('Der Lead wurde gelöscht und aus der aktiven Übersicht entfernt.', 'success', 'Lead gelöscht') ?>
<?php endif; ?>
<?php if (isset($_GET['already_deleted'])): ?>
    <?= Ui::alert('Dieser Lead war bereits gelöscht.', 'warning', 'Bereits gelöscht') ?>
<?php endif; ?>
<?php if ($scope === 'mine'): ?>
    <?php Ui::toast('Es werden nur Leads angezeigt, für die Sie verantwortlich sind oder die Sie angelegt beziehungsweise zuletzt bearbeitet haben.', 'info', 'Meine Leads'); ?>
<?php endif; ?>
<?php if ($offerId > 0): ?>
    <?= Ui::alert('Es werden nur Leads zum Angebot #'.$offerId.' angezeigt.', 'info', 'Angebotsfilter aktiv') ?>
<?php endif; ?>
<?php if ($showDeleted): ?>
    <?= Ui::alert('Diese Einträge sind ausgeblendet und bleiben zur Nachvollziehbarkeit erhalten.', 'warning', 'Gelöschte Leads') ?>
<?php endif; ?>

<div class="wc-filter-surface">
    <form method="get" class="wc-filter-surface__form w-filter-grid w-lead-list-filters" id="leadFilterForm">
        <?php if ($scope === 'mine'): ?><input type="hidden" name="scope" value="mine"><?php endif; ?>
        <?php if ($offerId > 0): ?><input type="hidden" name="offer_id" value="<?= $offerId ?>"><?php endif; ?>
        <input type="hidden" name="page" value="1">
        <input type="hidden" name="per_page" value="<?= (int)$pagination['per_page'] ?>">

        <div class="wc-field w-lead-live-search">
            <label class="wc-field__label" for="leadLiveSearch">Livesuche</label>
            <div class="uk-inline uk-width-1-1">
                <span class="uk-form-icon" uk-icon="search"></span>
                <input class="wc-input" id="leadLiveSearch" name="q" value="<?= e($query) ?>" placeholder="Kunde, Lead, Angebot oder Kontakt …" autocomplete="off">
            </div>
        </div>
        <div class="wc-field">
            <label class="wc-field__label" for="leadTypeFilter">Leadart</label>
            <select class="wc-select" id="leadTypeFilter" name="type">
                <option value="">Alle</option>
                <?php foreach (\App\Services\LeadCatalogService::types() as $key => $label): ?>
                    <option value="<?= e($key) ?>"<?= \selected($type, $key) ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="wc-field">
            <label class="wc-field__label" for="leadStatusFilter">Status</label>
            <select class="wc-select" id="leadStatusFilter" name="status">
                <option value="">Alle</option>
                <?php foreach ($leadStatusOptions as $key => $label): ?>
                    <option value="<?= e($key) ?>"<?= \selected($status, $key) ?>><?= e($label) ?></option>
                <?php endforeach; ?>
                <?php if ($softDeleteEnabled): ?>
                    <option value="deleted"<?= \selected($status, 'deleted') ?>>Gelöscht</option>
                <?php endif; ?>
            </select>
        </div>
        <div class="wc-field">
            <label class="wc-field__label" for="leadCompletionFilter">Abschluss</label>
            <select class="wc-select" id="leadCompletionFilter" name="completion">
                <option value="active"<?= \selected($completion, 'active') ?>>Nicht abgeschlossen</option>
                <option value="all"<?= \selected($completion, 'all') ?>>Alle Leads</option>
                <option value="closed"<?= \selected($completion, 'closed') ?>>Nur abgeschlossen</option>
            </select>
        </div>
        <div class="wc-field w-lead-responsible-filter">
            <label class="wc-field__label" for="leadResponsibleFilter">Verantwortlich</label>
            <select class="wc-select" id="leadResponsibleFilter" name="responsible_user_id">
                <option value="">Alle Verantwortlichen</option>
                <option value="unassigned"<?= \selected($responsibleUserFilter, 'unassigned') ?>>Nicht zugewiesen</option>
                <?php foreach (\App\Services\PersonNameService::forList($leadFilterUsers) as $user): ?>
                    <option value="<?= (int)$user['id'] ?>"<?= \selected($responsibleUserFilter, (string)$user['id']) ?>><?= e((string)$user['display_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="wc-actions w-lead-filter-submit">
            <?= Ui::button('Filtern', '', 'secondary', 'search', ['type' => 'submit']) ?>
            <?= Ui::button('Zurücksetzen', '/admin/leads?_filter_reset=1', 'ghost', 'close', ['id' => 'leadLiveSearchReset', 'data-filter-reset' => 'true']) ?>
        </div>
    </form>

    <div class="wc-actions wc-filter-surface__actions w-lead-list-actions-bar">
        <span class="w-small w-muted w-lead-live-meta" id="leadLiveSearchCount"><?= $query !== '' ? $leadTotal.' Treffer im Gesamtbestand' : '' ?></span>
        <?= $scope === 'mine'
            ? Ui::button('Alle Leads', '/admin/leads?_filter_reset=1', 'secondary', 'list', ['data-filter-reset' => 'true'])
            : Ui::button('Meine Leads', '/admin/leads?scope=mine', 'secondary', 'user') ?>
        <?= Ui::button('Kalender', '/admin/leads/calendar', 'secondary', 'calendar') ?>
        <?= Ui::button('E-Mail einlesen', '/admin/leads/mail-inbox', 'secondary', 'mail') ?>
        <?php if (\App\Auth\Auth::can('offers.mail') && \App\Auth\Auth::can('customers.edit')): ?><?= Ui::button('Mail an Kunde', '/admin/leads/send-external', 'main-action', 'mail') ?><?php endif; ?>
        <?= Ui::button('Neuer Lead', '/admin/leads/create?return_to='.$leadListReturnParam, 'primary', 'plus') ?>
        <?php if (\App\Auth\Auth::can('customers.view') && \App\Auth\Auth::can('customers.edit') && \App\Auth\Auth::can('offers.mail')): ?><?= Ui::button('Interne Transportanfrage', '/admin/transport-requests/create', 'secondary', 'file-edit') ?><?php endif; ?>
    </div>
</div>

<?= \App\Views\PaginationRenderer::render($_GET, (string)($_SERVER['REQUEST_URI'] ?? ''), $pagination) ?>

<section class="wc-card">
    <div class="wc-card__header">
        <div>
            <h2 class="wc-card__title">Leadübersicht</h2>
            <p class="wc-card__subtitle"><?= $leadTotal ?> <?= $leadTotal === 1 ? 'Eintrag' : 'Einträge' ?></p>
        </div>
        <div class="wc-actions w-lead-period-jumps" aria-label="Zu einem Zeitraum springen">
            <?php foreach (['current', 'future', 'past'] as $periodKey): ?>
                <?php if ($leadPeriodCounts[$periodKey] < 1) { continue; } ?>
                <?php $period = $leadPeriodMeta[$periodKey]; ?>
                <?= Ui::button(
                    $period['label'].' ('.$leadPeriodCounts[$periodKey].')',
                    '#lead-period-'.$periodKey,
                    $periodKey === 'current' ? 'primary' : 'secondary',
                    $period['icon'],
                    ['class' => 'wc-button--small']
                ) ?>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="wc-table-wrap">
        <table class="wc-table" id="leadListTable">
            <thead>
                <tr>
                    <th class="w-lead-type-cell"><span class="uk-hidden">Leadart</span></th>
                    <th>Datum / Wiedervorlage</th>
                    <th>Lead</th>
                    <th>Kunde / Angebot</th>
                    <th>Verantwortlich</th>
                    <th>Status</th>
                    <th class="uk-text-right">Aktionen</th>
                </tr>
            </thead>
            <tbody>
            <?php $previousLeadPeriod = null; ?>
            <?php foreach ($rows as $row): ?>
                <?php
                $isFollowUpDate = (string)($row['list_date_kind'] ?? '') === 'follow_up';
                $leadDate = $isFollowUpDate
                    ? \App\Services\LeadDateService::local($row, 'follow_up_at')
                    : \App\Services\LeadDateService::activity($row);
                $leadDateTimestamp = $leadDate ? $leadDate->getTimestamp() : time();
                $leadPeriod = $leadPeriodForTimestamp($leadDateTimestamp);
                $leadPeriodChanged = $leadPeriod !== $previousLeadPeriod;
                $previousLeadPeriod = $leadPeriod;
                $periodMeta = $leadPeriodMeta[$leadPeriod];
                $typeCode = (string)$row['lead_type_code'];
                $typeIcon = \App\Services\LeadCatalogService::typeIcon($typeCode);
                $typeLabel = \App\Services\LeadCatalogService::typeLabel($typeCode);
                $statusCode = (string)$row['status_code'];
                $statusVariant = $statusCode === 'waiting_customer' ? 'warning' : ($statusCode === 'completed' ? 'success' : 'neutral');
                $followUpCount = max(0, (int)($row['follow_up_count'] ?? 0));
                $followUpState = $isFollowUpDate ? ($leadDateTimestamp < $leadTodayStart->getTimestamp() ? 'overdue' : ($leadDateTimestamp < $leadTomorrowStart->getTimestamp() ? 'today' : 'planned')) : '';
                $searchText = implode(' ', array_filter([
                    (string)$row['subject'],
                    $typeLabel,
                    (string)($row['contact_name'] ?? ''),
                    (string)$row['customer_name'],
                    (string)($row['offer_number'] ?? ''),
                    (string)($row['user_name'] ?? ''),
                    \App\Services\LeadCatalogService::label($leadStatusLabels, $statusCode),
                    date('d.m.Y H:i', $leadDateTimestamp),
                ]));
                ?>
                <?php if ($leadPeriodChanged): ?>
                    <tr class="w-lead-period-divider is-<?= e($leadPeriod) ?>" id="lead-period-<?= e($leadPeriod) ?>">
                        <td colspan="7">
                            <span class="w-lead-period-divider__icon" uk-icon="<?= e($periodMeta['icon']) ?>"></span>
                            <span><strong><?= e($periodMeta['label']) ?></strong><small><?= e($periodMeta['description']) ?> · <?= (int)$leadPeriodCounts[$leadPeriod] ?> auf dieser Seite</small></span>
                        </td>
                    </tr>
                <?php endif; ?>
                <tr id="lead-<?= (int)$row['id'] ?>" class="js-lead-row w-lead-period-row is-<?= e($leadPeriod) ?><?= $isFollowUpDate ? ' has-follow-up is-follow-up-'.e($followUpState) : '' ?>" data-search="<?= e(mb_strtolower($searchText, 'UTF-8')) ?>" data-row-link="/admin/leads/show?id=<?= (int)$row['id'] ?>">
                    <td class="w-lead-type-cell"><span class="w-lead-type-icon" uk-icon="<?= e($typeIcon) ?>" title="<?= e($typeLabel) ?>" aria-label="<?= e($typeLabel) ?>"></span></td>
                    <td class="w-lead-date-cell"><div class="w-lead-date-day"><?= e(date('d.m.Y', $leadDateTimestamp)) ?></div><div class="w-small w-muted w-lead-date-time"><?= e(date('H:i', $leadDateTimestamp)) ?></div><?php if ($isFollowUpDate): ?><span class="w-lead-follow-up-label is-<?= e($followUpState) ?>"><span uk-icon="clock"></span><?= $followUpState==='overdue'?'Überfällige Wiedervorlage':($followUpState==='today'?'Wiedervorlage heute':'Wiedervorlage') ?><?= $followUpCount>1?' · '.$followUpCount:'' ?></span><?php endif; ?></td>
                    <td><strong><?= e((string)$row['subject']) ?></strong><div class="w-small w-muted"><?= e($typeLabel) ?><?= !empty($row['contact_name']) ? ' · '.e(\App\Services\PersonNameService::admin(['name'=>$row['contact_name']])) : '' ?></div></td>
                    <td><a href="/admin/customers/show?id=<?= (int)$row['customer_id'] ?>"><?= e((string)$row['customer_name']) ?></a><div class="w-small w-muted"><?= e((string)($row['offer_number'] ?: 'ohne Angebotsbezug')) ?></div></td>
                    <td><?= e(\App\Services\PersonNameService::admin(['name'=>$row['user_name'] ?? '']) ?: '—') ?></td>
                    <td><?= Ui::badge(\App\Services\LeadCatalogService::label($leadStatusLabels, $statusCode), $statusVariant) ?></td>
                    <td>
                        <div class="w-lead-list-actions">
                            <div class="w-lead-list-actions__primary">
                                <?= Ui::button('Details', '/admin/leads/show?id='.(int)$row['id'], 'main-action', 'search', ['class' => 'wc-button--small']) ?>
                            </div>
                            <?php if (!$showDeleted): ?>
                                <div class="w-lead-list-actions__secondary">
                                    <?= Ui::button('', '/admin/leads/edit?id='.(int)$row['id'].'&return_to='.$leadListReturnParam, 'secondary', 'pencil', [
                                        'class' => 'wc-button--small wc-button--icon',
                                        'aria-label' => 'Lead bearbeiten',
                                        'title' => 'Lead bearbeiten',
                                    ]) ?>
                                    <form method="post" action="/admin/leads/delete" onsubmit="return confirm('Lead wirklich löschen? Der Lead wird aus aktiven Listen entfernt, bleibt aber protokolliert.');">
                                        <?= \csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                        <?= Ui::button('', '', 'danger', 'trash', [
                                            'type' => 'submit',
                                            'class' => 'wc-button--small wc-button--icon',
                                            'aria-label' => 'Lead löschen',
                                            'title' => 'Lead löschen',
                                        ]) ?>
                                    </form>
                                </div>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?>
                <tr><td colspan="7"><?= Ui::emptyState('Keine Leads gefunden', 'Filter anpassen oder einen neuen Lead anlegen.', 'bolt') ?></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?= \App\Views\PaginationRenderer::render($_GET, (string)($_SERVER['REQUEST_URI'] ?? ''), $pagination) ?>
<?= \App\Views\PaginationRenderer::liveSearchScript('leadLiveSearch') ?>

<?php \page_end(); ?>
