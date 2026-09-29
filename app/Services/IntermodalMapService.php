<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use SplPriorityQueue;
use Throwable;

final class IntermodalMapService
{
    public static function stationPoint(array $row, int $idx = 0): ?array {
        $lat = trim((string)($row['latitude'] ?? ''));
        $lng = trim((string)($row['longitude'] ?? ''));
        $lat = str_replace(',', '.', $lat);
        $lng = str_replace(',', '.', $lng);
        if ($lat !== '' && $lng !== '' && is_numeric($lat) && is_numeric($lng)) {
            $latF = (float)$lat;
            $lngF = (float)$lng;
            if ($latF >= -90 && $latF <= 90 && $lngF >= -180 && $lngF <= 180) {
                return [$latF, $lngF];
            }
        }
        return null;
    }
    
    public static function orderedStations(array $rawData): array {
        $data = IntermodalOfferService::effectiveData($rawData);
        $rows=[['key'=>'pickup','label'=>'Ladestelle','mode_after'=>'road','station'=>$data['stops']['pickup']]];
        foreach (($data['additional_stops']['pickup'] ?? []) as $index=>$station) {
            $rows[]=['key'=>'pickup_'.($index+1),'label'=>'Weitere Abholstelle','mode_after'=>'road','station'=>$station];
        }
        $connection=$data['rail_connection'] ?? [];
        if (self::hasFixedRailRoute($data)) {
            foreach ($connection['terminals'] as $i=>$terminal) {
                $last=$i===count($connection['terminals'])-1;
                $rows[]=['key'=>'terminal_'.$i,'label'=>$i===0?'Abgangsterminal':($last?'Zielterminal':'Zwischenterminal'),
                    'mode_after'=>$last?'road':'rail','station'=>$terminal,
                    'rail_coords'=>$last?[]:$connection['segments'][$i]['coords']];
            }
        } else {
            $rows[]=['key'=>'road_to_rail','label'=>'Abgangsterminal','mode_after'=>'rail','station'=>$data['stops']['road_to_rail']];
            $rows[]=['key'=>'rail_to_road','label'=>'Zielterminal','mode_after'=>'road','station'=>$data['stops']['rail_to_road']];
        }
        $rows[]=['key'=>'delivery','label'=>'Abladeort','mode_after'=>'','station'=>$data['stops']['delivery']];
        foreach (($data['additional_stops']['delivery'] ?? []) as $index=>$station) {
            $rows[count($rows)-1]['mode_after']='road';
            $rows[]=['key'=>'delivery_'.($index+1),'label'=>'Weitere Zustellstelle','mode_after'=>'','station'=>$station];
        }
        foreach ($rows as $i=>&$row) { $row['idx']=$i+1; } unset($row);
        return $rows;
    }

    public static function hasFixedRailRoute(array $rawData): bool {
        $data=IntermodalOfferService::effectiveData($rawData);
        $route=$data['rail_connection'] ?? [];
        if (empty($route['segments']) || count($route['terminals'] ?? []) !== count($route['segments'])+1) { return false; }
        foreach ($route['segments'] as $segment) { if (!IntermodalRailGeometry::complete($segment['coords'] ?? [])) { return false; } }
        return true;
    }

    public static function mapPoints(array $rawData, ?array $countryOptions = null): array {
        $out = [];
        foreach (IntermodalMapService::orderedStations($rawData) as $i=>$row) {
            $station = is_array($row['station'] ?? null) ? $row['station'] : [];
            $point = IntermodalMapService::stationPoint($station, $i);
            $name = trim((string)($station['name'] ?? ''));
            $address = IntermodalRenderer::addressLine($station, $countryOptions);
            $out[] = [
                'idx'=>(int)$row['idx'],
                'key'=>(string)$row['key'],
                'label'=>(string)$row['label'],
                'mode_after'=>(string)$row['mode_after'],
                'rail_coords'=>$row['rail_coords'] ?? [],
                'name'=>$name,
                'address'=>$address,
                'lat'=>$point ? $point[0] : null,
                'lng'=>$point ? $point[1] : null,
                'has_coords'=>$point !== null,
            ];
        }
        return $out;
    }
    
    public static function missingCoordinateLabels(array $rawData, ?array $countryOptions = null): array {
        $missing = [];
        foreach (IntermodalMapService::mapPoints($rawData, $countryOptions) as $p) {
            if (empty($p['has_coords'])) { $missing[] = ((int)$p['idx']).'. '.(string)$p['label']; }
        }
        return $missing;
    }
    
    
    public static function pdfMapStorageRoot(): string {
        $root = dirname(__DIR__, 2) . '/storage/generated/intermodal-maps';
        if (!is_dir($root)) { @mkdir($root, 0775, true); }
        return $root;
    }

    // Hebt memory_limit für den laufenden Request auf mindestens $bytes an, senkt
    // aber niemals ein bereits höheres oder unbegrenztes Limit. Nur für die
    // speicherintensive Admin-Vorschlagssuche gedacht.
    public static function raiseMemoryLimit(int $bytes): void {
        $current = trim((string)ini_get('memory_limit'));
        if ($current === '' || $current === '-1') { return; }
        $value = (int)$current;
        $unit = strtolower((string)substr($current, -1));
        $currentBytes = match ($unit) {
            'g' => $value * 1024 * 1024 * 1024,
            'm' => $value * 1024 * 1024,
            'k' => $value * 1024,
            default => $value,
        };
        if ($currentBytes < $bytes) { @ini_set('memory_limit', (string)$bytes); }
    }
    
    private static function remainingMemoryBytes(): ?int {
        $value=trim((string)ini_get('memory_limit'));
        if ($value==='' || $value==='-1') { return null; }
        $bytes=(int)$value * match(strtolower(substr($value,-1))) {
            'g'=>1024*1024*1024,'m'=>1024*1024,'k'=>1024,default=>1,
        };
        return max(0,$bytes-memory_get_usage(true));
    }

