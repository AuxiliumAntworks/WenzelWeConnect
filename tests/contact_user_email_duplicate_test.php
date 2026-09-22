<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$contacts=file_get_contents($root.'/app/Http/Controller/ContactSettingsController.php');
$users=file_get_contents($root.'/app/Services/UserAccountEditorService.php').file_get_contents($root.'/app/Views/users/edit.php');
if($contacts===false||$users===false)throw new RuntimeException('email validation sources missing');

if(!str_contains($contacts,'FILTER_VALIDATE_EMAIL'))throw new RuntimeException('contact email format validation missing');
foreach(['LOWER(TRIM(email))=LOWER(TRIM(:email)) AND id<>:id','bereits bei einem Ansprechpartner hinterlegt','error=email_duplicate'] as $needle)if(str_contains($contacts,$needle))throw new RuntimeException('contact email is still incorrectly unique: '.$needle);
foreach(['SELECT id, name FROM users WHERE LOWER(TRIM(email))=LOWER(TRIM(:email)) AND id<>:id','bereits bei einem Benutzer hinterlegt','User duplicate email check failed'] as $needle)if(!str_contains($users,$needle))throw new RuntimeException('user email duplicate check missing: '.$needle);
if(!str_contains($users,"\$userFormAction = '/system/users/edit/'"))throw new RuntimeException('user form POST target still loses data through trailing-slash redirect');

echo "contact shared email and user unique email test passed\n";
