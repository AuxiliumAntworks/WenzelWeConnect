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
    ".' ORDER BY '.\$orderBy.' LIMIT 200'",
    "'sortOptions' => \$sortOptions",
] as $needle){
    if(!str_contains($controller,$needle)){
        throw new RuntimeException('Sortierung der Ausschreibungsliste unvollständig: '.$needle);
    }
}

foreach([
    'name="sort"',
    'Erstellt',
    "date('d.m.Y', strtotime((string)\$row['created_at']))",
    'colspan="9"',
] as $needle){
    if(!str_contains($view,$needle)){
        throw new RuntimeException('Sortieroberfläche der Ausschreibungsliste unvollständig: '.$needle);
    }
}

echo "tender list sorting test passed\n";

