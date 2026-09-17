<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use App\Services\SignatureBrandingService;
use App\Views\ViewRenderer;
function brandCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
function brandFixture(string $color = '#235678', string $font = 'Arial, sans-serif'): PDO {
    $pdo = new PDO('sqlite::memory:');
    $pdo->exec('CREATE TABLE design_settings (setting_key TEXT, setting_value TEXT, is_active INTEGER)');
    $pdo->exec('CREATE TABLE offer_settings (setting_key TEXT, setting_value TEXT, is_active INTEGER)');
    $pdo->exec('CREATE TABLE branding_assets (asset_key TEXT, file_path TEXT, is_active INTEGER)');
    $stmt=$pdo->prepare('INSERT INTO design_settings VALUES (?,?,1)');
    $stmt->execute(['color_primary',$color]);$stmt->execute(['font_family',$font]);
    $pdo->prepare('INSERT INTO offer_settings VALUES (?,?,1)')->execute(['wenzel_company_contact_central_json','{"company_name":"Tenant & Co"}']);
    return $pdo;
}
$root=sys_get_temp_dir().'/signature-brand-'.bin2hex(random_bytes(5));
mkdir($root.'/storage/branding',0700,true);mkdir($root.'/storage/branding-other',0700,true);
$svg='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path d="M0 0h20v20H0z"/></svg>';
file_put_contents($root.'/storage/branding/logo.svg',$svg);
file_put_contents($root.'/storage/branding-other/logo.svg',$svg);
$pdo=brandFixture();
$pdo->exec("INSERT INTO branding_assets VALUES ('main_logo','storage/branding/logo.svg',1)");
$brand=SignatureBrandingService::values($pdo,$root);
brandCheck(str_starts_with($brand['logo'],'data:image/svg+xml;base64,'),'Tenant logo embedded as SVG');
brandCheck(str_contains($brand['css'],'--tenant-color-primary:#235678;'),'Tenant color applied');
brandCheck($brand['name']==='Tenant & Co','Tenant company name');
$html=(new ViewRenderer())->render('signature-contact/page',['contact'=>null,'portrait'=>null,'message'=>'Hinweis','detail'=>'Test','branding'=>$brand]);
brandCheck(str_contains($html,'Tenant &amp; Co') && str_contains($html,$brand['logo']),'Branding rendered on landing page');
brandCheck(!str_contains($html,'WENZEL LOGISTICS'),'Tenant replaces fixed footer');
$pdo->exec("UPDATE branding_assets SET file_path='storage/branding-other/logo.svg'");
brandCheck(SignatureBrandingService::values($pdo,$root)['logo']==='','Sibling directory cannot be exposed');
$pdo->exec("UPDATE branding_assets SET file_path='storage/branding/logo.svg',is_active=0");
brandCheck(SignatureBrandingService::values($pdo,$root)['logo']==='','Inactive logo not exposed');
$bad=SignatureBrandingService::values(brandFixture('#fff;}body{display:none}', '</style><script>'),$root);
brandCheck(!str_contains($bad['css'],'display:none') && !str_contains($bad['css'],'script'),'CSS injection blocked');
$other=SignatureBrandingService::values(brandFixture('#ABCDEF'),$root);
brandCheck(str_contains($other['css'],'--tenant-color-primary:#ABCDEF;'),'Connection-specific settings remain isolated');
brandCheck(SignatureBrandingService::values(null)['logo']==='','No-database fallback');
unlink($root.'/storage/branding/logo.svg');unlink($root.'/storage/branding-other/logo.svg');
rmdir($root.'/storage/branding');rmdir($root.'/storage/branding-other');rmdir($root.'/storage');rmdir($root);
echo "signature branding tests passed\n";
