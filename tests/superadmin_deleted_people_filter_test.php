<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$sources = [
    'contact controller' => file_get_contents($root.'/app/Http/Controller/ContactSettingsController.php'),
    'contact view' => file_get_contents($root.'/app/Views/settings/contacts.php'),
    'user controller' => file_get_contents($root.'/app/Http/Controller/SystemAdministrationController.php'),
    'user view' => file_get_contents($root.'/app/Views/system/users.php'),
    'user editor' => file_get_contents($root.'/app/Services/UserAccountEditorService.php').file_get_contents($root.'/app/Views/users/edit.php'),
];

foreach (glob($root.'/app/Views/settings/contact-*.php') ?: [] as $partial) { $sources['contact view'] .= file_get_contents($partial); }

foreach ($sources as $label => $source) {
    if ($source === false) {
        throw new RuntimeException($label.' missing');
    }
}

$checks = [
    [$sources['contact controller'], "\$contactStatusFilter === 'deleted'", 'deleted contact filter'],
    [$sources['contact controller'], 'WHERE wc.deleted_at IS NOT NULL', 'deleted contact query'],
    [$sources['contact controller'], 'Gelöschte Ansprechpartner dürfen ausschließlich von Superadmins bearbeitet werden.', 'deleted contact edit authorization'],
    [$sources['contact controller'], '$contactResponsibilityContacts', 'active responsibility candidates while filtering deleted contacts'],
    [$sources['contact view'], ">Gelöscht</option>", 'deleted contact filter option'],
    [$sources['contact view'], 'Dieser Ansprechpartner ist gelöscht.', 'deleted contact editor warning'],
    [$sources['contact controller'], ' WHERE wc.deleted_at IS NULL ORDER BY ', 'deleted contacts excluded from responsibility candidates'],
    [$sources['user controller'], "in_array(\$userStatus, ['disabled', 'archived', 'deleted'], true)", 'deleted user classification'],
    [$sources['user controller'], "\$statusFilter === 'deleted'", 'deleted user filter'],
    [$sources['user view'], "\$statusBadge(\$isDeletedUser?'deleted'", 'deleted user badge'],
    [$sources['user editor'], 'Gelöschte Benutzer dürfen ausschließlich von Superadmins bearbeitet werden.', 'deleted user edit authorization'],
    [$sources['user editor'], 'gelöscht / deaktiviert', 'deleted user status editing'],
];

foreach ($checks as [$source, $needle, $label]) {
    if (!str_contains($source, $needle)) {
        throw new RuntimeException($label.' missing: '.$needle);
    }
}

echo "superadmin deleted people filter test passed\n";
