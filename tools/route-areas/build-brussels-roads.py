#!/usr/bin/env python3
"""Extract road classes by exact OSM coordinate pair; no routing graph or routing server."""
import argparse,hashlib,json,pathlib,datetime,math
from decimal import Decimal, ROUND_HALF_UP
import osmium
p=argparse.ArgumentParser();p.add_argument('--input',required=True);p.add_argument('--output',required=True);a=p.parse_args();source=pathlib.Path(a.input);target=pathlib.Path(a.output)
if target.exists():raise SystemExit('New output required')
class Roads(osmium.SimpleHandler):
 def __init__(self):super().__init__();self.pairs={};self.ways=0
 def way(self,w):
  kind=w.tags.get('highway')
  if not kind:return
  road='motorway' if kind in ['motorway','motorway_link'] else ('urban' if kind in ['trunk','trunk_link','primary','primary_link','secondary','secondary_link','tertiary','tertiary_link','residential','unclassified','living_street','service','road'] else None)
  if road is None:return
  self.ways+=1
  for i in range(len(w.nodes)-1):
   one,two=w.nodes[i],w.nodes[i+1]
   if not one.location.valid() or not two.location.valid():continue
   if max(one.lon,two.lon)<4.24 or min(one.lon,two.lon)>4.49 or max(one.lat,two.lat)<50.76 or min(one.lat,two.lat)>50.92:continue
   fmt=lambda v:format(Decimal(str(v)).quantize(Decimal('0.000001'),rounding=ROUND_HALF_UP),'f')
   ends=sorted([fmt(one.lon)+','+fmt(one.lat),fmt(two.lon)+','+fmt(two.lat)])
   key='|'.join(ends)
   if key in self.pairs and self.pairs[key]!=road:self.pairs[key]='unknown'
   else:self.pairs[key]=road
h=Roads();h.apply_file(str(source),locations=True,idx='flex_mem')
with osmium.io.Reader(str(source)) as r:timestamp=r.header().get('osmosis_replication_timestamp')
if len(h.pairs)<1000 or not any(v=='motorway' for v in h.pairs.values()):raise SystemExit('Incomplete road extract')
target.mkdir(parents=True);shards={}
for key,kind in h.pairs.items():
 a,b=key.split('|');ax,ay=map(float,a.split(','));bx,by=map(float,b.split(','));shard=f'{math.floor((ax+bx)/2*10)}_{math.floor((ay+by)/2*10)}';shards.setdefault(shard,{})[key]=kind
hashes={}
for key,values in shards.items():
 body=json.dumps(values,separators=(',',':')).encode();name=key+'.json';(target/name).write_bytes(body);hashes[name]=hashlib.sha256(body).hexdigest()
record={'source':'https://download.bbbike.org/osm/bbbike/Bruessel/Bruessel.osm.pbf','source_sha256':hashlib.sha256(source.read_bytes()).hexdigest(),'osm_timestamp':timestamp,'built_at':datetime.datetime.now(datetime.timezone.utc).isoformat(),'license':'ODbL-1.0','attribution':'OpenStreetMap contributors; extract by BBBike.org','files':hashes,'pairs':len(h.pairs),'motorway_pairs':sum(v=='motorway' for v in h.pairs.values()),'bounds':[4.24,50.76,4.49,50.92],'matching':'Exact unordered coordinate pairs at OSRM precision (six decimal degrees); unmatched or ambiguous pairs remain unknown.'}
(target/'manifest.json').write_text(json.dumps(record,indent=2)+'\n');print(record)
