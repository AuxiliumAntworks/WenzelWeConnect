#!/usr/bin/env python3
"""Add reviewed NDW evidence to an immutable public road bundle; no private route input."""
import argparse,datetime,hashlib,json,pathlib
from ndw_registry import Registry,RULE_ID

def enrich(source, registries, review_file, output):
    if output.exists(): raise ValueError('Output must be a new directory')
    review=json.loads(review_file.read_text()); registry=Registry(registries,review)
    manifest=json.loads((source/'manifest.json').read_text())
    if manifest.get('schema')!=1: raise ValueError('Unknown input bundle schema')
    for name,digest in manifest['files'].items():
        if pathlib.Path(name).name!=name: raise ValueError('Unsafe bundle filename')
        path=source/name
        if path.stat().st_size>8*1024*1024 or hashlib.sha256(path.read_bytes()).hexdigest()!=digest: raise ValueError('Invalid input bundle')
    rules=json.loads((source/'rules.json').read_text())
    if any(r['id']==RULE_ID for r in rules['rules']): raise ValueError('Bundle already enriched')
    rules['rules'].append({'id':RULE_ID,'kind':'official_network','area':'NL','reviewed_from':'2026-10-28','reviewed_through':'2026-12-31','references':['A10'],'legal_effective_date':'2026-07-01','source_url':'https://maps.ndw.nu/api/v1/hgvChargeTollCollectionNetwork/20260501/gpkg/20260501-tollCollectionNetwork.gpkg'})
    output.mkdir(parents=True);count=0;files={}
    for name in manifest['files']:
        raw=(source/name).read_bytes()
        if name=='rules.json': raw=json.dumps(rules,ensure_ascii=False,indent=2).encode()
        elif not name.startswith('z_'):
            rows=json.loads(raw);changed=False
            for key,record in rows.items():
                if record.get('kind')!='motorway_link' or record.get('refs')!=['A10']: continue
                a,b=([float(v) for v in end.split(',')] for end in key.split('|'))
                evidence=registry.match(a,b,record)
                if evidence: record.update(evidence);count+=1;changed=True
            if changed:raw=json.dumps(rows,separators=(',',':'),sort_keys=True).encode()
        (output/name).write_bytes(raw); files[name]=hashlib.sha256(raw).hexdigest()
    manifest.update(files=files,built_at=datetime.datetime.now(datetime.timezone.utc).isoformat(),ndw_sources=registry.evidence,ndw_confirmed_edges=count,method='exact-osm-edges-reviewed-roads-registry-and-ndw-2026')
    manifest['attribution']+=' Additional A10 ramp evidence: NDW/RDW toll network effective 2026-07-01, NWB Rijkswaterstaat/PDOK.'
    (output/'manifest.json').write_text(json.dumps(manifest,indent=2)+'\n')
    print(json.dumps({'confirmed_edges':count,'files':len(files)+1}))

if __name__=='__main__':
    p=argparse.ArgumentParser(description=__doc__)
    for name in ['source','registries','review','output']:p.add_argument('--'+name,required=True,type=pathlib.Path)
    a=p.parse_args();enrich(a.source,a.registries,a.review,a.output)
