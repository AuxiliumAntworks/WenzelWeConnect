<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use App\Core\DatabaseSchema;

final class LeadAddressOptionsService
{
    public static function forCustomer(PDO $pdo, array $customer): array
    {
        $addresses=[];
        $customerId=(int)($customer['id']??$customer['customer_id']??0);
        $mainAddressParts=array_values(array_filter([trim((string)($customer['street']??$customer['customer_street']??'')),trim((string)($customer['zip']??$customer['customer_zip']??'').' '.(string)($customer['city']??$customer['customer_city']??'')),self::countryLabel($pdo, (string)($customer['country_code']??$customer['customer_country_code']??''))],static fn($v)=>$v!==''));
        if($mainAddressParts){$addresses[]=['id'=>'main-'.$customerId,'customer_address_id'=>null,'customer_id'=>$customerId,'label'=>'Hauptadresse','type'=>'main','value'=>implode(', ',$mainAddressParts),'formatted'=>implode(', ',$mainAddressParts)];}
        if($customerId<1 || !DatabaseSchema::tableExists($pdo,'customer_addresses')){return $addresses;}
        $addressCols=DatabaseSchema::columns($pdo,'customer_addresses');
        $addressActiveSql=isset($addressCols['is_active']) ? ' AND COALESCE(is_active,1)=1' : '';
        $addressOrder=isset($addressCols['is_default']) ? 'is_default DESC,address_type,city,label' : 'address_type,city,label';
        $addressStmt=$pdo->prepare('SELECT id,customer_id,address_type,label,name,street,zip,city,country_code FROM customer_addresses WHERE customer_id=:customer_id'.$addressActiveSql.' ORDER BY '.$addressOrder);
        $addressStmt->execute([':customer_id'=>$customerId]);
        $typeLabels=['project'=>'Projektadresse','branch'=>'Niederlassung','shipping'=>'Lieferadresse','delivery'=>'Zustelladresse','loading'=>'Abholadresse','billing'=>'Rechnungsadresse','warehouse'=>'Lageradresse','other'=>'Weitere Adresse','main'=>'Hauptadresse'];
        foreach($addressStmt->fetchAll() ?: [] as $addressRow){
            $parts=array_values(array_filter([trim((string)($addressRow['street']??'')),trim((string)($addressRow['zip']??'').' '.(string)($addressRow['city']??'')),self::countryLabel($pdo, (string)($addressRow['country_code']??''))],static fn($v)=>$v!==''));
            if(!$parts)continue;
            $type=(string)($addressRow['address_type']??'other');
            $typeLabel=$typeLabels[$type]??'Adresse';
            $customLabel=trim((string)($addressRow['label']??''));
            $label=$customLabel!==''?$typeLabel.' · '.$customLabel:$typeLabel;
            $formatted=implode(', ',$parts);
            $addresses[]=['id'=>(int)$addressRow['id'],'customer_address_id'=>(int)$addressRow['id'],'customer_id'=>$customerId,'label'=>$label,'type'=>$type,'value'=>$formatted,'formatted'=>$formatted];
        }
        return $addresses;
    }

    private static function countryLabel(PDO $pdo, string $code): string
    {
        $code = strtoupper(trim($code));
        if ($code === '') { return ''; }
        $label = CountryCatalogService::name($pdo, $code);
        $label = preg_replace('/\s*\('.preg_quote($code, '/').'\)\s*$/', '', trim($label)) ?? trim($label);
        return $label !== '' ? $label : $code;
    }
}
