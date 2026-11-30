<?php

declare(strict_types=1);

$controllerSource = file_get_contents(__DIR__.'/../app/Http/Controller/SystemAdministrationController.php');
if ($controllerSource === false) {
    fwrite(STDERR, "Logging-Quellen konnten nicht gelesen werden.\n");
    exit(1);
}
$source = $controllerSource.file_get_contents(__DIR__.'/../app/Services/AdminFilterRouteService.php');

$required = [

    'JSON_KEYS(cl.changed_fields)',
    "ORDER BY cl.id DESC LIMIT '.(int)(\$perPage + 1)",
    "SELECT entity_type,event_type FROM change_logs cl'.(\$logTenantWhere !== '' ? ' WHERE '.\$logTenantWhere : '').' ORDER BY id DESC LIMIT 1000",
    "'/system/settings/logging' => ['q','action','entity','date_from','date_to','before_id','per_page']",
];

foreach ($required as $needle) {
    if (!str_contains($source, $needle)) {
        fwrite(STDERR, "Logging-Schutz fehlt: {$needle}\n");
        exit(1);
    }
}

if (str_contains($source, 'SELECT cl.*, u.name AS user_name')
    || str_contains($source, 'SELECT COUNT(*) FROM change_logs cl')
    || str_contains($source, 'SELECT DISTINCT event_type FROM change_logs')) {
    fwrite(STDERR, "Die Logging-Seite lädt weiterhin vollständige Audit-Snapshots.\n");
    exit(1);
}

echo "Logging-Seite lädt paginiert und größenbegrenzt.\n";
