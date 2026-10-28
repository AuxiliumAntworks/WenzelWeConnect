#!/usr/bin/env python3
"""Compile licensed boundary sources into small, lazily loaded PHP-readable tiles."""
import argparse,datetime,hashlib,json,math,pathlib
from shapely.geometry import shape,box,mapping
from shapely.ops import transform
from shapely.prepared import prep
p=argparse.ArgumentParser();p.add_argument('--countries',required=True);p.add_argument('--belgium',required=True);p.add_argument('--output',required=True);a=p.parse_args()
source=pathlib.Path(a.countries);out=pathlib.Path(a.output)
if out.exists():raise SystemExit('Output must be a new directory')
meta=json.loads((source/'sources.json').read_text())
if meta['errors'] or len(meta['sources'])!=50:raise SystemExit('Complete verified country input required')
areas={};sources=[]
for record in meta['sources']:
 raw=(source/(record['code']+'.geojson')).read_bytes()
 if hashlib.sha256(raw).hexdigest()!=record['sha256']:raise SystemExit('Source hash mismatch')
 if record['code']=='BE':continue
 g=shape(json.loads(raw)['features'][0]['geometry'])
 if not g.is_valid or g.is_empty:raise SystemExit('Invalid country geometry '+record['code'])
 areas[record['code']]=g;sources.append(record)
be=pathlib.Path(a.belgium);j=json.loads(be.read_text())
if j.get('crs',{}).get('properties',{}).get('name')!='EPSG:4326' or len(j.get('features',[]))!=3:raise SystemExit('Unexpected Belgian CRS/coverage')
region_codes={'02000':'BE-VLG','03000':'BE-WAL','04000':'BE-BRU'};versions={}
for f in j['features']:
 code=region_codes[f['properties']['AdReKey']]
 # This WFS uses the declared EPSG:4326 axis order latitude, longitude, also in its JSON.
 g=transform(lambda x,y:(y,x),shape(f['geometry']))
 if not g.is_valid or g.is_empty or not box(2,49,7,52).covers(g):raise SystemExit('Invalid Belgian geometry or coordinate order')
 areas[code]=g;versions[code]=f['properties']['BLSVersion']
if len(versions)!=3:raise SystemExit('Duplicate Belgian region')
sources.append({'code':'BE-regions','url':'https://ccff02.minfin.fgov.be/geoservices/arcgis/services/WMS/Cadastral_LayersWFS/MapServer/WFSServer?service=WFS&version=2.0.0&request=GetFeature&typeNames=CL:Region&count=10&outputFormat=GEOJSON&srsName=urn:ogc:def:crs:EPSG:6.9:4326','sha256':hashlib.sha256(be.read_bytes()).hexdigest(),'license':'CC-BY-4.0','attribution':'Belgian FPS Finance / AAPD, CadGIS','versions':versions,'transformation':'EPSG:4326 axis order latitude/longitude to GeoJSON longitude/latitude; clipped to one-degree cells; no simplification'})
cells={}
for code,g in areas.items():
 prepared=prep(g);minx,miny,maxx,maxy=g.bounds
 for x in range(math.floor(minx),math.ceil(maxx)):
  for y in range(math.floor(miny),math.ceil(maxy)):
   square=box(x,y,x+1,y+1)
   if not prepared.intersects(square):continue
   clipped=square if prepared.covers(square) else g.intersection(square)
   polys=[clipped] if clipped.geom_type=='Polygon' else [p for p in getattr(clipped,'geoms',[]) if p.geom_type=='Polygon']
   if not polys:continue
   cells.setdefault(f'{x}_{y}',{})[code]=[[list(p.exterior.coords)]+[list(r.coords) for r in p.interiors] for p in polys]
 print(code,'compiled',flush=True)
out.mkdir(parents=True);(out/'tiles').mkdir();index={};hashes={};total=0
for key,features in cells.items():
 x,y=map(int,key.split('_'))
 if len(features)==1:
  code=next(iter(features));polys=features[code]
  if len(polys)==1 and shape({'type':'Polygon','coordinates':polys[0]}).equals(box(x,y,x+1,y+1)):
   index[key]=code;continue
 subcells={}
 prepared={code:(shape({'type':'MultiPolygon','coordinates':polys}),None) for code,polys in features.items()}
 prepared={code:(geom,prep(geom)) for code,(geom,_) in prepared.items()}
 for sx in range(10):
  for sy in range(10):
   square=box(x+sx/10,y+sy/10,x+(sx+1)/10,y+(sy+1)/10);parts={};whole=[]
   for code,(geom,pr) in prepared.items():
    if not pr.intersects(square):continue
    if pr.covers(square):part=square;whole.append(code)
    else:part=geom.intersection(square)
    polys=[part] if part.geom_type=='Polygon' else [g for g in getattr(part,'geoms',[]) if g.geom_type=='Polygon']
    if polys:parts[code]=[[list(g.exterior.coords)]+[list(r.coords) for r in g.interiors] for g in polys]
   if parts:subcells[str(sx)+'_'+str(sy)]=whole[0] if len(parts)==1 and len(whole)==1 else parts
 body=json.dumps({'grid':0.1,'cells':subcells},separators=(',',':')).encode();path='tiles/'+key+'.json';(out/path).write_bytes(body);index[key]='@';hashes[path]=hashlib.sha256(body).hexdigest();total+=len(body)
index_body=json.dumps(index,separators=(',',':')).encode();(out/'index.json').write_bytes(index_body);hashes['index.json']=hashlib.sha256(index_body).hexdigest()
manifest={'schema':1,'built_at':datetime.datetime.now(datetime.timezone.utc).isoformat(),'sources':sources,'country_count':50,'belgian_regions':3,'tile_degrees':1,'files':hashes,'cell_count':len(index),'boundary_tile_bytes':total,'country_boundary_note':'Country extracts have individual HTTP Last-Modified dates; download date is not a geometry revision date. Border ambiguity is retained as unknown. Belgian official regions take precedence in overlaps.'}
(out/'manifest.json').write_text(json.dumps(manifest,indent=2)+'\n');print('DONE',len(index),'cells',len(hashes)-1,'boundary tiles',total,'bytes')
