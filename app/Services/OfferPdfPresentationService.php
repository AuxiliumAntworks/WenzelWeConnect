<?php
declare(strict_types=1);
namespace App\Services;
use PDO;

final class OfferPdfPresentationService
{
    public static function destination(PDO $pdo): array
    {
        return ['countries'=>CountryCatalogService::options($pdo), 'icons'=>[
            'pickup'=>StoredAssetService::branding($pdo,'pdf_destination_pickup_icon_asset'),
            'delivery'=>StoredAssetService::branding($pdo,'pdf_destination_delivery_icon_asset'),
        ]];
    }

    public static function prepareRows(PDO $pdo, array $rows, int $offerId): array
    {
        $rows=OfferContactPresentationService::prepareRows($pdo,$rows,$offerId);
        $destination=null;
        $serviceCountries=null;
        foreach ($rows['blocks'] ?? [] as $index=>$block) {
            if (OfferBlockEditorRegistry::kind($block)==='service_options' && !isset($block['_serviceItems'])) {
                $serviceCountries ??= OfferCountryChoiceService::options($pdo);
                $rows['blocks'][$index]['_serviceCountryOptions']=$serviceCountries;
                $rows['blocks'][$index]['_serviceItems']=OfferServiceOptionsService::outputItems($block,OfferBlockDataService::effectiveInstanceData($block));
            }
            if (OfferBlockEditorRegistry::kind($block)==='destination' && !isset($block['_destinationPresentation'])) {
                $destination ??= self::destination($pdo);
                $rows['blocks'][$index]['_destinationPresentation']=$destination;
            }
        }
        return $rows;
    }
}
