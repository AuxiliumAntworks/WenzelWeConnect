<?php

declare(strict_types=1);

/**
 * Alle Import-Läufe des Translogica-Abgleichs als eigene Seite (Nutzerauftrag 20.11.2026), seitenweise.
 *
 * @var list<array> $runs @var array<int,string> $tenants @var bool $open @var ?int $openRun @var array<int,true> $openTenants @var array $page
 */
page_back_action('/system/settings/translogica-sync#tlSyncImport', 'Zurück zum Translogica-Abgleich');
page_start('Import-Läufe', 'Alle Trockenläufe, Importe und Rücknahmen des Translogica-Abgleichs.', false, 'Einstellungen');
$cssVersion = substr((string)@hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/translogica-sync.css'), 0, 12);
$jsVersion = substr((string)@hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/translogica-sync.js'), 0, 12);
$date = static fn(?string $value): string => $value ? date('d.m.Y H:i', strtotime($value) ?: time()) : '—';
$importOpen = $open;
$importOpenRun = $openRun;
$importOpenTenants = $openTenants;
$runsTable = $runs;
?>
<link rel="stylesheet" href="/assets/admin/translogica-sync.css?v=<?= e($cssVersion) ?>">
<?= \App\Views\PaginationRenderer::render([], '/system/settings/translogica-sync/import-runs', ['total' => $page['total'], 'per_page' => $page['per_page'], 'page' => $page['page'], 'pages' => $page['pages'], 'offset' => $page['offset'], 'allowed' => [25, 50, 100]]) ?>
<?php require __DIR__.'/translogica-import-runs-table.php'; ?>
<script src="/assets/admin/translogica-sync.js?v=<?= e($jsVersion) ?>" defer></script>
<?php page_end(); ?>
