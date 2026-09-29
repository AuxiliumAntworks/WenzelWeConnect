<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use SplPriorityQueue;
use Throwable;

final class IntermodalRenderer
{
    public static function addressLine(array $row, ?array $countryOptions = null): string {
        $parts = [];
        if (trim((string)($row['street'] ?? '')) !== '') { $parts[] = trim((string)$row['street']); }
        $place = trim(trim((string)($row['zip'] ?? '')).' '.trim((string)($row['city'] ?? '')));
        if ($place !== '') { $parts[] = $place; }
        $countryOptions ??= \App\Services\CountryCatalogService::options(\App\Core\Database::pdo());
        $country = \App\Views\OfferDestinationRenderer::countryLabel((string)($row['country'] ?? ''), $countryOptions);
        if ($country !== '') { $parts[] = $country; }
        return implode(', ', $parts);
    }
    
    public static function formHtml(array $data, array $connections = [], array $countries = [], array $post = [], array $customerAddresses = [], string $customerAddressError = '', array $terminalOptions = [], int $customerId = 0): string {
        return (new \App\Views\ViewRenderer())->render('intermodal/form', [
            'intermodalData'=>IntermodalOfferService::effectiveData($data), 'connections'=>$connections,
            'countries'=>$countries ?: IntermodalOfferService::countryOptions(), 'post'=>$post,
            'customerAddresses'=>$customerAddresses, 'customerAddressError'=>$customerAddressError,
            'terminalOptions'=>$terminalOptions, 'customerId'=>$customerId,
        ]);
    }

    public static function leafletPreviewHtml(array $rawData): string {
        $points=IntermodalMapService::mapPoints($rawData);
        return (new \App\Views\ViewRenderer())->render('intermodal/map', [
            'points'=>$points, 'missing'=>IntermodalMapService::missingCoordinateLabels($rawData),
            'missingRail'=>!IntermodalMapService::hasFixedRailRoute($rawData),
            'tileUrl'=>IntermodalRoutingService::osmTileUrl(),
        ]);
    }

    public static function pdfMapCell(string $content = '', string $style = ''): string {
        return '<td style="height:18mm;border:0.2mm solid #dfe5ec;background:#f5f7fa;text-align:center;vertical-align:middle;'.$style.'">'.$content.'</td>';
    }
    
