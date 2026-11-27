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
        $acceptanceParty=null;
        foreach ($rows['blocks'] ?? [] as $index=>$block) {
            if (OfferBlockEditorRegistry::kind($block)==='acceptance_signature' && !isset($block[\App\Views\OfferAcceptanceSignatureRenderer::PARTY_KEY])) {
                $acceptanceParty ??= self::acceptanceParty($pdo,$offerId);
                $rows['blocks'][$index][\App\Views\OfferAcceptanceSignatureRenderer::PARTY_KEY]=$acceptanceParty;
            }
            if (OfferBlockEditorRegistry::kind($block)==='service_options' && !isset($block['_serviceItems'])) {
                $serviceCountries ??= OfferCountryChoiceService::options($pdo);
                $rows['blocks'][$index]['_serviceCountryOptions']=$serviceCountries;
                $rows['blocks'][$index]['_serviceItems']=OfferServiceOptionsService::outputItems($block,OfferBlockDataService::effectiveInstanceData($block));
                // Intermodal-Zuschläge „je Relation berechnen“: Beträge aus den Relationen derselben Gruppe.
                if (IntermodalServiceSurcharge::anyPerRelation($rows['blocks'][$index]['_serviceItems'])) {
                    $rows['blocks'][$index]['_serviceItems']=IntermodalServiceSurcharge::enrich(
                        $rows['blocks'][$index]['_serviceItems'],
                        IntermodalServiceSurcharge::relationsForChild(array_values($rows['blocks']),(int)($block['id'] ?? 0))
                    );
                }
                // Nutzerauftrag 25.11.2026: Abholadress-Variablen in Leistungsbeschreibungen erst bei der Ausgabe auflösen.
                if (OfferServiceDestinationVariables::itemsUse($rows['blocks'][$index]['_serviceItems'])) {
                    $destination ??= self::destination($pdo);
                    $countries=$destination['countries'];
                    $rows['blocks'][$index]['_serviceItems']=OfferServiceDestinationVariables::resolve(
                        $rows['blocks'][$index]['_serviceItems'],
                        OfferServiceDestinationVariables::pickupFor(array_values($rows['blocks']),(int)($block['id'] ?? 0),
                            static fn(array $source): array=>OfferBlockDataService::effectiveInstanceData($source)),
                        static fn(string $code): string=>CountryDisplayService::name($code,$countries)
                    );
                }
            }
            if (OfferBlockEditorRegistry::kind($block)==='destination' && !isset($block['_destinationPresentation'])) {
                $destination ??= self::destination($pdo);
                $rows['blocks'][$index]['_destinationPresentation']=$destination;
            }
        }
        return $rows;
    }

    /** Same rule as {company.name}: offering company, otherwise the existing signature company name. */
    public static function acceptanceParty(PDO $pdo, int $offerId): string
    {
        try {
            $fallback=SettingsReader::offer($pdo,'signature_company_name',SettingsReader::offer($pdo,'offer_mail_from_name','Wenzel Logistics'));
            return trim((string)(OfferCompanySignatureService::values($pdo,['id'=>$offerId],['company'=>$fallback])['company'] ?? ''));
        } catch (\Throwable $error) {
            // A missing display name must not block the PDF; the block keeps its previous generic label.
            error_log('Acceptance party lookup failed for offer '.$offerId.': '.$error->getMessage());
            return '';
        }
    }
}
