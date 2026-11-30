<?php
/** @var array<int,array<string,mixed>> $rows */
/** @var string $query */
/** @var string $status */
/** @var int $customerId */
/** @var string $sort */
/** @var array<string,string> $sortOptions */
/** @var array<string,string> $statuses */
/** @var bool $isSuperadmin */
/** @var int $total */
/** @var array<string,int> $pagination */

$signal = $signal ?? '';
$tenant = isset($tenant) ? (int)$tenant : 0;
$paginationQuery = $_GET;
if ($tenant > 0) { $paginationQuery['tenant'] = $tenant; }
$canWrite = $canWrite ?? \App\Auth\Auth::can('tenders.edit');
$tenderUrl = static function (string $path, array $params = []) use ($tenant): string {
    if ($tenant > 0) { $params['tenant'] = $tenant; }
    return $path.($params ? '?'.http_build_query($params) : '');
};
\page_start('Cockpit', 'Tender Management für Fristen, Dokumente, Preisanfragen und interne Preisbeschaffung.');
if (isset($_GET['deleted'])): ?>
    <div class="uk-alert-success" uk-alert>Ausschreibung wurde gelöscht.</div>
<?php endif; ?>
<?php if (isset($_GET['trashed'])): ?><div class="uk-alert-success" role="status" uk-alert>Ausschreibung wurde in den Papierkorb verschoben.</div><?php endif; ?>
<?php if (isset($_GET['restored'])): ?><div class="uk-alert-success" role="status" uk-alert>Ausschreibung wurde wiederhergestellt.</div><?php endif; ?>
<?php if (isset($_GET['reminders_sent'])): ?>
    <div class="uk-alert-primary" uk-alert>Reminder geprüft: <?= (int)$_GET['reminders_sent'] ?> gesendet, <?= (int)($_GET['reminders_failed'] ?? 0) ?> fehlgeschlagen.</div>
<?php endif; ?>

<?php if(isset($reminderPreview)): ?><div class="uk-alert-primary" role="status"><?= (int)$reminderPreview['due'] ?> fällige Erinnerungen mit aktuell berechtigten Empfängern. Vorschau ohne Versand.</div><?php endif; ?>
<div class="w-actionbar">
    <div>
        <h2 class="w-card-title" id="tenderCockpitCount"><?= (int)$total ?> <?= (int)$total === 1 ? 'Ausschreibung' : 'Ausschreibungen' ?></h2>
        <p class="w-card-subtitle">Offene Ausschreibungen, Fristen und Preisabfragen im Überblick.</p>
    </div>
    <div class="w-actions">
        <?php if(!empty($canTrash)): ?><?= \App\Admin\Ui::button('Papierkorb',$tenderUrl('/system/tenders/trash'),'secondary','trash') ?><?php endif; ?>
        <?php if ($tenant > 0): ?>
            <?php if (\App\Auth\Auth::can('tenders.analytics')): ?><button type="button" class="uk-button uk-button-default" disabled title="Im Mandantenbetrieb noch nicht freigegeben"><span uk-icon="table"></span> Auswertung</button><?php endif; ?>
            <a class="uk-button uk-button-default" href="<?= \e($tenderUrl('/system/tenders/portals')) ?>"><span uk-icon="link"></span> Portalliste</a>
            <?php if($canWrite): ?><a class="uk-button uk-button-default" href="<?= \e($tenderUrl('/system/tenders',['send_reminders'=>1])) ?>"><span uk-icon="bell"></span> Reminder prüfen</a><?php endif; ?>
            <a class="uk-button uk-button-default" href="<?= \e($tenderUrl('/system/tenders/approvals')) ?>">Meine Freigaben</a>
            <a class="uk-button uk-button-default" href="<?= \e($tenderUrl('/system/tenders/inbox')) ?>">Meine Preisabfragen</a>
        <?php else: ?>
            <?php if (\App\Auth\Auth::can('tenders.analytics')): ?><a class="uk-button uk-button-default" href="/system/tenders/analysis"><span uk-icon="table"></span> Auswertung</a><?php endif; ?>
            <a class="uk-button uk-button-default" href="/system/tenders/portals"><span uk-icon="link"></span> Portalliste</a>
            <a class="uk-button uk-button-default" href="/system/tenders?send_reminders=1"><span uk-icon="bell"></span> Reminder prüfen</a>
        <?php endif; ?>
        <?php if ($canWrite): ?><a class="uk-button w-primary" href="<?= \e($tenderUrl('/system/tenders/create', $customerId > 0 ? ['customer_id'=>$customerId] : [])) ?>"><span uk-icon="plus"></span> Neue Ausschreibung</a><?php endif; ?>
    </div>
