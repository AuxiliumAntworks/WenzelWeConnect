<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static bool $allowed=true;
        public static function can(string $permission):bool {return self::$allowed && $permission==='customers.edit';}
    }
}
namespace {
    require __DIR__.'/support/mail_communication_bootstrap.php';
    $_SESSION['_csrf']='fixture-csrf';
    $render=static function(string $returnTo):string {
        $deleteCustomerId=7;$deleteAddressId=13;$deleteReturnTo=$returnTo;
        ob_start();require dirname(__DIR__).'/app/Views/customer-addresses/delete-button.php';return ob_get_clean();
    };
    foreach (['customer','list','edit'] as $returnTo) {
        $html=$render($returnTo);$dom=new DOMDocument();@$dom->loadHTML($html);$xpath=new DOMXPath($dom);
        mailSame(1,$xpath->query('//form[@method="post" and @action="/system/customer-address/delete"]')->length,'Delete is a separate POST form');
        mailSame('7',$xpath->evaluate('string(//input[@name="customer_id"]/@value)'),'Company ID included');
        mailSame('13',$xpath->evaluate('string(//input[@name="id"]/@value)'),'Address ID included');
        mailSame($returnTo,$xpath->evaluate('string(//input[@name="return_to"]/@value)'),'Origin included');
        mailSame('fixture-csrf',$xpath->evaluate('string(//input[@name="_csrf"]/@value)'),'CSRF token included');
        mailCheck(str_contains($xpath->evaluate('string(//form/@onsubmit)'),'return confirm('),'Confirmation supports cancel without submitting');
        mailSame('submit',$xpath->evaluate('string(//button/@type)'),'Explicit submit button');
    }
    App\Auth\Auth::$allowed=false;mailSame('',$render('customer'),'No delete button without edit permission');
    $_SESSION['customer_address_delete_flash']=['success'=>false,'message'=>'<script>unsafe</script>'];
    ob_start();require dirname(__DIR__).'/app/Views/customer-addresses/delete-flash.php';$html=ob_get_clean();
    mailCheck(str_contains($html,'&lt;script&gt;unsafe&lt;/script&gt;'),'Failure message escaped');
    mailCheck(!isset($_SESSION['customer_address_delete_flash']),'Flash consumed once');
    echo "customer address delete view tests passed\n";
}
