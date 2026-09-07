<?php
declare(strict_types=1);
require __DIR__.'/support/offer_foundation_bootstrap.php';
use App\Services\LoadEquipmentCatalogService as Catalog;
use App\Services\FreightPalletSchemaService as Schema;
$p=foundationFixture();$fallback=Catalog::labels($p);trashSame(['EUR_120x80','EW_100X70'],array_keys($fallback),'Missing catalog fallback');
$p->exec('CREATE TABLE freight_pallet_types (code TEXT,name TEXT,length_cm TEXT,width_cm TEXT,is_active INTEGER,sort_order INTEGER)');
$p->exec("INSERT INTO freight_pallet_types VALUES ('EUR','Europalette','120.00','80',1,10),('X','Größe × Sonderformat','100','70',1,20),('OFF','Inaktiv','100','70',0,30),('','Leer','100','70',1,40)");
trashSame(['EUR'=>'Europalette · 120 × 80 cm','X'=>'Größe × Sonderformat'],Catalog::labels($p),'Active labels, dimensions and multiplication sign');
Schema::ensureShortLabel($p);trashSame(true,db_has_column($p,'freight_pallet_types','short_label'),'Short label column');
$p->exec('CREATE TABLE freight_tariff_sets (id INTEGER PRIMARY KEY,pallet_width_cm NUMERIC)');Schema::ensureHeight($p);trashSame(true,db_has_column($p,'freight_tariff_sets','pallet_height_cm'),'Height column');
trashSame(['EUR','X',''],array_column(Catalog::freightPalletRows($p,true),'code'),'Freight catalog prepared without inactive entries');
trashSame(['EUR','X',''],array_column(Catalog::activePalletRows($p),'code'),'Matrix catalog includes active rows');
$p->failure='SELECT code, name';trashSame($fallback,Catalog::labels($p),'Query failure fallback');$p->failure='';
$p->exec('UPDATE freight_pallet_types SET is_active=0');trashSame($fallback,Catalog::labels($p),'Empty active catalog fallback');
$q=foundationFixture();trashSame($fallback,Catalog::labels($q),'Catalog does not share PDO metadata state');
echo "offer loading catalog service test passed\n";