</div>

<form id="tenderLiveSearchForm" method="get" action="/system/tenders" class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom w-tender-list-filter">
    <?php if ($customerId > 0): ?><input type="hidden" name="customer_id" value="<?= $customerId ?>"><?php endif; ?>
    <?php if ($tenant > 0): ?><input type="hidden" name="tenant" value="<?= $tenant ?>"><?php endif; ?>
    <input type="hidden" name="page" value="1">
    <input type="hidden" name="signal" id="tenderSignalFilter" value="<?= \e($signal) ?>">
    <input type="hidden" name="per_page" value="<?= (int)$pagination['per_page'] ?>">
    <div class="uk-grid-small uk-flex-bottom" uk-grid>
        <div class="uk-width-1-1 uk-width-expand@m">
            <label for="tenderLiveSearchInput">Suche</label>
            <input class="uk-input" id="tenderLiveSearchInput" type="search" autocomplete="off" name="q" value="<?= \e($query) ?>" placeholder="Ausschreibungsnummer, Kunde, Titel, Kundennummer">
        </div>
        <div class="uk-width-1-4@m">
            <label for="tenderLiveSearchStatus">Status</label>
            <select class="uk-select" id="tenderLiveSearchStatus" name="status"><option value=""<?= $status === '' ? ' selected' : '' ?>>Ohne gewonnene</option><option value="_all"<?= $status === '_all' ? ' selected' : '' ?>>Alle inkl. gewonnene</option><?= \App\Views\TenderRenderer::optionsHtml($statuses, $status) ?></select>
        </div>
        <div class="uk-width-1-4@m">
            <label for="tenderLiveSearchCategory">Kategorie</label>
            <select class="uk-select" id="tenderLiveSearchCategory" name="category_code"><?= \App\Views\TenderRenderer::optionsHtml([''=>'Alle Kategorien'] + \App\Services\TenderCategoryService::labels() + ['_none'=>'Ohne Kategorie'], $category ?? '') ?></select>
        </div>
        <div class="uk-width-1-4@m">
            <label for="tenderLiveSearchSort">Sortierung</label>
            <select class="uk-select" id="tenderLiveSearchSort" name="sort"><?= \App\Views\TenderRenderer::optionsHtml($sortOptions, $sort) ?></select>
        </div>
        <div class="w-tender-list-filter__actions"><button type="submit" class="uk-button uk-button-default uk-width-1-1 uk-width-auto@s"><span uk-icon="search"></span> Filtern</button><a class="uk-button uk-button-default uk-width-1-1 uk-width-auto@s" href="<?= \e($tenderUrl('/system/tenders', ['_filter_reset'=>1] + ($customerId > 0 ? ['customer_id'=>$customerId] : []))) ?>" data-filter-reset="true"><span uk-icon="refresh"></span> Zurücksetzen</a></div>
    </div>
</form>

