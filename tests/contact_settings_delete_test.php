<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$controller=file_get_contents($root.'/app/Http/Controller/ContactSettingsController.php');
$view=file_get_contents($root.'/app/Views/settings/contact-settings-editor.php');
$migration=file_get_contents($root.'/_database/migrations/240_wenzel_contacts_soft_delete.sql');
if($controller===false||$view===false||$migration===false)throw new RuntimeException('contact delete sources missing');

foreach(["\$action === 'delete_contact'",'csrf_check()','current_user_is_superadmin()','SET is_active=0, deleted_at=NOW()','contact.deleted','WHERE wc.deleted_at IS NULL','default_processor_contact_id','default_sales_contact_id'] as $needle)if(!str_contains($controller,$needle))throw new RuntimeException('contact delete safeguard missing: '.$needle);
foreach(['name="action" value="delete_contact"','Ansprechpartner löschen','Historische Zuordnungen bleiben erhalten','current_user_is_superadmin()'] as $needle)if(!str_contains($view,$needle))throw new RuntimeException('contact delete UI missing: '.$needle);
foreach(['deleted_at','deleted_by','idx_wenzel_contacts_deleted_at'] as $needle)if(!str_contains($migration,$needle))throw new RuntimeException('contact soft-delete migration missing: '.$needle);

echo "contact settings delete test passed\n";
