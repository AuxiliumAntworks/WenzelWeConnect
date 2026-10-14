<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\OfferCreationTemplatePostback as Postback;
function same(mixed $a,mixed $b,string $why):void{if($a!==$b)throw new RuntimeException($why);}
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function selected(mixed $a,mixed $b):string{return (string)$a===(string)$b?' selected':'';}
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
$pdo->exec('CREATE TABLE customer_contacts(id INTEGER,customer_id INTEGER,name TEXT)');
$pdo->exec("INSERT INTO customer_contacts VALUES(11,1,'First'),(12,1,'Second'),(99,2,'Foreign')");
$post=['title'=>'<script>kept as text</script>','customer_id'=>1,'customer_contact_ids'=>[12,99,11,12],'customer_contact_email_ids'=>[11], 'customer_contacts_present'=>1,'wenzel_contacts_present'=>1,'wenzel_contacts'=>['processor'=>[5,99],'sales'=>[99]],'offer_contact_pdf_present'=>1,'offer_contact_pdf'=>['processor'=>1],'booking_fallback_text'=>'Individuell','template_id'=>'102','expected_revenue'=>'25.000,00'];
$offer=Postback::values(['id'=>7,'status'=>'draft'],$post);same('25.000,00',$offer['expected_revenue'],'Typed value lost');same('draft',$offer['status'],'Missing field lost');
$data=['wenzelOfferContactRoles'=>['processor'=>['contacts'=>[['id'=>5]]]],'assignedWenzelContacts'=>['sales'=>[6]]];
$result=Postback::data($pdo,$data,$offer,$post,false);
same([12,11],array_map('intval',array_column($result['contacts'],'id')),'Contact scope/order');same([0,1],array_column($result['contacts'],'receive_email'),'Recipient choice');same([5],$result['assignedWenzelContacts']['processor'],'Internal candidate boundary');same([6],$result['assignedWenzelContacts']['sales'],'Sales permission');same('Individuell',$result['bookingFallbackText'],'Fallback text');
$render=static function(int $id,array $offer,?int $previous=null):DOMDocument {
 $creationTemplateChoices=[['id'=>101,'label'=>'Jahresofferte','is_active'=>0],['id'=>102,'label'=>'Tagespreisofferte','is_active'=>1]];$creationTemplatePrevious=$previous;
 ob_start();require dirname(__DIR__).'/app/Views/offers/creation-template-field.php';$html=ob_get_clean();$doc=new DOMDocument();@$doc->loadHTML('<?xml encoding="UTF-8">'.$html);return $doc;
};
foreach([[0,[],null,true],[7,[],0,false],[7,['template_id'=>101],101,true],[7,['template_id'=>''],101,true]] as [$id,$row,$previous,$required]){
 $doc=$render($id,$row,$previous);$select=$doc->getElementById('offer-pdf-template');same($required,$select->hasAttribute('required'),'Required state');same('offer-pdf-template-hint',$select->getAttribute('aria-describedby'),'Accessible explanation');
 $xp=new DOMXPath($doc);same(($row['template_id']??0)===101?1:0,$xp->query('//option[@value="101"]')->length,'Inactive choice only retained when assigned');
}
echo "PASS: postback preserves typed content/contact order/recipients, excludes foreign contacts, respects sales rights; required/new/history/inactive/cleared states.\n";
