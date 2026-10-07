<?php
declare(strict_types=1);
namespace App\Admin { class Ui { public static function button($label,$url,$variant,$icon,$attrs=[]): string { return '<button class="wc-button wc-button--'.$variant.'" type="'.($attrs['type']??'button').'">'.$label.'</button>'; } } }
namespace App\Services {
 class LeadCatalogService { public static function types(): array { return ['phone'=>'Telefonat']; } }
 class PersonNameService { public static function forList($users): array { return $users; } }
}
namespace App\Auth { class Auth { public static function can($permission): bool { return true; } } }
namespace {
 require_once __DIR__.'/../../vendor/autoload.php';
 $leadAccess=isset($argv[1])?new \App\Tenancy\LeadRecordAccess(new \PDO('sqlite::memory:'),1,(int)$argv[1]):null;
 $leadUrl=static fn(string $url):string=>\App\Tenancy\LeadRequestContext::urlFor($url,$leadAccess);
 function e($value): string { return htmlspecialchars((string)$value,ENT_QUOTES); }
 function selected($value,$expected): string { return $value===$expected?' selected':''; }
 $scope='mine';$offerId=0;$pagination=['per_page'=>25];$query='';$type='';$status='';$completion='active';$softDeleteEnabled=false;$responsibleUserFilter='7';$leadFilterUsers=[['id'=>7,'display_name'=>'Muster, Michaela']];$leadStatusOptions=['open'=>'Offen'];$leadTotal=0;$leadListReturnParam='';
 $source=file_get_contents(__DIR__.'/../../app/Views/leads/index.php');
 $start=strpos($source,'<div class="wc-filter-surface w-lead-filter-surface">');
 $end=strpos($source,'<?= \\App\\Views\\PaginationRenderer::render',$start);
 echo '<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
 foreach(['/vendor/uikit/uikit.min.css','/assets/admin/admin-pro.css','/assets/design-system/wc-design-system.css','/assets/admin/company-picker.css','/assets/admin/leads.css'] as $css) echo '<link rel="stylesheet" href="'.$css.'">';
 echo '<body class="wc-design-system" style="padding:24px"><main>';
 eval('use App\\Admin\\Ui; ?>'.substr($source,$start,$end-$start));
 echo '</main><script src="/assets/admin/company-picker.js"></script></body></html>';
}
