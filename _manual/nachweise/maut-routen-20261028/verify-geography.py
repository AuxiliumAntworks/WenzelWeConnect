from pathlib import Path
import json
from shapely.geometry import shape,LineString
from shapely.ops import transform,unary_union
from shapely.prepared import prep
root=Path('.');reports=json.loads((root/'_manual/nachweise/maut-routen-20261028/live-fixtures.json').read_text())['routes']
regions={f['properties']['AdReKey']:transform(lambda x,y:(y,x),shape(f['geometry'])) for f in json.loads((root/'sources/belgium-regions.json').read_text())['features']}
areas={c:shape(json.loads((root/f'sources/countries/{c}.geojson').read_text())['features'][0]['geometry']) for c in ['DE','FR','AT','SI','IT','TR','GB']};areas['BE']=unary_union(list(regions.values()));prepared={c:prep(g) for c,g in areas.items()};out=[]
for report in reports:
 route=json.loads((root/f"tests/fixtures/route-areas/{report['name']}.json").read_text())['routes'][0];coords=route['geometry']['coordinates'];sums={};unknown=0
 for a,b,metres in zip(coords,coords[1:],route['legs'][0]['annotation']['distance']):
  edge=LineString([a,b]);parts=[]
  if edge.length==0:continue
  for c,g in areas.items():
   if not prepared[c].intersects(edge):continue
   piece=edge.intersection(g);parts.append(piece);sums[c]=sums.get(c,0)+piece.length/edge.length*metres
  unknown+=(1-unary_union(parts).length/edge.length)*metres
 expected={r['country']:r['distance_m'] for r in report['countries'] if r['country']}
 for c,value in expected.items():assert abs(sums[c]-value)<1.1,(report['name'],c,sums[c],value)
 assert abs(unknown-report['unassigned_country_m'])<1.1,(report['name'],unknown)
 out.append({'name':report['name'],'independent_shapely_metres':sums,'unassigned_metres':unknown,'within_rounding_of_php':True})
(root/'_manual/nachweise/maut-routen-20261028/independent-geography.json').write_text(json.dumps(out,indent=2));print('OK: full source polygon intersections independently confirm country distances of five routes within 1.1 m rounding tolerance.')