<p id="tenderLiveSearchFeedback" class="w-small w-muted" role="status" aria-live="polite"></p>
<div id="tenderLiveSearchResults" data-total="<?= (int)$total ?>" aria-busy="false">
<?= \App\Views\PaginationRenderer::render($paginationQuery, (string)($_SERVER['REQUEST_URI'] ?? ''), $pagination) ?>
<?php
$personInitials = static function (string $name): string {
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $parts = array_values(array_filter($parts, static fn(string $part): bool => $part !== ''));
    if (!$parts) { return '—'; }
    $first = mb_substr($parts[0], 0, 1, 'UTF-8');
    $last = count($parts) > 1 ? mb_substr($parts[count($parts) - 1], 0, 1, 'UTF-8') : '';
    return mb_strtoupper($first.$last, 'UTF-8');
};
$personAvatar = static function (string $name, string $roleClass, string $emptyLabel) use ($personInitials): string {
    $name = trim($name);
    $label = $name !== '' ? $name : $emptyLabel;
    return '<span class="wc-owner-avatar'.($name === '' ? ' wc-owner-avatar--empty' : ' '.\e($roleClass)).'" title="'.\e($label).'" uk-tooltip="title: '.\e($label).'; pos: top">'.\e($personInitials($name)).'</span>';
};
?>
<section class="w-tender-list" aria-label="Gefundene Ausschreibungen">
    <header class="w-tender-list__head">
        <div><strong><?= (int)$total ?> Ausschreibungen</strong><span>Frist, Bearbeitungsstand und Zuständigkeit auf einen Blick</span></div>
        <nav class="w-tender-list__legend" aria-label="Nach Ampel filtern">
            <?php foreach ([''=>'Alle'] + \App\Services\TenderSignalFilterService::LABELS as $key=>$label):
                $nextSignal = $signal === $key ? '' : $key;
                $filterQuery = ['q'=>$query,'status'=>($nextSignal === 'grey' && $status === '' ? '_all' : $status),'category_code'=>$category ?? '', 'customer_id'=>$customerId,'sort'=>$sort,'per_page'=>(int)$pagination['per_page'],'signal'=>$nextSignal,'page'=>1];
            ?>
            <a class="w-tender-signal-filter<?= $signal === $key ? ' is-active' : '' ?>" data-tender-signal="<?= \e($nextSignal) ?>" href="/system/tenders?<?= \e(http_build_query($filterQuery + ($tenant > 0 ? ['tenant'=>$tenant] : []))) ?>"<?= $signal === $key ? ' aria-current="true"' : '' ?>><?php if ($key !== ''): ?><i class="w-tender-dot <?= \e($key === 'neutral' ? 'grey' : $key) ?>" aria-hidden="true"></i><?php endif; ?><?= \e($label) ?></a>
            <?php endforeach; ?>
        </nav>
    </header>
    <?php foreach ($rows as $row):
        $counts = ['docs'=>(int)$row['doc_count'], 'requests'=>(int)$row['request_count'], 'open_requests'=>(int)$row['open_request_count'], 'accepted_requests'=>0, 'messages'=>0];
        [$signal, $signalTitle] = \App\Services\TenderRepository::ampel($row, $counts);
        $statusCode = trim((string)($row['status_code'] ?? ''));
        $statusClass = preg_replace('/[^a-z0-9_-]/i', '', $statusCode) ?: 'unknown';
        $statusLabel = \App\Services\TenderCatalogService::statusLabel($statusCode);
        $statusBadge = $statusCode === 'won'
            ? \App\Admin\Ui::badge($statusLabel, 'success', 'check')
            : '<span class="w-tender-status status-'.\e($statusClass).'">'.\e($statusLabel).'</span>';
        if ($statusCode === 'won') { $signalTitle = 'Gewonnen'; }
        $createdLabel = !empty($row['created_at']) ? date('d.m.Y', strtotime((string)$row['created_at'])) : '—';
        $deadlineRaw = trim((string)($row['submission_deadline'] ?? ''));
        $deadlineTs = $deadlineRaw !== '' ? strtotime($deadlineRaw) : false;
        $deadlineDate = $deadlineTs ? date('d.m.Y', $deadlineTs) : 'Keine Frist';
        $deadlineTime = $deadlineTs ? date('H:i', $deadlineTs).' Uhr' : 'Noch nicht festgelegt';
        $deadlineDays = $deadlineTs ? (int)floor(($deadlineTs - strtotime('today')) / 86400) : null;
        $deadlineRelative = $deadlineDays === null ? 'Offen' : ($deadlineDays < 0 ? abs($deadlineDays).' T'.(abs($deadlineDays) === 1 ? 'ag' : 'age').' überfällig' : ($deadlineDays === 0 ? 'Heute' : ($deadlineDays === 1 ? 'Morgen' : 'In '.$deadlineDays.' Tagen')));
        // Nutzerentscheidung 30.11.2026: Abgegebene Ausschreibungen zeigen Abgabe gegen Frist, Ampel grau (wie Filter).
        $submittedLabel = \App\Services\TenderSubmittedDeadline::label($row, ($submittedAt ?? [])[(int)$row['id']] ?? null);
        if ($submittedLabel !== null) { $deadlineRelative = $submittedLabel; $signal = 'grey'; $signalTitle = 'Abgeschlossen'; }
        $ownerName = trim((string)($row['owner_name'] ?? ''));
        $processorName = trim((string)($row['processor_name'] ?? ''));
        $salesName = trim((string)($row['sales_name'] ?? ''));
    ?>
        <article class="w-tender-list-item signal-<?= \e($signal) ?> status-<?= \e($statusClass) ?>" title="<?= \e($signalTitle) ?>" data-row-link="<?= \e($tenderUrl('/system/tenders/show', ['id'=>(int)$row['id']])) ?>" aria-label="<?= \e('Ausschreibung '.(int)$row['id'].': '.(string)$row['title']) ?>">
            <div class="w-tender-list-item__number"><a href="<?= \e($tenderUrl('/system/tenders/show', ['id'=>(int)$row['id']])) ?>" aria-label="<?= \e('Ausschreibung Nummer '.(int)$row['id']) ?>"><?= (int)$row['id'] ?></a></div>
            <div class="w-tender-list-item__main">
                <div class="w-tender-list-item__identity">
                    <div class="w-tender-list-item__customer"><?= \e((string)$row['customer_name']) ?></div>
                    <a class="w-tender-list-item__title" href="<?= \e($tenderUrl('/system/tenders/show', ['id'=>(int)$row['id']])) ?>" title="<?= \e((string)$row['title']) ?>"><?= \e((string)$row['title']) ?></a>
                    <div class="w-small w-muted" data-tender-category><strong><?= \e(\App\Services\TenderCategoryService::label($row['category_code'] ?? null)) ?></strong></div>
                    <?php if ($canViewTenderSalesPotential ?? false):
                        $salesSummary = \App\Services\SalesPotentialValues::summary($row);
                        if ($salesSummary['compact'] !== ''): ?>
                        <div class="w-tender-list-potential w-small" aria-label="Umsatzpotenzial" style="font-weight:400"><?= \e($salesSummary['compact']) ?></div>
                    <?php endif; endif; ?>
                    <div class="w-tender-list-item__created"><span uk-icon="calendar"></span> Erstellt am <?= \e($createdLabel) ?></div>
                </div>
            </div>
            <div class="w-tender-list-item__deadline">
                <span class="w-tender-list-item__label">Abgabefrist</span>
                <strong><?= \e($deadlineDate) ?></strong>
                <span><?= \e($deadlineTime) ?> · <b><?= \e($deadlineRelative) ?></b></span>
            </div>
            <div class="w-tender-list-item__state">
                <?= $statusBadge ?>
                <div class="w-tender-list-item__metrics">
                    <span title="Offene und gesamte Preisanfragen"><i uk-icon="comments"></i><b><?= (int)$row['open_request_count'] ?></b> offen / <?= (int)$row['request_count'] ?></span>
                    <span title="Dokumente"><i uk-icon="file-text"></i><b><?= (int)$row['doc_count'] ?></b> Dokumente</span>
                </div>
                <div class="w-tender-list-item__people" aria-label="Zugeordnete Personen">
                    <span class="w-tender-list-person"><small>Inhaber</small><?= $personAvatar($ownerName, '', 'Inhaber nicht hinterlegt') ?></span>
                    <span class="w-tender-list-person"><small title="Innendienst">ID</small><?= $personAvatar($processorName, 'wc-owner-avatar--processor', 'Innendienst nicht zugeordnet') ?></span>
                    <span class="w-tender-list-person"><small title="Kundenbetreuer">KB</small><?= $personAvatar($salesName, 'wc-owner-avatar--sales', 'Kundenbetreuer nicht zugeordnet') ?></span>
                </div>
            </div>
            <div class="w-tender-list-item__actions">
                <a class="uk-button uk-button-default uk-button-small w-icon-button" href="<?= \e($tenderUrl('/system/tenders/show', ['id'=>(int)$row['id']])) ?>" title="Ausschreibung öffnen" aria-label="Ausschreibung öffnen"><span uk-icon="pencil"></span></a>

            </div>
        </article>
    <?php endforeach; ?>
    <?php if (!$rows): ?><div class="w-empty">Keine Ausschreibungen für die gewählten Filter gefunden.</div><?php endif; ?>
