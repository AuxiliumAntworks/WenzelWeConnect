<?php
declare(strict_types=1);
namespace App\Tenancy {
 final class TenantOfferShowMaintenance {
  public function __construct(\PDO $pdo) {}
  public function run(int $actor,int $tenant,int $offer):array {
   $GLOBALS['sequence'][]='maintenance';$GLOBALS['post_maintenance_revision']=str_repeat('b',64);
   return ['automaticIntroTemplateApplied'=>1,'automaticIntroTemplateTitle'=>'Synthetische Einleitung','errors'=>['Historischer Vorbereitungshinweis']];
  }
 }
 final class TenantOfferShowOverview {
  public function __construct(\PDO $pdo) {}
  public function data(int $actor,int $tenant,int $offer):array {
   $GLOBALS['sequence'][]='overview';$revision=$GLOBALS['post_maintenance_revision']??str_repeat('a',64);
   return ['o'=>['id'=>$offer,'tenant_id'=>$tenant],
    'serviceGroupUi'=>['canEdit'=>true,'revision'=>$revision],
    'blockRemovalUi'=>['revision'=>$revision,'instance_ids'=>[4]],
    'blockErrors'=>['Bausteinwarnung'],'catalogErrors'=>[],'positionErrors'=>[],
    'validationErrors'=>[],'relationErrors'=>[],'commentErrors'=>[]];
  }
 }
}
namespace {
 spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\'))require dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
 $pdo=new class extends PDO {public function __construct(){}};
 $service=new App\Tenancy\TenantOfferShowActionContext($pdo);$session=[];$workspace=['actor'=>1,'tenant'=>2,'workspace'=>'current'];
 $result=$service->data(1,2,9,$workspace,$session);
 if($GLOBALS['sequence']!==['maintenance','overview']||$result['automaticIntroTemplateApplied']!==1||$result['sectionErrors']!==['Historischer Vorbereitungshinweis','Bausteinwarnung'])throw new RuntimeException('Preparation order or errors changed');
 parse_str(parse_url(html_entity_decode(App\Views\OfferBlockRemovalLinks::href($result['blockRemovalLinks'],9,4)),PHP_URL_QUERY),$input);
 $claims=App\Tenancy\TenantOfferBlockRemovalLink::verify($input,$session['tenant_permission_form_key'],1);
 if($claims['expected']!==str_repeat('b',64))throw new RuntimeException('Link signed before maintenance');
 $untouched=[];$GLOBALS['sequence']=[];
 try{$service->data(1,2,9,['actor'=>1,'tenant'=>3,'workspace'=>'current'],$untouched);throw new RuntimeException('Foreign workspace accepted');}catch(DomainException){}
 if($GLOBALS['sequence']!==[]||$untouched!==[])throw new RuntimeException('Invalid context ran maintenance');
 echo "Offer action preparation: maintenance-before-snapshot order, common signed revision, error carryover and foreign workspace rejection passed.\n";
}
