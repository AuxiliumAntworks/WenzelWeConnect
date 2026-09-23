<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
function page_start(string $title, string $subtitle=''): void { echo '<main>'; }
function page_end(): void { echo '</main>'; }
function checkPattern(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$settings=App\Tenancy\TenantDesignCatalog::defaults();
$settings['admin_brand_title']='Mandant <Zwei>';
$settings['admin_footer_company_name']='Firma Zwei';
$settings['color_primary']='#113355';
$tokens=[['label'=>'Primärfarbe','key'=>'color_primary','value'=>'#113355','role'=>'primary']];
$actionColors=['positive'=>'#82BC21','review'=>'#FBBA02','negative'=>'#D93025'];
$tabDesign=['style'=>'modern','alignment'=>'left','size'=>'standard'];
$tenantDesign=[
    'panel'=>['contexts'=>[['scope_id'=>2,'name'=>'Firma Zwei']], 'target'=>['name'=>'Firma Zwei']],
    'scope'=>2,'draft'=>null,'draftId'=>'','mode'=>'patterns','patternsOnly'=>true,'canEditDesign'=>false,
];
ob_start(); require dirname(__DIR__).'/app/Views/settings/design-patterns.php'; $html=ob_get_clean();
checkPattern(str_contains($html,'/system/settings/design-patterns?scope=2'),'Tenant navigation missing');
checkPattern(!str_contains($html,'/system/settings/tenant-design?'),'Local editor exposed');
checkPattern(!str_contains($html,'scope=0'),'Ungranted base exposed');
checkPattern(str_contains($html,'Mandant &lt;Zwei&gt; Anfrageformular'),'Tenant branding missing or unescaped');
checkPattern(str_contains($html,'<strong>Firma Zwei</strong>'),'PDF brand missing');
checkPattern(str_contains($html,'#113355'),'Tenant color missing');
checkPattern(!str_contains($html,'Wenzel Logistics'),'Fixed sample branding remains');
echo "Tenant design patterns: scoped navigation, read-only links, colors and escaped branding passed.\n";
