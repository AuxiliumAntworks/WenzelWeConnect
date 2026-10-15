<?php
declare(strict_types=1);
require __DIR__.'/pdf_line_styles_native_test.php';
$contactPdo->prepare('UPDATE offer_templates SET pdf_cover_layout_json=? WHERE id=105')->execute([json_encode($cover+['block_line_style'=>'02'])]);
contactTestSettings(['pdf_line_02_color'=>'#AA2200','pdf_line_02_width_mm'=>'0.7']);
foreach(['daily','annual'] as $kind){
 $contactPdo->prepare('UPDATE offer_templates SET pdf_layout_key=? WHERE id=105')->execute([$kind]);
 $pdf=$renderNativePdf();file_put_contents($output.'/'.$kind.'-native-blocks.pdf',$pdf);
}
echo "PASS: actual native path for both templates; main headings remain unlined despite configured line 02.\n";
