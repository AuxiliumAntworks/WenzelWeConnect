"""Conservative OFFLINE cross-check of ordinary OSM roads against official registers.
Scope: municipal Antwerp/Amsterdam roads and the non-listed Flemish N148.
Missing references alone NEVER establish a zero rate. No customer route is read.
"""
import collections, hashlib, json, math, pathlib, re
from shapely.geometry import LineString, shape
from shapely.ops import transform, unary_union
from shapely.strtree import STRtree
from pyproj import Transformer

ORDINARY = {'residential', 'unclassified', 'tertiary', 'secondary', 'primary', 'service', 'living_street'}
BE_MUNICIPAL = 'be-vlg-municipal-zero-20261028'
BE_N148 = 'be-vlg-n148-zero-20261028'
NL_MUNICIPAL = 'nl-amsterdam-zero-20261028'

def normalized(value):
    return ' '.join((value or '').casefold().split())

def line_geometry(geometry):
    if geometry and geometry['type'] == 'MultiLineString':
        parts = [line_geometry({'type':'LineString','coordinates':c}) for c in geometry['coordinates']]
        if any(p is None for p in parts): return None
        return unary_union(parts) if parts else None
    if not geometry or geometry['type'] != 'LineString':
        return None
    points = [c[:2] for c in geometry['coordinates']]
    if len(points) < 2 or any(not all(math.isfinite(v) for v in c) for c in points):
        return None
    line = LineString(points)
    return line if line.is_valid and not line.is_empty and line.length > 0 else None

class Registry:
    def __init__(self, directory):
        self.project = Transformer.from_crs(4326, 31370, always_xy=True).transform
        self.groups = collections.defaultdict(list)
        self.evidence = []
        self.crs = {}
        self.exclude = []
        self.n148 = []
        directory = pathlib.Path(directory)
        def read(name):
            path = directory / name
            if path.stat().st_size > 100*1024*1024:
                raise ValueError('Registry too large')
            raw = path.read_bytes()
            self.evidence.append({'file': name, 'sha256': hashlib.sha256(raw).hexdigest()})
            data=json.loads(raw);self.crs[name]=data.get('crs',{}).get('properties',{}).get('name','')
            return data['features']
        awv_features=read('awv-beheer.json')
        if not self.crs['awv-beheer.json'].endswith('31370'): raise ValueError('AWV requires native EPSG:31370; rounded geographic exports are unsuitable')
        for f in awv_features:
            line = line_geometry(f.get('geometry'))
            if line is None: continue
            self.exclude.append(line)
            if re.fullmatch(r'N148\d{4}', f['properties'].get('Ident8') or ''):
                self.n148.append((line, f['id']))
        seen=set()
        municipal_files = ['antwerpen-wegen.json'] + sorted((p.name for p in directory.glob('antwerpen-wegen-*.json') if re.fullmatch(r'antwerpen-wegen-\d+\.json',p.name)), key=lambda n:int(n.split('-')[-1].split('.')[0]))
        for name in municipal_files:
            for f in read(name):
                if f['id'] in seen: raise ValueError('Duplicate registry feature')
                seen.add(f['id']); p=f['properties']; line=line_geometry(f.get('geometry'))
                if line is None or p.get('wegbeheerder') != '11002' or p.get('wegsegmentstatus') != 'in gebruik' or p.get('toegangsbeperking') != 'openbare weg': continue
                if p.get('morfologischeWegklasse') not in ['weg bestaande uit één rijbaan','weg met gescheiden rijbanen die geen autosnelweg is','ventweg']: continue
                if p.get('wegcategorie') not in ['lokale erftoegangsweg','lokale ontsluitingsweg'] or str(p.get('versieId',''))[:10] > '2026-10-28': continue
                for street in set([p.get('linkerstraatnaam'),p.get('rechterstraatnaam')]):
                    if street: self.groups[(BE_MUNICIPAL,normalized(street))].append((transform(self.project,line),f['id']))
        for f in read('nwb-amsterdam-complete.json'):
            p=f['properties'];line=line_geometry(f.get('geometry'))
            if line is None: continue
            line=transform(self.project,line)
            routes=[p.get('routeltr'+suffix,'') for suffix in ['', '2','3','4']]
            if p.get('wegbehsrt')!='G' or p.get('gmeNaam')!='Amsterdam' or p.get('wegbehnaam')!='Amsterdam' or p.get('wegnummer') or any(r in ['A','N'] for r in routes):
                self.exclude.append(line); continue
            if p.get('bstCode')!='RB' or str(p.get('wvkBegdat',''))[:10]>'2026-10-28': continue
            street=normalized(p.get('sttNaam'))
            if street: self.groups[(NL_MUNICIPAL,street)].append((line,'NWB:'+str(int(p['wvkId']))))
        self.exclude_tree=STRtree(self.exclude)
        self.buffers={key:unary_union([line for line,_ in rows]).buffer(5) for key,rows in self.groups.items()}
        self.n148_buffer=unary_union([line for line,_ in self.n148]).buffer(5)

    def candidate(self, tags):
        if tags.get('highway') not in ORDINARY or tags.get('junction')=='roundabout': return False
        name=normalized(tags.get('name'));refs=set(re.sub(r'\s+','',r.upper()) for r in tags.get('ref','').split(';'))-{''}
        return refs=={'N148'} or any((rule,name) in self.groups for rule in [BE_MUNICIPAL,NL_MUNICIPAL])

    def match(self, a, b, tags):
        if not self.candidate(tags): return None
        line=transform(self.project,LineString([a,b]));refs=set(re.sub(r'\s+','',r.upper()) for r in tags.get('ref','').split(';'))-{''}
        name=normalized(tags.get('name'))
        if refs=={'N148'} and line.covered_by(self.n148_buffer):
            return {'zero_rate_rule':BE_N148,'road_name':'N148','registry_ids':sorted(i for g,i in self.n148 if g.distance(line)<=5)}
        # A buffer only confirms an independently matching name, municipal road
        # class, manager and legal scope. Proximity alone never establishes zero.
        clearance = line.distance(self.exclude[self.exclude_tree.nearest(line)])
        if not math.isfinite(clearance) or clearance <= 25: return None
        found=[]
        for rule in [BE_MUNICIPAL,NL_MUNICIPAL]:
            if refs and (rule==BE_MUNICIPAL or any(not re.fullmatch(r'S\d+',r) for r in refs)): continue
            key=(rule,name)
            if key in self.buffers and line.covered_by(self.buffers[key]):
                found.append({'zero_rate_rule':rule,'road_name':tags.get('name'),'registry_ids':sorted(i for g,i in self.groups[key] if g.distance(line)<=5)})
        return found[0] if len(found)==1 else None
