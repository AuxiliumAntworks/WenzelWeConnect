#!/usr/bin/env python3
"""Offline exact OSM edge index. Never infer a free road from missing data.
Only reviewed whole motorway references are admitted. Connecting links are
retained as candidates; the runtime must verify their route context. Partial
roads, concessions, missing references and geometry changes remain unresolved.
"""
import argparse, datetime, hashlib, json, math, pathlib, re
from decimal import Decimal, ROUND_HALF_UP
import osmium


def coordinate(v):
    return format(Decimal(str(v)).quantize(Decimal('.000001'), rounding=ROUND_HALF_UP), 'f')


def edge_key(a, b):
    return '|'.join(sorted(','.join(coordinate(x) for x in v) for v in (a, b)))



def partition_zero(shards):
    """Keep dense municipal data out of the large motorway tiles (runtime RAM)."""
    extra = {}
    for name, rows in shards.items():
        for key, record in list(rows.items()):
            if record.get('zero_rate_rule') and record['kind'] != 'ambiguous':
                a,b = ([float(v) for v in end.split(',')] for end in key.split('|'))
                tile = f'z_{math.floor((a[0]+b[0])*50)}_{math.floor((a[1]+b[1])*50)}.json'
                extra.setdefault(tile,{})[key] = record
                del rows[key]
    shards.update(extra)
    return {name:rows for name,rows in shards.items() if rows}


