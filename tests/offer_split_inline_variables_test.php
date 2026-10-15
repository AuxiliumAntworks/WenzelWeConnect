<?php
declare(strict_types=1);
require __DIR__.'/support/offer_text_content_bootstrap.php';
use App\Services\OfferTextVariableService as Variables;
use App\Views\OfferContentRenderer as Content;

$contactPdo->exec("UPDATE wenzel_contacts SET function_title='Disposition & Beratung',email='processor@example.test' WHERE id=1");
$offer=textTestOffer();
$split='{mandant_innendienst_name}<br><small>{mandan</small><small>t_innendienst_funktion}</small><br><small>{mandant_inne</small><small>ndienst_email}</small>';
$whole='{mandant_innendienst_name}<br><small>{mandant_innendienst_funktion}</small><br><small>{mandant_innendienst_email}</small>';
$editor=static fn(string $text):string=>json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>$text]]]],JSON_THROW_ON_ERROR);
$expected=Content::htmlForPdf($editor($whole),$offer,10,null,null,104);
$actual=Content::htmlForPdf($editor($split),$offer,10,null,null,104);
orderingAssertSame($expected,$actual,'Split small-text variables must produce the same HTML as complete variables.');
orderingAssertSame(Content::plainForPdf($editor($whole),$offer,10,104),Content::plainForPdf($editor($split),$offer,10,104),'Native PDF text differs.');
if($dir=getenv('SPLIT_VARIABLE_EVIDENCE_DIR')) {
    file_put_contents($dir.'/actual.html',$actual);
    file_put_contents($dir.'/expected.html',$expected);
}
echo "Split inline offer variables: real HTML/native text, preserved small type and contact values passed.\n";