</section>
<?= \App\Views\PaginationRenderer::render($paginationQuery, (string)($_SERVER['REQUEST_URI'] ?? ''), $pagination) ?>
</div>
<script src="/assets/admin/tender-list.js?v=<?= substr(hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/tender-list.js'), 0, 12) ?>" defer></script>

<style>
.w-tender-list-filter__actions{display:flex;gap:8px;flex-wrap:wrap}
.w-tender-list{overflow:hidden;background:#fff;border:1px solid rgba(17,20,41,.09);border-radius:18px;box-shadow:0 12px 34px rgba(17,20,41,.07);margin:12px 0}
.w-tender-list__head{display:flex;justify-content:space-between;align-items:center;gap:18px;padding:16px 18px;background:#f7f8fa;border-bottom:1px solid rgba(17,20,41,.08)}
.w-tender-list__head>div:first-child{display:grid;gap:2px}.w-tender-list__head strong{color:#111429;font-size:1rem}.w-tender-list__head>div:first-child span{font-size:.8rem;color:#667085}
.w-tender-list__legend{display:flex;align-items:center;gap:12px;flex-wrap:wrap;font-size:.75rem;color:#667085}.w-tender-list__legend a{display:inline-flex;align-items:center;gap:5px}
.w-tender-signal-filter{padding:6px 8px;border:1px solid transparent;border-radius:8px;color:inherit;text-decoration:none}.w-tender-signal-filter:hover,.w-tender-signal-filter:focus-visible{background:#edf0e8;text-decoration:none}.w-tender-signal-filter.is-active{border-color:#82bc21;background:#edf6df;color:#294707;font-weight:700}
.w-tender-list-item{position:relative;display:grid;grid-template-columns:60px minmax(180px,.85fr) minmax(150px,.8fr) minmax(210px,1fr) 44px;align-items:center;gap:18px;padding:16px 18px;border-bottom:1px solid rgba(17,20,41,.08);transition:background .16s ease,box-shadow .16s ease}
.w-tender-list-item:last-child{border-bottom:0}.w-tender-list-item:hover{box-shadow:inset 4px 0 0 #82bc21}
.w-tender-list-item.signal-green{background:var(--wc-color-success-surface,#eaf6dc)}.w-tender-list-item.signal-yellow{background:var(--wc-color-warning-surface,#fff3cd)}.w-tender-list-item.signal-red{background:var(--wc-color-danger-surface,#f9dddd)}.w-tender-list-item.signal-grey,.w-tender-list-item.signal-neutral{background:var(--wc-color-neutral-surface,#f2f4f7)}
.w-tender-list-item.status-won,.w-tender-list-item.status-won:hover{background:var(--wc-color-success-surface,#eaf6dc);box-shadow:inset 5px 0 0 var(--wc-color-success,#5b9118)}
.w-tender-list-item__number{display:grid;gap:4px;min-width:0;overflow-wrap:anywhere;font-variant-numeric:tabular-nums}.w-tender-list-item__number a{font-weight:700}
.w-tender-list-item__main{display:flex;align-items:flex-start;min-width:0}
.w-tender-dot{width:11px;height:11px;border-radius:50%;display:inline-block;box-shadow:0 0 0 4px rgba(152,162,179,.10)}.w-tender-dot.green{background:#46b450}.w-tender-dot.yellow{background:#f0b429}.w-tender-dot.red{background:#d63638}.w-tender-dot.grey{background:#98a2b3}
.w-tender-list-item__identity{min-width:0}.w-tender-list-item__customer{font-size:.72rem;font-weight:800;letter-spacing:.045em;text-transform:uppercase;color:#667085;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-bottom:3px}
.w-tender-list-item__title{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;color:#111429;font-size:.98rem;font-weight:800;line-height:1.35;text-decoration:none;overflow-wrap:anywhere}.w-tender-list-item__title:hover{color:#527c13;text-decoration:none}
.w-tender-list-item__created{display:flex;align-items:center;gap:5px;color:#98a2b3;font-size:.74rem;margin-top:6px}.w-tender-list-item__created [uk-icon]{width:13px}
.w-tender-list-item__deadline{display:grid;gap:1px}.w-tender-list-item__label,.w-tender-list-item__owner small{display:block;color:#98a2b3;font-size:.66rem;font-weight:800;letter-spacing:.05em;text-transform:uppercase}.w-tender-list-item__deadline strong{color:#111429;font-size:.95rem}.w-tender-list-item__deadline>span:last-child{color:#667085;font-size:.76rem}.w-tender-list-item__deadline b{color:#475467}
.w-tender-list-item.signal-red .w-tender-list-item__deadline b{color:#b42318}.w-tender-list-item.signal-yellow .w-tender-list-item__deadline b{color:#946200}
.w-tender-list-item__state{display:grid;gap:8px;min-width:0}.w-tender-status{justify-self:start;display:inline-flex;align-items:center;max-width:100%;border-radius:999px;background:#eef1f5;color:#344054;padding:4px 9px;font-size:.72rem;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.w-tender-status.status-won{background:#eaf6da;color:#3f6212}.w-tender-status.status-lost,.w-tender-status.status-cancelled{background:#feeceb;color:#b42318}.w-tender-status.status-price_requests,.w-tender-status.status-approval{background:#fff3d6;color:#7a5200}.w-tender-status.status-submitted,.w-tender-status.status-done{background:#e9f2ff;color:#175cd3}
.w-tender-list-item__metrics{display:flex;gap:12px;flex-wrap:wrap;color:#667085;font-size:.75rem}.w-tender-list-item__metrics span{display:inline-flex;align-items:center;gap:4px}.w-tender-list-item__metrics i{width:14px}.w-tender-list-item__metrics b{color:#111429}
.w-tender-list-item__people{display:flex;align-items:flex-end;gap:10px;min-width:0}.w-tender-list-person{display:grid;justify-items:center;gap:3px}.w-tender-list-person small{color:#98a2b3;font-size:.61rem;font-weight:800;letter-spacing:.05em;text-transform:uppercase}.w-tender-list-person .wc-owner-avatar{width:1.85rem;height:1.85rem;border-radius:10px;font-size:.62rem}.w-tender-list-person .wc-owner-avatar--processor{background:linear-gradient(145deg,#175cd3,#53a2ff)}
.w-tender-list-item__actions{display:flex;justify-content:flex-end;align-items:center}.w-tender-list-item__actions .uk-button{width:44px;min-width:44px;height:44px;padding:0;display:inline-flex;align-items:center;justify-content:center}
.w-tender-list-potential{margin-top:4px;overflow-wrap:anywhere}
@media(max-width:1100px){.w-tender-list-item{grid-template-columns:46px minmax(150px,.85fr) minmax(120px,.8fr) minmax(165px,1fr) 44px;gap:12px;padding:14px}}
@media(max-width:760px){.w-tender-list__head{align-items:flex-start;flex-direction:column}.w-tender-list-item{grid-template-columns:minmax(0,1fr) 44px;padding:15px}.w-tender-list-item__number,.w-tender-list-item__main,.w-tender-list-item__deadline,.w-tender-list-item__state{grid-column:1;min-width:0}.w-tender-list-item__actions{grid-column:2;grid-row:1/5;align-self:center}.w-tender-list__legend{gap:8px}.w-tender-list-filter__actions{width:100%}}

</style>
<?php \page_end(); ?>
