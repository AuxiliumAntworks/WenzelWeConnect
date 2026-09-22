<?php

declare(strict_types=1);

$view = (string)file_get_contents(__DIR__.'/../app/Views/customers/show.php');
$listView = (string)file_get_contents(__DIR__.'/../app/Views/leads/index.php');
$controller = (string)file_get_contents(__DIR__.'/../app/Http/Controller/LeadController.php');
$legacy = (string)file_get_contents(__DIR__.'/../app/Services/AdminFilterRouteService.php');
$helpers = (string)file_get_contents(__DIR__.'/../app/Helpers/helpers.php');

foreach (['customerLeadOwnerOptions', 'customerLeadOwnerFilter', 'Alle Verantwortlichen', 'Nicht zugewiesen', 'data-owner=', 'ownerVal', '[q,type,status,owner]'] as $needle) {
    if (!str_contains($view, $needle)) {
        throw new RuntimeException('Verantwortlichenfilter in der Lead-Ansicht fehlt: '.$needle);
    }
}

foreach (['leadResponsibleFilter', 'name="responsible_user_id"', 'Alle Verantwortlichen', 'Nicht zugewiesen', 'leadFilterUsers'] as $needle) {
    if (!str_contains($listView, $needle)) {
        throw new RuntimeException('Verantwortlichenfilter in der zentralen Lead-Liste fehlt: '.$needle);
    }
}

foreach (['responsibleUserFilter', 'l.responsible_user_id=:responsible_user_id', 'COALESCE(l.responsible_user_id,0)=0'] as $needle) {
    if (!str_contains($controller, $needle)) {
        throw new RuntimeException('Serverseitiger Verantwortlichenfilter fehlt: '.$needle);
    }
}

foreach (['wenzel_user_last_first_label', "display_name']=wenzel_user_last_first_label", 'strnatcasecmp'] as $needle) {
    if (!str_contains($controller.$helpers, $needle)) {
        throw new RuntimeException('Sortierung der Verantwortlichen nach Nachname, Vorname fehlt: '.$needle);
    }
}

if (!str_contains($legacy, "'/system/leads' => ['q','type','status','completion','responsible_user_id'")) {
    throw new RuntimeException('Verantwortlichenfilter wird nicht in der Filter-Memory erhalten.');
}

echo "customer lead responsible filter test passed\n";