    public static function pdfMapMarker(int $idx, string $label, string $name): string {
        $safeLabel = htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeName = htmlspecialchars($name !== '' ? $name : '—', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<table style="margin:0 auto;border-collapse:collapse;"><tr><td style="width:8mm;height:8mm;border-radius:8mm;background:#111429;color:#ffffff;text-align:center;vertical-align:middle;font-size:8pt;font-weight:bold;border:0.7mm solid #ffffff;">'.(int)$idx.'</td></tr></table>'
            . '<div style="font-size:6.8pt;line-height:1.05;font-weight:bold;color:#111429;margin-top:1mm;">'.$safeLabel.'</div>'
            . '<div style="font-size:6.4pt;line-height:1.05;color:#555b66;margin-top:0.5mm;">'.$safeName.'</div>';
    }
    
    public static function pdfMapBar(string $mode = 'road'): string {
        if ($mode === 'rail') {
            return '<table style="width:100%;border-collapse:collapse;margin:0 auto;"><tr>'
                . '<td style="height:1.4mm;background:#111429;width:16%;"></td><td style="height:1.4mm;width:8%;"></td>'
                . '<td style="height:1.4mm;background:#111429;width:16%;"></td><td style="height:1.4mm;width:8%;"></td>'
                . '<td style="height:1.4mm;background:#111429;width:16%;"></td><td style="height:1.4mm;width:8%;"></td>'
                . '<td style="height:1.4mm;background:#111429;width:16%;"></td><td style="height:1.4mm;width:12%;"></td>'
                . '</tr></table><div style="font-size:6.3pt;color:#111429;margin-top:1mm;">Schiene</div>';
        }
        return '<div style="height:1.8mm;background:#82BC21;width:100%;margin:0 auto;border-radius:1mm;"></div><div style="font-size:6.3pt;color:#2d4d17;margin-top:1mm;">Straße</div>';
    }
    
    public static function pdfStaticMapHtml(array $rawData): string {
        $data = IntermodalOfferService::effectiveData($rawData);
        $stops = $data['stops'] ?? [];
        $names = [];
        foreach (['pickup','road_to_rail','rail_to_road','delivery'] as $key) {
            $names[$key] = trim((string)($stops[$key]['name'] ?? ''));
        }
        $html = '<div style="page-break-inside:avoid;margin:6px 0 6px 0;border:0.3mm solid #d9dee7;background:#f5f7fa;padding:3mm;">';
        $html .= '<div style="font-size:8.2pt;font-weight:bold;color:#111429;margin-bottom:2mm;">Intermodale Route · PDF-Karte</div>';
        $html .= '<table style="width:100%;border-collapse:collapse;table-layout:fixed;background:#f5f7fa;">';
        $html .= '<tr>';
        $html .= IntermodalRenderer::pdfMapCell('', 'height:9mm;background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell('', 'height:9mm;background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell('', 'height:9mm;background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell(IntermodalRenderer::pdfMapBar('rail'), 'height:9mm;background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell(IntermodalRenderer::pdfMapMarker(3, 'Schiene → LKW', $names['rail_to_road'] ?? ''), 'height:24mm;background:#ffffff;');
        $html .= IntermodalRenderer::pdfMapCell('', 'height:9mm;background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell('', 'height:9mm;background:#eef2f6;');
        $html .= '</tr><tr>';
        $html .= IntermodalRenderer::pdfMapCell('', 'background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell('', 'background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell(IntermodalRenderer::pdfMapMarker(2, 'LKW → Schiene', $names['road_to_rail'] ?? ''), 'height:24mm;background:#ffffff;');
        $html .= IntermodalRenderer::pdfMapCell(IntermodalRenderer::pdfMapBar('rail'), 'background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell('', 'background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell(IntermodalRenderer::pdfMapBar('road'), 'background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell('', 'background:#eef2f6;');
        $html .= '</tr><tr>';
        $html .= IntermodalRenderer::pdfMapCell(IntermodalRenderer::pdfMapMarker(1, 'Ladestelle', $names['pickup'] ?? ''), 'height:24mm;background:#ffffff;');
        $html .= IntermodalRenderer::pdfMapCell(IntermodalRenderer::pdfMapBar('road'), 'background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell('', 'background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell('', 'background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell('', 'background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell(IntermodalRenderer::pdfMapBar('road'), 'background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell(IntermodalRenderer::pdfMapMarker(4, 'Abladeort', $names['delivery'] ?? ''), 'height:24mm;background:#ffffff;');
        $html .= '</tr>';
        $html .= '</table>';
        $html .= '<div style="font-size:7.2pt;color:#555b66;margin-top:2mm;">Grün = Straße · Dunkel gestrichelt = Schiene. Die PDF-Karte ist bewusst ohne JavaScript/Leaflet aufgebaut, damit sie im PDF-Renderer zuverlässig sichtbar ist.</div>';
        $html .= '</div>';
        return $html;
    }
    
    public static function pdfMapFileSrc(array $rawData): ?string {
        $png = IntermodalMapService::pdfMapPngBinary($rawData);
        if ($png === null || strlen($png) < 500) { return null; }
        $dir = sys_get_temp_dir() . '/wenzel_intermodal_pdf_maps';
        if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
        if (!is_dir($dir) || !is_writable($dir)) { return null; }
        $file = $dir . '/intermodal-map-' . substr(sha1($png), 0, 24) . '.png';
        if (!is_file($file) || filesize($file) < 500) { @file_put_contents($file, $png); }
        if (!is_file($file) || filesize($file) < 500) { return null; }
        return 'file://' . $file;
    }
    
    public static function pdfMapHtml(array $rawData): string {
        $data=IntermodalOfferService::effectiveData($rawData);
        if (empty($data['show_map_pdf'])) { return ''; }
        if (!IntermodalMapService::hasFixedRailRoute($data)) {
            return '<p style="font-size:8pt;color:#555b66">Karte nicht verfügbar: kein verwendbarer, vollständiger Schienenverlauf gespeichert.</p>';
        }
        $svg=IntermodalMapService::pdfRealMapSvg($data);
        if ($svg === null) { return '<p style="font-size:8pt;color:#555b66">Karte derzeit nicht verfügbar.</p>'; }
        return '<div style="page-break-inside:avoid;margin:6px 0">'.$svg.'<div style="font-size:7pt;color:#555b66">Kartendaten © OpenStreetMap-Mitwirkende · Grün: Straße · Dunkel: Schiene</div></div>';
    }

    /** Snapshot-safe schematic map: saved stations/rail geometry only, no network, cache or database reads. */
    public static function capturedPdfMapHtml(array $rawData, array $countryOptions): string {
        $data=IntermodalOfferService::effectiveData($rawData);
        if (empty($data['show_map_pdf'])) { return ''; }
        $png=IntermodalMapService::pdfMapPngBinary($data, $countryOptions);
        if ($png === null || strlen($png) < 500) {
            return '<p style="font-size:8pt;color:#555b66">Karte derzeit nicht verfügbar.</p>';
        }
        return '<div style="page-break-inside:avoid;margin:6px 0"><img src="data:image/png;base64,'.base64_encode($png).'" style="width:100%;height:auto" alt="Schematische Intermodal-Route"><div style="font-size:7pt;color:#555b66">Schematischer Verlauf aus dem gespeicherten Angebotsstand · Grün: Straße · Dunkel: Schiene</div></div>';
    }

    public static function svg(array $rawData, bool $forPdf = false): string {
        $points = IntermodalMapService::mapPoints($rawData);
        $valid = array_values(array_filter($points, static fn($p) => !empty($p['has_coords'])));
        $w = 800; $h = 430; $pad = 52;
        if (count($valid) < 2) {
            $missing = IntermodalMapService::missingCoordinateLabels($rawData);
            $msg = 'Karte nicht darstellbar: Latitude/Longitude fehlen'.($missing ? ' bei '.implode(', ', $missing) : '.');
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="800" height="430" viewBox="0 0 '.$w.' '.$h.'" style="width:100%;height:430px;border:1px solid #d9dee7;border-radius:12px;background:#f5f7fa;">';
            $svg .= '<rect x="0" y="0" width="'.$w.'" height="'.$h.'" fill="#f5f7fa"/>';
            $svg .= '<text x="'.($w/2).'" y="'.($h/2).'" text-anchor="middle" font-family="Montserrat,Arial" font-size="18" fill="#555b66" font-weight="700">'.e($msg).'</text>';
            $svg .= '</svg>';
            return $forPdf ? '<div class="intermodal-pdf-map" style="width:100%;margin-top:6px;">'.$svg.'</div>'.IntermodalRenderer::pdfMapFallbackHtml($rawData) : $svg;
        }
        $lats = array_map(static fn($p) => (float)$p['lat'], $valid);
        $lngs = array_map(static fn($p) => (float)$p['lng'], $valid);
        $minLat = min($lats); $maxLat = max($lats); $minLon = min($lngs); $maxLon = max($lngs);
        $latSpan = max(0.2, $maxLat - $minLat); $lonSpan = max(0.2, $maxLon - $minLon);
        $minLat -= $latSpan * 0.18; $maxLat += $latSpan * 0.18; $minLon -= $lonSpan * 0.18; $maxLon += $lonSpan * 0.18;
        $project = static function(float $lat, float $lon) use ($w,$h,$pad,$minLon,$maxLon,$minLat,$maxLat): array {
            $x = $pad + (($lon - $minLon) / max(0.1, ($maxLon - $minLon))) * ($w - 2*$pad);
            $y = $pad + (($maxLat - $lat) / max(0.1, ($maxLat - $minLat))) * ($h - 2*$pad);
            return [max($pad, min($w-$pad, $x)), max($pad, min($h-$pad, $y))];
        };
        foreach ($points as &$p) {
            if (!empty($p['has_coords'])) { [$p['x'],$p['y']] = $project((float)$p['lat'], (float)$p['lng']); }
        }
        unset($p);
        $line = static function(array $a, array $b, string $color, string $dash = ''): string {
            return '<line x1="'.round((float)$a['x'],1).'" y1="'.round((float)$a['y'],1).'" x2="'.round((float)$b['x'],1).'" y2="'.round((float)$b['y'],1).'" stroke="'.$color.'" stroke-width="6" stroke-linecap="round"'.($dash!==''?' stroke-dasharray="'.$dash.'"':'').' />';
        };
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="800" height="430" viewBox="0 0 '.$w.' '.$h.'" style="width:100%;height:430px;border:1px solid #d9dee7;border-radius:12px;background:#f5f7fa;">';
        $svg .= '<rect x="0" y="0" width="'.$w.'" height="'.$h.'" fill="#f5f7fa"/>';
        for ($gx=80; $gx<$w; $gx+=80) { $svg .= '<line x1="'.$gx.'" y1="38" x2="'.$gx.'" y2="360" stroke="#e1e6ee" stroke-width="1"/>'; }
        for ($gy=70; $gy<360; $gy+=70) { $svg .= '<line x1="42" y1="'.$gy.'" x2="758" y2="'.$gy.'" stroke="#e1e6ee" stroke-width="1"/>'; }
        for ($i=0; $i<count($points)-1; $i++) {
            $a=$points[$i]; $b=$points[$i+1];
            if (empty($a['has_coords']) || empty($b['has_coords'])) { continue; }
            $svg .= $line($a, $b, ((string)$a['mode_after'] === 'rail') ? '#111429' : '#82BC21', ((string)$a['mode_after'] === 'rail') ? '13 9' : '');
        }
        foreach ($points as $p) {
            if (empty($p['has_coords'])) { continue; }
            $svg .= '<circle cx="'.round((float)$p['x'],1).'" cy="'.round((float)$p['y'],1).'" r="17" fill="#111429" stroke="#ffffff" stroke-width="4"/>';
            $svg .= '<text x="'.round((float)$p['x'],1).'" y="'.(round((float)$p['y'],1)+6).'" text-anchor="middle" font-family="Montserrat,Arial" font-size="16" fill="#ffffff" font-weight="700">'.(int)$p['idx'].'</text>';
            $tx = min($w-80, max(80, (float)$p['x'])); $ty = max(24, (float)$p['y']-25);
            $svg .= '<text x="'.round($tx,1).'" y="'.round($ty,1).'" text-anchor="middle" font-family="Montserrat,Arial" font-size="13" fill="#111429" font-weight="700">'.e((string)$p['label']).'</text>';
        }
        $svg .= '<rect x="42" y="382" width="16" height="5" rx="2" fill="#82BC21"/><text x="66" y="389" font-family="Montserrat,Arial" font-size="12" fill="#111429">Straße</text>';
        $svg .= '<line x1="134" y1="385" x2="154" y2="385" stroke="#111429" stroke-width="5" stroke-dasharray="8 5"/><text x="164" y="389" font-family="Montserrat,Arial" font-size="12" fill="#111429">Schiene</text>';
        $missing = IntermodalMapService::missingCoordinateLabels($rawData);
        if ($missing) { $svg .= '<text x="758" y="389" text-anchor="end" font-family="Montserrat,Arial" font-size="11" fill="#b45309">Fehlende Koordinaten: '.e(implode(', ', $missing)).'</text>'; }
        $svg .= '</svg>';
        if ($forPdf) {
            return '<div class="intermodal-pdf-map" style="width:100%;margin-top:6px;">'.$svg.'</div>'.IntermodalRenderer::pdfMapFallbackHtml($rawData);
        }
        return $svg;
    }
    
    
    public static function pdfMapFallbackHtml(array $rawData): string {
        $points = IntermodalMapService::mapPoints($rawData);
        $validCount = 0;
        foreach ($points as $p) { if (!empty($p['has_coords'])) { $validCount++; } }
        $html = '<table class="intermodal-pdf-route-fallback" style="width:100%;border-collapse:collapse;margin-top:6px;font-size:7.6pt;color:#2d3340;">';
        $html .= '<tr>';
        foreach ($points as $p) {
            $name = trim((string)($p['name'] ?? ''));
            $addr = trim((string)($p['address'] ?? ''));
            $html .= '<td style="width:25%;vertical-align:top;border:1px solid #e2e7ef;padding:5px;background:#ffffff;">';
            $html .= '<div style="font-weight:bold;color:#111429;">'.(int)($p['idx'] ?? 0).'. '.e((string)($p['label'] ?? '')).'</div>';
            $html .= '<div style="font-weight:bold;margin-top:2px;">'.e($name !== '' ? $name : '—').'</div>';
            if ($addr !== '') { $html .= '<div style="color:#555b66;margin-top:1px;line-height:1.2;">'.e($addr).'</div>'; }
            if (!empty($p['has_coords'])) { $html .= '<div style="color:#8a93a3;margin-top:2px;font-size:7pt;">'.e((string)$p['lat']).', '.e((string)$p['lng']).'</div>'; }
            $html .= '</td>';
        }
        $html .= '</tr><tr>';
        $segments = [
            ['Straße', '#82BC21', 'Ladestelle → Umschlag LKW/Schiene'],
            ['Schiene', '#111429', 'Umschlag LKW/Schiene → Umschlag Schiene/LKW'],
            ['Straße', '#82BC21', 'Umschlag Schiene/LKW → Abladeort'],
        ];
        foreach ($segments as $seg) {
            $html .= '<td colspan="'.($seg[0] === 'Schiene' ? '2' : '1').'" style="border:1px solid #e2e7ef;padding:4px 6px;background:#f5f7fa;">';
            $html .= '<span style="display:inline-block;width:26px;height:4px;background:'.e($seg[1]).';vertical-align:middle;margin-right:5px;"></span>';
            $html .= '<strong>'.e($seg[0]).'</strong> · '.e($seg[2]);
            $html .= '</td>';
        }
        $html .= '</tr></table>';
        if ($validCount < 2) {
            $html .= '<div style="font-size:7.3pt;color:#b45309;margin-top:4px;">Hinweis: Für eine grafische Kartendarstellung sind mindestens zwei Stationen mit Latitude/Longitude erforderlich.</div>';
        }
        return $html;
    }
    
    public static function pdfHtml(array $rawData): string {
        return self::renderPdf($rawData, null, null, false);
    }

    /** Pure PDF path for a captured tenant stand. */
    public static function capturedPdfHtml(array $rawData, array $countryOptions, array $diagramPresentation): string {
        return self::renderPdf($rawData, $countryOptions, $diagramPresentation, true);
    }

    private static function renderPdf(array $rawData, ?array $countryOptions, ?array $diagramPresentation, bool $captured): string {
        $data = IntermodalOfferService::effectiveData($rawData);
        if (($data['entry_mode'] ?? '')==='ftl_terminals') {
            $presentation=$diagramPresentation ?? IntermodalDiagramPresentationService::data(\App\Core\Database::pdo());
            return \App\Views\OfferFreightSpotRenderer::html(IntermodalQuickEntryService::freightData($data), $countryOptions)
                .\App\Views\IntermodalTransportDiagramRenderer::html(IntermodalQuickEntryService::relations($data), $presentation);
        }
        $targetNumber = max(3, count($data['rail_connection']['terminals'] ?? []) + 1);
        $pickupCount=count(IntermodalFtlService::roadStops($data,'pickup'));
        $targetNumber+=$pickupCount-1;
        $rows = [
            ['1','Ladestelle',$data['stops']['pickup']],
            [(string)($pickupCount+1),'Verladung LKW → Schiene',$data['stops']['road_to_rail']],
            [(string)$targetNumber,'Verladung Schiene → LKW',$data['stops']['rail_to_road']],
            [(string)($targetNumber+1),'Abladeort',$data['stops']['delivery']],
        ];
        $html = '<div style="page-break-inside:avoid;margin-bottom:8px;">';
        if (isset($data['ftl'])) {
            // The regular FTL renderer owns addresses, load details and pricing.
            $html=\App\Views\OfferFreightSpotRenderer::html(IntermodalFtlService::freightData($data));
            $html.='<div>';
            $rows=[$rows[1],$rows[2]];
            foreach (['pickup','delivery'] as $type) {
                foreach (IntermodalFtlService::roadStops($data,$type) as $station) {
                    if (trim((string)($station['notes'] ?? ''))!=='') { $html.='<p>'.e(($station['name'] ?: ($type==='pickup'?'Abholstelle':'Zustellstelle')).': '.$station['notes']).'</p>'; }
                }
            }
        }
        if (trim((string)$data['description']) !== '') { $html .= '<p style="margin:0 0 6px 0;color:#2d3340;">'.e((string)$data['description']).'</p>'; }
        $html .= '<table style="width:100%;border-collapse:collapse;table-layout:fixed;margin-bottom:8px;"><tr>';
        foreach ($rows as $r) {
            $s = $r[2];
            $html .= '<td style="width:'.(count($rows)===2?'50':'25').'%;vertical-align:top;padding:6px;border:1px solid #e2e7ef;">';
            $html .= '<div style="font-size:7.4pt;text-transform:uppercase;letter-spacing:.04em;color:#555b66;font-weight:bold;">'.$r[0].' · '.e($r[1]).'</div>';
            $html .= '<div style="font-size:9pt;font-weight:bold;color:#111429;margin-top:3px;">'.e((string)($s['name'] ?: '—')).'</div>';
            $addr = IntermodalRenderer::addressLine($s, $countryOptions);
            if ($addr !== '') { $html .= '<div style="font-size:8pt;line-height:1.25;color:#2d3340;margin-top:2px;">'.e($addr).'</div>'; }
            if (trim((string)($s['notes'] ?? '')) !== '') { $html .= '<div style="font-size:7.5pt;color:#555b66;margin-top:2px;">'.e((string)$s['notes']).'</div>'; }
            $html .= '</td>';
        }
        $html .= '</tr></table>';
        if (!empty($data['rail_connection']['terminals'])) {
            $html .= '<p><strong>Bahnverbindung:</strong> '.e((string)$data['rail_connection']['name']).'<br>'.e(implode(' → ', array_column($data['rail_connection']['terminals'], 'name'))).'</p>';
        }
        $html .= $captured ? IntermodalRenderer::capturedPdfMapHtml($data, $countryOptions ?? []) : IntermodalRenderer::pdfMapHtml($data);
        $html .= '</div>';
        return $html;
    }
    
    public static function plain(array $rawData): string {
        $data = IntermodalOfferService::effectiveData($rawData);
        if (($data['entry_mode'] ?? '')==='ftl_terminals') {
            $lines=[\App\Views\OfferFreightSpotRenderer::plain(IntermodalQuickEntryService::freightData($data))];
            foreach (IntermodalQuickEntryService::relations($data) as $index=>$relation) {
                $lines[]='Relation '.($index+1).' · Startterminal: '.($relation['from_terminal']['name'] ?? '').' · Zielterminal: '.($relation['to_terminal']['name'] ?? '');
            }
            return implode("\n",$lines);
        }
        $lines = [$data['title']];
        if (isset($data['ftl'])) { $lines[]=\App\Views\OfferFreightSpotRenderer::plain(IntermodalFtlService::freightData($data)); }
        foreach ([['Ladestelle','pickup'],['Verladung LKW → Schiene','road_to_rail'],['Verladung Schiene → LKW','rail_to_road'],['Abladeort','delivery']] as [$label,$key]) {
            if (isset($data['ftl']) && in_array($key,['pickup','delivery'],true)) { continue; }
            $s = $data['stops'][$key] ?? [];
            $lines[] = $label.': '.trim((string)($s['name'] ?? '')).' · '.IntermodalRenderer::addressLine($s);
        }
        if (!empty($data['rail_connection']['terminals'])) {
            $lines[]='Bahnverbindung: '.$data['rail_connection']['name'].' · '.implode(' → ',array_column($data['rail_connection']['terminals'],'name'));
        }
        return implode("\n", array_filter($lines));
    }
}
