<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferTextVariableService;

/** Only captured customer contacts; never uses the legacy live salutation resolver. */
final class TenantOfferPdfCustomerVariables
{
    public function values(array $stand): array
    {
        $contacts=(new TenantOfferPdfCustomerContacts())->select($stand);
        $primary=$contacts[0]??[];
        // Explicit field names avoid treating the offer title as a person's academic title.
        $person=['contact_salutation'=>$primary['salutation']??'','contact_title'=>$primary['title']??'',
            'contact_first_name'=>$primary['first_name']??'','contact_last_name'=>$primary['last_name']??''];
        $formal=OfferTextVariableService::salutationFormal($person,false,$contacts);
        $name=trim(implode(' ',array_filter([$person['contact_title'],$person['contact_first_name'],$person['contact_last_name']],static fn($v)=>trim((string)$v)!=='')));
        $values=['customer.contact_name'=>$name,'customer.email'=>(string)($primary['email']??''),
            'customer.lastname'=>OfferTextVariableService::contactLastName($person),
            'customer.salutation_short'=>OfferTextVariableService::salutationShort($person),
            'customer.salutation_formal'=>$formal,'customer.salutation_formal_comma'=>$formal.',',
            'customer.salutation'=>$formal.',','customer.briefanrede'=>$formal.',','customer.letter_salutation'=>$formal.','];
        foreach(['customer_contact_name'=>'customer.contact_name','kundenansprechpartner'=>'customer.contact_name',
            'customer_lastname'=>'customer.lastname','customer_salutation_short'=>'customer.salutation_short',
            'customer_salutation_formal'=>'customer.salutation_formal','customer_salutation_formal_comma'=>'customer.salutation_formal_comma',
            'customer_briefanrede'=>'customer.briefanrede','customer_letter_salutation'=>'customer.letter_salutation',
            'customer_salutation'=>'customer.salutation','kunde_anrede'=>'customer.salutation'] as $alias=>$key)$values[$alias]=$values[$key];
        return $values;
    }
}
