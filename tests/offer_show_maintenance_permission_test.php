<?php
declare(strict_types=1);

// Exercise the real coordinator with recording boundaries; no database, session or bootstrap.
namespace App\Auth {
    final class Auth {
        public static bool $edit=false;
        public static function can(string $permission): bool {
            if($permission!=='offers.edit')throw new \RuntimeException('Unexpected permission');
            return self::$edit;
        }
    }
}
namespace App\Services {
    final class MaintenanceProbe {
        public static array $calls=[];
        public static string $fail='';
        public static function record(string $operation): void {
            self::$calls[]=$operation;
            if(self::$fail===$operation)throw new \RuntimeException($operation.' failed');
        }
    }
    final class OfferBlockReadinessService {
        public static bool $blocks=true;
        public static bool $editor=true;
        public static function blocks(\PDO $pdo): bool{return self::$blocks;}
        public static function editor(\PDO $pdo): bool{return self::$editor;}
    }
    final class OfferContactCatalogService {
        public static function ensureContactGroup(\PDO $pdo): void{MaintenanceProbe::record('contact');}
        public static function ensureBookingPlaceholder(\PDO $pdo): void{MaintenanceProbe::record('booking');}
    }
    final class OfferStructureService {
        public static function applyAuto(\PDO $pdo,int $offer,bool $reset): void {
            if($offer!==42||$reset)throw new \LogicException('Structure arguments changed');
            MaintenanceProbe::record('structure');
        }
    }
    final class OfferContactRoleService {
        public static bool $daily=false;
        public static function isPureDailyPriceOffer(\PDO $pdo,int $offer): bool {
            if($offer!==42)throw new \LogicException('Profile offer changed');
            MaintenanceProbe::record('profile');return self::$daily;
        }
    }
    final class OfferTextTemplateService {
        public static function applyAutomaticIntro(\PDO $pdo,int $offer,?int $actor): int {
            if($offer!==42||$actor!==7)throw new \LogicException('Intro arguments changed');
            MaintenanceProbe::record('intro');return 2;
        }
    }
}
namespace {
    use App\Auth\Auth;
    use App\Services\{MaintenanceProbe,OfferBlockReadinessService,OfferContactRoleService,OfferShowMaintenanceService};
    function current_user_id(): int{return 7;}
    final class MaintenanceTestPdo extends PDO{public function __construct(){}}
    require dirname(__DIR__).'/app/Services/OfferShowMaintenanceService.php';
    $pdo=new MaintenanceTestPdo();$service=new OfferShowMaintenanceService();$cases=0;
    $assert=static function(bool $ok,string $message): void{if(!$ok)throw new RuntimeException($message);};
    foreach([false,true] as $ready)foreach([false,true] as $editor)foreach([false,true] as $locked)foreach([false,true] as $edit)foreach([false,true] as $daily){
        OfferBlockReadinessService::$blocks=$ready;OfferBlockReadinessService::$editor=$editor;
        Auth::$edit=$edit;OfferContactRoleService::$daily=$daily;MaintenanceProbe::$calls=[];MaintenanceProbe::$fail='';
        $result=$service->run($pdo,['id'=>42],$locked);
        $expected=$ready?['contact','booking']:[];
        if($ready&&!$locked&&$edit){if($editor)$expected[]='structure';array_push($expected,'profile','intro');}
        $assert(MaintenanceProbe::$calls===$expected,'Permission/readiness/lock boundary changed: '.json_encode([$ready,$editor,$locked,$edit,$daily]));
        $runsIntro=$ready&&!$locked&&$edit;
        $assert($result===['automaticIntroTemplateApplied'=>$runsIntro?2:0,'automaticIntroTemplateTitle'=>$runsIntro?($daily?'Einleitung * Tagespreis':'Einleitung * Standard'):'','errors'=>[]],'Existing result contract changed');$cases++;
    }
    // Errors keep the existing labels and do not suppress independent following work.
    Auth::$edit=true;OfferBlockReadinessService::$blocks=OfferBlockReadinessService::$editor=true;
    foreach(['contact'=>'Kontaktbaustein','booking'=>'Auftragskontakt-Baustein','structure'=>'Automatische Bausteinstruktur','intro'=>'Automatische Einleitung'] as $fail=>$label){
        MaintenanceProbe::$calls=[];MaintenanceProbe::$fail=$fail;
        $result=$service->run($pdo,['id'=>42],false);
        $assert($result['errors']===[$label.': '.$fail.' failed'],'Existing error label changed');
        $assert(MaintenanceProbe::$calls===['contact','booking','structure','profile','intro'],'Following maintenance lost after failure');$cases++;
    }
    // A subsequent read-only call must not inherit an earlier edit decision.
    Auth::$edit=false;MaintenanceProbe::$fail='structure';MaintenanceProbe::$calls=[];
    $result=$service->run($pdo,['id'=>42],false);
    $assert(MaintenanceProbe::$calls===['contact','booking']&&$result['errors']===[],'Revoked edit permission did not stop structure writes');$cases++;
    echo "Offer show maintenance: $cases permission/readiness/lock/profile/error cases passed; read-only structure untouched.\n";
}
