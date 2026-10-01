<?php
declare(strict_types=1);

$controller=(string)file_get_contents(__DIR__.'/../app/Http/Controller/TenderController.php');
$view=(string)file_get_contents(__DIR__.'/../app/Views/tenders/index.php');

foreach([
    '$_GET[\'sort\'] ?? \'created_desc\'',
    '$status !== \'_all\'',
    't.status_code<>:hidden_won_status',
    '$params[\':hidden_won_status\'] = \'won\'',
    'default => \'t.created_at DESC,t.id DESC\'',
    '\'created_asc\' => \'t.created_at ASC,t.id ASC\'',
    '\'deadline_asc\' =>',
    '\'customer_asc\' =>',
    'App\\Services\\PaginationService::state($_GET, $total, 25)',
    '.\' ORDER BY \'.$orderBy.\' LIMIT \'.(int)$pagination[\'per_page\'].\' OFFSET \'.(int)$pagination[\'offset\']',
    '\'sortOptions\' => $sortOptions',
    't.title LIKE :q_title',
    'c.name LIKE :q_customer',
    'c.main_customer_number LIKE :q_number',
    '$params[\':q_title\'] = $searchTerm',
    '$params[\':q_customer\'] = $searchTerm',
    '$params[\':q_number\'] = $searchTerm',
    'u.name AS owner_name',
    'pc.name AS processor_name',
    'sc.name AS sales_name',
] as $needle){
    if(!str_contains($controller,$needle)){
        throw new RuntimeException('Sortierung der Ausschreibungsliste unvollständig: '.$needle);
    }
}

if (preg_match('/LIKE\\s+:q(?:\\s|\\)|$)/', $controller) === 1) {
    throw new RuntimeException('Die Ausschreibungssuche verwendet denselben nativen PDO-Platzhalter mehrfach.');
}

foreach([
    'name="sort"',
    '>Ohne gewonnene<',
    '>Alle inkl. gewonnene<',
    'Erstellt',
    'date(\'d.m.Y\', strtotime((string)$row[\'created_at\']))',
    'w-tender-list-item__title',
    'App\\Views\\PaginationRenderer::render($paginationQuery, (string)($_SERVER[\'REQUEST_URI\'] ?? \'\'), $pagination)',
    'Frist, Bearbeitungsstand und Zuständigkeit auf einen Blick',
    'w-tender-list-item__people',
    'w-tender-list-item signal-<?= \\e($signal) ?>',
    '.w-tender-list-item.signal-green{background:var(--wc-color-success-surface,#eaf6dc)}',
    '.w-tender-list-item.signal-yellow{background:var(--wc-color-warning-surface,#fff3cd)}',
    '.w-tender-list-item.signal-red{background:var(--wc-color-danger-surface,#f9dddd)}',
    '.w-tender-list-item.signal-grey,.w-tender-list-item.signal-neutral{background:var(--wc-color-neutral-surface,#f2f4f7)}',
    'status-<?= \\e($statusClass) ?>',
    '.w-tender-list-item.status-won,.w-tender-list-item.status-won:hover',
    '\\App\\Admin\\Ui::badge($statusLabel, \'success\', \'check\')',
    'if ($statusCode === \'won\') { $signalTitle = \'Gewonnen\'; }',
    '>Inhaber<',
    '>ID<',
    '>AD<',
] as $needle){
    if(!str_contains($view,$needle)){
        throw new RuntimeException('Sortieroberfläche der Ausschreibungsliste unvollständig: '.$needle);
    }
}

if(str_contains($view,'w-tender-list-item__signal')){
    throw new RuntimeException('Die Ausschreibungsliste zeigt weiterhin ein separates Status-Icon am Zeilenanfang.');
}

echo 'tender list sorting test passed
';
