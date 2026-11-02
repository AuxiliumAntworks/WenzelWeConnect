<?php
declare(strict_types=1);
namespace App\Services\TollNetwork;

use RuntimeException;

/** Local immutable index. Missing/ambiguous data never means a free road. */
final class RoadIndex
{
    private array $manifest;
    private array $rules;
    private array $tiles = [];
    public function __construct(private readonly string $directory)
    {
        $this->manifest = $this->read('manifest.json', 1048576);
        if (($this->manifest['schema'] ?? null) !== 1) throw new RuntimeException('Unbekannter Mautnetzstand.');
        $this->rules = $this->read('rules.json', 1048576, $this->manifest['files']['rules.json'] ?? '')['rules'] ?? [];
    }
    public function version(): string { return hash_file('sha256', $this->directory.'/manifest.json'); }
    public function attribution(): string { return (string)($this->manifest['attribution'] ?? ''); }
    public function supportsDate(string $date): bool
    {
        foreach ($this->rules as $r) if ($r['reviewed_from'] <= $date && $r['reviewed_through'] >= $date) return true;
        return false;
    }
    private function read(string $file, int $limit, ?string $hash = null): array
    {
        $path = $this->directory.'/'.$file;
        if (!is_file($path) || filesize($path) > $limit) throw new RuntimeException('Mautnetzdaten fehlen.');
        $raw = file_get_contents($path);
        if ($raw === false || ($hash !== null && !hash_equals($hash, hash('sha256', $raw)))) throw new RuntimeException('Mautnetzdaten inkonsistent.');
        $data = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($data)) throw new RuntimeException('Ungültige Mautnetzdaten.');
        return $data;
    }
    public function match(array $a, array $b, ?string $area, string $date): array
    {
        $unknown = ['status'=>'unresolved', 'road'=>null, 'source_id'=>null];
        $rules = array_values(array_filter($this->rules, static fn(array $r): bool =>
            $r['area'] === $area && $r['reviewed_from'] <= $date && $r['reviewed_through'] >= $date));
        if (!$rules) return $unknown;
        $ends = [sprintf('%.6f,%.6f', $a[0], $a[1]), sprintf('%.6f,%.6f', $b[0], $b[1])];
        sort($ends, SORT_STRING);
        $names = [(int)floor(($a[0]+$b[0])*5).'_'.(int)floor(($a[1]+$b[1])*5).'.json',
            'z_'.(int)floor(($a[0]+$b[0])*50).'_'.(int)floor(($a[1]+$b[1])*50).'.json'];
        $row = null;
        foreach ($names as $name) {
            if (!isset($this->manifest['files'][$name])) continue;
            if (!isset($this->tiles[$name])) {
                if (count($this->tiles) >= 4) array_shift($this->tiles);
                $this->tiles[$name] = $this->read($name, 8388608, $this->manifest['files'][$name]);
            }
            $row = $this->tiles[$name][implode('|', $ends)] ?? null;
            if ($row !== null) break;
        }
        if (!is_array($row) || ($row['kind'] ?? '') === 'ambiguous' || !empty($row['roundabout'])) return $unknown;
        if (isset($row['zero_rate_rule'])) {
            $zeroRules = array_values(array_filter($rules, static fn(array $r): bool =>
                ($r['kind'] ?? '') === 'zero_rate' && $r['id'] === $row['zero_rate_rule']));
            if (count($zeroRules) !== 1 || empty($row['registry_ids']) || empty($row['road_name']) || !in_array($row['kind'] ?? '', ['residential','unclassified','tertiary','secondary','primary','service','living_street'], true)) return $unknown;
            return ['status'=>'zero_rate_network', 'road'=>$row['road_name'], 'source_id'=>$zeroRules[0]['id'], 'source_url'=>$zeroRules[0]['source_url']];
        }
        if (isset($row['network_rule'])) {
            $networkRules = array_values(array_filter($rules, static fn(array $r): bool =>
                ($r['kind'] ?? '') === 'official_network' && $r['id'] === $row['network_rule']));
            if (count($networkRules) !== 1 || empty($row['registry_ids']) || ($row['kind'] ?? '') !== 'motorway_link'
                || ($row['refs'] ?? []) !== $networkRules[0]['references']) return $unknown;
            return ['status'=>'tolled_network', 'road'=>implode(' / ', $row['refs']), 'source_id'=>$networkRules[0]['id'], 'source_url'=>$networkRules[0]['source_url']];
        }
        if (!in_array($row['kind'] ?? '', ['motorway','motorway_link'], true)) return $unknown;
        $matches = [];
        foreach ($rules as $rule) {
            if (in_array($rule['kind'] ?? '', ['zero_rate','official_network'], true)) continue;
            if (array_intersect($row['refs'], $rule['exclude_references'] ?? [])) continue;
            $refs = array_values(array_intersect($row['refs'], $rule['references']));
            if (($row['kind'] === 'motorway' && $refs) || ($row['kind'] === 'motorway_link' && (!$row['refs'] || $refs))) $matches[] = ['status'=>$row['kind'] === 'motorway' ? 'tolled_network' : 'link_candidate', 'road'=>$refs ? implode(' / ', $refs) : 'Autobahnverbindung', 'source_id'=>$rule['id'],
                'source_url'=>$rule['source_url'], 'osm_way_ids'=>$row['way_ids'] ?? []];
        }
        return count($matches) === 1 ? $matches[0] : $unknown;
    }
}
