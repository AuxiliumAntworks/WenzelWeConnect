<?php
declare(strict_types=1);

$controller=(string)file_get_contents(__DIR__.'/../app/Http/Controller/LeadController.php');
$lookup=(string)file_get_contents(__DIR__.'/../app/Http/Controller/LeadLookupController.php');
$script=(string)file_get_contents(__DIR__.'/../public/assets/admin/leads-form.js');
$detail=(string)file_get_contents(__DIR__.'/../app/Admin/lead_detail_view.php');
$master=(string)file_get_contents(__DIR__.'/../app/Admin/lead_master_details.php');
$masterScript=(string)file_get_contents(__DIR__.'/../public/assets/admin/lead-detail-workspace-v1442.js');
$migration=(string)file_get_contents(__DIR__.'/../_database/migrations/262_lead_customer_address.sql');

foreach([
    'ADD COLUMN IF NOT EXISTS customer_address_id',
    'idx_leads_customer_address',
    'ON DELETE SET NULL',
] as $needle){
    if(!str_contains($migration,$needle)){
        throw new RuntimeException('Lead-Adressmigration unvollständig: '.$needle);
    }
}

foreach([
    "getElementById('leadMasterCustomerAddress')",
    'fillCustomerAddresses',
    'payload.customer_addresses||payload.addresses||[]',
] as $needle){
    if(!str_contains($masterScript,$needle)){
        throw new RuntimeException('Inline-Bearbeitung der Lead-Adresse unvollständig: '.$needle);
    }
}

foreach([
    'name="customer_address_id" id="leadCustomerAddress"',
    "['error'=>'address_selection'",
    "WHERE id=:address_id AND customer_id=:customer_id",
    "customer_address_id=:customer_address_id",
    "'customer_address_id'=>\$customerAddressId?:null",
    '/assets/admin/leads-form.js?v=',
    "substr(hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/leads-form.js'),0,16)",
] as $needle){
    if(!str_contains($controller,$needle)){
        throw new RuntimeException('Lead-Adresszuordnung fehlt: '.$needle);
    }
}

foreach([
    "'customer_addresses' => \$customerAddresses",
    "'customer_address_id' => (int)\$row['id']",
    "'customer_address_id' => null",
] as $needle){
    if(!str_contains($lookup,$needle)){
        throw new RuntimeException('Lead-Adress-API unvollständig: '.$needle);
    }
}

foreach([
    "getElementById('leadCustomerAddress')",
    'fillCustomerAddressPicker',
    'data.customer_addresses||data.addresses||[]',
    'applyLeadCustomerAddress',
] as $needle){
    if(!str_contains($script,$needle)){
        throw new RuntimeException('Lead-Adressauswahl im Browser unvollständig: '.$needle);
    }
}

foreach([
    'lead_address_street',
    '$customerAddressLabel',
    'id="leadMasterCustomerAddress"',
] as $needle){
    if(!str_contains($controller.$detail.$master,$needle)){
        throw new RuntimeException('Anzeige der Lead-Adresse unvollständig: '.$needle);
    }
}

echo "lead customer address selection test passed\n";
