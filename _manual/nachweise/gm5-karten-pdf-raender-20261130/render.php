<?php
declare(strict_types=1);
require '/private/tmp/wc-gm5/vendor/autoload.php';
$out=$argv[1]; $root=sys_get_temp_dir().'/mapr'.bin2hex(random_bytes(3)); mkdir($root);
$head=new Mpdf\Mpdf(['tempDir'=>$root]);
$head->WriteFixedPosHTML('<div style="background:#dde6f0;height:28mm;padding:4mm"><b>SYNTHETISCHER BRIEFKOPF (0–30 mm)</b></div>',0,0,210,30);
$head->WriteFixedPosHTML('<div style="background:#eee;padding:2mm">SYNTHETISCHE FUSSZEILE (ab 275 mm)</div>',0,275,210,20);
$letterhead=$head->Output('','S');
$im=imagecreatetruecolor(1200,720);imagefill($im,0,0,imagecolorallocate($im,225,235,219));imagestring($im,5,35,40,'SYNTHETISCHE TESTKARTE',imagecolorallocate($im,35,70,100));ob_start();imagepng($im);$png=ob_get_clean();
$row=['line'=>1,'label'=>'Muster GmbH – Standort','street'=>'Hauptstraße 1','zip'=>'1010','city'=>'Wien','country_code'=>'AT','status'=>'located','lat'=>48.2,'lng'=>16.37,'message'=>''];
$rows=[];for($i=1;$i<=30;++$i){$r=$row;$r['line']=$i;$r['label'].=' '.$i;$rows[]=$r;}
$map=['title'=>'Synthetische Karte','customer_name'=>'Prüfkunde GmbH','rows'=>$rows];
foreach(['alt'=>[15,15,20,20],'neu'=>[20,20,35,25]] as $k=>[$l,$r,$t,$b]){
  $pdf=App\Services\AddressMapPdfService::createCaptured($map,$png,['font_family'=>'Helvetica','font_size_base'=>10.0,'margin_left'=>(float)$l,'margin_right'=>(float)$r,'margin_top'=>(float)$t,'margin_bottom'=>(float)$b],$letterhead);
  file_put_contents("$out/$k.pdf",$pdf);
}
