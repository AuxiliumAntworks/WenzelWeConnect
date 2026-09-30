<?php
declare(strict_types=1);
namespace App\Services;

final class SpotPricePackageService
{
    public static function summaries(array $rows): array
    {
        $packages = [];
        foreach ($rows as $row) {
            $key = trim((string)($row['price_package'] ?? ''));
            if ($key === '') continue;
            if (!isset($packages[$key])) $packages[$key] = ['number'=>count($packages) + 1, 'amount'=>0.0, 'currency'=>SpotPriceRequestService::priceCurrency((string)($row['price'] ?? ''))];
            $packages[$key]['amount'] += OfferFreightSpotService::totalPrice($row);
        }
        foreach ($packages as &$package) {
            $package['label'] = 'Gesamtpreis für Gesamtleistung '.$package['number'].': '.number_format($package['amount'], 2, ',', '.').' '.$package['currency'].' – nur gemeinsam beauftragbar; keine Einzelbeauftragung der Positionen.';
        }
        unset($package);
        return $packages;
    }
}
