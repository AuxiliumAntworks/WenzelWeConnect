<?php
declare(strict_types=1);
namespace App\Views;

use App\Services\EuropeanHolidayAiService;

final class EuropeanHolidaySourcesRenderer
{
    public static function render(array $sources, array $holiday): void
    {
        $matches=[];
        if (isset($holiday['id'])) { $sources=isset($sources[(int)$holiday['id']]) ? [(int)$holiday['id']=>$sources[(int)$holiday['id']]] : []; }
        foreach ($sources as $id=>$source) {
            $match=isset($holiday['id']) ? (int)$holiday['id']===(int)$id
                : $source['holiday_date']===$holiday['holiday_date'] && $source['holiday_name']===$holiday['holiday_name'];
            if ($match && EuropeanHolidayAiService::sourceUrl($source['source_url'])) { $matches[$source['source_url']][]=$source['country_code']; }
        }
        foreach ($matches as $url=>$countries) {
            echo ' <a class="w-small" href="'.e($url).'" target="_blank" rel="noopener noreferrer" title="Quelle: '.e(implode(', ',array_unique($countries))).'">Quelle</a>';
        }
    }
}
