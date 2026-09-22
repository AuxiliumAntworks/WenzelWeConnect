<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_document_test.php';
$customer=$stand;
$customer['parties']['customer_contacts']=[
 21=>['id'=>21,'customer_id'=>9,'salutation'=>'frau','title'=>'Dr.','first_name'=>'Anna','last_name'=>'Test & Partner','email'=>'anna@example.invalid'],
 22=>['id'=>22,'customer_id'=>9,'salutation'=>'herr','first_name'=>'Max','last_name'=>'Muster','email'=>'max@example.invalid']];
$customer['content']['offer']['customer_contact_id']=21;
$customer['content']['offer_customer_contacts']=[['offer_id'=>7,'customer_contact_id'=>22,'is_primary'=>1],['offer_id'=>7,'customer_contact_id'=>21]];
$service=new App\Tenancy\TenantOfferPdfCustomerVariables();$values=$service->values($customer);
documentAssert($values['customer.briefanrede']==='Sehr geehrte Frau Dr. Test & Partner, sehr geehrter Herr Muster,','Multiple salutation order lost');
documentAssert($values['customer.contact_name']==='Dr. Anna Test & Partner'&&$values['customer.email']==='anna@example.invalid','Primary contact values wrong');
$text=new App\Tenancy\TenantOfferPdfText();
$html=$text->render(json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'{{customer_briefanrede}}']],['type'=>'paragraph','data'=>['text'=>'{customer.contact_name} / {customer.email}']]]]),$customer);
documentAssert(str_contains($html,'Test &amp; Partner')&&!str_contains($html,'{{customer_briefanrede}}'),'Escaping or alias failed');
$single=$customer;$single['content']['offer_customer_contacts']=[];
documentAssert($service->values($single)['customer.salutation_short']==='Frau Dr. Test & Partner','Single contact salutation');
$none=$stand;documentAssert($service->values($none)['customer.briefanrede']==='Sehr geehrte Damen und Herren,','Empty contact fallback');
$neutral=$single;$neutral['parties']['customer_contacts'][21]['salutation']='';
documentAssert($service->values($neutral)['customer.salutation_formal']==='Sehr geehrte Damen und Herren','Legacy neutral single-contact behavior changed');
foreach(['customer','missing','offer'] as $case){
 $bad=$customer;
 if($case==='customer')$bad['parties']['customer_contacts'][21]['customer_id']=10;
 if($case==='missing')unset($bad['parties']['customer_contacts'][22]);
 if($case==='offer')$bad['content']['offer_customer_contacts'][0]['offer_id']=8;
 try{$service->values($bad);throw new RuntimeException('Invalid customer contact accepted: '.$case);}catch(DomainException){}
}
$customer['content']['offer_block_instances'][0]['content']="{customer.briefanrede}\n\nVielen Dank für Ihre Anfrage.\nKontakt: {customer.contact_name}";
$pdf=$renderer->render($sign($customer));
documentAssert($guard->calls===0,'Customer variables performed live queries');
if($path=getenv('TENANT_CUSTOMER_VARIABLES_TEST_PDF'))file_put_contents($path,$pdf);
echo "Captured customer variables: shared contact order, primary/duplicate handling, aliases, escaping, no-contact fallback and invalid references passed.\n";
