<?php
declare(strict_types=1);
namespace App\Views;
use App\Services\OfferFreightTourService as Tours;

final class OfferFreightTourRenderer
{
    public static function lines(array $tour, int $number, bool $numbered = true, bool $currencyPrefix = false, array $countryOptions = []): array
    {
        $lines = [self::heading($tour, $number, $numbered)];
        $lines[] = 'Startpunkt: '.(trim((string)($tour['start_location'] ?? '')) ?: 'Nicht angegeben');
        foreach (['loading'=>'Ladestelle', 'unloading'=>'Entladestelle'] as $side => $label) {
            foreach ($tour[$side] as $i => $stop) {
                $kind = $stop['kind'] === 'area' ? 'area' : 'address';
                $lines[] = $label.' '.($i+1).' · '.($kind === 'area' ? 'Bereich' : 'Adresse').': '.\App\Services\CountryDisplayService::name($stop['country'], $countryOptions).' · '.($kind === 'area' ? $stop['area'] : Tours::addressText($stop));
            }
        }
        $lines[] = 'Endpunkt: '.(trim((string)($tour['end_location'] ?? '')) ?: 'Nicht angegeben');
        $flags = [];
        foreach (Tours::FLAGS as $key => $label) $flags[] = $label.': '.($tour[$key] === '1' ? 'Ja' : 'Nein');
        $lines[] = implode(' · ', $flags);
        try {
            $quote = Tours::quote($tour);
            $lines[] = 'Tarif: '.OfferFreightSpotRenderer::moneyText($quote['rate_cents']/100, $currencyPrefix).' '.Tours::UNITS[$tour['unit']];
            if ($quote['units'] !== null) {
                $lines[] = 'Zeitraum (Europe/Vienna): '.str_replace('T', ' ', $tour['start_at']).' bis '.str_replace('T', ' ', $tour['end_at']);
                $lines[] = 'Abrechnung: '.$quote['units'].' '.($tour['unit'] === 'day' ? 'Kalendertag(e)' : ($tour['unit'] === 'half_hour' ? 'halbe Stunde(n)' : 'Stunde(n)'));
                $lines[] = 'Tourpreis: '.OfferFreightSpotRenderer::moneyText($quote['total_cents']/100, $currencyPrefix);
            } else {
                $lines[] = 'Abrechnung nach tatsächlichem Zeitaufwand.';
            }
        } catch (\InvalidArgumentException) {
            $lines[] = 'Tourtarif / Zeitraum unvollständig – bitte prüfen.';
        }
        $description = editorjs_is_json($tour['description'])
            ? editorjs_plain_text($tour['description']) : $tour['description'];
        if ($description !== '') $lines[] = $description;
        return $lines;
    }

    public static function heading(array $tour, int $number, bool $numbered): string
    {
        $title = trim((string)($tour['title'] ?? ''));
        return $numbered ? 'Tour '.$number.($title !== '' ? ' · '.$title : '') : ($title !== '' ? $title : 'Tour');
    }

    public static function plain(mixed $tours, bool $currencyPrefix = false, array $countryOptions = []): string
    {
        $tours = Tours::normalize($tours);
        $blocks = [];
        foreach ($tours as $i => $tour) $blocks[] = implode("\n", self::lines($tour, $i+1, count($tours) > 1, $currencyPrefix, $countryOptions));
        return implode("\n\n", $blocks);
    }

    public static function html(mixed $tours, bool $currencyPrefix = false, array $countryOptions = []): string
    {
        $tours = Tours::normalize($tours);
        $html = '';
        $view = new ViewRenderer();
        foreach ($tours as $i => $tour) {
            $heading = self::heading($tour, $i+1, count($tours) > 1);
            $quote = null;
            try { $quote = Tours::quote($tour); } catch (\InvalidArgumentException) {}
            $html .= $view->render('offers/spot/tour-output', compact('tour', 'heading', 'quote', 'currencyPrefix', 'countryOptions'));
        }
        return $html;
    }
}
