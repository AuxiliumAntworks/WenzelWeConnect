<?php
declare(strict_types=1);

$controller=(string)file_get_contents(__DIR__.'/../app/Http/Controller/TenderController.php');
$view=(string)file_get_contents(__DIR__.'/../app/Views/tenders/index.php');

foreach([
    "\$_GET['sort'] ?? 'created_desc'",
    "default => 't.created_at DESC,t.id DESC'",
    "'created_asc' => 't.created_at ASC,t.id ASC'",
    "'deadline_asc' =>",
    "'customer_asc' =>",
    "wenzel_admin_pagination_state(\$total, 25)",
    ".' ORDER BY '.\$orderBy.' LIMIT '.(int)\$pagination['per_page'].' OFFSET '.(int)\$pagination['offset']",
    "'sortOptions' => \$sortOptions",
    't.title LIKE :q_title',
    'c.name LIKE :q_customer',
    'c.main_customer_number LIKE :q_number',
    "\$params[':q_title'] = \$searchTerm",
    "\$params[':q_customer'] = \$searchTerm",
    "\$params[':q_number'] = \$searchTerm",
    "u.name AS owner_name",
    "pc.name AS processor_name",
    "sc.name AS sales_name",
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
    'Erstellt',
    "date('d.m.Y', strtotime((string)\$row['created_at']))",
    'w-tender-list-item__title',
    'wenzel_admin_pagination_controls($pagination)',
    'Frist, Bearbeitungsstand und Zuständigkeit auf einen Blick',
    'w-tender-list-item__people',
    '>Inhaber<',
    '>ID<',
    '>AD<',
] as $needle){
    if(!str_contains($view,$needle)){
        throw new RuntimeException('Sortieroberfläche der Ausschreibungsliste unvollständig: '.$needle);
    }
}

echo "tender list sorting test passed\n";
