<?php
declare(strict_types=1);
namespace Mpdf { class Mpdf {} }
namespace App\Services {
    final class StoredAssetService { public static function branding(\PDO $pdo,string $key):?string {return $key==='cooperation_letterhead_pdf'?'/fixture/cooperation.pdf':null;} }
    final class OfferCompanyService {
        public static array $calls=[];
        public static function assertOfferBlocksAllowed(\PDO $pdo,int $id):void{self::$calls[]=['validate',$pdo,$id];}
        public static function letterheadPath(\PDO $pdo,array $offer):?string{self::$calls[]=['letterhead',$pdo,$offer['id']];return '/fixture/company.pdf';}
    }
    final class OfferPdfDataService {
        public static array $calls=[];
        public static function rows(\PDO $pdo,int $id,?int $actor):array{self::$calls[]=[$pdo,$id,$actor];return [['content'=>'Größe & Süd']];}
    }
    final class OfferPdfGenerationService {
        public static array $calls=[];
        public static function render(\PDO $pdo,array $offer,array $rows,array $settings,?string $letterhead,?int $actor):string{self::$calls[]=compact('pdo','offer','rows','settings','letterhead','actor');return "%PDF-1.7\nÄÖÜß\0\xFF\n%%EOF";}
    }
}
namespace App\Views {
    final class OfferContentRenderer {public static function htmlForPdf(string $text,array $offer,int $id,?string $type,?string $alignment,?int $actor):string{return '<p>'.htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p>';}}
}
namespace {
require __DIR__.'/support/offer_foundation_bootstrap.php';
require_once __DIR__.'/support/settings_reader_stub.php';
function offer_setting_value(string $key,string $default=''):string{return ['pdf_margin_left_mm'=>'18','pdf_font_family'=>'DejaVuSans'][$key]??$default;}
function branding_asset_path(string $key):?string{return $key==='cooperation_letterhead_pdf'?'/fixture/cooperation.pdf':null;}
$p=foundationFixture();foreach(['name_addition','street','street_addition','zip','city','country_code','email','phone','customer_logo_path']as$c)$p->exec('ALTER TABLE customers ADD COLUMN '.$c.' TEXT');foreach(['salutation','phone','mobile']as$c)$p->exec('ALTER TABLE customer_contacts ADD COLUMN '.$c.' TEXT');
[$offer,$filename,$pdf]=App\Services\OfferPdfAttachmentService::create($p,8,11);
trashSame('angebot-AN26-00001.pdf',$filename,'Mail attachment filename');trashSame('Müller & Söhne',$offer['customer_name'],'Customer data selected');trashSame('%PDF',substr($pdf,0,4),'PDF binary');
$call=App\Services\OfferPdfGenerationService::$calls[0];trashSame($p,$call['pdo'],'Explicit PDF PDO');trashSame(8,$call['actor'],'Explicit actor');trashSame('/fixture/company.pdf',$call['letterhead'],'Company letterhead');trashSame(18.0,$call['settings']['margin_left'],'Configured margins');trashSame('DejaVuSans',$call['settings']['font_family'],'Font setting');trashSame([[$p,11,8]],App\Services\OfferPdfDataService::$calls,'Data maintenance actor passed');
trashThrows(fn()=>App\Services\OfferPdfAttachmentService::create($p,7,999),'Angebot nicht gefunden.');
[$name,$cooperationPdf]=App\Services\CooperationPdfService::create($p,['offer_id'=>11,'agreement_number'=>'KV/Ä 1','original_offer_number'=>'AN26-00001','intro_text'=>'Größe & Süd','customer_signatory_name'=>'Jörg','wenzel_signatory_name'=>'Ümit'],7);
trashSame('kooperationsvereinbarung-KV-1.pdf',$name,'Cooperation filename normalization');trashSame($pdf,$cooperationPdf,'Same binary pipeline');$call=App\Services\OfferPdfGenerationService::$calls[1];trashSame('/fixture/cooperation.pdf',$call['letterhead'],'Cooperation branding');trashSame('<p>Größe &amp; Süd</p>',$call['settings']['intro_override_html'],'Prepared introduction');trashSame('Kooperationsvereinbarung',$call['settings']['document_label'],'Document label');trashSame(true,str_contains($call['settings']['append_signature_html'],'Jörg'),'Signature attached');
echo "offer PDF attachment service test passed\n";
}
