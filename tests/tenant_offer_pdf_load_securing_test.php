<?php
declare(strict_types=1);
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';

use App\Tenancy\TenantOfferPdfLoadSecuring;
use App\Services\LoadSecuringService;

$root = dirname(__DIR__);
$service = new TenantOfferPdfLoadSecuring();
$offer = pdfGenerationTestOffer(['tenant_id'=>1, 'show_load_securing'=>1, 'load_securing_mode'=>'customer']);
$rows = pdfGenerationTestRows();
$settings = ['font_family'=>'Helvetica','font_size_base'=>10,'font_size_heading'=>16];
contactTestSettings(['pdf_toc_enabled'=>'0']);
App\Services\OfferPdfGenerationService::render($contactPdo, ['show_load_securing'=>0]+$offer, $rows, $settings, null, null);
$design = App\Tenancy\TenantDesignCatalog::defaults();
$blocks = $rows['blocks'];
foreach ($blocks as &$block) {$block['config_json']=json_encode($block['config_json']);$block['sort_order']=$block['id'];} unset($block);
$stand = ['tenant_id'=>1,'offer_id'=>10,'design'=>['tenant_id'=>1,'values'=>$design],
    'structure_rules'=>App\Services\OfferStructureService::defaultRules(),
    'parties'=>['recipient'=>['id'=>10,'name'=>$offer['customer_name'],'street'=>$offer['street'],'zip'=>$offer['zip'],'city'=>$offer['city'],'country_code'=>'AT'],
        'recipient_country_name'=>'Österreich','customer_contacts'=>[],'internal_contacts'=>[]],
    'assets'=>['letterhead'=>null,'maps'=>[],'images'=>['customer_logo'=>null]],
    'content'=>['offer'=>$offer,'offer_block_instances'=>$blocks,'offer_freight_matrices'=>[],'offer_freight_matrix_rows'=>[],'offer_freight_matrix_cells'=>[]]];
