<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/** Deterministic rectangular packing heuristic; no axle/load-securing approval. */
final class TrailerLoadingService
{
    public function calculate(array $raw): array
    {
        $vehicle = TrailerInputService::vehicle(is_array($raw['vehicle'] ?? null) ? $raw['vehicle'] : []);
        $mode = $raw['mode'] ?? 'mix';
        $entry = $raw['entry'] ?? 'rear';
        $stackMode = $raw['stack_mode'] ?? 'assembled';
        if (!in_array($mode, ['mix', 'maximum'], true) || !in_array($entry, ['rear', 'side'], true)
            || !in_array($stackMode, ['assembled', 'inside'], true)) { throw new InvalidArgumentException('Ungültiger Berechnungs- oder Belademodus.'); }
        $margin = $this->units(TrailerInputService::number($raw['margin_cm'] ?? 0, 'Randabstand', 0, 100));
        $frontOffset = $this->units(TrailerInputService::number($raw['front_offset_cm'] ?? 0, 'Ladungsbeginn ab Stirnwand', 0, 2000));
        $gap = $this->units(TrailerInputService::number($raw['gap_cm'] ?? 0, 'Abstand zwischen Stellplätzen', 0, 50));
        $top = $this->units(TrailerInputService::number($raw['top_cm'] ?? 0, 'Höhenreserve', 0, 100));
        $length = $this->units($vehicle['length_cm']) - 2 * $margin - $frontOffset;
        $width = $this->units($vehicle['width_cm']) - 2 * $margin;
        $height = $this->units($vehicle['height_cm']) - $top;
        $doorHeight = $this->units($vehicle[$entry.'_height_cm']) - $top;
        $doorWidth = $this->units($vehicle[$entry.'_width_cm']);
        if ($length <= 0 || $width <= 0 || $height <= 0) { throw new InvalidArgumentException('Die Reserven lassen keinen nutzbaren Laderaum übrig.'); }
        if ($doorHeight <= 0 || $doorWidth <= 0) { throw new InvalidArgumentException('Der gewählte Beladeweg ist nicht verfügbar oder die Höhenreserve ist zu groß.'); }
        $rawItems = $raw['items'] ?? [];
        if (!is_array($rawItems) || count($rawItems) < 1 || count($rawItems) > 20 || ($mode === 'maximum' && count($rawItems) !== 1)) {
            throw new InvalidArgumentException('Bitte 1 bis 20 Positionen erfassen; für die maximale Anzahl genau eine Position.');
        }
        $items = [];
        foreach (array_values($rawItems) as $i => $row) {
            if (!is_array($row)) { throw new InvalidArgumentException('Ungültige Ladungsposition.'); }
            $prefix = 'Position '.($i + 1).' · ';
            $items[] = [
                'name' => TrailerInputService::text($row['name'] ?? '', $prefix.'Bezeichnung', 150),
                'length' => $this->units(TrailerInputService::number($row['length_cm'] ?? '', $prefix.'Länge (cm)', 20, 2000)),
                'width' => $this->units(TrailerInputService::number($row['width_cm'] ?? '', $prefix.'Breite (cm)', 20, 400)),
                'height' => $this->units(TrailerInputService::number($row['height_cm'] ?? '', $prefix.'Gesamthöhe (cm)', 1, 500)),
                'weight' => (int)round(100 * TrailerInputService::number($row['weight_kg'] ?? '', $prefix.'Gewicht (kg)', 0.01, 100000)),
                'quantity' => $mode === 'maximum' ? 1000000 : (int)TrailerInputService::number($row['quantity'] ?? '', $prefix.'Menge', 1, 100000, true),
                'rotate' => ($row['rotate'] ?? '') === '1',
                'support' => ($row['support'] ?? '') === '1',
                'topload' => (int)round(100 * TrailerInputService::number($row['topload_kg'] ?? 0, $prefix.'Zulässige Auflast (kg)', 0, 100000)),
            ];
        }
        foreach ($items as $index => &$item) {
            $row = array_values($rawItems)[$index];
            $provided = 0; $cg = [];
            foreach (['cg_x_cm'=>'length','cg_y_cm'=>'width','cg_z_cm'=>'height'] as $key=>$dimension) {
                $rawCg = $row[$key] ?? '';
                if ($rawCg === '' || $rawCg === null) { $cg[]=$item[$dimension]/2; }
                else { $cg[]=$this->units(TrailerInputService::number($rawCg,'Position '.($index+1).' Schwerpunkt '.$key,0,$item[$dimension]/100)); $provided++; }
            }
            if ($provided !== 0 && $provided !== 3) { throw new InvalidArgumentException('Schwerpunkt je Position entweder vollständig (Länge, Breite, Höhe) angeben oder alle drei Felder leer lassen.'); }
            $item['cg']=$cg; $item['cg_known']=$provided===3;
        }
        unset($item);
        $requested = array_sum(array_column($items, 'quantity'));
        if ($mode === 'mix' && $requested > 5000) {
            throw new InvalidArgumentException('Bitte insgesamt höchstens 5.000 Einheiten je Berechnung erfassen.');
        }
        if ($mode === 'maximum') {
            $item = $items[0];
            $possible = min(
                intdiv($length * $width, $item['length'] * $item['width']) * intdiv($height, $item['height']),
                intdiv((int)round($vehicle['payload_kg'] * 100), $item['weight'])
            );
            if ($possible > 5000) { throw new InvalidArgumentException('Für diese kleinen Einheiten bitte den Mengenmodus mit höchstens 5.000 Einheiten verwenden.'); }
        }
        $context = compact('length', 'width', 'height', 'doorHeight', 'doorWidth', 'entry', 'stackMode', 'gap', 'margin', 'frontOffset');
        $context['payload'] = (int)round($vehicle['payload_kg'] * 100);
        $variants = [];
        foreach (['long' => 'Längs', 'cross' => 'Quer', 'mixed' => 'Gemischt / optimiert'] as $orientation => $label) {
            $best = null;
            $floorCount = 0;
            foreach (['floor', 'minimal', 'supporting_first', 'supporting_last'] as $stackStrategy) {
                $upperBudget = $mode === 'mix' && $stackStrategy === 'minimal' ? max(0, $requested - $floorCount) : null;
                $trial = $this->pack($items, $context, $orientation, $stackStrategy, $upperBudget);
                if ($stackStrategy === 'floor') { $floorCount = $trial['count']; }
                $trial['securing'] = (new TrailerSecuringAssessmentService())->assess($trial,$items,$vehicle);
                if ($best === null || $this->better($trial, $best)) { $best = $trial; }
            }
            $best['label'] = $label;
            $best['key'] = $orientation;
            $variants[] = $best;
        }
        // Mixed includes the pure-orientation solutions, so enabling rotation never worsens the result.
        foreach ([0, 1] as $index) {
            if ($this->better($variants[$index], $variants[2])) {
                $variants[2] = array_replace($variants[$index], ['label' => 'Gemischt / optimiert', 'key' => 'mixed']);
            }
        }
        $best = $variants[2];
        $area = $this->units($vehicle['length_cm']) * $this->units($vehicle['width_cm']);
        return compact('vehicle', 'items', 'variants', 'best', 'mode', 'entry', 'stackMode') + [
            'requested' => array_sum(array_column($items, 'quantity')),
            'area_percent' => 100 * $best['area'] / $area,
            'volume_percent' => 100 * $best['volume'] / ($area * $this->units($vehicle['height_cm'])),
            'weight_percent' => $context['payload'] > 0 ? 100 * $best['weight'] / $context['payload'] : 0,
        ];
    }

