<?php
declare(strict_types=1);

$view = file_get_contents(dirname(__DIR__).'/app/Views/offers/index.php').file_get_contents(dirname(__DIR__).'/app/Views/offers/list-table.php');
if (!is_string($view)) {
    throw new RuntimeException('offer index view unavailable');
}
if (str_contains($view, '<th>Anbietende Firma</th>')) {
    throw new RuntimeException('offer company column is redundant because its prefix is part of the offer number');
}
if (!str_contains($view, '<th>Angebot</th><th class="wc-owner-cell">Inh.</th>') || !str_contains($view, '($canViewOfferSalesPotential ? 8 : 7)') || !str_contains($view, "render('offers/list-table'")) {
    throw new RuntimeException('offer index table structure was not adjusted after removing the company column');
}
if (!str_contains($view, "name=\"offer_company_id\"")) {
    throw new RuntimeException('offer company filter must remain available');
}

echo "offer index company column test passed\n";
