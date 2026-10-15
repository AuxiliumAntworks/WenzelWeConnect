<?php
declare(strict_types=1);

namespace App\Services {
    final class EditorVariableCatalogService {
        public static function attributes(string $scope): string { return ' data-editor-variables="'.htmlspecialchars($scope,ENT_QUOTES,'UTF-8').'"'; }
    }
    final class PersonNameService {
        public static function forList(array $rows): array { return $rows; }
        public static function listLabel(array $row): string { return (string)$row['name']; }
    }
}
namespace {
    function e(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
    function csrf_field():string{return '<input type="hidden" name="_csrf" value="synthetic">';}
    function selected(mixed $a,mixed $b):string{return (string)$a===(string)$b?' selected':'';}
    function page_back_action(string $href,string $label='Zurück'):void{$GLOBALS['fixture_back']=[$href,$label];}
    function page_start(string $title,string $subtitle=''):void{
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).'</title>';
        foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
        echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top"><header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="w-page-kicker wc-page-header__kicker">ANGEBOTE</div><h1 class="w-page-title wc-page-header__title">'.e($title).'</h1><p class="w-page-subtitle wc-page-header__subtitle">'.e($subtitle).'</p></div>';
        if(isset($GLOBALS['fixture_back']))echo '<div class="wc-page-header__actions w-page-header-aside"><a class="uk-button uk-button-default wc-page-header__back" href="'.e($GLOBALS['fixture_back'][0]).'">'.e($GLOBALS['fixture_back'][1]).'</a></div>';
        echo '</header>';
    }
    function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script>window.addEventListener("load",function(){setTimeout(function(){var p=document.querySelector(".w-form-panel");document.body.dataset.metrics=JSON.stringify({inner:innerWidth,client:document.documentElement.clientWidth,scroll:document.documentElement.scrollWidth,panel:p?Math.round(p.getBoundingClientRect().width):null})},100)})</script></body></html>';}
    $mode=PHP_SAPI==='cli'?($argv[1]??'tenant'):($_GET['mode']??'tenant');
    $offerId=12;$tenantId=$mode==='other'?2:1;
    $backUrl='/system/offers/show?tenant='.$tenantId.'&id='.$offerId;
    $offer=['offer_number'=>'WEL26-00012'];$errors=$mode==='error'?['Bitte eine Einleitung für die Kooperationsvereinbarung angeben.']:[];
    $introText=$mode==='long'?str_repeat('Lange Einleitung für die Kooperationsvereinbarung. ',30):'Sehr geehrte Damen und Herren,\n\nauf Basis des Angebots WEL26-00012.';
    $customerContacts=[['id'=>7,'name'=>'Dr. Erika Muster mit einem langen Ansprechpartnernamen','position'=>'Geschäftsführung','email'=>'erika@example.invalid']];
    $wenzelContacts=[['id'=>11,'name'=>'Werner Beispiel mit einem langen Ansprechpartnernamen','role_title'=>'Geschäftsführung','email'=>'werner@example.invalid']];
    $customerContactId=7;$wenzelContactId=11;$customerManualName='';$wenzelManualName='';
    $internalSignatoryLabel=$mode==='other'?'GlobalMind / Unterschrift':'Wenzel / Unterschrift';
    $tenantFormFields=['tenant_context'=>'synthetic-context','tenant_signature'=>'synthetic-signature'];
    $existingAgreement=['agreement_number'=>'WKV26-00001'];
    if(str_starts_with($mode,'pdf_error_')){
        $backUrl=$mode==='pdf_error_offer'?'/system/offers/show?tenant=1&id=12':'/system/offers?tenant=1';
        $backLabel=$mode==='pdf_error_offer'?'Zurück zum Angebot':'Zur Angebotsliste';
        $message='Die Kooperationsvereinbarung konnte wegen einer synthetischen PDF-Störung nicht erzeugt werden.';
        $reference='KV-PDF-SYNTHETIC';
        require dirname(__DIR__,2).'/app/Views/offers/tenant-cooperation-pdf-error.php';
        return;
    }
    $view=match($mode){
        'legacy'=>'cooperation-create',
        'existing'=>'tenant-cooperation-existing',
        'unavailable'=>'tenant-cooperation-unavailable',
        default=>'tenant-cooperation-create',
    };
    require dirname(__DIR__,2).'/app/Views/offers/'.$view.'.php';
}