    private function units(float $cm): int { return (int)round($cm * 100); } // 0.01 cm integer grid.

    private function better(array $a, array $b): bool
    {
        $rank = static fn(array $plan): array => [
            $plan['count'], $plan['volume'],
            $plan['count'] === 0 ? -1 : ($plan['securing']['distribution'] === 'within' ? 2 : ($plan['securing']['distribution'] === 'outside' ? 0 : 1)),
            -($plan['securing']['cg_cm'][2] ?? 0), -$plan['used_length'], -$plan['area'],
        ];
        return $rank($a) > $rank($b);
    }

    private function orientations(array $item, string $mode, array $c): array
    {
        $options = [];
        if ($mode !== 'cross') { $options[] = [$item['length'], $item['width']]; }
        if ($mode !== 'long' && $item['rotate']) { $options[] = [$item['width'], $item['length']]; }
        return array_values(array_filter($options, static fn(array $size): bool =>
            $item['height'] <= $c['doorHeight'] && ($c['entry'] === 'rear' ? $size[1] : $size[0]) <= $c['doorWidth']));
    }

    private function pack(array $items, array $c, string $orientation, string $stackStrategy, ?int $upperBudget = null): array
    {
        $indices = array_keys($items);
        usort($indices, static fn(int $a, int $b): int =>
            ($items[$b]['length'] * $items[$b]['width'] <=> $items[$a]['length'] * $items[$a]['width']) ?: ($items[$b]['weight'] <=> $items[$a]['weight']) ?: $a <=> $b);
        $remaining = array_column($items, 'quantity');
        $upperIndices = $indices;
        // Try both stacking orders: preserve supporting units for other floor stacks,
        // or build taller stacks of supporting units first.
        if (in_array($stackStrategy, ['supporting_last','minimal'], true)) {
            usort($upperIndices, static fn(int $a, int $b): int => ((int)$items[$a]['support'] <=> (int)$items[$b]['support']));
        }
        $loaded = array_fill(0, count($items), 0);
        $options = array_map(fn(array $item): array => $this->orientations($item, $orientation, $c), $items);
        $rowX = $rowY = $rowDepth = 0;
        $rowItem = null;
        $rowLength = $rowWidth = 0;
        $placements = [];
        $weight = $volume = $area = 0;
        $heightLimit = $c['stackMode'] === 'assembled' ? min($c['height'], $c['doorHeight']) : $c['height'];
        while ($rowX < $c['length']) {
            $chosen = null;
            foreach ($indices as $priority => $i) {
                if ($rowItem !== null && $i !== $rowItem) { continue; }
                if ($remaining[$i] <= 0 || $weight + $items[$i]['weight'] > $c['payload'] || $items[$i]['height'] > $heightLimit) { continue; }
                foreach ($options[$i] as [$l, $w]) {
                    // A row has one footprint and one orientation. Never rotate a
                    // neighbouring floor pallet into a separate longitudinal lane.
                    if ($rowItem !== null && ($l !== $rowLength || $w !== $rowWidth)) { continue; }
                    if ($rowX + $l > $c['length'] || $rowY + $w > $c['width']) { continue; }
                    $unusedWidth = ($c['width'] + $c['gap']) % ($w + $c['gap']);
                    $score = [$priority, $unusedWidth, $l];
                    if ($chosen === null || $score < $chosen['score']) { $chosen = compact('i', 'l', 'w', 'score'); }
                }
            }
            if ($chosen === null) {
                if ($rowItem === null) { break; }
                $rowX += $rowDepth + $c['gap'];
                $rowY = $rowDepth = 0;
                $rowItem = null;
                continue;
            }
            ['i'=>$i, 'l'=>$l, 'w'=>$w] = $chosen;
            $x = $rowX; $y = $rowY;
            $rowItem = $i; $rowLength = $l; $rowWidth = $w;
            $rowDepth = $l;
            $rowY += $w + $c['gap'];
            $stack = [];
            $stackHeight = 0;
            $supportLength = $l; $supportWidth = $w;
            do {
                $item = $items[$i];
                if ($stack && $upperBudget !== null) { $upperBudget--; }
                foreach ($stack as &$lower) { $lower['capacity'] -= $item['weight']; }
                unset($lower);
                $stack[] = ['item' => $i, 'height' => $item['height'], 'length' => $l, 'width' => $w, 'capacity' => $item['support'] ? $item['topload'] : 0];
                $stackHeight += $item['height'];
                $weight += $item['weight'];
                $volume += $item['length'] * $item['width'] * $item['height'];
                $remaining[$i]--; $loaded[$i]++;
                $supportLength = $l; $supportWidth = $w;
                $next = null;
                $capacity = min(array_column($stack, 'capacity'));
                if ($capacity > 0 && $stackStrategy !== 'floor' && ($upperBudget === null || $upperBudget > 0)) {
                    foreach ($upperIndices as $candidate) {
                        $upper = $items[$candidate];
                        if ($remaining[$candidate] <= 0 || $upper['weight'] > $item['weight'] || $upper['weight'] > $capacity || $weight + $upper['weight'] > $c['payload'] || $stackHeight + $upper['height'] > $heightLimit) { continue; }
                        foreach ($options[$candidate] as [$ul, $uw]) {
                            if ($ul <= $supportLength && $uw <= $supportWidth) { $next = [$candidate, $ul, $uw]; break 2; }
                        }
                    }
                }
                if ($next !== null) { [$i, $l, $w] = $next; }
            } while ($next !== null);
            $base = $stack[0];
            $area += $base['length'] * $base['width'];
            $placements[] = ['x'=>$x + $c['margin'] + $c['frontOffset'], 'y'=>$y + $c['margin'], 'length'=>$base['length'], 'width'=>$base['width'], 'stack'=>$stack, 'height'=>$stackHeight];
        }
        $usedLength = 0;
        foreach ($placements as $placement) {
            $usedLength = max($usedLength, $placement['x'] + $placement['length'] - $c['margin']);
        }
        return ['used_length'=>$usedLength, 'count'=>array_sum($loaded), 'loaded'=>$loaded, 'remaining'=>$remaining, 'weight'=>$weight, 'volume'=>$volume, 'area'=>$area, 'placements'=>$placements];
    }
}
