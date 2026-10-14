<?php
declare(strict_types=1);
require __DIR__.'/support/offer_text_template_bootstrap.php';

use App\Services\OfferBlockTemplateService as Blocks;
use App\Services\OfferTextTemplateService as Templates;

$pdo = $contactPdo;
$library = [
    'block_id'=>1, 'library_code'=>'intro.signature', 'block_type'=>'intro_text',
    'library_group_code'=>'intro', 'library_name'=>'Einleitung',
    'library_default_content'=>'<p>Ausdrücklich geladener Bausteinstandard – Österreich</p>',
    'library_default_data_json'=>'{}', 'library_default_text_align'=>'justify',
];
foreach ([[10,101,'daily_price'],[11,201,'standard'],[12,301,'daily_price']] as [$offerId,$id,$profile]) {
    // Cover both already initialized and never initialized instances.
    if ($offerId === 10) { Templates::applyAutomaticIntro($pdo,$offerId,42); }
    $block = array_replace(textTemplateTestInstanceRow($id),$library);
    Blocks::reloadInstanceFromCurrentLibrary($pdo,$offerId,$id,$block,[],42);
    $loaded = textTemplateTestInstanceRow($id);
    orderingAssertSame($library['library_default_content'],$loaded['content'],'Reload did not write the library content.');
    for ($visit=0;$visit<2;$visit++) {
        orderingAssertSame(0,Templates::applyAutomaticIntro($pdo,$offerId,42),'Page maintenance replaced the explicit library reload.');
        orderingAssertSame($loaded['content'],textTemplateTestInstanceRow($id)['content'],'Reopening erased the loaded text.');
    }
    $data = json_decode(textTemplateTestInstanceRow($id)['data_json'],true,flags:JSON_THROW_ON_ERROR);
    orderingAssertSame($profile,$data['auto_intro_template_profile'],'Reload did not record the current offer profile.');
    orderingAssertSame('justify',$data['text_align'],'Automatic template replaced library alignment.');
}

// Profile changes must retain the explicitly loaded library standard.
$pdo->exec('UPDATE offer_block_instances SET is_enabled=0 WHERE id=103');
textTemplateTestInstance(105,10,3,'freight.ftl');
orderingAssertSame(0,Templates::applyAutomaticIntro($pdo,10,42),'Standard profile change rewrote the intro.');
orderingAssertSame($library['library_default_content'],textTemplateTestInstanceRow(101)['content'],'Wrong standard intro after profile change.');
$pdo->exec('UPDATE offer_block_instances SET is_enabled=1 WHERE id=103');
$pdo->exec('UPDATE offer_block_instances SET is_enabled=0 WHERE id=105');
orderingAssertSame(0,Templates::applyAutomaticIntro($pdo,10,42),'Daily-price profile change rewrote the intro.');
orderingAssertSame($library['library_default_content'],textTemplateTestInstanceRow(101)['content'],'Wrong daily intro after profile change.');
echo "offer intro library reload test passed\n";
