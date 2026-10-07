<?php
declare(strict_types=1);

namespace App\Auth {
    final class Auth {
        public static function can(string $permission): bool { return ($_GET['mode'] ?? '') !== 'denied'; }
    }
}
namespace {
use App\Auth\Auth;
require_once __DIR__.'/../../app/Services/PersonNameService.php';
function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function csrf_field(): string { return '<input type="hidden" name="csrf_token" value="fixture">'; }
if (isset($argv[1])) { parse_str($argv[1], $_GET); }
$mode = $_GET['mode'] ?? '';
$id = 1;
$c = ['email'=>$mode === 'invalid' ? 'invalid' : 'office@very-long-company-name-for-logistics.example.test'];
$contacts = $mode === 'contacts' ? [['id'=>2,'first_name'=>'Erika','last_name'=>'Muster','email'=>'erika@example.test']] : [];
$customerPresentationTemplates = $mode === 'no-template' ? [] : [['id'=>7,'name'=>'Firmenvorstellung']];
if(isset($_GET['tenant'])){
    require_once __DIR__.'/../../vendor/autoload.php';
    $presentationAccess=new \App\Tenancy\LeadRecordAccess(new \PDO('sqlite::memory:'),1,(int)$_GET['tenant']);
    $_SESSION=['tenant_permission_form_key'=>str_repeat('a',64)];
    $customerPresentationFields=\App\Tenancy\LeadRequestContext::fieldsFor($presentationAccess);
    $customerPresentationTemplateUrl=\App\Services\LeadNewsletterNavigation::url('/system/newsletters/templates/create?category=presentation',$presentationAccess);
}
// Render the actual customer-view action, including its existing responsive styles.
$view = file_get_contents(__DIR__.'/../../app/Views/customers/show.php');
$start = strpos($view, '$customerPresentationContacts=[];');
$end = strpos($view, "echo '<div id=\"customer-leads-activities\"", $start);
if ($start === false || $end === false) { throw new RuntimeException('Customer presentation view fragment missing'); }
?>
<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/company-picker.css">
<script src="/assets/admin/company-picker.js" defer></script></head><body class="wc-design-system"><main class="uk-container uk-margin-top">
<h1>Leads &amp; Aktivitäten</h1>
<?php eval('use App\\Auth\\Auth;'.substr($view, $start, $end - $start)); echo $customerPresentationAction; ?>
</main></body></html>
<?php }
