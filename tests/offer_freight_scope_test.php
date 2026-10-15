<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class,'App\\')) require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';
});
use App\Services\OfferFreightBasisScope as Scope;
function eq(string $actual,string $expected):void {if($actual!==$expected)throw new RuntimeException($actual.' != '.$expected);}
eq(Scope::compose([], '', ''),'');
eq(Scope::compose(['matrix_basis_weight_from'=>'0','matrix_basis_weight_to'=>'600'],'Österreich','EUP'),'Österreich · 0–600 kg · EUP');
eq(Scope::compose(['matrix_basis_weight_from'=>'25,50'],'',''),'ab 25,5 kg');
eq(Scope::compose(['matrix_basis_weight_to'=>'600'],'',''),'bis 600 kg');
eq(Scope::compose(['matrix_basis_pallet_width_cm'=>'80'],'',''),'Breite 80 cm');
eq(Scope::compose(['matrix_basis_pallet_length_cm'=>'120','matrix_basis_pallet_width_cm'=>'80','matrix_basis_pallet_height_cm'=>'200'],'Österreich','Europalette (EUP)'),'Österreich · 120 × 80 × 200 cm · Europalette (EUP)');
eq(Scope::compose(['matrix_basis_weight_to'=>['malformed'],'matrix_basis_pallet_width_cm'=>'-5'],'',''),'');
eq(Scope::loadUnitLabel(['code'=>'EUP','name'=>'Europalette','length_cm'=>'120','width_cm'=>'80']),'Europalette (EUP)');
echo "Scope formatting and partial/invalid values passed\n";