    public static function pngRgb(string $hex): array {
        $hex = ltrim(trim($hex), '#');
        if (strlen($hex) === 3) { $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2]; }
        if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) { $hex = '000000'; }
        return [hexdec(substr($hex,0,2)), hexdec(substr($hex,2,2)), hexdec(substr($hex,4,2))];
    }
    
    public static function pngSetPixel(array &$rows, int $w, int $h, int $x, int $y, array $rgb): void {
        if ($x < 0 || $y < 0 || $x >= $w || $y >= $h) { return; }
        $pos = $x * 3;
        $rows[$y] = substr_replace($rows[$y], chr((int)$rgb[0]).chr((int)$rgb[1]).chr((int)$rgb[2]), $pos, 3);
    }
    
    public static function pngDisc(array &$rows, int $w, int $h, float $cx, float $cy, int $r, array $rgb): void {
        $minX = (int)floor($cx - $r); $maxX = (int)ceil($cx + $r);
        $minY = (int)floor($cy - $r); $maxY = (int)ceil($cy + $r);
        $r2 = $r * $r;
        for ($y=$minY; $y<=$maxY; $y++) {
            for ($x=$minX; $x<=$maxX; $x++) {
                $dx = $x - $cx; $dy = $y - $cy;
                if (($dx*$dx + $dy*$dy) <= $r2) { IntermodalMapService::pngSetPixel($rows, $w, $h, $x, $y, $rgb); }
            }
        }
    }
    
    public static function pngLine(array &$rows, int $w, int $h, float $x1, float $y1, float $x2, float $y2, array $rgb, int $thickness = 4, bool $dashed = false): void {
        $dx = $x2 - $x1; $dy = $y2 - $y1;
        $len = max(1.0, sqrt($dx*$dx + $dy*$dy));
        $steps = max(1, (int)ceil($len));
        $radius = max(1, (int)floor($thickness / 2));
        for ($i=0; $i<=$steps; $i++) {
            if ($dashed) {
                $d = ($i / max(1, $steps)) * $len;
                $cycle = 28.0;
                if (fmod($d, $cycle) > 16.0) { continue; }
            }
            $t = $i / max(1, $steps);
            $x = $x1 + $dx*$t; $y = $y1 + $dy*$t;
            IntermodalMapService::pngDisc($rows, $w, $h, $x, $y, $radius, $rgb);
        }
    }
    
    public static function pngDrawDigit(array &$rows, int $w, int $h, int $digit, int $cx, int $cy, array $rgb): void {
        $font = [
            1 => ['010','110','010','010','111'],
            2 => ['111','001','111','100','111'],
            3 => ['111','001','111','001','111'],
            4 => ['101','101','111','001','001'],
        ];
        $map = $font[$digit] ?? $font[1];
        $scale = 4;
        $fw = 3 * $scale; $fh = 5 * $scale;
        $x0 = (int)round($cx - $fw / 2); $y0 = (int)round($cy - $fh / 2);
        foreach ($map as $rowIdx=>$bits) {
            for ($col=0; $col<3; $col++) {
                if (($bits[$col] ?? '0') !== '1') { continue; }
                for ($yy=0; $yy<$scale; $yy++) {
                    for ($xx=0; $xx<$scale; $xx++) {
                        IntermodalMapService::pngSetPixel($rows, $w, $h, $x0 + $col*$scale + $xx, $y0 + $rowIdx*$scale + $yy, $rgb);
                    }
                }
            }
        }
    }
    
    public static function pngEncode(int $w, int $h, array $rows): string {
        $raw = '';
        for ($y=0; $y<$h; $y++) { $raw .= "\0" . ($rows[$y] ?? str_repeat("\xff\xff\xff", $w)); }
        $chunk = static function(string $type, string $data): string {
            $crc = crc32($type.$data);
            if ($crc < 0) { $crc += 4294967296; }
            return pack('N', strlen($data)) . $type . $data . pack('N', $crc);
        };
        return "\x89PNG\r\n\x1a\n"
            . $chunk('IHDR', pack('NNCCCCC', $w, $h, 8, 2, 0, 0, 0))
            . $chunk('IDAT', gzcompress($raw, 6))
            . $chunk('IEND', '');
    }
    
    public static function pdfMapPngPath(array $rawData): ?string {
        $points = IntermodalMapService::mapPoints($rawData);
        $valid = array_values(array_filter($points, static fn($p) => !empty($p['has_coords'])));
        if (count($valid) < 2) { return null; }
        $hashPayload = [];
        foreach ($points as $p) {
            $hashPayload[] = [(int)($p['idx'] ?? 0), (string)($p['lat'] ?? ''), (string)($p['lng'] ?? ''), (string)($p['mode_after'] ?? '')];
        }
        $hash = substr(sha1(json_encode($hashPayload, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)), 0, 24);
        $dir = IntermodalMapService::pdfMapStorageRoot();
        if (!is_dir($dir) || !is_writable($dir)) { return null; }
        $file = $dir . '/intermodal-map-' . $hash . '.png';
        if (is_file($file) && filesize($file) > 1000) { return $file; }
    
        $w = 1100; $h = 590; $pad = 80;
        $bg = IntermodalMapService::pngRgb('#f5f7fa');
        $grid = IntermodalMapService::pngRgb('#e1e6ee');
        $road = IntermodalMapService::pngRgb('#82BC21');
        $rail = IntermodalMapService::pngRgb('#111429');
        $white = IntermodalMapService::pngRgb('#ffffff');
        $rows = array_fill(0, $h, str_repeat(chr($bg[0]).chr($bg[1]).chr($bg[2]), $w));
    
        for ($gx=90; $gx<$w; $gx+=95) { IntermodalMapService::pngLine($rows, $w, $h, $gx, 48, $gx, $h-88, $grid, 1, false); }
        for ($gy=78; $gy<$h-90; $gy+=82) { IntermodalMapService::pngLine($rows, $w, $h, 50, $gy, $w-50, $gy, $grid, 1, false); }
    
        $lats = array_map(static fn($p) => (float)$p['lat'], $valid);
        $lngs = array_map(static fn($p) => (float)$p['lng'], $valid);
        $minLat = min($lats); $maxLat = max($lats); $minLon = min($lngs); $maxLon = max($lngs);
        $latSpan = max(0.2, $maxLat - $minLat); $lonSpan = max(0.2, $maxLon - $minLon);
        $minLat -= $latSpan * 0.18; $maxLat += $latSpan * 0.18; $minLon -= $lonSpan * 0.18; $maxLon += $lonSpan * 0.18;
        $project = static function(float $lat, float $lon) use ($w,$h,$pad,$minLon,$maxLon,$minLat,$maxLat): array {
            $x = $pad + (($lon - $minLon) / max(0.1, ($maxLon - $minLon))) * ($w - 2*$pad);
            $y = $pad + (($maxLat - $lat) / max(0.1, ($maxLat - $minLat))) * ($h - 2*$pad - 40);
            return [max($pad, min($w-$pad, $x)), max($pad, min($h-$pad-40, $y))];
        };
        foreach ($points as &$p) {
            if (!empty($p['has_coords'])) { [$p['x'],$p['y']] = $project((float)$p['lat'], (float)$p['lng']); }
        }
        unset($p);
        for ($i=0; $i<count($points)-1; $i++) {
            $a = $points[$i]; $b = $points[$i+1];
            if (empty($a['has_coords']) || empty($b['has_coords'])) { continue; }
            $isRail = ((string)($a['mode_after'] ?? '') === 'rail');
            IntermodalMapService::pngLine($rows, $w, $h, (float)$a['x'], (float)$a['y'], (float)$b['x'], (float)$b['y'], $isRail ? $rail : $road, $isRail ? 8 : 9, $isRail);
        }
        foreach ($points as $p) {
            if (empty($p['has_coords'])) { continue; }
            $x = (float)$p['x']; $y = (float)$p['y'];
            IntermodalMapService::pngDisc($rows, $w, $h, $x, $y, 24, $white);
            IntermodalMapService::pngDisc($rows, $w, $h, $x, $y, 19, $rail);
            IntermodalMapService::pngDrawDigit($rows, $w, $h, (int)$p['idx'], (int)round($x), (int)round($y), $white);
        }
        // Legendenlinien unten; die Textlegende wird darunter als HTML gerendert.
        IntermodalMapService::pngLine($rows, $w, $h, 62, $h-48, 132, $h-48, $road, 8, false);
        IntermodalMapService::pngLine($rows, $w, $h, 205, $h-48, 275, $h-48, $rail, 8, true);
    
        $png = IntermodalMapService::pngEncode($w, $h, $rows);
        if (@file_put_contents($file, $png) === false) { return null; }
        return $file;
    }
    
    
    public static function pdfMapPngBinary(array $rawData, ?array $countryOptions = null): ?string {
        $points = IntermodalMapService::mapPoints($rawData, $countryOptions);
        if (!$points) { return null; }
    
        $w = 1100; $h = 520; $pad = 78;
        $bg = IntermodalMapService::pngRgb('#f5f7fa');
        $grid = IntermodalMapService::pngRgb('#e1e6ee');
        $road = IntermodalMapService::pngRgb('#82BC21');
        $rail = IntermodalMapService::pngRgb('#111429');
        $white = IntermodalMapService::pngRgb('#ffffff');
        $muted = IntermodalMapService::pngRgb('#c9d1dc');
        $rows = array_fill(0, $h, str_repeat(chr($bg[0]).chr($bg[1]).chr($bg[2]), $w));
    
        // Heller Kartenhintergrund. Absichtlich ohne externe Tiles, damit mPDF kein
        // JavaScript/HTTP/Leaflet benötigt und die PDF-Ausgabe reproduzierbar bleibt.
        for ($gx=90; $gx<$w; $gx+=95) { IntermodalMapService::pngLine($rows, $w, $h, $gx, 44, $gx, $h-78, $grid, 1, false); }
        for ($gy=72; $gy<$h-76; $gy+=74) { IntermodalMapService::pngLine($rows, $w, $h, 50, $gy, $w-50, $gy, $grid, 1, false); }
    
        $valid = array_values(array_filter($points, static fn($p) => !empty($p['has_coords'])));
        if (count($valid) >= 2) {
            $lats = array_map(static fn($p) => (float)$p['lat'], $valid);
            $lngs = array_map(static fn($p) => (float)$p['lng'], $valid);
            foreach($points as $point)foreach($point['rail_coords']??[] as $coord){
                if(is_array($coord)&&isset($coord[0],$coord[1])&&is_numeric($coord[0])&&is_numeric($coord[1])){$lats[]=(float)$coord[0];$lngs[]=(float)$coord[1];}
            }
            $minLat = min($lats); $maxLat = max($lats); $minLon = min($lngs); $maxLon = max($lngs);
            $latSpan = max(0.2, $maxLat - $minLat); $lonSpan = max(0.2, $maxLon - $minLon);
            $minLat -= $latSpan * 0.18; $maxLat += $latSpan * 0.18; $minLon -= $lonSpan * 0.18; $maxLon += $lonSpan * 0.18;
            $project = static function(float $lat, float $lon) use ($w,$h,$pad,$minLon,$maxLon,$minLat,$maxLat): array {
                $x = $pad + (($lon - $minLon) / max(0.1, ($maxLon - $minLon))) * ($w - 2*$pad);
                $y = $pad + (($maxLat - $lat) / max(0.1, ($maxLat - $minLat))) * ($h - 2*$pad - 34);
                return [max($pad, min($w-$pad, $x)), max($pad, min($h-$pad-34, $y))];
            };
            foreach ($points as &$p) {
                if (!empty($p['has_coords'])) { [$p['x'],$p['y']] = $project((float)$p['lat'], (float)$p['lng']); }
                $p['rail_route_px']=[];
                foreach($p['rail_coords']??[] as $coord)if(is_array($coord)&&isset($coord[0],$coord[1])&&is_numeric($coord[0])&&is_numeric($coord[1]))$p['rail_route_px'][]=$project((float)$coord[0],(float)$coord[1]);
            }
            unset($p);
        }
    
        // Wenn Koordinaten fehlen oder nur ein Punkt geokodiert ist, wird trotzdem eine
        // PDF-sichere schematische Karte erzeugt. Damit verschwindet der Baustein im PDF
        // nie vollständig; der Nutzer sieht die intermodale Reihenfolge sofort.
        $schematic = count($valid) < 2;
        $schematicPositions = [
            1 => [118, 350],
            2 => [382, 230],
            3 => [710, 230],
            4 => [982, 350],
        ];
        foreach ($points as &$p) {
            $idx = (int)($p['idx'] ?? 0);
            if (empty($p['x']) || empty($p['y'])) {
                [$p['x'],$p['y']] = $schematicPositions[$idx] ?? [120 + max(0, $idx-1)*250, 310];
            }
        }
        unset($p);
    
        for ($i=0; $i<count($points)-1; $i++) {
            $a = $points[$i]; $b = $points[$i+1];
            $isRail = ((string)($a['mode_after'] ?? '') === 'rail');
            // Bei echten Koordinaten werden Segmente mit fehlendem Punkt schematisch ergänzt,
            // statt den gesamten Kartenandruck zu verhindern.
            $color = (!$schematic && (empty($a['has_coords']) || empty($b['has_coords']))) ? $muted : ($isRail ? $rail : $road);
            $route=$isRail?($a['rail_route_px']??[]):[];
            if(count($route)>=2){
                for($r=0;$r<count($route)-1;$r++)IntermodalMapService::pngLine($rows,$w,$h,(float)$route[$r][0],(float)$route[$r][1],(float)$route[$r+1][0],(float)$route[$r+1][1],$color,8,true);
            }else IntermodalMapService::pngLine($rows, $w, $h, (float)$a['x'], (float)$a['y'], (float)$b['x'], (float)$b['y'], $color, $isRail ? 8 : 9, $isRail);
        }
        foreach ($points as $p) {
            $x = (float)$p['x']; $y = (float)$p['y'];
            IntermodalMapService::pngDisc($rows, $w, $h, $x, $y, 24, $white);
            IntermodalMapService::pngDisc($rows, $w, $h, $x, $y, 19, $rail);
            IntermodalMapService::pngDrawDigit($rows, $w, $h, (int)$p['idx'], (int)round($x), (int)round($y), $white);
        }
        // Legendenlinien unten; Textlegende kommt in HTML darunter.
        IntermodalMapService::pngLine($rows, $w, $h, 62, $h-38, 132, $h-38, $road, 8, false);
        IntermodalMapService::pngLine($rows, $w, $h, 205, $h-38, 275, $h-38, $rail, 8, true);
    
        return IntermodalMapService::pngEncode($w, $h, $rows);
    }
    
    public static function pdfMapDataUri(array $rawData): ?string {
        $png = IntermodalMapService::pdfMapPngBinary($rawData);
        if ($png === null || strlen($png) < 500) { return null; }
        return 'data:image/png;base64,' . base64_encode($png);
    }
    
    public static function webMercatorPixel(float $lat, float $lon, int $zoom): array {
        $lat = max(-85.05112878, min(85.05112878, $lat));
        $n = 2 ** $zoom;
        $x = ($lon + 180.0) / 360.0 * $n * 256.0;
        $latRad = deg2rad($lat);
        $y = (1.0 - log(tan($latRad) + 1.0 / cos($latRad)) / M_PI) / 2.0 * $n * 256.0;
        return [$x, $y];
    }
    
    public static function osmTileCacheDir(): string {
        $dir = IntermodalMapService::pdfMapStorageRoot() . '/tiles';
        if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
        return $dir;
    }
    
    public static function osmTileCachePath(int $z, int $x, int $y): string {
        return IntermodalMapService::osmTileCacheDir() . "/{$z}_{$x}_{$y}.png";
    }
    
    public static function osmTileUrlFor(int $z, int $x, int $y): string {
        $tpl = IntermodalRoutingService::osmTileUrl();
        $subs = ['a', 'b', 'c'];
        $s = $subs[($x + $y) % count($subs)];
        return str_replace(['{z}', '{x}', '{y}', '{s}'], [(string)$z, (string)$x, (string)$y, $s], $tpl);
    }
    
    // Kacheln werden parallel per curl_multi geladen und dauerhaft auf der Platte
    // zwischengespeichert, damit ein einzelner PDF-Export nicht an einem langsamen
    // oder nicht erreichbaren Kachelserver hängen bleibt und wiederholte Exporte
    // derselben Region keine erneuten externen Requests auslösen.
    public static function osmFetchTiles(array $tiles): array {
        $result = [];
        $need = [];
        foreach ($tiles as $t) {
            [$z, $x, $y] = $t;
            $key = "{$z}_{$x}_{$y}";
            $path = IntermodalMapService::osmTileCachePath($z, $x, $y);
            if (is_file($path) && filesize($path) > 200) {
                $result[$key] = file_get_contents($path);
            } else {
                $need[$key] = [$z, $x, $y];
            }
        }
        if (!$need || !function_exists('curl_multi_init')) {
            foreach ($need as $key => $t) { $result[$key] = $result[$key] ?? null; }
            return $result;
        }
        $mh = curl_multi_init();
        $handles = [];
        foreach ($need as $key => $t) {
            [$z, $x, $y] = $t;
            $ch = curl_init(IntermodalMapService::osmTileUrlFor($z, $x, $y));
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_TIMEOUT => 6,
                CURLOPT_HTTPHEADER => ['Accept: image/png'],
                CURLOPT_USERAGENT => 'WenzelOfferIntermodal/1.1 (weconnect.wenzel-logistics.com)',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$key] = $ch;
        }
        $running = null;
        do {
            $status = curl_multi_exec($mh, $running);
            if ($running) { curl_multi_select($mh, 1.0); }
        } while ($running && $status === CURLM_OK);
        foreach ($handles as $key => $ch) {
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $body = curl_multi_getcontent($ch);
            if ($code === 200 && is_string($body) && strlen($body) > 200) {
                $result[$key] = $body;
                [$z, $x, $y] = $need[$key];
                @file_put_contents(IntermodalMapService::osmTileCachePath($z, $x, $y), $body);
            } else {
                $result[$key] = null;
            }
            curl_multi_remove_handle($mh, $ch);
        }
        curl_multi_close($mh);
        return $result;
    }
    
    // Baut eine echte OpenStreetMap-Rasterkarte (zusammengesetzte Kacheln) mit
    // Route/Markern für den PDF-Export. Liefert null, wenn GD/cURL fehlen, keine
    // Koordinaten vorhanden sind oder keine einzige Kachel geladen werden konnte -
    // der Aufrufer fällt dann auf die schematische Karte zurück.
    // Berechnet Zoomstufe, Bildausschnitt und die Pixelposition jeder Station im
    // Kartenausschnitt. Dieser Plan ist die gemeinsame Grundlage für das gekachelte
    // Rasterbild (Untergrund) und das SVG-Overlay (Route/Marker), damit beide exakt
    // deckungsgleich sind.
    // Cacht das Ergebnis von IntermodalRoutingService::roadRoute() auf der Platte (auch
    // Fehlschläge kurzzeitig), damit ein PDF-Export nicht bei jedem Aufruf erneut
    // den öffentlichen OSRM-Demoserver kontaktiert.
    public static function pdfRoadRouteCachePath(float $fromLat, float $fromLng, float $toLat, float $toLng): string {
        $dir = IntermodalMapService::pdfMapStorageRoot() . '/routes';
        if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
        $key = sha1(sprintf('%.5F,%.5F-%.5F,%.5F', $fromLat, $fromLng, $toLat, $toLng));
        return $dir . '/' . $key . '.json';
    }
    
    public static function pdfRoadRouteGeometry(float $fromLat, float $fromLng, float $toLat, float $toLng): array {
        $path = IntermodalMapService::pdfRoadRouteCachePath($fromLat, $fromLng, $toLat, $toLng);
        if (is_file($path)) {
            $cached = json_decode((string)file_get_contents($path), true);
            if (is_array($cached) && array_key_exists('coords', $cached)) {
                $fresh = !empty($cached['coords']) || ((int)($cached['ts'] ?? 0) > (time() - 3600));
                if ($fresh) { return $cached['coords']; }
            }
        }
        $res = IntermodalRoutingService::roadRoute($fromLat, $fromLng, $toLat, $toLng);
        $coords = (!empty($res['ok']) && !empty($res['coords'])) ? $res['coords'] : [];
        @file_put_contents($path, json_encode(['ts' => time(), 'coords' => $coords], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $coords;
    }
    
    public static function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
        return $r * 2 * atan2(sqrt($a), sqrt(max(0.0, 1 - $a)));
    }
    
    // Fragt Schienenwege (railway=rail) aus der öffentlichen Overpass-API ab,
    // begrenzt auf ein Polygon (statt eines achsparallelen Bounding Box). "out geom"
    // liefert die Koordinaten jedes Way sofort mit, ohne separate Node-Auflösung.
    // Overpass ist ein geteilter, nicht für Routing-Lasten gedachter Dienst - daher
    // strikte Timeouts und Größenlimits; bei jedem Fehler liefert die Funktion
    // einfach ein leeres Ergebnis.
    // Wird auf true gesetzt, wenn eine Overpass-Abfrage nicht mit HTTP 200
    // beantwortet wurde (Timeout, 429 Ratenbegrenzung, 5xx Überlastung). Der
    // Aufrufer kann so „Dienst nicht erreichbar" von „keine Strecke in den Daten"
    // unterscheiden. pdfRailRoutePath() setzt das Flag pro Lauf zurück.
    public static bool $overpassUnreachable = false;

    public static function overpassUrl(): string {
        $url = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'intermodal_overpass_url', 'https://overpass-api.de/api/interpreter'));
        return $url !== '' ? $url : 'https://overpass-api.de/api/interpreter';
    }

    public static function pdfRailOverpassFetch(array $polygonLatLon, bool $mainOnly, int $timeoutMs = 4000, array $terminals = []): array {
        if (!function_exists('curl_init') || $timeoutMs < 100) { return []; }
        $parts = [];
        foreach ($polygonLatLon as [$lat, $lon]) { $parts[] = sprintf('%.6F %.6F', $lat, $lon); }
        $poly = implode(' ', $parts);
        // Main lines keep the corridor small, while local terminal tracks are
        // fetched in the same request. A terminal's loading track is often tagged
        // service=spur/yard and must remain connected to the through route.
        $filter='["railway"="rail"]';
        $selectors=['way'.$filter.($mainOnly?'["usage"="main"]':'').'(poly:"'.$poly.'");'];
        if ($mainOnly) {
            foreach ($terminals as [$lat,$lng]) {
                $selectors[]='way'.$filter.'(around:'.(int)(IntermodalRailGeometry::MAX_TERMINAL_OFFSET_KM*1000).','.sprintf('%.6F,%.6F',$lat,$lng).');';
            }
        }
        // Overpass defaults to a 512 MiB resource declaration. Our bounded rail
        // queries need much less; a 64 MiB declaration avoids requesting scarce
        // server capacity unnecessarily (resource rejection can return HTTP 504).
        $query='[out:json][timeout:'.max(1,(int)ceil($timeoutMs/1000)).'][maxsize:67108864];('.implode('',$selectors).');out geom;';
        // One request only; callers share a deadline including fallbacks.
        $remainingMemory=self::remainingMemoryBytes();
        $maxBodyBytes=$remainingMemory===null ? 8*1024*1024 : min(8*1024*1024,max(0,(int)(($remainingMemory-16*1024*1024)/32)));
        if ($maxBodyBytes<1024) { return []; }
        $ch = curl_init(self::overpassUrl());
        $body='';
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_WRITEFUNCTION => static function($handle,string $chunk) use (&$body,$maxBodyBytes): int {
                if (strlen($body)+strlen($chunk)>$maxBodyBytes) { return 0; }
                $body.=$chunk;return strlen($chunk);
            },
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query(['data' => $query]),
            CURLOPT_CONNECTTIMEOUT_MS => min(1500, $timeoutMs),
            CURLOPT_TIMEOUT_MS => $timeoutMs,
            CURLOPT_USERAGENT => 'WenzelOfferIntermodal/1.1 (weconnect.wenzel-logistics.com)',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $success = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($success !== false && $status === 200) {
            $json = json_decode($body, true);
            if (is_array($json) && !empty($json['remark'])) {
                // Resource exhaustion can also arrive as HTTP 200 with partial
                // elements. Do not mistake an interrupted query for a full net.
                self::$overpassUnreachable = true;
                return [];
            }
            if (is_array($json) && is_array($json['elements'] ?? null)) { return $json['elements']; }
        }
        // Timeout, 429 (Ratenbegrenzung) oder 5xx (Überlastung): der Dienst hat
        // nicht geantwortet - das ist keine Aussage über die Schienendaten.
        if ($status !== 200) { self::$overpassUnreachable = true; }
        return [];
    }
    
    // Schmaler Korridor (statt eines achsparallelen Bounding Box) entlang der
    // Luftlinie zwischen zwei Punkten, als Polygon in lat/lon. Für lange,
    // diagonale Bahnstrecken bleibt die abgefragte Fläche dadurch proportional zur
    // Streckenlänge statt quadratisch zu wachsen - entscheidend, damit auch
    // mehrere hundert Kilometer lange Schienenverbindungen noch eine handhabbare
    // Overpass-Antwortgröße ergeben.
    public static function pdfRailCorridorPolygon(float $fromLat, float $fromLng, float $toLat, float $toLng, float $halfWidthKm, float $extendKm): array {
        $latMid = ($fromLat + $toLat) / 2;
        $kmPerDegLat = 111.0;
        $kmPerDegLon = 111.0 * max(0.2, cos(deg2rad($latMid)));
    
        $dx = ($toLng - $fromLng) * $kmPerDegLon;
        $dy = ($toLat - $fromLat) * $kmPerDegLat;
        $len = max(0.001, sqrt($dx * $dx + $dy * $dy));
        $ux = $dx / $len; $uy = $dy / $len;
        $px = -$uy; $py = $ux;
    
        $corners = [
            [-$ux * $extendKm + $px * $halfWidthKm, -$uy * $extendKm + $py * $halfWidthKm],
            [-$ux * $extendKm - $px * $halfWidthKm, -$uy * $extendKm - $py * $halfWidthKm],
            [$dx + $ux * $extendKm - $px * $halfWidthKm, $dy + $uy * $extendKm - $py * $halfWidthKm],
            [$dx + $ux * $extendKm + $px * $halfWidthKm, $dy + $uy * $extendKm + $py * $halfWidthKm],
        ];
        $polygon = [];
        foreach ($corners as [$cx, $cy]) {
            $polygon[] = [$fromLat + $cy / $kmPerDegLat, $fromLng + $cx / $kmPerDegLon];
        }
        return $polygon;
    }
    
    // Baut aus den Overpass-Way-Geometrien einen Graphen und sucht per Dijkstra den
    // kürzesten Pfad entlang des tatsächlichen Schienennetzes. Rein defensiv: jede
    // Größen-/Zeitüberschreitung bricht mit leerem Ergebnis ab, der Aufrufer fällt
    // dann keinen Vorschlag, statt fehlende Schienenverbindungen zu erfinden.
    public static function pdfRailGraphShortestPath(array $elements, float $fromLat, float $fromLng, float $toLat, float $toLng, array $caps = []): array {
        $maxElements = (int)($caps['max_elements'] ?? 20000);
        $maxNodes = (int)($caps['max_nodes'] ?? 30000);
        $remainingMemory=self::remainingMemoryBytes();
        if ($remainingMemory!==null) { $maxNodes=min($maxNodes,max(0,(int)(($remainingMemory-16*1024*1024)/4096))); }
        $maxIterations = (int)($caps['max_iterations'] ?? 200000);
        $snapKm = min(IntermodalRailGeometry::MAX_TERMINAL_OFFSET_KM, max(0.1, (float)($caps['snap_km'] ?? IntermodalRailGeometry::MAX_TERMINAL_OFFSET_KM)));
        $clock = $caps['clock'] ?? static fn(): float => hrtime(true) / 1e9;
        $deadline = (float)($caps['deadline'] ?? ($clock() + 3.0));
        $expired = static fn(): bool => $clock() >= $deadline || (self::remainingMemoryBytes() ?? PHP_INT_MAX)<8*1024*1024;
        if (!$elements || count($elements) > $maxElements || $expired()) { return []; }
        foreach ([[$fromLat,$fromLng],[$toLat,$toLng]] as [$lat,$lng]) {
            if (!is_finite($lat) || !is_finite($lng) || abs($lat)>90 || abs($lng)>180) { return []; }
        }

        $nodeCoord=[];$edges=[];$parents=[];$work=0;
        $root = static function(string $node) use (&$parents): string {
            while ($parents[$node] !== $node) {
                $parents[$node]=$parents[$parents[$node]];$node=$parents[$node];
            }
            return $node;
        };
        foreach ($elements as $elementIndex=>$el) {
            if (($el['type'] ?? '') !== 'way' || !is_array($el['geometry'] ?? null)) { continue; }
            $tags=$el['tags'] ?? [];
            if (isset($tags['railway']) && $tags['railway']!=='rail') { continue; }
            $penalty=in_array($tags['service'] ?? '',['yard','siding','spur'],true) || in_array($tags['usage'] ?? '',['industrial','military','test'],true) ? 25.0 : 1.0;
            $previous=null;
            foreach ($el['geometry'] as $index=>$point) {
                if ((++$work % 128)===0 && $expired()) { return []; }
                if (!isset($point['lat'],$point['lon']) || !is_numeric($point['lat']) || !is_numeric($point['lon']) || !is_finite((float)$point['lat']) || !is_finite((float)$point['lon']) || abs((float)$point['lat'])>90 || abs((float)$point['lon'])>180) { $previous=null;continue; }
                $lat=round((float)$point['lat'],6);$lng=round((float)$point['lon'],6);
                // Only shared OSM nodes establish a junction, never a crossing's coordinates.
                $key=isset($el['nodes'][$index]) ? 'node:'.(string)$el['nodes'][$index] : 'way:'.$elementIndex.':point:'.$index;
                $nodeCoord[$key]=[$lat,$lng];$parents[$key] ??= $key;
                if ($previous!==null && $previous!==$key) {
                    $km=self::haversineKm($nodeCoord[$previous][0],$nodeCoord[$previous][1],$lat,$lng);
                    $edgeKey=strcmp($previous,$key)<0 ? $previous.'|'.$key : $key.'|'.$previous;
                    if (!isset($edges[$edgeKey]) || $km*$penalty<$edges[$edgeKey]['weight']) {
                        $edges[$edgeKey]=['a'=>$previous,'b'=>$key,'km'=>$km,'weight'=>$km*$penalty];
                    }
                    $parents[$root($key)]=$root($previous);
                }
                $previous=$key;
                if (count($nodeCoord)>$maxNodes || count($edges)>$maxNodes*6) { return []; }
            }
        }
        if (!$edges || $expired()) { return []; }

        $adj=[];$candidates=[[],[]];$nearest=[INF,INF];
        foreach ($edges as $edgeKey=>$edge) {
            if ((++$work % 128)===0 && $expired()) { return []; }
            $a=$edge['a'];$b=$edge['b'];
            $adj[$a][]=[$b,$edge['weight']];$adj[$b][]=[$a,$edge['weight']];
            $component=$root($a);
            foreach ([[$fromLat,$fromLng],[$toLat,$toLng]] as $side=>[$lat,$lng]) {
                $projection=self::projectPointOntoPolyline($lat,$lng,[$nodeCoord[$a],$nodeCoord[$b]]);
                if ($projection!==null && $projection['distanceKm']<=$snapKm) {
                    $candidates[$side][$component][]=$projection+['edge'=>$edgeKey];
                    $nearest[$side]=min($nearest[$side],$projection['distanceKm']);
                }
            }
        }
        // A nearby disconnected siding must not crowd the connected main line out
        // of the candidate list. Only components reachable at both terminals qualify.
        $components=[];
        foreach ($candidates[0] as $component=>$fromCandidates) {
            if (!isset($candidates[1][$component])) { continue; }
            foreach ([0,1] as $side) {
                // Nearby parallel tracks are alternatives; a distant component
                // must not shorten the route by skipping an on-track terminal.
                $limit=min($snapKm,$nearest[$side]+0.5);
                $candidates[$side][$component]=array_values(array_filter($candidates[$side][$component],static fn(array $candidate): bool => $candidate['distanceKm']<=$limit));
                usort($candidates[$side][$component],static fn(array $a,array $b): int => $a['distanceKm']<=>$b['distanceKm']);
                $candidates[$side][$component]=array_slice($candidates[$side][$component],0,8);
            }
            if (!$candidates[0][$component] || !$candidates[1][$component]) { continue; }
            $components[$component]=$candidates[0][$component][0]['distanceKm']+$candidates[1][$component][0]['distanceKm'];
        }
        if (!$components || $expired()) { return []; }
        asort($components,SORT_NUMERIC);$components=array_slice($components,0,4,true);
        $endsBySide=[[],[]];$edgeSnaps=[];
        foreach ($components as $component=>$score) {
            foreach ([0,1] as $side) {
                foreach ($candidates[$side][$component] as $candidate) {
                    $edge=$edges[$candidate['edge']];$t=$candidate['position'];
                    $key=$t<=0 ? $edge['a'] : ($t>=1 ? $edge['b'] : 'snap:'.$candidate['edge'].':'.sprintf('%.8F',$t));
                    $nodeCoord[$key]=$candidate['point'];
                    $endsBySide[$side][$key]=min($endsBySide[$side][$key] ?? INF,$candidate['distanceKm']);
                    if ($key===$edge['a'] || $key===$edge['b']) { continue; }
                    // Virtual points divide an existing edge. They do not connect
                    // unrelated tracks or draw a line from an off-track terminal.
                    foreach ([[$edge['a'],$t],[$edge['b'],1-$t]] as [$neighbor,$fraction]) {
                        $weight=$fraction*$edge['weight'];$adj[$key][]=[$neighbor,$weight];$adj[$neighbor][]=[$key,$weight];
                    }
                    foreach ($edgeSnaps[$candidate['edge']] ?? [] as $other=>$otherT) {
                        $weight=abs($otherT-$t)*$edge['weight'];$adj[$key][]=[$other,$weight];$adj[$other][]=[$key,$weight];
                    }
                    $edgeSnaps[$candidate['edge']][$key]=$t;
                }
            }
        }
        [$starts,$ends]=$endsBySide;
        $dist=[];$prev=[];$visited=[];$queue=new SplPriorityQueue();
        foreach ($starts as $key=>$offset) { $dist[$key]=$offset*10;$queue->insert($key,-$dist[$key]); }
        $bestEnd=null;$bestScore=INF;$iterations=0;
        while (!$queue->isEmpty()) {
            if ((++$iterations % 128)===0 && $expired()) { return []; }
            if ($iterations>$maxIterations) { return []; }
            $u=$queue->extract();
            if (isset($visited[$u])) { continue; }
            $visited[$u]=true;
            if ($dist[$u]>=$bestScore) { break; }
            if (isset($ends[$u]) && isset($prev[$u])) {
                $score=$dist[$u]+10*$ends[$u];
                if ($score<$bestScore) { $bestScore=$score;$bestEnd=$u; }
            }
            foreach ($adj[$u] ?? [] as [$v,$weight]) {
                if (isset($visited[$v])) { continue; }
                $next=$dist[$u]+$weight;
                if (!isset($dist[$v]) || $next<$dist[$v]) {
                    $dist[$v]=$next;$prev[$v]=$u;$queue->insert($v,-$next);
                }
            }
        }
        if ($bestEnd===null || $expired()) { return []; }
        $path=[];$current=$bestEnd;
        while (true) {
            $path[]=$nodeCoord[$current];
            if (!isset($prev[$current])) { break; }
            $current=$prev[$current];
        }
        return array_reverse($path);
    }

    // Zweistufige Suche: zuerst ein breiter Korridor beschränkt auf "usage=main"
    // (klein genug, um auch über 100+ km in dicht befahrenen Regionen noch eine
    // handhabbare Overpass-Antwort zu bleiben, aber großzügig genug, um Umwege der
    // echten Strecke von der Luftlinie zu verkraften). Findet Stufe 1 wegen
    // lückenhaftem "usage"-Tagging keine Verbindung, folgt ein zweiter Versuch mit
    // einem schmaleren Korridor ohne dieses Tag. Beide Stufen sind reine
    // Vorschlagsermittlung: schlägt auch Stufe 2 fehl, gibt es keinen Verlauf.
    // $budget hebt für die bewusste Admin-Vorschlagssuche die sonst engen Grenzen
    // an (Gesamtzeit, Luftlinien-Obergrenze, erstes Overpass-Zeitfenster,
    // Korridorbreite und Graph-Caps). Ohne $budget bleibt das für die PDF-Erzeugung
    // getunte, kurze Standardverhalten unverändert.
    public static function pdfRailRoutePath(float $fromLat, float $fromLng, float $toLat, float $toLng, ?callable $fetch = null, ?callable $clock = null, array $budget = []): array {
        foreach ([[$fromLat,$fromLng],[$toLat,$toLng]] as [$lat,$lng]) {
            if (!is_finite($lat) || !is_finite($lng) || abs($lat)>90 || abs($lng)>180) { return []; }
        }
        $fetch ??= static fn(array $polygon,bool $main,int $timeout): array => self::pdfRailOverpassFetch($polygon,$main,$timeout,[[$fromLat,$fromLng],[$toLat,$toLng]]);
        $clock ??= static fn(): float => hrtime(true) / 1e9;
        $totalSeconds = max(1.0, (float)($budget['total_seconds'] ?? 8.0));
        $maxDirectKm  = max(1.0, (float)($budget['max_direct_km'] ?? 700.0));
        $firstCallMs  = max(500, (int)($budget['first_call_ms'] ?? 4000));
        $widthFactor  = max(0.3, (float)($budget['width_factor'] ?? 1.0));
        $graphCaps    = is_array($budget['graph_caps'] ?? null) ? $budget['graph_caps'] : [];
        $graphCaps['snap_km']=min(IntermodalRailGeometry::MAX_TERMINAL_OFFSET_KM,max(0.1,(float)($graphCaps['snap_km'] ?? IntermodalRailGeometry::MAX_TERMINAL_OFFSET_KM)));
        self::$overpassUnreachable = false;
        $deadline = $clock() + $totalSeconds;
        $graphCaps['clock']=$clock;$graphCaps['deadline']=$deadline;
        // Jenseits der Luftlinien-Obergrenze würde selbst der schmalere Korridor
        // aus Stufe 2 durch dicht befahrene Regionen zu große Antworten liefern;
        // darüber wird kein automatischer Vorschlag geliefert.
        $directKm = IntermodalMapService::haversineKm($fromLat, $fromLng, $toLat, $toLng);
        if ($directKm > $maxDirectKm) { return []; }

        if ($directKm <= 30) { $wideHalfWidthKm = 20.0; $narrowHalfWidthKm = 10.0; }
        elseif ($directKm <= 100) { $wideHalfWidthKm = 25.0; $narrowHalfWidthKm = 6.0; }
        elseif ($directKm <= 300) { $wideHalfWidthKm = 20.0; $narrowHalfWidthKm = 4.0; }
        else { $wideHalfWidthKm = 12.0; $narrowHalfWidthKm = 3.0; }
        $wideHalfWidthKm *= $widthFactor; $narrowHalfWidthKm *= $widthFactor;
        // Verlängerung des Korridors über die Terminals hinaus - mindestens so weit
        // wie der Terminal-Suchradius, damit ein abseits liegender Gleisanschluss
        // noch in der Abfrage liegt.
        $extendKm = max(5.0, (float)($budget['extend_km'] ?? 5.0), (float)($graphCaps['snap_km'] ?? 0.0) + 2.0);

        $widePolygon = IntermodalMapService::pdfRailCorridorPolygon($fromLat, $fromLng, $toLat, $toLng, $wideHalfWidthKm, $extendKm);
        $wideElements = $fetch($widePolygon, true, min($firstCallMs, max(0, (int)(($deadline - $clock()) * 1000))));
        if ($clock()>=$deadline) { return []; }
        $path = IntermodalMapService::pdfRailGraphShortestPath($wideElements, $fromLat, $fromLng, $toLat, $toLng, $graphCaps);
        if ($path) { return $path; }

        $narrowPolygon = IntermodalMapService::pdfRailCorridorPolygon($fromLat, $fromLng, $toLat, $toLng, $narrowHalfWidthKm, $extendKm);
        $remainingMs = max(0, (int)(($deadline - $clock()) * 1000));
        if ($remainingMs < 100) { return []; }
        $narrowElements = $fetch($narrowPolygon, false, $remainingMs);
        if ($clock()>=$deadline) { return []; }
        return IntermodalMapService::pdfRailGraphShortestPath($narrowElements, $fromLat, $fromLng, $toLat, $toLng, $graphCaps);
    }
    
    public static function pdfRailRouteCachePath(float $fromLat, float $fromLng, float $toLat, float $toLng): string {
        $dir = IntermodalMapService::pdfMapStorageRoot() . '/rail-routes';
        if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
        $key = sha1('continuous-rail-v7|'.sprintf('%.5F,%.5F-%.5F,%.5F', $fromLat, $fromLng, $toLat, $toLng));
        return $dir . '/' . $key . '.json';
    }
    
    // Fest hinterlegte Streckengeometrie der bekannten, immer wieder genutzten
    // Bahnlinien (Duisburg-Wels, Poznań-Wien-Wels, Belgrad-Graz-Wels), einmalig
    // offline berechnet statt live per Overpass. Das macht die Kartendarstellung
    // für diese Strecken sofort und zuverlässig verfügbar, unabhängig von der
    // Erreichbarkeit/Größenbegrenzung der öffentlichen Overpass-API - die
    // eigentlichen Umschlagplätze/Bahnhöfe bleiben frei in den Einstellungen per
    // Geokoordinaten pflegbar; sie müssen nur (ungefähr) auf einer dieser Linien
    // liegen, siehe IntermodalMapService::pdfRailStaticRoute().
    public static function pdfRailStaticLines(): array {
        static $lines = null;
        if ($lines !== null) { return $lines; }
        $file = dirname(__DIR__, 2) . '/app/data/intermodal-rail-lines.json';
        $lines = [];
        if (is_file($file)) {
            $decoded = json_decode((string)file_get_contents($file), true);
            if (is_array($decoded)) { $lines = $decoded; }
        }
        return $lines;
    }
    
    // Nächstgelegener Punkt auf einem Streckenzug (Liste von [lat,lng]) zu einem
    // gegebenen Punkt. Rechnet in einer lokalen km-Projektion um den Zielpunkt -
    // für die hier relevanten Toleranzen (wenige km) ausreichend genau.
    // Rückgabe: Distanz in km + Position entlang der Linie als "Segmentindex + t"
    // (z.B. 4.3 = 30% zwischen Stützpunkt 4 und 5), damit sich zwei Positionen auf
    // derselben Linie eindeutig vergleichen und interpolieren lassen.
    public static function projectPointOntoPolyline(float $lat, float $lng, array $polyline): ?array {
        if (count($polyline) < 2) { return null; }
        $kmPerDegLat = 111.0;
        $kmPerDegLon = 111.0 * max(0.2, cos(deg2rad($lat)));
        $best = null;
        for ($i = 0; $i < count($polyline) - 1; $i++) {
            [$aLat, $aLng] = $polyline[$i];
            [$bLat, $bLng] = $polyline[$i + 1];
            $ax = ($aLng - $lng) * $kmPerDegLon; $ay = ($aLat - $lat) * $kmPerDegLat;
            $bx = ($bLng - $lng) * $kmPerDegLon; $by = ($bLat - $lat) * $kmPerDegLat;
            $dx = $bx - $ax; $dy = $by - $ay;
            $segLen2 = $dx * $dx + $dy * $dy;
            $t = $segLen2 > 1e-9 ? max(0.0, min(1.0, (-$ax * $dx - $ay * $dy) / $segLen2)) : 0.0;
            $px = $ax + $t * $dx; $py = $ay + $t * $dy;
            $distKm = sqrt($px * $px + $py * $py);
            if ($best === null || $distKm < $best['distanceKm']) {
                $best = ['distanceKm' => $distKm, 'position' => $i + $t, 'point' => [$aLat+($bLat-$aLat)*$t, $aLng+($bLng-$aLng)*$t]];
            }
        }
        return $best;
    }
    
    // Sucht unter den fest hinterlegten Linien diejenige, auf der beide
    // Endpunkte (annähernd) liegen, und schneidet den passenden Abschnitt heraus.
    // Liegt ein Bahnhof näher an der Linie Richtung Poznań statt Wien, wird
    // trotzdem korrekt nur das jeweils benötigte Teilstück verwendet - beliebige
    // Bahnhöfe entlang einer Linie funktionieren dadurch ohne Zusatzaufwand.
    // Schneidet aus einem Streckenzug den Abschnitt zwischen zwei Positionen
    // (Segmentindex + t, siehe projectPointOntoPolyline())
    // heraus, unabhängig davon, welche der beiden Positionen weiter vorne liegt.
    public static function pdfRailTrimPolyline(array $poly, float $posA, float $posB): array {
        if (abs($posA - $posB) < 1e-6) { return []; }
        $reverse = $posA > $posB;
        $posFrom = $reverse ? $posB : $posA;
        $posTo = $reverse ? $posA : $posB;
    
        $interpolate = static function (float $pos) use ($poly): array {
            $idx = max(0, min(count($poly) - 2, (int)floor($pos)));
            $t = $pos - $idx;
            [$aLat, $aLng] = $poly[$idx]; [$bLat, $bLng] = $poly[$idx + 1];
            return [$aLat + ($bLat - $aLat) * $t, $aLng + ($bLng - $aLng) * $t];
        };
    
        $sub = [$interpolate($posFrom)];
        for ($i = (int)ceil($posFrom); $i <= (int)floor($posTo); $i++) { $sub[] = $poly[$i]; }
        $sub[] = $interpolate($posTo);
    
        return $reverse ? array_reverse($sub) : $sub;
    }
    
    // Ermittelt für einen Punkt alle hinterlegten Linien, denen er nahe genug
    // innerhalb der erlaubten Terminaltoleranz liegt, samt Position darauf.
    public static function pdfRailMatchingLines(float $lat, float $lng): array {
        static $bounds = [];
        $matches = [];
        foreach (IntermodalMapService::pdfRailStaticLines() as $key => $line) {
            $poly = $line['path'] ?? [];
            if (count($poly) < 2) { continue; }
            $p = null;
            // Explicit terminal templates share an actual rail endpoint. Keep
            // that junction for the recorded terminal rather than trimming each
            // adjacent section to a different projection a few metres away.
            foreach (['from'=>0,'to'=>count($poly)-1] as $side=>$index) {
                $anchor=$line['terminal_positions'][$side] ?? null;
                if (!is_array($anchor) || count($anchor)!==2 || !is_numeric($anchor[0] ?? null) || !is_numeric($anchor[1] ?? null)) { continue; }
                if (self::haversineKm($lat,$lng,(float)$anchor[0],(float)$anchor[1])<=0.001) {
                    $p=['position'=>$index,'distanceKm'=>self::haversineKm($lat,$lng,...$poly[$index])];
                    break;
                }
            }
            if ($p === null) {
                // The immutable per-request catalog can contain many long
                // routes. Reject distant routes before projecting every edge.
                if (!isset($bounds[$key])) {
                    $minLat=$maxLat=(float)$poly[0][0];
                    $minLng=$maxLng=(float)$poly[0][1];
                    foreach ($poly as [$pointLat,$pointLng]) {
                        $minLat=min($minLat,$pointLat);$maxLat=max($maxLat,$pointLat);
                        $minLng=min($minLng,$pointLng);$maxLng=max($maxLng,$pointLng);
                    }
                    $bounds[$key]=[$minLat,$maxLat,$minLng,$maxLng];
                }
                [$minLat,$maxLat,$minLng,$maxLng]=$bounds[$key];
                // Slightly wider than the local projection's 111 km/degree,
                // so edge-of-tolerance matches are never filtered out early.
                $latMargin=IntermodalRailGeometry::MAX_TERMINAL_OFFSET_KM/110.0;
                $lngMargin=$latMargin/max(0.2,cos(deg2rad($lat)));
                if ($lat<$minLat-$latMargin || $lat>$maxLat+$latMargin || $lng<$minLng-$lngMargin || $lng>$maxLng+$lngMargin) { continue; }
                $p = IntermodalMapService::projectPointOntoPolyline($lat, $lng, $poly);
            }
            if ($p !== null && $p['distanceKm'] <= IntermodalRailGeometry::MAX_TERMINAL_OFFSET_KM) {
                $matches[$key] = ['position' => $p['position'], 'distanceKm' => $p['distanceKm'], 'poly' => $poly];
            }
        }
        return $matches;
    }
    
    // Sucht unter den fest hinterlegten Linien diejenige, auf der beide
    // Endpunkte (annähernd) liegen, und schneidet den passenden Abschnitt heraus.
    // Liegen beide Punkte auf unterschiedlichen Linien, werden die beiden Linien
    // über ihren gemeinsamen Endpunkt (Wels, jeweils letzter Stützpunkt jeder
    // Linie) verkettet - alle 3 Linien laufen dort zusammen, sodass z.B.
    // Duisburg (Linie 1) mit Graz (Linie 3) über Wels verbunden werden kann.
    public static function pdfRailStaticRoute(float $fromLat, float $fromLng, float $toLat, float $toLng): array {
        $fromMatches = IntermodalMapService::pdfRailMatchingLines($fromLat, $fromLng);
        $toMatches = IntermodalMapService::pdfRailMatchingLines($toLat, $toLng);
        if (!$fromMatches || !$toMatches) { return []; }
    
        // Bevorzugt: beide Punkte liegen auf derselben Linie -> direktes Trimmen.
        foreach ($fromMatches as $key => $fm) {
            if (isset($toMatches[$key])) {
                $sub = IntermodalMapService::pdfRailTrimPolyline($fm['poly'], $fm['position'], $toMatches[$key]['position']);
                if (IntermodalRailGeometry::complete($sub)) { return $sub; }
            }
        }
    
        // Unterschiedliche Linien: über den gemeinsamen Endpunkt (letzter
        // Stützpunkt jeder Linie) verketten. Bei mehreren Kandidaten wird die
        // Kombination mit der geringsten Gesamt-Anbindungsdistanz gewählt.
        $best = null;
        foreach ($fromMatches as $fromKey => $fm) {
            foreach ($toMatches as $toKey => $tm) {
                if ($fromKey === $toKey) { continue; }
                $score = $fm['distanceKm'] + $tm['distanceKm'];
                if ($best === null || $score < $best['score']) {
                    $best = ['score' => $score, 'fm' => $fm, 'tm' => $tm];
                }
            }
        }
        if ($best === null) { return []; }
        $fm = $best['fm']; $tm = $best['tm'];
        $hubPosFrom = count($fm['poly']) - 1;
        $hubPosTo = count($tm['poly']) - 1;
        $legA = IntermodalMapService::pdfRailTrimPolyline($fm['poly'], $fm['position'], $hubPosFrom);
        $legB = IntermodalMapService::pdfRailTrimPolyline($tm['poly'], $hubPosTo, $tm['position']);
        if (count($legA) < 2 || count($legB) < 2) { return []; }
        $lastA=$legA[count($legA)-1]; $firstB=$legB[0];
        if (self::haversineKm($lastA[0],$lastA[1],$firstB[0],$firstB[1])>0.25) { return []; }
        if ($lastA===$firstB) { array_pop($legA); }
        $joined=array_merge($legA,$legB);
        return IntermodalRailGeometry::complete($joined) ? $joined : [];
    }
    
    public static function pdfRailRouteGeometry(float $fromLat, float $fromLng, float $toLat, float $toLng): array {
        $static = IntermodalMapService::pdfRailStaticRoute($fromLat, $fromLng, $toLat, $toLng);
        if (IntermodalRailGeometry::complete($static)) { return $static; }
    
        $path = IntermodalMapService::pdfRailRouteCachePath($fromLat, $fromLng, $toLat, $toLng);
        if (is_file($path)) {
            $cached = json_decode((string)file_get_contents($path), true);
            if (is_array($cached) && array_key_exists('coords', $cached)) {
                $fresh = !empty($cached['coords']) || ((int)($cached['ts'] ?? 0) > (time() - 3600));
                if ($fresh && ($cached['coords'] === [] || (is_array($cached['coords']) && IntermodalRailGeometry::complete($cached['coords'])))) { return $cached['coords']; }
            }
        }
        // Admin proposals share a bounded time and memory budget. Existing PHP
        // limits remain unchanged; oversized graphs stop with an empty result.
        try {
            $coords = IntermodalMapService::pdfRailRoutePath($fromLat, $fromLng, $toLat, $toLng, null, null, [
                'total_seconds' => 10.0,
                'max_direct_km' => 1200.0,
                'first_call_ms' => 6500,
                'graph_caps'    => ['max_elements' => 40000, 'max_nodes' => 60000, 'max_iterations' => 500000, 'snap_km' => IntermodalRailGeometry::MAX_TERMINAL_OFFSET_KM],
            ]);
        } catch (Throwable $e) {
            error_log('offer intermodal rail route failed: ' . $e->getMessage());
            $coords = [];
        }
        if (!IntermodalRailGeometry::complete($coords)) { $coords=[]; }
        // Ein leeres Ergebnis wegen eines nicht erreichbaren Overpass-Dienstes darf
        // nicht als „keine Strecke" für eine Stunde gecacht werden.
        if ($coords !== [] || !self::$overpassUnreachable) {
            @file_put_contents($path, json_encode(['ts' => time(), 'coords' => $coords], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        return $coords;
    }
    
    public static function pdfRealMapPlan(array $rawData, int $w = 1100, int $h = 520, int $margin = 70): ?array {
        $points = IntermodalMapService::mapPoints($rawData);
        $valid = array_values(array_filter($points, static fn($p) => !empty($p['has_coords'])));
        if (!$valid) { return null; }
    
        // Für Straßensegmente die tatsächliche OSRM-Route und für Schienensegmente
        // den gespeicherten Gleisverlauf laden, damit die Karte dem echten
        // Verkehrsweg folgt statt einer Luftlinie zwischen den Stationen.
        for ($i = 0; $i < count($points) - 1; $i++) {
            if (empty($points[$i]['has_coords']) || empty($points[$i + 1]['has_coords'])) { continue; }
            $mode = (string)($points[$i]['mode_after'] ?? '');
            $fromLat = (float)$points[$i]['lat']; $fromLng = (float)$points[$i]['lng'];
            $toLat = (float)$points[$i + 1]['lat']; $toLng = (float)$points[$i + 1]['lng'];
            if ($mode === 'road') {
                $coords = IntermodalMapService::pdfRoadRouteGeometry($fromLat, $fromLng, $toLat, $toLng);
            } elseif ($mode === 'rail') {
                $coords = $points[$i]['rail_coords'] ?? [];
            } else {
                continue;
            }
            $points[$i]['segment_route'] = $coords;
        }
    
        $lats = array_map(static fn($p) => (float)$p['lat'], $valid);
        $lngs = array_map(static fn($p) => (float)$p['lng'], $valid);
        foreach ($points as $p) {
            foreach (($p['segment_route'] ?? []) as $rc) {
                $lats[] = (float)$rc[0];
                $lngs[] = (float)$rc[1];
            }
        }
        $minLat = min($lats); $maxLat = max($lats);
        $minLon = min($lngs); $maxLon = max($lngs);
        if ($maxLat - $minLat < 0.01) { $minLat -= 0.03; $maxLat += 0.03; }
        if ($maxLon - $minLon < 0.01) { $minLon -= 0.03; $maxLon += 0.03; }
        $centerLat = ($minLat + $maxLat) / 2;
        $centerLon = ($minLon + $maxLon) / 2;
    
        $zoom = 16;
        for (; $zoom >= 3; $zoom--) {
            [$nwX, $nwY] = IntermodalMapService::webMercatorPixel($maxLat, $minLon, $zoom);
            [$seX, $seY] = IntermodalMapService::webMercatorPixel($minLat, $maxLon, $zoom);
            if (abs($seX - $nwX) <= ($w - 2 * $margin) && abs($seY - $nwY) <= ($h - 2 * $margin)) { break; }
        }
        $zoom = max(3, min(17, $zoom));
    
        [$centerX, $centerY] = IntermodalMapService::webMercatorPixel($centerLat, $centerLon, $zoom);
        $originX = $centerX - $w / 2;
        $originY = $centerY - $h / 2;
    
        foreach ($points as &$p) {
            if (!empty($p['has_coords'])) {
                [$px, $py] = IntermodalMapService::webMercatorPixel((float)$p['lat'], (float)$p['lng'], $zoom);
                $p['x'] = $px - $originX;
                $p['y'] = $py - $originY;
            }
            if (!empty($p['segment_route'])) {
                $routePx = [];
                foreach ($p['segment_route'] as $rc) {
                    [$rx, $ry] = IntermodalMapService::webMercatorPixel((float)$rc[0], (float)$rc[1], $zoom);
                    $routePx[] = [$rx - $originX, $ry - $originY];
                }
                $p['segment_route_px'] = $routePx;
            }
        }
        unset($p);
    
        return ['w' => $w, 'h' => $h, 'zoom' => $zoom, 'originX' => $originX, 'originY' => $originY, 'points' => $points];
    }
    
    // Setzt ausschließlich die OSM-Kacheln zu einem Rasterbild zusammen (Untergrund).
    // Route und Marker werden bewusst NICHT hier eingebrannt, sondern als
    // SVG-Overlay darübergelegt, damit sie bei Zoom/Druck vektorscharf bleiben.
    public static function pdfRealMapTilesPngBinary(array $plan): ?string {
        if (!function_exists('imagecreatetruecolor') || !function_exists('curl_init')) { return null; }
        $w = (int)$plan['w']; $h = (int)$plan['h']; $zoom = (int)$plan['zoom'];
        $originX = (float)$plan['originX']; $originY = (float)$plan['originY'];
    
        $tileSize = 256;
        $n = 2 ** $zoom;
        $startTx = (int)floor($originX / $tileSize);
        $endTx = (int)floor(($originX + $w - 1) / $tileSize);
        $startTy = (int)floor($originY / $tileSize);
        $endTy = (int)floor(($originY + $h - 1) / $tileSize);
    
        $tileJobs = [];
        for ($tx = $startTx; $tx <= $endTx; $tx++) {
            for ($ty = $startTy; $ty <= $endTy; $ty++) {
                if ($ty < 0 || $ty >= $n) { continue; }
                $wrappedTx = (($tx % $n) + $n) % $n;
                $tileJobs[] = [$zoom, $wrappedTx, $ty, $tx, $ty];
            }
        }
        if (!$tileJobs) { return null; }
        $tiles = IntermodalMapService::osmFetchTiles(array_map(static fn($j) => [$j[0], $j[1], $j[2]], $tileJobs));
    
        $canvas = imagecreatetruecolor($w, $h);
        $bg = imagecolorallocate($canvas, 0xea, 0xed, 0xf2);
        imagefilledrectangle($canvas, 0, 0, $w, $h, $bg);
    
        $tileHit = 0;
        foreach ($tileJobs as [$z, $wtx, $wty, $origTx, $origTy]) {
            $bin = $tiles["{$z}_{$wtx}_{$wty}"] ?? null;
            if ($bin === null) { continue; }
            $tileImg = @imagecreatefromstring($bin);
            if ($tileImg === false) { continue; }
            $destX = (int)round($origTx * $tileSize - $originX);
            $destY = (int)round($origTy * $tileSize - $originY);
            imagecopy($canvas, $tileImg, $destX, $destY, 0, 0, $tileSize, $tileSize);
            imagedestroy($tileImg);
            $tileHit++;
        }
        if ($tileHit === 0) { imagedestroy($canvas); return null; }
    
        ob_start();
        imagepng($canvas, null, 6);
        $png = ob_get_clean();
        imagedestroy($canvas);
        return ($png !== false && $png !== '') ? $png : null;
    }
    
    // Baut EIN SVG-Dokument, das den Kachel-Untergrund (als eingebettetes <image>)
    // und Route/Marker (als Vektorpfade) in derselben Koordinatenbasis vereint.
    // mPDFs "position:absolute" bezieht sich immer auf die Seite, nicht auf ein
    // <div style="position:relative">, weshalb ein separat "darübergelegtes" SVG
    // bei mPDF nicht funktioniert (es landet im normalen Textfluss darunter).
    // Innerhalb eines einzigen SVG bleiben Bild und Vektor-Overlay dagegen
    // zwingend deckungsgleich, weil beide dieselbe viewBox nutzen.
    public static function pdfRealMapSvg(array $rawData): ?string {
        try {
            $plan = IntermodalMapService::pdfRealMapPlan($rawData);
            if ($plan === null) { return null; }
            $png = IntermodalMapService::pdfRealMapTilesPngBinary($plan);
        } catch (Throwable $e) {
            error_log('offer intermodal real map render failed: ' . $e->getMessage());
            return null;
        }
        if ($png === null || strlen($png) < 500) { return null; }
        $dir = sys_get_temp_dir() . '/wenzel_intermodal_pdf_maps';
        if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
        if (!is_dir($dir) || !is_writable($dir)) { return null; }
        $file = $dir . '/intermodal-osm-map-' . substr(sha1($png), 0, 24) . '.png';
        if (!is_file($file) || filesize($file) < 500) { @file_put_contents($file, $png); }
        if (!is_file($file) || filesize($file) < 500) { return null; }
    
        $w = (int)$plan['w']; $h = (int)$plan['h']; $points = $plan['points'];
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 '.$w.' '.$h.'" width="'.$w.'" height="'.$h.'" style="width:100%;height:auto;display:block;">';
        $svg .= '<image xlink:href="file://'.$file.'" x="0" y="0" width="'.$w.'" height="'.$h.'" preserveAspectRatio="none" />';
        for ($i = 0; $i < count($points) - 1; $i++) {
            $a = $points[$i]; $b = $points[$i + 1];
            if (empty($a['has_coords']) || empty($b['has_coords'])) { continue; }
            $isRail = ((string)($a['mode_after'] ?? '') === 'rail');
            $color = $isRail ? '#111429' : '#82BC21';
            $dash = $isRail ? ' stroke-dasharray="14 10"' : '';
            $routePx = $a['segment_route_px'] ?? [];
            if (count($routePx) >= 2) {
                // Segment mit geladener OSRM-/Schienennetz-Geometrie: dem tatsächlichen
                // Verlauf folgen statt einer Luftlinie zwischen den Stationen.
                $pts = [];
                foreach ($routePx as $rp) { $pts[] = round((float)$rp[0], 1) . ',' . round((float)$rp[1], 1); }
                $svg .= '<polyline points="'.implode(' ', $pts).'" fill="none" stroke="'.$color.'" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"'.$dash.' />';

            }
        }
        foreach ($points as $p) {
            if (empty($p['has_coords'])) { continue; }
            $x = round((float)$p['x'], 1); $y = round((float)$p['y'], 1);
            $svg .= '<circle cx="'.$x.'" cy="'.$y.'" r="15" fill="#ffffff" />';
            $svg .= '<circle cx="'.$x.'" cy="'.$y.'" r="12" fill="#111429" />';
            $svg .= '<text x="'.$x.'" y="'.($y + 4).'" text-anchor="middle" font-family="Montserrat,Arial" font-size="13" fill="#ffffff" font-weight="700">'.(int)($p['idx'] ?? 0).'</text>';
        }
        $svg .= '</svg>';
        return $svg;
    }
}
