<?php
declare(strict_types=1);
namespace App\Views;

use App\Services\FtlPriceListService;

final class FtlPriceListRenderer
{
    public static function html(array $data): string
    {
        $data = FtlPriceListService::normalize($data);
        if (!$data['rows']) return '';
        return (new ViewRenderer())->render('offers/ftl-price-list/pdf', ['list'=>$data, 'groups'=>self::groups($data['rows'])]);
    }

    public static function groups(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $groups[$row['country']]['name'] = $row['country_name'];
            $groups[$row['country']]['rows'][] = $row;
        }
        return $groups;
    }

    public static function money(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '.').' EUR';
    }

    public static function plain(array $data): string
    {
        $data = FtlPriceListService::normalize($data);
        if (!$data['rows']) return '';
        $lines = ['Ladeort: '.$data['loading_place']];
        foreach (self::groups($data['rows']) as $group) {
            $lines[] = $group['name'].' – Verkaufspreis je Komplettladung';
            foreach ($group['rows'] as $row) $lines[] = $row['place'].' | '.self::money($row['price_cents']);
        }
        return implode("\n", $lines);
    }
}
