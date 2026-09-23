<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/Core/DatabaseSchema.php';
require_once dirname(__DIR__).'/app/Services/CustomerAddressService.php';
use App\Services\CustomerAddressService as Addresses;
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec('CREATE TABLE customer_addresses(id INTEGER PRIMARY KEY,customer_id INTEGER,address_type TEXT,label TEXT,name TEXT,street TEXT,zip TEXT,city TEXT,country_code TEXT,is_default INTEGER,is_active INTEGER)');
$db->exec("INSERT INTO customer_addresses VALUES(1,10,'branch','A','Shared branch','Testweg','1010','Wien','AT',1,1),(2,10,'branch','B','Inactive branch','Altweg','8010','Graz','AT',0,0),(3,10,'branch','C','Legacy branch','','','','AT',0,NULL),(4,20,'branch','D','Other company','','','','AT',0,1),(5,10,'billing','E','Billing','','','','AT',0,1)");
$assert=static function(bool $value,string $message){if(!$value)throw new RuntimeException($message);};
$assert(array_column(Addresses::branches($db,10),'id')===[1,3],'Branch selection included inactive, billing or other-company address');
foreach([1=>true,2=>false,3=>true,4=>false,5=>false,999=>false] as $id=>$allowed)$assert(Addresses::isValidBranch($db,10,$id)===$allowed,'Invalid branch eligibility: '.$id);
$assert(Addresses::isValidBranch($db,10,0),'Optional empty address rejected');
$offer=Addresses::applyOfferRecipient($db,['customer_id'=>10,'customer_address_id'=>2,'customer_name'=>'Shared company']);
$assert($offer['street']==='Altweg'&&$offer['customer_name']==='Inactive branch','Historical recipient changed after deactivation');
$db->exec('UPDATE customer_addresses SET is_active=0 WHERE id=1');
$assert(!Addresses::isValidBranch($db,10,1)&&array_column(Addresses::branches($db,10),'id')===[3],'Status change not respected');
$db->exec('ALTER TABLE customer_addresses DROP COLUMN is_active');
$assert(array_column(Addresses::branches($db,10),'id')===[1,2,3]&&Addresses::isValidBranch($db,10,2),'Legacy schema compatibility lost');
echo "Shared branches: active selection, customer/type binding, status changes, historical recipient and legacy schema passed.\n";
