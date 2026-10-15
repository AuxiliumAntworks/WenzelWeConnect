<?php
declare(strict_types=1);
require __DIR__.'/daily_cover_title_native_test.php';
$out=getenv('WECONNECT_VALIDITY_OUTPUT');if(!$out)throw new RuntimeException('Synthetic PDF output directory required');
if(!is_dir($out))mkdir($out,0700,true);
foreach(['standard'=>['valid_from'=>'2026-10-14','valid_until'=>'2026-10-28'],'missing'=>['valid_from'=>null,'valid_until'=>null]] as $case=>$dates)foreach(['before'=>'legacy','after'=>'range'] as $version=>$mode){
 $contactPdo->prepare('UPDATE offer_templates SET pdf_cover_layout_json=? WHERE id=106')->execute([json_encode($original+$company+['title_presentation'=>'content_heading','validity_display'=>$mode])]);
 $offer=array_replace(pdfGenerationTestOffer(),$dates,['template_id'=>106]);
 eval('namespace App\\Services; use App\\Pdf\\SimplePdf; '.substr($source,$start,$end-$start));
 file_put_contents($out.'/native-'.$case.'-'.$version.'.pdf',$renderNativePdf());
}
echo "PASS: actual native renderer generates both validity presentations.\n";
