"""Offline positive evidence for A10 ramps in Amsterdam, reviewed October 2026.
No route input, nearest-road fallback or negative toll inference. The main index
already reconciles coincident OSM ways; this adds independent NDW/NWB evidence.
"""
import csv, hashlib, json, pathlib, sqlite3
from shapely import wkb
from shapely.geometry import LineString, shape
from shapely.ops import transform, unary_union
from shapely.strtree import STRtree
from pyproj import Transformer

RULE_ID = 'nl-a10-ndw-2026'
MONTHS = ('20260601','20260701','20260801','20260901','20261001')
RAMP_TYPES = {'AFR','OPR','PST','VBD'}

class Registry:
    def __init__(self, directory, review):
        directory = pathlib.Path(directory).resolve()
        self.project = Transformer.from_crs(4326, 28992, always_xy=True).transform
        self.evidence = []
        for name, expected in review['files'].items():
            if pathlib.Path(name).name != name: raise ValueError('Invalid source filename')
            path = directory / name
            if path.stat().st_size > 100*1024*1024: raise ValueError('Source exceeds limit')
            digest = hashlib.sha256(path.read_bytes()).hexdigest()
            if digest != expected: raise ValueError('Source differs from reviewed version: '+name)
            self.evidence.append({'file': name, 'sha256': digest})
        required = {'20260501-tollCollectionNetwork.gpkg','nwb-amsterdam-complete.json'} | {m+'-mutationAndStatusReport.csv' for m in MONTHS}
        if set(review['files']) != required: raise ValueError('Incomplete reviewed source set')
        touched = set()
        for month in MONTHS:
            with (directory/(month+'-mutationAndStatusReport.csv')).open(newline='') as stream:
                reader = csv.DictReader(stream)
                if reader.fieldnames != ['version_id','nwb_road_section_id','type','description']: raise ValueError('Unexpected mutation schema')
                for row in reader:
                    if row['version_id'] != month or not row['type']: raise ValueError('Invalid mutation report')
                    touched.add(int(row['nwb_road_section_id']))
        legal = {}
        path = directory/'20260501-tollCollectionNetwork.gpkg'
        with sqlite3.connect(path.as_uri()+'?mode=ro',uri=True) as con:
            if con.execute('select table_name,srs_id from gpkg_contents').fetchall() != [('road_sections',4326)]: raise ValueError('Unexpected NDW geometry schema')
            for blob,identifier,name,date in con.execute('select geom,nwb_road_section_id,charge_object_name,legal_effective_date from road_sections'):
                if date != '2026-07-01': raise ValueError('NDW legal date is not 2026-07-01')
                if identifier in legal: raise ValueError('Duplicate NDW identifier')
                if blob[:2] != b'GP' or blob[2] != 0 or blob[3]&0x30: raise ValueError('Invalid GeoPackage geometry')
                envelope=(blob[3]>>1)&7
                if envelope not in {0,1,2,3,4}: raise ValueError('Invalid geometry envelope')
                line=wkb.loads(blob[8+{0:0,1:32,2:48,3:48,4:64}[envelope]:])
                if line.geom_type!='LineString' or not line.is_valid or line.is_empty: raise ValueError('Invalid NDW line')
                legal[identifier]=(name,transform(self.project,line))
        self.rows=[]; self.competitors=[];seen=set()
        data=json.loads((directory/'nwb-amsterdam-complete.json').read_text())
        for feature in data['features']:
            p=feature['properties']; identifier=int(p['wvkId'])
            if identifier in seen: raise ValueError('Duplicate NWB identifier')
            seen.add(identifier)
            line=shape(feature['geometry'])
            if line.geom_type not in {'LineString','MultiLineString'} or not line.is_valid or line.is_empty: raise ValueError('Invalid NWB line')
            line=transform(self.project,line)
            official=legal.get(identifier)
            eligible = (official is not None and official[0]=='A10' and identifier not in touched
                and p.get('gmeNaam')=='Amsterdam' and p.get('wegbehsrt')=='R' and p.get('wegnummer')=='010'
                and p.get('wegnrHmp')=='A10' and p.get('bstCode') in RAMP_TYPES
                and '2026-01-01' <= str(p.get('wvkBegdat',''))[:10] <= '2026-10-28')
            if eligible:
                # Flat caps do not extend the legal ramp at its end into a local road.
                coverage=line.buffer(5,cap_style=2).intersection(official[1].buffer(5,cap_style=2))
                self.rows.append((coverage,identifier))
            elif p.get('bstCode') not in {'FP','VP'}:
                self.competitors.append(line.buffer(5,cap_style=2))
        self.tree=STRtree([r[0] for r in self.rows]); self.other=STRtree(self.competitors)

    def match(self, a, b, record):
        if record.get('kind')!='motorway_link' or record.get('roundabout') or record.get('refs')!=['A10'] or record.get('zero_rate_rule'): return None
        line=transform(self.project,LineString([a,b]))
        indexes=self.tree.query(line,predicate='intersects')
        if not len(indexes): return None
        coverage=unary_union([self.rows[int(i)][0] for i in indexes])
        if not line.covered_by(coverage): return None
        # At an ambiguous boundary, do not choose the toll road over a fully
        # compatible competing carriageway, even for a very short OSM edge.
        if any(line.covered_by(self.competitors[int(i)]) for i in self.other.query(line,predicate='intersects')): return None
        return {'network_rule':RULE_ID,'registry_ids':['NWB:'+str(self.rows[int(i)][1]) for i in sorted(indexes)]}
