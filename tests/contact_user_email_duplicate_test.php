<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$contacts=file_get_contents($root.'/app/Http/Controller/ContactSettingsController.php');
$users=file_get_contents($root.'/app/Services/RouteHandlers/users-edit.php');
if($contacts===false||$users===false)throw new RuntimeException('email duplicate sources missing');

foreach(['LOWER(TRIM(email))=LOWER(TRIM(:email)) AND id<>:id','bereits bei einem Ansprechpartner hinterlegt','FILTER_VALIDATE_EMAIL','error=email_duplicate'] as $needle)if(!str_contains($contacts,$needle))throw new RuntimeException('contact email duplicate check missing: '.$needle);
foreach(['SELECT id, name FROM users WHERE LOWER(TRIM(email))=LOWER(TRIM(:email)) AND id<>:id','bereits bei einem Benutzer hinterlegt','User duplicate email check failed'] as $needle)if(!str_contains($users,$needle))throw new RuntimeException('user email duplicate check missing: '.$needle);
if(!str_contains($users,"\$userFormAction = '/admin/users/edit/'"))throw new RuntimeException('user form POST target still loses data through trailing-slash redirect');

echo "contact and user email duplicate test passed\n";