def build(inputs, rules_path, output, registries=None):
    rules = json.loads(rules_path.read_text())
    if output.exists():
        raise ValueError('Output must be a new directory; do not replace an active bundle')
    allowed = set(ref for rule in rules['rules'] for ref in rule['references'])
    shards, sources = {}, []
    registry = None
    if registries is not None:
        from zero_rate_registry import Registry
        registry = Registry(registries)

    class Roads(osmium.SimpleHandler):
        def way(self, w):
            # A link is only a candidate, never charged merely from its name/destination.
            kind = w.tags.get('highway')
            zero_candidate = registry is not None and registry.candidate(w.tags)
            if kind not in ('motorway', 'motorway_link') and not zero_candidate:
                return
            refs = sorted(set(re.sub(r'\s+', '', r.upper()) for r in w.tags.get('ref', '').split(';')) - {''})
            if kind == 'motorway' and not (set(refs) & allowed):
                return
            for i in range(len(w.nodes) - 1):
                a, b = w.nodes[i], w.nodes[i + 1]
                if not a.location.valid() or not b.location.valid():
                    continue
                c, d = [a.lon, a.lat], [b.lon, b.lat]
                if c == d:
                    continue
                tile = f'{math.floor((a.lon+b.lon)*5)}_{math.floor((a.lat+b.lat)*5)}.json'
                key = edge_key(c, d)
                zero = registry.match(c, d, w.tags) if zero_candidate else None
                if zero_candidate and zero is None: continue
                record = {'refs': refs, 'way_ids': [str(w.id)], 'kind': kind, 'roundabout': w.tags.get('junction') == 'roundabout'}
                if zero: record.update(zero)
                rows = shards.setdefault(tile, {})
                if key in rows:
                    if rows[key]['refs'] != refs or rows[key]['kind'] != kind or rows[key]['roundabout'] != record['roundabout'] or rows[key].get('zero_rate_rule') != record.get('zero_rate_rule'):
                        rows[key]['kind'] = 'ambiguous'  # Never resolve coincident conflicting ways arbitrarily.
                    rows[key]['way_ids'] = sorted(set(rows[key]['way_ids'] + record['way_ids']))
                else:
                    rows[key] = record

    for source in inputs:
        handler = Roads()
        handler.apply_file(str(source), locations=True, idx='flex_mem')
        with osmium.io.Reader(str(source)) as reader:
            timestamp = reader.header().get('osmosis_replication_timestamp')
        sha = hashlib.sha256()
        with source.open('rb') as stream:
            for block in iter(lambda: stream.read(1024 * 1024), b''):
                sha.update(block)
        sources.append({'file': source.name, 'sha256': sha.hexdigest(), 'osm_timestamp': timestamp})
        print(json.dumps({'input': source.name, 'tiles': len(shards)}), flush=True)
    # A road on another level may have the same XY geometry. Check ALL other
    # highway classes before publishing; exact geometry alone cannot resolve it.
    exact_edges = {}
    candidate_points = set()
    for tile, rows in shards.items():
        for key in rows:
            exact_edges[key] = (tile, key)
            for end in key.split('|'):
                x,y=(int(math.floor(float(v)*1000000+.5)) for v in end.split(','))
                # Widen only this cheap candidate filter, never the final match.
                for dx in (-1,0,1):
                    for dy in (-1,0,1):
                        candidate_points.add((x+dx,y+dy))

    class Conflicts(osmium.SimpleHandler):
        def way(self, w):
            kind = w.tags.get('highway')
            if not kind:
                return
            refs = set(re.sub(r'\s+', '', r.upper()) for r in w.tags.get('ref', '').split(';'))
            if kind == 'motorway_link' or (kind == 'motorway' and refs & allowed):
                return  # Already reconciled in first pass.
            for i in range(len(w.nodes)-1):
                a, b = w.nodes[i], w.nodes[i+1]
                if not a.location.valid() or not b.location.valid():
                    continue
                one=(int(math.floor(a.lon*1000000+.5)),int(math.floor(a.lat*1000000+.5)))
                two=(int(math.floor(b.lon*1000000+.5)),int(math.floor(b.lat*1000000+.5)))
                if one not in candidate_points or two not in candidate_points:
                    continue
                found=exact_edges.get(edge_key([a.lon,a.lat],[b.lon,b.lat]))
                if found:
                    tile, key=found
                    if str(w.id) not in shards[tile][key]['way_ids']:
                        shards[tile][key]['kind']='ambiguous'

    for source in inputs:
        Conflicts().apply_file(str(source), locations=True, idx='flex_mem')
        print(json.dumps({'conflict_check': source.name}), flush=True)
    if not shards:
        raise ValueError('No supported road geometry in inputs')
    shards = partition_zero(shards)
    output.mkdir(parents=True)
    files = {}
    for name, rows in sorted(shards.items()):
        body = json.dumps(rows, separators=(',', ':'), sort_keys=True).encode()
        if len(body) > 8 * 1024 * 1024:
            raise ValueError('Tile exceeds runtime limit')
        (output / name).write_bytes(body)
        files[name] = hashlib.sha256(body).hexdigest()
    body = rules_path.read_bytes()
    (output / 'rules.json').write_bytes(body)
    files['rules.json'] = hashlib.sha256(body).hexdigest()
    manifest = {'schema': 1, 'method': 'exact-osm-edges-reviewed-roads-with-registry-zero-rate' if registry else 'exact-osm-edges-reviewed-whole-motorway-references',
                'built_at': datetime.datetime.now(datetime.timezone.utc).isoformat(), 'sources': sources,
                'files': files, 'edges': sum(len(s) for s in shards.values()),
                'attribution': '© OpenStreetMap contributors, ODbL 1.0; extracts: Geofabrik. Legal references: Vlaamse Codex / RDW.' + (' Registry cross-check: Digitaal Vlaanderen (Wegenregister), Agentschap Wegen en Verkeer, Rijkswaterstaat/PDOK (NWB, CC0).' if registry else ''),
                'coverage': 'Partial. Reviewed motorway references/links and individually register-confirmed zero-rate ordinary roads. All other sections unresolved.',
                'registry_sources': registry.evidence if registry else []}
    (output / 'manifest.json').write_text(json.dumps(manifest, indent=2) + '\n')
    print(json.dumps({'edges': manifest['edges'], 'tiles': len(shards)}))


if __name__ == '__main__':
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--osm', action='append', required=True, type=pathlib.Path)
    p.add_argument('--rules', required=True, type=pathlib.Path)
    p.add_argument('--output', required=True, type=pathlib.Path)
    p.add_argument('--registries', type=pathlib.Path, help='Reviewed offline official-register directory; optional zero-rate scope')
    a = p.parse_args()
    build(a.osm, a.rules, a.output, a.registries)