foreach(App\Services\OfferCustomerContactService::forOffer($contactPdo,10) as $contact){
    $stand['parties']['customer_contacts'][(int)$contact['id']]=$contact;
    $stand['content']['offer_customer_contacts'][]=['offer_id'=>10,'customer_contact_id'=>(int)$contact['id'],'sort_order'=>count($stand['content']['offer_customer_contacts']??[])];
}
foreach(array_combine(['processor','sales'],App\Services\OfferPdfDataService::coverContacts($offer)) as $role=>$contact){
    if(!$contact)continue;
    $stand['parties']['internal_contacts'][(int)$contact['id']]=$contact;
    $stand['content']['offer_contact_assignments'][]=['contact_id'=>(int)$contact['id'],'assignment_role'=>$role,'show_on_pdf'=>1];
}
$capture = static function(array $input, int $tenant=1) use ($contactPdo,$service,$root): array {
    $contactPdo->beginTransaction();
    try { return $service->capture($contactPdo,$tenant,$input,$root); } finally { $contactPdo->rollBack(); }
};
$denied = static function(callable $call): void {
    try {$call();} catch (DomainException|LogicException) {return;}
    throw new RuntimeException('Expected rejected load securing context');
};
$normalize = static fn(string $html): string => preg_replace('~src="[^"]+"~','src="captured-image"',$html);
$folder = $root.'/storage/customer-load-securing/10';
if (!is_dir($folder)) mkdir($folder,0700,true);
$files=[];$images=[];$output=getenv('WECONNECT_PDF_PARITY_OUTPUT')?:null;
if($output&&!is_dir($output))mkdir($output,0700,true);
try {
    foreach (['png','jpg','webp','png'] as $i=>$ext) {
        $path = 'storage/customer-load-securing/10/'.bin2hex(random_bytes(16)).'.'.$ext;
        $files[]=$root.'/'.$path;
        $image=imagecreatetruecolor(420,190);
        imagefill($image,0,0,imagecolorallocate($image,235-20*$i,245-25*$i,215+5*$i));
        imagestring($image,5,30,75,'SYNTHETIC LOAD SECURING '.($i+1),imagecolorallocate($image,20,30,40));
        match($ext){'jpg'=>imagejpeg($image,$root.'/'.$path),'webp'=>imagewebp($image,$root.'/'.$path),default=>imagepng($image,$root.'/'.$path)};
        $images[]=['path'=>$path,'name'=>'Prüfbild '.($i+1).' & <Test>.'.$ext];
        $contactPdo->prepare('INSERT INTO customer_load_securing_images(id,customer_id,original_name,storage_path,sort_order) VALUES(?,10,?,?,?)')->execute([$i+1,$images[$i]['name'],$path,($i+1)*10]);
    }
    $contactPdo->prepare('UPDATE customers SET load_securing_requirements=? WHERE id=10')->execute([" Kantenschutz & rutschhemmende Matten.\nZweite Zeile <nur Text>. "]);
    $denied(fn()=>$service->capture($contactPdo,1,$offer,$root));
    $denied(fn()=>$capture($offer,2));
    $original=$capture($offer);
    $other=$offer;$other['tenant_id']=2;$other['id']=20;
    $shared=$capture($other,2);
    contactRoleAssert($original['text']===$shared['text']&&$original['images']===$shared['images'],'Shared company requirements differ between authorized contexts');
    contactRoleAssert(!str_contains(json_encode($original),'storage/'),'Live image path exposed to renderer');
    $cases=['customer'=>[], 'custom'=>['load_securing_mode'=>'custom','load_securing_requirements'=>"Eigener Angebotstext.\nIndividuelle zweite Zeile."],
        'none'=>['load_securing_mode'=>'none'], 'hidden'=>['show_load_securing'=>0], 'unknown'=>['load_securing_mode'=>'old-invalid-mode'], 'images_only'=>['load_securing_mode'=>'custom','load_securing_requirements'=>'']];
    $results=[];
    foreach($cases as $name=>$overrides){
        $input=$overrides+$offer;$captured=$capture($input);
        $current=$stand;$current['content']['offer']=$input;$current['load_securing']=$captured;
        $expected=LoadSecuringService::offerPdfHtml($contactPdo,$input);
        $before=$contactPdo->queryCount;$actual=$service->render($current);
        contactRoleAssert($normalize($expected)===$normalize($actual),'Legacy HTML changed for '.$name);
        contactRoleAssert($contactPdo->queryCount===$before,'Rendering queried database');
        contactRoleAssert(substr_count($actual,'<img ')===($expected===''?0:4),'Missing/repeated image '.$name);
        $current['sha256']=hash('sha256',json_encode($current,JSON_THROW_ON_ERROR));
        $pdfs=['legacy'=>App\Services\OfferPdfGenerationService::render($contactPdo,$input,$rows,$settings,null,null),
            'tenant'=>(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-securing-parity'))->render($current)];
        foreach($pdfs as $kind=>$pdf){
            $reader=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-securing-reader']);
            $pages=$reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($pdf));
            contactRoleAssert($pages===($expected===''?2:3),'Unexpected appendix pagination '.$name.'/'.$kind);
            $results[$name][$kind]=$pages;
            if($output)file_put_contents($output.'/'.$name.'-'.$kind.'.pdf',$pdf);
        }
    }
    $current=$stand;$current['load_securing']=$original;
    $rendered=$service->render($current);
    unlink($files[0]);
    contactRoleAssert($service->render($current)===$rendered,'Captured image still reads disk');
    $missing=$capture($offer);$current['load_securing']=$missing;
    contactRoleAssert($normalize($service->render($current))===$normalize(LoadSecuringService::offerPdfHtml($contactPdo,$offer)),'Missing image differs from legacy omission');
    contactRoleAssert(hash('sha256',json_encode($missing))!==hash('sha256',json_encode($original)),'Missing image omitted from stand drift');
    $bad=$stand;$bad['load_securing']=$original;$bad['load_securing']['images'][0]['asset']['content_base64']=base64_encode('broken');$denied(fn()=>$service->render($bad));
    $denied(fn()=>$service->render($stand));
    $bad=$stand;$bad['load_securing']=$shared;$denied(fn()=>$service->render($bad));
    $contactPdo->prepare('UPDATE customer_load_securing_images SET storage_path=? WHERE id=1')->execute([str_replace('/10/','/11/',$images[1]['path'])]);$denied(fn()=>$capture($offer));
    $contactPdo->prepare('UPDATE customer_load_securing_images SET storage_path=? WHERE id=1')->execute([$images[0]['path']]);
    symlink($files[1],$files[0]);$denied(fn()=>$capture($offer));unlink($files[0]);
    file_put_contents($files[0],'not a valid image');$denied(fn()=>$capture($offer));unlink($files[0]);
    // Empty profile, absent files, legacy invalid paths and tied image sorting.
    $contactPdo->exec("UPDATE customers SET load_securing_requirements='' WHERE id=10");
    $contactPdo->exec("UPDATE customer_load_securing_images SET storage_path='../outside.png',sort_order=0");
    $empty=$capture($offer);$current['load_securing']=$empty;
    contactRoleAssert(array_column($empty['images'],'id')===[1,2,3,4],'Image ID tie-break order changed');
    contactRoleAssert($service->render($current)===LoadSecuringService::offerPdfHtml($contactPdo,$offer),'Empty gallery wrapper changed');
    $contactPdo->exec('DELETE FROM customer_load_securing_images');$current['load_securing']=$capture($offer);
    contactRoleAssert($service->render($current)==='','Empty appendix unexpectedly emitted');
    $longText=implode("\n",array_map(static fn(int $n):string=>'Prüfzeile '.$n.': Kantenschutz und rutschhemmende Matten berücksichtigen.',range(1,140)));
    $contactPdo->prepare('UPDATE customers SET load_securing_requirements=? WHERE id=10')->execute([$longText]);
    $current['load_securing']=$capture($offer);
    contactRoleAssert($service->render($current)===LoadSecuringService::offerPdfHtml($contactPdo,$offer),'Long text-only appendix differs');
    $current['sha256']=hash('sha256',json_encode($current,JSON_THROW_ON_ERROR));
    $longPdfs=['legacy'=>App\Services\OfferPdfGenerationService::render($contactPdo,$offer,$rows,$settings,null,null),
        'tenant'=>(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-securing-parity'))->render($current)];
    foreach($longPdfs as $kind=>$pdf){
        $reader=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-securing-reader']);
        $results['long_text'][$kind]=$reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($pdf));
        if($output)file_put_contents($output.'/long_text-'.$kind.'.pdf',$pdf);
    }
    contactRoleAssert($results['long_text']['legacy']>3&&$results['long_text']['legacy']===$results['long_text']['tenant'],'Long appendix pagination differs');
    if($output)file_put_contents($output.'/results.json',json_encode($results,JSON_PRETTY_PRINT));
    echo "PASS: shared company/private offer requirements, seven real PDF pairs, long text-only appendix, exact appendix HTML, all modes, 3-column PNG/JPEG/WebP gallery, read transaction, isolation, missing files, immutable bytes and invalid assets.\n";
} finally {
    foreach($files as $file)if(is_file($file)||is_link($file))unlink($file);
}
