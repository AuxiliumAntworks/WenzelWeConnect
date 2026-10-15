<?php
declare(strict_types=1);
namespace App\Auth { final class Auth { public static function user(): array { return ['id'=>1,'username'=>'Testbenutzer']; } public static function isSysadmin(int $id): bool { return in_array('sysadmin',$_SERVER['argv'],true); } } }
namespace App\Help { final class HelpService { public static function canView($user): bool { return false; } } }
namespace App\Views { final class WorkspaceRenderer { public static function render(): void {} } }
namespace App\Admin { final class SettingsNavigation { public static function backButton(string $uri): string { return ''; } } }
namespace {
$root=dirname(__DIR__,2);
spl_autoload_register(static function(string $class)use($root):void { if(str_starts_with($class,'App\\'))require $root.'/app/'.str_replace('\\','/',substr($class,4)).'.php'; });
function e(mixed $value): string { return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
function csrf_token(): string { return 'synthetic'; }
require $root.'/app/Helpers/admin.php';
$layoutRoot=in_array('baseline',$argv,true)?$root.'/baseline':$root;
require $layoutRoot.'/app/Admin/Layout.php';
$source=file($layoutRoot.'/app/Admin/Layout.php');$methods='';
foreach(['pageStart','pageEnd','adminFooterTextHtml'] as $name){$r=new ReflectionMethod(App\Admin\Layout::class,$name);$methods.=implode('',array_slice($source,$r->getStartLine()-1,$r->getEndLine()-$r->getStartLine()+1));}
eval('namespace App\\Admin; use App\\Auth\\Auth; use App\\Help\\HelpService; use App\\Core\\PageRuntime; use Throwable; final class ImprintPreview { public static function htmlStart($title):void {} public static function nav($user):void {} public static function htmlEnd():void { echo "</body></html>"; } public static function settings():array { return []; } public static function sysadminDebugModeActive():bool {return false;} public static function staticAssetVersion($path,$fallback):string {return $fallback;} '.$methods.' }');
// Render real shared header/footer methods with only shell/database dependencies replaced.
function preview_start(string $title,string $subtitle='',bool $compact=false,?string $kicker=null):void { App\Admin\ImprintPreview::pageStart($title,$subtitle,App\Auth\Auth::user(),$kicker); }
$details=array_fill_keys(App\Tenancy\TenantCompanyContacts::CENTRAL,'');
if(!in_array('empty',$argv,true))$details=array_replace($details,['company_name'=>'Musterunternehmen Internationale Transporte & Logistik GmbH','street'=>'Musterstraße 123','zip'=>'8402','city'=>'Werndorf','country'=>'Österreich','phone'=>'+43 3136 60 60-0','email'=>'office@example.test','website'=>'https://example.test','uid'=>'ATU12345678','company_register'=>'FN 123456a','court'=>'Landesgericht für ZRS Graz','legal_notes'=>"Geschäftsführung: Erika Muster\nUnternehmensgegenstand: Transport und Logistik\nAufsichtsbehörde: Musterbehörde"]);
if(in_array('long',$argv,true)){$details['company_name']=str_repeat('Internationales Musterunternehmen ',8);$details['legal_notes'].="\n".str_repeat('LangerRechtlicherEintrag',15);}
if(in_array('xss',$argv,true))$details['legal_notes']='<script>alert("unsafe")</script>';
$imprint=['tenant_name'=>'Testmandant','details'=>$details,'website_url'=>'https://example.test','email_url'=>'mailto:office@example.test'];$message='';
if(in_array('no-tenant',$argv,true)){$imprint=null;$message='Bitte einen freigegebenen Arbeitsmandanten auswählen.';}
$_SERVER['REQUEST_URI']='/system/impressum';
?><!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></head><body class="wc-design-system">
<?php
$view=file_get_contents($root.'/app/Views/legal/imprint.php');
$view=str_replace(['page_start(','page_end();'],['preview_start(','\\App\\Admin\\ImprintPreview::pageEnd();'],$view);
// Keep the view's strict_types declaration at the start of the evaluated PHP code.
eval(substr($view,5));
}
