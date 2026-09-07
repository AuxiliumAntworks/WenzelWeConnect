<?php
declare(strict_types=1);
require __DIR__.'/support/offer_foundation_bootstrap.php';
use App\Services\OfferNumberService as Numbers;
use App\Services\OfferSettingStore as Settings;
$p=foundationFixture();Numbers::ensureDefaults($p);
$date=new DateTimeImmutable('2026-09-06');
foreach([
    ['AN{yy}-{number:5}',7,null,'AN26-00007'],
    ['{prefix}-{yyyy}-{mm}-{number}',12,'WL','WL-2026-09-00012'],
    ['OLD{yymm}/{number:3}',7,'WL','WL2609/007'],
    ['ANyyyy-yymm-yy-mm-{unknown}-{number:0}',7,null,'AN2026-2609-26-09-7'],
    [' {unknown} ',1,null,'AN-00001'],
]as[$format,$next,$prefix,$expected])trashSame($expected,Numbers::preview($p,$format,$next,$date,$prefix),'Number formatting');
foundationSetting($p,'offer_number_next','42');Numbers::ensureDefaults($p);trashSame('42',Settings::get($p,'offer_number_next'),'Defaults never reset counter');
foundationSetting($p,'offer_number_next','1');
trashSame('AN26-00002',Numbers::reserve($p),'Occupied number skipped');
trashSame('3',Settings::get($p,'offer_number_next'),'Counter advanced past collision');
trashSame(false,$p->inTransaction(),'Own transaction committed');
$p->beginTransaction();trashSame('WL26-00003',Numbers::reserve($p,'WL'),'Company prefix');trashSame(true,$p->inTransaction(),'Outer transaction retained');$p->rollBack();trashSame('3',Settings::get($p,'offer_number_next'),'Outer rollback includes counter');
foreach([false,true]as$outer){if($outer)$p->beginTransaction();$p->failure='UPDATE offer_settings SET setting_value=:next_value';trashThrows(fn()=>Numbers::reserve($p),'Test database failure');$p->failure='';trashSame($outer,$p->inTransaction(),'Failed reservation respects transaction owner');if($outer)$p->rollBack();trashSame('3',Settings::get($p,'offer_number_next'),'Failed reservation does not consume number');}
$q=foundationFixture();foundationSetting($q,'offer_number_prefix','ZZ');trashSame('AN26-00004',Numbers::preview($p,'{prefix}{yy}-{number:5}',4,$date),'Uses supplied PDO even with different ambient connection');
$missing=foundationFixture(false);trashSame(true,(bool)preg_match('/^WL'.date('y').'-\d{6}$/',Numbers::reserve($missing,'W L')),'Unmigrated installation fallback');
trashSame('fallback',Settings::get($missing,'missing','fallback'),'Read errors preserve fallback');
$partial=new OfferFoundationTestPdo();$partial->exec('CREATE TABLE offer_settings (setting_key TEXT PRIMARY KEY,setting_value TEXT)');Settings::ensure($partial,'custom','Ö');Settings::ensure($partial,'custom','Overwrite');trashSame('Ö',$partial->query('SELECT setting_value FROM offer_settings')->fetchColumn(),'Partial legacy settings schema keeps existing value');
echo "offer number service test passed\n";
